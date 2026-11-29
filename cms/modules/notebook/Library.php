<?php

namespace modules\notebook;

use Craft;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\helpers\Assets as AssetsHelper;
use craft\helpers\FileHelper;

/**
 * Shared helpers for the library: slugs, shelves, authors and covers. Used by
 * the Readwise sync and the one-time CSV import.
 */
class Library
{
    /**
     * Same as slugify() in src/_data/library.js, so book URLs never change.
     */
    public static function slug(string $value): string
    {
        $value = \Normalizer::normalize($value, \Normalizer::FORM_KD) ?: $value;
        $value = preg_replace('/\p{Mn}+/u', '', $value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '-', $value);
        $value = trim($value, '-');
        return substr($value, 0, 80);
    }

    /** Readwise sometimes fills author with junk, e.g. “Last accessed on”. */
    public static function cleanAuthor(?string $value): string
    {
        $author = trim(preg_replace('/\s+/', ' ', (string)$value));
        return preg_match('/^last accessed/i', $author) ? '' : $author;
    }

    /**
     * The shelf whose slug or aliases match a name such as “prehistory”.
     */
    public static function shelfFor(?string $name): ?Entry
    {
        $key = strtolower(trim((string)$name));
        if ($key === '') {
            return null;
        }
        foreach (Entry::find()->section('shelves')->status(null)->all() as $shelf) {
            $aliases = array_map('trim', explode(',', strtolower((string)$shelf->getFieldValue('aliases'))));
            if ($shelf->slug === $key || in_array($key, $aliases, true)) {
                return $shelf;
            }
        }
        return null;
    }

    /**
     * Author entries for an author string such as “Mary Beard and Tom Holland”.
     * Matches existing authors by name; creates the rest.
     *
     * @return int[] entry IDs
     */
    public static function authorIds(string $authors): array
    {
        $ids = [];
        foreach (self::splitAuthors($authors) as $name) {
            $author = Entry::find()->section('authors')->status(null)->title($name)->one();
            if (!$author) {
                $author = new Entry();
                $author->sectionId = Craft::$app->getEntries()->getSectionByHandle('authors')->id;
                $author->typeId = Craft::$app->getEntries()->getEntryTypeByHandle('author')->id;
                $author->title = $name;
                $author->setFieldValue('sortName', self::sortName($name));
                if (!Craft::$app->getElements()->saveElement($author)) {
                    Craft::warning("Author not saved: $name", __METHOD__);
                    continue;
                }
            }
            $ids[] = $author->id;
        }
        return $ids;
    }

    /** @return string[] */
    public static function splitAuthors(string $authors): array
    {
        $authors = self::cleanAuthor($authors);
        if ($authors === '') {
            return [];
        }
        $parts = preg_split('/\s*(?:,|;|&|\band\b)\s*/u', $authors);
        // Translators aren’t authors here; add them by hand if you want them
        return array_values(array_filter(array_map('trim', $parts), fn($p) => $p !== ''
            && !preg_match('/^(jr|sr)\.?$/i', $p)
            && !preg_match('/\((translator|translated by)\)$/i', $p)));
    }

    /** “Andy Clarke” → “Clarke, Andy”. One-word names stay as they are. */
    public static function sortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) < 2) {
            return $name;
        }
        $last = array_pop($parts);
        return $last . ', ' . implode(' ', $parts);
    }

    /**
     * Copy an image (a URL, or a file path) into a volume (Covers by default),
     * named after its book or feature. Returns the asset ID, or null if it
     * couldn't be fetched.
     */
    public static function importCover(string $source, string $slug, string $volumeHandle = 'covers'): ?int
    {
        $ext = strtolower(pathinfo(parse_url($source, PHP_URL_PATH) ?: $source, PATHINFO_EXTENSION)) ?: 'jpg';
        $temp = Craft::$app->getPath()->getTempPath() . "/$slug.$ext";

        if (preg_match('#^https?://#', $source)) {
            try {
                Craft::createGuzzleClient()->get($source, ['sink' => $temp, 'timeout' => 30]);
            } catch (\Throwable $e) {
                Craft::warning("Cover not fetched for $slug: {$e->getMessage()}", __METHOD__);
                return null;
            }
        } elseif (is_file($source)) {
            copy($source, $temp);
        } else {
            return null;
        }

        $volume = Craft::$app->getVolumes()->getVolumeByHandle($volumeHandle);
        $folder = Craft::$app->getAssets()->getRootFolderByVolumeId($volume->id);
        $asset = new Asset();
        $asset->tempFilePath = $temp;
        $asset->setFilename(AssetsHelper::prepareAssetName("$slug.$ext"));
        $asset->newFolderId = $folder->id;
        $asset->setVolumeId($volume->id);
        $asset->avoidFilenameConflicts = true;
        $asset->setScenario(Asset::SCENARIO_CREATE);

        if (!Craft::$app->getElements()->saveElement($asset)) {
            Craft::warning("Cover not saved for $slug: " . json_encode($asset->getErrors()), __METHOD__);
            FileHelper::unlink($temp);
            return null;
        }
        return $asset->id;
    }

    public static function newBook(): Entry
    {
        $entry = new Entry();
        $entry->sectionId = Craft::$app->getEntries()->getSectionByHandle('books')->id;
        $entry->typeId = Craft::$app->getEntries()->getEntryTypeByHandle('book')->id;
        return $entry;
    }
}
