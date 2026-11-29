# scottgruber.me

Personal site on Eleventy 3, built from Andy Clarke's "Eleventy in a Box" boilerplate. Brand direction: "field notebook + seal". The plan and brand board live at `/brand/` (`src/brand.njk`).

## Commands

- `npm start`: dev server at http://localhost:8080
- `npm run build`: clean production build to `dist/`
- `npm run check:css`: boilerplate CSS conventions
- `npm run check:contrast`: every brand text pair must pass WCAG AA (palette in `src/_data/palette.js`)

## Structure

- Input `src/`, output `dist/`. Apache serves `dist/`.
- `bike-tours/` holds standalone microsites, **copied through unchanged** (see `.eleventy.js`). Don’t template or minify them; `scripts/minify-dist-css.js` only touches `dist/css/`.
- The zodiac (`/shengxiao/`) is built from `src/_data/zodiacAnimals.json` (text), `src/_data/zodiac.js` (years and the current animal; add Lunar New Year dates as years pass) and `src/_includes/zodiac/*.svg` (artwork). The original pages are archived, untracked, in `design-ref/shengxiao-original/`.
- Brand layer: `src/css/notebook.css`, on top of the boilerplate's `src/css/critical.css` tokens. Per-page sheets load through `pageStylesheet` front matter.
- Grid: the boilerplate's 4+5 compound grid (`--grid-4-5`), never a 12-column grid. `data-layout="notebook"` puts `.margin-note` in `a1 / b2` and the body in `a2 / a4`.
- Palette values live in two places, `critical.css` and `src/_data/palette.js`. Keep them in step.

## House rules (from the boilerplate's AGENTS.md, with one change)

- **American English**, not British. This overrides AGENTS.md.
- Semantic HTML, plain CSS, vanilla JS, inline SVG.
- CSS: alphabetical properties, no indentation, closing brace on the last property line, individual transform properties, shallow selectors.
- Parent-based class names (`items-entries` / `item-entry`), not BEM.
- Sentence-case headings. Curly quotes in copy.
- Respect `prefers-reduced-motion`. Put `lang="zh-Hant"` on every Chinese run.

## Craft CMS (cms/)

- Craft 5 runs headless in DDEV (`cms/`, project `sg-notebook-cms`) on this Mac only, on Tahiti's stack: nginx (`cms/.ddev/nginx_full/nginx-site.conf`, modeled on Tahiti's Craft vhosts), PHP 8.5, MySQL 8.4. Tahiti never runs it.
- Eleventy reads Craft's public, read-only GraphQL API at `CRAFT_GRAPHQL_URL` (`http://sg-notebook-cms.ddev.site/api`). Each fetch saves a committed snapshot in `snapshots/`, which builds use when Craft is stopped. A build never needs Craft, Readwise or Strava.
- `cms/modules/notebook` holds the commands: `notebook/sync` (Readwise, and Strava later), `notebook/import/*` (the one-time CSV import), `notebook/import/tidy-authors`. `npm run cms:sync` runs the sync; `npm run build:fresh` syncs, then builds.
- Schema changes are content migrations in `cms/migrations/`, and project config in `cms/config/project/` is tracked. The database holds the content and is the only copy: back it up with `ddev snapshot`.
- The repo is public. Never commit `cms/.env`, `cms/config/license.key` or anything from `cms/storage/`.

## Craft MCP (local only)

- Claude reaches Craft through Craft 5.12's MCP server, run locally: `ddev craft mcp/serve --user=scott`, registered as `craft` in Scott's local Claude config (`~/.claude.json`, not in the repo). It needs DDEV running. The HTTP servers at `/mcp` stay off; never turn them on, since that setting lives in project config and would deploy.
- Craft Solo has one user, an admin, so Craft can't restrict Claude. `.claude/settings.json` does: reads are allowed, creating drafts is allowed, editing or creating entries asks Scott every time, and deleting, applying drafts or revisions, configuration, caches, queue, system status, plugins, project config and permissions are denied. Don't work around a denial with console commands or SQL.
- Prefer drafts: create a draft, edit it, and let Scott apply it in the control panel.
- Take `ddev snapshot` before any batch of writes.
- Never edit fields the syncs own: `highlights`, `readwiseCover`, `readwiseId`, and the Strava tab on Rides.
- Schema changes stay content migrations in `cms/migrations/`, never MCP configuration tools.
- Recurring imports (Readwise, Strava, future APIs) belong in `notebook/sync`, not MCP. MCP is for checking and tidying what they produce.

## Library (Craft + Readwise)

- **Featured** books (the Rides lightswitch, reused) show under Favorites at the top of `/library/` and say “A favorite” on their page.
- **Subtitle** is its own field: titles stay short for spines and lists, and the subtitle shows under the title on the book's page and in Favorites. Readwise and Libby don't provide subtitles; `node scripts/lookup-subtitles.js` suggests them from Open Library (titles, authors and ISBNs only, cached in `.cache/openlibrary/`) into `cms/import/subtitles.csv` (gitignored) for review.
- Reviewing in bulk: `cms/import/shelf-suggestions.csv` (gitignored, for Modern CSV) lists every book with its subtitle, shelf, practice, published and featured; `notebook/import/shelf-suggestions … --replace` applies it.
- Topics (Shelves, in order): History, China and Taiwan, Languages (all language learning, Chinese included), Ideas and politics, Science and nature, Design and code (programming and art too), Music and guitar, Cycling, sport and health, Food and wine, Fiction and thrillers, Articles. Books with none show as “Other reading”.
- Sections: **Shelves** (Structure; drag order is shelf order on `/library/`; each has aliases), **Authors** (Channel, with a sort name), **Books** (Channel). A book links one shelf and its authors.
- `notebook/sync/readwise` copies every Readwise book into Books (articles only when tagged `publish`), keyed by `readwiseId`. Highlights and the Readwise cover URL are refreshed every run; everything else (title, authors, shelf, status, order, note, year, publish) is filled once and is Scott's after that. A new book starts with Publish on only if it's tagged `publish` in Readwise; Craft holds the whole reading record and the site shows only published books. A new book whose title slug is taken gets the author added (`the-spanish-civil-war-helen-graham`).
- `notebook/import/libby <file>` adds Libby loans from a timeline export in `cms/import/libby/` (gitignored: it's a full loan history). Titles match by ISBN, or else by the title before any subtitle plus an author name in common. A match gets its ISBN and a later Year read; anything else becomes an unpublished, unlinked book with its Libby cover. `--dry-run` reports without saving. Magazines are skipped.
- **Year read** (`readYear`) is the year Scott read a book, finished or not; the latest year if he read it over several. The Readwise sync fills it when empty from the latest highlight, and the Libby import from the latest loan.
- A book with no `readwiseId` isn't linked to Readwise (a paper book). If the same book later appears in Readwise, the sync links it (ASIN = ISBN, or the same title slug) instead of duplicating it.
- Book slugs are title-based and must not change: they're the `/library/<slug>/` URLs. ISBN is an optional field, never a URL.
- `src/_data/library.js` reads Craft (or `snapshots/craft-library.json`) and builds three views: by topic (`/library/`), by author (`/library/authors/`), by year read (`/library/years/`, from `readYear`: the year read, finished or not; every published book, undated ones last). On a shelf, books with a shelf order come first, lowest first; the rest follow by title.
- Covers uploaded in Craft live in `cms/web/uploads/covers/` (tracked) and reach the `cover` shortcode as `file:cms/web/uploads/covers/…`. The sync also downloads each Readwise cover into `cms/web/uploads/readwise-covers/` (gitignored, about 57 MB; field `readwiseCoverImage`, the books' thumbnail in the control panel), only when the URL changes. Order of preference: uploaded cover, then that local copy, then the cover URL, which the build downloads (a fresh checkout has no local copies). Either way they're served from this site.
- With no Craft and no snapshot, dev builds use the sample exports in `src/notes/` and show a "Sample data" notice.

## Practice

- `/practice/`, `/practice/chinese/` and `/practice/guitar/` list published books ticked in the book's **Practice** field in Craft (Chinese, Guitar), as `library.practice.chinese` and `.guitar`.
- Resources and communities come from `src/_data/practice-resources.csv` (columns: practice, type, name, url, note; practice is `chinese` or `guitar`). The section stays hidden until the file has rows.

## Writing

- Posts are Markdown in `src/posts/`, named `YYYY-MM-DD-slug.md`, and published at `/writing/<slug>/`. Start from the draft `src/posts/2026-11-27-how-to-write-a-post.md`.
- `draft: true` shows a post in dev builds only. Topics come from `src/_data/topics.json`, and each topic has a page at `/writing/tag/<topic>/`.
- **Features** are art-directed posts written in Craft (Entries → Features) from blocks: text (Markdown), image, pull quote, numeral, spacer, gallery. `lib/craft-features.js` loads them when `.eleventy.js` starts (restart `npm start` to see Craft edits) and adds each as a virtual post at `src/posts/<date>-<slug>.njk`, so it shares `/writing/<slug>/`, topics, the feed and the pager with Markdown posts. Blocks render through `src/_includes/blocks/<type>.html` onto the notebook grid by placement: with the text, margin (`.margin-note`), wide (`.wide`) or full bleed (`.full-bleed`). Per-feature accent (seal, indigo, ink), layout variant and optional stylesheet come from Craft. The Draft switch works like `draft: true`. Snapshot: `snapshots/craft-features.json`.
- Feature images live in `cms/web/uploads/features/` (gitignored) and go through the `featureImage` shortcode, which strips metadata.
- `src/filters/date-filter.js` formats dates in UTC, because Eleventy reads front-matter dates as UTC midnight.

## Now

- `/now/` is `src/now.md`: a Markdown narrative. Update `updated:` in its front matter when you edit it.
- The short "Currently" list on the home page comes from `src/_data/now.json` and links to `/now/`.

## Rides (Craft + Strava)

- "Around Los Angeles" on `/bike-tours/` comes from `src/_data/localRides.js`, which reads Craft's Rides section through GraphQL. It shows the regular loops, totals by year, featured rides and big days.
- `notebook/sync/strava` (in `npm run cms:sync`) copies outdoor rides since `--since` (default 2025-01-01, keep it in step with `since` in `ride-loops.json`) into Rides, keyed by `stravaId`. It keeps only the year, distance, climb, sport and summary polyline; never a date or time. In Craft, Scott sets `featured`, `rideTitle`, `caption` and `photos`.
- Strava keys live in `cms/.env`: `STRAVA_CLIENT_ID`, `STRAVA_CLIENT_SECRET`, `STRAVA_REFRESH_TOKEN`. The refresh token must have the `activity:read` scope; the one on Strava's API settings page only has `read`. Get one by authorizing at `https://www.strava.com/oauth/authorize?client_id=ID&response_type=code&redirect_uri=http://localhost&approval_prompt=force&scope=activity:read`, then exchanging the `code` at `https://www.strava.com/oauth/token` with `grant_type=authorization_code`.
- Strava rotates refresh tokens. The newest is kept in `cms/storage/strava-token.json`, tied to the `.env` token it came from, so a new `.env` token always takes over.
- `ddev craft notebook/sync/strava --fixture=storage/<file>.json` syncs from a saved activity list instead of the API, for testing.
- Loops and landmarks live in `src/_data/ride-loops.json`. Landmarks must be public places, never near home. Each drawn route, loops and featured rides alike, drops its first and last `trimMiles`. Featured rides are keyed by a hash, never the Strava ID. "Big days" show only the month.
- Ride photos live in `cms/web/uploads/rides/`, which is gitignored (the repo is public and originals can carry GPS data). The `ridePhoto` shortcode re-encodes them to WebP, which drops all metadata.
- Each build that reaches Craft saves `snapshots/local-rides.json` (committed; page data only, no routes or dates). Without Craft, the build uses that snapshot. A Craft copy with fewer rides than the snapshot is ignored until a full sync; `RIDES_FROM_CRAFT=1` forces it for testing without saving.

## Deploy (Tahiti, git pull)

- Tahiti has no Node, so the `deploy` branch holds the built site at its root. `/var/www/scottgruber.me/html` on Tahiti is a checkout of `deploy`; nginx's root stays `html/`.
- `npm run deploy:build` (clean tree required) builds, then commits `dist/` to `deploy` through a worktree at `.deploy/`. Then `git push origin deploy`, and on Tahiti `git pull --ff-only` in `html/`.
- Deploy commits are all mode 644 so Tahiti's 750/640 sweep never dirties the checkout. The Taiwan tour videos (406 MB, gitignored) are left out; on the server they're untracked files that git leaves alone.
- `airnow.php` reads `/var/www/scottgruber.me/airnow.env` (the parent of the web root), which is outside the checkout.
