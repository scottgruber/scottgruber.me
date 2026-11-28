# Developer’s guide: the notebook CMS

Craft 5, headless, behind scottgruber.me. Craft holds the content you edit; Eleventy (in the repo root) builds every page from Craft’s GraphQL API. Craft runs only on this Mac. Tahiti serves the static `dist/` and never runs Craft.

## Stack

- DDEV project `sg-notebook-cms`, matching Tahiti: nginx, PHP 8.5-FPM, MySQL 8.4.
- `.ddev/nginx_full/nginx-site.conf` is modeled on Tahiti’s Craft vhosts (`~/Git/devops/servers/tahiti/conf/nginx/drjenniferfan.com.conf`): dotfiles 404, only `web/index.php` runs PHP, the same cache lifetimes and upload ceiling. Don’t put DDEV’s generated-file marker text anywhere in it, or DDEV overwrites it.
- Headless mode: the control panel at `/admin` and GraphQL at `/api` (public, read only). No Twig templates.
- `CRAFT_ENVIRONMENT=dev` in `.env` turns on dev mode and admin changes, as on the client sites.

## Start and stop

```bash
ddev start
```

```bash
ddev stop
```

Control panel: https://sg-notebook-cms.ddev.site/admin. Set your password once with `ddev craft users/set-password scott`.

## Sync and build

From the repo root:

```bash
npm run build:fresh
```

That runs `php craft notebook/sync` (Readwise and Strava) and then the production build. Each build that reaches Craft rewrites `snapshots/craft-library.json` and `snapshots/local-rides.json` when the data changed; commit them with the rest. With DDEV stopped, builds use the snapshot.

## Commands (`modules/notebook`)

| Command | What it does |
|---|---|
| `notebook/sync` | Every sync |
| `notebook/sync/readwise` | Books tagged `publish` in Readwise → Books; highlights and Readwise cover refreshed every run |
| `notebook/sync/strava` | Outdoor rides since `--since` → Rides; year, distance, climb and route only. `--fixture=storage/<file>.json` uses a saved activity list |
| `notebook/import/shelves` | One time: the original shelves |
| `notebook/import/books` | One time: `import/library-books.csv` (paper books) |
| `notebook/import/overrides` | One time: `import/library-shelves.csv` onto synced books |
| `notebook/import/feature <file>` | Creates or replaces a feature from `import/features/<file>.json` (blocks and images) |
| `notebook/import/delete-feature <slug>` | Deletes a feature and its block images |
| `notebook/import/tidy-authors` | Drops translators from authors and deletes unused authors |

Run them with `ddev craft <command>`.

## Content model

Created by `migrations/m261128_120000_library_model.php`; the result is in `config/project/` (tracked).

- **Shelves** (Structure): title, slug, `zh`, `aliases`, `intro`. Drag order = shelf order.
- **Authors** (Channel): title, `sortName`.
- **Books** (Channel): `bookAuthors`, `shelf`, `shelfOrder`, `readingStatus`, `finishedYear`, `cover`, `note`, `bookUrl`, `publish`; on the Readwise tab, `readwiseId`, `isbn`, `readwiseCover`, `highlights`.
- **Rides** (Channel): `featured`, `rideTitle`, `caption`, `photos`; on the Strava tab, `stravaId`, `sportType`, `rideYear`, `distanceMeters`, `climbMeters`, `polyline`. Created by `migrations/m261128_130000_rides_model.php`.
- **Features** (Channel): `lede`, `layoutBlocks` (Matrix: `textBlock`, `imageBlock`, `pullquoteBlock`, `numeralBlock`, `spacerBlock`, `galleryBlock`), `postTopics`, `marginNote`, `isDraft`, `accentColor`, `layoutVariant`, `stylesheet`. Created by `migrations/m261128_140000_features_model.php`. Eleventy renders each block type with `src/_includes/blocks/<handle>.html`; add a partial when you add a block type.
- **Covers** volume: `web/uploads/covers/`, tracked in git so builds work anywhere.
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
