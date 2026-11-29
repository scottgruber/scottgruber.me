<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\Assets;
use craft\fields\Dropdown;
use craft\fields\Entries;
use craft\fields\Lightswitch;
use craft\fields\Link;
use craft\fields\Number;
use craft\fields\PlainText;
use craft\fields\Table;
use craft\fs\Local;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use craft\models\Volume;
use yii\base\Exception;

/**
 * The library's content model.
 *
 *   Shelves  (Structure)  the topic taxonomy; drag order = shelf order on /library/
 *   Authors  (Channel)    a second taxonomy, so one author links many books
 *   Books    (Channel)    one entry per book, Readwise-linked or not
 *   Covers   (Volume)     web/uploads/covers, tracked in git
 *
 * Plus a public, read-only GraphQL schema for Eleventy (POST /api).
 */
class m261128_120000_library_model extends Migration
{
    public function safeUp(): bool
    {
        $site = Craft::$app->getSites()->getPrimarySite();

        // ——— Covers volume ———
        $fsService = Craft::$app->getFs();
        if (!$fsService->getFilesystemByHandle('covers')) {
            $fs = new Local([
                'name' => 'Covers',
                'handle' => 'covers',
                'hasUrls' => true,
                'url' => '@web/uploads/covers',
                'path' => '@webroot/uploads/covers',
            ]);
            $this->must($fsService->saveFilesystem($fs), $fs);
        }
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle('covers');
        if (!$volume) {
            $volume = new Volume(['name' => 'Covers', 'handle' => 'covers']);
            $volume->setFsHandle('covers');
            $this->must($volumes->saveVolume($volume), $volume);
        }

        // ——— Shelves and Authors (taxonomies) ———
        $zh = $this->field(new PlainText(['name' => 'Chinese label', 'handle' => 'zh', 'instructions' => 'Shown beside the shelf name, set in Kai.']));
        $aliases = $this->field(new PlainText(['name' => 'Aliases', 'handle' => 'aliases', 'instructions' => 'Other names for this shelf, comma separated (e.g. prehistory, world-history). A Readwise tag shelf-<alias> lands a new book here.']));
        $intro = $this->field(new PlainText(['name' => 'Intro', 'handle' => 'intro', 'multiline' => true, 'initialRows' => 2]));
        $sortName = $this->field(new PlainText(['name' => 'Sort name', 'handle' => 'sortName', 'instructions' => 'Last name first, e.g. “Clarke, Andy”. Sets the order on /library/authors/.']));

        $shelves = $this->section('Shelves', 'shelves', Section::TYPE_STRUCTURE, 'Shelf', 'shelf', [$zh, $aliases, $intro], $site->id);
        $authors = $this->section('Authors', 'authors', Section::TYPE_CHANNEL, 'Author', 'author', [$sortName], $site->id);

        // ——— Book fields ———
        $readwiseId = $this->field(new PlainText(['name' => 'Readwise ID', 'handle' => 'readwiseId', 'instructions' => 'Filled by the sync. Empty means the book isn’t linked to Readwise (yet). Clear it to unlink: the copied highlights stay.']));
        $isbn = $this->field(new PlainText(['name' => 'ISBN', 'handle' => 'isbn', 'instructions' => 'Optional. Helps the sync link a paper book to Readwise later.']));
        // “authors” is reserved on entries, so the field is bookAuthors
        $authorsField = $this->field(new Entries(['name' => 'Authors', 'handle' => 'bookAuthors', 'sources' => ['section:' . $authors->uid]]));
        $shelf = $this->field(new Entries(['name' => 'Shelf', 'handle' => 'shelf', 'sources' => ['section:' . $shelves->uid], 'maxRelations' => 1, 'instructions' => 'The topic it sits under. No shelf puts it on “Other reading”.']));
        $shelfOrder = $this->field(new Number(['name' => 'Shelf order', 'handle' => 'shelfOrder', 'decimals' => 0, 'min' => 1, 'instructions' => 'Optional. Numbered books come first on their shelf, lowest first; the rest follow by title.']));
        $status = $this->field(new Dropdown(['name' => 'Reading status', 'handle' => 'readingStatus', 'options' => [
            ['label' => 'On the shelf', 'value' => 'none', 'default' => true],
            ['label' => 'Reading now', 'value' => 'reading', 'default' => false],
            ['label' => 'Finished', 'value' => 'finished', 'default' => false],
        ]]));
        $finishedYear = $this->field(new Number(['name' => 'Year finished', 'handle' => 'finishedYear', 'decimals' => 0, 'min' => 1950, 'max' => 2100, 'previewFormat' => Number::FORMAT_NONE, 'instructions' => 'A year only. Groups the book on /library/years/.']));
        $cover = $this->field(new Assets(['name' => 'Cover', 'handle' => 'cover', 'sources' => ['volume:' . $volume->uid], 'maxRelations' => 1, 'restrictFiles' => true, 'allowedKinds' => ['image'], 'defaultUploadLocationSource' => 'volume:' . $volume->uid, 'instructions' => 'Your own cover. Beats the Readwise cover.']));
        $readwiseCover = $this->field(new PlainText(['name' => 'Readwise cover URL', 'handle' => 'readwiseCover', 'instructions' => 'Filled by the sync. Used when there’s no cover above.']));
        $bookUrl = $this->field(new Link(['name' => 'Link', 'handle' => 'bookUrl', 'types' => ['url'], 'instructions' => 'Optional: the book’s own site.']));
        $note = $this->field(new PlainText(['name' => 'Note', 'handle' => 'note', 'multiline' => true, 'initialRows' => 4, 'instructions' => 'Why it’s here. Never touched by the sync.']));
        $publish = $this->field(new Lightswitch(['name' => 'Publish', 'handle' => 'publish', 'default' => true, 'instructions' => 'Off hides the book from the site.']));
        $highlights = $this->field(new Table(['name' => 'Highlights', 'handle' => 'highlights', 'instructions' => 'Copied from Readwise by the sync, which replaces these rows each time. Edit highlights in Readwise.', 'columns' => [
            'col1' => ['heading' => 'Text', 'handle' => 'text', 'type' => 'multiline', 'width' => ''],
            'col2' => ['heading' => 'Note', 'handle' => 'note', 'type' => 'multiline', 'width' => ''],
            'col3' => ['heading' => 'Location', 'handle' => 'location', 'type' => 'singleline', 'width' => '10%'],
            'col4' => ['heading' => 'Location number', 'handle' => 'locationNumber', 'type' => 'number', 'width' => '8%'],
            'col5' => ['heading' => 'Readwise URL', 'handle' => 'url', 'type' => 'singleline', 'width' => '15%'],
            'col6' => ['heading' => 'Highlight ID', 'handle' => 'highlightId', 'type' => 'singleline', 'width' => '8%'],
        ], 'defaults' => []]));

        $books = $this->section('Books', 'books', Section::TYPE_CHANNEL, 'Book', 'book', [
            'Book' => [$authorsField, $shelf, $shelfOrder, $status, $finishedYear, $cover, $note, $bookUrl, $publish],
            'Readwise' => [$readwiseId, $isbn, $readwiseCover, $highlights],
        ], $site->id);

        // ——— Public GraphQL schema, read only ———
        $gql = Craft::$app->getGql();
        $schema = $gql->getPublicSchema();
        $scope = ['sites.' . $site->uid . ':read', 'volumes.' . $volume->uid . ':read'];
        foreach ([$shelves, $authors, $books] as $section) {
            $scope[] = 'sections.' . $section->uid . ':read';
        }
        $schema->scope = array_values(array_unique(array_merge($schema->scope ?? [], $scope)));
        $this->must($gql->saveSchema($schema), $schema);
        $token = $gql->getPublicToken();
        $token->enabled = true;
        $this->must($gql->saveToken($token), $token);

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261128_120000_library_model cannot be reverted.\n";
        return false;
    }

    private function field($field)
    {
        $fields = Craft::$app->getFields();
        if ($existing = $fields->getFieldByHandle($field->handle)) {
            return $existing;
        }
        $this->must($fields->saveField($field), $field);
        return $field;
    }

    /**
     * @param array $layout fields, or [tab name => fields]
     */
    private function section(string $name, string $handle, string $type, string $typeName, string $typeHandle, array $layout, int $siteId): Section
    {
        $entries = Craft::$app->getEntries();
        if ($existing = $entries->getSectionByHandle($handle)) {
            return $existing;
        }

        $entryType = $entries->getEntryTypeByHandle($typeHandle) ?? new EntryType(['name' => $typeName, 'handle' => $typeHandle]);
        $fieldLayout = new FieldLayout(['type' => Entry::class]);
        $tabs = array_is_list($layout) ? ['Content' => $layout] : $layout;
        $tabModels = [];
        $first = true;
        foreach ($tabs as $tabName => $tabFields) {
            $tab = new FieldLayoutTab(['name' => $tabName, 'layout' => $fieldLayout]);
            $elements = $first ? [new EntryTitleField()] : [];
            foreach ($tabFields as $f) {
                $elements[] = new CustomField($f);
            }
            $tab->setElements($elements);
            $tabModels[] = $tab;
            $first = false;
        }
        $fieldLayout->setTabs($tabModels);
        $entryType->setFieldLayout($fieldLayout);
        $this->must($entries->saveEntryType($entryType), $entryType);

        $section = new Section([
            'name' => $name,
            'handle' => $handle,
            'type' => $type,
            'enableVersioning' => true,
            'siteSettings' => [new Section_SiteSettings(['siteId' => $siteId, 'enabledByDefault' => true, 'hasUrls' => false])],
        ]);
        $section->setEntryTypes([$entryType]);
        $this->must($entries->saveSection($section), $section);
        return $section;
    }

    private function must(bool $ok, $model): void
    {
        if (!$ok) {
            throw new Exception(get_class($model) . ' not saved: ' . json_encode($model->getErrors()));
        }
    }
}
