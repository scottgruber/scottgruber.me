#!/usr/bin/env node
// Draws each tour's real route as a small SVG path, from its GPX track or the
// coordinates inlined in its day pages, and writes src/_data/routeShapes.json.
// Run after a tour's route changes: npm run routes

const fs = require("fs");
const path = require("path");
const { shape } = require("../lib/route-shape.js");

const root = path.resolve(__dirname, "..");
const tours = path.join(root, "bike-tours");
const out = path.join(root, "src", "_data", "routeShapes.json");

function fromGpx(file) {
  const xml = fs.readFileSync(path.join(tours, file), "utf8");
  // Attribute order varies between exporters, so read each one by name
  return Array.from(xml.matchAll(/<trkpt\b([^>]*)>/g), (m) => {
    const lat = m[1].match(/lat="([-\d.]+)"/);
    const lon = m[1].match(/lon="([-\d.]+)"/);
    return lat && lon ? [Number(lat[1]), Number(lon[1])] : null;
  }).filter(Boolean);
}

function fromInlineRoutes(files) {
  return files.flatMap((file) => {
    const html = fs.readFileSync(path.join(tours, file), "utf8");
    const match = html.match(/window\.__route\s*=\s*(\[\[[\s\S]*?\]\]);/);
    return match ? JSON.parse(match[1]) : [];
  });
}

const shapes = {
  "pacific-coast-2026": shape(fromGpx("pacific-coast/2026/gpx/Pacific-Coast-2026-all-days.gpx")),
  "taipei-sun-moon-lake-2024": shape(fromInlineRoutes([1, 2, 3, 4, 5].map((n) => `2024/taipei-sun-moon-lake/tour/${n}/index.html`))),
  "taiwan-huandao-2023": shape(fromGpx("2023/taiwan-huandao/assets/gpx/Tour-de_Taiwan_Combined_GOTOES_com.gpx")),
};

fs.writeFileSync(out, `${JSON.stringify(shapes, null, 2)}\n`);
for (const [key, s] of Object.entries(shapes)) console.log(`${key}: ${s.points} points, ${s.viewBox}, ${(s.d.length / 1024).toFixed(1)} KB`);
