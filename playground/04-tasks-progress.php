<?php

/**
 * @file
 * Playground - progress bars for work with a known number of steps.
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi', 'no-interaction']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']), interactive: !isset($opts['no-interaction']));

$orders = [
  'Pear Tart',
  'Apple Crumble',
  'Onion Soup',
  'Lentil Stew',
  'Herb Omelette',
  'Barley Salad',
  'Plum Compote',
  'Walnut Loaf',
];

echo "\n--- Progress: hint and result ---\n";
$r = Prompty::progress('Setting the tables', items: [4, 7, 12], action: function (int $table): string {
  usleep(500000);

  return 'Table ' . $table;
}, hint: 'Window side first', success: fn(array $tables): string => sprintf('%d tables set', count($tables)));
echo '  Result: ' . implode(', ', array_filter($r, is_string(...))) . "\n";

echo "\n--- Progress: longer list ---\n";
$r = Prompty::progress('Plating the orders', items: $orders, action: function (string $order): string {
  usleep(500000);

  return $order;
}, success: 'All orders plated');
echo '  Result: ' . count($r) . " orders\n";

echo "\n--- Progress: inside a streamed task ---\n";
$was_prepared = Prompty::task('Preparing the order', action: function () use ($orders): bool {
  echo "Order for table 7\n";

  Prompty::progress('Plating the orders', items: array_slice($orders, 0, 3), action: function (string $order): string {
    usleep(300000);
    echo $order . "\n";

    return $order;
  }, success: 'All orders plated');

  return TRUE;
}, success: 'Order ready', stream: TRUE);
echo '  Result: ' . var_export($was_prepared, TRUE) . "\n";

echo "\n--- Progress: failure ---\n";

try {
  Prompty::progress('Pressing the fruit', items: ['Apple', 'Pear', 'Plum', 'Quince'], action: function (string $fruit): string {
    usleep(500000);

    return $fruit === 'Plum' ? throw new \RuntimeException('The plums are not ripe.') : $fruit;
  });
}
catch (\RuntimeException $runtime_exception) {
  echo '  Result: ' . (Prompty::isDrawn($runtime_exception) ? 'failed, and already drawn' : $runtime_exception->getMessage()) . "\n";
}

echo "\n--- Progress: no items ---\n";
$r = Prompty::progress('Plating the orders', items: [], action: fn(string $order): string => $order, success: 'No orders to plate');
echo '  Result: ' . count($r) . " orders\n";
