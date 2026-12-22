#!/usr/bin/env php
<?php

/**
 * @file
 * Assemble the files in src/ into a single Prompty.php.
 *
 * Each file in src/ and its folders opens with the same preamble: the strict
 * types declaration and the namespace. The assembled file holds the preamble
 * once, then the declaration of each file: SOURCES first, in its order, then
 * the interfaces and the traits in the order the classes name them.
 *
 * Prompty.php is in src/ itself. Every other file is in the folder of its
 * module, such as src/FlowTree/ for 'flow-tree', and a file that names no
 * module is in src/Base/.
 *
 * A build holds every module, or the ones --edition or --modules names. A
 * trait names its module and the modules it needs in its docblock. The
 * functions that read and resolve them are in embed.php, so a build and an
 * embed of the same modules hold the same code.
 *
 * A line under the namespace names the build: its version, its modules and the
 * command that builds it again. embed.php writes the line of every file it
 * derives from this one.
 *
 * Without paths, a build with every module goes to Prompty.php, and
 * .util/build-release.php then writes the files of a release to build/. A build
 * that --edition or --modules names goes to
 * .artifacts/build/<name>/Prompty.php, where <name> is the edition, or 'custom'
 * for --modules. Git ignores all of them.
 *
 * --version replaces the version token in the source. Without it, the class
 * reports 'development'.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 *
 * Usage:
 * @code
 * php .util/build.php [--edition=<name> | --modules=<list>] [--version=<version>] [<source directory> <output file>]
 * @endcode
 */

declare(strict_types=1);

// Loads the functions of embed.php without running it.
define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__) . '/embed.php';

// embed.php reads the license header, the class name and the version from the
// first class, so Prompty.php comes first. PHP has to declare its parent before
// it runs the file. It does so only for a class that has no trait and no
// interface and that follows its own parent. The other classes follow theirs.
define('SOURCES', [
  'Prompty.php',
  'PromptySeams.php',
  'PromptyBase.php',
  'PromptyFlowBase.php',
  'PromptyFlow.php',
  'PromptyStepInterface.php',
]);

define('VERSION_TOKEN', '__PROMPTY_VERSION__');

define('PREAMBLE', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n");

define('USAGE', 'Usage: php .util/build.php [--edition=<name> | --modules=<list>] [--version=<version>] [<source directory> <output file>]');

/**
 * Build the assembled file, and the files of a release from it.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When the arguments are not valid, the sources cannot be assembled, the
 *   modules do not resolve, the output cannot be written, or the files of a
 *   release cannot be built.
 */
function main(array $argv): void {
  $edition = NULL;
  $modules = NULL;
  $version = NULL;
  $paths = [];

  foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--edition=(.+)$/', $arg, $match) === 1) {
      $edition = $match[1];
    }
    elseif (preg_match('/^--modules=(.+)$/', $arg, $match) === 1) {
      $modules = explode(',', $match[1]);
    }
    elseif (preg_match('/^--version=([0-9A-Za-z][0-9A-Za-z.+_-]*)$/D', $arg, $match) === 1) {
      $version = $match[1];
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

  $assembled = assemble($source_dir);

  if ($version !== NULL) {
    $assembled = str_replace(VERSION_TOKEN, $version, $assembled);
  }

  $content = embed_source_select(name_bundle($assembled), $edition, recorded: $modules)['source'];

  $output_dir = dirname($output_path);

  if ($is_named && !is_dir($output_dir) && !mkdir($output_dir, 0755, TRUE) && !is_dir($output_dir)) {
    throw new \RuntimeException(sprintf('Could not create %s.', $output_dir));
  }

  // Renamed into place, so a script that loads the file during a build never
  // reads part of it.
  $partial_path = sprintf('%s.%d', $output_path, getmypid());

  if (file_put_contents($partial_path, $content) === FALSE || !rename($partial_path, $output_path)) {
    throw new \RuntimeException(sprintf('Could not write %s.', $output_path));
  }

  info(sprintf('Built %s from %s.', $output_path, $source_dir));

  if ($is_named || $paths !== []) {
    return;
  }

  $exit = 0;
  passthru('php ' . escapeshellarg(__DIR__ . '/build-release.php'), $exit);

  if ($exit !== 0) {
    throw new \RuntimeException('Could not build the files of a release.');
  }
}

/**
 * Add the line that names the build.
 *
 * @param string $assembled
 *   The assembled content, with every module.
 *
 * @return string
 *   The content with the line under the namespace.
 */
function name_bundle(string $assembled): string {
  $line = embed_bundle_line(embed_source_identity(token_get_all($assembled)), embed_source_modules($assembled) ?? [], TRUE);

  return PREAMBLE . $line . "\n\n" . substr($assembled, strlen(PREAMBLE));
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
 *   When a source file is missing, 2 files have the same name, no class names
 *   an interface or a trait, a file does not open with the preamble, a file is
 *   not in the folder of its module, or MODULES does not list the modules the
 *   docblocks name.
 */
function assemble(string $source_dir): string {
  $paths = list_files($source_dir);
  $contents = [];
  $code = [];

  foreach ($paths as $path) {
    $file = basename($path);
    $content = (string) file_get_contents($source_dir . '/' . $path);

    if (isset($contents[$file])) {
      throw new \RuntimeException(sprintf('%s holds more than 1 %s.', $source_dir, $file));
    }

    if (!str_starts_with($content, PREAMBLE)) {
      throw new \RuntimeException(sprintf('%s/%s does not open with the preamble that .util/build.php removes.', $source_dir, $path));
    }

    $contents[$file] = $content;
    $code[$file] = trim(substr($content, strlen(PREAMBLE)), "\n") . "\n";
  }

  $files = array_keys($contents);
  $interfaces = [];
  $traits = [];

  foreach (array_intersect(SOURCES, $files) as $file) {
    foreach (embed_declarations($contents[$file]) as $declaration) {
      array_push($interfaces, ...embed_implemented_interfaces($declaration));
      array_push($traits, ...embed_used_traits($declaration));
    }
  }

  $sources = [...SOURCES, ...array_map(static fn(string $name): string => $name . '.php', [...$interfaces, ...$traits])];

  $missing = array_diff($sources, $files);
  $unlisted = array_diff($files, $sources);

  if ($missing !== []) {
    throw new \RuntimeException(sprintf('%s has no %s.', $source_dir, implode(', ', $missing)));
  }

  if ($unlisted !== []) {
    throw new \RuntimeException(sprintf('%s holds %s, which no class names and .util/build.php does not list.', $source_dir, implode(', ', $unlisted)));
  }

  $assembled = PREAMBLE . implode("\n", array_map(static fn(string $file): string => $code[$file], $sources));
  assert_modules($assembled);

  foreach ($paths as $path) {
    assert_folder($path, $contents[basename($path)]);
  }

  return $assembled;
}

/**
 * List the files in a directory and the directories below it.
 *
 * @param string $dir
 *   Path to the directory.
 * @param string $prefix
 *   The path to put before each name, ending with a slash, or ''.
 *
 * @return list<string>
 *   The paths relative to the directory, without the hidden ones.
 */
function list_files(string $dir, string $prefix = ''): array {
  $files = [];

  foreach (scandir($dir) ?: [] as $name) {
    if (str_starts_with($name, '.')) {
      continue;
    }

    if (is_dir($dir . '/' . $name)) {
      array_push($files, ...list_files($dir . '/' . $name, $prefix . $name . '/'));
    }
    else {
      $files[] = $prefix . $name;
    }
  }

  return $files;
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
 * Check that a source file is in the folder of its module.
 *
 * @param string $path
 *   The path of the file, relative to the source directory.
 * @param string $content
 *   The content of the file.
 *
 * @throws \RuntimeException
 *   When the file is in another folder.
 */
function assert_folder(string $path, string $content): void {
  if ($path === SOURCES[0]) {
    return;
  }

  $module = embed_declarations($content)[0]['module'] ?? EMBED_BASE_MODULE;
  $folder = str_replace('-', '', ucwords($module, '-'));

  if (dirname($path) !== $folder) {
    throw new \RuntimeException(sprintf('%s is in the "%s" module, so it belongs in %s/.', $path, $module, $folder));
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
