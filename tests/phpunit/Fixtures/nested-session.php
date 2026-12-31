<?php

/**
 * @file
 * Fixture - a flow whose task reads keys or runs another task in its action.
 *
 * Pass --scenario=<name> to pick what the action does, and --stream to stream
 * the task. Prints the terminal mode at each point, whether the original
 * settings are back, then EXITED.
 */

declare(strict_types=1);

require __DIR__ . '/../../../dist/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['scenario:', 'stream']);
$scenario = isset($opts['scenario']) && is_string($opts['scenario']) ? $opts['scenario'] : '';

$modes = [];
$note = function (string $point) use (&$modes): void {
  $settings = (string) shell_exec('stty -a');
  $is_unbuffered = preg_match('/(?<!\S)-icanon(?!\w)/', $settings) === 1;
  $is_silent = preg_match('/(?<!\S)-echo(?!\w)/', $settings) === 1;
  $mode = $is_unbuffered ? 'raw' : 'cooked';
  $modes[] = $point . '=' . ($is_unbuffered === $is_silent ? $mode : 'mixed');
};

// macOS sets 'pendin' when a terminal leaves raw mode, and clears it at the
// next read.
$settings = fn(): string => (string) preg_replace('/-?pendin/', '', (string) shell_exec('stty -a'));

$error = 'none';
$original = $settings();
$finish = function () use (&$modes, &$error, $note, $settings, $original): void {
  $note('end');

  echo 'Modes: ' . implode(' ', $modes) . PHP_EOL;
  echo 'Error: ' . $error . PHP_EOL;
  echo 'Restored: ' . ($settings() === $original ? 'yes' : 'no') . PHP_EOL;
  echo 'EXITED' . PHP_EOL;
};

$actions = [
  'flow' => fn(): ?array => Prompty::flow()->pause('start', 'Press any key to start the order...')->run(),
  'widget' => fn(): ?bool => Prompty::pause('Press any key to start the order...'),
  'task' => fn(): mixed => Prompty::task('Preheating the oven', action: fn() => $note('inner')),
  'failed-flow' => function (): never {
    Prompty::flow()->pause('start', 'Press any key to start the order...')->run();

    throw new \RuntimeException('The gas supply is off.');
  },
  'failed-inner-flow' => fn(): ?array => Prompty::flow()
    ->pause('start', 'Press any key to start the order...')
    ->task('grill', 'Lighting the grill', action: fn(): never => throw new \RuntimeException('The gas supply is off.'))
    ->run(),
  'caught' => function (): void {
    try {
      Prompty::text('Dish name', discovered: 'pear tart', transform: fn(): never => throw new \RuntimeException('The gas supply is off.'));
    }
    catch (\RuntimeException) {
      // The order goes on without the dish.
    }
  },
  'exit' => function () use ($finish): never {
    shell_exec('stty -echo');
    // Runs after the shutdown function of the flow, which was registered first.
    register_shutdown_function($finish);

    exit(0);
  },
];

Prompty::configure(unicode: FALSE, width: 80);

try {
  Prompty::flow()
    ->task('order', 'Preparing the order', action: function () use ($actions, $scenario, $note): bool {
      $note('before');
      $actions[$scenario]();
      $note('after');

      return TRUE;
    }, stream: isset($opts['stream']))
    ->pause('send', 'Press any key to send the order...', description: function () use ($note): string {
      $note('flow');

      return 'Passes the order to the kitchen.';
    })
    ->run();
}
catch (\RuntimeException $exception) {
  $error = $exception->getMessage();
}

$finish();
