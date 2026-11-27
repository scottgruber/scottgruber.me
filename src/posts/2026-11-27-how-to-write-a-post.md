---
title: How to write a post
date: 2026-11-27
draft: true
summary: A template, not a post. Copy this file to start a new one; it never publishes while draft is true.
postTags: ["Web craft"]
---

Copy this file to `src/posts/YYYY-MM-DD-your-slug.md`. The date in the filename is dropped from the URL, so this one would live at `/writing/how-to-write-a-post/`.

## Front matter

- **title:** sentence case.
- **date:** the publish date, `YYYY-MM-DD`.
- **summary:** one or two sentences. It shows on the Writing page and in the feed.
- **postTags:** one or more topics. Use the ones in `src/_data/topics.json` so posts group well: Accessibility, AI and design, Web craft, Design, Field notes.
- **draft:** `true` keeps it out of the published site. Delete the line, or set it to `false`, to publish.

## Writing

Plain Markdown works. Headings start at `##`, because the title is the page’s only `h1`. Mark Chinese with its language, like <span lang="zh-Hant">思高德</span>, so it’s set in Kai and read correctly by screen readers.

> Block quotes get the margin rule.

Code is set in a monospace face: `npm run build`.
