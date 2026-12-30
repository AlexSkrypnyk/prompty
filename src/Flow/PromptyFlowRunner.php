<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs a flow: its checks, its messages, its walks and the terminal session.
 *
 * @prompty-module flow
 * @prompty-internal
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
class PromptyFlowRunner {

  /**
   * What the runner shares with the rest of the library.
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
   * Constructs a runner.
   *
   * @param PromptyRuntime $runtime
   *   What the runner shares with the rest of the library.
   * @param PromptyFlowTree $tree
   *   The tree the steps are placed in.
   * @param PromptyStepBack $step_back
   *   The steps to go back to.
   */
  public function __construct(PromptyRuntime $runtime, PromptyFlowTree $tree, PromptyStepBack $step_back) {
    $this->runtime = $runtime;
    $this->tree = $tree;
    $this->stepBack = $step_back;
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
   * @param \Closure(): string $walk
   *   Walks the steps once, and stores each answer in the runtime. It returns
   *   'done' when every step completed, 'cancelled' when the user cancelled,
   *   or 'back' when the user stepped back and the walk has to restart.
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, NULL for a skipped step, or NULL when
   *   the flow is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When an option or a step is not valid.
   */
  public function runSteps(array $steps, array $options, \Closure $walk): ?array {
    if (is_string($options['numbering']) && $options['numbering'] !== 'total') {
      throw new \InvalidArgumentException(sprintf('Numbering "%s" for "numbering" is not valid. Use TRUE to number steps, "total" to number them with the total, or FALSE for no numbers.', $options['numbering']));
    }

    $replaced = $this->runtime->settings->override($options['config'], $this->runtime->input());
    $this->runtime->results = [];
    $this->runtime->output->resetRows();
    $this->stepBack->reset();
    $is_owner = FALSE;

    try {
      $this->assertSteps($steps);

      $is_owner = $this->runtime->terminal->begin($this->runtime->isReadingTerminal());

      $this->drawMessage('intro', $options['intro']);

      $outcome = $this->walkUntilDone($walk, $options);

      if ($outcome === 'cancelled') {
        $this->drawMessage('cancelled', $options['cancelled']);

        return NULL;
      }

      $this->drawMessage('outro', $options['outro']);

      return $this->runtime->results;
    }
    finally {
      if ($is_owner) {
        $this->runtime->terminal->finish();
      }

      $this->runtime->hasDrawn = FALSE;
      $this->runtime->output->resetRows();
      $this->stepBack->reset();
      $this->runtime->settings->restore($replaced);
    }
  }

  /**
   * Walks the steps again until the user no longer steps back.
   *
   * Each walk after the first replays the steps before the reopened one from
   * their answers without drawing them.
   *
   * @param \Closure(): string $walk
   *   Walks the steps once.
   * @param PromptyFlowOptions $options
   *   The options of the flow.
   *
   * @return string
   *   'done' or 'cancelled'.
   */
  protected function walkUntilDone(\Closure $walk, array $options): string {
    try {
      do {
        $this->runtime->results = [];
        $this->tree->reset();
        $this->runtime->hasDrawn = $options['intro'] !== NULL;
        $outcome = $walk();
      } while ($outcome === 'back');

      return $outcome;
    }
    catch (\Throwable $throwable) {
      // The walk marks a step drawn only once it returns, so the rows a
      // throwing step printed count too.
      if ($this->runtime->hasDrawn || $this->runtime->output->rows() > 0) {
        $this->runtime->hasDrawn = TRUE;
        $this->drawMessage('failed', $options['failed'] ?? $this->runtime->style->label('failed'));
      }

      throw $throwable;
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
  protected function drawMessage(string $parameter, string|callable|null $message): void {
    // A string that names a function is callable, so it is checked first.
    if ($message !== NULL && !is_string($message)) {
      $resolved = $message($this->runtime->results);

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
