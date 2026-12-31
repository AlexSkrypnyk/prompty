<?php

/**
 * @file
 * Playground - a validator or 'required' that rejects an answer and asks again.
 *
 * A rejected answer keeps the widget open with the message under the input.
 * The message clears when the answer changes, and the widget completes only
 * on an answer the validator accepts. In a flow, the validator also receives
 * the answers collected so far.
 *
 * A discovered answer has nobody to ask again, so a rejected one throws:
 *
 * @code
 * php playground/06-answers-validate.php --dish=pear
 * @endcode
 */

declare(strict_types=1);

require __DIR__ . '/../build/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['no-unicode', 'no-ansi', 'dish:']);
Prompty::configure(unicode: !isset($opts['no-unicode']), ansi: !isset($opts['no-ansi']));

$courses = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];
$extras = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];
$seats = ['1' => 'Seat 1', '2' => 'Seat 2', '3' => 'Seat 3', '4' => 'Seat 4'];
$dishes = ['Pear Tart', 'Apple Crumble', 'Onion Soup', 'Lentil Stew', 'Herb Omelette', 'Barley Salad'];
$whole_dish = fn(string $dish): ?string => str_contains($dish, ' ') ? NULL : 'Name the whole dish, such as "pear tart".';

echo "\n--- Text: a single word is rejected ---\n";
$r = Prompty::text('Dish name', placeholder: 'pear tart', description: 'Type a single word, such as "pear", to see the message.', validate: $whole_dish);
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Text: required, an empty answer is rejected ---\n";
$r = Prompty::text('Guest name', required: 'Enter a name for the ticket.');
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Suggest: required, with the default message ---\n";
$r = Prompty::suggest('Dish', options: ['Pear Tart', 'Apple Crumble', 'Onion Soup', 'Lentil Stew'], required: TRUE);
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Suggest: a dish that is not on the menu is rejected ---\n";
$r = Prompty::suggest('Dish', options: $dishes, description: 'Type a dish that is not on the menu to see the message.', transform: fn(string $dish): string => ucwords(trim($dish)), validate: fn(string $dish): ?string => in_array($dish, $dishes, TRUE) ? NULL : 'Pick a dish from the menu.');
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Select: 1 option is rejected ---\n";
$r = Prompty::select('Course', options: $courses, validate: fn(string $course): ?string => $course === 'starter' ? 'The kitchen has stopped serving starters.' : NULL);
echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";

echo "\n--- Multiselect: required, an empty selection is rejected ---\n";
$r = Prompty::multiselect('Seats', options: $seats, required: 'Pick at least one seat.');
echo '  Result: ' . (is_array($r) ? implode(', ', array_filter($r, is_string(...))) : 'cancelled') . "\n";

echo "\n--- Flow: a rule that depends on earlier answers ---\n";
$results = Prompty::flow()
  ->select('course', 'Course', options: $courses, default: 'dessert')
  ->multiselect('extras', 'Extras',
    options: $extras,
    default: ['olives'],
    validate: fn(array $picked, array $r): ?string => $r['course'] === 'dessert' && in_array('olives', $picked, TRUE) ? 'Olives are not served with dessert.' : NULL,
  )
  ->multiselect('seats', 'Seats', options: $seats)
  ->confirm('send', 'Send order?',
    validate: fn(bool $should_send, array $r): ?string => $should_send && $r['seats'] === [] ? 'Pick a seat before sending the order.' : NULL,
  )
  ->run(cancelled: 'Order cancelled.');

if (is_array($results)) {
  echo PHP_EOL . 'Collected answers:' . PHP_EOL;

  foreach ($results as $key => $value) {
    $display = match (TRUE) {
      $value === NULL => 'skipped',
      is_array($value) => count($value) > 0 ? implode(', ', array_filter($value, is_string(...))) : 'none',
      is_bool($value) => $value ? 'yes' : 'no',
      default => $value,
    };
    echo sprintf('  %s: %s%s', $key, $display, PHP_EOL);
  }
}

echo "\n--- Text: a discovered answer is validated too ---\n";
$flag = is_string($opts['dish'] ?? NULL) ? $opts['dish'] : NULL;
echo '  Source: ' . ($flag === NULL ? 'no --dish flag, so the widget asks' : '--dish=' . var_export($flag, TRUE)) . "\n";

try {
  $r = Prompty::text('Dish name', placeholder: 'pear tart', discovered: $flag, validate: $whole_dish);
  echo '  Result: ' . (is_string($r) ? $r : 'cancelled') . "\n";
}
catch (\InvalidArgumentException $exception) {
  echo '  Rejected: ' . $exception->getMessage() . "\n";
}
