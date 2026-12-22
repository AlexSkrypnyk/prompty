<?php

/**
 * @file
 * The files of a release, for the scripts that build and check them.
 *
 * This is the only list of the assets. .util/build-release.php writes them and
 * a SHA256SUMS that names each one, and .util/check-embed-release.php compares
 * a directory with the list. The release workflow reads the names from
 * SHA256SUMS.
 */

declare(strict_types=1);

// Loads the functions of embed.php without running it.
define('EMBED_LIBRARY', TRUE);
require_once dirname(__DIR__) . '/embed.php';

// Where a build puts the files, relative to the project. Git ignores it.
define('RELEASE_DIR', 'build');

define('RELEASE_SUMS', 'SHA256SUMS');

// Files that SHA256SUMS cannot list: itself, its signature and the bundle that
// attests it.
define('RELEASE_UNLISTED', [RELEASE_SUMS, 'SHA256SUMS.asc', 'Prompty.intoto.jsonl']);

// Files released as they are in the project.
define('RELEASE_COPIED', ['PromptyTestTrait.php', 'starter.php', 'embed.php']);

define('RELEASE_MODES', ['min' => [], 'compact' => ['--compact']]);

/**
 * List the class file of each edition.
 *
 * @return array<string, string>
 *   File names keyed by edition.
 */
function release_class_files(): array {
  $files = [EMBED_FULL_EDITION => 'Prompty.php'];

  foreach (array_keys(EMBED_EDITIONS) as $edition) {
    $files[$edition] = sprintf('Prompty.%s.php', $edition);
  }

  return $files;
}

/**
 * List the files that embed.php writes from Prompty.php.
 *
 * @return array<string, list<string>>
 *   The embed.php options that write each file, keyed by file name.
 */
function release_minified_files(): array {
  $files = [];

  foreach (release_class_files() as $edition => $class_file) {
    foreach (RELEASE_MODES as $mode => $flags) {
      $name = sprintf('%s.%s', basename($class_file, '.php'), $mode);
      $files[$name . '.php'] = [...$flags, '--edition=' . $edition, '--stdout'];
      $files[$name . '.payload'] = [...$flags, '--edition=' . $edition, '--payload'];
    }
  }

  return $files;
}

/**
 * List the files that SHA256SUMS lists.
 *
 * @return list<string>
 *   The file names, sorted.
 */
function release_assets(): array {
  $assets = [...array_values(release_class_files()), ...array_keys(release_minified_files()), ...RELEASE_COPIED];
  sort($assets);

  return $assets;
}

/**
 * Reduce the full class file to an edition.
 *
 * @param string $dir
 *   The directory holding Prompty.php.
 * @param string $edition
 *   The edition.
 *
 * @return string
 *   The content of the edition's class file.
 *
 * @throws \RuntimeException
 *   When Prompty.php cannot be reduced to the edition.
 */
function release_class_content(string $dir, string $edition): string {
  return embed_source_select((string) file_get_contents($dir . '/Prompty.php'), $edition)['source'];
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
function release_embed(string $dir, array $args, bool $must_pass = TRUE): int {
  $cmd = 'php ' . escapeshellarg($dir . '/embed.php') . ' ' . implode(' ', array_map(escapeshellarg(...), $args)) . ' 2>&1';

  $output = [];
  $exit = 0;
  exec($cmd, $output, $exit);

  if ($must_pass && $exit !== 0) {
    throw new \RuntimeException(sprintf('embed.php %s exited with code %d:%s%s', implode(' ', $args), $exit, PHP_EOL, implode(PHP_EOL, $output)));
  }

  return $exit;
}
