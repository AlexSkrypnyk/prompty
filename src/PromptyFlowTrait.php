<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs the steps a flow builder declares, 1 after another.
 *
 * @prompty-module flow
 * @prompty-requires input
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
trait PromptyFlowTrait {

  /**
   * Whether each depth level of the tree has siblings to come.
   *
   * The walk hands it to every widget. The flow-tree module fills it.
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
      if (!isset($step['__key'])) {
        $this->assertEntry($step);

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
   * Walks the steps of 1 depth, running each widget and storing its answer.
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
    $numbered = 0;
    $index = 0;

    foreach ($steps as $step) {
      $index++;
      $rest = array_slice($steps, $index);

      if ($this->drawEntry($step, $rest, $depth)) {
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
        $this->results[$key] = NULL;
        $this->skipSteps($children);

        continue;
      }

      $this->pending = ['key' => $key, 'depth' => $depth, 'rest' => $rest];
      $place = $this->placeStep($step, $rest, $depth, $options, $number_prefix, $numbered);
      $numbered += $place['number'] === NULL ? 0 : 1;
      $env_value = getenv($this->cfgEnvPrefix . strtoupper($key));

      $ctx = [
        'depth' => $depth,
        'is_last' => $rest === [],
        'open' => $this->open,
        'results' => $this->results,
        ...$place,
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

      $outcome = $this->walkChildren($children, $ctx, $options);

      if ($outcome !== 'done') {
        return $outcome;
      }
    }

    return 'done';
  }

}
