<?php

/**
 * @file
 * Fixture - a spinner task, a streamed task and a bar drawn to a terminal.
 *
 * Pass --signal=<path> for the file that ends the action of the spinner task.
 * Prints EXITED once all 3 have drawn their result.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';
require __DIR__ . '/wait-for-file.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['signal:']);
$signal = isset($opts['signal']) && is_string($opts['signal']) ? $opts['signal'] : NULL;

Prompty::configure(unicode: FALSE, width: 80);

$oven = Prompty::task('Preheating the oven', action: function () use ($signal): string {
  if ($signal !== NULL) {
    wait_for_file($signal);
  }

  return '180';
}, success: fn(string $degrees): string => sprintf('Oven at %s', $degrees));

// escapeshellarg() blanks double quotes on Windows, so the code uses single
// quotes.
$command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg("foreach (range(1, 6) as \$i) { echo 'Tray ', \$i, ' in', PHP_EOL; usleep(20000); } fwrite(STDERR, 'Fan cycling' . PHP_EOL);") . ' 2>&1';

$tart = Prompty::task('Baking the tart', action: function () use ($command): bool {
  echo "Oven at 180\n";
  passthru($command);

  return TRUE;
}, success: 'Tart baked', stream: TRUE);

$plates = Prompty::progress('Plating the orders', items: ['soup', 'stew'], action: strtoupper(...), success: 'All orders plated');

echo 'Answers: ' . var_export([$oven, $tart, implode(' ', array_filter($plates, is_string(...)))], TRUE) . PHP_EOL;
echo 'EXITED' . PHP_EOL;
