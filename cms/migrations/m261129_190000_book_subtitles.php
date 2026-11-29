<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\PlainText;
use craft\helpers\StringHelper;
use yii\base\Exception;

/**
 * A Subtitle field on books, right under the title. Titles stay short for
 * spines and lists; the subtitle shows on the book's page and in Favorites.
 * Readwise and Libby don't provide subtitles: they come from the review CSV
 * (looked up on Open Library) or are typed in by hand.
 */
class m261129_190000_book_subtitles extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByHandle('subtitle');
        if (!$field) {
            $field = new PlainText(['name' => 'Subtitle', 'handle' => 'subtitle', 'instructions' => 'Optional, without the colon. Shows under the title on the book’s page.']);
            if (!$fields->saveField($field)) {
                throw new Exception('Field not saved: ' . json_encode($field->getErrors()));
            }
        }

        $entries = Craft::$app->getEntries();
        $type = $entries->getEntryTypeByHandle('book');
        $layout = $type->getFieldLayout();
        if ($layout->getFieldByHandle('subtitle')) {
            return true;
        }
        $tab = $layout->getTabs()[0];
        $elements = [];
        foreach ($tab->getElements() as $element) {
            $elements[] = $element;
            if ($element instanceof EntryTitleField) {
                $added = new CustomField($field);
                $added->uid = StringHelper::UUID();
                $elements[] = $added;
            }
        }
        $tab->setElements($elements);
        $type->setFieldLayout($layout);
        if (!$entries->saveEntryType($type)) {
            throw new Exception('Book entry type not saved: ' . json_encode($type->getErrors()));
        }
        return true;
    }

    public function safeDown(): bool
    {
        echo "m261129_190000_book_subtitles cannot be reverted.\n";
        return false;
    }
}
