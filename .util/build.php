#!/usr/bin/env php
<?php

/**
 * @file
 * Assemble the files in src/ into the single Prompty.php.
 *
 * Each file in src/ opens with the same preamble: the strict types
 * declaration and the namespace. The assembled file holds the preamble once,
 * then the declaration of each file in the order SOURCES lists them, then the
 * traits COMPOSED lists.
 *
 * A class in COMPOSED holds nothing but use statements, which the build
 * writes from the traits listed for it. The build fails when the statements in
 * src/ differ, because the unit tests run src/.
 *
 * With --check, nothing is written. The check fails when the output file
 * differs from a fresh build.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/build.php [--check] [<source directory> <output file>]
 * @endcode
 */

declare(strict_types=1);

// embed.php reads the license header, the class name and the version from the
// first class, so Prompty.php comes first.
define('SOURCES', [
  'Prompty.php',
  'PromptyStepInterface.php',
  'PromptyFlow.php',
  'PromptyBase.php',
  'PromptyFlowBase.php',
]);

// The classes the build composes, and the traits each one uses. Each trait
// sits in a file of its own name.
define('COMPOSED', [
  'Prompty.php' => [
    'PromptyInputTrait',
    'PromptyTextTrait',
    'PromptySelectTrait',
    'PromptyMultiselectTrait',
    'PromptySuggestTrait',
    'PromptyConfirmTrait',
    'PromptyPauseTrait',
    'PromptyLegendTrait',
    'PromptyFlowTrait',
    'PromptyStepBackTrait',
    'PromptyTasksTrait',
    'PromptyTableBoxTrait',
  ],
  'PromptyFlow.php' => [
    'PromptyTextStepTrait',
    'PromptySelectStepTrait',
    'PromptyMultiselectStepTrait',
    'PromptySuggestStepTrait',
    'PromptyConfirmStepTrait',
    'PromptyPauseStepTrait',
    'PromptyTasksStepTrait',
  ],
]);

define('PREAMBLE', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n");

/**
 * Build or check the assembled file.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When the arguments are not valid, the sources cannot be assembled, the
 *   output cannot be written, or the checked file is stale.
 */
function main(array $argv): void {
  $args = array_slice($argv, 1);
  $paths = array_values(array_diff($args, ['--check']));
  $is_check = $paths !== $args;

  if (!in_array(count($paths), [0, 2], TRUE) || str_starts_with($paths[0] ?? '', '-')) {
    throw new \RuntimeException('Usage: php .util/build.php [--check] [<source directory> <output file>]');
  }

  $project_dir = dirname(__DIR__);
  $source_dir = $paths[0] ?? $project_dir . '/src';
  $output_path = $paths[1] ?? $project_dir . '/Prompty.php';

  $content = assemble($source_dir);

  if ($is_check) {
    if (!is_file($output_path) || file_get_contents($output_path) !== $content) {
      throw new \RuntimeException(sprintf('%s does not match a fresh build of %s. Run "composer build" and commit the result.', $output_path, $source_dir));
    }

    info(sprintf('%s matches a fresh build of %s.', $output_path, $source_dir));

    return;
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
 *   The assembled content.
 *
 * @throws \RuntimeException
 *   When the directory does not hold exactly the files SOURCES and COMPOSED
 *   list, a file does not open with the preamble, or a composed class does not
 *   use exactly the traits COMPOSED lists for it.
 */
function assemble(string $source_dir): string {
  $sources = [...SOURCES, ...array_map(static fn(string $trait): string => $trait . '.php', array_merge(...array_values(COMPOSED)))];
  $files = array_filter(scandir($source_dir) ?: [], static fn(string $file): bool => !str_starts_with($file, '.'));
  $missing = array_diff($sources, $files);
  $unlisted = array_diff($files, $sources);

  if ($missing !== []) {
    throw new \RuntimeException(sprintf('%s has no %s.', $source_dir, implode(', ', $missing)));
  }

  if ($unlisted !== []) {
    throw new \RuntimeException(sprintf('%s holds %s, which .util/build.php does not list.', $source_dir, implode(', ', $unlisted)));
  }

  $declarations = [];

  foreach ($sources as $file) {
    $content = (string) file_get_contents($source_dir . '/' . $file);

    if (!str_starts_with($content, PREAMBLE)) {
      throw new \RuntimeException(sprintf('%s/%s does not open with the preamble that .util/build.php removes.', $source_dir, $file));
    }

    if (isset(COMPOSED[$file])) {
      $composed = compose($content, COMPOSED[$file]);

      if ($composed !== $content) {
        throw new \RuntimeException(sprintf('%s/%s does not use exactly the traits that COMPOSED in .util/build.php lists for it, in the same order.', $source_dir, $file));
      }

      $content = $composed;
    }

    $declarations[] = trim(substr($content, strlen(PREAMBLE)), "\n") . "\n";
  }

  return PREAMBLE . implode("\n", $declarations);
}

/**
 * Write the use statements of a composed class.
 *
 * @param string $content
 *   The source of a class whose body is use statements.
 * @param array<int, string> $traits
 *   The names of the traits the class uses.
 *
 * @return string
 *   The source with 1 use statement for each trait.
 *
 * @throws \RuntimeException
 *   When the source does not hold exactly 1 block of use statements.
 */
function compose(string $content, array $traits): string {
  $statements = implode('', array_map(static fn(string $trait): string => '  use ' . $trait . ";\n", $traits));
  $composed = preg_replace('/^(?:  use \w+;\n)+/m', $statements, $content, -1, $count);

  if ($composed === NULL || $count !== 1) {
    throw new \RuntimeException(sprintf('A composed class needs 1 block of use statements, and has %d.', $count));
  }

  return $composed;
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
