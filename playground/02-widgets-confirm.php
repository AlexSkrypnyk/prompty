<?php

/**
 * @file
 * Playground - confirm widget standalone.
 */

declare(strict_types=1);

require __DIR__ . '/../build/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

echo "\n--- Confirm: default yes ---\n";
$r = Prompty::confirm('Send order?');
echo '  Result: ' . ($r !== NULL ? ($r ? 'yes' : 'no') : 'cancelled') . "\n";

echo "\n--- Confirm: default no ---\n";
$r = Prompty::confirm('Add garnish?', default: FALSE);
echo '  Result: ' . ($r !== NULL ? ($r ? 'yes' : 'no') : 'cancelled') . "\n";

echo "\n--- Confirm: with description and help ---\n";
$r = Prompty::confirm('Fire the mains?', description: 'The kitchen starts cooking at once.', help: 'Make sure the table is ready.');
echo '  Result: ' . ($r !== NULL ? ($r ? 'yes' : 'no') : 'cancelled') . "\n";
