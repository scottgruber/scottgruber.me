<?php

namespace craft\contentmigrations;

use Craft;
use craft\db\Migration;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\fields\Assets;
use craft\fields\Lightswitch;
use craft\fields\Number;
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
 * Rides, copied from Strava by `php craft notebook/sync/strava`.
 *
 *   Rides        (Channel)  one entry per outdoor ride; Strava fills the
 *                           Strava tab, Scott picks featured rides and adds
 *                           a title, caption and photos
 *   Ride photos  (Volume)   web/uploads/rides, NOT in git (the repo is public
 *                           and originals can carry location data)
 *
 * Only the year of a ride is stored, never its date or time.
 */
class m261128_130000_rides_model extends Migration
{
    public function safeUp(): bool
    {
        $site = Craft::$app->getSites()->getPrimarySite();

        $fsService = Craft::$app->getFs();
        if (!$fsService->getFilesystemByHandle('ridePhotos')) {
            $fs = new Local(['name' => 'Ride photos', 'handle' => 'ridePhotos', 'hasUrls' => true, 'url' => '@web/uploads/rides', 'path' => '@webroot/uploads/rides']);
            $this->must($fsService->saveFilesystem($fs), $fs);
        }
        $volumes = Craft::$app->getVolumes();
        $volume = $volumes->getVolumeByHandle('ridePhotos');
        if (!$volume) {
            $volume = new Volume(['name' => 'Ride photos', 'handle' => 'ridePhotos']);
            $volume->setFsHandle('ridePhotos');
            $this->must($volumes->saveVolume($volume), $volume);
        }

        // Scott’s fields
        $featured = $this->field(new Lightswitch(['name' => 'Featured', 'handle' => 'featured', 'default' => false, 'instructions' => 'Show this ride under “Featured rides”, with its shape trimmed at both ends.']));
        $rideTitle = $this->field(new PlainText(['name' => 'Title on the site', 'handle' => 'rideTitle', 'instructions' => 'Optional. Defaults to the Strava name.']));
        $caption = $this->field(new PlainText(['name' => 'Caption', 'handle' => 'caption', 'multiline' => true, 'initialRows' => 3]));
        $photos = $this->field(new Assets(['name' => 'Photos', 'handle' => 'photos', 'sources' => ['volume:' . $volume->uid], 'maxRelations' => 3, 'restrictFiles' => true, 'allowedKinds' => ['image'], 'defaultUploadLocationSource' => 'volume:' . $volume->uid, 'instructions' => 'Up to three. Only public places: nothing near home. Location data is stripped when the site is built.']));

        // Strava’s fields, refreshed by every sync
        $stravaId = $this->field(new PlainText(['name' => 'Strava ID', 'handle' => 'stravaId']));
        $sportType = $this->field(new PlainText(['name' => 'Sport', 'handle' => 'sportType']));
        $rideYear = $this->field(new Number(['name' => 'Year', 'handle' => 'rideYear', 'decimals' => 0, 'previewFormat' => Number::FORMAT_NONE]));
        $distance = $this->field(new Number(['name' => 'Distance (m)', 'handle' => 'distanceMeters', 'decimals' => 1]));
        $climb = $this->field(new Number(['name' => 'Climb (m)', 'handle' => 'climbMeters', 'decimals' => 1]));
        $polyline = $this->field(new PlainText(['name' => 'Route (summary polyline)', 'handle' => 'polyline', 'multiline' => true, 'initialRows' => 2, 'instructions' => 'Never published as is: the site trims both ends and draws a sketch.']));

        $entries = Craft::$app->getEntries();
        if (!$entries->getSectionByHandle('rides')) {
            $type = $entries->getEntryTypeByHandle('ride') ?? new EntryType(['name' => 'Ride', 'handle' => 'ride']);
            $layout = new FieldLayout(['type' => Entry::class]);
            $tabs = [];
            foreach (['Ride' => [$featured, $rideTitle, $caption, $photos], 'Strava' => [$stravaId, $sportType, $rideYear, $distance, $climb, $polyline]] as $name => $fields) {
                $tab = new FieldLayoutTab(['name' => $name, 'layout' => $layout]);
                $elements = $name === 'Ride' ? [new EntryTitleField()] : [];
                foreach ($fields as $f) {
                    $elements[] = new CustomField($f);
                }
                $tab->setElements($elements);
                $tabs[] = $tab;
            }
            $layout->setTabs($tabs);
            $type->setFieldLayout($layout);
            $this->must($entries->saveEntryType($type), $type);

            $section = new Section([
                'name' => 'Rides',
                'handle' => 'rides',
                'type' => Section::TYPE_CHANNEL,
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
        echo "m261128_130000_rides_model cannot be reverted.\n";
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

    private function must(bool $ok, $model): void
    {
        if (!$ok) {
            throw new Exception(get_class($model) . ' not saved: ' . json_encode($model->getErrors()));
        }
    }
}
