#!/usr/bin/env php
<?php

/**
 * @file
 * Check that embedding does not change what a script does.
 *
 * Each script in SCRIPTS loads the class with require; embedding rewrites it
 * into a copy that carries the class inline and requires nothing. Both run the
 * same code, so anything that differs between what they print is a fault in
 * the embedder.
 *
 * For each named edition, this builds that copy into a temporary path in each
 * embed mode, runs it and the source with the same answers supplied through
 * the environment, and compares the output.
 *
 * Both read the root Prompty.php, so build it first with .util/build.php.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/check-embed.php
 * @endcode
 */

declare(strict_types=1);

// Loads the functions of embed.php without running it.
define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__) . '/embed.php';

// The script each edition runs. The slim edition draws no step numbers, and the
// output edition has no flow to ask with.
define('SCRIPTS', [
  EMBED_FULL_EDITION => 'playground/05-flows-embed.php',
  'slim' => 'starter.php',
  'output' => 'playground/03-output-embed.php',
]);

// Answers for every step of the flow, so neither run waits for a keypress.
define('ANSWERS', [
  'PROMPTY_DISH' => 'plum compote',
  'PROMPTY_COURSE' => 'main',
  'PROMPTY_EXTRAS' => 'bread,olives',
  'PROMPTY_SEND' => 'yes',
]);

/**
 * Compare each edition's source script against an embedded copy of it.
 *
 * @throws \RuntimeException
 *   When an edition has no script, the copy cannot be built, either run does
 *   not finish, or the 2 runs print something different.
 */
function main(): void {
  $project_dir = dirname(__DIR__);
  $tmp_dir = $project_dir . '/.artifacts/tmp';

  if (!is_dir($tmp_dir) && !mkdir($tmp_dir, 0755, TRUE) && !is_dir($tmp_dir)) {
    throw new \RuntimeException(sprintf('Could not create %s.', $tmp_dir));
  }

  foreach ([EMBED_FULL_EDITION, ...array_keys(EMBED_EDITIONS)] as $edition) {
    $script = SCRIPTS[$edition] ?? throw new \RuntimeException(sprintf('SCRIPTS names no script for the %s edition.', $edition));
    $source = run($project_dir . '/' . $script);

    // 2 runs that print nothing would otherwise match, so the runs have to
    // reach the end of the script to count.
    if (!str_contains($source, 'Order sent!')) {
      throw new \RuntimeException(sprintf('%s did not reach its end. It printed:%s%s', $script, PHP_EOL, $source));
    }

    foreach (['min' => [], 'compact' => ['--compact']] as $mode => $flags) {
      $embedded_path = $tmp_dir . '/embed.check.php';
      build($project_dir, $script, $embedded_path, [...$flags, '--edition=' . $edition]);

      $embedded = run($embedded_path);
      unlink($embedded_path);

      if ($source !== $embedded) {
        throw new \RuntimeException(sprintf('Embedding the %s edition in %s mode changed what the script prints.%s%s--- %s%s%s%s--- embedded copy%s%s', $edition, $mode, PHP_EOL, PHP_EOL, $script, PHP_EOL, $source, PHP_EOL, PHP_EOL, $embedded));
      }

      info(sprintf('A %s embed of the %s edition in %s prints what it printed before embedding.', $mode, $edition, $script));
    }
  }
}

/**
 * Build an embedded copy of a script.
 *
 * @param string $project_dir
 *   Path to the project root.
 * @param string $script
 *   The script, relative to the project root.
 * @param string $target_path
 *   Path to build into.
 * @param array<int, string> $flags
 *   Extra embed.php options.
 *
 * @throws \RuntimeException
 *   When the embedder fails or writes nothing.
 */
function build(string $project_dir, string $script, string $target_path, array $flags): void {
  // A kill switch added by embed.php would stop the copy before it prints.
  $cmd = sprintf(
    'php %s --no-killswitch --no-payload-file %s%s %s 2>&1',
    escapeshellarg($project_dir . '/embed.php'),
    implode('', array_map(fn(string $flag): string => escapeshellarg($flag) . ' ', $flags)),
    escapeshellarg($project_dir . '/' . $script),
    escapeshellarg($target_path),
  );

  $output = [];
  $exit = 0;
  exec($cmd, $output, $exit);

  if ($exit !== 0) {
    throw new \RuntimeException(sprintf('The embedder exited with code %d:%s%s', $exit, PHP_EOL, implode(PHP_EOL, $output)));
  }

  if (!is_file($target_path)) {
    throw new \RuntimeException(sprintf('The embedder wrote nothing to %s.', $target_path));
  }
}

/**
 * Run a playground script with every answer supplied.
 *
 * @param string $script_path
 *   Path to the script to run.
 *
 * @return string
 *   Everything the script printed.
 *
 * @throws \RuntimeException
 *   When the script exits with a failure.
 */
function run(string $script_path): string {
  $prefix = '';

  foreach (ANSWERS as $name => $value) {
    $prefix .= $name . '=' . escapeshellarg($value) . ' ';
  }

  $output = [];
  $exit = 0;
  exec($prefix . 'php ' . escapeshellarg($script_path) . ' --no-ansi 2>&1', $output, $exit);

  if ($exit !== 0) {
    throw new \RuntimeException(sprintf('%s exited with code %d:%s%s', $script_path, $exit, PHP_EOL, implode(PHP_EOL, $output)));
  }

  return implode(PHP_EOL, $output);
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
  main();
}
catch (\Exception $exception) {
  error('');
  error('ERROR: ' . $exception->getMessage());
  exit(1);
}
