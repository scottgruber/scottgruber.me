# Editor’s guide: the notebook CMS

Sign in at https://sg-notebook-cms.ddev.site/admin (start Craft first with `ddev start` in `cms/`). Nothing you change here goes live until you build and deploy the site.

## Books

- **Add a paper book:** Entries → Books → New entry. Give it a title, its authors, a shelf and a cover. Leave the Readwise tab alone. If you later add the same book to Readwise, the sync links it to this entry instead of making a second one.
- **Readwise books** arrive on their own: `npm run cms:sync` copies every Readwise book here with *Publish* off (on, if you tagged it `publish` in Readwise). Switch *Publish* on to show a book on the site. After that, its shelf, status, order, note and year are yours to edit here; the sync only refreshes highlights and the Readwise cover.
- **Order on a shelf:** give books a *Shelf order* number. Numbered books come first, lowest first; the rest follow by title.
- **Order of shelves:** Entries → Shelves, drag them into order.
- **Subtitle** goes under the title on the book’s page. Leave out the colon.
- **Featured** puts a published book under Favorites at the top of /library/. Keep it to the few you’d hand someone first.
- **Year read** groups a book on /library/years/: the year you read it, finished or not, and the latest year if you read it over several. A year only. When it's empty, the Readwise sync fills it from your latest highlight, and the Libby import from your latest loan.
- **Hide a book:** turn *Publish* off.
- **Authors:** Entries → Authors. The *Sort name* (“Clarke, Andy”) sets the order on /library/authors/. If the same person appears twice, move their books to one entry and delete the other.

## Rides

- Rides arrive from Strava with `npm run cms:sync`: outdoor rides only, with the year but never the date.
- **Feature a ride:** open it under Entries → Rides, switch on *Featured*, and add a *Title on the site*, a *Caption* and up to three photos. Its sketch is trimmed at both ends like the loops.
- **Photos:** only public places, nothing near home. Fill in each photo’s alt text in the asset editor. Location data is stripped when the site is built.

## Features

Art-directed writing, built from blocks. Plain posts stay Markdown files in `src/posts/`.

- **New feature:** Entries → Features → New entry. Write a title and lede, then add blocks: Text (Markdown, headings start at `##`), Image, Pull quote, Numeral, Spacer, Gallery.
- **Placement** (images, pull quotes, galleries): with the text, in the margin, wide, or full bleed.
- **Settings tab:** topics (the same five as posts), a margin note, and *Draft* (on: shows in dev builds only).
- **Art direction tab:** accent color, layout (Notebook or Big opener) and an optional stylesheet of its own.
- Restart `npm start` to see feature edits in the dev server.

## Then

From the repo root, `npm run build:fresh` builds the site with your changes. Check it, commit, and deploy as usual.
