<?php

/**
 * @file
 * Playground - widgets that take their default when nobody answers in time.
 *
 * Leave a prompt alone to see it count down and answer. Press a key to stop
 * the countdown.
 *
 * @code
 * php playground/06-answers-timeout.php
 * php playground/06-answers-timeout.php --no-unicode
 * @endcode
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

echo "\n--- Timeout: pause ---\n";
$r = Prompty::pause('Press any key to start the order...', timeout: 5);
echo '  Result: ' . ($r !== NULL ? 'yes' : 'cancelled') . "\n";

echo "\n--- Timeout: text with a default ---\n";
$r = Prompty::text('Dish name', default: 'pear tart', timeout: 5);
echo '  Result: ' . ($r ?? 'cancelled') . "\n";

echo "\n--- Timeout: a default that is not valid ---\n";

try {
  $r = Prompty::text('Guest name', required: 'Enter a name for the ticket.', timeout: 5);
  echo '  Result: ' . ($r ?? 'cancelled') . "\n";
}
catch (\InvalidArgumentException $e) {
  echo '  Rejected: ' . $e->getMessage() . "\n";
}

echo "\n--- Timeout: a flow, with 1 step that waits forever ---\n";
$results = Prompty::flow()
  ->select('course', 'Course', options: ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'], default: 'main')
  ->multiselect('extras', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'], default: ['bread'])
  ->confirm('send', 'Send order?', timeout: 0)
  ->run(intro: 'Compose an order', outro: 'Order sent!', cancelled: 'Order cancelled.', labels: ['timeout' => 'The kitchen picks in %d s.'], timeout: 5);

if ($results !== NULL) {
  echo PHP_EOL . 'Collected answers:' . PHP_EOL;

  foreach ($results as $key => $value) {
    $display = match (TRUE) {
      is_array($value) => count($value) > 0 ? implode(', ', array_filter($value, is_string(...))) : 'none',
      is_bool($value) => $value ? 'yes' : 'no',
      default => $value,
    };
    echo sprintf('  %s: %s%s', $key, $display, PHP_EOL);
  }
}
