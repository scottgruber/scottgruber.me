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
 *
 * Run them in that order, with notebook/sync/readwise between books and
 * overrides.
 */
class ImportController extends Controller
{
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
