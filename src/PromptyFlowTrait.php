<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs the steps a flow builder declares, and draws them as a tree.
 *
 * @prompty-module flow
 * @prompty-requires input
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
trait PromptyFlowTrait {

  /**
   * Tree connector tracking.
   *
   * @var array<int, bool>
   */
  protected array $open = [];

  /**
   * Starts a flow, returning the builder that declares and runs its steps.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyFlow
   *   An empty flow.
   */
  public static function flow(): PromptyFlow {
    return new PromptyFlow(static::runFlow(...));
  }

  /**
   * Appends a step number suffix to a label when numbering is enabled.
   *
   * @param string $label
   *   The original label text.
   * @param array<string, mixed> $ctx
   *   Flow context.
   *
   * @return string
   *   The label with an optional step number suffix.
   */
  protected function numberLabel(string $label, array $ctx): string {
    $label = parent::numberLabel($label, $ctx);

    if (!isset($ctx['number'])) {
      return $label;
    }

    /** @var string $number */
    $number = $ctx['number'];
    $suffix = is_int($ctx['total'] ?? NULL) ? sprintf($this->label('step_total'), (int) $number, $ctx['total']) : '(' . $number . ')';

    return $label . ' ' . $this->color($suffix, 'dim');
  }

  /**
   * Renders the heading lines of a flow section.
   *
   * @param string $title
   *   The section title. A newline starts another title line.
   * @param string $description
   *   The section description, or '' for none. A newline starts another
   *   description line.
   * @param bool $is_first
   *   Whether nothing has been drawn above the heading in the flow. The
   *   heading then opens the tree as an intro does.
   *
   * @return array<int, string>
   *   The rendered heading lines.
   */
  protected function renderSection(string $title, string $description, bool $is_first): array {
    $lines = $is_first ? [''] : [];
    $symbol = $this->color($this->cfgSymbols[$is_first ? 'intro' : 'section'], 'gray');

    $gutter = $this->bar() . $this->cfgSpacing['indent'];

    foreach (explode("\n", $title) as $index => $text_line) {
      $lines = array_merge($lines, $this->wrap(($index === 0 ? $symbol : $this->bar()) . $this->cfgSpacing['indent'], $this->color($this->printable($text_line), 'bold'), $gutter));
    }

    if ($description !== '') {
      foreach (explode("\n", $description) as $text_line) {
        $lines = array_merge($lines, $this->wrapIndented($gutter, $this->color($this->printable($text_line), 'dim'), $gutter));
      }
    }

    $lines[] = $this->bar();

    return $lines;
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
   */
  protected static function runFlow(array $steps, array $options): ?array {
    [
      'intro' => $intro,
      'outro' => $outro,
      'cancelled' => $cancelled,
      'failed' => $failed,
      'numbering' => $numbering,
      'symbols_unicode' => $symbols_unicode,
      'symbols_ascii' => $symbols_ascii,
      'colors' => $colors,
      'spacing' => $spacing,
      'labels' => $labels,
      'unicode' => $unicode,
      'ansi' => $ansi,
      'env_prefix' => $env_prefix,
      'truthy' => $truthy,
      'falsy' => $falsy,
      'output' => $output,
      'interactive' => $interactive,
      'scroll' => $scroll,
      'width' => $width,
      'legend' => $legend,
      'back_key' => $back_key,
    ] = $options;

    $p = static::instance();
    $snapshot = NULL;

    if (is_string($numbering) && $numbering !== 'total') {
      throw new \InvalidArgumentException(sprintf('Numbering "%s" for "numbering" is not valid. Use TRUE to number steps, "total" to number them with the total, or FALSE for no numbers.', $numbering));
    }

    if ($symbols_unicode !== NULL
      || $symbols_ascii !== NULL
      || $colors !== NULL
      || $spacing !== NULL
      || $labels !== NULL
      || $unicode !== NULL
      || $ansi !== NULL
      || $env_prefix !== NULL
      || $truthy !== NULL
      || $falsy !== NULL
      || $output !== NULL
      || $interactive !== NULL
      || $scroll !== NULL
      || $width !== NULL
      || $legend !== NULL
      || $back_key !== NULL) {
      $snapshot = $p->snapshotConfig();
      static::configure($symbols_unicode, $symbols_ascii, $colors, $spacing, $labels, $unicode, $ansi, $env_prefix, $truthy, $falsy, $output, $interactive, $scroll, $width, $legend, $back_key);
    }

    $p->results = [];
    $p->rows = 0;
    $p->resetStepBack();
    static::$isInFlow = TRUE;

    try {
      $p->assertSteps($steps);

      $options = [
        'numbering' => $numbering,
      ];

      if ($p->cfgIsInteractive) {
        $p->setupTty();
      }

      if ($p->prevTty !== NULL) {
        // @codeCoverageIgnoreStart
        // Restore the terminal on a fatal error, which skips the finally
        // below. teardownTty() clears prevTty, so this is a no-op once the
        // finally has run.
        register_shutdown_function(function () use ($p): void {
          $p->teardownTty();
        });
        // @codeCoverageIgnoreEnd
      }

      $p->drawFlowMessage('intro', $intro);

      try {
        // Stepping back restarts the walk, which replays the steps before the
        // reopened one from their answers without drawing them.
        do {
          $p->results = [];
          $p->open = [];
          $p->hasDrawn = $intro !== NULL;
          $outcome = $p->walkFlow($steps, 0, $options, '');
        } while ($outcome === 'back');
      }
      catch (\Throwable $throwable) {
        // The walk marks a step drawn only once it returns, so the rows a
        // throwing step printed count too.
        if ($p->hasDrawn || $p->rows > 0) {
          $p->hasDrawn = TRUE;
          $p->drawFlowMessage('failed', $failed ?? $p->label('failed'));
        }

        throw $throwable;
      }

      if ($outcome === 'cancelled') {
        $p->drawFlowMessage('cancelled', $cancelled);

        return NULL;
      }

      $p->drawFlowMessage('outro', $outro);

      return $p->results;
    }
    finally {
      $p->teardownTty();
      $p->pending = NULL;
      $p->hasDrawn = FALSE;
      $p->rows = 0;
      $p->resetStepBack();
      static::$isInFlow = FALSE;

      if ($snapshot !== NULL) {
        $p->restoreConfig($snapshot);
      }
    }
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
  protected function drawFlowMessage(string $parameter, string|callable|null $message): void {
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

    $this->printLines($parameter === 'intro' ? $this->renderIntro($message) : $this->renderOutro($message, !$this->hasDrawn, $parameter === 'failed' ? 'red' : 'green'));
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
   *   a note has a type that is not one of NOTE_TYPES.
   */
  protected function assertSteps(array $steps): void {
    foreach ($steps as $step) {
      if ($this->isSection($step)) {
        continue;
      }

      if ($this->isNote($step)) {
        // A closure type is checked when the note is drawn.
        if (is_string($step['__type'])) {
          $this->assertNoteType($step['__type']);
        }

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $name = $this->cfgEnvPrefix . strtoupper($key);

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

  /**
   * Extracts the condition callback a flow step was declared with.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return callable|null
   *   The condition callback, or NULL when the step is unconditional.
   */
  protected function stepCondition(array $step): ?callable {
    $condition = $step['__condition'] ?? NULL;

    return is_callable($condition) ? $condition : NULL;
  }

  /**
   * Checks whether a flow step is a section heading.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   TRUE when the step was declared with PromptyFlow::section().
   */
  protected function isSection(array $step): bool {
    return array_key_exists('__section', $step);
  }

  /**
   * Checks whether a flow step is a note.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   TRUE when the step was declared with PromptyFlow::note().
   */
  protected function isNote(array $step): bool {
    return array_key_exists('__note', $step);
  }

  /**
   * Checks whether a flow step takes a number when numbering is on.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   FALSE when the step was declared with PromptyFlow::unnumbered().
   */
  protected function isNumbered(array $step): bool {
    return ($step['__numbered'] ?? TRUE) !== FALSE;
  }

  /**
   * Checks whether any of the given steps would render against the results.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps to test.
   * @param array<string, mixed> $results
   *   The answers each condition is tested against.
   *
   * @return bool
   *   TRUE when at least 1 step is unconditional or its condition passes.
   */
  protected function isAnyStepVisible(array $steps, array $results): bool {
    foreach ($steps as $step) {
      $condition = $this->stepCondition($step);

      if ($condition === NULL || $condition($results)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Counts the steps that are due against the current results.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps still to come at 1 depth.
   *
   * @return int
   *   The number of numbered steps whose condition is absent or passes.
   */
  protected function dueStepCount(array $steps): int {
    $count = 0;

    foreach ($steps as $step) {
      if ($this->isSection($step) || $this->isNote($step) || !$this->isNumbered($step)) {
        continue;
      }

      $condition = $this->stepCondition($step);

      if ($condition === NULL || $this->predictCondition($condition)) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * Tests a condition ahead of its step against the current results.
   *
   * The condition may read an answer that has not been collected yet, so a
   * warning or an exception counts as a failed condition. The step's own
   * evaluation in walkFlow() runs unguarded.
   *
   * @param callable $condition
   *   The step condition.
   *
   * @return bool
   *   TRUE when the condition returns a truthy value without an error.
   */
  protected function predictCondition(callable $condition): bool {
    set_error_handler(static function (int $severity, string $message): never {
      throw new \ErrorException($message, 0, $severity);
    });

    try {
      return (bool) $condition($this->results);
    }
    catch (\Throwable) {
      return FALSE;
    }
    finally {
      restore_error_handler();
    }
  }

  /**
   * Marks whether a depth level still has siblings to come.
   *
   * @param int $depth
   *   The nesting depth to mark. Depth 0 has no connector.
   * @param bool $is_last
   *   Whether the step being rendered is the last visible one at that depth.
   */
  protected function markOpen(int $depth, bool $is_last): void {
    if ($depth < 1) {
      return;
    }

    if ($is_last) {
      unset($this->open[$depth]);

      return;
    }

    $this->open[$depth] = TRUE;
  }

  /**
   * Settles the tree connector once the step's answer is known.
   *
   * Later siblings' conditions run against the results each will see when
   * reached, so none reads an answer that has not been collected.
   *
   * walkFlow() settles again from the stored value, so the next render gets
   * the exact state when that value differs from the drawn one. The widget's
   * own lines keep the state it settled, because they were drawn first.
   *
   * @param mixed $value
   *   The answer the step resolved to.
   * @param array<int, bool> $open
   *   The state to return when no flow step is being rendered.
   *
   * @return array<int, bool>
   *   The connector state for the step's own lines.
   */
  protected function settleOpen(mixed $value, array $open): array {
    $pending = $this->pending;

    if ($pending === NULL) {
      return $open;
    }

    $results = $this->results;
    $results[(string) $pending['key']] = $value;

    $this->markOpen($pending['depth'], !$this->isAnyStepVisible($pending['rest'], $results));

    return $this->open;
  }

  /**
   * Draws a section heading when its group has a step that will render.
   *
   * A group step's condition can only read an answer from the group once an
   * earlier group step renders, and that step already makes the group
   * visible. Testing the group against the current results is therefore
   * exact.
   *
   * @param array<string, mixed> $section
   *   The section step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after the section.
   */
  protected function drawSection(array $section, array $rest): void {
    $condition = $this->stepCondition($section);

    if ($condition !== NULL && !$condition($this->results)) {
      return;
    }

    $group = [];

    foreach ($rest as $step) {
      if ($this->isSection($step)) {
        break;
      }

      $group[] = $step;
    }

    if (!$this->isAnyStepVisible($group, $this->results)) {
      return;
    }

    /** @var string $title */
    $title = $section['__section'];
    /** @var string $description */
    $description = $section['__description'] ?? '';
    $this->printLines($this->renderSection($title, $description, !$this->hasDrawn));
    $this->hasDrawn = TRUE;
  }

  /**
   * Draws a flow note at its depth in the tree, unless its condition fails.
   *
   * @param array<string, mixed> $note
   *   The note step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after the note at the same depth.
   * @param int $depth
   *   The nesting depth of the note.
   *
   * @throws \UnexpectedValueException
   *   When a closure message or type returns anything other than a string.
   * @throws \InvalidArgumentException
   *   When a closure type returns a type that is not one of NOTE_TYPES.
   */
  protected function drawNote(array $note, array $rest, int $depth): void {
    $condition = $this->stepCondition($note);

    if ($condition !== NULL && !$condition($this->results)) {
      return;
    }

    // The answers so far are known, so the connector settles before drawing.
    $this->markOpen($depth, !$this->isAnyStepVisible($rest, $this->results));

    // A replayed note is already on screen, so its closures don't run again.
    if ($this->isReplaying()) {
      $this->hasDrawn = TRUE;

      return;
    }

    $message = $this->noteText('message', $note['__note'], 'the text to draw');
    $type = $this->noteText('type', $note['__type'], sprintf('1 of: %s', implode(', ', static::NOTE_TYPES)));
    $this->assertNoteType($type);

    $this->printLines($this->renderNote($message, $type, $depth, $this->open));
    $this->hasDrawn = TRUE;
  }

  /**
   * Resolves a flow note's message or type against the answers so far.
   *
   * @param string $parameter
   *   The note() parameter the value came from.
   * @param mixed $value
   *   A string, or a closure that receives the answers so far.
   * @param string $expected
   *   What the closure must return, for the error message.
   *
   * @return string
   *   The resolved string.
   *
   * @throws \UnexpectedValueException
   *   When the closure returns anything other than a string.
   */
  protected function noteText(string $parameter, mixed $value, string $expected): string {
    if (!$value instanceof \Closure) {
      /** @var string $value */
      return $value;
    }

    $resolved = $value($this->results);

    if (!is_string($resolved)) {
      throw new \UnexpectedValueException(sprintf('The %s closure of a note returned %s. It must return %s.', $parameter, get_debug_type($resolved), $expected));
    }

    return $resolved;
  }

  /**
   * Answers NULL for skipped steps and for every step under them.
   *
   * @param list<array<string, mixed>> $steps
   *   The skipped steps. Sections and notes among them store nothing.
   */
  protected function skipSteps(array $steps): void {
    foreach ($steps as $step) {
      if ($this->isSection($step) || $this->isNote($step)) {
        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $this->results[$key] = NULL;

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $this->skipSteps($children);
    }
  }

  /**
   * Recursively walks flow steps, executing each widget and collecting results.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps, as PromptyFlow builds them.
   * @param int $depth
   *   The current nesting depth.
   * @param array<string, mixed> $options
   *   Flow options; only the 'numbering' key is read.
   * @param string $number_prefix
   *   Dot-separated prefix for hierarchical step numbering.
   *
   * @return string
   *   'done' when every step completed, 'cancelled' when the user cancelled,
   *   or 'back' when the user stepped back and the walk has to restart.
   */
  protected function walkFlow(array $steps, int $depth, array $options, string $number_prefix): string {
    $step_number = 0;
    $index = 0;

    foreach ($steps as $step) {
      $index++;

      if ($this->isSection($step)) {
        $this->drawSection($step, array_slice($steps, $index));

        continue;
      }

      if ($this->isNote($step)) {
        $this->drawNote($step, array_slice($steps, $index), $depth);

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      /** @var callable(array<string, mixed>): (string|bool|list<string>|null) $call */
      $call = $step['__call'];
      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];

      $condition = $this->stepCondition($step);

      if ($condition !== NULL && !$condition($this->results)) {
        $this->skipSteps([$step]);

        continue;
      }

      $is_numbered = ($options['numbering'] ?? FALSE) && $this->isNumbered($step);

      if ($is_numbered) {
        $step_number++;
      }

      $rest = array_slice($steps, $index);

      // A later sibling's condition cannot be decided until this step is
      // answered, so every remaining step counts as one that may render. The
      // widget settles the connector from its answer before it draws.
      $this->markOpen($depth, $rest === []);
      $this->pending = ['key' => $key, 'depth' => $depth, 'rest' => $rest];

      $number = $number_prefix !== '' ? $number_prefix . '.' . $step_number : (string) $step_number;
      $total = $is_numbered && $depth === 0 && $options['numbering'] === 'total' ? $step_number + $this->dueStepCount($rest) : NULL;
      $env_value = getenv($this->cfgEnvPrefix . strtoupper($key));

      $ctx = [
        'depth' => $depth,
        'is_last' => $rest === [],
        'open' => $this->open,
        'results' => $this->results,
        'number' => $is_numbered ? $number : NULL,
        'total' => $total,
        'discovered' => $env_value !== FALSE ? $env_value : NULL,
        'truthy' => $this->cfgTruthy,
        'falsy' => $this->cfgFalsy,
      ];

      $ctx = $this->openStep($key, $ctx);
      /** @var string|bool|list<string>|null $value */
      $value = $ctx['replayed'] ?? $call($ctx);

      if ($value === NULL) {
        $this->pending = NULL;

        if ($this->reopenStep()) {
          return 'back';
        }

        // The widget has drawn its cancelled state.
        $this->hasDrawn = TRUE;

        return 'cancelled';
      }

      $this->results[$key] = $value;
      $this->hasDrawn = TRUE;

      // A widget settles the connector before it draws; this settles a step
      // whose widget did not, so its children still see the exact state.
      $this->settleOpen($value, $this->open);
      $this->pending = NULL;

      if (!$this->isAnyStepVisible($children, $this->results)) {
        $this->skipSteps($children);

        continue;
      }

      $child_depth = $depth + 1;
      $sep = $this->bar() . $this->labelPrefix($child_depth, $this->open) . $this->bar();
      $this->printLines([$sep]);

      $child_options = $is_numbered ? $options : [...$options, 'numbering' => FALSE];
      $outcome = $this->walkFlow($children, $child_depth, $child_options, $number);

      if ($outcome !== 'done') {
        return $outcome;
      }
    }

    return 'done';
  }

}
