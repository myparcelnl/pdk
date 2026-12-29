<?php

declare(strict_types=1);

/**
 * Suppress E_DEPRECATED during test execution on PHP 8.1+.
 *
 * Older vendor packages (Pest v1, Symfony, PHP-DI and its opis/closure
 * dependency, etc.) trigger deprecations on these versions, and Pest turns
 * those into fatal errors. This also hides deprecations in our own code.
 */
if (PHP_VERSION_ID >= 80100) {
    error_reporting(E_ALL & ~E_DEPRECATED);
}

require __DIR__ . '/../vendor/autoload.php';
