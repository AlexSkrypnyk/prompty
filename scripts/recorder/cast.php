<?php

/**
 * @file
 * The timeline of a recording, rewritten so that 2 recordings are the same.
 */

declare(strict_types=1);

// Output arriving within this many seconds of the previous event belongs to
// the same step, and is merged into it. It sits well above the gap between
// typed characters and well below the shortest sleep between steps, so any
// chunking yields the same steps.
define('MERGE_WINDOW', 0.35);

// Rendered gap between one step and the next (seconds). Long enough to read
// the prompt that was just answered.
define('STEP_DELAY', 1.0);

// Rendered gap between the redraws within a step (seconds), which is the
// speed typing plays back at.
define('FRAME_DELAY', 0.1);

// Pause at the end of each recording before the animation loops (seconds).
define('END_PAUSE', 10);

/**
 * Post-process a cast file.
 *
 * Rewrites the events onto a canonical timeline, appends an END_PAUSE event
 * so the animation pauses before looping, and sanitizes paths.
 *
 * @param string $cast_file
 *   Path to the cast file.
 * @param float $lead
 *   Delay before the first frame, in seconds.
 */
function post_process_cast(string $cast_file, float $lead = 0.0): void {
  $content = file_get_contents($cast_file);

  if ($content === FALSE) {
    return;
  }

  $filtered = canonicalize_cast(explode("\n", $content), $lead);

  // In asciicast v3, timestamps are relative (delta from previous event),
  // so the pause is added as a 1-space output event with that duration.
  $filtered[] = json_encode([END_PAUSE, 'o', ' ']);

  $content = implode("\n", $filtered);

  $home = getenv('HOME');

  if ($home !== FALSE && $home !== '') {
    $content = str_replace($home, '/home/user', $content);
  }

  file_put_contents($cast_file, $content);
}

/**
 * Rewrite a recording's events onto a canonical timeline.
 *
 * A recording's events follow how the terminal chunked its output and when
 * the scheduler delivered it. 2 runs of an unchanged session therefore differ
 * in frames and durations.
 *
 * The output is treated as 1 stream instead, and cut into frames where the
 * session redrew, which does not depend on the chunking.
 *
 * Recorded times reduce to 2 delays: a frame within MERGE_WINDOW of the
 * previous one continues its step and plays at FRAME_DELAY. A slower frame
 * starts a step and plays at STEP_DELAY.
 *
 * The spawn echo is removed from the stream rather than from the events it
 * arrived in. However the terminal chunked it, no part of it reaches the
 * render and no real output is removed with it.
 *
 * The first frame plays after $lead seconds. svg-term adds an empty frame at
 * 0, so a static frame needs a lead to be the frame nearest its timestamp.
 *
 * @param array<int, string> $lines
 *   Cast lines, the header first.
 * @param float $lead
 *   Delay before the first frame, in seconds.
 *
 * @return array<int, string>
 *   Canonical cast lines, the header first.
 */
function canonicalize_cast(array $lines, float $lead = 0.0): array {
  $header = array_shift($lines) ?? '';
  $stream = '';
  $arrivals = [];
  $time = 0.0;

  foreach ($lines as $line) {
    $event = json_decode(trim($line), TRUE);

    if (!is_array($event) || count($event) < 3 || !is_numeric($event[0]) || !is_string($event[2])) {
      continue;
    }

    // A non-output event draws nothing, but the time before it still passed.
    $time += (float) $event[0];

    if ($event[1] !== 'o') {
      continue;
    }

    $arrivals[strlen($stream)] = $time;
    $stream .= $event[2];
  }

  [$stream, $arrivals] = strip_spawn_echo($stream, $arrivals);

  $canonical = [$header];
  $offset = 0;
  $previous = 0.0;

  foreach (split_redraws($stream) as $index => $frame) {
    $arrival = arrival_at($arrivals, $offset);
    $delay = $arrival - $previous < MERGE_WINDOW ? FRAME_DELAY : STEP_DELAY;
    $canonical[] = json_encode([$index === 0 ? $lead : $delay, 'o', $frame], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $previous = $arrival;
    $offset += strlen($frame);
  }

  return $canonical;
}

/**
 * Remove the spawn echo from the head of a session's output.
 *
 * Expect prints the command it spawns, so a recording starts with a line from
 * the harness rather than the session. The echo ends at the first line break.
 *
 * @param string $stream
 *   The session's output.
 * @param array<int, float> $arrivals
 *   Times the recording captured, keyed by the offset each chunk starts at.
 *
 * @return array{string, array<int, float>}
 *   The output past the echo, and the arrival times rebased onto it.
 */
function strip_spawn_echo(string $stream, array $arrivals): array {
  if (!str_starts_with($stream, 'spawn ')) {
    return [$stream, $arrivals];
  }

  $break = strpos($stream, "\n");

  if ($break === FALSE) {
    return [$stream, $arrivals];
  }

  $cut = $break + 1;
  $rebased = [];

  // A chunk that starts inside the echo holds the first output after it, so
  // that chunk's time becomes the arrival of the rebased stream.
  foreach ($arrivals as $start => $at) {
    $rebased[max(0, $start - $cut)] = $at;
  }

  return [substr($stream, $cut), $rebased];
}

/**
 * Return the time the chunk holding an offset arrived.
 *
 * @param array<int, float> $arrivals
 *   Times the recording captured, keyed by the offset each chunk starts at.
 * @param int $offset
 *   Offset into the stream.
 *
 * @return float
 *   Seconds from the start of the recording.
 */
function arrival_at(array $arrivals, int $offset): float {
  $time = 0.0;

  foreach ($arrivals as $start => $at) {
    if ($start > $offset) {
      break;
    }

    $time = $at;
  }

  return $time;
}

/**
 * Split a session's output into the redraws it is made of.
 *
 * A renderer only paints the state an event ends in, so the frames have to
 * be cut where the session redrew. A widget starts every redraw by moving
 * the cursor up, so that sequence marks where one frame ends and the next
 * begins.
 *
 * The boundary comes from the output, not from the recording's timing.
 *
 * @param string $data
 *   The session's output.
 *
 * @return list<string>
 *   1 entry per redraw, in order.
 */
function split_redraws(string $data): array {
  $frames = preg_split('/(?=\x1b\[[0-9]+A)/', $data, -1, PREG_SPLIT_NO_EMPTY);

  return $frames === FALSE ? [$data] : $frames;
}
