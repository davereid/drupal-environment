<?php

/**
 * @file
 * Settings for the Drupal site that CI tests this library in.
 *
 * CI copies this next to the site's settings.php and includes it from there,
 * as a site would, then checks the results with environment.php.
 */

declare(strict_types=1);

use DrupalEnvironment\Environment;

$settings['drupal_environment'] = [
    'isCi' => Environment::isCi(),
    'isLocal' => Environment::isLocal(),
];

// As the README tells sites to.
include Environment::settingsFile();
