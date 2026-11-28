// Local rides around Los Angeles, from the local Craft CMS (cms/).
//
// `npm run cms:sync` (php craft notebook/sync/strava) copies outdoor rides
// from Strava into Craft's Rides section; only the year of each ride is kept.
// In Craft, Scott marks featured rides and gives them a title, caption and
// photos. This file reads them through Craft's GraphQL API.
//
// Rides are grouped into the loops defined in ride-loops.json, and totaled by
// year. Only route shapes and totals are published: each drawn route has its
// first and last miles trimmed, and no start points, dates or times appear on
// the site.
//
// Each build that reaches Craft saves snapshots/local-rides.json (page data
// only: no raw routes). With Craft stopped, the build uses that snapshot.

const fs = require("fs");
const path = require("path");
const crypto = require("crypto");
const { decodePolyline, metersBetween, trimEnds, shape } = require("../../lib/route-shape.js");
const config = require("./ride-loops.json");

try { process.loadEnvFile(path.join(__dirname, "..", "..", ".env")); } catch (error) { /* no .env */ }

const ROOT = path.join(__dirname, "..", "..");
// Last good summary, committed so the section survives without Craft. It
// holds only what the page shows. Kept outside src/ so writing it doesn't
// retrigger the dev server.
const SNAPSHOT = path.join(ROOT, "snapshots", "local-rides.json");
const CRAFT_URL = process.env.CRAFT_GRAPHQL_URL;
// Ride photos uploaded in Craft (not in git: the repo is public)
const PHOTOS_DIR = "cms/web/uploads/rides";
const OUTDOOR = new Set(["Ride", "GravelRide", "MountainBikeRide"]);
const METERS_PER_MILE = 1609.344;
const FEET_PER_METER = 3.28084;

const QUERY = `{
  entries(section: "rides", limit: null) {
    title
    ... on ride_Entry {
      stravaId sportType rideYear distanceMeters climbMeters polyline
      featured rideTitle caption photos { path alt title }
    }
  }
}`;

async function fetchCraftRides() {
  const response = await fetch(CRAFT_URL, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ query: QUERY }),
  });
  const json = await response.json();
  if (!response.ok || json.errors) throw new Error(json.message || JSON.stringify(json.errors));
  return json.data.entries;
}

// The fields used below, from a Craft ride entry
function normalize(entry) {
  return {
    id: String(entry.stravaId),
    name: entry.title,
    sport: entry.sportType,
    trainer: false,
    meters: Number(entry.distanceMeters) || 0,
    climb: Number(entry.climbMeters) || 0,
    polyline: entry.polyline || "",
    year: Number(entry.rideYear) || null,
    featured: Boolean(entry.featured),
    title: entry.rideTitle || entry.title,
    caption: entry.caption || "",
    photos: (entry.photos || []).map((photo) => ({ src: `file:${PHOTOS_DIR}/${photo.path}`, alt: photo.alt || "" })),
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
  const miles = (list) => Math.round(list.reduce((sum, r) => sum + r.meters, 0) / METERS_PER_MILE);
  const feet = (list) => Math.round(list.reduce((sum, r) => sum + r.climb, 0) * FEET_PER_METER);

  // Totals by year, newest first, with how often each loop was ridden
  const years = [...new Set(rides.map((r) => r.year).filter(Boolean))]
    .sort((a, b) => b - a)
    .map((year) => {
      const list = rides.filter((r) => r.year === year);
      return {
        year,
        rides: list.length,
        miles: miles(list),
        feet: feet(list),
        loops: loops
          .map((loop) => ({ name: loop.name, count: loop.rides.filter((r) => r.year === year).length }))
          .filter((loop) => loop.count)
          .sort((a, b) => b.count - a.count),
      };
    });

  // Rides Scott featured in Craft: title, caption, photos and a trimmed sketch
  const featured = rides
    .filter((r) => r.featured)
    .sort((a, b) => (b.year || 0) - (a.year || 0) || b.meters - a.meters)
    .map((r) => {
      const trimmed = trimEnds(r.points, trim);
      return {
        // Not the Strava ID: that would lead to the ride's date and start
        key: crypto.createHash("sha256").update(r.id).digest("hex").slice(0, 10),
        title: r.title,
        caption: r.caption,
        year: r.year,
        miles: Math.round(r.meters / METERS_PER_MILE),
        feet: Math.round((r.climb * FEET_PER_METER) / 10) * 10,
        photos: r.photos,
        shape: trimmed.length > 2 ? shape(trimmed, 300) : null,
      };
    });

  return {
    since: config.since,
    rides: rides.length,
    miles: miles(rides),
    feet: feet(rides),
    loops: published,
    years,
    featured,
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
  if (!CRAFT_URL) return fromSnapshot("CRAFT_GRAPHQL_URL is not set");
  try {
    const entries = await fetchCraftRides();
    const summary = summarize(entries);
    // Don't replace a fuller snapshot with a partial Craft copy (say, before
    // the first full Strava sync). RIDES_FROM_CRAFT=1 overrides, for testing.
    const saved = (() => { try { return JSON.parse(fs.readFileSync(SNAPSHOT, "utf8")); } catch { return null; } })();
    if (saved && summary.rides < saved.rides && !process.env.RIDES_FROM_CRAFT) {
      return fromSnapshot(`Craft has ${summary.rides} rides, the snapshot ${saved.rides}. Run npm run cms:sync`);
    }
    if (!process.env.RIDES_FROM_CRAFT) saveSnapshot(summary);
    return { source: "craft", ...summary };
  } catch (error) {
    return fromSnapshot(`Craft unavailable (${error.message})`);
  }
};
