// The library: books and highlights from Readwise.
//
// With READWISE_TOKEN set (in a gitignored .env file), this fetches the
// Readwise export API and caches it for a day in .cache/. Only books tagged
// `publish` in Readwise appear on the site. Other Readwise tags shape the page:
//
//   reading            → "Reading now" at the top of /library/
//   finished           → stamped with the seal
//   shelf-<name>       → which shelf it sits on, e.g. shelf-prehistory
//
// Books from the physical shelf, with no Readwise highlights, come from
// src/_data/library-books.csv (columns: title, author, shelf, status, note,
// cover, url, order). They're always published, alongside the Readwise books.
//
// Without a token, dev builds fall back to the sample exports in src/notes/
// so the pages can be designed; production builds show an empty library.

const fs = require("fs");
const path = require("path");
const Fetch = require("@11ty/eleventy-fetch");
const { parseCsv } = require("../../lib/csv.js");

try { process.loadEnvFile(path.join(__dirname, "..", "..", ".env")); } catch (error) { /* no .env */ }

const TOKEN = process.env.READWISE_TOKEN;
const IS_PRODUCTION = process.env.ELEVENTY_ENV === "production";
const PUBLISH_TAG = "publish";
// READWISE_REFRESH=1 skips the one-day cache, e.g. right after tagging books
const CACHE_DURATION = process.env.READWISE_REFRESH ? "0s" : "1d";
const NOTES_DIR = path.join(__dirname, "..", "notes");

// Shelf order on /library/. Books with no shelf go on "Other reading".
const SHELVES = [
  { key: "history", label: "History", zh: "歷史" },
  { key: "china", label: "China and Taiwan", zh: "中國與台灣" },
  { key: "ideas", label: "Ideas and politics", zh: "思想" },
  { key: "nature", label: "Nature and climate", zh: "自然" },
  { key: "design", label: "Design and the web", zh: "設計" },
  { key: "music", label: "Music and guitar", zh: "音樂" },
  { key: "cycling", label: "Cycling and sport", zh: "單車" },
  { key: "fiction", label: "Fiction and thrillers", zh: "小說" },
];

// Other names that land on the same shelf, e.g. a Readwise tag shelf-thrillers
const SHELF_ALIASES = {
  prehistory: "history",
  "world-history": "history",
  taiwan: "china",
  chinese: "china",
  politics: "ideas",
  climate: "nature",
  fire: "nature",
  web: "design",
  guitar: "music",
  sport: "cycling",
  sports: "cycling",
  thrillers: "fiction",
  mystery: "fiction",
};

function shelfKey(value) {
  const key = String(value || "").trim().toLowerCase();
  return SHELF_ALIASES[key] || key;
}

// Shelf, status and cover per book, edited by hand in src/_data/library-shelves.csv
// (columns: slug, title, shelf, status, author). A value there beats a Readwise tag.
const SHELF_CSV = path.join(__dirname, "library-shelves.csv");

const SHELF_BOOKS_CSV = path.join(__dirname, "library-books.csv");

// Trial (headless Craft): with CRAFT_GRAPHQL_URL set, your own books come from
// the Books structure in the local Craft install (cms/, run with DDEV), in
// structure order, instead of library-books.csv. Each fetch is saved to
// snapshots/craft-books.json, which is used if Craft isn't running.
const CRAFT_URL = process.env.CRAFT_GRAPHQL_URL;
const CRAFT_SNAPSHOT = path.join(__dirname, "..", "..", "snapshots", "craft-books.json");
const CRAFT_QUERY = `{
  entries(section: "books") {
    title
    ... on book_Entry { bookAuthor shelf readingStatus note bookUrl { url } cover { url } }
  }
}`;

async function fetchCraftRows() {
  try {
    const response = await fetch(CRAFT_URL, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ query: CRAFT_QUERY }),
    });
    const json = await response.json();
    if (!response.ok || json.errors) throw new Error(json.message || JSON.stringify(json.errors));
    // Structure order is the shelf order
    const rows = json.data.entries.map((entry, i) => ({
      title: entry.title,
      author: entry.bookAuthor || "",
      shelf: entry.shelf || "",
      status: entry.readingStatus || "",
      note: entry.note || "",
      url: entry.bookUrl?.url || "",
      cover: entry.cover?.[0]?.url || "",
      order: i + 1,
    }));
    const text = `${JSON.stringify(rows, null, 2)}\n`;
    let current = "";
    try { current = fs.readFileSync(CRAFT_SNAPSHOT, "utf8"); } catch (error) { /* none yet */ }
    if (text !== current) {
      fs.mkdirSync(path.dirname(CRAFT_SNAPSHOT), { recursive: true });
      fs.writeFileSync(CRAFT_SNAPSHOT, text);
    }
    console.log(`[library] ${rows.length} book(s) from Craft.`);
    return rows;
  } catch (error) {
    console.warn(`[library] Craft unavailable (${error.message}). Using snapshots/craft-books.json.`);
    try { return JSON.parse(fs.readFileSync(CRAFT_SNAPSHOT, "utf8")); } catch { return []; }
  }
}

async function readShelfRows() {
  if (CRAFT_URL) return fetchCraftRows();
  if (!fs.existsSync(SHELF_BOOKS_CSV)) return [];
  return parseCsv(fs.readFileSync(SHELF_BOOKS_CSV, "utf8"));
}

async function readShelfBooks() {
  return (await readShelfRows())
    .filter((row) => row.title)
    .map((row) => {
      const book = shapeBook({
        title: row.title,
        author: row.author,
        category: "books",
        cover: row.cover,
        sourceUrl: row.url || "",
        tags: [row.shelf ? `shelf-${row.shelf}` : "", (row.status || "").toLowerCase()].filter(Boolean),
        highlights: [],
      });
      book.note = row.note || "";
      if (row.order) book.order = Number(row.order);
      book.fromShelf = true;
      return book;
    });
}

function readShelfOverrides() {
  if (!fs.existsSync(SHELF_CSV)) return new Map();
  return new Map(parseCsv(fs.readFileSync(SHELF_CSV, "utf8")).map((row) => [row.slug, row]));
}

// Readwise sometimes fills author with junk, e.g. "Last accessed on"
function cleanAuthor(value) {
  const author = String(value || "").replace(/\s+/g, " ").trim();
  return /^last accessed/i.test(author) ? "" : author;
}

function slugify(value) {
  return String(value || "")
    .normalize("NFKD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 80);
}

function tagNames(tags) {
  return (tags || []).map((tag) => String(tag.name || tag).toLowerCase().replace(/^#/, ""));
}

function shapeBook({ title, author, category, cover, sourceUrl, tags, highlights, sample = false }) {
  const shelfTag = tags.find((tag) => tag.startsWith("shelf-"));
  const shelf = shelfTag ? shelfKey(shelfTag.replace("shelf-", "")) : (category === "articles" ? "articles" : "other");
  const sorted = highlights.slice().sort((a, b) => (a.locationNumber ?? 0) - (b.locationNumber ?? 0));
  return {
    slug: slugify(title),
    title: String(title || "").replace(/\s+/g, " ").trim(),
    author: cleanAuthor(author),
    category,
    cover,
    sourceUrl,
    shelf,
    reading: tags.includes("reading"),
    finished: tags.includes("finished"),
    highlights: sorted,
    sample,
  };
}

// Spines: one line of title and one of author, set vertically. Height fits
// the text (measured: title ≈ 0.5rem a character, author ≈ 0.3rem), up to a
// cap, so long titles are shortened. Thickness grows with highlights.
const SPINE_MAX = 22;

function spineFor(book) {
  let author = book.author.split(/,| and /)[0].replace(/\(.*?\)/g, "").trim();
  if (author.length > 22) author = "";
  const room = Math.floor((SPINE_MAX - 2.25 - author.length * 0.3) / 0.52);
  const title = book.title.length > room ? `${book.title.slice(0, room - 1).trim()}…` : book.title;
  const height = Math.max(title.length * 0.52 + author.length * 0.3 + 2.25, 10 + (book.title.length % 5) * 0.6);
  const width = 2.75 + Math.min(book.highlights.length, 60) * 0.03;
  return { title, author, height: height.toFixed(2), width: width.toFixed(2) };
}

// ——— Readwise API ———

async function fetchReadwise() {
  const results = [];
  let cursor = null;

  do {
    const url = new URL("https://readwise.io/api/v2/export/");
    if (cursor) url.searchParams.set("pageCursor", cursor);

    const page = await Fetch(url.toString(), {
      duration: CACHE_DURATION,
      type: "json",
      fetchOptions: { headers: { Authorization: `Token ${TOKEN}` } },
    });

    results.push(...(page.results || []));
    cursor = page.nextPageCursor;
  } while (cursor);

  return results
    .filter((item) => tagNames(item.book_tags).includes(PUBLISH_TAG))
    .map((item) => shapeBook({
      title: item.readable_title || item.title,
      author: item.author,
      category: item.category,
      // Readwise fills missing covers with its own placeholder icon
      cover: /default-book-icon/.test(item.cover_image_url || "") ? "" : item.cover_image_url,
      sourceUrl: item.source_url,
      tags: tagNames(item.book_tags),
      highlights: (item.highlights || [])
        .filter((h) => !h.is_deleted && !h.is_discard && h.text && !tagNames(h.tags).includes("discard"))
        .map((h) => ({
          text: h.text,
          note: h.note || "",
          location: h.location ? `${h.location_type === "page" ? "Page" : "Location"} ${h.location}` : "",
          locationNumber: Number(h.location) || 0,
          url: h.readwise_url || h.url || "",
        })),
    }));
}

// ——— Sample exports in src/notes (dev only) ———

function parseExport(file) {
  const raw = fs.readFileSync(file, "utf8");
  const meta = (label) => (raw.match(new RegExp(`^- ${label}: (.+)$`, "m")) || [])[1] || "";
  const highlightsBlock = raw.split(/^### Highlights\s*$/m)[1] || "";
  const highlights = [];

  for (const line of highlightsBlock.split("\n")) {
    if (/^- /.test(line)) {
      highlights.push({ text: line.slice(2), note: "", location: "", locationNumber: 0, url: "" });
    } else if (/^\s+- \*\*Note:\*\*/.test(line) && highlights.length) {
      highlights[highlights.length - 1].note = line.replace(/^\s+- \*\*Note:\*\*\s*/, "");
    } else if (/^\s{2}\S/.test(line) && highlights.length) {
      highlights[highlights.length - 1].text += `\n${line.trim()}`;
    }
  }

  for (const h of highlights) {
    const linked = h.text.match(/\s*\(\[(Location|Page)\s(\d+)\]\(([^)]+)\)\)\s*$/);
    const page = h.text.match(/\s*\((Page)\s(\d+)\)\s*$/);
    const view = h.text.match(/\s*\(\[View Highlight\]\(([^)]+)\)\)\s*$/);
    const m = linked || page;
    if (m) {
      h.location = `${m[1]} ${m[2]}`;
      h.locationNumber = Number(m[2]);
      h.url = linked ? linked[3] : "";
      h.text = h.text.replace(m[0], "");
    } else if (view) {
      h.url = view[1];
      h.text = h.text.replace(view[0], "");
    }
  }

  const category = (meta("Category").replace("#", "") || "books").trim();
  return shapeBook({
    title: meta("Full Title") || path.basename(file, ".md"),
    author: meta("Author"),
    category,
    cover: (raw.match(/^!\[\]\(([^)]+)\)/m) || [])[1] || "",
    sourceUrl: meta("URL"),
    tags: category === "books" ? ["shelf-nature"] : [],
    highlights,
    sample: true,
  });
}

function readSamples() {
  if (!fs.existsSync(NOTES_DIR)) return [];
  const files = [];
  for (const dir of fs.readdirSync(NOTES_DIR, { withFileTypes: true })) {
    if (!dir.isDirectory()) continue;
    for (const f of fs.readdirSync(path.join(NOTES_DIR, dir.name))) {
      if (f.endsWith(".md")) files.push(path.join(NOTES_DIR, dir.name, f));
    }
  }
  return files.map(parseExport);
}

// ——— Assemble ———

module.exports = async function () {
  let books = [];
  let source = "none";

  if (TOKEN) {
    try {
      books = await fetchReadwise();
      source = "readwise";
    } catch (error) {
      console.warn(`[library] Readwise fetch failed (${error.message}). Building without it.`);
    }
  } else {
    console.warn("[library] READWISE_TOKEN is not set.");
  }

  if (source !== "readwise" && !IS_PRODUCTION) {
    books = readSamples();
    source = "sample";
    // Exercise the "Reading now" and stamp layouts with sample data
    const pyrocene = books.find((book) => book.slug === "the-pyrocene");
    if (pyrocene) pyrocene.reading = true;
    const fire = books.find((book) => book.slug === "fire");
    if (fire) fire.finished = true;
    console.warn(`[library] Using ${books.length} sample exports from src/notes (dev only).`);
  }

  // Paper books from the shelf, skipping any already in Readwise
  const known = new Set(books.map((book) => book.slug));
  for (const book of await readShelfBooks()) {
    if (!known.has(book.slug)) books.push(book);
  }

  // Unique slugs
  const seen = new Map();
  for (const book of books) {
    const n = (seen.get(book.slug) || 0) + 1;
    seen.set(book.slug, n);
    if (n > 1) book.slug = `${book.slug}-${n}`;
  }

  // Apply hand-edited shelves and status from the CSV
  const overrides = readShelfOverrides();
  const unshelved = [];
  for (const book of books) {
    const row = overrides.get(book.slug);
    if (!row) { if (!book.sample && !book.fromShelf) unshelved.push(book.slug); continue; }
    if (row.shelf) book.shelf = shelfKey(row.shelf);
    if (row.author) book.author = row.author;
    if (row.cover) book.cover = row.cover;
    if (row.order) book.order = Number(row.order);
    const status = (row.status || "").toLowerCase();
    if (status === "reading") book.reading = true;
    if (status === "finished") book.finished = true;
  }
  if (unshelved.length) {
    console.warn(`[library] ${unshelved.length} published book(s) not in library-shelves.csv: ${unshelved.join(", ")}`);
  }

  for (const book of books) book.spine = spineFor(book);

  // Books with an `order` (either CSV) come first on their shelf, lowest
  // number first; the rest follow alphabetically
  const rank = (book) => (Number.isFinite(book.order) ? book.order : Infinity);
  books.sort((a, b) => rank(a) - rank(b) || a.title.localeCompare(b.title));

  const shelves = [...SHELVES, { key: "articles", label: "Articles", zh: "文章" }, { key: "other", label: "Other reading", zh: "雜" }]
    .map((shelf) => ({ ...shelf, books: books.filter((book) => book.shelf === shelf.key) }))
    .filter((shelf) => shelf.books.length);

  return {
    source,
    books,
    reading: books.filter((book) => book.reading),
    shelves,
    highlightCount: books.reduce((sum, book) => sum + book.highlights.length, 0),
  };
};
