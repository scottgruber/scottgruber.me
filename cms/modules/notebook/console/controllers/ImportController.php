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
