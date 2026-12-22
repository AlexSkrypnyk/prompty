#!/usr/bin/env php
<?php

/**
 * @file
 * Check that a set of release assets embeds into a script that verifies.
 *
 * The directory must hold embed.php, Prompty.php, starter.php, the payload of
 * each mode and a SHA256SUMS that lists Prompty.php and embed.php. For each
 * mode, this compares the payload with the one that embed.php writes from
 * Prompty.php. For each mode and set of modules, it embeds Prompty.php into a
 * copy of starter.php with that embed.php, runs 'embed.php --check --sums' on
 * it, and confirms that a copy with 1 changed byte fails the same check.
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

define('MODES', ['min' => [], 'compact' => ['--compact']]);

// A release lists no checksum for a custom set, so it proves the rebuild.
define('MODULE_SETS', [
  'full' => ['--edition=full'],
  'slim' => ['--edition=slim'],
  'custom' => ['--edition=slim', '--with=tasks,legend'],
]);

/**
 * Embed and check the assets in a directory in every mode.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When an asset is missing, a payload differs from a fresh one, embedding
 *   fails, the check fails, or a changed copy passes the check.
 */
function main(array $argv): void {
  $dir = $argv[1] ?? '';

  $payloads = array_map(static fn(string $mode): string => sprintf('Prompty.%s.payload', $mode), array_keys(MODES));

  foreach (['embed.php', 'Prompty.php', 'starter.php', 'SHA256SUMS', ...$payloads] as $asset) {
    if (!is_file($dir . '/' . $asset)) {
      throw new \RuntimeException(sprintf('%s is missing from "%s".', $asset, $dir));
    }
  }

  foreach (MODES as $mode => $mode_flags) {
    check_payload($dir, $mode, $mode_flags);

    foreach (MODULE_SETS as $set => $set_flags) {
      check($dir, $set . ' ' . $mode, [...$mode_flags, ...$set_flags]);
    }
  }
}

/**
 * Check that the payload of a mode is what embed.php writes from Prompty.php.
 *
 * @param string $dir
 *   The directory holding the assets.
 * @param string $mode
 *   The mode.
 * @param array<int, string> $flags
 *   The embed.php options of the mode.
 *
 * @throws \RuntimeException
 *   When embed.php fails or the payloads differ.
 */
function check_payload(string $dir, string $mode, array $flags): void {
  $payload = sprintf('Prompty.%s.payload', $mode);
  $fresh = $dir . '/fresh.payload';

  run($dir, [...$flags, '--payload', $fresh], TRUE);
  $is_same = file_get_contents($fresh) === file_get_contents($dir . '/' . $payload);
  unlink($fresh);

  if (!$is_same) {
    throw new \RuntimeException(sprintf('%s is not what embed.php writes from Prompty.php.', $payload));
  }

  info(sprintf('%s is what embed.php writes from Prompty.php.', $payload));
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
function check(string $dir, string $name, array $flags): void {
  $embedded = $dir . '/embedded.php';
  $changed = $dir . '/changed.php';

  copy($dir . '/starter.php', $embedded);
  run($dir, array_merge($flags, ['--no-verify', '--no-payload-file', $embedded]), TRUE);
  run($dir, ['--check', $embedded, '--sums', $dir . '/SHA256SUMS'], TRUE);

  $content = (string) file_get_contents($embedded);
  file_put_contents($changed, (string) preg_replace('/^(\/\/ @embed-start[^\n]*\n)/m', '$1 ', $content, 1));

  if (run($dir, ['--check', $changed, '--sums', $dir . '/SHA256SUMS'], FALSE) === 0) {
    throw new \RuntimeException(sprintf('A %s embed with 1 changed byte passed the check.', $name));
  }

  unlink($embedded);
  unlink($changed);
  info(sprintf('A %s embed verifies against SHA256SUMS, and a changed copy does not.', $name));
}

/**
 * Run the embed.php in a directory.
 *
 * @param string $dir
 *   The directory holding embed.php.
 * @param array<int, string> $args
 *   The arguments.
 * @param bool $must_pass
 *   Whether a non-zero exit is an error.
 *
 * @return int
 *   The exit code.
 *
 * @throws \RuntimeException
 *   When $must_pass is set and embed.php fails.
 */
function run(string $dir, array $args, bool $must_pass): int {
  $cmd = 'php ' . escapeshellarg($dir . '/embed.php') . ' ' . implode(' ', array_map(escapeshellarg(...), $args)) . ' 2>&1';

  $output = [];
  $exit = 0;
  exec($cmd, $output, $exit);

  if ($must_pass && $exit !== 0) {
    throw new \RuntimeException(sprintf('embed.php %s exited with code %d:%s%s', implode(' ', $args), $exit, PHP_EOL, implode(PHP_EOL, $output)));
  }

  return $exit;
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
