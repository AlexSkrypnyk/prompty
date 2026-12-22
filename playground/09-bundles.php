<?php

/**
 * @file
 * Playground - the bundles of a release, compared.
 *
 * Asks which bundles in build/ to try, then runs 09-bundles-questions.php with
 * each one. 'composer build' writes the bundles.
 */

declare(strict_types=1);

use AlexSkrypnyk\Prompty\Prompty;

require __DIR__ . '/../Prompty.php';

$dir = __DIR__ . '/../build';
$bundles = [];

foreach (glob($dir . '/Prompty*.php') ?: [] as $path) {
  // The test trait has no such line, and is not a bundle.
  if (preg_match('/^\/\/ Bundle: .+ Modules: (\S+)\. Rebuild: .+$/m', (string) file_get_contents($path), $match) === 1) {
    $bundles[basename($path)] = [
      'modules' => substr_count($match[1], ',') + 1,
      'bytes' => (int) filesize($path),
      'line' => $match[0],
    ];
  }
}

if ($bundles === []) {
  fwrite(STDERR, 'build/ holds no bundles. Run "composer build" first.' . PHP_EOL);
  exit(1);
}

// The bundles of 1 edition have the same modules, so they sort together.
uasort($bundles, fn(array $a, array $b): int => [$b['modules'], $b['bytes']] <=> [$a['modules'], $a['bytes']]);

$names = array_keys($bundles);
$hints = array_map(fn(array $bundle): string => sprintf('%s bytes, %d modules', number_format($bundle['bytes']), $bundle['modules']), $bundles);
$picked = Prompty::multiselect('Bundles to try', options: array_combine($names, $names), default: $names, hints: $hints);

foreach ($picked ?? [] as $name) {
  echo PHP_EOL . '=== ' . $name . ', ' . $hints[$name] . PHP_EOL . $bundles[$name]['line'] . PHP_EOL . PHP_EOL;

  // 1 process can load only 1 bundle, because they all declare the same class.
  // With no descriptors, the process reads and draws on this terminal.
  $pipes = [];
  $process = proc_open([PHP_BINARY, __DIR__ . '/09-bundles-questions.php', $dir . '/' . $name], [], $pipes);

  if (!is_resource($process) || proc_close($process) !== 0) {
    fwrite(STDERR, $name . ' failed.' . PHP_EOL);
    exit(1);
  }
}
