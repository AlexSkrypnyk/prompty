<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the pause step to a flow builder.
 *
 * @prompty-module pause
 */
trait PromptyPauseStepTrait {

  /**
   * Adds a step that waits for a key before the flow continues.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the label.
   * @param bool|\Closure $enter_only
   *   Continue only on Enter.
   * @param bool|\Closure $erase
   *   Remove the pause from the screen once it continues.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::pause()
   */
  public function pause(
    string $key,
    string|\Closure $label,
    string|\Closure $description = '',
    string|\Closure $help = '',
    bool|\Closure $enter_only = FALSE,
    bool|\Closure $erase = FALSE,
  ): static {
    $resolved = [
      'label' => $label,
      'description' => $description,
      'help' => $help,
      'enter_only' => $enter_only,
      'erase' => $erase,
    ];

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::pause(...$arguments, ctx: $context->ctx()), $resolved);
  }

}
