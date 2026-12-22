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
   * {@inheritdoc}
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

    return $this->addWidget($key, Prompty::pause(...), $resolved);
  }

}
