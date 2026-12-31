<?php

/**
 * @file
 * Fixture - flows that step back, nest or end early on a terminal.
 *
 * Pass --scenario=<name> to pick the flow. Prints the answers, whether the
 * original terminal settings are back, then EXITED. The description of each
 * question counts the questions asked so far.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyFlow;

$opts = getopt('', ['scenario:']);
$scenario = isset($opts['scenario']) && is_string($opts['scenario']) ? $opts['scenario'] : '';

// macOS sets 'pendin' when a terminal leaves raw mode, and clears it at the
// next read.
$settings = fn(): string => (string) preg_replace('/-?pendin/', '', (string) shell_exec('stty -a'));
$original = $settings();
$answers = NULL;

$finish = function () use (&$answers, $settings, $original): void {
  echo 'Answers: ' . json_encode($answers) . PHP_EOL;
  echo 'Restored: ' . ($settings() === $original ? 'yes' : 'no') . PHP_EOL;
  echo 'EXITED' . PHP_EOL;
};

$count = 0;
$asked = function () use (&$count): string {
  return 'Question ' . ++$count . '.';
};

$bake = function (array $answers): bool {
  foreach (['Rolling the dough', 'Filling the tart'] as $line) {
    echo $line . PHP_EOL;
  }

  return TRUE;
};

$create = fn(): PromptyFlow => match ($scenario) {
  'nested' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
      ->children()
        ->text('garnish', 'Garnish', description: $asked)
          ->children()
            ->note(fn(array $answers): string => 'Pick fresh ' . $answers['garnish'] . '.')
            ->task('bake', 'Baking the tart', action: $bake, stream: TRUE)
          ->end()
        ->text('sauce', 'Sauce', description: $asked)
      ->end()
    ->confirm('send', 'Send the order?', description: $asked),
  'inner' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
    ->task('order', 'Preparing the order', action: fn(): bool => Prompty::flow()
      ->text('guest', 'Guest name', description: $asked)
      ->run() === ['guest' => 'Ann'])
    ->text('sauce', 'Sauce', description: $asked),
  'exception' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
      ->children()
        ->text('sauce', 'Sauce', default: fn(): never => throw new \RuntimeException('The gas supply is off.'))
      ->end(),
  'exit' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
    ->text('sauce', 'Sauce', default: function () use ($finish): never {
      // Runs after the shutdown function of the flow, which was registered
      // first.
      register_shutdown_function($finish);

      exit(0);
    }),
  'fatal' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
    ->text('sauce', 'Sauce', default: function () use ($finish): string {
      register_shutdown_function($finish);
      ini_set('memory_limit', '32M');

      return str_repeat('Onion soup ', 10000000);
    }),
  'paste' => Prompty::flow()
    ->text('note', 'Kitchen note', description: $asked)
    ->confirm('send', 'Send order?', default: FALSE, description: $asked),
  'textarea' => Prompty::flow()
    ->textarea('note', 'Kitchen note', description: $asked)
    ->confirm('send', 'Send order?', default: FALSE, description: $asked),
  'editor' => Prompty::flow()
    ->textarea('note', 'Kitchen note', description: $asked, editor: TRUE)
    ->confirm('send', 'Send order?', default: FALSE, description: $asked),
  'editor-fatal' => Prompty::flow()
    ->text('dish', 'Dish name', description: $asked)
    ->text('note', 'Kitchen note', description: function () use ($asked, $finish): string {
      register_shutdown_function($finish);
      ini_set('memory_limit', '32M');

      return $asked();
    }, editor: TRUE),
  default => throw new \InvalidArgumentException('Pass a known --scenario.'),
};

Prompty::configure(unicode: FALSE, width: 80);

try {
  $answers = $create()->run(outro: 'Order sent.');
}
catch (\RuntimeException $exception) {
  $answers = $exception->getMessage();
}

$finish();
