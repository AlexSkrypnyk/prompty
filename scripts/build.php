#!/usr/bin/env php
<?php

/**
 * @file
 * Assemble Prompty.php and the files in src/ into a single file.
 *
 * Prompty.php and each file in src/ and its folders open with the same
 * preamble: the strict types declaration and the namespace. The assembled file
 * holds the preamble once, then the declaration of each file: Prompty.php
 * first, then the others by path, with each class after the class it extends.
 * The file header, which no source file holds, replaces the summary of the
 * first class.
 *
 * A build holds every module, or the ones --edition or --modules names. A
 * class or a method names its module in its docblock, and a class also names
 * the modules it needs. The functions that read and resolve them are in
 * embed.php, so a build and an embed of the same modules hold the same code.
 *
 * A line under the namespace names the build: its version, its modules and the
 * command that builds it again. embed.php writes the line of every file it
 * derives from this one.
 *
 * Without paths, a build with every module goes to dist/Prompty.php, and
 * scripts/build-release.php then writes the other files of a release beside it.
 * A build that --edition or --modules names goes to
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
 * php scripts/build.php [--edition=<name> | --modules=<list>] [--version=<version>] [<source directory> <output file>]
 * @endcode
 *
 * The source directory holds Prompty.php and src/, and defaults to the project.
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/script.php';
require_once __DIR__ . '/lib/release.php';

// embed.php reads the license header, the class name and the version from the
// first class.
define('ENTRY_FILE', 'Prompty.php');

define('VERSION_TOKEN', '__PROMPTY_VERSION__');

// The start of the name of every class in the sources.
define('NAME_PREFIX', 'Prompty');

define('PREAMBLE', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n");

// The title and the license notice, which open the docblock of the first class.
// embed.php keeps that docblock, so each copy of the class file holds them.
define('FILE_HEADER', <<<'HEADER'
 * 🧙Prompty - Zero-dependency interactive CLI prompt library.
 *
 * Copy the contents of this file directly into your script, preserving
 * this header.
 *
 * @license MIT
 * @see LICENSE file for full license text.
 *
 * Copyright (c) 2026 Alex Skrypnyk
 * https://github.com/AlexSkrypnyk/prompty
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software to deal in it without restriction, including the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies, subject to the following condition:
 *
 * This notice must be included in all copies of this file, including when
 * used as a part of other files.

HEADER);

define('USAGE', 'Usage: php scripts/build.php [--edition=<name> | --modules=<list>] [--version=<version>] [<source directory> <output file>]');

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
  $source_dir = $paths[0] ?? $project_dir;
  $is_named = $edition !== NULL || $modules !== NULL;
  $output_path = $paths[1] ?? sprintf('%s/%s/Prompty.php', $project_dir, $is_named ? '.artifacts/build/' . ($edition ?? 'custom') : RELEASE_DIR);

  $assembled = assemble($source_dir);

  if ($version !== NULL) {
    $assembled = str_replace(VERSION_TOKEN, $version, $assembled);
  }

  $content = embed_source_select(name_bundle($assembled), $edition, recorded: $modules)['source'];

  $output_dir = dirname($output_path);

  if (($is_named || $paths === []) && !is_dir($output_dir) && !mkdir($output_dir, 0755, TRUE) && !is_dir($output_dir)) {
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
 *   Path to the directory that holds the entry file and src/.
 *
 * @return string
 *   The assembled content, with every module.
 *
 * @throws \RuntimeException
 *   When a file that has to exist does not, 2 files have the same name, a file
 *   does not open with the preamble, a file does not hold 1 declaration, a
 *   declaration has a name the build does not accept, the file header has no
 *   place, or MODULES does not list the modules the docblocks name.
 */
function assemble(string $source_dir): string {
  $code = [];
  $parents = [];

  $entry = is_file($source_dir . '/' . ENTRY_FILE) ? [ENTRY_FILE] : [];

  foreach ([...$entry, ...list_files($source_dir . '/src', 'src/')] as $path) {
    $file = basename($path);
    $content = (string) file_get_contents($source_dir . '/' . $path);

    if (isset($code[$file])) {
      throw new \RuntimeException(sprintf('%s holds more than 1 %s.', $source_dir, $file));
    }

    if (!str_starts_with($content, PREAMBLE)) {
      throw new \RuntimeException(sprintf('%s/%s does not open with the preamble that scripts/build.php removes.', $source_dir, $path));
    }

    // embed_declarations() does not list enums, so a reduced build loses one.
    if (in_array(T_ENUM, array_column(array_filter(token_get_all($content), is_array(...)), 0), TRUE)) {
      throw new \RuntimeException(sprintf('%s/%s holds an enum, and a source file has to hold a class, a trait or an interface.', $source_dir, $path));
    }

    $declarations = embed_declarations($content);

    if (count($declarations) !== 1) {
      throw new \RuntimeException(sprintf('%s/%s holds %d declarations, and a source file has to hold 1.', $source_dir, $path, count($declarations)));
    }

    $name = $declarations[0]['name'];

    // The embedded code has no namespace, so the prefix alone keeps a class
    // apart from the classes of the script around it.
    if (!str_starts_with($name, NAME_PREFIX) || $name . '.php' !== $file) {
      throw new \RuntimeException(sprintf('%s/%s declares %s, and a source file has to declare a name that starts with %s and matches the name of the file.', $source_dir, $path, $name, NAME_PREFIX));
    }

    // A name with a backslash is a class of PHP, not of a source file.
    $parent = $declarations[0]['parent'];
    $parents[$file] = $parent === NULL || str_contains($parent, '\\') ? NULL : $parent . '.php';
    $code[$file] = trim(substr($content, strlen(PREAMBLE)), "\n") . "\n";
  }

  $missing = array_unique(array_diff([ENTRY_FILE, ...array_filter($parents)], array_keys($code)));

  if ($missing !== []) {
    throw new \RuntimeException(sprintf('%s has no %s.', $source_dir, implode(', ', $missing)));
  }

  $code[ENTRY_FILE] = add_file_header($code[ENTRY_FILE]);

  $assembled = PREAMBLE . implode("\n", array_map(static fn(string $file): string => $code[$file], order_files($parents)));
  assert_modules($assembled);

  return $assembled;
}

/**
 * Replace the summary of the entry class with the file header.
 *
 * @param string $code
 *   The code of the entry file, without the preamble.
 *
 * @return string
 *   The code, with a docblock that opens with the header.
 *
 * @throws \RuntimeException
 *   When the code does not open with a docblock that belongs to the class and
 *   has a summary of 1 line.
 */
function add_file_header(string $code): string {
  $headed = preg_replace('/\A\/\*\*\n \* [^\n]+\n(?=(?: \*\n(?: \*[^\n]*\n)*?)? \*\/\n(?:(?:abstract|final|readonly) )*class )/', "/**\n" . FILE_HEADER, $code, 1, $count);

  if ($headed === NULL || $count !== 1) {
    throw new \RuntimeException(sprintf('Could not add the file header. %s has to open with a docblock directly above its class, with a summary of 1 line.', ENTRY_FILE));
  }

  return $headed;
}

/**
 * Put the source files in the order of the assembled file.
 *
 * The entry file comes first. A script calls the library above the code it
 * embeds, and PHP declares a class before it runs a file only when the class
 * follows the one it extends.
 *
 * @param array<string, string|null> $parents
 *   The file of the class each file extends, or NULL, keyed by file and in the
 *   order of the paths.
 *
 * @return list<string>
 *   The files, each after the file of its parent.
 */
function order_files(array $parents): array {
  $ordered = [ENTRY_FILE];

  foreach (array_keys($parents) as $file) {
    $chain = [];

    for ($next = $file; $next !== NULL && !in_array($next, [...$ordered, ...$chain], TRUE); $next = $parents[$next]) {
      array_unshift($chain, $next);
    }

    array_push($ordered, ...$chain);
  }

  return $ordered;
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
 *   The paths relative to the directory, each after the prefix, without the
 *   hidden ones.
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
  $named = [EMBED_BASE_MODULE, ...embed_modules_tagged(embed_declarations($assembled))];
  $differing = array_unique([...array_diff($listed, $named), ...array_diff($named, $listed)]);

  if ($differing !== []) {
    throw new \RuntimeException(sprintf('Prompty::MODULES and the @prompty-module tags do not both name %s.', implode(', ', $differing)));
  }
}

run_script(main(...), $argv);
