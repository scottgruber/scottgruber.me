<?php

namespace modules\notebook\console\controllers;

use Craft;
use craft\console\Controller;
use craft\elements\Entry;
use craft\helpers\App;
use craft\helpers\Console;
use modules\notebook\Library;
use yii\console\ExitCode;

/**
 * php craft notebook/sync            everything
 * php craft notebook/sync/readwise   books and highlights
 * php craft notebook/sync/strava     rides
 */
class SyncController extends Controller
{
    public $defaultAction = 'all';

    /** Readwise tag that brings a book into Craft. */
    private const PUBLISH_TAG = 'publish';

    public function actionAll(): int
    {
        $code = $this->actionReadwise();
        if (method_exists($this, 'actionStrava')) {
            $code = max($code, $this->actionStrava());
        }
        return $code;
    }

    /**
     * Brings Readwise books tagged “publish” into Craft, and copies their
     * highlights.
     *
     * Readwise owns highlights and its cover URL; those are refreshed on every
     * run. Everything else (title, authors, shelf, status, order, note,
     * publish) is filled when a book is first created or linked, and is
     * Scott’s to edit from then on. The sync never overwrites it.
     *
     * A Craft book with no Readwise ID (say, a paper book added by hand) is
     * linked, not duplicated, when the same book turns up in Readwise: same
     * ISBN, or else same title slug. If more than one book could match, it’s
     * listed and left alone.
     */
    public function actionReadwise(): int
    {
        $token = App::env('READWISE_TOKEN');
        if (!$token) {
            $this->stderr("READWISE_TOKEN isn’t set in cms/.env. Skipping Readwise.\n", Console::FG_YELLOW);
            return ExitCode::CONFIG;
        }

        try {
            $items = $this->fetchExport($token);
        } catch (\Throwable $e) {
            $this->stderr("Readwise fetch failed: {$e->getMessage()}\n", Console::FG_RED);
            return ExitCode::UNAVAILABLE;
        }

        $created = $linked = $updated = 0;
        $ambiguous = [];

        foreach ($items as $item) {
            $tags = $this->tagNames($item['book_tags'] ?? []);
            if (!in_array(self::PUBLISH_TAG, $tags, true)) {
                continue;
            }

            $readwiseId = (string)$item['user_book_id'];
            $title = trim(preg_replace('/\s+/', ' ', $item['readable_title'] ?: $item['title']));
            $slug = Library::slug($title);

            $entry = Entry::find()->section('books')->status(null)->readwiseId($readwiseId)->one();
            $isNew = false;

            if (!$entry) {
                $candidates = $this->unlinkedMatches($slug, $item['asin'] ?? '');
                if (count($candidates) > 1) {
                    $ambiguous[] = $title;
                    continue;
                }
                $entry = $candidates[0] ?? null;
                if ($entry) {
                    $linked++;
                } else {
                    $entry = Library::newBook();
                    $entry->title = $title;
                    $entry->slug = $slug;
                    $isNew = true;
                }
                $entry->setFieldValue('readwiseId', $readwiseId);
                $this->fillEmpty($entry, $item, $tags);
            }

            // Readwise-owned: refreshed every run
            $cover = (string)($item['cover_image_url'] ?? '');
            $entry->setFieldValue('readwiseCover', str_contains($cover, 'default-book-icon') ? '' : $cover);
            $entry->setFieldValue('highlights', $this->highlightRows($item['highlights'] ?? []));

            if (!Craft::$app->getElements()->saveElement($entry)) {
                $this->stderr("Not saved: $title " . json_encode($entry->getErrors()) . "\n", Console::FG_RED);
                continue;
            }
            $isNew ? $created++ : $updated++;
        }

        $this->stdout("Readwise: $created new, $linked linked, " . ($updated - $linked) . " refreshed.\n", Console::FG_GREEN);
        foreach ($ambiguous as $title) {
            $this->stdout("  More than one unlinked book could be “{$title}”. Set its Readwise ID by hand.\n", Console::FG_YELLOW);
        }
        return ExitCode::OK;
    }

    /** @return array[] every book in the export, with its highlights */
    private function fetchExport(string $token): array
    {
        $client = Craft::createGuzzleClient(['headers' => ['Authorization' => "Token $token"], 'timeout' => 60]);
        $results = [];
        $cursor = null;
        do {
            $query = $cursor ? ['pageCursor' => $cursor] : [];
            $response = $client->get('https://readwise.io/api/v2/export/', ['query' => $query, 'http_errors' => false]);
            if ($response->getStatusCode() === 429) {
                $wait = (int)($response->getHeaderLine('Retry-After') ?: 60);
                $this->stdout("Readwise rate limit: waiting {$wait}s…\n");
                sleep($wait);
                continue;
            }
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('HTTP ' . $response->getStatusCode());
            }
            $page = json_decode((string)$response->getBody(), true);
            array_push($results, ...($page['results'] ?? []));
            $cursor = $page['nextPageCursor'] ?? null;
        } while ($cursor);
        return $results;
    }

    /** @return Entry[] unlinked Craft books that could be this Readwise book */
    private function unlinkedMatches(string $slug, string $asin): array
    {
        $unlinked = Entry::find()->section('books')->status(null)->readwiseId(':empty:');
        if ($asin !== '') {
            $byIsbn = (clone $unlinked)->isbn($asin)->all();
            if ($byIsbn) {
                return $byIsbn;
            }
        }
        return (clone $unlinked)->slug($slug)->all();
    }

    /** Fill Scott’s fields only where they’re empty, from Readwise and its tags. */
    private function fillEmpty(Entry $entry, array $item, array $tags): void
    {
        if (!$entry->getFieldValue('bookAuthors')->ids()) {
            $entry->setFieldValue('bookAuthors', Library::authorIds((string)($item['author'] ?? '')));
        }

        if (!$entry->getFieldValue('shelf')->ids()) {
            $shelf = null;
            foreach ($tags as $tag) {
                if (str_starts_with($tag, 'shelf-') && ($shelf = Library::shelfFor(substr($tag, 6)))) {
                    break;
                }
            }
            if (!$shelf && ($item['category'] ?? '') === 'articles') {
                $shelf = Library::shelfFor('articles');
            }
            if ($shelf) {
                $entry->setFieldValue('shelf', [$shelf->id]);
            }
        }

        $status = (string)$entry->getFieldValue('readingStatus')->value;
        if ($status === '' || $status === 'none') {
            if (in_array('reading', $tags, true)) {
                $entry->setFieldValue('readingStatus', 'reading');
            } elseif (in_array('finished', $tags, true)) {
                $entry->setFieldValue('readingStatus', 'finished');
            }
        }

        if (!$entry->getFieldValue('bookUrl') && !empty($item['source_url']) && preg_match('#^https?://#', $item['source_url'])
            && !preg_match('#(amazon|kindle|readwise)\.#', $item['source_url'])) {
            $entry->setFieldValue('bookUrl', ['type' => 'url', 'value' => $item['source_url']]);
        }
    }

    private function highlightRows(array $highlights): array
    {
        $rows = [];
        foreach ($highlights as $h) {
            if (!empty($h['is_deleted']) || !empty($h['is_discard']) || empty($h['text'])
                || in_array('discard', $this->tagNames($h['tags'] ?? []), true)) {
                continue;
            }
            $location = $h['location'] ?? null;
            $rows[] = [
                'text' => $h['text'],
                'note' => $h['note'] ?? '',
                'location' => $location ? (($h['location_type'] ?? '') === 'page' ? 'Page' : 'Location') . " $location" : '',
                'locationNumber' => is_numeric($location) ? (int)$location : 0,
                'url' => $h['readwise_url'] ?? ($h['url'] ?? ''),
                'highlightId' => (string)($h['id'] ?? ''),
            ];
        }
        return $rows;
    }

    /** @return string[] lowercase tag names without “#” */
    private function tagNames(array $tags): array
    {
        return array_map(fn($t) => ltrim(strtolower(is_array($t) ? ($t['name'] ?? '') : (string)$t), '#'), $tags);
    }
}
