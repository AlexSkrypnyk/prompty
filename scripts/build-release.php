#!/usr/bin/env php
<?php

/**
 * @file
 * Build the assets of a release and their SHA256SUMS.
 *
 * Copies the class file, which must have its version imprinted, and derives
 * every other class file and payload from that copy, so all of them carry the
 * same version. scripts/lib/release.php lists the assets.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php scripts/build-release.php [<directory> [<class file>]]
 * @endcode
 *
 * The class file defaults to dist/Prompty.php in the project. The directory
 * defaults to dist/, where every file but the class file is removed first. Any
 * other directory must be empty or not exist.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/script.php';
require_once __DIR__ . '/lib/release.php';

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
    throw new \RuntimeException('Usage: php scripts/build-release.php [<directory> [<class file>]]');
  }

  $project_dir = dirname(__DIR__);
  $built_dir = $project_dir . '/' . RELEASE_DIR;
  $dir = $argv[1] ?? $built_dir;
  $is_default = !isset($argv[1]);

  if ($is_default) {
    empty_directory($dir, 'Prompty.php');
  }

  if (!is_dir($dir) && !mkdir($dir, 0755, TRUE) && !is_dir($dir)) {
    throw new \RuntimeException(sprintf('Could not create %s.', $dir));
  }

  if (!$is_default && array_diff(scandir($dir) ?: [], ['.', '..']) !== []) {
    throw new \RuntimeException(sprintf('%s is not empty, and every file in it would be released.', $dir));
  }

  if (!$is_default) {
    copy($argv[2] ?? $built_dir . '/Prompty.php', $dir . '/Prompty.php');
  }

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
 * Remove the files in a directory, except 1.
 *
 * @param string $dir
 *   Path to the directory. It does not have to exist.
 * @param string $kept
 *   The name of the file to keep.
 *
 * @throws \RuntimeException
 *   When the directory holds another directory.
 */
function empty_directory(string $dir, string $kept): void {
  $names = is_dir($dir) ? array_diff(scandir($dir) ?: [], ['.', '..', $kept]) : [];
  $paths = array_map(static fn(string $name): string => $dir . '/' . $name, $names);

  foreach ($paths as $path) {
    if (is_dir($path)) {
      throw new \RuntimeException(sprintf('%s is a directory, which no build writes. Remove it first.', $path));
    }
  }

  array_map(unlink(...), $paths);
}

run_script(main(...), $argv);
