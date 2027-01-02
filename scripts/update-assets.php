#!/usr/bin/env php
<?php

/**
 * @file
 * Record the documentation assets from the playground scripts.
 *
 * Records terminal sessions for 16 playground scripts in 4 flag variants
 * each, plus the embedded copy of the flow. The widgets, flow, flow-nested
 * and flow-embed recordings render as animated SVGs; the widget-* recordings
 * render as static single-frame SVGs.
 *
 * For each asset, asciinema records a session from recorder/sessions/, where
 * expect answers the prompts of the script. recorder/cast.php rewrites the
 * timeline of the recording, and recorder/svg-term-render.js renders it into
 * assets/.
 *
 * Recordings run in small batches, large enough to finish in reasonable time
 * and small enough that the machine does not stall a session. A stalled
 * session shifts its frame boundaries.
 *
 * Dependencies: asciinema, expect, node, npm
 *
 * Environment variables:
 * - SCRIPT_QUIET: Set to '1' to suppress verbose messages.
 * - SCRIPT_KEEP_CASTS: Set to '1' to keep the recordings for inspection.
 *
 * Usage:
 * @code
 * php scripts/update-assets.php
 * php scripts/update-assets.php --record widgets
 * @endcode
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/script.php';
require_once __DIR__ . '/recorder/cast.php';

define('PROJECT_DIR', dirname(__DIR__));
define('ASSETS_DIR', __DIR__ . '/assets');
define('RECORDER_DIR', __DIR__ . '/recorder');
define('CASTS_DIR', PROJECT_DIR . '/.artifacts/tmp/asciinema');

// The copy that embed.php builds from 05-flows-embed.php.
define('EMBEDDED_SCRIPT', '05-flows-embed.dist.php');

// The recordings that render as an animation.
define('ANIMATED', [
  'widgets' => ['script' => '01-widgets.php', 'rows' => 18],
  'flow' => ['script' => '05-flows.php', 'rows' => 20],
  'flow-nested' => ['script' => '05-flows-nested.php', 'rows' => 20],
]);

// The recordings that render as 1 frame, at a time in milliseconds.
define('STATIC_FRAMES', [
  'widget-text' => ['script' => '02-widgets-text.php', 'at' => 500, 'rows' => 8, 'cols' => 40],
  'widget-textarea' => ['script' => '02-widgets-textarea.php', 'at' => 4550, 'rows' => 11, 'cols' => 40],
  'widget-password' => ['script' => '02-widgets-password.php', 'at' => 1500, 'rows' => 10, 'cols' => 40],
  'widget-number' => ['script' => '02-widgets-number.php', 'at' => 500, 'rows' => 10, 'cols' => 40],
  'widget-select' => ['script' => '02-widgets-select.php', 'at' => 500, 'rows' => 10, 'cols' => 40],
  'widget-multiselect' => ['script' => '02-widgets-multiselect.php', 'at' => 500, 'rows' => 10, 'cols' => 40],
  'widget-confirm' => ['script' => '02-widgets-confirm.php', 'at' => 500, 'rows' => 7, 'cols' => 40],
  'widget-suggest' => ['script' => '02-widgets-suggest.php', 'at' => 500, 'rows' => 18, 'cols' => 40],
  'widget-path' => ['script' => '02-widgets-path.php', 'at' => 1300, 'rows' => 9, 'cols' => 40],
  'widget-pause' => ['script' => '02-widgets-pause.php', 'at' => 500, 'rows' => 7, 'cols' => 40],
  'widget-note' => ['script' => '03-output.php', 'at' => 500, 'rows' => 26, 'cols' => 40],
  // The spinner redraws a varying number of times, so the frame is taken past
  // the end of the recording, where every task has finished.
  'widget-task' => ['script' => '04-tasks.php', 'at' => 3600000, 'rows' => 37, 'cols' => 44],
  // The second bar is part of the way, below the first one's result.
  'widget-progress' => ['script' => '04-tasks-progress.php', 'at' => 8300, 'rows' => 12, 'cols' => 40],
]);

// The display modes, keyed by the suffix of the asset.
define('VARIANTS', [
  '' => [],
  '-ascii' => ['--no-unicode'],
  '-no-ansi' => ['--no-ansi'],
  '-ascii-no-ansi' => ['--no-unicode', '--no-ansi'],
]);

// Columns of a recording that does not set its own.
define('TERMINAL_COLS', 80);

// Recordings running at the same time.
define('MAX_WORKERS', 4);

// Maximum idle time in recordings (seconds).
define('MAX_IDLE_TIME', 3);

/**
 * Record every asset, or the one that --record names.
 *
 * @param array<int, string> $argv
 *   The command line arguments.
 *
 * @throws \RuntimeException
 *   When a dependency is missing or a recording fails.
 */
function main(array $argv): void {
  if (!is_dir(CASTS_DIR)) {
    mkdir(CASTS_DIR, 0700, TRUE);
  }

  $record_index = array_search('--record', $argv, TRUE);

  if ($record_index !== FALSE && isset($argv[$record_index + 1])) {
    record_asset($argv[$record_index + 1]);
  }
  else {
    record_all();
  }
}

/**
 * List the recordings.
 *
 * @return array<string, array{session: string, script: string, flags: list<string>, rows: int, cols?: int, at?: int}>
 *   Keyed by the name of the asset. The session is the name of a file in
 *   recorder/sessions/, and the script is in playground/. A recording with a
 *   time in 'at' renders as 1 frame.
 */
function get_jobs(): array {
  $jobs = [];

  foreach ([...ANIMATED, ...STATIC_FRAMES] as $session => $job) {
    foreach (VARIANTS as $suffix => $flags) {
      $jobs[$session . $suffix] = ['session' => $session, 'flags' => $flags, ...$job];
    }
  }

  // The embedded copy of the flow, recorded so that a change in what an
  // embedded script draws shows up as a diff.
  $jobs['flow-embed'] = ['session' => 'flow-embed', 'script' => EMBEDDED_SCRIPT, 'flags' => [], 'rows' => 20];

  return $jobs;
}

/**
 * Record every asset in worker processes, MAX_WORKERS at a time.
 *
 * @throws \RuntimeException
 *   When a dependency is missing or a recording fails.
 */
function record_all(): void {
  info('Prompty - Asset Generator');
  info('========================');
  info('');

  check_dependencies();
  install_node_dependencies();
  build_library();

  $jobs = get_jobs();
  $failed = [];

  // Recording timing depends on machine load, and running every recording at
  // once stalls them unpredictably. Batches keep the load low enough that
  // pauses between steps stay longer than gaps within a step, so the output
  // is reproducible.
  info(sprintf('Recording %d sessions, %d at a time...', count($jobs), MAX_WORKERS));
  info('');

  foreach (array_chunk(array_keys($jobs), MAX_WORKERS) as $names) {
    $failed += record_batch($names);
  }

  // Reset terminal - workers may leave it in raw mode.
  shell_exec('stty sane 2>/dev/null');

  info('');

  if (getenv('SCRIPT_KEEP_CASTS') === '1') {
    info('Keeping recordings: ' . CASTS_DIR);
  }
  else {
    info('Cleaning up: ' . CASTS_DIR);
    remove_dir(CASTS_DIR);
  }

  if ($failed !== []) {
    error('');
    error('Errors:');

    foreach ($failed as $name => $output) {
      error('  ' . $name . ': ' . $output);
    }

    throw new \RuntimeException('Failed to generate ' . count($failed) . ' asset(s).');
  }

  info('');
  info('Done. ' . count($jobs) . ' SVG assets updated in ' . ASSETS_DIR);
}

/**
 * Record a batch of assets, each in its own worker process.
 *
 * @param list<string> $names
 *   The names of the assets.
 *
 * @return array<string, string>
 *   The output of each worker that failed, keyed by asset.
 *
 * @throws \RuntimeException
 *   When a worker does not start.
 */
function record_batch(array $names): array {
  $workers = [];
  $descriptors = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];

  foreach ($names as $name) {
    $pipes = [];
    $process = proc_open(shell_command('php', __FILE__, '--record', $name), $descriptors, $pipes, PROJECT_DIR);

    if (!is_resource($process)) {
      throw new \RuntimeException('Failed to launch worker for: ' . $name);
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], FALSE);
    stream_set_blocking($pipes[2], FALSE);

    $workers[$name] = ['process' => $process, 'stdout' => $pipes[1], 'stderr' => $pipes[2]];
    info('  Started: ' . $name);
  }

  $failed = [];

  foreach ($workers as $name => $worker) {
    ['stdout' => $stdout, 'stderr' => $stderr] = drain_pipes($worker['stdout'], $worker['stderr']);
    fclose($worker['stdout']);
    fclose($worker['stderr']);

    if (proc_close($worker['process']) !== 0) {
      $failed[$name] = trim($stdout . $stderr);
      info('  FAILED: ' . $name);
    }
    else {
      info('  Done: ' . $name);
    }
  }

  return $failed;
}

/**
 * Record 1 asset.
 *
 * @param string $name
 *   The name of the asset.
 *
 * @throws \RuntimeException
 *   When the name is unknown, or the asset cannot be recorded or rendered.
 */
function record_asset(string $name): void {
  $job = get_jobs()[$name] ?? throw new \RuntimeException('Unknown job: ' . $name);
  $cast_file = CASTS_DIR . '/' . $name . '.cast';
  $at = $job['at'] ?? NULL;

  if ($job['script'] === EMBEDDED_SCRIPT) {
    build_embedded_script();
  }

  $command = shell_command('expect', RECORDER_DIR . '/sessions/' . $job['session'] . '.exp', PROJECT_DIR . '/playground/' . $job['script'], ...$job['flags']);

  record_session($command, $cast_file, $job['rows'], $job['cols'] ?? TERMINAL_COLS);
  post_process_cast($cast_file, $at !== NULL ? FRAME_DELAY : 0.0);
  render_svg($cast_file, ASSETS_DIR . '/' . $name . '.svg', $at);
}

/**
 * Record a command using asciinema.
 *
 * @param string $command
 *   The command, with its arguments escaped.
 * @param string $cast_file
 *   Path to write the cast file.
 * @param int $rows
 *   Number of terminal rows.
 * @param int $cols
 *   Number of terminal columns.
 *
 * @throws \RuntimeException
 *   When asciinema fails.
 */
function record_session(string $command, string $cast_file, int $rows, int $cols): void {
  run('asciinema', 'rec', '--command=' . $command, sprintf('--window-size=%dx%d', $cols, $rows), '--idle-time-limit=' . MAX_IDLE_TIME, '--overwrite', $cast_file);
}

/**
 * Render a cast file into an SVG.
 *
 * @param string $cast_file
 *   Path to the input cast file.
 * @param string $svg_file
 *   Path to the output SVG file.
 * @param int|null $at
 *   The time in milliseconds of the only frame to render, or NULL to render an
 *   animation of the full recording.
 *
 * @throws \RuntimeException
 *   When the renderer fails.
 */
function render_svg(string $cast_file, string $svg_file, ?int $at = NULL): void {
  $flags = ['--line-height', '1.1', ...($at !== NULL ? ['--at', (string) $at] : [])];
  run('node', RECORDER_DIR . '/svg-term-render.js', $cast_file, $svg_file, ...$flags);
}

/**
 * Build the files in dist/ that the playground scripts load.
 *
 * Workers run at the same time and read them, so only the orchestrator
 * builds them.
 *
 * @throws \RuntimeException
 *   When the build fails.
 */
function build_library(): void {
  run('php', __DIR__ . '/build.php');
}

/**
 * Build the embedded copy of the flow playground.
 *
 * The copy is generated and is not committed, so the recording builds it
 * rather than assuming it exists.
 *
 * @throws \RuntimeException
 *   When the embedder fails.
 */
function build_embedded_script(): void {
  run('php', PROJECT_DIR . '/dist/embed.php', '--no-verify', '--no-payload-file', PROJECT_DIR . '/playground/05-flows-embed.php', PROJECT_DIR . '/playground/' . EMBEDDED_SCRIPT);
}

/**
 * Check that all required dependencies are installed.
 *
 * @throws \RuntimeException
 *   When a dependency is missing.
 */
function check_dependencies(): void {
  $missing = array_filter(['asciinema', 'expect', 'node', 'npm'], static fn(string $name): bool => empty(shell_exec(shell_command('which', $name) . ' 2>/dev/null')));

  if ($missing !== []) {
    throw new \RuntimeException('Missing required dependencies: ' . implode(', ', $missing));
  }

  info('All dependencies found.');
}

/**
 * Install the svg-term package that svg-term-render.js loads.
 *
 * @throws \RuntimeException
 *   When npm does not install it.
 */
function install_node_dependencies(): void {
  $package_dir = RECORDER_DIR . '/node_modules/svg-term';

  info('Installing svg-term Node.js dependency...');

  if (is_dir($package_dir)) {
    info('svg-term already installed.');

    return;
  }

  $output = shell_exec(shell_command('npm', 'install', '--prefix', RECORDER_DIR, 'svg-term@1.3.1') . ' 2>&1');

  if (!is_dir($package_dir)) {
    throw new \RuntimeException('Failed to install svg-term: ' . ($output ?? 'unknown error'));
  }

  info('svg-term installed.');
}

/**
 * Run a command that has to pass.
 *
 * @param string ...$parts
 *   The command, then its arguments.
 *
 * @throws \RuntimeException
 *   When the command fails.
 */
function run(string ...$parts): void {
  $command = shell_command(...$parts);
  $output = [];
  $exit = 0;
  exec($command . ' 2>&1', $output, $exit);

  if ($exit !== 0) {
    throw new \RuntimeException(sprintf('%s exited with code %d:%s%s', $command, $exit, PHP_EOL, implode(PHP_EOL, $output)));
  }
}

/**
 * Escape a command and its arguments for the shell.
 *
 * @param string ...$parts
 *   The command, then its arguments.
 *
 * @return string
 *   The command line.
 */
function shell_command(string ...$parts): string {
  return implode(' ', array_map(escapeshellarg(...), $parts));
}

/**
 * Read a worker's stdout and stderr until both reach EOF.
 *
 * Both pipes are polled together, so a worker that fills either pipe buffer
 * cannot block while this waits on the other. Returns once the worker has
 * closed both ends, so the captured output is complete enough to diagnose a
 * failure.
 *
 * A stream_select() failure ends the loop early and returns whatever was
 * read up to that point.
 *
 * @param resource $stdout_pipe
 *   The worker's stdout pipe.
 * @param resource $stderr_pipe
 *   The worker's stderr pipe.
 *
 * @return array{stdout: string, stderr: string}
 *   The captured stdout and stderr.
 */
function drain_pipes($stdout_pipe, $stderr_pipe): array {
  $stdout = '';
  $stderr = '';
  $open = [$stdout_pipe, $stderr_pipe];

  while ($open !== []) {
    $read = $open;
    $write = NULL;
    $except = NULL;

    if (stream_select($read, $write, $except, NULL) === FALSE) {
      break;
    }

    foreach ($read as $stream) {
      $chunk = fread($stream, 8192);

      if ($chunk === FALSE || $chunk === '') {
        if (feof($stream)) {
          $open = array_values(array_filter($open, fn($candidate): bool => $candidate !== $stream));
        }

        continue;
      }

      if ($stream === $stdout_pipe) {
        $stdout .= $chunk;
      }
      else {
        $stderr .= $chunk;
      }
    }
  }

  return ['stdout' => $stdout, 'stderr' => $stderr];
}

/**
 * Remove a directory recursively.
 *
 * @param string $directory
 *   Path to the directory to remove.
 */
function remove_dir(string $directory): void {
  if (is_dir($directory)) {
    shell_exec(shell_command('rm', '-rf', $directory) . ' 2>&1');
  }
}

run_script(main(...), $argv);
