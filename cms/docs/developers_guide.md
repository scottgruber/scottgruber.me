# Developer’s guide: the notebook CMS

Craft 5, headless, behind scottgruber.me. Craft holds the content you edit; Eleventy (in the repo root) builds every page from Craft’s GraphQL API. Craft runs only on this Mac. Tahiti serves the static `dist/` and never runs Craft.

## Stack

- DDEV project `sg-notebook-cms`, matching Tahiti: nginx, PHP 8.5-FPM, MySQL 8.4.
- `.ddev/nginx_full/nginx-site.conf` is modeled on Tahiti’s Craft vhosts (`~/Git/devops/servers/tahiti/conf/nginx/drjenniferfan.com.conf`): dotfiles 404, only `web/index.php` runs PHP, the same cache lifetimes and upload ceiling. Don’t put DDEV’s generated-file marker text anywhere in it, or DDEV overwrites it.
- Headless mode: the control panel at `/admin` and GraphQL at `/api` (public, read only). No Twig templates, so nginx redirects `/` to `/admin`.
- `CRAFT_ENVIRONMENT=dev` in `.env` turns on dev mode and admin changes, as on the client sites.

## Start and stop

```bash
ddev start
```

```bash
ddev stop
```

Control panel: https://sg-notebook-cms.ddev.site/admin. Set your password once with `ddev craft users/set-password scott`.

To test a bigger library without publishing anything, `LIBRARY_PREVIEW=read npm run build` shows every book with a Year read. It needs Craft running and never writes the snapshot. Serve the result with the `dist` entry in `.claude/launch.json` (http://localhost:8081). Run a normal build before deploying.

## Sync and build

From the repo root:

```bash
npm run build:fresh
```

That runs `php craft notebook/sync` (Readwise and Strava) and then the production build. Each build that reaches Craft rewrites `snapshots/craft-library.json` and `snapshots/local-rides.json` when the data changed; commit them with the rest. With DDEV stopped, builds use the snapshot.

## How Eleventy reads Craft

Craft never renders a page. Eleventy asks Craft's GraphQL API for data while it builds, then writes static HTML to `dist/`.

```text
Readwise, Strava ─ npm run cms:sync ─▶ Craft ─ GraphQL (/api) ─▶ Eleventy ─▶ dist/
                                          you edit here    │
                                                           └─▶ snapshots/*.json (committed)
```

Three files do the asking. Each sends one POST with a GraphQL query to `CRAFT_GRAPHQL_URL` (set in the repo root's `.env`):

| File | Reads | Runs | Snapshot |
|---|---|---|---|
| `src/_data/library.js` | Shelves, Authors, Books | every build, as global data `library` | `snapshots/craft-library.json` |
| `src/_data/localRides.js` | Rides | every build, as global data `localRides` | `snapshots/local-rides.json` |
| `lib/craft-features.js` | Features and their blocks | once, when `.eleventy.js` starts | `snapshots/craft-features.json` |

- **Craft is never required.** When the fetch works, the file rewrites its snapshot if the data changed. When Craft is stopped, it reads the snapshot instead and logs a warning. Commit the snapshots: they are what a build on a fresh checkout uses.
- **The API is public and read only.** It uses Craft's Public schema, so no token is needed. Only sections and volumes listed in that schema can be queried.
- **Try a query** in the control panel under GraphQL → GraphiQL. Paste the `QUERY` from any of the three files to see exactly what Eleventy gets.
- **Images:** the API returns asset paths, not URLs. Covers become `file:cms/web/uploads/covers/<path>`, and the `cover`, `ridePhoto` and `featureImage` shortcodes in `.eleventy.js` resize them into `dist/`. Nothing in `dist/` points at `ddev.site`.

### Seeing your edits

| What you edited in Craft | Dev server (`npm start`) | Production |
|---|---|---|
| A book, shelf, author or ride | Save any file in `src/` to trigger a rebuild, or restart | `npm run build` |
| A feature | Restart `npm start` (features load at startup) | `npm run build` |
| Something in Readwise or Strava | `npm run cms:sync` first, then as above | `npm run build:fresh` |

Then commit the changed snapshots and deploy as usual (`npm run deploy:build`).

### Adding content

- **A new book, ride caption, feature, shelf:** add or edit the entry in the control panel. Nothing in the code changes. Books need *Publish* on, and features need *Draft* off to reach a production build.
- **A new field on an existing section** (say, a subtitle on Books):
  1. Add the field in a content migration (see Changing the model), or in the control panel, and commit `config/project/`.
  2. Add the field's handle to the `QUERY` in the matching file above (`library.js`, `localRides.js` or `craft-features.js`).
  3. Map it in that file's shaping function (`fromCraft()` in `library.js`, `normalize()` in `localRides.js`, `shapeFeature()` in `craft-features.js`).
  4. Use it in the template (`src/_includes/layouts/…`).
  5. Build with Craft running so the snapshot picks it up, and commit the snapshot.
- **A new feature block type:** add its entry type to the `layoutBlocks` Matrix, add a `... on <handle>_Entry { … }` fragment to the query in `lib/craft-features.js`, map its fields in `shapeBlock()`, and add `src/_includes/blocks/<handle>.html`.
- **A whole new section** (say, Bookmarks):
  1. Create the section, entry type and fields in a content migration.
  2. Add the section to the Public schema (Settings → GraphQL → Schemas → Public, or in the migration, as the rides and features migrations do). Without this the API returns nothing for it.
  3. Write `src/_data/<name>.js` modeled on `library.js`: fetch, save a snapshot, fall back to it.
  4. Add a page in `src/` that uses that data.
- **Ordinary posts and pages** don't involve Craft at all: they're Markdown in `src/`. See the content tree in the repo's `README.md`.

## Claude and Craft MCP

Craft 5.12 includes an MCP server, which lets an AI assistant use Craft's own tools. It's set up for Claude Code in local mode only:

```bash
claude mcp add --scope local craft -- sh -c 'cd ~/Sites/scottgruber.me/cms && exec ddev craft mcp/serve --user=scott'
```

- It runs over stdin/stdout through DDEV, as the `scott` user, only while DDEV is running. Nothing listens on the web, and Craft's MCP settings stay off, so nothing reaches project config or production.
- Craft Solo has a single admin user, so the limits live in Claude Code: `.claude/settings.json` in the repo root allows reading, allows creating drafts, asks before each entry edit, and denies deleting, applying drafts, configuration, plugins, project config, caches, the queue and permissions. The written rules are in the repo's `CLAUDE.md`.
- Review Claude's drafts in the control panel and apply them yourself.
- To remove it: `claude mcp remove craft -s local`.

## Commands (`modules/notebook`)

| Command | What it does |
|---|---|
| `notebook/sync` | Every sync |
| `notebook/sync/readwise` | Every Readwise book → Books, *Publish* on only if tagged `publish` (articles only when tagged); highlights and Readwise cover refreshed every run; the cover is downloaded into the Readwise covers volume when its URL changes |
| `notebook/sync/strava` | Outdoor rides since `--since` → Rides; year, distance, climb and route only. `--fixture=storage/<file>.json` uses a saved activity list |
| `notebook/import/shelves` | One time: the original shelves |
| `notebook/import/books` | One time: `import/library-books.csv` (paper books) |
| `notebook/import/overrides` | One time: `import/library-shelves.csv` onto synced books |
| `notebook/import/feature <file>` | Creates or replaces a feature from `import/features/<file>.json` (blocks and images) |
| `notebook/import/delete-feature <slug>` | Deletes a feature and its block images |
| `notebook/import/libby <file>` | Libby loans from `import/libby/<file>` (gitignored) → Books: matches get an ISBN and a later Year read; the rest come in unpublished. `--dry-run` first |
| `notebook/import/shelf-suggestions <file>` | Applies a reviewed CSV in `import/` (columns `title`, `subtitle`, `shelf`, `practice`, `published`, `featured`, …, `slug`; `other` means no shelf, practice is `chinese`, `guitar`, both or blank, the switches are `yes` or blank, a missing column is left alone). Without `--replace` it only fills empty shelves and switches things on; with it, every book matches its row. Lists each change; `--dry-run` first |
| `notebook/import/tidy-authors` | Drops translators from authors and deletes unused authors |

Run them with `ddev craft <command>`.

## Content model

Created by `migrations/m261128_120000_library_model.php`; the result is in `config/project/` (tracked).

- **Shelves** (Structure): title, slug, `zh`, `aliases`, `intro`. Drag order = shelf order.
- **Authors** (Channel): title, `sortName`.
- **Books** (Channel): `bookAuthors`, `shelf`, `shelfOrder`, `practice` (Chinese, Guitar: lists the book on that practice page), `featured` (Favorites at the top of `/library/`), `subtitle` (under the title on the book's page; suggestions from `node scripts/lookup-subtitles.js`, which asks Open Library), `readingStatus`, `readYear`, `cover`, `note`, `bookUrl`, `publish`; on the Readwise tab, `readwiseId`, `isbn`, `readwiseCover`, `readwiseCoverImage` (the local copy, and the books' thumbnail), `highlights`.
- **Rides** (Channel): `featured`, `rideTitle`, `caption`, `photos`; on the Strava tab, `stravaId`, `sportType`, `rideYear`, `distanceMeters`, `climbMeters`, `polyline`. Created by `migrations/m261128_130000_rides_model.php`.
- **Features** (Channel): `lede`, `layoutBlocks` (Matrix: `textBlock`, `imageBlock`, `pullquoteBlock`, `numeralBlock`, `spacerBlock`, `galleryBlock`), `postTopics`, `marginNote`, `isDraft`, `accentColor`, `layoutVariant`, `stylesheet`. Created by `migrations/m261128_140000_features_model.php`. Eleventy renders each block type with `src/_includes/blocks/<handle>.html`; add a partial when you add a block type.
- **Covers** volume: `web/uploads/covers/`, tracked in git so builds work anywhere.
- **Readwise covers** volume: `web/uploads/readwise-covers/`, gitignored. The sync fills it and can fill it again; without it, the build downloads the cover URLs. Created by `migrations/m261129_090000_readwise_cover_images.php`.
- **Feature images** volume: `web/uploads/features/`, gitignored like ride photos.
- **Ride photos** volume: `web/uploads/rides/`, gitignored (originals can carry GPS data; the site re-encodes them without metadata). Time Machine is their backup.

`authors` is a reserved handle on entries, hence `bookAuthors`.

## Changing the model

Make the change in a new content migration (`ddev craft migrate/create <name>`), run `ddev craft migrate/all`, and commit the migration with the `config/project/` changes it produces. Field edits in the control panel also write `config/project/`; commit those too.

## Backups

The database is the only copy of what you’ve typed into Craft (notes, orders, years). Take a snapshot before risky changes and now and then:

```bash
ddev snapshot
```

`ddev snapshot restore` lists and restores them. They live in `.ddev/db_snapshots/` (not in git; Time Machine covers them).

## Secrets

The repo is public. `READWISE_TOKEN` and the Strava keys live in `cms/.env` (gitignored). Never commit `.env`, `config/license.key` or `storage/`.
