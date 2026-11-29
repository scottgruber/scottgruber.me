// Art-directed features from the local Craft CMS (cms/), for .eleventy.js.
//
// Each feature becomes a virtual post at src/posts/<date>-<slug>.njk, so it
// joins the Markdown posts on /writing/, the topic pages, the feed and the
// pager, at /writing/<slug>/. Its body is built from blocks (see
// src/_includes/blocks/).
//
// Reads Craft's GraphQL API at CRAFT_GRAPHQL_URL and saves
// snapshots/craft-features.json; with Craft stopped, uses that snapshot.

const fs = require("fs");
const path = require("path");

const SNAPSHOT = path.join(__dirname, "..", "snapshots", "craft-features.json");
// Feature images uploaded in Craft (not in git: originals can carry GPS data)
const IMAGES_DIR = "cms/web/uploads/features";

const QUERY = `{
  entries(section: "features") {
    slug title postDate
    ... on feature_Entry {
      lede postTopics marginNote isDraft accentColor layoutVariant stylesheet
      layoutBlocks {
        __typename
        ... on textBlock_Entry { body }
        ... on imageBlock_Entry { image { path alt } caption alignment }
        ... on pullquoteBlock_Entry { quote citation alignment }
        ... on numeralBlock_Entry { numeral label }
        ... on spacerBlock_Entry { spacerSize }
        ... on galleryBlock_Entry { images { path alt } caption alignment }
      }
    }
  }
}`;

async function fetchFeatures(url) {
  const response = await fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ query: QUERY }),
  });
  const json = await response.json();
  if (!response.ok || json.errors) throw new Error(json.message || JSON.stringify(json.errors));
  return json.data.entries;
}

const image = (asset) => (asset ? { src: `file:${IMAGES_DIR}/${asset.path}`, alt: asset.alt || "" } : null);

function shapeBlock(block) {
  const type = block.__typename.replace(/_Entry$/, "");
  return {
    type,
    body: block.body || "",
    image: image(block.image?.[0]),
    images: (block.images || []).map(image),
    caption: block.caption || "",
    alignment: block.alignment || "body",
    quote: block.quote || "",
    citation: block.citation || "",
    numeral: block.numeral || "",
    label: block.label || "",
    size: block.spacerSize || "m",
  };
}

function shapeFeature(entry) {
  const date = String(entry.postDate).slice(0, 10);
  return {
    slug: entry.slug,
    date,
    data: {
      title: entry.title,
      date: new Date(`${date}T00:00:00Z`),
      summary: entry.lede || "",
      postTags: entry.postTopics || [],
      marginNote: entry.marginNote || "",
      draft: Boolean(entry.isDraft),
      accent: entry.accentColor || "seal",
      layoutVariant: entry.layoutVariant || "notebook",
      ...(entry.stylesheet ? { featureStylesheet: entry.stylesheet } : {}),
      blocks: (entry.layoutBlocks || []).map(shapeBlock),
      feature: true,
    },
  };
}

module.exports = async function loadFeatures() {
  const url = process.env.CRAFT_GRAPHQL_URL;
  let entries = null;
  if (url) {
    try {
      entries = await fetchFeatures(url);
      const text = `${JSON.stringify(entries, null, 2)}\n`;
      let current = "";
      try { current = fs.readFileSync(SNAPSHOT, "utf8"); } catch (error) { /* none yet */ }
      if (text !== current) fs.writeFileSync(SNAPSHOT, text);
    } catch (error) {
      console.warn(`[features] Craft unavailable (${error.message}). Using snapshots/craft-features.json.`);
    }
  }
  if (!entries) {
    try { entries = JSON.parse(fs.readFileSync(SNAPSHOT, "utf8")); } catch (error) { entries = []; }
  }
  return entries.map(shapeFeature);
};
