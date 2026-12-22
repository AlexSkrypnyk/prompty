#!/usr/bin/env php
<?php

/**
 * @file
 * Check that a set of release assets is complete and embeds into a script.
 *
 * The directory must hold the assets that .util/release.php lists and a
 * SHA256SUMS that names each of them, and nothing else but the signature and
 * the attestation bundle.
 *
 * This compares every class file and payload with the one built again from
 * Prompty.php. For each mode and set of modules, it embeds Prompty.php into a
 * copy of starter.php with that embed.php, runs 'embed.php --check --sums' on
 * it, and confirms that a copy with 1 changed byte fails the same check. It
 * repeats that with the class file of each smaller edition as the source.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/check-embed-release.php <directory>
 * @endcode
 */

declare(strict_types=1);

require_once __DIR__ . '/release.php';

/**
 * Check the assets in a directory.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When a file is missing or not expected, an asset differs from a fresh one,
 *   embedding fails, the check fails, or a changed copy passes the check.
 */
function main(array $argv): void {
  $dir = $argv[1] ?? '';

  check_list($dir);
  check_content($dir);

  // A release lists no checksum for a custom set, so it proves the rebuild.
  $sets = ['custom' => ['--edition=slim', '--with=tasks,legend']];

  foreach (release_class_files() as $edition => $file) {
    $sets[$edition] = ['--edition=' . $edition];

    if ($edition !== EMBED_FULL_EDITION) {
      $sets[$file] = ['--source', $dir . '/' . $file];
    }
  }

  foreach (RELEASE_MODES as $mode => $mode_flags) {
    foreach ($sets as $set => $set_flags) {
      check_embed($dir, $set . ' ' . $mode, [...$mode_flags, ...$set_flags]);
    }
  }
}

/**
 * Check that the directory and SHA256SUMS name the assets of a release.
 *
 * @param string $dir
 *   The directory holding the assets.
 *
 * @throws \RuntimeException
 *   When either one lacks an asset or names another file.
 */
function check_list(string $dir): void {
  if (!is_file($dir . '/' . RELEASE_SUMS)) {
    throw new \RuntimeException(sprintf('%s is missing from "%s".', RELEASE_SUMS, $dir));
  }

  $lists = [
    sprintf('"%s"', $dir) => array_diff(scandir($dir) ?: [], ['.', '..'], RELEASE_UNLISTED),
    RELEASE_SUMS => array_keys(embed_sums_parse((string) file_get_contents($dir . '/' . RELEASE_SUMS))),
  ];

  foreach ($lists as $name => $files) {
    $missing = array_diff(release_assets(), $files);
    $unknown = array_diff($files, release_assets());

    if ($missing !== []) {
      throw new \RuntimeException(sprintf('%s is missing from %s.', implode(', ', $missing), $name));
    }

    if ($unknown !== []) {
      throw new \RuntimeException(sprintf('%s is in %s, and .util/release.php does not list it.', implode(', ', $unknown), $name));
    }
  }

  info(sprintf('The directory and %s hold the %d assets of a release.', RELEASE_SUMS, count(release_assets())));
}

/**
 * Check that each class file and payload is what Prompty.php builds.
 *
 * @param string $dir
 *   The directory holding the assets.
 *
 * @throws \RuntimeException
 *   When embed.php fails or a file differs.
 */
function check_content(string $dir): void {
  $fresh = [];

  foreach (release_class_files() as $edition => $file) {
    $fresh[$file] = release_class_content($dir, $edition);
  }

  foreach (release_minified_files() as $file => $flags) {
    $path = $dir . '/fresh.tmp';
    release_embed($dir, [...$flags, $path]);
    $fresh[$file] = file_get_contents($path);
    unlink($path);
  }

  foreach ($fresh as $file => $content) {
    if ($content !== file_get_contents($dir . '/' . $file)) {
      throw new \RuntimeException(sprintf('%s is not what embed.php writes from Prompty.php.', $file));
    }

    info(sprintf('%s is what embed.php writes from Prompty.php.', $file));
  }
}

/**
 * Embed and check the assets with 1 set of flags.
 *
 * @param string $dir
 *   The directory holding the assets.
 * @param string $name
 *   What the flags embed, for the messages.
 * @param array<int, string> $flags
 *   The embed.php options.
 *
 * @throws \RuntimeException
 *   When embedding fails, the check fails, or a changed copy passes it.
 */
function check_embed(string $dir, string $name, array $flags): void {
  $embedded = $dir . '/embedded.php';
  $changed = $dir . '/changed.php';

  copy($dir . '/starter.php', $embedded);
  release_embed($dir, [...$flags, '--no-verify', '--no-payload-file', $embedded]);
  release_embed($dir, ['--check', $embedded, '--sums', $dir . '/' . RELEASE_SUMS]);

  $content = (string) file_get_contents($embedded);
  file_put_contents($changed, (string) preg_replace('/^(\/\/ @embed-start[^\n]*\n)/m', '$1 ', $content, 1));

  if (release_embed($dir, ['--check', $changed, '--sums', $dir . '/' . RELEASE_SUMS], FALSE) === 0) {
    throw new \RuntimeException(sprintf('The %s embed with 1 changed byte passed the check.', $name));
  }

  unlink($embedded);
  unlink($changed);
  info(sprintf('The %s embed verifies against %s, and a changed copy does not.', $name, RELEASE_SUMS));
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
