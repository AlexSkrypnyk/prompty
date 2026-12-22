#!/usr/bin/env php
<?php

/**
 * @file
 * Assemble the files in src/ into a single Prompty.php.
 *
 * Each file in src/ opens with the same preamble: the strict types
 * declaration and the namespace. The assembled file holds the preamble once,
 * then the declaration of each file: SOURCES first, in its order, then the
 * traits in the order the classes use them.
 *
 * A build holds every module, or the ones --edition or --modules names. A
 * trait names its module and the modules it needs in its docblock. The
 * functions that read and resolve them are in embed.php, so a build and an
 * embed of the same modules hold the same code.
 *
 * Without paths, a build with every module goes to Prompty.php. A build that
 * --edition or --modules names goes to .artifacts/build/<name>/Prompty.php,
 * where <name> is the edition, or 'custom' for --modules.
 *
 * With --check, nothing is written. The check fails when the output file
 * differs from a fresh build.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/build.php [--check] [--edition=<name> | --modules=<list>] [<source directory> <output file>]
 * @endcode
 */

declare(strict_types=1);

// Loads the functions of embed.php without running it.
define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__) . '/embed.php';

// embed.php reads the license header, the class name and the version from the
// first class, so Prompty.php comes first.
define('SOURCES', [
  'Prompty.php',
  'PromptyStepInterface.php',
  'PromptyFlow.php',
  'PromptyBase.php',
  'PromptyFlowBase.php',
]);

define('PREAMBLE', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n");

define('USAGE', 'Usage: php .util/build.php [--check] [--edition=<name> | --modules=<list>] [<source directory> <output file>]');

/**
 * Build or check the assembled file.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When the arguments are not valid, the sources cannot be assembled, the
 *   modules do not resolve, the output cannot be written, or the checked file
 *   is stale.
 */
function main(array $argv): void {
  $is_check = FALSE;
  $edition = NULL;
  $modules = NULL;
  $paths = [];

  foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--check') {
      $is_check = TRUE;
    }
    elseif (preg_match('/^--edition=(.+)$/', $arg, $match) === 1) {
      $edition = $match[1];
    }
    elseif (preg_match('/^--modules=(.+)$/', $arg, $match) === 1) {
      $modules = explode(',', $match[1]);
    }
    elseif (str_starts_with($arg, '-')) {
      throw new \RuntimeException(USAGE);
    }
    else {
      $paths[] = $arg;
    }
  }

  if (!in_array(count($paths), [0, 2], TRUE) || ($edition !== NULL && $modules !== NULL)) {
    throw new \RuntimeException(USAGE);
  }

  $project_dir = dirname(__DIR__);
  $source_dir = $paths[0] ?? $project_dir . '/src';
  $is_named = $edition !== NULL || $modules !== NULL;
  $output_path = $paths[1] ?? $project_dir . ($is_named ? sprintf('/.artifacts/build/%s/Prompty.php', $edition ?? 'custom') : '/Prompty.php');

  $content = embed_source_select(assemble($source_dir), $edition, recorded: $modules)['source'];

  if ($is_check) {
    if (!is_file($output_path) || file_get_contents($output_path) !== $content) {
      throw new \RuntimeException(sprintf('%s does not match a fresh build of %s. Run "composer build" and commit the result.', $output_path, $source_dir));
    }

    info(sprintf('%s matches a fresh build of %s.', $output_path, $source_dir));

    return;
  }

  $output_dir = dirname($output_path);

  if ($is_named && !is_dir($output_dir) && !mkdir($output_dir, 0755, TRUE) && !is_dir($output_dir)) {
    throw new \RuntimeException(sprintf('Could not create %s.', $output_dir));
  }

  if (file_put_contents($output_path, $content) === FALSE) {
    throw new \RuntimeException(sprintf('Could not write %s.', $output_path));
  }

  info(sprintf('Built %s from %s.', $output_path, $source_dir));
}

/**
 * Join the source files into the content of a single file.
 *
 * @param string $source_dir
 *   Path to the directory that holds the source files.
 *
 * @return string
 *   The assembled content, with every module.
 *
 * @throws \RuntimeException
 *   When a source file is missing, a trait is not used by any class, a file
 *   does not open with the preamble, or MODULES does not list the modules the
 *   docblocks name.
 */
function assemble(string $source_dir): string {
  $files = array_values(array_filter(scandir($source_dir) ?: [], static fn(string $file): bool => !str_starts_with($file, '.')));
  $contents = [];
  $code = [];

  foreach ($files as $file) {
    $content = (string) file_get_contents($source_dir . '/' . $file);

    if (!str_starts_with($content, PREAMBLE)) {
      throw new \RuntimeException(sprintf('%s/%s does not open with the preamble that .util/build.php removes.', $source_dir, $file));
    }

    $contents[$file] = $content;
    $code[$file] = trim(substr($content, strlen(PREAMBLE)), "\n") . "\n";
  }

  $sources = SOURCES;

  foreach (array_intersect(SOURCES, $files) as $file) {
    foreach (embed_declarations($contents[$file]) as $declaration) {
      array_push($sources, ...array_map(static fn(string $trait): string => $trait . '.php', embed_used_traits($declaration)));
    }
  }

  $missing = array_diff($sources, $files);
  $unlisted = array_diff($files, $sources);

  if ($missing !== []) {
    throw new \RuntimeException(sprintf('%s has no %s.', $source_dir, implode(', ', $missing)));
  }

  if ($unlisted !== []) {
    throw new \RuntimeException(sprintf('%s holds %s, which no class uses and .util/build.php does not list.', $source_dir, implode(', ', $unlisted)));
  }

  $assembled = PREAMBLE . implode("\n", array_map(static fn(string $file): string => $code[$file], $sources));
  assert_modules($assembled);

  return $assembled;
}

/**
 * Check that MODULES lists the modules the docblocks name.
 *
 * @param string $assembled
 *   The assembled content, with every module.
 *
 * @throws \RuntimeException
 *   When the 2 differ.
 */
function assert_modules(string $assembled): void {
  $listed = embed_source_modules($assembled) ?? [];
  $named = [EMBED_BASE_MODULE, ...array_filter(array_column(embed_declarations($assembled), 'module'))];
  $differing = array_unique([...array_diff($listed, $named), ...array_diff($named, $listed)]);

  if ($differing !== []) {
    throw new \RuntimeException(sprintf('Prompty::MODULES and the @prompty-module tags do not both name %s.', implode(', ', $differing)));
  }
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
