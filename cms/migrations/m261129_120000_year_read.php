<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use yii\base\Exception;

/**
 * “Year finished” becomes “Year read” (finishedYear → readYear): the year
 * Scott read a book, finished or not. Content is stored by field UID, so the
 * rename keeps any values.
 */
class m261129_120000_year_read extends Migration
{
    public function safeUp(): bool
    {
        $fields = Craft::$app->getFields();
        $field = $fields->getFieldByHandle('finishedYear');
        if (!$field) {
            return true;
        }
        $field->name = 'Year read';
        $field->handle = 'readYear';
        $field->instructions = 'The year you read it, finished or not; a year only. If you read it over several years, the latest. Groups the book on /library/years/. Filled when empty from Readwise highlight dates and Libby loans.';
        if (!$fields->saveField($field)) {
            throw new Exception('Field not saved: ' . json_encode($field->getErrors()));
        }
        return true;
    }

    public function safeDown(): bool
    {
        echo "m261129_120000_year_read cannot be reverted.\n";
        return false;
    }
}
