// Route drawing shared by scripts/route-shapes.js (tours, from GPX) and
// src/_data/localRides.js (local loops, from Strava polylines).

// Decode a Google encoded polyline into [lat, lng] pairs
function decodePolyline(str) {
  const points = [];
  let index = 0;
  let lat = 0;
  let lng = 0;
  while (index < str.length) {
    for (const which of [0, 1]) {
      let shift = 0;
      let result = 0;
      let byte;
      do {
        byte = str.charCodeAt(index++) - 63;
        result |= (byte & 0x1f) << shift;
        shift += 5;
      } while (byte >= 0x20);
      const delta = result & 1 ? ~(result >> 1) : result >> 1;
      if (which === 0) lat += delta;
      else lng += delta;
    }
    points.push([lat / 1e5, lng / 1e5]);
  }
  return points;
}

function metersBetween([lat1, lng1], [lat2, lng2]) {
  const r = 6371000;
  const toRad = (d) => (d * Math.PI) / 180;
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
  return 2 * r * Math.asin(Math.sqrt(a));
}

// Drop the first and last `meters` of a route, so start and finish (often
// home) never appear on the site
function trimEnds(points, meters) {
  const trimFront = (pts) => {
    let run = 0;
    for (let i = 1; i < pts.length; i++) {
      run += metersBetween(pts[i - 1], pts[i]);
      if (run >= meters) return pts.slice(i);
    }
    return [];
  };
  const front = trimFront(points);
  return trimFront(front.slice().reverse()).reverse();
}

// Ramer–Douglas–Peucker simplification on projected points
function simplify(points, tolerance) {
  if (points.length < 3) return points;
  const [ax, ay] = points[0];
  const [bx, by] = points[points.length - 1];
  const len = Math.hypot(bx - ax, by - ay) || 1;
  let max = 0;
  let index = 0;
  for (let i = 1; i < points.length - 1; i++) {
    const [px, py] = points[i];
    const d = Math.abs((by - ay) * px - (bx - ax) * py + bx * ay - by * ax) / len;
    if (d > max) { max = d; index = i; }
  }
  if (max <= tolerance) return [points[0], points[points.length - 1]];
  return simplify(points.slice(0, index + 1), tolerance).slice(0, -1).concat(simplify(points.slice(index), tolerance));
}

// Project [lat, lng] pairs into an SVG path fitted to `size`
function shape(latlons, size = 400) {
  const meanLat = latlons.reduce((sum, [lat]) => sum + lat, 0) / latlons.length;
  const k = Math.cos((meanLat * Math.PI) / 180);
  const projected = latlons.map(([lat, lon]) => [lon * k, -lat]);
  const xs = projected.map((p) => p[0]);
  const ys = projected.map((p) => p[1]);
  const [minX, maxX, minY, maxY] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
  const scale = size / Math.max(maxX - minX, maxY - minY);
  const pts = projected.map(([x, y]) => [(x - minX) * scale, (y - minY) * scale]);
  const simple = simplify(pts, size / 500);
  const width = Math.ceil((maxX - minX) * scale);
  const height = Math.ceil((maxY - minY) * scale);
  const d = simple.map(([x, y], i) => `${i ? "L" : "M"}${x.toFixed(1)} ${y.toFixed(1)}`).join("");
  return { viewBox: `0 0 ${width} ${height}`, width, height, points: simple.length, d };
}

module.exports = { decodePolyline, metersBetween, trimEnds, simplify, shape };
