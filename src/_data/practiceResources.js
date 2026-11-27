// Practice resources and communities, edited by hand in
// src/_data/practice-resources.csv (columns: practice, type, name, url, note).
// practice is "chinese" or "guitar".
const fs = require("fs");
const path = require("path");
const { parseCsv } = require("../../lib/csv.js");

module.exports = function () {
  const file = path.join(__dirname, "practice-resources.csv");
  return fs.existsSync(file) ? parseCsv(fs.readFileSync(file, "utf8")).filter((row) => row.name) : [];
};
