# Editor’s guide: the notebook CMS

Sign in at https://sg-notebook-cms.ddev.site/admin (start Craft first with `ddev start` in `cms/`). Nothing you change here goes live until you build and deploy the site.

## Books

- **Add a paper book:** Entries → Books → New entry. Give it a title, its authors, a shelf and a cover. Leave the Readwise tab alone. If you later add the same book to Readwise, the sync links it to this entry instead of making a second one.
- **Readwise books** arrive on their own: tag a book `publish` in Readwise and run `npm run cms:sync`. After that, its shelf, status, order, note and year are yours to edit here; the sync only refreshes highlights and the Readwise cover.
- **Order on a shelf:** give books a *Shelf order* number. Numbered books come first, lowest first; the rest follow by title.
- **Order of shelves:** Entries → Shelves, drag them into order.
- **Year finished** groups a book on /library/years/. A year only.
- **Hide a book:** turn *Publish* off.
- **Authors:** Entries → Authors. The *Sort name* (“Clarke, Andy”) sets the order on /library/authors/. If the same person appears twice, move their books to one entry and delete the other.

## Then

From the repo root, `npm run build:fresh` builds the site with your changes. Check it, commit, and deploy as usual.
