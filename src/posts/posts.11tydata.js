// Posts live at /writing/<slug>/. A post with `draft: true` shows in dev
// builds (stamped "Draft") but is never written or listed in production.
const isProduction = process.env.ELEVENTY_ENV === "production";

module.exports = {
  layout: "layouts/post.html",
  pageStylesheet: "writing",
  eleventyComputed: {
    permalink: (data) => (data.draft && isProduction ? false : `/writing/${data.page.fileSlug.replace(/^\d{4}-\d{2}-\d{2}-/, "")}/`),
    eleventyExcludeFromCollections: (data) => Boolean(data.draft && isProduction),
  },
};
