<?php

/**
 * @file
 * Fixture - a widget in plain mode that prints its answer and the terminal.
 *
 * Pass the name of the widget: text, textarea or password. Pass 'pair' for 2
 * widgets in a row, and 'timeout' for a password that times out before a text.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$before = shell_exec('stty -g');
Prompty::configure(plain: TRUE);

$answer = match ($argv[1] ?? 'text') {
  'textarea' => Prompty::textarea('Kitchen note', validate: fn(string $note): ?string => $note === 'No nuts.' ? 'Say more.' : NULL),
  'password' => Prompty::password('Pantry code'),
  'pair' => [Prompty::text('Dish name'), Prompty::confirm('Send order?', default: FALSE)],
  'timeout' => [Prompty::password('Pantry code', timeout: 1), Prompty::text('Dish name')],
  default => Prompty::text('Dish name', timeout: 900),
};

echo 'Answer: ' . json_encode($answer) . PHP_EOL;
echo 'Terminal: ' . (shell_exec('stty -g') === $before ? 'same' : 'changed') . PHP_EOL;
echo 'EXITED' . PHP_EOL;
