// Looks up subtitles for the library's books on Open Library and writes
// them to cms/import/subtitles.csv (gitignored) for review. Nothing in Craft
// changes: merge the column into the review CSV and apply it with
// `ddev craft notebook/import/shelf-suggestions … --replace`.
//
//   node scripts/lookup-subtitles.js
//
// Reads every book from Craft's GraphQL API (Craft must be running) and skips
// books that already have a subtitle. For each book: the edition for its ISBN,
// else a title and author search; then every edition of that work, taking
// the subtitle most editions agree on. One request a second; answers are
// cached in .cache/openlibrary/, so a second run is quick.
//
// No name, account or contact detail is sent, only titles, authors and ISBNs.

const fs = require("fs");
const path = require("path");
const crypto = require("crypto");

const ROOT = path.join(__dirname, "..");
try { process.loadEnvFile(path.join(ROOT, ".env")); } catch (error) { /* no .env */ }
const CRAFT_URL = process.env.CRAFT_GRAPHQL_URL;
const OUT = path.join(ROOT, "cms", "import", "subtitles.csv");
const CACHE = path.join(ROOT, ".cache", "openlibrary");
const HEADERS = { "User-Agent": "notebook-cms-import/1.0" };

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const norm = (text) => String(text || "").toLowerCase().normalize("NFKD").replace(/[^a-z0-9]+/g, " ").trim();
const words = (text) => new Set(norm(text).split(" ").filter((word) => word.length > 2));
const isIsbn = (value) => /^(\d{9}[\dX]|\d{13})$/i.test(value || "");

let lastRequest = 0;
async function openLibrary(url) {
  const file = path.join(CACHE, `${crypto.createHash("sha1").update(url).digest("hex")}.json`);
  if (fs.existsSync(file)) return JSON.parse(fs.readFileSync(file, "utf8"));
  for (let attempt = 1; attempt <= 4; attempt++) {
    await sleep(Math.max(0, 1000 - (Date.now() - lastRequest)));
    lastRequest = Date.now();
    try {
      const response = await fetch(url, { headers: HEADERS, signal: AbortSignal.timeout(40000) });
      const data = response.status === 404 ? null : response.ok ? await response.json() : undefined;
      if (data !== undefined) {
        fs.mkdirSync(CACHE, { recursive: true });
        fs.writeFileSync(file, JSON.stringify(data));
        return data;
      }
    } catch (error) { /* retry */ }
    await sleep(attempt * 3000);
  }
  return null;
}

// Edition notes and generic labels aren't subtitles
function clean(subtitle) {
  let text = String(subtitle || "").replace(/\s+/g, " ").trim()
    .replace(/[,;:]?\s*(with|including) (a )?new (afterword|preface|introduction|foreword|epilogue).*$/i, "")
    .replace(/\s*\((?:[^)]*edition|[^)]*ed\.)\)$/i, "")
    .replace(/[,;:]?\s*\(?(\d+(st|nd|rd|th)|second|third|fourth|fifth|new|revised|updated|expanded)( and (revised|updated|expanded))? (edition|ed\.?)\)?$/i, "")
    .replace(/[\s.:;,/-]+$/, "");
  if (/^(an? )?(novel|thriller|mystery|memoir|roman|novela|story|stories|poems|biography)$/i.test(text)) return "";
  return text;
}

// Of several spellings, the one with most capitals; all-lowercase gets title case
function display(variants) {
  const best = variants.sort((a, b) => (b.match(/[A-Z]/g) || []).length - (a.match(/[A-Z]/g) || []).length)[0];
  const small = new Set(["a", "an", "and", "as", "at", "but", "by", "for", "from", "in", "into", "of", "on", "or", "the", "to", "with"]);
  const cased = best === best.toLowerCase()
    ? best.split(" ").map((word, i) => (i > 0 && small.has(word) ? word : word.charAt(0).toUpperCase() + word.slice(1))).join(" ")
    : best;
  return cased.replace(/'/g, "’");
}

async function lookup(book) {
  const votes = new Map();
  const vote = (subtitle, weight) => {
    const text = clean(subtitle);
    if (!text) return;
    const key = norm(text);
    const entry = votes.get(key) || { weight: 0, variants: [] };
    entry.weight += weight;
    entry.variants.push(text);
    votes.set(key, entry);
  };
  let work = null;
  let source = "";

  if (isIsbn(book.isbn)) {
    const edition = await openLibrary(`https://openlibrary.org/isbn/${book.isbn}.json`);
    if (edition) {
      vote(edition.subtitle, 3);
      work = edition.works?.[0]?.key || null;
      source = "isbn";
    }
  }
  if (!work) {
    const author = book.authors[0] || "";
    const query = new URLSearchParams({ title: book.title, author, fields: "key,title,subtitle,author_name", limit: "10" });
    const found = await openLibrary(`https://openlibrary.org/search.json?${query}`);
    const ours = words(book.authors.join(" "));
    const match = (found?.docs || []).find((doc) => norm(doc.title).startsWith(norm(book.title))
      && (!ours.size || (doc.author_name || []).some((name) => [...words(name)].some((word) => ours.has(word)))));
    if (match) {
      work = match.key;
      source = "search";
      vote(match.subtitle, 2);
      // Some records put the subtitle in the title: "Haunted by Chaos - China's Grand Strategy…"
      const rest = match.title.slice(book.title.length).replace(/^\s*[-–—:]\s*/, "");
      if (rest && rest !== match.title) vote(rest, 1);
    }
  }
  if (work) {
    const editions = await openLibrary(`https://openlibrary.org${work}/editions.json?limit=100`);
    for (const edition of editions?.entries || []) vote(edition.subtitle, 1);
  }

  const best = [...votes.values()].sort((a, b) => b.weight - a.weight)[0];
  if (!best) return { subtitle: "", source: work ? `${source}, no subtitle` : "not found" };
  return { subtitle: display(best.variants), source: `${source}, ${best.weight} vote${best.weight === 1 ? "" : "s"}` };
}

const csvCell = (value) => (/[",\n]/.test(String(value)) ? `"${String(value).replace(/"/g, '""')}"` : String(value));

async function main() {
  if (!CRAFT_URL) throw new Error("CRAFT_GRAPHQL_URL isn't set in .env");
  const query = `{ entries(section: "books", limit: null, orderBy: "title") { title slug ... on book_Entry { subtitle isbn publish bookAuthors { title } } } }`;
  const response = await fetch(CRAFT_URL, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ query }) });
  const books = (await response.json()).data.entries
    .filter((entry) => !entry.subtitle)
    .map((entry) => ({ slug: entry.slug, title: entry.title, isbn: entry.isbn, published: entry.publish, authors: entry.bookAuthors.map((a) => a.title) }));

  const rows = [];
  let found = 0;
  for (const [i, book] of books.entries()) {
    const result = await lookup(book);
    if (result.subtitle) found++;
    rows.push([book.title, result.subtitle, result.source, book.published ? "yes" : "", book.slug]);
    if ((i + 1) % 25 === 0) console.log(`${i + 1}/${books.length} looked up, ${found} subtitles`);
  }
  const lines = [["title", "subtitle", "source", "published", "slug"], ...rows].map((row) => row.map(csvCell).join(","));
  fs.writeFileSync(OUT, `${lines.join("\n")}\n`);
  console.log(`Done: ${found} of ${books.length} books have a suggested subtitle. Wrote ${path.relative(ROOT, OUT)}.`);
}

main().catch((error) => { console.error(error.message); process.exit(1); });
