#!/usr/bin/env php
<?php

/**
 * @file
 * Build the assets of a release and their SHA256SUMS.
 *
 * Copies the class file, which must have its version imprinted, and derives
 * every other class file and payload from that copy, so all of them carry the
 * same version. .util/release.php lists the assets.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/build-release.php [<directory> [<class file>]]
 * @endcode
 *
 * The directory defaults to build/ in the project, which is emptied first. Any
 * other directory must be empty or not exist. The class file defaults to the
 * root Prompty.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/release.php';

/**
 * Build the assets into a directory.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When the arguments are not valid, the directory holds files, or an asset
 *   cannot be built.
 */
function main(array $argv): void {
  if (!in_array(count($argv), [1, 2, 3], TRUE)) {
    throw new \RuntimeException('Usage: php .util/build-release.php [<directory> [<class file>]]');
  }

  $project_dir = dirname(__DIR__);
  $dir = $argv[1] ?? $project_dir . '/' . RELEASE_DIR;

  if (!isset($argv[1])) {
    empty_directory($dir);
  }

  if (!is_dir($dir) && !mkdir($dir, 0755, TRUE) && !is_dir($dir)) {
    throw new \RuntimeException(sprintf('Could not create %s.', $dir));
  }

  if (array_diff(scandir($dir) ?: [], ['.', '..']) !== []) {
    throw new \RuntimeException(sprintf('%s is not empty, and every file in it would be released.', $dir));
  }

  copy($argv[2] ?? $project_dir . '/Prompty.php', $dir . '/Prompty.php');

  foreach (RELEASE_COPIED as $file) {
    copy($project_dir . '/' . $file, $dir . '/' . $file);
  }

  foreach (release_class_files() as $edition => $file) {
    if ($edition !== EMBED_FULL_EDITION) {
      file_put_contents($dir . '/' . $file, release_class_content($dir, $edition));
    }
  }

  foreach (release_minified_files() as $file => $flags) {
    release_embed($dir, [...$flags, $dir . '/' . $file]);
  }

  $sums = '';

  foreach (release_assets() as $asset) {
    $sums .= sprintf("%s  %s\n", hash_file('sha256', $dir . '/' . $asset), $asset);
    info(sprintf('Built %s (%s bytes).', $asset, number_format((int) filesize($dir . '/' . $asset))));
  }

  file_put_contents($dir . '/' . RELEASE_SUMS, $sums);
}

/**
 * Remove the files in a directory.
 *
 * @param string $dir
 *   Path to the directory. It does not have to exist.
 *
 * @throws \RuntimeException
 *   When the directory holds another directory.
 */
function empty_directory(string $dir): void {
  $paths = is_dir($dir) ? array_map(static fn(string $name): string => $dir . '/' . $name, array_diff(scandir($dir) ?: [], ['.', '..'])) : [];

  foreach ($paths as $path) {
    if (is_dir($path)) {
      throw new \RuntimeException(sprintf('%s is a directory, which no build writes. Remove it first.', $path));
    }
  }

  array_map(unlink(...), $paths);
}

/**
 * Print an informational message.
 *
 * @param string $message
 *   The message to print.
 */
function info(string $message): void {
  if (getenv('SCRIPT_QUIET') === '1') {
    return;
  }

  print $message . PHP_EOL;
}

/**
 * Print an error message to STDERR.
 *
 * Not silenced by SCRIPT_QUIET, so failures surface in quiet runs.
 *
 * @param string $message
 *   The message to print.
 */
function error(string $message): void {
  fwrite(STDERR, $message . PHP_EOL);
}

ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli' || !empty($_SERVER['REMOTE_ADDR'])) {
  die('This script can be only ran from the command line.');
}

set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
  if ((error_reporting() & $severity) === 0) {
    return FALSE;
  }
  throw new \ErrorException($message, 0, $severity, $file, $line);
});

try {
  main($argv);
}
catch (\Exception $exception) {
  error('');
  error('ERROR: ' . $exception->getMessage());
  exit(1);
}
