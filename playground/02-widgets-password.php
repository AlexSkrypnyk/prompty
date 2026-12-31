<?php

/**
 * @file
 * Playground - password widget standalone.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

echo "\n--- Password: with description and help ---\n";
$r = Prompty::password('Pantry code', description: 'Opens the pantry door.', help: 'Ask the head chef.');
echo '  Result: ' . (is_string($r) ? strlen($r) . ' characters' : 'cancelled') . "\n";

echo "\n--- Password: given by the script ---\n";
$r = Prompty::password('Pantry code', discovered: 'quince73');
echo '  Result: ' . (is_string($r) ? strlen($r) . ' characters' : 'cancelled') . "\n";

echo "\n--- Password: given by the script and rejected ---\n";

try {
  Prompty::password('Pantry code', discovered: 'plum', validate: fn(string $code): ?string => strlen($code) < 8 ? 'The code has at least 8 characters.' : NULL);
}
catch (\InvalidArgumentException $invalid_argument_exception) {
  echo '  ' . $invalid_argument_exception->getMessage() . "\n";
}

echo "\n--- Password: required ---\n";
$r = Prompty::password('Pantry code', required: TRUE);
echo '  Result: ' . (is_string($r) ? strlen($r) . ' characters' : 'cancelled') . "\n";
