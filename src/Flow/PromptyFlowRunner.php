<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs a flow: its checks, its messages, its steps and the terminal session.
 *
 * A runner runs 1 flow. A flow that a closure of a step runs has a runner of
 * its own, so it leaves the answers, the tree and the journal alone.
 *
 * @prompty-module flow
 * @prompty-requires input
 * @prompty-internal
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
class PromptyFlowRunner {

  /**
   * What the library shares.
   */
  protected PromptyRuntime $runtime;

  /**
   * The tree the steps are placed in.
   */
  protected PromptyFlowTree $tree;

  /**
   * The steps to go back to.
   */
  protected PromptyStepBack $stepBack;

  /**
   * The answers so far, keyed by step key, with NULL for a skipped step.
   *
   * @var PromptyAnswers
   */
  protected array $results = [];

  /**
   * Constructs a runner.
   *
   * @param PromptyRuntime $runtime
   *   What the library shares.
   */
  public function __construct(PromptyRuntime $runtime) {
    $this->runtime = $runtime;
    $this->tree = new PromptyFlowTree($runtime->settings, $runtime->text, $runtime->style, $runtime->layout, $runtime->note);
    $this->stepBack = new PromptyStepBack($runtime->settings, $runtime->output);
  }

  /**
   * Runs the steps a flow builder declared.
   *
   * Flow state and terminal state are restored on every exit path, including
   * when a step, condition or callback throws. An exception thrown while the
   * steps run draws the failed message below what the flow has drawn, then
   * is rethrown.
   *
   * @param list<array<string, mixed>> $steps
   *   The top-level steps, as PromptyFlow builds them.
   * @param PromptyFlowOptions $options
   *   The options PromptyFlow::run() documents.
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, NULL for a skipped step, or NULL when
   *   the flow is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When an option or a step is not valid.
   */
  public function runSteps(array $steps, array $options): ?array {
    if (is_string($options['numbering']) && $options['numbering'] !== 'total') {
      throw new \InvalidArgumentException(sprintf('Numbering "%s" for "numbering" is not valid. Use TRUE to number steps, "total" to number them with the total, or FALSE for no numbers.', $options['numbering']));
    }

    $replaced = $this->runtime->settings->override($options['config'], $this->runtime->input());
    $had_drawn = $this->runtime->hasDrawn;
    $this->store([]);
    $is_owner = FALSE;

    try {
      $this->assertSteps($steps);

      $is_owner = $this->runtime->terminal->begin($this->runtime->isReadingTerminal());

      $this->drawMessage('intro', $options['intro']);

      if ($this->walkUntilDone($steps, $options) === 'cancelled') {
        $this->drawMessage('cancelled', $options['cancelled']);

        return NULL;
      }

      $this->drawMessage('outro', $options['outro']);

      return $this->results;
    }
    finally {
      if ($is_owner) {
        $this->runtime->terminal->finish();
      }

      $this->runtime->hasDrawn = $had_drawn;
      $this->runtime->settings->restore($replaced);
    }
  }

  /**
   * Walks the steps again until the user no longer steps back.
   *
   * Each walk after the first replays the steps before the reopened one from
   * their answers without drawing them.
   *
   * @param list<array<string, mixed>> $steps
   *   The top-level steps.
   * @param PromptyFlowOptions $options
   *   The options of the flow.
   *
   * @return string
   *   'done' or 'cancelled'.
   */
  protected function walkUntilDone(array $steps, array $options): string {
    $rows = $this->runtime->output->rows();

    try {
      do {
        $this->store([]);
        $this->tree->reset();
        $this->runtime->hasDrawn = $options['intro'] !== NULL;
        $outcome = $this->walk($steps, 0, $options['numbering'], '');
      } while ($outcome === 'back');

      // The reopened step can be skipped, which leaves the replay running.
      $this->stepBack->endReplay();

      return $outcome;
    }
    catch (\Throwable $throwable) {
      // The output drops the message during a replay.
      $this->stepBack->endReplay();

      // The walk marks a step drawn only once it returns, so the rows a
      // throwing step printed count too.
      if ($this->runtime->hasDrawn || $this->runtime->output->rows() > $rows) {
        $this->runtime->hasDrawn = TRUE;
        $this->drawMessage('failed', $options['failed'] ?? $this->runtime->style->label('failed'));
      }

      throw $throwable;
    }
  }

  /**
   * Walks the steps of 1 depth, running each widget and storing its answer.
   *
   * @param list<array<string, mixed>> $steps
   *   The steps, sections and notes, as PromptyFlow builds them.
   * @param int $depth
   *   The nesting depth of the steps.
   * @param bool|string $numbering
   *   The 'numbering' option, or FALSE under a step without a number.
   * @param string $prefix
   *   The number of the parent, or '' at the top level.
   *
   * @return string
   *   'done' when every step completed, 'cancelled' when the user cancelled,
   *   or 'back' when the user stepped back and the walk has to restart.
   */
  protected function walk(array $steps, int $depth, bool|string $numbering, string $prefix): string {
    $numbered = 0;

    foreach ($steps as $index => $step) {
      $rest = array_slice($steps, $index + 1);

      if (!isset($step['__key'])) {
        $this->drawEntry($step, $rest, $depth);

        continue;
      }

      if (!$this->tree->isDue($step, $this->results)) {
        $this->store($this->tree->withSkipped($this->results, [$step]));

        continue;
      }

      $place = $this->tree->place($step, $rest, $depth, $numbering, $prefix, $numbered, $this->results);
      $numbered += $place['number'] === NULL ? 0 : 1;
      $answer = $this->answer($step, $rest, $depth, $place);

      if ($answer === NULL) {
        if ($this->stepBack->reopen($this->results)) {
          return 'back';
        }

        // The widget has drawn its cancelled state.
        $this->runtime->hasDrawn = TRUE;

        return 'cancelled';
      }

      /** @var string $key */
      $key = $step['__key'];
      $results = $this->results;
      $results[$key] = $answer;

      $this->store($results);
      $this->runtime->hasDrawn = TRUE;

      // The widget settled the connector before it drew. The stored answer can
      // differ from the drawn one, and a replayed step has no widget, so the
      // children get the exact state.
      $this->tree->settle($step, $rest, $depth, $answer, $this->results);

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $outcome = $this->walkChildren($children, $depth, $place['number'] === NULL ? FALSE : $numbering, (string) $place['number']);

      if ($outcome !== 'done') {
        return $outcome;
      }
    }

    return 'done';
  }

  /**
   * Walks the children of an answered step, 1 level deeper.
   *
   * @param list<array<string, mixed>> $children
   *   The children.
   * @param int $depth
   *   The nesting depth of the step.
   * @param bool|string $numbering
   *   The 'numbering' option, or FALSE when the step has no number.
   * @param string $number
   *   The number of the step, or '' for none.
   *
   * @return string
   *   What walk() returns for the children, or 'done' when none is due.
   */
  protected function walkChildren(array $children, int $depth, bool|string $numbering, string $number): string {
    if (!$this->tree->isAnyDue($children, $this->results)) {
      $this->store($this->tree->withSkipped($this->results, $children));

      return 'done';
    }

    if (!$this->runtime->settings->current()->isPlain) {
      $this->runtime->output->printLines([$this->tree->branch($depth)]);
    }

    return $this->walk($children, $depth + 1, $numbering, $number);
  }

  /**
   * Runs the widget of a step, or replays its answer.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param array{number: string|null, total: int|null} $place
   *   The number of the step and the total, from PromptyFlowTree::place().
   *
   * @return string|int|bool|list<string>|null
   *   The answer, or NULL when the widget was cancelled or stepped back.
   */
  protected function answer(array $step, array $rest, int $depth, array $place): string|int|bool|array|null {
    /** @var string $key */
    $key = $step['__key'];
    $replayed = $this->stepBack->startStep($key, $depth);

    if ($replayed !== NULL) {
      return $replayed;
    }

    /** @var callable(PromptyRuntime, PromptyStepContext): (string|int|bool|list<string>|null) $call */
    $call = $step['__call'];

    return $call($this->runtime, new PromptyFlowStep($this->runtime, $this->tree, $this->stepBack, $step, $rest, $depth, $place, $this->results));
  }

  /**
   * Draws a section or a note.
   *
   * @param array<string, mixed> $entry
   *   A section or note step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the entry.
   */
  protected function drawEntry(array $entry, array $rest, int $depth): void {
    $lines = $this->tree->entryLines($entry, $rest, $depth, $this->results, !$this->runtime->hasDrawn, $this->stepBack->isReplaying());

    if ($lines === NULL) {
      return;
    }

    if ($lines !== []) {
      $this->runtime->output->printLines($lines);
    }

    $this->runtime->hasDrawn = TRUE;
  }

  /**
   * Stores the answers so far, and makes them those of Prompty::results().
   *
   * @param PromptyAnswers $results
   *   The answers.
   */
  protected function store(#[\SensitiveParameter] array $results): void {
    $this->results = $results;
    $this->runtime->results = $results;
  }

  /**
   * Draws a flow's intro, outro, cancelled or failed message.
   *
   * @param string $parameter
   *   The run() parameter the message came from: 'intro', 'outro',
   *   'cancelled' or 'failed'. 'intro' draws an intro banner, the others an
   *   outro banner, red for 'failed'.
   * @param string|callable|null $message
   *   The message, a callable that receives the answers so far and returns
   *   the message or NULL, or NULL to draw nothing.
   *
   * @throws \UnexpectedValueException
   *   When the callable returns anything other than a string or NULL.
   */
  protected function drawMessage(string $parameter, string|callable|null $message): void {
    // A string that names a function is callable, so it is checked first.
    if ($message !== NULL && !is_string($message)) {
      $resolved = $message($this->results);

      if ($resolved !== NULL && !is_string($resolved)) {
        throw new \UnexpectedValueException(sprintf('The %s callable of a flow returned %s. It must return the text to draw, or NULL when it draws its own.', $parameter, get_debug_type($resolved)));
      }

      $message = $resolved;
    }

    if ($message === NULL) {
      return;
    }

    $banner = $this->runtime->banner;
    $this->runtime->output->printLines($parameter === 'intro' ? $banner->opening($message) : $banner->closing($message, !$this->runtime->hasDrawn, $parameter === 'failed' ? 'red' : 'green'));
  }

  /**
   * Rejects steps that cannot run with the flow's configuration.
   *
   * A step is looked up as its key uppercased behind the prefix, and the
   * prefix is a run option, so the name is checked when the flow starts.
   *
   * A parent process can set a name that is not a shell identifier, but a
   * shell cannot export it and most .env files cannot hold it. Such a step
   * could never be filled through either.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps, as PromptyFlow builds them.
   *
   * @throws \InvalidArgumentException
   *   When the name a step resolves through is not a valid variable name, or
   *   a note has a type that is not one of PromptyNote::TYPES.
   */
  protected function assertSteps(array $steps): void {
    foreach ($steps as $step) {
      if (!isset($step['__key'])) {
        $this->tree->assertNote($step);

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $name = $this->runtime->settings->current()->envPrefix . strtoupper($key);

      // The name is checked rather than the key, so a prefix that cannot be
      // exported is caught as well as a key that cannot.
      if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
        throw new \InvalidArgumentException(sprintf('Step "%s" is looked up as the environment variable "%s", which cannot be exported. A variable name may hold only letters, digits and underscores, and may not start with a digit.', $key, $name));
      }

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $this->assertSteps($children);
    }
  }

}
