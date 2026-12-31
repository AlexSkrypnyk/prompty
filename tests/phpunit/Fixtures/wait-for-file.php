<?php

/**
 * @file
 * Fixture helper - lets an action wait for the test that reads the terminal.
 */

declare(strict_types=1);

/**
 * Wait until the test creates a file.
 *
 * A spinner draws from a forked process, and a busy machine can run that
 * process late. The test creates the file once it has read the frames.
 *
 * @param string $path
 *   Path to the file.
 */
function wait_for_file(string $path): void {
  // Shorter than the time a test waits for the script, so a missing frame
  // fails with the output.
  $deadline = microtime(TRUE) + 10;

  while (!file_exists($path) && microtime(TRUE) < $deadline) {
    usleep(10000);
  }
}
