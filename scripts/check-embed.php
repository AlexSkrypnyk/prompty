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
 * Both read the files in dist/, so build them first with scripts/build.php.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php scripts/check-embed.php
 * @endcode
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/script.php';
require_once __DIR__ . '/lib/embed-library.php';

// The script each edition runs. The output edition has no flow to ask with.
define('SCRIPTS', [
  EMBED_FULL_EDITION => 'playground/05-flows-embed.php',
  'slim' => 'dist/starter.php',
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

  $editions = [EMBED_FULL_EDITION, ...array_keys(EMBED_EDITIONS)];
  $missing = array_diff($editions, array_keys(SCRIPTS));

  if ($missing !== []) {
    throw new \RuntimeException(sprintf('SCRIPTS names no script for these editions: %s.', implode(', ', $missing)));
  }

  foreach ($editions as $edition) {
    $script = SCRIPTS[$edition];
    $source = run_demo($project_dir . '/' . $script);

    // 2 runs that print nothing would otherwise match, so the runs have to
    // reach the end of the script to count.
    if (!str_contains($source, 'Order sent!')) {
      throw new \RuntimeException(sprintf('%s did not reach its end. It printed:%s%s', $script, PHP_EOL, $source));
    }

    foreach (['min' => [], 'compact' => ['--compact']] as $mode => $flags) {
      $embedded_path = $tmp_dir . '/embed.check.php';
      build($project_dir, $script, $embedded_path, [...$flags, '--edition=' . $edition]);

      $embedded = run_demo($embedded_path);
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
    escapeshellarg($project_dir . '/dist/embed.php'),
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
function run_demo(string $script_path): string {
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

run_script(main(...), $argv);
