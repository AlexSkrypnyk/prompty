<?php

/**
 * @file
 * PHPUnit bootstrap that runs the unit tests against an assembled file.
 *
 * The PROMPTY_BUILD environment variable holds the path of the file. Composer
 * maps the library's classes to Prompty.php and src/, so they are left out of
 * the autoloader: a class or a trait that the build does not hold then stays
 * undefined.
 */

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (!$loader instanceof ClassLoader) {
  throw new \RuntimeException('Composer did not return its autoloader. Run "composer install".');
}

$build = getenv('PROMPTY_BUILD');

if ($build === FALSE || !is_file($build)) {
  throw new \RuntimeException('Set PROMPTY_BUILD to the path of the assembled file to test.');
}

$entry_path = realpath(dirname(__DIR__, 2) . '/Prompty.php');
$source_dir = realpath(dirname(__DIR__, 2) . '/src') . DIRECTORY_SEPARATOR;
$class_map = array_filter($loader->getClassMap(), static fn(string $path): bool => realpath($path) !== $entry_path && !str_starts_with((string) realpath($path), $source_dir));

$build_loader = new ClassLoader();
$build_loader->addClassMap($class_map);

foreach ($loader->getPrefixesPsr4() as $prefix => $paths) {
  $build_loader->setPsr4($prefix, $paths);
}

foreach ($loader->getPrefixes() as $prefix => $paths) {
  $build_loader->set($prefix, $paths);
}

$loader->unregister();
$build_loader->register();

require_once $build;
