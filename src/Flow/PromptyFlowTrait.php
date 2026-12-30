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
   * {@inheritdoc}
   */
  public static function flow(): PromptyFlow {
    return new PromptyFlow(static::runFlow(...));
  }

  /**
   * Runs the steps a flow builder declared.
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
    $p = static::instance();
    $runner = new PromptyFlowRunner($p->runtime, $p->flowTree(), $p->stepBack());

    return $runner->runSteps($steps, $options, static function () use ($p, $steps, $options): string {
      try {
        return $p->walkFlow($steps, 0, ['numbering' => $options['numbering']], '');
      }
      finally {
        $p->pending = NULL;
      }
    });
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

      if (!isset($step['__key'])) {
        $this->drawEntry($step, array_slice($steps, $index), $depth);

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      /** @var callable(PromptyRuntime, PromptyStepContext): (string|bool|list<string>|null) $call */
      $call = $step['__call'];
      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];

      if (!$this->flowTree()->isDue($step, $this->runtime->results)) {
        $this->skipSteps([$step]);

        continue;
      }

      $rest = array_slice($steps, $index);
      $this->pending = ['key' => $key, 'depth' => $depth, 'step' => $step, 'rest' => $rest];
      $place = $this->placeStep($step, $rest, $depth, $options, $number_prefix, $numbered);
      $numbered += $place['number'] === NULL ? 0 : 1;
      $config = $this->settings->current();
      $env_value = getenv($config->envPrefix . strtoupper($key));

      $ctx = [
        'depth' => $depth,
        'is_last' => $rest === [],
        'open' => $this->flowTree()->open(),
        'results' => $this->runtime->results,
        ...$place,
        'discovered' => $env_value !== FALSE ? $env_value : NULL,
        'truthy' => $config->truthy,
        'falsy' => $config->falsy,
      ];

      $ctx = $this->openStep($key, $ctx);
      /** @var string|bool|list<string>|null $value */
      $value = $ctx['replayed'] ?? $call($this->runtime, new PromptyInterimStepContext($this, $this->text, $ctx));

      if ($value === NULL) {
        $this->pending = NULL;

        if ($this->reopenStep()) {
          return 'back';
        }

        // The widget has drawn its cancelled state.
        $this->runtime->hasDrawn = TRUE;

        return 'cancelled';
      }

      $this->runtime->results[$key] = $value;
      $this->runtime->hasDrawn = TRUE;

      // A widget settles the connector before it draws; this settles a step
      // whose widget did not, so its children still see the exact state.
      $this->settleOpen($value, []);
      $this->pending = NULL;

      $outcome = $this->walkChildren($children, $ctx, $options);

      if ($outcome !== 'done') {
        return $outcome;
      }
    }

    return 'done';
  }

}
