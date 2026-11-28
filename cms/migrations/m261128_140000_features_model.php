<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\Assets;
use craft\fields\Checkboxes;
use craft\fields\Dropdown;
use craft\fields\Lightswitch;
use craft\fields\Matrix;
use craft\fields\PlainText;
use craft\fs\Local;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use craft\models\Volume;
use yii\base\Exception;

/**
 * Art-directed features: writing built from blocks, the page-builder pattern
 * of drjenniferfan.com (bodyContent) and cbi.ucla.edu (pageLayout), rendered
 * by Eleventy instead of Twig.
 *
 *   Features         (Channel)  title, lede, topics, margin note, art direction
 *   layoutBlocks     (Matrix)   textBlock, imageBlock, pullquoteBlock,
 *                               numeralBlock, spacerBlock, galleryBlock
 *   Feature images   (Volume)   web/uploads/features, not in git
 *
 * Text is Markdown, like the site's own posts.
 */
class m261128_140000_features_model extends Migration
{
    public function safeUp(): bool
    {
        $site = Craft::$app->getSites()->getPrimarySite();
        $entries = Craft::$app->getEntries();

        $fsService = Craft::$app->getFs();
        if (!$fsService->getFilesystemByHandle('featureImages')) {
            $fs = new Local(['name' => 'Feature images', 'handle' => 'featureImages', 'hasUrls' => true, 'url' => '@web/uploads/features', 'path' => '@webroot/uploads/features']);
            $this->must($fsService->saveFilesystem($fs), $fs);
        }
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle('featureImages');
        if (!$volume) {
            $volume = new Volume(['name' => 'Feature images', 'handle' => 'featureImages']);
            $volume->setFsHandle('featureImages');
            $this->must($volumes->saveVolume($volume), $volume);
        }
        $source = 'volume:' . $volume->uid;

        // ——— Block fields ———
        $body = $this->field(new PlainText(['name' => 'Text', 'handle' => 'body', 'multiline' => true, 'initialRows' => 8, 'instructions' => 'Markdown. Headings start at ##.']));
        $image = $this->field(new Assets(['name' => 'Image', 'handle' => 'image', 'sources' => [$source], 'maxRelations' => 1, 'restrictFiles' => true, 'allowedKinds' => ['image'], 'defaultUploadLocationSource' => $source, 'instructions' => 'Fill in the alt text in the asset editor.']));
        $images = $this->field(new Assets(['name' => 'Images', 'handle' => 'images', 'sources' => [$source], 'maxRelations' => 12, 'restrictFiles' => true, 'allowedKinds' => ['image'], 'defaultUploadLocationSource' => $source]));
        $caption = Craft::$app->getFields()->getFieldByHandle('caption'); // shared with Rides
        $alignment = $this->field(new Dropdown(['name' => 'Placement', 'handle' => 'alignment', 'instructions' => 'Where it sits on the 4+5 grid.', 'options' => [
            ['label' => 'With the text', 'value' => 'body', 'default' => true],
            ['label' => 'In the margin', 'value' => 'margin', 'default' => false],
            ['label' => 'Wide (text and aside columns)', 'value' => 'wide', 'default' => false],
            ['label' => 'Full bleed', 'value' => 'bleed', 'default' => false],
        ]]));
        $quote = $this->field(new PlainText(['name' => 'Quote', 'handle' => 'quote', 'multiline' => true, 'initialRows' => 3]));
        $citation = $this->field(new PlainText(['name' => 'Citation', 'handle' => 'citation']));
        $numeral = $this->field(new PlainText(['name' => 'Numeral', 'handle' => 'numeral', 'instructions' => 'A number set large, e.g. 100 or 3.']));
        $label = $this->field(new PlainText(['name' => 'Label', 'handle' => 'label', 'instructions' => 'What the number counts.']));
        $spacerSize = $this->field(new Dropdown(['name' => 'Space', 'handle' => 'spacerSize', 'options' => [
            ['label' => 'Small', 'value' => 's', 'default' => false],
            ['label' => 'Medium', 'value' => 'm', 'default' => true],
            ['label' => 'Large', 'value' => 'l', 'default' => false],
        ]]));

        $blockTypes = [];
        foreach ([
            ['Text', 'textBlock', [$body]],
            ['Image', 'imageBlock', [$image, $caption, $alignment]],
            ['Pull quote', 'pullquoteBlock', [$quote, $citation, $alignment]],
            ['Numeral', 'numeralBlock', [$numeral, $label]],
            ['Spacer', 'spacerBlock', [$spacerSize]],
            ['Gallery', 'galleryBlock', [$images, $caption, $alignment]],
        ] as [$name, $handle, $fields]) {
            $blockTypes[] = $this->entryType($name, $handle, $fields, false);
        }

        $blocks = Craft::$app->getFields()->getFieldByHandle('layoutBlocks');
        if (!$blocks) {
            $blocks = new Matrix(['name' => 'Layout blocks', 'handle' => 'layoutBlocks', 'viewMode' => Matrix::VIEW_MODE_BLOCKS, 'minEntries' => 1]);
            $blocks->setEntryTypes($blockTypes);
            $this->must(Craft::$app->getFields()->saveField($blocks), $blocks);
        }

        // ——— Feature fields ———
        $lede = $this->field(new PlainText(['name' => 'Lede', 'handle' => 'lede', 'multiline' => true, 'initialRows' => 2, 'instructions' => 'One or two sentences. Shows under the title, on /writing/ and in the feed.']));
        $topics = $this->field(new Checkboxes(['name' => 'Topics', 'handle' => 'postTopics', 'instructions' => 'Keep in step with src/_data/topics.json.', 'options' => array_map(fn($t) => ['label' => $t, 'value' => $t, 'default' => false], ['Accessibility', 'AI and design', 'Web craft', 'Design', 'Field notes'])]));
        $marginNote = $this->field(new PlainText(['name' => 'Margin note', 'handle' => 'marginNote', 'instructions' => 'A line for the margin beside the opener.']));
        $accent = $this->field(new Dropdown(['name' => 'Accent', 'handle' => 'accentColor', 'instructions' => 'Rules, numerals and pull quotes. Only colors that pass AA on paper.', 'options' => [
            ['label' => 'Seal', 'value' => 'seal', 'default' => true],
            ['label' => 'Indigo', 'value' => 'indigo', 'default' => false],
            ['label' => 'Ink', 'value' => 'ink', 'default' => false],
        ]]));
        $variant = $this->field(new Dropdown(['name' => 'Layout', 'handle' => 'layoutVariant', 'options' => [
            ['label' => 'Notebook', 'value' => 'notebook', 'default' => true],
            ['label' => 'Big opener', 'value' => 'big-opener', 'default' => false],
        ]]));
        $stylesheet = $this->field(new PlainText(['name' => 'Stylesheet', 'handle' => 'stylesheet', 'instructions' => 'Optional: a stylesheet in src/css/ for this feature alone, without .css (e.g. feature-orbits).']));
        $isDraft = $this->field(new Lightswitch(['name' => 'Draft', 'handle' => 'isDraft', 'default' => true, 'instructions' => 'Drafts show in dev builds only, like draft: true on a Markdown post.']));

        if (!$entries->getSectionByHandle('features')) {
            $type = $this->entryType('Feature', 'feature', [
                'Content' => [$lede, $blocks],
                'Settings' => [$topics, $marginNote, $isDraft],
                'Art direction' => [$accent, $variant, $stylesheet],
            ], true);
            $section = new Section([
                'name' => 'Features',
                'handle' => 'features',
                'type' => Section::TYPE_CHANNEL,
                'enableVersioning' => true,
                'siteSettings' => [new Section_SiteSettings(['siteId' => $site->id, 'enabledByDefault' => true, 'hasUrls' => false])],
            ]);
            $section->setEntryTypes([$type]);
            $this->must($entries->saveSection($section), $section);

            $gql = Craft::$app->getGql();
            $schema = $gql->getPublicSchema();
            $schema->scope = array_values(array_unique(array_merge($schema->scope ?? [], [
                'sections.' . $section->uid . ':read',
                'volumes.' . $volume->uid . ':read',
            ])));
            $this->must($gql->saveSchema($schema), $schema);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261128_140000_features_model cannot be reverted.\n";
        return false;
    }

    /** @param array $layout fields, or [tab name => fields] */
    private function entryType(string $name, string $handle, array $layout, bool $hasTitle): EntryType
    {
        $entries = Craft::$app->getEntries();
        if ($existing = $entries->getEntryTypeByHandle($handle)) {
            return $existing;
        }
        $type = new EntryType(['name' => $name, 'handle' => $handle, 'hasTitleField' => $hasTitle]);
        if (!$hasTitle) {
            $type->titleFormat = $name;
        }
        $fieldLayout = new FieldLayout(['type' => Entry::class]);
        $tabs = array_is_list($layout) ? ['Content' => $layout] : $layout;
        $models = [];
        $first = true;
        foreach ($tabs as $tabName => $fields) {
            $tab = new FieldLayoutTab(['name' => $tabName, 'layout' => $fieldLayout]);
            $elements = $first && $hasTitle ? [new EntryTitleField()] : [];
            foreach ($fields as $f) {
                $elements[] = new CustomField($f);
            }
            $tab->setElements($elements);
            $models[] = $tab;
            $first = false;
        }
        $fieldLayout->setTabs($models);
        $type->setFieldLayout($fieldLayout);
        $this->must($entries->saveEntryType($type), $type);
        return $type;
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

    private function must(bool $ok, $model): void
    {
        if (!$ok) {
            throw new Exception(get_class($model) . ' not saved: ' . json_encode($model->getErrors()));
        }
    }
}
