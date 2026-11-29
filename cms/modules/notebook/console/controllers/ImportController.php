<?php

namespace modules\notebook\console\controllers;

use Craft;
use craft\console\Controller;
use craft\elements\Entry;
use craft\helpers\Console;
use modules\notebook\Library;
use yii\console\ExitCode;

/**
 * One-time import of the library as it was before Craft: the shelf list
 * from src/_data/library.js and the two hand-edited CSVs, copied into
 * cms/import/. Safe to run again: it skips what’s already there.
 *
 *   php craft notebook/import/shelves     the shelves, in their old order
 *   php craft notebook/import/books       library-books.csv (paper books)
 *   php craft notebook/import/overrides   library-shelves.csv, applied to
 *                                         Readwise books already synced
 *   php craft notebook/import/libby <file> Libby loans (see actionLibby)
 *
 * Run them in that order, with notebook/sync/readwise between books and
 * overrides.
 */
class ImportController extends Controller
{
    /** For libby: report what would change, save nothing. */
    public bool $dryRun = false;

    /** For shelf-suggestions: make each book match the CSV, not just fill empty shelves. */
    public bool $replace = false;

    public function options($actionID): array
    {
        return [...parent::options($actionID), ...match ($actionID) {
            'libby' => ['dryRun'],
            'shelf-suggestions' => ['dryRun', 'replace'],
            default => [],
        }];
    }

    /** As SHELVES and SHELF_ALIASES were in src/_data/library.js. */
    private const SHELVES = [
        ['history', 'History', '歷史', 'prehistory, world-history'],
        ['china', 'China and Taiwan', '中國與台灣', 'taiwan, chinese'],
        ['ideas', 'Ideas and politics', '思想', 'politics'],
        ['nature', 'Nature and climate', '自然', 'climate, fire'],
        ['design', 'Design and the web', '設計', 'web'],
        ['music', 'Music and guitar', '音樂', 'guitar'],
        ['cycling', 'Cycling and sport', '單車', 'sport, sports'],
        ['fiction', 'Fiction and thrillers', '小說', 'thrillers, mystery'],
        ['articles', 'Articles', '文章', ''],
    ];

    public function actionShelves(): int
    {
        $entries = Craft::$app->getEntries();
        $section = $entries->getSectionByHandle('shelves');
        $type = $entries->getEntryTypeByHandle('shelf');
        foreach (self::SHELVES as [$slug, $title, $zh, $aliases]) {
            if (Entry::find()->section('shelves')->status(null)->slug($slug)->exists()) {
                continue;
            }
            $shelf = new Entry(['sectionId' => $section->id, 'typeId' => $type->id, 'title' => $title, 'slug' => $slug]);
            $shelf->setFieldValues(['zh' => $zh, 'aliases' => $aliases]);
            Craft::$app->getElements()->saveElement($shelf) ?: $this->stderr("Shelf not saved: $title\n", Console::FG_RED);
        }
        $this->stdout('Shelves: ' . Entry::find()->section('shelves')->count() . "\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    public function actionBooks(): int
    {
        $count = 0;
        foreach ($this->csv('library-books.csv') as $row) {
            $slug = Library::slug($row['title']);
            if (Entry::find()->section('books')->status(null)->slug($slug)->exists()) {
                continue;
            }
            $book = Library::newBook();
            $book->title = $row['title'];
            $book->slug = $slug;
            $this->apply($book, $row);
            if ($row['note'] ?? '') {
                $book->setFieldValue('note', $row['note']);
            }
            if ($row['url'] ?? '') {
                $book->setFieldValue('bookUrl', ['type' => 'url', 'value' => $row['url']]);
            }
            if (Craft::$app->getElements()->saveElement($book)) {
                $count++;
            } else {
                $this->stderr("Not saved: {$row['title']} " . json_encode($book->getErrors()) . "\n", Console::FG_RED);
            }
        }
        $this->stdout("Paper books: $count added.\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    public function actionOverrides(): int
    {
        $applied = 0;
        $missing = [];
        foreach ($this->csv('library-shelves.csv') as $row) {
            $book = Entry::find()->section('books')->status(null)->slug($row['slug'])->one();
            if (!$book) {
                $missing[] = $row['slug'];
                continue;
            }
            $this->apply($book, $row, true);
            Craft::$app->getElements()->saveElement($book) ? $applied++ : $this->stderr("Not saved: {$row['slug']}\n", Console::FG_RED);
        }
        $this->stdout("Overrides: $applied applied.\n", Console::FG_GREEN);
        if ($missing) {
            $this->stdout('Not in Craft (not tagged publish in Readwise?): ' . implode(', ', $missing) . "\n", Console::FG_YELLOW);
        }
        return ExitCode::OK;
    }

    /**
     * Creates or replaces a feature from a JSON file in import/features/:
     *
     *   {"title": "…", "slug": "…", "date": "2026-03-22", "lede": "…",
     *    "topics": ["Design"], "marginNote": "…", "draft": true,
     *    "accent": "seal", "layout": "notebook",
     *    "blocks": [{"type": "textBlock", "body": "…"},
     *               {"type": "imageBlock", "image": "file.jpg", "alt": "…", "caption": "…", "alignment": "wide"}, …]}
     *
     * Image files are read from import/features/. Handy for porting a
     * Markdown post into blocks; after that, edit the feature in Craft.
     *
     *   php craft notebook/import/feature building-drjenniferfan.json
     */
    public function actionFeature(string $file): int
    {
        $dir = Craft::getAlias('@root/import/features/');
        $spec = json_decode(file_get_contents($dir . $file), true, 512, JSON_THROW_ON_ERROR);
        $entries = Craft::$app->getEntries();

        $feature = Entry::find()->section('features')->status(null)->slug($spec['slug'])->one();
        if (!$feature) {
            $feature = new Entry(['sectionId' => $entries->getSectionByHandle('features')->id, 'typeId' => $entries->getEntryTypeByHandle('feature')->id]);
            $feature->slug = $spec['slug'];
        }
        $feature->title = $spec['title'];
        $feature->postDate = new \DateTime($spec['date'] . ' 12:00:00', new \DateTimeZone('UTC'));
        $feature->setFieldValues([
            'lede' => $spec['lede'] ?? '',
            'postTopics' => $spec['topics'] ?? [],
            'marginNote' => $spec['marginNote'] ?? '',
            'isDraft' => (bool)($spec['draft'] ?? true),
            'accentColor' => $spec['accent'] ?? 'seal',
            'layoutVariant' => $spec['layout'] ?? 'notebook',
            'stylesheet' => $spec['stylesheet'] ?? '',
        ]);

        $blocks = ['sortOrder' => [], 'entries' => []];
        foreach ($spec['blocks'] as $i => $block) {
            $key = 'new' . ($i + 1);
            $fields = array_diff_key($block, array_flip(['type', 'image', 'images', 'alt']));
            foreach (['image' => 'image', 'images' => 'images'] as $from => $to) {
                if (!empty($block[$from])) {
                    $ids = [];
                    foreach ((array)$block[$from] as $n => $name) {
                        $id = Library::importCover($dir . $name, $spec['slug'] . '-' . ($i + 1) . '-' . ($n + 1), 'featureImages');
                        if ($id && !empty($block['alt'])) {
                            $asset = Craft::$app->getAssets()->getAssetById($id);
                            $asset->alt = is_array($block['alt']) ? ($block['alt'][$n] ?? '') : $block['alt'];
                            Craft::$app->getElements()->saveElement($asset);
                        }
                        $id && $ids[] = $id;
                    }
                    $fields[$to] = $ids;
                }
            }
            $blocks['sortOrder'][] = $key;
            $blocks['entries'][$key] = ['type' => $block['type'], 'fields' => $fields];
        }
        $feature->setFieldValue('layoutBlocks', $blocks);

        if (!Craft::$app->getElements()->saveElement($feature)) {
            $this->stderr('Not saved: ' . json_encode($feature->getErrors()) . "\n", Console::FG_RED);
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $this->stdout("Feature saved: {$feature->title} (" . count($spec['blocks']) . " blocks)\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /**
     * Deletes a feature and the images in its blocks.
     *
     *   php craft notebook/import/delete-feature block-test
     */
    public function actionDeleteFeature(string $slug): int
    {
        $feature = Entry::find()->section('features')->status(null)->slug($slug)->one();
        if (!$feature) {
            $this->stderr("No feature with the slug $slug.\n", Console::FG_YELLOW);
            return ExitCode::OK;
        }
        $elements = Craft::$app->getElements();
        foreach ($feature->getFieldValue('layoutBlocks')->status(null)->all() as $block) {
            foreach (['image', 'images'] as $handle) {
                if ($block->getFieldLayout()->getFieldByHandle($handle)) {
                    foreach ($block->getFieldValue($handle)->all() as $asset) {
                        $elements->deleteElement($asset, true);
                    }
                }
            }
        }
        $elements->deleteElement($feature, true);
        $this->stdout("Deleted: {$feature->title}\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    /**
     * Adds Libby loans to the library, from a Libby timeline export saved in
     * import/libby/ (gitignored: it's a full loan history).
     *
     *   php craft notebook/import/libby libby/libbytimeline-all-loans.json --dry-run
     *
     * Magazines are skipped. Loans are grouped by title; the latest loan
     * gives the year (Los Angeles time). A title already in Craft (same
     * ISBN, or else the same title before any subtitle) gets its ISBN if it
     * had none, and its Year read if that's empty or earlier. Anything else
     * becomes a new book, unpublished and not linked to Readwise, with its
     * Libby cover downloaded into the Readwise covers volume. Titles that
     * could be more than one Craft book are listed and left alone. Safe to
     * run again with a newer export.
     */
    public function actionLibby(string $file): int
    {
        $path = Craft::getAlias('@root/import/') . $file;
        $loans = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['timeline'] ?? [];
        $la = new \DateTimeZone('America/Los_Angeles');

        $titles = [];
        foreach ($loans as $loan) {
            if (($loan['cover']['format'] ?? '') === 'magazine' || empty($loan['title']['text'])) {
                continue;
            }
            $loan['title']['text'] = html_entity_decode($loan['title']['text'], ENT_QUOTES | ENT_HTML5);
            $loan['author'] = html_entity_decode((string)($loan['author'] ?? ''), ENT_QUOTES | ENT_HTML5);
            $key = $this->shortKey($loan['title']['text']);
            $year = (int)(new \DateTime('@' . intdiv((int)$loan['timestamp'], 1000)))->setTimezone($la)->format('Y');
            $t = $titles[$key] ?? ['year' => 0, 'isbn' => ''];
            if ($year >= $t['year']) {
                $t = ['title' => trim($loan['title']['text']), 'author' => (string)($loan['author'] ?? ''), 'cover' => (string)($loan['cover']['url'] ?? ''), 'year' => $year, 'isbn' => $t['isbn']];
            }
            $t['isbn'] = $t['isbn'] ?: (string)($loan['isbn'] ?? '');
            $titles[$key] = $t;
        }

        $byIsbn = $byKey = [];
        foreach (Entry::find()->section('books')->status(null)->all() as $book) {
            if ($isbn = (string)$book->getFieldValue('isbn')) {
                $byIsbn[$isbn][] = $book;
            }
            $byKey[$this->shortKey($book->title)][] = $book;
        }

        $elements = Craft::$app->getElements();
        $created = $updated = 0;
        $ambiguous = [];
        foreach ($titles as $key => $t) {
            // Same ISBN, or else same short title and an author name in common
            $matches = ($t['isbn'] !== '' ? ($byIsbn[$t['isbn']] ?? []) : [])
                ?: array_values(array_filter($byKey[$key] ?? [], fn(Entry $book) => $this->sharesAuthor($t['author'], $book)));
            if (count($matches) > 1) {
                $ambiguous[] = $t['title'];
                continue;
            }

            if ($book = $matches[0] ?? null) {
                $changed = false;
                if ($t['isbn'] !== '' && !(string)$book->getFieldValue('isbn')) {
                    $book->setFieldValue('isbn', $t['isbn']);
                    $changed = true;
                }
                if ((int)$book->getFieldValue('readYear') < $t['year']) {
                    $book->setFieldValue('readYear', $t['year']);
                    $changed = true;
                }
                if ($changed) {
                    $updated++;
                    $this->dryRun || $elements->saveElement($book) || $this->stderr("Not saved: {$book->title}\n", Console::FG_RED);
                }
                continue;
            }

            $created++;
            if ($this->dryRun) {
                continue;
            }
            $slug = Library::slug($t['title']);
            if (Entry::find()->section('books')->status(null)->slug($slug)->exists()) {
                $slug .= '-' . Library::slug($t['author'] ?: 'libby');
            }
            $book = Library::newBook();
            $book->title = $t['title'];
            $book->slug = $slug;
            $book->setFieldValues(['publish' => false, 'readYear' => $t['year'], 'isbn' => $t['isbn'], 'readwiseCover' => $t['cover']]);
            if ($t['author'] !== '') {
                $book->setFieldValue('bookAuthors', Library::authorIds($t['author']));
            }
            if ($t['cover'] !== '' && ($assetId = Library::importCover($t['cover'], $slug, 'readwiseCovers'))) {
                $book->setFieldValue('readwiseCoverImage', [$assetId]);
            }
            if ($elements->saveElement($book)) {
                $byKey[$key][] = $book;
            } else {
                $this->stderr("Not saved: {$t['title']} " . json_encode($book->getErrors()) . "\n", Console::FG_RED);
            }
        }

        $verb = $this->dryRun ? 'Would add' : 'Added';
        $this->stdout(count($titles) . " Libby titles. $verb $created new books (unpublished); " . ($this->dryRun ? 'would update' : 'updated') . " $updated already in Craft.\n", Console::FG_GREEN);
        foreach ($ambiguous as $title) {
            $this->stdout("  More than one book could be “{$title}”. Left alone.\n", Console::FG_YELLOW);
        }
        return ExitCode::OK;
    }

    /**
     * Applies a reviewed CSV in import/ to books' topics, practice and
     * switches. Columns: slug, shelf (a shelf slug or alias, or “other” for
     * none), practice (“chinese”, “guitar”, both separated by a space, or
     * blank), published and featured (“yes” or blank), subtitle; the other
     * columns are for reading. A column that's missing is left alone.
     *
     * Without --replace, only books with no shelf get one, a subtitle only
     * fills an empty one, and practice, published and featured are only
     * switched on, never off. With --replace, each book is made to match its
     * row: “other” clears the shelf, and a blank practice, published,
     * featured or subtitle clears it.
     * Changes are listed, and --dry-run saves nothing.
     *
     *   php craft notebook/import/shelf-suggestions shelf-suggestions.csv --replace --dry-run
     */
    public function actionShelfSuggestions(string $file): int
    {
        $changed = $same = 0;
        $problems = [];
        foreach ($this->csv($file) as $row) {
            $slug = trim($row['slug'] ?? '');
            $book = Entry::find()->section('books')->status(null)->slug($slug)->one();
            if (!$book) {
                $problems[] = "No book with the slug “{$slug}”";
                continue;
            }

            // Shelf
            $name = strtolower(trim($row['shelf'] ?? ''));
            $current = $book->getFieldValue('shelf')->status(null)->one();
            $target = $current;
            if ($name === 'other') {
                $this->replace && $target = null;
            } elseif ($name !== '') {
                $shelf = Library::shelfFor($name);
                if (!$shelf) {
                    $problems[] = "{$slug}: no shelf called “{$name}”";
                    continue;
                }
                ($this->replace || !$current) && $target = $shelf;
            }

            // Practice
            $currentPractice = array_map(fn($o) => $o->value, iterator_to_array($book->getFieldValue('practice')));
            $wanted = array_values(array_intersect(['chinese', 'guitar'], preg_split('/[\s,]+/', strtolower(trim($row['practice'] ?? '')), -1, PREG_SPLIT_NO_EMPTY)));
            $unknown = array_diff(preg_split('/[\s,]+/', strtolower(trim($row['practice'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), ['chinese', 'guitar']);
            if ($unknown) {
                $problems[] = "{$slug}: unknown practice “" . implode(' ', $unknown) . '”';
            }
            $targetPractice = $this->replace ? $wanted : array_values(array_unique([...$currentPractice, ...$wanted]));
            sort($targetPractice);
            $sortedCurrent = $currentPractice;
            sort($sortedCurrent);

            // Published and featured switches
            $switches = [];
            foreach (['published' => 'publish', 'featured' => 'featured'] as $column => $handle) {
                if (!array_key_exists($column, $row)) {
                    continue;
                }
                $on = in_array(strtolower(trim($row[$column])), ['yes', 'y', 'x', 'true', '1'], true);
                $was = (bool)$book->getFieldValue($handle);
                $want = $this->replace ? $on : ($was || $on);
                if ($want !== $was) {
                    $switches[$handle] = $want;
                }
            }

            // Subtitle
            if (array_key_exists('subtitle', $row)) {
                $subtitle = trim($row['subtitle']);
                $was = (string)$book->getFieldValue('subtitle');
                $want = $this->replace ? $subtitle : ($was !== '' ? $was : $subtitle);
                if ($want !== $was) {
                    $switches['subtitle'] = $want;
                }
            }

            $shelfChanged = ($current?->id) !== ($target?->id);
            $practiceChanged = $targetPractice !== $sortedCurrent;
            if (!$shelfChanged && !$practiceChanged && !$switches) {
                $same++;
                continue;
            }
            $changed++;
            $what = [];
            $shelfChanged && $what[] = ($current?->slug ?? 'other') . ' → ' . ($target?->slug ?? 'other');
            $practiceChanged && $what[] = 'practice ' . (implode(' ', $sortedCurrent) ?: 'none') . ' → ' . (implode(' ', $targetPractice) ?: 'none');
            foreach ($switches as $handle => $on) {
                $what[] = $handle === 'subtitle'
                    ? ($on === '' ? 'subtitle removed' : "subtitle “{$on}”")
                    : ($handle === 'publish' ? 'published' : $handle) . ($on ? ' on' : ' off');
            }
            $this->stdout("  {$book->title}: " . implode('; ', $what) . "\n");
            if (!$this->dryRun) {
                $book->setFieldValues(['shelf' => $target ? [$target->id] : [], 'practice' => $targetPractice, ...$switches]);
                Craft::$app->getElements()->saveElement($book) || $this->stderr("Not saved: {$book->title}\n", Console::FG_RED);
            }
        }
        $this->stdout(($this->dryRun ? 'Would change' : 'Changed') . " $changed books; $same already match" . ($this->replace ? '' : ' or were left alone (no --replace)') . ".\n", Console::FG_GREEN);
        foreach ($problems as $problem) {
            $this->stdout("  $problem\n", Console::FG_YELLOW);
        }
        return $problems ? ExitCode::DATAERR : ExitCode::OK;
    }

    /** Whether a book shares an author name (3+ letters) with an author string; true if either has none. */
    private function sharesAuthor(string $author, Entry $book): bool
    {
        $words = fn(string $s) => preg_match_all('/\p{L}{3,}/u', mb_strtolower($s), $m) ? $m[0] : [];
        $theirs = $words($author);
        $ours = $words(implode(' ', array_map(fn($a) => $a->title, $book->getFieldValue('bookAuthors')->status(null)->all())));
        return !$theirs || !$ours || array_intersect($theirs, $ours);
    }

    /** A title's slug before any subtitle, for matching across sources. */
    private function shortKey(string $title): string
    {
        return Library::slug(preg_split('/\s*[:(]/', $title)[0]);
    }

    /**
     * Drops translators from books’ authors, then deletes authors that no
     * book links to any more.
     */
    public function actionTidyAuthors(): int
    {
        $elements = Craft::$app->getElements();
        foreach (Entry::find()->section('books')->status(null)->all() as $book) {
            $authors = $book->getFieldValue('bookAuthors')->status(null)->all();
            $keep = array_filter($authors, fn($a) => !preg_match('/\((translator|translated by)\)$/i', $a->title));
            if (count($keep) !== count($authors)) {
                $book->setFieldValue('bookAuthors', array_map(fn($a) => $a->id, array_values($keep)));
                $elements->saveElement($book);
                $this->stdout("Tidied: {$book->title}\n");
            }
        }
        foreach (Entry::find()->section('authors')->status(null)->all() as $author) {
            if (!Entry::find()->section('books')->status(null)->relatedTo(['targetElement' => $author, 'field' => 'bookAuthors'])->exists()) {
                $elements->deleteElement($author);
                $this->stdout("Deleted unused author: {$author->title}\n");
            }
        }
        return ExitCode::OK;
    }

    /** Shelf, status, author, cover and order from a CSV row. */
    private function apply(Entry $book, array $row, bool $replaceAuthors = false): void
    {
        if (($row['shelf'] ?? '') && $row['shelf'] !== 'other' && ($shelf = Library::shelfFor($row['shelf']))) {
            $book->setFieldValue('shelf', [$shelf->id]);
        }
        $status = strtolower($row['status'] ?? '');
        if (in_array($status, ['reading', 'finished'], true)) {
            $book->setFieldValue('readingStatus', $status);
        }
        if (($row['author'] ?? '') && ($replaceAuthors || !$book->getFieldValue('bookAuthors')->ids())) {
            $book->setFieldValue('bookAuthors', Library::authorIds($row['author']));
        }
        if (($row['order'] ?? '') !== '') {
            $book->setFieldValue('shelfOrder', (int)$row['order']);
        }
        if (($row['cover'] ?? '') && !$book->getFieldValue('cover')->ids()) {
            $source = $row['cover'];
            if (!preg_match('#^https?://#', $source)) {
                $source = Craft::getAlias('@root/import/covers/') . basename($source);
            }
            $slug = $book->slug ?: Library::slug($book->title);
            if ($assetId = Library::importCover($source, $slug)) {
                $book->setFieldValue('cover', [$assetId]);
            }
        }
    }

    private function csv(string $file): array
    {
        $path = Craft::getAlias('@root/import/') . $file;
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($line, count($header), ''));
        }
        fclose($handle);
        return $rows;
    }
}
