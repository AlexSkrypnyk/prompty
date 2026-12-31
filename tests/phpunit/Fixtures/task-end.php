<?php

/**
 * @file
 * Fixture - tasks on a terminal whose innermost action ends in several ways.
 *
 * Pass --tasks=<list> for the tasks, outermost first and each 'stream' or
 * 'spinner', --end=<name> for how the innermost action ends, and --flow to run
 * them in a flow. With --signal=<path>, the action waits for that file, and the
 * 'fork' end also for <path>.fork. The tasks run in a child process, because
 * only another process sees what PHP does after exit() and a fatal error.
 * Prints the child's exit code, whether the terminal settings are back, then
 * EXITED.
 */

declare(strict_types=1);

require __DIR__ . '/../../../build/Prompty.php';
require __DIR__ . '/wait-for-file.php';

use AlexSkrypnyk\Prompty\Prompty;

$opts = getopt('', ['tasks:', 'end:', 'signal:', 'flow', 'child']);
$tasks = isset($opts['tasks']) && is_string($opts['tasks']) ? explode(',', $opts['tasks']) : [];
$end = isset($opts['end']) && is_string($opts['end']) ? $opts['end'] : '';
$signal = isset($opts['signal']) && is_string($opts['signal']) ? $opts['signal'] : NULL;

if (!isset($opts['child'])) {
  // macOS sets 'pendin' when a terminal leaves raw mode, and clears it at the
  // next read.
  $settings = fn(): string => (string) preg_replace('/-?pendin/', '', (string) shell_exec('stty -a'));
  $original = $settings();

  $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', ...$argv, '--child'], [STDIN, STDOUT, STDERR], $pipes);
  $exit_code = is_resource($process) ? proc_close($process) : -1;

  echo '[process ended]' . PHP_EOL;
  // Longer than 2 frames, so a spinner still running would draw.
  usleep(250000);
  echo 'Exit code: ' . $exit_code . PHP_EOL;
  echo 'Restored: ' . ($settings() === $original ? 'yes' : 'no') . PHP_EOL;
  echo 'EXITED' . PHP_EOL;

  exit(0);
}

$ends = [
  'success' => fn(): bool => TRUE,
  'failure' => fn(): bool => FALSE,
  'exception' => fn(): never => throw new \RuntimeException('The gas supply is off.'),
  'exit' => fn(): never => exit(3),
  'fatal' => function (): int {
    ini_set('memory_limit', '32M');

    return strlen(str_repeat('Onion soup ', 10000000));
  },
  'fork' => function () use ($signal): bool {
    $pid = pcntl_fork();

    if ($pid === 0) {
      exit(0);
    }

    pcntl_waitpid($pid, $status);
    echo "The kitchen hand left\n";
    wait_for_file($signal . '.fork');

    return TRUE;
  },
];

$labels = ['Preparing the order', 'Baking the tart', 'Making the pastry'];

$run = function (int $index) use (&$run, $tasks, $labels, $ends, $end, $signal): mixed {
  if (!isset($tasks[$index])) {
    echo $tasks[$index - 1] === 'stream' ? "Butter rubbed in\n" : '';

    if ($signal !== NULL) {
      wait_for_file($signal);
    }
    elseif (in_array('spinner', $tasks, TRUE)) {
      // Several frames long, so a spinner that has to stay still would draw.
      usleep(400000);
    }

    return $ends[$end]();
  }

  return Prompty::task($labels[$index], action: fn(): mixed => $run($index + 1), success: $labels[$index] . ' is done', failure: $labels[$index] . ' failed', stream: $tasks[$index] === 'stream');
};

Prompty::configure(unicode: FALSE, width: 80);

try {
  if (isset($opts['flow'])) {
    Prompty::flow()->task('order', $labels[0], action: fn(): mixed => $run(1), success: $labels[0] . ' is done', failure: $labels[0] . ' failed', stream: $tasks[0] === 'stream')->run();
  }
  else {
    $run(0);
  }

  echo 'Error: none' . PHP_EOL;
}
catch (\RuntimeException $exception) {
  echo 'Error: ' . $exception->getMessage() . PHP_EOL;
}

echo 'Buffers: ' . ob_get_level() . PHP_EOL;
