<?php

/**
 * @file
 * Playground - plain mode, which asks line by line for screen readers.
 *
 * Every question is printed once, and a typed line answers it. Enter :cancel
 * to leave a question, and :back to return to the previous step of the flow.
 *
 * @code
 * php playground/07-display-plain.php
 * PLAIN_PROMPTS=1 php playground/05-flows.php
 * @endcode
 */

declare(strict_types=1);

require __DIR__ . '/../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

Prompty::configure(plain: TRUE);

$extras = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

/**
 * Prints a widget result on 1 line.
 *
 * @param mixed $result
 *   What the widget returned.
 */
function show(mixed $result): void {
  echo '  Result: ' . ($result === NULL ? 'cancelled' : var_export($result, TRUE)) . "\n";
}

echo "\n--- Plain: text with a default ---\n";
show(Prompty::text('Dish name', default: 'pear tart'));

echo "\n--- Plain: textarea ---\n";
show(Prompty::textarea('Kitchen note', placeholder: 'No onions, please.'));

echo "\n--- Plain: password ---\n";
$code = Prompty::password('Pantry code', description: 'Opens the pantry door.');
echo '  Result: ' . ($code === NULL ? 'cancelled' : strlen($code) . ' characters') . "\n";

echo "\n--- Plain: number ---\n";
show(Prompty::number('Guests', default: 2, min: 1, max: 12));

echo "\n--- Plain: select with headings and a disabled option ---\n";
show(Prompty::select('Dish',
  options: [
    'Mains' => ['stew' => 'Lentil Stew', 'omelette' => 'Herb Omelette'],
    'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
  ],
  disabled: ['tart' => 'The pastry oven is off'],
));

echo "\n--- Plain: suggest ---\n";
show(Prompty::suggest('Dish', options: ['Pear Tart', 'Apple Crumble', 'Onion Soup', 'Lentil Stew']));

echo "\n--- Plain: path ---\n";
chdir(__DIR__);
show(Prompty::path('Menu file', default: './menus/'));

echo "\n--- Plain: pause ---\n";
show(Prompty::pause('Press Enter to send the order to the kitchen'));

echo "\n--- Plain: notes and a table ---\n";
Prompty::note('The pear tart is running low.', 'warning');
Prompty::table([['Dish name', 'Pear tart'], ['Course', 'Dessert']], ['Field', 'Answer']);

echo "\n--- Plain: a flow that names its commands ---\n";
show(Prompty::flow()
  ->select('course', 'Course', options: ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'], default: 'main')
  ->multiselect('extras', 'Extras', options: $extras, default: ['bread'])
  ->task('oven', 'Preheating the oven', fn(): bool => TRUE, success: 'Oven ready')
  ->confirm('send', 'Send order?')
  ->run(intro: 'Compose an order', outro: 'Order sent!', cancelled: 'Order cancelled.', numbering: 'total', legend: TRUE));
