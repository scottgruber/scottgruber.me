# scottgruber.me

Scott Gruber’s personal site: a working notebook of rides, reading, practice and work. Built with [Eleventy](https://www.11ty.dev/) 3 on Andy Clarke’s Eleventy in a Box, and served as static files from Tahiti (nginx).

More detail on structure and conventions is in [CLAUDE.md](CLAUDE.md).

## Develop

```bash
npm ci
```

```bash
npm start
```

The dev server runs at http://localhost:8080. Stop it before a production build: both write to `dist/`.

## Where content lives

Everything you edit is under `src/`. The page each file makes is on the right.

```text
src/
├── posts/                          Writing
│   ├── 2026-11-27-how-to-write-a-post.md   → /writing/how-to-write-a-post/ (draft: copy it to start a post)
│   └── posts.11tydata.js           settings shared by every post (layout, URL, drafts)
├── case-studies/                   Work: one .md per project, listed on /work/ (no page of their own)
│
├── index.md                        → /           home page
├── about.md                        → /about/
├── now.md                          → /now/       update `updated:` when you edit it
├── blog.md                         → /writing/   the list of posts
├── case-studies.md                 → /work/
├── 404.md                          → /404.html
│
├── library.njk                     → /library/                 built from _data (below)
├── library-book.njk                → /library/<book>/          one page per book
├── writing-topics.njk              → /writing/tag/<topic>/
├── bike-tours.njk                  → /bike-tours/
├── practice.njk                    → /practice/
├── practice/chinese.njk            → /practice/chinese/
├── practice/guitar.njk             → /practice/guitar/
├── shengxiao/                      → /shengxiao/ and /shengxiao/<animal>/
├── accessibility.njk, brand.njk, colophon.njk   → /accessibility/, /brand/, /colophon/
│
├── _data/                          content kept as data, not pages
│   ├── library-books.csv           paper books with no Readwise highlights
│   ├── library-shelves.csv         shelf, status, cover and order for Readwise books
│   ├── practice-resources.csv      resources on /practice/chinese/ and /practice/guitar/
│   ├── now.json                    the short "Currently" list on the home page
│   ├── topics.json                 the topics a post can use
│   ├── tours.json                  bike tours on /bike-tours/
│   ├── ride-loops.json             loops and landmarks for "Around Los Angeles"
│   ├── zodiacAnimals.json          zodiac text; zodiac.js has the years
│   └── navigation.json, footer_navigation.json   site menus
│
├── notes/                          sample Readwise exports, used only when there's no token
├── images/                         images, including images/covers/ for book covers
├── _includes/                      layouts and partials (templates, not content)
└── css/, js/, fonts/               styles, scripts and type
```

Outside `src/`, `bike-tours/` at the repo root holds the standalone tour microsites, copied to the site unchanged.

Books mostly come from Readwise, not files: tag a book `publish` there and it appears. See CLAUDE.md, Library.

## Secrets

Copy `.env.example` to `.env` (gitignored) and fill in:

- `READWISE_TOKEN`: the Library, from https://readwise.io/access_token
- `STRAVA_CLIENT_ID`, `STRAVA_CLIENT_SECRET`, `STRAVA_REFRESH_TOKEN`: Around Los Angeles on the Rides page. The refresh token needs the `activity:read` scope; see CLAUDE.md, Rides (Strava).

Without them the build still works: Rides falls back to `snapshots/local-rides.json`, and the Library is empty in production.

## Build

```bash
npm run build
```

Output goes to `dist/`. Checks:

```bash
npm run check:css
```

```bash
npm run check:contrast
```

## Deploy

Tahiti has no Node, so the built site lives on the `deploy` branch, and `/var/www/scottgruber.me/html` on Tahiti is a checkout of that branch.

On your Mac, with a clean working tree:

```bash
npm run deploy:build && git push origin deploy
```

Then on Tahiti:

```bash
cd /var/www/scottgruber.me/html && git pull --ff-only
```

Roll back on Tahiti to the previous deploy with `git reset --hard HEAD~1` in `html/`, or to the old hand-built site with `git switch main`.

Notes:

- The Taiwan tour videos (406 MB) aren’t in git. On the server they’re untracked files in `html/bike-tours/2023/taiwan-huandao/assets/videos/`, which pulls and switches leave alone.
- `airnow.php` reads its key from `/var/www/scottgruber.me/airnow.env`, outside the checkout.
- Server changes are recorded in the devops repo, `servers/tahiti/CHANGELOG.md`.

## Refreshing data

```bash
npm run library:refresh
```

```bash
npm run rides:refresh
```

```bash
npm run routes
```

The first two skip the one-day API cache. `routes` redraws the tour maps from their GPX files.

## Trial: headless Craft CMS (branch `trial-craft`)

Your own books live in a local Craft 5 install in `cms/` (gitignored, run with DDEV), in a Books structure you can drag into order. Eleventy reads them through Craft’s GraphQL API.

```bash
cd cms && ddev start
```

Set a password for the `scott` user, then sign in at http://sg-notebook-cms.ddev.site:30000/admin:

```bash
cd cms && ddev craft users/set-password scott
```

Build from Craft by adding `CRAFT_GRAPHQL_URL=http://sg-notebook-cms.ddev.site:30000/api` to `.env`. Each fetch saves `snapshots/craft-books.json`, which the build uses if DDEV is stopped. Without `CRAFT_GRAPHQL_URL`, the build uses `library-books.csv` as on `main`.

The setup and import are content migrations in `cms/migrations/`.
