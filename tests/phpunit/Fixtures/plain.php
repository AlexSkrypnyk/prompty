<?php

/**
 * @file
 * Fixture - a widget in plain mode that prints its answer and the terminal.
 *
 * Pass the name of the widget: text, textarea or password.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$before = shell_exec('stty -g');
Prompty::configure(plain: TRUE);

$answer = match ($argv[1] ?? 'text') {
  'textarea' => Prompty::textarea('Kitchen note', validate: fn(string $note): ?string => $note === 'No nuts.' ? 'Say more.' : NULL),
  'password' => Prompty::password('Pantry code'),
  default => Prompty::text('Dish name', timeout: 900),
};

echo 'Answer: ' . var_export($answer, TRUE) . PHP_EOL;
echo 'Terminal: ' . (shell_exec('stty -g') === $before ? 'same' : 'changed') . PHP_EOL;
echo 'EXITED' . PHP_EOL;
