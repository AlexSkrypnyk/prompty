<?php

/**
 * @file
 * Playground - textarea widget standalone.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

$lines = static fn(mixed $answer): string => is_string($answer) ? str_replace("\n", ' / ', $answer) : 'cancelled';

echo "\n--- Textarea: basic ---\n";
$r = Prompty::textarea('Kitchen note', placeholder: 'No onions, please.', description: 'Read out before the order is cooked.');
echo '  Result: ' . $lines($r) . "\n";

echo "\n--- Textarea: with editable default ---\n";
$r = Prompty::textarea('Kitchen note', default: "No nuts, please.\nCream on the side.");
echo '  Result: ' . $lines($r) . "\n";

echo "\n--- Textarea: 3 rows at a time ---\n";
$r = Prompty::textarea('Kitchen note', default: "No nuts, please.\nCream on the side.\nWarm the bread.\nRing the bell.\nCall the table.", rows: 3);
echo '  Result: ' . $lines($r) . "\n";

echo "\n--- Textarea: given by the script ---\n";
$r = Prompty::textarea('Kitchen note', discovered: "No nuts, please.\nCream on the side.");
echo '  Result: ' . $lines($r) . "\n";

echo "\n--- Textarea: required ---\n";
$r = Prompty::textarea('Kitchen note', required: TRUE);
echo '  Result: ' . $lines($r) . "\n";
