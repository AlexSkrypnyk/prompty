<?php

/**
 * @file
 * Fixture - an editor that needs no user.
 *
 * Set VISUAL to 'php editor.php <action> [value]'. Prompty adds the path of the
 * file to edit as the last argument.
 */

declare(strict_types=1);

$path = (string) $argv[$argc - 1];
$action = (string) $argv[1];
$value = $argc > 3 ? (string) $argv[2] : '';

$actions = [
  // Saves the value, with "\n" and "\r" written as escape sequences.
  'save' => fn(): mixed => file_put_contents($path, stripcslashes($value)),
  // Leaves the file as it is.
  'quit' => fn(): bool => TRUE,
  // Saves what it received, and how the file and the terminal are set.
  'report' => fn(): mixed => file_put_contents($path, json_encode([
    'arguments' => $argc - 2,
    'contents' => file_get_contents($path),
    'mode' => decoct((int) fileperms($path) & 0777),
    'path' => $path,
    'raw' => str_contains((string) shell_exec('stty -a 2>/dev/null'), '-icanon'),
  ])),
  // Saves the value in a new file that takes the place of the old one.
  'replace' => function () use ($path, $value): void {
    file_put_contents($path . '.new', $value);
    rename($path . '.new', $path);
  },
  'delete' => fn(): bool => unlink($path),
  // Saves the value, then fails.
  'fail' => function () use ($path, $value): never {
    file_put_contents($path, $value);
    exit(1);
  },
  // Interrupts the process whose ID is the value, as Ctrl+C does.
  'interrupt' => function () use ($path, $value): never {
    file_put_contents($path, 'interrupted');
    posix_kill((int) $value, SIGINT);
    usleep(50000);
    exit(130);
  },
  // Saves more than the script can read, and the path in the file that the
  // value names.
  'flood' => function () use ($path, $value): void {
    file_put_contents($value, $path);
    $file = fopen($path, 'w');

    if (is_resource($file)) {
      ftruncate($file, 64 * 1024 * 1024);
    }
  },
  // Draws a screen and leaves the cursor in the middle of its last row.
  'draw' => function () use ($path, $value): void {
    echo "\033[?2004h\033[?25hOrder book\nPage 1\nBell rung\033[?2004l";
    file_put_contents($path, $value);
  },
];

$actions[$action]();
