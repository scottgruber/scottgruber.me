<?php

namespace modules\notebook;

use Craft;
use yii\base\Module as BaseModule;

/**
 * Notebook: keeps Craft in step with Readwise and Strava for scottgruber.me.
 *
 *   php craft notebook/sync            everything
 *   php craft notebook/sync/readwise   books and highlights
 *   php craft notebook/sync/strava     rides
 *
 * Readwise and Strava stay the source of their own data. Craft keeps a copy
 * plus everything Scott decides (shelves, order, notes, featured rides…).
 */
class Module extends BaseModule
{
    public function init(): void
    {
        Craft::setAlias('@modules/notebook', __DIR__);

        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            $this->controllerNamespace = 'modules\\notebook\\console\\controllers';
        }

        parent::init();
    }
}
