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
├── posts/                          Writing (Markdown); art-directed features come from Craft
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
├── library.njk                     → /library/                 by topic; books come from Craft (below)
├── library-authors.njk             → /library/authors/         by author
├── library-years.njk               → /library/years/           by year read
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
│   ├── practice-resources.csv      resources on /practice/chinese/ and /practice/guitar/
│   ├── now.json                    the short "Currently" list on the home page
│   ├── topics.json                 the topics a post can use
│   ├── tours.json                  bike tours on /bike-tours/
│   ├── ride-loops.json             loops and landmarks for "Around Los Angeles"
│   ├── zodiacAnimals.json          zodiac text; zodiac.js has the years
│   └── navigation.json, footer_navigation.json   site menus
│
├── notes/                          sample Readwise exports, used only when there's no Craft data
├── images/                         images
├── _includes/                      layouts and partials (templates, not content)
│   └── blocks/                     one partial per Craft feature block
└── css/, js/, fonts/               styles, scripts and type
```

Outside `src/`:

```text
cms/                                Craft CMS, headless, run with DDEV on this Mac only
├── modules/notebook/               the sync and import commands (php craft notebook/…)
├── config/project/                 the content model (sections, fields), tracked in git
├── web/uploads/covers/             book covers uploaded in Craft, tracked in git
└── docs/                           developers_guide.md and editors-guide.md
lib/craft-features.js               loads Craft features as virtual posts in src/posts/
snapshots/                          last good data from Craft, committed
bike-tours/                         standalone tour microsites, copied to the site unchanged
docs/post-ideas.md                  write-ups waiting to be written
```

The library is edited in Craft. `npm run cms:sync` copies every Readwise book in, highlights and all, with *Publish* off unless it's tagged `publish` in Readwise; switch *Publish* on in Craft to show a book. Paper books are added in Craft by hand. See `cms/docs/editors-guide.md`.

## Secrets

Copy `.env.example` to `.env` (gitignored) and fill in:

- `CRAFT_GRAPHQL_URL`: the local Craft API, `http://sg-notebook-cms.ddev.site/api`

`READWISE_TOKEN` and the Strava keys live in `cms/.env` now: only Craft's sync talks to Readwise and Strava. The Strava refresh token needs the `activity:read` scope; see CLAUDE.md, Rides.

Without them the build still works: the Library uses `snapshots/craft-library.json` and Rides uses `snapshots/local-rides.json`.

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

Start Craft, pull in Readwise and Strava, then build:

```bash
cd cms && ddev start
```

```bash
npm run build:fresh
```

```bash
npm run routes
```

`build:fresh` runs `npm run cms:sync` and then `npm run build`. `routes` redraws the tour maps from their GPX files.

## Craft CMS (cms/)

Craft is the editing desk; Eleventy still builds every page. Craft runs only on this Mac, in DDEV, on the same stack as Tahiti (nginx, PHP 8.5, MySQL 8.4). Tahiti stays static.

```bash
cd cms && ddev start
```

Craft is headless and has no front end, so https://sg-notebook-cms.ddev.site/ redirects to the control panel. The two addresses that matter:

- Control panel: https://sg-notebook-cms.ddev.site/admin. It sends you to the login page, which is right.
- GraphQL API: https://sg-notebook-cms.ddev.site/api. It answers queries; Eleventy reads it here.

How the build reads Craft, and how to add new content, is in `cms/docs/developers_guide.md`. The first time, set a password for the `scott` user:

```bash
cd cms && ddev craft users/set-password scott
```

The database is the only copy of what you edit in Craft, so back it up now and then (`ddev snapshot` inside `cms/`). More in `cms/docs/developers_guide.md`.
