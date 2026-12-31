<?php

/**
 * @file
 * Playground - number widget standalone.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

echo "\n--- Number: with limits ---\n";
$r = Prompty::number('Guests', default: 2, description: 'How many places to lay.', min: 1, max: 12, help: 'Up and down to change.');
echo '  Result: ' . ($r ?? 'cancelled') . "\n";

echo "\n--- Number: with a step ---\n";
$r = Prompty::number('Resting time', default: 20, description: 'Minutes before serving.', min: 0, max: 60, step: 5);
echo '  Result: ' . ($r ?? 'cancelled') . "\n";

echo "\n--- Number: given by the script ---\n";
$r = Prompty::number('Guests', min: 1, max: 12, discovered: '4');
echo '  Result: ' . $r . "\n";

echo "\n--- Number: given by the script and rejected ---\n";

try {
  Prompty::number('Guests', min: 1, max: 12, discovered: '20');
}
catch (\InvalidArgumentException $invalid_argument_exception) {
  echo '  ' . $invalid_argument_exception->getMessage() . "\n";
}
