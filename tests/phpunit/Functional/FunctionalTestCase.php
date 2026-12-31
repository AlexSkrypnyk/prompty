<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use AlexSkrypnyk\PhpunitHelpers\Traits\LocationsTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\ProcessTrait;
use AlexSkrypnyk\PhpunitHelpers\Traits\TuiTrait;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Base test case for functional tests.
 *
 * Runs scripts in subprocesses with simulated keystrokes and asserts on
 * stdout. Does not depend on Prompty internals.
 */
#[CoversNothing]
abstract class FunctionalTestCase extends TestCase {

  use LocationsTrait;
  use ProcessTrait;
  use TuiTrait;

  /**
   * The title and the license notice that every copy of the class file holds.
   */
  protected const string FILE_HEADER = <<<'HEADER'
 * 🧙Prompty - Zero-dependency interactive CLI prompt library.
 *
 * Copy the contents of this file directly into your script, preserving
 * this header.
 *
 * @license MIT
 * @see LICENSE file for full license text.
 *
 * Copyright (c) 2026 Alex Skrypnyk
 * https://github.com/AlexSkrypnyk/prompty
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software to deal in it without restriction, including the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies, subject to the following condition:
 *
 * This notice must be included in all copies of this file, including when
 * used as a part of other files.

HEADER;

  /**
   * The summary of Prompty in the source, which the file header replaces.
   */
  protected const string SOURCE_SUMMARY = 'The static API of the library.';

  /**
   * Whether this process has built the files in dist/.
   */
  protected static bool $isBuilt = FALSE;

  /**
   * Build the files in dist/, once per process.
   *
   * Git ignores them, so the ones left by an earlier build can be stale.
   */
  public static function setUpBeforeClass(): void {
    parent::setUpBeforeClass();

    if (self::$isBuilt) {
      return;
    }

    $output = [];
    $exit = 0;
    $root = dirname(__DIR__, 3);
    exec(sprintf('php %s 2>&1', escapeshellarg($root . '/scripts/build.php')), $output, $exit);

    if ($exit !== 0) {
      throw new \RuntimeException('Could not build the files in dist/: ' . implode(PHP_EOL, $output));
    }

    self::$isBuilt = TRUE;
  }

  protected function setUp(): void {
    parent::setUp();
    $this->locationsInit();
  }

  protected function tearDown(): void {
    $this->locationsTearDown();
    parent::tearDown();
  }

  /**
   * Copy the scripts and the root files they read into another project.
   *
   * @param string $project_dir
   *   Path to the project. It does not have to exist.
   */
  protected function copyScripts(string $project_dir): void {
    $root = dirname(__DIR__, 3);
    mkdir($project_dir . '/scripts/lib', 0755, TRUE);

    foreach ([...(glob($root . '/scripts/{*,lib/*}.php', GLOB_BRACE) ?: []), $root . '/embed.php', $root . '/starter.php', $root . '/PromptyTestTrait.php'] as $path) {
      copy($path, $project_dir . substr($path, strlen($root)));
    }
  }

  /**
   * List Prompty.php and the files in src/, relative to the project.
   *
   * @return list<string>
   *   The paths, with '/' between folders.
   */
  protected function listSources(): array {
    $root = dirname(__DIR__, 3);
    $paths = ['Prompty.php'];

    /** @var \SplFileInfo $file */
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
      if ($file->getExtension() === 'php') {
        $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
      }
    }

    sort($paths);

    return $paths;
  }

  /**
   * Assert that a content holds the file header exactly once.
   */
  protected function assertHoldsFileHeaderOnce(string $content, string $message = ''): void {
    $this->assertSame(1, substr_count($content, self::FILE_HEADER), $message);
    $this->assertSame(1, substr_count($content, 'Zero-dependency interactive CLI prompt library'), $message);
    $this->assertSame(1, substr_count($content, 'Copyright (c)'), $message);
    $this->assertSame(1, substr_count($content, '@license'), $message);
    $this->assertStringNotContainsString(self::SOURCE_SUMMARY, $content, $message);
  }

  /**
   * Assertion suffix for ProcessTrait error messages.
   */
  protected function assertionSuffix(): string {
    return '';
  }

  protected function keys(string ...$keys): string {
    return implode('', $keys);
  }

  /**
   * Run a command in a subprocess with raw keystroke input.
   *
   * TUI escape sequences must reach stdin as raw bytes, so this method
   * bypasses processRun(), which joins inputs with newlines.
   *
   * @param string $command
   *   The command to execute.
   * @param string $keystrokes
   *   Raw keystroke bytes.
   * @param array<string, string> $variables
   *   Environment variables to add to the inherited ones.
   *
   * @return array{stdout: string, stderr: string, exit_code: int}
   *   Process output.
   */
  protected function runWithKeystrokes(string $command, string $keystrokes, array $variables = []): array {
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

    $process = proc_open($command, $descriptors, $pipes, NULL, $variables + getenv());
    $this->assertIsResource($process);

    fwrite($pipes[0], $keystrokes);
    fclose($pipes[0]);

    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    $exit_code = proc_close($process);

    return ['stdout' => $stdout ?: '', 'stderr' => $stderr ?: '', 'exit_code' => $exit_code];
  }

  /**
   * Run a script with its stdin attached to a pseudo-terminal.
   *
   * The script switches the terminal to raw mode and receives each keystroke
   * when the terminal delivers it. Bytes written before raw mode wait in the
   * line buffer, so the keystrokes are sent once $ready appears on stdout.
   * PHP errors go to stderr, so they stay out of what the script draws.
   *
   * Skips the test when PHP cannot open a pseudo-terminal.
   *
   * @param string $script_path
   *   Path to the script to run.
   * @param string $ready
   *   Text the script prints once it reads keystrokes.
   * @param string $keystrokes
   *   Raw keystroke bytes, sent in 1 write.
   * @param list<string> $arguments
   *   Arguments passed to the script.
   *
   * @return array{stdout: string, stderr: string, exit_code: int}
   *   Process output.
   */
  protected function runInTerminal(string $script_path, string $ready, string $keystrokes, array $arguments = []): array {
    $descriptors = [0 => ['pty'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

    // proc_open() warns before it fails when PHP was built without pty
    // support.
    $process = @proc_open(['php', '-d', 'display_errors=stderr', $script_path, ...$arguments], $descriptors, $pipes);

    if (!is_resource($process)) {
      $this->markTestSkipped('This PHP build cannot open a pseudo-terminal.');
    }

    $deadline = microtime(TRUE) + 15;
    $stdout = $this->readPipe($pipes[1], $deadline, $ready);
    $is_ready = str_contains($stdout, $ready);

    if ($is_ready) {
      fwrite($pipes[0], $keystrokes);
      $stdout .= $this->readPipe($pipes[1], $deadline);
    }

    // Stdout closes when the script exits. A script still running at the
    // deadline is waiting for input that will not come.
    $has_exited = feof($pipes[1]);

    if (!$has_exited) {
      proc_terminate($process);
    }

    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit_code = proc_close($process);

    $this->assertTrue($is_ready, sprintf('The script did not print "%s". It printed:%s%s%s', $ready, PHP_EOL, $stdout, $stderr));
    $this->assertTrue($has_exited, sprintf('The script did not exit after the keystrokes. It printed:%s%s%s', PHP_EOL, $stdout, $stderr));

    return ['stdout' => $stdout, 'stderr' => $stderr, 'exit_code' => $exit_code];
  }

  /**
   * Run a script that draws to a pseudo-terminal until it prints EXITED.
   *
   * Stdin and stdout share the terminal, so the script sees a terminal it can
   * redraw. The terminal turns each "\n" into "\r\n", and the output keeps it.
   * A terminal does not report the end of output when the script exits, so
   * the script marks its end itself.
   *
   * Skips the test when PHP cannot open a pseudo-terminal.
   *
   * @param string $script_path
   *   Path to the script to run.
   * @param array<string, string> $keystrokes
   *   Raw keystroke bytes, keyed by the text the script prints once it reads
   *   them. They are sent in order.
   * @param list<string> $arguments
   *   Arguments passed to the script.
   * @param \Closure|null $on_read
   *   Receives what the script has printed after the keystrokes, without escape
   *   sequences and with "\n" line ends, each time there is more of it.
   *
   * @return array{stdout: string, stderr: string, exit_code: int}
   *   Process output. It holds the keystrokes that the terminal echoed.
   */
  protected function runOnTerminal(string $script_path, array $keystrokes = [], array $arguments = [], ?\Closure $on_read = NULL): array {
    $descriptors = [0 => ['pty'], 1 => ['pty'], 2 => ['pipe', 'w']];

    $process = @proc_open(['php', '-d', 'display_errors=stderr', $script_path, ...$arguments], $descriptors, $pipes);

    if (!is_resource($process)) {
      $this->markTestSkipped('This PHP build cannot open a pseudo-terminal.');
    }

    $deadline = microtime(TRUE) + 15;
    $stdout = '';

    foreach ($keystrokes as $ready => $bytes) {
      $stdout .= $this->readPipe($pipes[1], $deadline, $ready);
      fwrite($pipes[0], $bytes);
    }

    $stdout .= $this->readPipe($pipes[1], $deadline, 'EXITED', $on_read);

    // A script still running at the deadline holds stderr open.
    if (!str_contains($stdout, 'EXITED')) {
      proc_terminate($process, 9);
    }

    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit_code = proc_close($process);

    $this->assertStringContainsString('EXITED', $stdout, sprintf('The script did not finish. It printed:%s%s%s', PHP_EOL, $stdout, $stderr));

    return ['stdout' => $stdout, 'stderr' => $stderr, 'exit_code' => $exit_code];
  }

  /**
   * Read a pipe until it holds $needle, closes, or the deadline passes.
   *
   * @param resource $pipe
   *   The pipe to read.
   * @param float $deadline
   *   Unix timestamp to stop waiting at.
   * @param string|null $needle
   *   Text to stop at, or NULL to read until the pipe closes.
   * @param \Closure|null $on_read
   *   Receives everything read so far, without escape sequences and with "\n"
   *   line ends, after each read.
   *
   * @return string
   *   Everything read.
   */
  protected function readPipe($pipe, float $deadline, ?string $needle = NULL, ?\Closure $on_read = NULL): string {
    $output = '';

    while (!feof($pipe) && microtime(TRUE) < $deadline && ($needle === NULL || !str_contains($output, $needle))) {
      $read = [$pipe];
      $write = NULL;
      $except = NULL;

      if (stream_select($read, $write, $except, 0, 100000) > 0) {
        $output .= (string) fread($pipe, 8192);

        if ($on_read instanceof \Closure) {
          $on_read(str_replace("\r\n", "\n", $this->stripAnsi($output)));
        }
      }
    }

    return $output;
  }

  /**
   * Run a script with no input and return its ANSI-stripped stdout.
   *
   * Symfony's process leaves the child with a closed stdin, so every widget
   * reads at the end of the stream. The timeout bounds a script that does not
   * terminate, which fails the test instead of holding the suite open.
   *
   * @param string $script_path
   *   Path to the script to run.
   * @param int $timeout
   *   Seconds to wait for the script to finish.
   *
   * @return string
   *   ANSI-stripped stdout.
   */
  protected function runScriptWithoutInput(string $script_path, int $timeout = 15): string {
    $this->processRun('php', [$script_path], [], [], $timeout, $timeout);
    $this->assertProcessSuccessful();

    return $this->stripAnsi($this->processGet()->getOutput());
  }

  /**
   * Assert that a script turned the paste mode on, and off again at its end.
   *
   * @param string $stdout
   *   What the script wrote to the terminal.
   */
  protected function assertPasteModeOff(string $stdout): void {
    $this->assertStringContainsString("\033[?2004h", $stdout, 'The paste mode was never on.');
    $this->assertGreaterThan(strrpos($stdout, "\033[?2004h"), strrpos($stdout, "\033[?2004l"), 'The paste mode is still on.');
  }

  protected function stripAnsi(string $text): string {
    return (string) preg_replace('/\x1b\[[0-9;]*[A-Za-z]|\x1b\[\?[0-9;]*[A-Za-z]/', '', $text);
  }

  protected function runScript(string $script_path, string $keystrokes): string {
    $r = $this->runWithKeystrokes('php ' . escapeshellarg($script_path), $keystrokes);
    $this->assertSame(0, $r['exit_code'], 'Script failed: ' . $r['stderr']);
    $this->assertSame('', $r['stderr']);

    return $this->stripAnsi($r['stdout']);
  }

  /**
   * Assert that a starter script produces expected output for a standard flow.
   *
   * Runs the script with keystrokes that select: dish=plum compote,
   * course=Main, extras=[Bread], send=Yes.
   */
  protected function assertStarterFlowWorks(string $script_path): void {
    $keystrokes = $this->keys(
      'plum compote', self::KEYS['ENTER'],
      self::KEYS['DOWN'], self::KEYS['ENTER'],
      self::KEYS['SPACE'], self::KEYS['ENTER'],
      self::KEYS['ENTER'],
    );

    $output = $this->runScript($script_path, $keystrokes);

    $this->assertStringContainsString('Compose an order', $output);
    $this->assertStringContainsString('Order sent!', $output);
    $this->assertStringContainsString('plum compote', $output);
    $this->assertStringContainsString('Main', $output);
    $this->assertStringContainsString('Bread', $output);
    $this->assertStringContainsString('Yes', $output);
  }

}
