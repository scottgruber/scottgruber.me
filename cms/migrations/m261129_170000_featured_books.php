<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\fieldlayoutelements\CustomField;
use craft\helpers\StringHelper;
use yii\base\Exception;

/**
 * Featured books: Scott’s most important books, shown under Favorites at
 * the top of /library/. Reuses the Featured lightswitch from Rides, with
 * its own instructions on the Book tab, after Publish.
 */
class m261129_170000_featured_books extends Migration
{
    public function safeUp(): bool
    {
        $field = Craft::$app->getFields()->getFieldByHandle('featured');
        $entries = Craft::$app->getEntries();
        $type = $entries->getEntryTypeByHandle('book');
        $layout = $type->getFieldLayout();
        if ($layout->getFieldByHandle('featured')) {
            return true;
        }

        $tab = $layout->getTabs()[0];
        $elements = [];
        foreach ($tab->getElements() as $element) {
            $elements[] = $element;
            if ($element instanceof CustomField && $element->getField()->handle === 'publish') {
                $added = new CustomField($field);
                $added->uid = StringHelper::UUID();
                $added->instructions = 'One of your most important books: shown under Favorites at the top of /library/. Needs Publish on.';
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
        echo "m261129_170000_featured_books cannot be reverted.\n";
        return false;
    }
}
