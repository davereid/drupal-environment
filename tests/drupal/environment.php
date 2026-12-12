<?php

/**
 * @file
 * Checks what settings.php sees about the environment, in a Drupal site.
 *
 * CI copies this into the Drupal root and runs it with PHP inside DDEV. It
 * loads settings.php the way Drupal does on every request, which needs no
 * database, installed site, or Drush, so it works on every Drupal version.
 */

declare(strict_types=1);

use Drupal\Core\DrupalKernel;
use Drupal\Core\Site\Settings;
use Symfony\Component\HttpFoundation\Request;

$autoloader = require __DIR__ . '/autoload.php';
DrupalKernel::createFromRequest(Request::create('/'), $autoloader, 'prod');

$actual = Settings::get('drupal_environment');
var_export($actual);
echo PHP_EOL;

// Inside DDEV in CI, both are true (isCi() needs DDEV 1.25.6 or later).
if ($actual !== ['isCi' => true, 'isLocal' => true]) {
    fwrite(STDERR, "Expected isCi() and isLocal() to be TRUE inside DDEV in CI.\n");
    exit(1);
}
