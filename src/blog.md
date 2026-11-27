---
layout: layouts/feed.html
title: Writing
metaDesc: Notes by Scott Gruber on accessibility, web craft, design, and AI coding for designers.
pageStylesheet: writing
pagination:
  data: collections.blog
  size: 20
  generatePageOnEmptyData: true
paginationPrevText: Newer
paginationNextText: Older
permalink: 'writing{% if pagination.pageNumber > 0 %}/page/{{ pagination.pageNumber + 1 }}{% endif %}/index.html'
---
