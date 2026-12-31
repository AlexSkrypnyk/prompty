<?php

/**
 * @file
 * Playground - path widget standalone.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

// The demos complete the files in playground/menus/.
chdir(__DIR__);

echo "\n--- Path: from a directory ---\n";
$r = Prompty::path('Menu file', default: './menus/');
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Path: directories only ---\n";
$r = Prompty::path('Menu folder', default: './menus/', directories_only: TRUE);
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Path: an existing file ---\n";
$r = Prompty::path('Menu file',
  placeholder: './menus/summer.txt',
  description: 'Printed for every table.',
  validate: fn(string $path): ?string => is_file($path) ? NULL : 'Pick a menu that exists.',
);
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";
