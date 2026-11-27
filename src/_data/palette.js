// Brand palette and its contrast checks. The brand board renders from this,
// and scripts/check-contrast.js fails the check if a text pair drops below AA.
// Keep these values in step with the tokens in src/css/critical.css.

const themes = {
  light: {
    paper: "#f6f2ea",
    ink: "#1d1b19",
    graphite: "#5d574f",
    seal: "#b3123a",
    indigo: "#14295a",
    ochre: "#e3b23c",
    rule: "#ddd6cb",
    ruleStrong: "#b5aa99",
  },
  dark: {
    paper: "#121a2e",
    ink: "#f4f1ea",
    graphite: "#b9c0d4",
    seal: "#ff6b86",
    indigo: "#9fb3e8",
    ochre: "#e3b23c",
    rule: "#2b3a5e",
    ruleStrong: "#4a5a82",
  },
};

const swatches = [
  { token: "paper", name: "Paper", source: "Notebook page", use: "Background" },
  { token: "ink", name: "Ink", source: "Fountain pen", use: "Text" },
  { token: "graphite", name: "Graphite", source: "Pencil route notes", use: "Margin notes, meta" },
  { token: "seal", name: "Seal", source: "Cinnabar seal paste", use: "Mark, stamps, accents" },
  { token: "indigo", name: "Indigo", source: "Calligraphy-book cloth", use: "Links, route lines" },
  { token: "ochre", name: "Ochre", source: "Highlighter", use: "Highlights only, never text" },
  { token: "rule", name: "Rule", source: "Ruled lines", use: "Grid, dividers" },
];

// Text pairs that must pass. Seal on paper carries small text (entry numbers),
// so it is held to 4.5:1 too.
const pairs = [
  ["ink", "paper"],
  ["graphite", "paper"],
  ["seal", "paper"],
  ["indigo", "paper"],
  ["paper", "indigo"],
  ["paper", "ink"],
];

function luminance(hex) {
  const [r, g, b] = hex.match(/\w\w/g).map((v) => {
    const c = parseInt(v, 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a, b) {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

function rate(ratio) {
  if (ratio >= 7) return "AAA";
  if (ratio >= 4.5) return "AA";
  if (ratio >= 3) return "AA large";
  return "Fail";
}

function checks() {
  const out = [];
  for (const [theme, colors] of Object.entries(themes)) {
    for (const [fg, bg] of pairs) {
      const ratio = contrast(colors[fg], colors[bg]);
      out.push({ theme, fg, bg, ratio: ratio.toFixed(2), rating: rate(ratio), pass: ratio >= 4.5 });
    }
  }
  return out;
}

module.exports = { themes, swatches, pairs, contrast, checks: checks() };
