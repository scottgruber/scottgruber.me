const markdownIt = require("markdown-it");
const features = require("./features.json");

// Filters
const dateFilter = require("./src/filters/date-filter.js");
const md = markdownIt({ html: true });
const isProduction = process.env.ELEVENTY_ENV === "production";

function stripHtml(value) {
  return String(value || "")
    .replace(/<style[\s\S]*?<\/style>/gi, " ")
    .replace(/<script[\s\S]*?<\/script>/gi, " ")
    .replace(/<[^>]+>/g, " ")
    .replace(/\s+/g, " ")
    .trim();
}

function createExcerpt(value, maxLength = 280) {
  const text = stripHtml(value);

  if (!text || text.length <= maxLength) {
    return text;
  }

  const truncated = text.slice(0, maxLength);
  const lastSpace = truncated.lastIndexOf(" ");

  if (lastSpace <= Math.floor(maxLength * 0.6)) {
    return `${truncated.trim()}…`;
  }

  return `${truncated.slice(0, lastSpace).trim()}…`;
}

function escapeXml(value) {
  return String(value || "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&apos;");
}

function minifyHtmlOutput(content, outputPath) {
  if (!isProduction || !outputPath || !outputPath.endsWith(".html")) {
    return content;
  }

  return content
    .replace(/<!--(?!\[if[\s\S]*?endif\]-->)[\s\S]*?-->/g, "")
    // Collapse, never delete: a space between inline tags is a word break
    .replace(/>\s+</g, "> <")
    .replace(/\n{2,}/g, "\n")
    .trim();
}

// Book covers: Readwise links to covers on Amazon and other CDNs. Download
// each one at build time, resize it and serve it from this site, so visitors
// never load images from a third party. Downloads are cached in .cache/ for
// 30 days. Covers uploaded in Craft come as file:cms/web/uploads/covers/…,
// and paths such as /images/book.jpg are under src/. If a cover can't be
// fetched, nothing is shown.
// Files are named after the book, e.g. /img/covers/bloodlands-240.webp.
function imageInput(src) {
  // file:cms/… is a path from the repo root (uploads in Craft)
  return /^https?:\/\//.test(src) ? src
    : src.startsWith("file:") ? `./${src.slice(5)}`
    : `./src${src.startsWith("/") ? "" : "/"}${src}`;
}

async function coverImage(src, sizes = "7rem", className = "", name = "") {
  if (!src) return "";
  const Image = require("@11ty/eleventy-img");
  try {
    const metadata = await Image(imageInput(src), {
      widths: [120, 240, 480],
      formats: ["webp"],
      outputDir: "./dist/img/covers/",
      urlPath: "/img/covers/",
      filenameFormat: (id, source, width, format) => `${name || id}-${width}.${format}`,
      cacheOptions: { duration: "30d", directory: ".cache" }
    });
    return Image.generateHTML(metadata, {
      alt: "",
      ...(className ? { class: className } : {}),
      decoding: "async",
      loading: "lazy",
      sizes
    });
  } catch (error) {
    console.warn(`[cover] Skipped ${src}: ${error.message}`);
    return "";
  }
}

// Photos from Craft (rides and features). Re-encoding to WebP drops all
// metadata, so no location or camera data reaches the site.
function photoShortcode(folder, widths) {
  return async function (src, alt = "", sizes = "100vw", name = "") {
    if (!src) return "";
    const Image = require("@11ty/eleventy-img");
    try {
      const metadata = await Image(imageInput(src), {
        widths,
        formats: ["webp"],
        outputDir: `./dist/img/${folder}/`,
        urlPath: `/img/${folder}/`,
        filenameFormat: (id, source, width, format) => `${name || id}-${width}.${format}`
      });
      return Image.generateHTML(metadata, { alt, decoding: "async", loading: "lazy", sizes });
    } catch (error) {
      console.warn(`[photo] Skipped ${src}: ${error.message}`);
      return "";
    }
  };
}

module.exports = async function(eleventyConfig) {
  try { process.loadEnvFile(".env"); } catch (error) { /* no .env */ }

  eleventyConfig.addAsyncShortcode("cover", coverImage);
  eleventyConfig.addAsyncShortcode("ridePhoto", photoShortcode("rides", [320, 640, 1280]));
  eleventyConfig.addAsyncShortcode("featureImage", photoShortcode("writing", [480, 960, 1600, 2400]));

  // Art-directed features from Craft become virtual posts in src/posts/, so
  // they share /writing/, topics, the feed and the pager with Markdown posts
  const loadFeatures = require("./lib/craft-features.js");
  for (const feature of await loadFeatures()) {
    const hidden = feature.data.draft && isProduction;
    eleventyConfig.addTemplate(`posts/${feature.date}-${feature.slug}.njk`, `{% include "partials/feature-blocks.html" %}`, {
      ...feature.data,
      layout: "layouts/post.html",
      pageStylesheet: "writing",
      permalink: hidden ? false : `/writing/${feature.slug}/`,
      eleventyExcludeFromCollections: hidden,
    });
  }

  // Filters
  eleventyConfig.addFilter("dateFilter", dateFilter);
  eleventyConfig.addFilter("json", (value) => JSON.stringify(value));
  eleventyConfig.addFilter("excerpt", (content, maxLength = 280) => {
    return createExcerpt(content, maxLength);
  });
  eleventyConfig.addFilter("markdown", (content) => {
    if (!content) {
      return "";
    }

    return md.render(content);
  });
  eleventyConfig.addFilter("xmlEscape", (content) => {
    return escapeXml(content);
  });

  // Notebook helpers
  eleventyConfig.addFilter("split", (value, separator) => String(value || "").split(separator).filter((part) => part.trim()));
  eleventyConfig.addFilter("min", (values) => Math.min(...values).toFixed(2));
  eleventyConfig.addFilter("findBy", (items, key, value) => (items || []).find((item) => item[key] === value));
  eleventyConfig.addFilter("routeEnd", (d, which) => {
    const points = String(d || "").match(/[ML]-?[\d.]+ -?[\d.]+/g) || [];
    const point = which === "end" ? points[points.length - 1] : points[0];
    return point ? point.slice(1).split(" ").map(Number) : [0, 0];
  });
  eleventyConfig.addFilter("where", (items, key, value) => (items || []).filter((item) => String(item[key] || "").toLowerCase() === String(value).toLowerCase()));
  eleventyConfig.addFilter("readingTime", (content) => {
    const words = String(content || "").replace(/<[^>]+>/g, " ").split(/\s+/).filter(Boolean).length;
    return Math.max(1, Math.round(words / 230));
  });
  eleventyConfig.addFilter("isoDate", (date) => new Date(date).toISOString().slice(0, 10));
  eleventyConfig.addFilter("withoutSlug", (items, slug) => (items || []).filter((item) => item.page.fileSlug !== slug));
  eleventyConfig.addFilter("num", (value) => Number(value).toLocaleString("en-US"));
  eleventyConfig.addFilter("head", (items, count) => (items || []).slice(0, count));
  eleventyConfig.addFilter("pad", (value, width = 3) => String(value).padStart(width, "0"));
  eleventyConfig.addFilter("whereData", (items, key, value) => (items || []).filter((item) => item.data[key] === value));
  eleventyConfig.addFilter("host", (value) => {
    const url = String(value || "");
    if (url.startsWith("/")) return `scottgruber.me${url}`.replace(/\/$/, "");
    try { return new URL(url).host.replace(/^www\./, ""); } catch (error) { return url; }
  });

  eleventyConfig.addTransform("optimizeHtml", (content, outputPath) => {
    return minifyHtmlOutput(content, outputPath);
  });

  // Passthrough copy
  eleventyConfig.addPassthroughCopy("src/css");
  eleventyConfig.addPassthroughCopy("src/js");
  eleventyConfig.addPassthroughCopy({ "src/fonts": "fonts" });
  eleventyConfig.addPassthroughCopy("src/images");

  // Standalone microsites, copied byte for byte (never templated)
  eleventyConfig.addPassthroughCopy({ "bike-tours": "bike-tours" });

  if (features.blog) {
    const blogPlugin = require("./feature-packs/blog/plugin.js");
    blogPlugin(eleventyConfig);
  }

  if (features.brandPortal) {
    const brandPortalPlugin = require("./feature-packs/brand-portal/plugin.js");
    brandPortalPlugin(eleventyConfig);
  }

  if (features.caseStudies) {
    const caseStudiesPlugin = require("./feature-packs/case-studies/plugin.js");
    caseStudiesPlugin(eleventyConfig);
  }

  if (features.changelog) {
    const changelogPlugin = require("./feature-packs/changelog/plugin.js");
    changelogPlugin(eleventyConfig);
  }

  if (features.faqs) {
    const faqsPlugin = require("./feature-packs/faqs/plugin.js");
    faqsPlugin(eleventyConfig);
  }

  if (features.navigationMenus) {
    const navigationMenusPlugin = require("./feature-packs/navigation-menus/plugin.js");
    navigationMenusPlugin(eleventyConfig);
  }

  if (features.portfolio) {
    const portfolioPlugin = require("./feature-packs/portfolio/plugin.js");
    portfolioPlugin(eleventyConfig);
  }

  if (features.services) {
    const servicesPlugin = require("./feature-packs/services/plugin.js");
    servicesPlugin(eleventyConfig);
  }

  if (features.testimonials) {
    const testimonialsPlugin = require("./feature-packs/testimonials/plugin.js");
    testimonialsPlugin(eleventyConfig);
  }

  if (features.team) {
    const teamPlugin = require("./feature-packs/team/plugin.js");
    teamPlugin(eleventyConfig);
  }

  // Use .eleventyignore, not .gitignore
  eleventyConfig.setUseGitIgnore(false);

  // Directory structure
  return {
    markdownTemplateEngine: "njk",
    dataTemplateEngine: "njk",
    htmlTemplateEngine: "njk",
    dir: {
      input: "src",
      output: "dist"
    }
  };
};
