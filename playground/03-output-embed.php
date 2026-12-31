<?php

/**
 * @file
 * Playground - a script that asks nothing, which the output edition runs.
 *
 * The embedder is tested against it, as CONTRIBUTING.md covers under "The
 * embedded demos".
 */

declare(strict_types=1);

// phpcs:disable
// @embed-start
require_once __DIR__ . '/../build/Prompty.php';
use AlexSkrypnyk\Prompty\Prompty;
// @embed-end
// phpcs:enable

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

Prompty::intro('Kitchen order');
Prompty::note('The kitchen opens at 5pm.');
Prompty::task('Setting the table', action: fn(): array => ['Table 7', 'Seats 2 and 4'], success: 'Table set');
Prompty::task('Poaching the pears', action: function (): bool {
  echo "Syrup at a low simmer\nPears in, lid half on\n";

  return FALSE;
}, failure: 'Pears are not soft yet', stream: TRUE);
Prompty::table([
  ['Dish', 'Pear tart'],
  ['Course', 'Dessert'],
  ['Extras', 'Bread, olives'],
]);
Prompty::box("Plate the tart, then:\n  ring the bell\n  call the table", title: 'Order ready');
Prompty::outro('Order sent!');
