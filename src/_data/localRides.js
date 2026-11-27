// Local rides around Los Angeles, from the Strava API at build time.
//
// Needs STRAVA_CLIENT_ID, STRAVA_CLIENT_SECRET and STRAVA_REFRESH_TOKEN in a
// gitignored .env file (scope activity:read, so "Only You" rides stay out).
// Each build trades the refresh token for a short-lived access token. Strava
// can rotate refresh tokens, so the newest one is kept in .cache/.
//
// Rides are grouped into the loops defined in ride-loops.json. Only route
// shapes and totals are published: each drawn route has its first and last
// miles trimmed, and no start points, dates or times appear on the site.

const fs = require("fs");
const path = require("path");
const crypto = require("crypto");
const Fetch = require("@11ty/eleventy-fetch");
const { decodePolyline, metersBetween, trimEnds, shape } = require("../../lib/route-shape.js");
const config = require("./ride-loops.json");

try { process.loadEnvFile(path.join(__dirname, "..", "..", ".env")); } catch (error) { /* no .env */ }

const ROOT = path.join(__dirname, "..", "..");
const TOKEN_CACHE = path.join(ROOT, ".cache", "strava-token.json");
// Last good summary, committed so the section survives a missing or expired
// token. It holds only what the page shows (no raw activities). Kept outside
// src/ so writing it doesn't retrigger the dev server.
const SNAPSHOT = path.join(ROOT, "snapshots", "local-rides.json");
const FIXTURE = process.env.STRAVA_FIXTURE; // a saved activity list, for testing without the API
const CACHE_DURATION = process.env.STRAVA_REFRESH ? "0s" : "1d";
const OUTDOOR = new Set(["Ride", "GravelRide", "MountainBikeRide"]);
const METERS_PER_MILE = 1609.344;
const FEET_PER_METER = 3.28084;

// A rotated token is only used while .env still holds the token it came
// from; paste a new token into .env and it takes over
const envTokenId = () => crypto.createHash("sha256").update(process.env.STRAVA_REFRESH_TOKEN || "").digest("hex");

function readRefreshToken() {
  try {
    const cached = JSON.parse(fs.readFileSync(TOKEN_CACHE, "utf8"));
    if (cached.refresh_token && cached.from === envTokenId()) return cached.refresh_token;
  } catch (error) { /* no cached token */ }
  return process.env.STRAVA_REFRESH_TOKEN;
}

async function accessToken() {
  const response = await fetch("https://www.strava.com/oauth/token", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: new URLSearchParams({
      client_id: process.env.STRAVA_CLIENT_ID,
      client_secret: process.env.STRAVA_CLIENT_SECRET,
      grant_type: "refresh_token",
      refresh_token: readRefreshToken(),
    }),
  });
  const body = await response.json();
  if (!response.ok || !body.access_token) {
    throw new Error(`token refresh failed (${response.status} ${body.message || ""})`.trim());
  }
  fs.mkdirSync(path.dirname(TOKEN_CACHE), { recursive: true });
  fs.writeFileSync(TOKEN_CACHE, JSON.stringify({ from: envTokenId(), refresh_token: body.refresh_token }), { mode: 0o600 });
  return body.access_token;
}

async function fetchActivities() {
  const token = await accessToken();
  const after = Math.floor(new Date(`${config.since}T00:00:00Z`).getTime() / 1000);
  const all = [];
  for (let page = 1; page <= 20; page++) {
    const url = `https://www.strava.com/api/v3/athlete/activities?after=${after}&per_page=200&page=${page}`;
    let batch;
    try {
      batch = await Fetch(url, { duration: CACHE_DURATION, type: "json", fetchOptions: { headers: { Authorization: `Bearer ${token}` } } });
    } catch (error) {
      if (/40[13]/.test(error.message)) {
        throw new Error("Strava refused the activity list. The token needs the activity:read scope (see CLAUDE.md, Rides)");
      }
      throw error;
    }
    all.push(...batch);
    if (batch.length < 200) break;
  }
  return all;
}

// The fields used below, from either the API or a saved fixture
function normalize(activity) {
  return {
    id: String(activity.id),
    name: activity.name,
    sport: activity.sport_type || activity.type,
    trainer: Boolean(activity.trainer),
    meters: activity.distance,
    climb: activity.total_elevation_gain || 0,
    polyline: (activity.map && activity.map.summary_polyline) || "",
    date: (activity.start_date_local || "").slice(0, 10),
  };
}

// Distance from a landmark to the route line, not just its points: summary
// polylines are sparse, and a straight path can pass a landmark between points
// Big days are hand-picked in ride-loops.json (they can predate `since`), so
// they always come from there, never from Strava or the snapshot
function bigDayGroups() {
  const bigDays = config.bigDays || { groups: [], rides: [] };
  return bigDays.groups
    .map((group) => ({ ...group, rides: bigDays.rides.filter((r) => r.kind === group.kind) }))
    .filter((group) => group.rides.length);
}

function passes(points, at, radiusKm) {
  const k = Math.cos((at[0] * Math.PI) / 180);
  const xy = ([lat, lng]) => [(lng - at[1]) * 111320 * k, (lat - at[0]) * 110540];
  const limit = radiusKm * 1000;
  for (let i = 1; i < points.length; i++) {
    const [ax, ay] = xy(points[i - 1]);
    const [bx, by] = xy(points[i]);
    const dx = bx - ax;
    const dy = by - ay;
    const t = Math.max(0, Math.min(1, -(ax * dx + ay * dy) / (dx * dx + dy * dy || 1)));
    if (Math.hypot(ax + t * dx, ay + t * dy) <= limit) return true;
  }
  return points.length === 1 && metersBetween(points[0], at) <= limit;
}

function median(values) {
  const sorted = values.slice().sort((a, b) => a - b);
  return sorted[Math.floor(sorted.length / 2)];
}

function summarize(activities) {
  const rides = activities
    .map(normalize)
    .filter((r) => OUTDOOR.has(r.sport) && !r.trainer && r.polyline)
    .map((r) => ({ ...r, points: decodePolyline(r.polyline) }));

  const trim = config.trimMiles * METERS_PER_MILE;
  const loops = config.loops.map((loop) => ({ ...loop, rides: [] }));
  for (const ride of rides) {
    const near = (key) => passes(ride.points, config.landmarks[key].at, config.radiusKm);
    const loop = loops.find((l) => l.via.every(near) && !l.not.some(near));
    if (loop) loop.rides.push(ride);
  }

  const published = loops
    .filter((loop) => loop.rides.length)
    .sort((a, b) => b.rides.length - a.rides.length)
    .map((loop) => {
      const typicalMeters = median(loop.rides.map((r) => r.meters));
      const typical = loop.rides.reduce((best, r) => (Math.abs(r.meters - typicalMeters) < Math.abs(best.meters - typicalMeters) ? r : best));
      const trimmed = trimEnds(typical.points, trim);
      return {
        key: loop.key,
        name: loop.name,
        blurb: loop.blurb,
        via: loop.via.map((k) => config.landmarks[k].name),
        count: loop.rides.length,
        miles: Math.round(typicalMeters / METERS_PER_MILE),
        feet: Math.round((median(loop.rides.map((r) => r.climb)) * FEET_PER_METER) / 10) * 10,
        shape: trimmed.length > 2 ? shape(trimmed, 300) : null,
      };
    });

  const highlights = bigDayGroups();

  return {
    since: config.since,
    rides: rides.length,
    miles: Math.round(rides.reduce((sum, r) => sum + r.meters, 0) / METERS_PER_MILE),
    feet: Math.round(rides.reduce((sum, r) => sum + r.climb, 0) * FEET_PER_METER),
    loops: published,
    highlights,
  };
}

function saveSnapshot(summary) {
  const text = `${JSON.stringify(summary, null, 2)}\n`;
  let current = "";
  try { current = fs.readFileSync(SNAPSHOT, "utf8"); } catch (error) { /* none yet */ }
  if (text !== current) {
    fs.mkdirSync(path.dirname(SNAPSHOT), { recursive: true });
    fs.writeFileSync(SNAPSHOT, text);
  }
}

function fromSnapshot(reason) {
  try {
    const summary = JSON.parse(fs.readFileSync(SNAPSHOT, "utf8"));
    console.warn(`[rides] ${reason}. Using the saved snapshot.`);
    return { source: "snapshot", ...summary, highlights: bigDayGroups() };
  } catch (error) {
    console.warn(`[rides] ${reason}, and there's no snapshot. The Around Los Angeles section is hidden.`);
    return { source: "none", loops: [], highlights: [], rides: 0 };
  }
}

module.exports = async function () {
  try {
    if (FIXTURE) {
      const summary = summarize(JSON.parse(fs.readFileSync(FIXTURE, "utf8")));
      if (process.env.STRAVA_SAVE_SNAPSHOT) saveSnapshot(summary);
      return { source: "fixture", ...summary };
    }
    if (!process.env.STRAVA_CLIENT_ID || !process.env.STRAVA_CLIENT_SECRET || !readRefreshToken()) {
      return fromSnapshot("Strava credentials are not set");
    }
    const summary = summarize(await fetchActivities());
    saveSnapshot(summary);
    return { source: "strava", ...summary };
  } catch (error) {
    return fromSnapshot(error.message);
  }
};
