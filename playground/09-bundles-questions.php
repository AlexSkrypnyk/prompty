<?php

/**
 * @file
 * Playground - 1 order asked with any bundle.
 *
 * Takes the path of the class file to load, and loads the root Prompty.php
 * without one:
 *
 * @code
 * php playground/09-bundles-questions.php build/Prompty.slim.min.php
 * @endcode
 *
 * Every bundle runs the same calls. A bundle without the "flow-tree" module
 * draws no step numbers, and 1 without "legend" draws no keys under a widget.
 * Prompty::has() guards the calls to a module that a bundle can leave out.
 */

declare(strict_types=1);

use AlexSkrypnyk\Prompty\Prompty;

require $argv[1] ?? __DIR__ . '/../Prompty.php';

Prompty::configure(legend: TRUE);

$missing = array_filter(['flow', 'text', 'select', 'confirm'], fn(string $module): bool => !Prompty::has($module));

if ($missing === []) {
  Prompty::flow()
    ->text('dish', 'Dish name', default: 'pear tart')
    ->select('course', 'Course', options: ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'])
    ->confirm('send', 'Send order?')
    ->run(intro: 'Compose an order', outro: 'Order sent!', cancelled: 'Order cancelled.', numbering: TRUE);
}
else {
  Prompty::note('This bundle asks no questions here. It leaves out: ' . implode(', ', $missing) . '.');
}

if (Prompty::has('tasks')) {
  Prompty::task('Setting the table', action: fn(): bool => TRUE, success: 'Table set');
}
else {
  Prompty::note('This bundle runs no tasks.');
}

if (Prompty::has('table-box')) {
  Prompty::table([['Dish', 'Pear tart'], ['Course', 'Dessert']]);
}
else {
  Prompty::note('This bundle draws no tables.');
}
