<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Assets;
use craft\fs\Local;
use craft\helpers\StringHelper;
use craft\models\Volume;
use yii\base\Exception;

/**
 * A local copy of every Readwise cover, so Craft shows thumbnails and a dead
 * Amazon link doesn't lose a cover.
 *
 *   Readwise covers     (Volume)  web/uploads/readwise-covers, NOT in git:
 *                                 the sync can download it all again
 *   readwiseCoverImage  (Assets)  on the Readwise tab, after the cover URL;
 *                                 the books' thumbnail in the control panel
 */
class m261129_090000_readwise_cover_images extends Migration
{
    public function safeUp(): bool
    {
        $fsService = Craft::$app->getFs();
        if (!$fsService->getFilesystemByHandle('readwiseCovers')) {
            $fs = new Local(['name' => 'Readwise covers', 'handle' => 'readwiseCovers', 'hasUrls' => true, 'url' => '@web/uploads/readwise-covers', 'path' => '@webroot/uploads/readwise-covers']);
            $this->must($fsService->saveFilesystem($fs), $fs);
        }
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle('readwiseCovers');
        if (!$volume) {
            $volume = new Volume(['name' => 'Readwise covers', 'handle' => 'readwiseCovers']);
            $volume->setFsHandle('readwiseCovers');
            $this->must($volumes->saveVolume($volume), $volume);
        }

        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByHandle('readwiseCoverImage');
        if (!$field) {
            $field = new Assets([
                'name' => 'Readwise cover',
                'handle' => 'readwiseCoverImage',
                'sources' => ['volume:' . $volume->uid],
                'maxRelations' => 1,
                'restrictFiles' => true,
                'allowedKinds' => ['image'],
                'defaultUploadLocationSource' => 'volume:' . $volume->uid,
                'instructions' => 'Downloaded by the sync from the cover URL above. To use your own cover, upload it under Cover on the Book tab instead.',
            ]);
            $this->must($fields->saveField($field), $field);
        }

        $entries = Craft::$app->getEntries();
        $type = $entries->getEntryTypeByHandle('book');
        $layout = $type->getFieldLayout();
        if (!$layout->getFieldByHandle('readwiseCoverImage')) {
            $element = new CustomField($field);
            $element->uid = StringHelper::UUID(); // so key() names this element, not a placeholder
            foreach ($layout->getTabs() as $tab) {
                if ($tab->name !== 'Readwise') {
                    continue;
                }
                $elements = [];
                foreach ($tab->getElements() as $existing) {
                    $elements[] = $existing;
                    if ($existing instanceof CustomField && $existing->getField()->handle === 'readwiseCover') {
                        $elements[] = $element;
                    }
                }
                $tab->setElements($elements);
            }
            $layout->thumbFieldKey = $element->key();
            $type->setFieldLayout($layout);
            $this->must($entries->saveEntryType($type), $type);
        }

        $gql = Craft::$app->getGql();
        $schema = $gql->getPublicSchema();
        $scope = 'volumes.' . $volume->uid . ':read';
        if (!in_array($scope, $schema->scope ?? [], true)) {
            $schema->scope = array_values(array_merge($schema->scope ?? [], [$scope]));
            $this->must($gql->saveSchema($schema), $schema);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261129_090000_readwise_cover_images cannot be reverted.\n";
        return false;
    }

    private function must(bool $ok, $model): void
    {
        if (!$ok) {
            throw new Exception(get_class($model) . ' not saved: ' . json_encode($model->getErrors()));
        }
    }
}
