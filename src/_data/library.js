// The library: books, shelves and authors from the local Craft CMS (cms/).
//
// Craft holds every book. Every Readwise book is copied in by
// `npm run cms:sync` (php craft notebook/sync), highlights and all, and only
// books with Publish on reach the site or the snapshot; paper
// books are added in Craft by hand. Shelf, status, order, note, cover and
// year are edited in Craft. See cms/docs/developers_guide.md.
//
// With CRAFT_GRAPHQL_URL set (in .env) and DDEV running, this reads Craft's
// GraphQL API and saves the result to snapshots/craft-library.json. With
// Craft stopped or unset, the build uses that committed snapshot, so it never
// needs Craft or Readwise to run.
//
// With neither, dev builds fall back to the sample exports in src/notes/ so
// the pages can be designed; production builds show an empty library.

const fs = require("fs");
const path = require("path");

try { process.loadEnvFile(path.join(__dirname, "..", "..", ".env")); } catch (error) { /* no .env */ }

const IS_PRODUCTION = process.env.ELEVENTY_ENV === "production";
const NOTES_DIR = path.join(__dirname, "..", "notes");
const CRAFT_URL = process.env.CRAFT_GRAPHQL_URL;
const SNAPSHOT = path.join(__dirname, "..", "..", "snapshots", "craft-library.json");
// Covers uploaded in Craft live in its Covers volume, tracked in git.
// The sync's copies of Readwise covers live beside it, not in git; on a
// fresh checkout they're missing and the build downloads the cover URL.
const ROOT = path.join(__dirname, "..", "..");
const COVERS_DIR = "cms/web/uploads/covers";
const READWISE_COVERS_DIR = "cms/web/uploads/readwise-covers";

const QUERY = `{
  shelves: entries(section: "shelves", orderBy: "lft") {
    slug title
    ... on shelf_Entry { zh intro }
  }
  books: entries(section: "books", orderBy: "title") {
    slug title
    ... on book_Entry {
      subtitle
      readwiseId isbn shelfOrder readingStatus readYear readwiseCover note publish featured practice
      bookAuthors { slug title ... on author_Entry { sortName } }
      shelf { slug }
      cover { path }
      readwiseCoverImage { path }
      bookUrl { url }
      highlights { text note location locationNumber url }
    }
  }
}`;

// LIBRARY_PREVIEW=read shows every book with a Year read, published or not,
// to test the site with a bigger library. It needs Craft running and never
// writes the snapshot, so nothing unpublished reaches git.
const PREVIEW_READ = process.env.LIBRARY_PREVIEW === "read";
const shown = (book) => book.publish || (PREVIEW_READ && Boolean(book.readYear));

// Books with no shelf, and the label for them
const OTHER_SHELF = { key: "other", label: "Other reading", zh: "雜" };

async function fetchCraft() {
  const response = await fetch(CRAFT_URL, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ query: QUERY }),
  });
  const json = await response.json();
  if (!response.ok || json.errors) throw new Error(json.message || JSON.stringify(json.errors));
  // Only what the site shows goes into the committed snapshot
  json.data.books = json.data.books.filter(shown);
  if (PREVIEW_READ) {
    console.warn(`[library] Preview: ${json.data.books.length} books with Publish on or a Year read. Snapshot not saved.`);
    return json.data;
  }
  const text = `${JSON.stringify(json.data, null, 2)}\n`;
  let current = "";
  try { current = fs.readFileSync(SNAPSHOT, "utf8"); } catch (error) { /* none yet */ }
  if (text !== current) {
    fs.mkdirSync(path.dirname(SNAPSHOT), { recursive: true });
    fs.writeFileSync(SNAPSHOT, text);
  }
  return json.data;
}

function readSnapshot() {
  try { return JSON.parse(fs.readFileSync(SNAPSHOT, "utf8")); } catch (error) { return null; }
}

function joinNames(names) {
  if (names.length < 3) return names.join(" and ");
  return `${names.slice(0, -1).join(", ")} and ${names[names.length - 1]}`;
}

function fromCraft(entry) {
  const authors = (entry.bookAuthors || []).map((a) => ({ slug: a.slug, name: a.title, sortName: a.sortName || a.title }));
  const highlights = (entry.highlights || [])
    .filter((h) => h.text)
    .map((h) => ({ text: h.text, note: h.note || "", location: h.location || "", locationNumber: Number(h.locationNumber) || 0, url: h.url || "" }))
    .sort((a, b) => a.locationNumber - b.locationNumber);
  const local = entry.readwiseCoverImage?.[0]?.path ? `${READWISE_COVERS_DIR}/${entry.readwiseCoverImage[0].path}` : "";
  const cover = entry.cover?.[0]?.path ? `file:${COVERS_DIR}/${entry.cover[0].path}`
    : local && fs.existsSync(path.join(ROOT, local)) ? `file:${local}`
    : (entry.readwiseCover || "");
  const book = {
    slug: entry.slug,
    title: entry.title,
    subtitle: entry.subtitle || "",
    author: joinNames(authors.map((a) => a.name)),
    authors,
    category: entry.shelf?.[0]?.slug === "articles" ? "articles" : "books",
    cover,
    sourceUrl: entry.bookUrl?.url || "",
    shelf: entry.shelf?.[0]?.slug || OTHER_SHELF.key,
    reading: entry.readingStatus === "reading",
    finished: entry.readingStatus === "finished",
    readYear: Number(entry.readYear) || null,
    practice: entry.practice || [],
    featured: Boolean(entry.featured),
    note: entry.note || "",
    highlights,
    // Not linked to Readwise: a book from the shelf at home
    fromShelf: !entry.readwiseId,
    sample: false,
  };
  if (Number.isFinite(Number(entry.shelfOrder)) && entry.shelfOrder !== null) book.order = Number(entry.shelfOrder);
  return book;
}

// Readwise sometimes fills author with junk, e.g. "Last accessed on"
function cleanAuthor(value) {
  const author = String(value || "").replace(/\s+/g, " ").trim();
  return /^last accessed/i.test(author) ? "" : author;
}

function slugify(value) {
  return String(value || "")
    .normalize("NFKD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 80);
}

// Sample exports only
function shapeSample({ title, author, category, cover, sourceUrl, highlights }) {
  const name = cleanAuthor(author);
  return {
    slug: slugify(title),
    title: String(title || "").replace(/\s+/g, " ").trim(),
    author: name,
    authors: name ? [{ slug: slugify(name), name, sortName: name }] : [],
    category,
    cover,
    sourceUrl,
    shelf: category === "articles" ? "articles" : "nature",
    reading: false,
    finished: false,
    readYear: null,
    practice: [],
    featured: false,
    note: "",
    highlights: highlights.slice().sort((a, b) => (a.locationNumber ?? 0) - (b.locationNumber ?? 0)),
    fromShelf: false,
    sample: true,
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
  return shapeSample({
    title: meta("Full Title") || path.basename(file, ".md"),
    author: meta("Author"),
    category,
    cover: (raw.match(/^!\[\]\(([^)]+)\)/m) || [])[1] || "",
    sourceUrl: meta("URL"),
    highlights,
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
  let data = null;
  let source = "none";

  if (CRAFT_URL) {
    try {
      data = await fetchCraft();
      source = "craft";
    } catch (error) {
      if (PREVIEW_READ) throw new Error(`[library] LIBRARY_PREVIEW needs Craft running (${error.message}).`);
      console.warn(`[library] Craft unavailable (${error.message}). Using snapshots/craft-library.json.`);
    }
  }
  if (!data && (data = readSnapshot())) source = "snapshot";

  let books = [];
  let shelfList = [];
  if (data) {
    books = data.books.filter(shown).map(fromCraft);
    shelfList = data.shelves.map((shelf) => ({ key: shelf.slug, label: shelf.title, zh: shelf.zh || "", intro: shelf.intro || "" }));
  } else if (!IS_PRODUCTION) {
    books = readSamples();
    source = "sample";
    shelfList = [{ key: "nature", label: "Nature and climate", zh: "自然" }, { key: "articles", label: "Articles", zh: "文章" }];
    // Exercise the "Reading now" and stamp layouts with sample data
    const pyrocene = books.find((book) => book.slug === "the-pyrocene");
    if (pyrocene) pyrocene.reading = true;
    const fire = books.find((book) => book.slug === "fire");
    if (fire) { fire.finished = true; fire.readYear = 2025; }
    console.warn(`[library] Using ${books.length} sample exports from src/notes (dev only).`);
  } else {
    console.warn("[library] No Craft and no snapshot: the library is empty.");
  }

  for (const book of books) book.spine = spineFor(book);

  // Books with a shelf order come first on their shelf, lowest number first;
  // the rest follow alphabetically
  const rank = (book) => (Number.isFinite(book.order) ? book.order : Infinity);
  const byTitle = (a, b) => a.title.localeCompare(b.title);
  books.sort((a, b) => rank(a) - rank(b) || byTitle(a, b));

  // By topic (the default view)
  const shelves = [...shelfList, OTHER_SHELF]
    .map((shelf) => ({ ...shelf, books: books.filter((book) => book.shelf === shelf.key) }))
    .filter((shelf) => shelf.books.length);

  // By author, A–Z by sort name; a book with two authors is under both
  const authorMap = new Map();
  for (const book of books) {
    for (const author of book.authors) {
      if (!authorMap.has(author.slug)) authorMap.set(author.slug, { ...author, books: [] });
      authorMap.get(author.slug).books.push(book);
    }
  }
  const authors = [...authorMap.values()]
    .map((author) => ({ ...author, books: author.books.slice().sort(byTitle) }))
    .sort((a, b) => a.sortName.localeCompare(b.sortName));

  // By year read (finished or not), newest first; books with no year go last
  const yearList = [...new Set(books.map((book) => book.readYear).filter(Boolean))].sort((a, b) => b - a);
  const years = yearList.map((year) => ({ key: String(year), label: String(year), books: books.filter((book) => book.readYear === year).sort(byTitle) }));
  const undated = books.filter((book) => !book.readYear).sort(byTitle);
  if (undated.length) years.push({ key: "undated", label: "Undated", books: undated });

  if (source !== "craft") console.log(`[library] ${books.length} book(s) from ${source}.`);

  // Books ticked for /practice/chinese/ and /practice/guitar/, by title
  const practice = Object.fromEntries(["chinese", "guitar"].map((key) => [key, books.filter((book) => book.practice.includes(key)).sort(byTitle)]));

  return {
    source,
    books,
    reading: books.filter((book) => book.reading),
    // Scott's most important books, by title, for Favorites on /library/
    featured: books.filter((book) => book.featured).sort(byTitle),
    practice,
    shelves,
    authors,
    years,
    highlightCount: books.reduce((sum, book) => sum + book.highlights.length, 0),
  };
};
