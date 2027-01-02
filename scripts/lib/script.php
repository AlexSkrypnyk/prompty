<?php

/**
 * @file
 * The entry point and the messages of every script in scripts/.
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress informational messages.
 */

declare(strict_types=1);

/**
 * Run a script from the command line.
 *
 * A PHP warning or notice throws. An exception prints its message to STDERR
 * and exits with code 1, and so does a call outside the command line.
 *
 * @param callable(array<int, string>): void $main
 *   The main function of the script.
 * @param array<int, string> $argv
 *   The command line arguments, the script name first.
 */
function run_script(callable $main, array $argv): void {
  ini_set('display_errors', '1');

  if (PHP_SAPI !== 'cli' || !empty($_SERVER['REMOTE_ADDR'])) {
    // PHP defines STDERR on the command line only.
    print 'This script can only be run from the command line.' . PHP_EOL;
    exit(1);
  }

  set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
      return FALSE;
    }

    throw new \ErrorException($message, 0, $severity, $file, $line);
  });

  try {
    $main($argv);
  }
  catch (\Exception $exception) {
    error('');
    error('ERROR: ' . $exception->getMessage());
    exit(1);
  }
}

/**
 * Print an informational message.
 *
 * @param string $message
 *   The message to print.
 */
function info(string $message): void {
  if (getenv('SCRIPT_QUIET') === '1') {
    return;
  }

  print $message . PHP_EOL;
}

/**
 * Print an error message to STDERR.
 *
 * Not silenced by SCRIPT_QUIET, so failures surface in quiet runs.
 *
 * @param string $message
 *   The message to print.
 */
function error(string $message): void {
  fwrite(STDERR, $message . PHP_EOL);
}
