<?php

/**
 * @file
 * Playground - text and textarea widgets that open in an external editor.
 *
 * Set VISUAL or EDITOR, then press Ctrl+G in a widget.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']), legend: TRUE);

$lines = static fn(mixed $answer): string => is_string($answer) ? str_replace("\n", ' / ', $answer) : 'cancelled';

echo "\n--- Editor: textarea ---\n";
$r = Prompty::textarea('Kitchen note', default: "No nuts, please.\nCream on the side.", editor: TRUE);
echo '  Result: ' . $lines($r) . "\n";

echo "\n--- Editor: text, where a newline becomes a space ---\n";
$r = Prompty::text('Kitchen note', placeholder: 'no onions', editor: TRUE);
echo '  Result: ' . $lines($r) . "\n";
