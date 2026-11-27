function getOrder(item) {
  return Number(item.data.order || 0);
}

function sortByOrderAndTitle(left, right) {
  const orderCompare = getOrder(left) - getOrder(right);
  if (orderCompare !== 0) {
    return orderCompare;
  }

  return (left.data.title || "").localeCompare(right.data.title || "");
}

function getFeaturedItems(collection, glob) {
  return collection
    .getFilteredByGlob(glob)
    .filter((item) => item.data.featured)
    .sort(sortByOrderAndTitle)
    .slice(0, 3);
}

module.exports = function brandPortalFeature(eleventyConfig) {
  eleventyConfig.addPassthroughCopy({
    "src/downloads/brand-portal": "downloads/brand-portal"
  });

  eleventyConfig.addCollection("brandPortalPages", (collection) => {
    return collection.getFilteredByGlob("./src/brand-portal/*.md").sort(sortByOrderAndTitle);
  });

  eleventyConfig.addCollection("brandPortalAssets", (collection) => {
    return collection.getFilteredByGlob("./src/brand-portal/assets/*.md").sort(sortByOrderAndTitle);
  });

  eleventyConfig.addCollection("brandPortalSocialItems", (collection) => {
    return collection.getFilteredByGlob("./src/brand-portal/social/*.md").sort(sortByOrderAndTitle);
  });

  eleventyConfig.addCollection("brandPortalDocuments", (collection) => {
    return collection.getFilteredByGlob("./src/brand-portal/documents/*.md").sort(sortByOrderAndTitle);
  });

  eleventyConfig.addCollection("featuredBrandPortalAssets", (collection) => {
    return getFeaturedItems(collection, "./src/brand-portal/assets/*.md");
  });

  eleventyConfig.addCollection("featuredBrandPortalSocialItems", (collection) => {
    return getFeaturedItems(collection, "./src/brand-portal/social/*.md");
  });

  eleventyConfig.addCollection("featuredBrandPortalDocuments", (collection) => {
    return getFeaturedItems(collection, "./src/brand-portal/documents/*.md");
  });
};
