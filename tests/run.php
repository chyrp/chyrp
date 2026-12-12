<?php
/**
 * Runs the HTTP tests: `composer test [-- phpunit options]`.
 * Installs the test dependencies (tests/composer.json) first when needed.
 */

$tests = __DIR__;
$composer = getenv("COMPOSER_BINARY") ?: "composer";
$phpunit = $tests."/vendor/bin/phpunit";
$installed = $tests."/vendor/composer/installed.json";

if (!is_file($phpunit) or !is_file($installed) or filemtime($tests."/composer.lock") > filemtime($installed)) {
    passthru(escapeshellarg(PHP_BINARY)." ".escapeshellarg($composer)." --working-dir=".escapeshellarg($tests).
             " install --no-interaction --no-progress --no-plugins --quiet", $status);
    if ($status !== 0)
        exit($status);
}

$args = array_map("escapeshellarg", array_slice($argv, 1));
passthru(escapeshellarg(PHP_BINARY)." ".escapeshellarg($phpunit)." --configuration ".escapeshellarg($tests."/phpunit.xml").
         " ".implode(" ", $args), $status);
exit($status);
