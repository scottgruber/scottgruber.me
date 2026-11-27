// The twelve zodiac animals, with their years worked out rather than typed,
// and the animal of the current lunar year (as of the build).
const animals = require("./zodiacAnimals.json");

// Lunar New Year: the day each animal's year begins
const LUNAR_NEW_YEAR = {
  2024: "2024-02-10", 2025: "2025-01-29", 2026: "2026-02-17", 2027: "2027-02-06",
  2028: "2028-01-26", 2029: "2029-02-13", 2030: "2030-02-03", 2031: "2031-01-23",
  2032: "2032-02-11", 2033: "2033-01-31", 2034: "2034-02-19", 2035: "2035-02-08",
};

const FIRST_YEAR = 1936; // a Rat year
const LAST_YEAR = 2043;

function lunarYear(date = new Date()) {
  const year = date.getUTCFullYear();
  const start = LUNAR_NEW_YEAR[year];
  return start && date < new Date(`${start}T00:00:00Z`) ? year - 1 : year;
}

module.exports = function () {
  const now = lunarYear();
  const currentIndex = (((now - 4) % 12) + 12) % 12;

  const list = animals.map((animal, index) => {
    const years = [];
    for (let y = FIRST_YEAR + index; y <= LAST_YEAR; y += 12) years.push(y);
    return {
      ...animal,
      years,
      current: index === currentIndex,
      next: years.find((y) => y > now),
      newYear: LUNAR_NEW_YEAR[now] || "",
    };
  });

  return { animals: list, currentYear: now, current: list[currentIndex] };
};
