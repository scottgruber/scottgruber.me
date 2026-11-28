<?php
/**
 * General Configuration
 *
 * All of your system's general configuration settings go in here. You can see a
 * list of the available settings in vendor/craftcms/cms/src/config/GeneralConfig.php.
 *
 * @see \craft\config\GeneralConfig
 * @link https://craftcms.com/docs/5.x/reference/config/general.html
 */

use craft\config\GeneralConfig;
use craft\helpers\App;

// One switch, as on Scott's client sites: CRAFT_ENVIRONMENT in .env.
// This Craft only ever runs on the Mac (DDEV), so it's always "dev" today.
$isDev = App::env('CRAFT_ENVIRONMENT') === 'dev';

return GeneralConfig::create()
    // Headless: Craft serves the control panel and GraphQL (/api) only.
    // Eleventy renders every page of scottgruber.me.
    ->headlessMode()
    ->devMode($isDev)
    ->allowAdminChanges($isDev)
    ->disallowRobots()
    // Set the default week start day for date pickers (0 = Sunday, 1 = Monday, etc.)
    ->defaultWeekStartDay(1)
    // Prevent generated URLs from including "index.php"
    ->omitScriptNameInUrls()
    // Prevent user enumeration attacks
    ->preventUserEnumeration()
    // Prevent the front-end Login page
    ->loginPath(false)
    // Enable the Twig sandbox for system messages, etc.
    ->enableTwigSandbox()
    // Set the @webroot alias so the clear-caches command knows where to find CP resources
    ->aliases([
        '@webroot' => dirname(__DIR__) . '/web',
    ])
;
