<?php

/**
 * @file
 * Prints a Drupal site's settings, the config objects named as arguments, and
 * its database.
 *
 * CI copies this into the Drupal root of an installed site and runs it with
 * PHP inside DDEV, from that root, then checks the JSON it prints. It boots
 * Drupal fully, without Drush, so config includes settings.php's overrides
 * as the site sees them. For example:
 * @code
 * php environment.php environment_indicator.indicator
 * @endcode
 */

declare(strict_types=1);

use Drupal\Core\DrupalKernel;
use Drupal\Core\Site\Settings;
use Symfony\Component\HttpFoundation\Request;

$autoloader = require __DIR__ . '/autoload.php';
$kernel = DrupalKernel::createFromRequest(Request::create('/'), $autoloader, 'prod');
$kernel->boot();

// Not $config: this runs at global scope, where $config holds settings.php's
// overrides.
$config_objects = [];
foreach (array_slice($argv, 1) as $name) {
    $config_objects[$name] = \Drupal::config($name)->get();
}

echo json_encode([
    'settings' => Settings::getAll(),
    'config' => $config_objects,
    // The database the site booted from, such as the SQLite file that
    // playwright-drupal's settings switch to.
    'database' => \Drupal::database()->getConnectionOptions()['database'],
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
