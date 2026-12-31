<?php

/**
 * @file
 * Fixture - calls what the edition in a class file offers and prints it.
 *
 * Pass the path of the class file to load, a build or a compacted copy of one,
 * and the directory where the path widget starts. Each widget reads keys from
 * stdin, in the order the script calls them.
 */

declare(strict_types=1);

require $argv[1];

use AlexSkrypnyk\Prompty\Prompty;

// The shell writes the text to the path that Prompty adds.
putenv('VISUAL=echo stew>');

Prompty::configure(labels: ['required' => 'Fill this in'], interactive: TRUE, scroll: 2, width: 60);

$options = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];
$answers = [];

Prompty::intro('Kitchen order');
Prompty::note('The pear tart is running low.', type: 'warning');
echo Prompty::style(Prompty::strip("\033[1mSoup\033[0m"), 'bold') . Prompty::width('Soup') . PHP_EOL;

if (Prompty::has('text')) {
  $answers['text'] = Prompty::text(label: 'Dish', default: 'soup', placeholder: 'pear tart', description: 'On the ticket.', editor: TRUE, help: 'Type a dish.', transform: trim(...), required: TRUE, validate: fn(string $dish): ?string => $dish === 'stew' ? 'No stew today' : NULL);
  $answers['discovered'] = Prompty::text('Dish', discovered: ' tart ');
}

if (Prompty::has('textarea')) {
  $answers['textarea'] = Prompty::textarea('Kitchen note', default: 'salt', placeholder: 'no onions', description: 'On the ticket.', rows: 2, editor: TRUE, help: 'Ask the guest.', transform: trim(...), required: TRUE, validate: fn(string $note): ?string => $note === 'burnt' ? 'Not this one' : NULL);
}

if (Prompty::has('password')) {
  $answers['password'] = Prompty::password('Pantry code', description: 'On the pantry door.', help: 'Ask the head chef.', transform: trim(...), required: TRUE, validate: fn(string $code): ?string => $code === 'salt' ? 'Not this one' : NULL);
}

if (Prompty::has('number')) {
  $answers['number'] = Prompty::number('Guests', default: 2, description: 'How many places to lay.', min: 1, max: 12, step: 2, help: 'Up and down to change.', transform: abs(...), required: TRUE, validate: fn(int $guests): ?string => $guests === 4 ? 'Not this one' : NULL);
}

if (Prompty::has('select')) {
  $answers['select'] = Prompty::select('Course', options: ['Menu' => $options], default: 'main', hints: ['dessert' => 'Served last.'], disabled: ['starter' => 'Sold out'], scroll: 2);
}

if (Prompty::has('multiselect')) {
  $answers['multiselect'] = Prompty::multiselect('Extras', options: ['bread' => 'Bread', 'Cold' => ['olives' => 'Olives', 'herbs' => 'Herbs']], default: ['herbs'], order: fn(string $a, string $b): int => strcmp($b, $a), min: 1, max: 2, required: 'Pick one');
}

if (Prompty::has('suggest')) {
  $answers['suggest'] = Prompty::suggest('Dessert', options: ['Pear tart', 'Plum compote', 'Pear sorbet'], placeholder: 'pear');
}

if (Prompty::has('path')) {
  chdir($argv[2]);
  $answers['path'] = Prompty::path('Menu file', placeholder: './menus/', scroll: 2, directories_only: TRUE, required: TRUE, validate: fn(string $path): ?string => is_dir($path) ? NULL : 'Not a directory', timeout: 60);
}

if (Prompty::has('confirm')) {
  $answers['confirm'] = Prompty::confirm('Send order?', default: TRUE, cancel_on_no: TRUE, timeout: 60);
}

if (Prompty::has('pause')) {
  $answers['pause'] = Prompty::pause('Plate the dish', description: 'Then ring the bell.', enter_only: TRUE, erase: TRUE, timeout: 60);
}

if (Prompty::has('flow')) {
  $answers['flow'] = Prompty::flow()
    ->text('dish', 'Dish', default: fn(array $answers): string => 'soup')
    ->select('course', 'Course', options: $options)
    ->when(fn(array $answers): bool => $answers['dish'] !== '')
      ->children()
        ->confirm('warm', 'Serve warm?')
      ->end()
    ->run(intro: 'Compose an order', outro: 'Order sent!', cancelled: 'Order cancelled.');
}

if (Prompty::has('tasks')) {
  $answers['task'] = Prompty::task('Plating', action: fn(): string => 'pear', hint: 'Soon', success: fn(string $dish): string => 'Plated ' . $dish);
  $answers['stream'] = Prompty::task('Baking', action: function (): bool {
    echo "Oven at 180\nTray in\n";

    return FALSE;
  }, failure: 'Burnt', stream: TRUE);
  $answers['progress'] = Prompty::progress('Serving', items: ['main' => 'stew', 'dessert' => 'tart'], action: fn(string $dish): string => strtoupper($dish), hint: 'Hot', success: fn(array $plates): string => 'Served ' . implode(' and ', $plates));
}

if (Prompty::has('table-box')) {
  Prompty::table([['Dish', 'Pear tart'], 'Service', ['Table', '12']], headers: ['Field', 'Answer']);
  Prompty::box('Ring the bell', title: 'Order ready');
}


Prompty::outro('Order sent!');
echo implode(',', Prompty::MODULES) . PHP_EOL . json_encode($answers, JSON_THROW_ON_ERROR) . PHP_EOL;
