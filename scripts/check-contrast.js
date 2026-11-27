#!/usr/bin/env node
// Fails if any brand text pair is below WCAG AA (4.5:1).
const { checks } = require("../src/_data/palette.js");
let failed = 0;
for (const c of checks) {
  const line = `${c.theme.padEnd(5)} ${c.fg.padEnd(9)} on ${c.bg.padEnd(7)} ${c.ratio.padStart(5)}:1  ${c.rating}`;
  console.log(c.pass ? `  ${line}` : `✗ ${line}`);
  if (!c.pass) failed++;
}
if (failed) { console.error(`\n${failed} pair(s) below AA.`); process.exit(1); }
console.log("\nAll pairs pass AA.");
