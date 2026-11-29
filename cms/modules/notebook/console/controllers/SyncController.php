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

    private int $coversFetched = 0;
    private int $coverFailures = 0;
    private int $yearsFilled = 0;

    /** Strava sport types that count as rides outdoors. */
    private const OUTDOOR = ['Ride', 'GravelRide', 'MountainBikeRide'];

    /** @var string First day of rides to copy (YYYY-MM-DD), as `since` in src/_data/ride-loops.json */
    public $since = '2025-01-01';

    /** @var string|null A saved Strava activity list (JSON) to use instead of the API, for testing */
    public $fixture;

    public function options($actionID): array
    {
        $options = parent::options($actionID);
        if (in_array($actionID, ['all', 'strava'], true)) {
            $options[] = 'since';
            $options[] = 'fixture';
        }
        return $options;
    }

    public function actionAll(): int
    {
        $readwise = $this->actionReadwise();
        $strava = $this->actionStrava();
        return $readwise !== ExitCode::OK ? $readwise : $strava;
    }

    /**
     * Brings every Readwise book into Craft, and copies its highlights.
     * Articles come in only when tagged “publish”. A new book starts with
     * Publish on if it’s tagged “publish” in Readwise, and off otherwise, so
     * Craft holds the whole reading record and the site shows only what
     * Scott switches on.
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
            $tagged = in_array(self::PUBLISH_TAG, $tags, true);
            if (($item['category'] ?? '') !== 'books' && !$tagged) {
                continue;
            }

            $readwiseId = (string)$item['user_book_id'];
            $title = trim(preg_replace('/\s+/', ' ', html_entity_decode($item['readable_title'] ?: $item['title'], ENT_QUOTES | ENT_HTML5)));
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
                    // Two books can share a title; the URL must stay unique
                    if (Entry::find()->section('books')->status(null)->slug($slug)->exists()) {
                        $slug .= '-' . Library::slug((string)($item['author'] ?? $readwiseId));
                    }
                    $entry->slug = $slug;
                    $entry->setFieldValue('publish', $tagged);
                    $isNew = true;
                }
                $entry->setFieldValue('readwiseId', $readwiseId);
                $this->fillEmpty($entry, $item, $tags);
            }

            // Readwise-owned: refreshed every run
            $cover = (string)($item['cover_image_url'] ?? '');
            $cover = str_contains($cover, 'default-book-icon') ? '' : $cover;
            $this->refreshCoverImage($entry, $cover, $slug);
            $entry->setFieldValue('readwiseCover', $cover);
            $entry->setFieldValue('highlights', $this->highlightRows($item['highlights'] ?? []));
            // Year read: filled only when empty, from the latest highlight
            if (!$entry->getFieldValue('readYear') && ($year = $this->latestHighlightYear($item['highlights'] ?? []))) {
                $entry->setFieldValue('readYear', $year);
                $this->yearsFilled++;
            }

            if (!Craft::$app->getElements()->saveElement($entry)) {
                $this->stderr("Not saved: $title " . json_encode($entry->getErrors()) . "\n", Console::FG_RED);
                continue;
            }
            $isNew ? $created++ : $updated++;
        }

        $this->stdout("Readwise: $created new, $linked linked, " . ($updated - $linked) . " refreshed.\n", Console::FG_GREEN);
        $this->stdout("Year read filled from highlights: {$this->yearsFilled}.\n", Console::FG_GREEN);
        $this->stdout("Covers: {$this->coversFetched} downloaded" . ($this->coverFailures ? ", {$this->coverFailures} failed (the cover URL is still used)" : '') . ".\n", Console::FG_GREEN);
        foreach ($ambiguous as $title) {
            $this->stdout("  More than one unlinked book could be “{$title}”. Set its Readwise ID by hand.\n", Console::FG_YELLOW);
        }
        return ExitCode::OK;
    }

    /**
     * Copies outdoor rides from Strava since --since into Rides, keyed by
     * Strava ID. Strava owns name, sport, year, distance, climb and route,
     * refreshed every run. Featured, title on the site, caption and photos
     * are Scott’s and never touched. Only the year is kept, never a date.
     *
     * Needs STRAVA_CLIENT_ID, STRAVA_CLIENT_SECRET and STRAVA_REFRESH_TOKEN
     * (scope activity:read) in cms/.env. Strava rotates refresh tokens; the
     * newest is kept in storage/strava-token.json, tied to the .env token it
     * came from, so pasting a new token into .env always takes over.
     */
    public function actionStrava(): int
    {
        try {
            if ($this->fixture) {
                $activities = json_decode(file_get_contents($this->fixture), true, 512, JSON_THROW_ON_ERROR);
            } else {
                if (!App::env('STRAVA_CLIENT_ID') || !App::env('STRAVA_CLIENT_SECRET') || !App::env('STRAVA_REFRESH_TOKEN')) {
                    $this->stderr("Strava keys aren’t set in cms/.env. Skipping Strava.\n", Console::FG_YELLOW);
                    return ExitCode::CONFIG;
                }
                $activities = $this->fetchActivities();
            }
        } catch (\Throwable $e) {
            $this->stderr("Strava fetch failed: {$e->getMessage()}\n", Console::FG_RED);
            return ExitCode::UNAVAILABLE;
        }

        $entries = Craft::$app->getEntries();
        $sectionId = $entries->getSectionByHandle('rides')->id;
        $typeId = $entries->getEntryTypeByHandle('ride')->id;
        $created = $updated = 0;

        foreach ($activities as $a) {
            $sport = $a['sport_type'] ?? ($a['type'] ?? '');
            $polyline = $a['map']['summary_polyline'] ?? '';
            if (!in_array($sport, self::OUTDOOR, true) || !empty($a['trainer']) || $polyline === '') {
                continue;
            }
            $id = (string)$a['id'];
            $ride = Entry::find()->section('rides')->status(null)->stravaId($id)->one();
            $isNew = !$ride;
            if ($isNew) {
                $ride = new Entry(['sectionId' => $sectionId, 'typeId' => $typeId]);
                $ride->setFieldValue('stravaId', $id);
            }
            $ride->title = trim($a['name'] ?? '') ?: 'Ride';
            $ride->setFieldValues([
                'sportType' => $sport,
                'rideYear' => (int)substr((string)($a['start_date_local'] ?? ''), 0, 4),
                'distanceMeters' => round((float)($a['distance'] ?? 0), 1),
                'climbMeters' => round((float)($a['total_elevation_gain'] ?? 0), 1),
                'polyline' => $polyline,
            ]);
            if (!Craft::$app->getElements()->saveElement($ride)) {
                $this->stderr("Not saved: {$ride->title} " . json_encode($ride->getErrors()) . "\n", Console::FG_RED);
                continue;
            }
            $isNew ? $created++ : $updated++;
        }

        $this->stdout("Strava: $created new, $updated refreshed.\n", Console::FG_GREEN);
        return ExitCode::OK;
    }

    private function fetchActivities(): array
    {
        $client = Craft::createGuzzleClient(['timeout' => 60]);
        $tokenFile = Craft::getAlias('@storage/strava-token.json');
        $envToken = App::env('STRAVA_REFRESH_TOKEN');
        $from = hash('sha256', $envToken);
        $refresh = $envToken;
        if (is_file($tokenFile)) {
            $cached = json_decode(file_get_contents($tokenFile), true);
            if (($cached['from'] ?? '') === $from && !empty($cached['refresh_token'])) {
                $refresh = $cached['refresh_token'];
            }
        }

        $response = $client->post('https://www.strava.com/oauth/token', ['http_errors' => false, 'form_params' => [
            'client_id' => App::env('STRAVA_CLIENT_ID'),
            'client_secret' => App::env('STRAVA_CLIENT_SECRET'),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
        ]]);
        $body = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200 || empty($body['access_token'])) {
            throw new \RuntimeException('token refresh failed (' . $response->getStatusCode() . ')');
        }
        file_put_contents($tokenFile, json_encode(['from' => $from, 'refresh_token' => $body['refresh_token']]));
        chmod($tokenFile, 0600);

        $after = strtotime($this->since . 'T00:00:00Z');
        $all = [];
        for ($page = 1; $page <= 20; $page++) {
            $response = $client->get('https://www.strava.com/api/v3/athlete/activities', [
                'http_errors' => false,
                'headers' => ['Authorization' => 'Bearer ' . $body['access_token']],
                'query' => ['after' => $after, 'per_page' => 200, 'page' => $page],
            ]);
            if (in_array($response->getStatusCode(), [401, 403], true)) {
                throw new \RuntimeException('Strava refused the activity list. The refresh token needs the activity:read scope (see CLAUDE.md, Rides)');
            }
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('HTTP ' . $response->getStatusCode());
            }
            $batch = json_decode((string)$response->getBody(), true);
            array_push($all, ...$batch);
            if (count($batch) < 200) {
                break;
            }
        }
        return $all;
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

    /**
     * Keeps a local copy of the Readwise cover in the Readwise covers volume
     * (not in git). Downloads only when there's no copy yet or the URL
     * changed; if a download fails, the old copy stays.
     */
    private function refreshCoverImage(Entry $entry, string $url, string $slug): void
    {
        $current = $entry->id ? $entry->getFieldValue('readwiseCoverImage')->status(null)->one() : null;
        if ($url === '' || ($current && (string)$entry->getFieldValue('readwiseCover') === $url)) {
            return;
        }
        $id = Library::importCover($url, $entry->slug ?: $slug, 'readwiseCovers');
        if (!$id) {
            $this->coverFailures++;
            return;
        }
        if ($current) {
            Craft::$app->getElements()->deleteElement($current, true);
        }
        $entry->setFieldValue('readwiseCoverImage', [$id]);
        $this->coversFetched++;
    }

    /** The year of the latest kept highlight, in Los Angeles time. */
    private function latestHighlightYear(array $highlights): ?int
    {
        $latest = null;
        foreach ($highlights as $h) {
            if (!empty($h['is_deleted']) || !empty($h['is_discard']) || empty($h['highlighted_at'])) {
                continue;
            }
            $latest = max($latest ?? '', $h['highlighted_at']);
        }
        if (!$latest) {
            return null;
        }
        return (int)(new \DateTime($latest))->setTimezone(new \DateTimeZone('America/Los_Angeles'))->format('Y');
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
