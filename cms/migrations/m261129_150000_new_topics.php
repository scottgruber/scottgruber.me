<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fields\Checkboxes;
use craft\helpers\StringHelper;
use yii\base\Exception;

/**
 * New topics for a library of 880 books, and a Practice field.
 *
 *   Nature and climate  → Science and nature (slug science)
 *   Design and the web  → Design and code (programming and art too)
 *   Cycling and sport   → Cycling, sport and health
 *   new: Languages (after China and Taiwan), Food and wine (after Cycling)
 *
 * Chinese language-learning books move from China and Taiwan to Languages.
 * /practice/chinese/ and /practice/guitar/ now list books ticked in the new
 * Practice field, not a whole shelf.
 *
 * Also repairs the Libby import: readable slugs for Chinese titles (the slug
 * maker drops Chinese characters), titles with HTML entities, and one
 * duplicate of Gabriel’s Moon.
 */
class m261129_150000_new_topics extends Migration
{
    private const CHINESE_LEARNING = [
        'essential-mandarin-chinese-grammar', 'basic-patterns-of-chinese-grammar', 'chinese-for-everyday-scenarios',
        'chinese-phrases-for-dummies', 'chinese-proverbs-and-popular-sayings', 'chinese-stories-for-language-learners',
        'contemporary-chinese-short-short-stories', 'continuing-mandarin-chinese-textbook', 'continuing-mandarin-chinese-workbook',
        'dirty-chinese', 'essential-chinese', 'intermediate-chinese-characters', 'intermediate-written-chinese-practice-essentials',
        'just-friends', 'learn-chinese-through-songs-and-rhymes', 'learn-chinese-while-sleeping', 'mandarin-chinese-picture-dictionary',
        'mandarin-chinese-visual-dictionary', 'master-mandarin-chinese-through-short-stories', 'must-know-chinese-slang-words-phrases',
        'my-teacher-is-a-martian', 'short-stories-in-chinese', 'tbcr-bl-bk12', 'the-misadventures-of-zhou-haisheng',
        'the-rise-of-the-monkey-king', 'the-ultimate-guide-to-talking-online-in-chinese', 'tuttle-learning-chinese-characters',
        'unlocking-mandarin-chinese-with-paul-noble', 'xiao-ming-boy-sherlock', 'one-hundred-children-one-hundred-dreams-fireflies-in-the-universe',
        'selected-poems-of-tang-dynasty', 'dong-fang-shuo-and-yuan-xiao', 'dumplings-and-sticky-rice-balls',
        // Chinese titles, by their new slugs (below)
        'kexuejia-dai-ni-du-kehuan', 'sanguo-yanyi-1', 'lao-heshang-he-xiao-heshang-de-gushi',
        'xiaoxiao-xue-huawen-3', 'xiaoxiao-xue-chengyu-1', 'xiaoxiao-xue-chengyu-4',
    ];

    private const GUITAR = [
        'playing-with-ease', 'the-cambridge-companion-to-the-guitar', 'the-classical-guitar-handbook',
        'guitar-theory', 'guitar-theory-for-dummies', 'guitar-zero', 'practicing', 'the-contemporary-guitar',
        'the-inner-game-of-fingerstyle-guitar', 'how-to-practice-music', 'learn-faster-perform-better',
        'practicing-music-by-design', 'the-art-of-practicing', 'the-inner-game-of-music',
    ];

    /** old slug => [new slug, new title or null] */
    private const REPAIRS = [
        '-' => ['kexuejia-dai-ni-du-kehuan', null],
        '260' => ['xin-jing-260', null],
        '1' => ['sanguo-yanyi-1', null],
        '3' => ['xiaoxiao-xue-huawen-3', null],
        '1-250' => ['xiaoxiao-xue-chengyu-1', null],
        '4-250' => ['xiaoxiao-xue-chengyu-4', null],
        '8212-chinese-humorous-children-s-literature-the-story-of-an-old-monk-and-a-littl' => ['lao-heshang-he-xiao-heshang-de-gushi', '中国幽默儿童文学创作·晏苏系列—老和尚和小和尚的故事（Chinese humorous children’s literature: The story of an old monk and a little monk）'],
    ];

    public function safeUp(): bool
    {
        $elements = Craft::$app->getElements();

        // ——— Repairs from the Libby import ———
        $libbyCopy = Entry::find()->section('books')->status(null)->slug('gabriel-s-moon')->readwiseId(':empty:')->one();
        $readwiseCopy = Entry::find()->section('books')->status(null)->slug('gabriel-39-s-moon')->one();
        if ($libbyCopy && $readwiseCopy) {
            $year = max((int)$libbyCopy->getFieldValue('readYear'), (int)$readwiseCopy->getFieldValue('readYear'));
            $isbn = (string)$readwiseCopy->getFieldValue('isbn') ?: (string)$libbyCopy->getFieldValue('isbn');
            $elements->deleteElement($libbyCopy);
            $readwiseCopy->title = 'Gabriel’s Moon';
            $readwiseCopy->slug = 'gabriel-s-moon';
            $readwiseCopy->setFieldValues(['readYear' => $year ?: null, 'isbn' => $isbn]);
            $this->save($readwiseCopy);
        }
        foreach (self::REPAIRS as $old => [$new, $title]) {
            if ($book = Entry::find()->section('books')->status(null)->slug($old)->one()) {
                $book->slug = $new;
                $title && $book->title = $title;
                $this->save($book);
            }
        }

        // ——— Topics ———
        $this->updateShelf('nature', ['title' => 'Science and nature', 'slug' => 'science', 'zh' => '科學與自然', 'aliases' => 'nature, climate, fire']);
        $this->updateShelf('design', ['title' => 'Design and code', 'zh' => '設計與程式', 'aliases' => 'web, code, tech, art']);
        $this->updateShelf('cycling', ['title' => 'Cycling, sport and health', 'zh' => '單車、運動與健康', 'aliases' => 'sport, sports, health']);
        $languages = $this->newShelf('languages', 'Languages', '語言', 'language', 'china');
        $this->newShelf('food', 'Food and wine', '飲食', 'wine, food-and-wine', 'cycling');

        // ——— Practice field ———
        $fields = Craft::$app->getFields();
        $practice = $fields->getFieldByHandle('practice');
        if (!$practice) {
            $practice = new Checkboxes(['name' => 'Practice', 'handle' => 'practice', 'instructions' => 'Lists the book on /practice/chinese/ or /practice/guitar/.', 'options' => [
                ['label' => 'Chinese', 'value' => 'chinese', 'default' => false],
                ['label' => 'Guitar', 'value' => 'guitar', 'default' => false],
            ]]);
            $this->must($fields->saveField($practice), $practice);

            $entries = Craft::$app->getEntries();
            $type = $entries->getEntryTypeByHandle('book');
            $layout = $type->getFieldLayout();
            $tab = $layout->getTabs()[0];
            $new = [];
            foreach ($tab->getElements() as $element) {
                $new[] = $element;
                if ($element instanceof CustomField && $element->getField()->handle === 'shelf') {
                    $added = new CustomField($practice);
                    $added->uid = StringHelper::UUID();
                    $new[] = $added;
                }
            }
            $tab->setElements($new);
            $type->setFieldLayout($layout);
            $this->must($entries->saveEntryType($type), $type);
        }

        foreach (Entry::find()->section('books')->status(null)->slug(self::CHINESE_LEARNING)->all() as $book) {
            $book->setFieldValues(['shelf' => [$languages->id], 'practice' => ['chinese']]);
            $this->save($book);
        }
        foreach (Entry::find()->section('books')->status(null)->slug(self::GUITAR)->all() as $book) {
            $book->setFieldValue('practice', ['guitar']);
            $this->save($book);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261129_150000_new_topics cannot be reverted.\n";
        return false;
    }

    private function updateShelf(string $slug, array $values): void
    {
        $shelf = Entry::find()->section('shelves')->status(null)->slug($slug)->one();
        if (!$shelf) {
            return;
        }
        $shelf->title = $values['title'];
        isset($values['slug']) && $shelf->slug = $values['slug'];
        $shelf->setFieldValues(['zh' => $values['zh'], 'aliases' => $values['aliases']]);
        $this->save($shelf);
    }

    private function newShelf(string $slug, string $title, string $zh, string $aliases, string $after): Entry
    {
        if ($shelf = Entry::find()->section('shelves')->status(null)->slug($slug)->one()) {
            return $shelf;
        }
        $entries = Craft::$app->getEntries();
        $section = $entries->getSectionByHandle('shelves');
        $shelf = new Entry(['sectionId' => $section->id, 'typeId' => $entries->getEntryTypeByHandle('shelf')->id, 'title' => $title, 'slug' => $slug]);
        $shelf->setFieldValues(['zh' => $zh, 'aliases' => $aliases]);
        $this->save($shelf);
        $target = Entry::find()->section('shelves')->status(null)->slug($after)->one();
        Craft::$app->getStructures()->moveAfter($section->structureId, $shelf, $target);
        return $shelf;
    }

    private function save(Entry $entry): void
    {
        $this->must(Craft::$app->getElements()->saveElement($entry), $entry);
    }

    private function must(bool $ok, $model): void
    {
        if (!$ok) {
            throw new Exception(get_class($model) . ' not saved: ' . json_encode($model->getErrors()));
        }
    }
}
