#!/usr/bin/env php
<?php

/**
 * @file
 * Run the unit tests against builds that hold some of the modules.
 *
 * Builds each named edition, and each module with only the modules it needs,
 * and runs the unit tests that belong to the modules of the build. A module
 * that calls another one without naming it in its docblock fails its own run,
 * which a build with every module would not show.
 *
 * The builds go to .artifacts/build/.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/test-builds.php [<edition or module> ...]
 * @endcode
 */

declare(strict_types=1);

// Loads the functions of embed.php without running it.
define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__) . '/embed.php';

/**
 * Build and test the named editions and modules, or all of them.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When a name is unknown, a build fails or a test run fails.
 */
function main(array $argv): void {
  $project_dir = dirname(__DIR__);
  $full_path = $project_dir . '/.artifacts/build/full/Prompty.php';
  run(['php', $project_dir . '/.util/build.php', '--edition=full']);

  $declarations = embed_declarations((string) file_get_contents($full_path));
  $available = embed_source_modules((string) file_get_contents($full_path)) ?? [];
  $builds = [];

  foreach ([EMBED_FULL_EDITION, ...array_keys(EMBED_EDITIONS)] as $edition) {
    $builds[$edition] = ['flag' => '--edition=' . $edition, 'modules' => embed_edition_modules($edition, $available)];
  }

  foreach ($available as $module) {
    $modules = with_needs($module, $declarations);
    $builds[$module] = ['flag' => '--modules=' . implode(',', $modules), 'modules' => $modules];
  }

  $names = array_slice($argv, 1) ?: array_keys($builds);
  $unknown = array_diff($names, array_keys($builds));

  if ($unknown !== []) {
    throw new \RuntimeException(sprintf('Unknown edition or module "%s". The names are: %s.', implode('", "', $unknown), implode(', ', array_keys($builds))));
  }

  $failed = [];

  foreach ($names as $name) {
    $path = sprintf('%s/.artifacts/build/%s/Prompty.php', $project_dir, $name);
    info(sprintf('%s: %s', $name, implode(', ', $builds[$name]['modules'])));

    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, TRUE) && !is_dir(dirname($path))) {
      throw new \RuntimeException(sprintf('Could not create %s.', dirname($path)));
    }

    run(['php', $project_dir . '/.util/build.php', $builds[$name]['flag'], $project_dir . '/src', $path]);

    if (!test($project_dir, $path, array_values(array_diff($available, $builds[$name]['modules'])))) {
      $failed[] = $name;
    }
  }

  if ($failed !== []) {
    throw new \RuntimeException(sprintf('The tests failed for: %s.', implode(', ', $failed)));
  }
}

/**
 * List the base, a module and every module it needs, directly or not.
 *
 * @param string $module
 *   The module.
 * @param list<array{module: string|null, requires: list<string>}> $declarations
 *   The declarations of the assembled file.
 *
 * @return list<string>
 *   The module names.
 */
function with_needs(string $module, array $declarations): array {
  $modules = array_values(array_unique([EMBED_BASE_MODULE, $module]));

  // Modules appended here are visited too, so their needs are added as well.
  for ($index = 0; $index < count($modules); $index++) {
    foreach ($declarations as $declaration) {
      if ($declaration['module'] === $modules[$index]) {
        array_push($modules, ...array_diff($declaration['requires'], $modules));
      }
    }
  }

  return $modules;
}

/**
 * Run the unit tests against a build.
 *
 * @param string $project_dir
 *   Path to the project root.
 * @param string $build_path
 *   Path to the assembled file.
 * @param list<string> $missing
 *   The modules the build leaves out.
 *
 * @return bool
 *   TRUE when the tests passed.
 */
function test(string $project_dir, string $build_path, array $missing): bool {
  $command = [
    'php',
    $project_dir . '/vendor/bin/phpunit',
    '--configuration=' . $project_dir . '/phpunit.xml',
    '--bootstrap=' . $project_dir . '/tests/phpunit/bootstrap-build.php',
    '--no-coverage',
    '--no-logging',
    '--no-progress',
    '--do-not-cache-result',
    '--fail-on-empty-test-suite',
    '--exclude-group=functional',
    // These tests read the files in src/.
    '--exclude-group=source',
    ...array_map(static fn(string $module): string => '--exclude-group=module:' . $module, $missing),
  ];

  putenv('PROMPTY_BUILD=' . $build_path);
  passthru(implode(' ', array_map(escapeshellarg(...), $command)), $exit);

  return $exit === 0;
}

/**
 * Run a command that has to pass.
 *
 * @param array<int, string> $command
 *   The command and its arguments.
 *
 * @throws \RuntimeException
 *   When the command fails.
 */
function run(array $command): void {
  $output = [];
  $exit = 0;
  exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $exit);

  if ($exit !== 0) {
    throw new \RuntimeException(sprintf('%s exited with code %d:%s%s', implode(' ', $command), $exit, PHP_EOL, implode(PHP_EOL, $output)));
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
