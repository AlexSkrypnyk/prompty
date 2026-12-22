<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the single-select step to a flow builder.
 *
 * @prompty-module select
 */
trait PromptySelectStepTrait {

  /**
   * {@inheritdoc}
   */
  public function select(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    string|\Closure $default = '',
    string|\Closure $description = '',
    array|\Closure $hints = [],
    int|\Closure|null $scroll = NULL,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'options' => $options,
      'default' => $default,
      'description' => $description,
      'hints' => $hints,
      'scroll' => $scroll,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::select(...), $resolved, $fixed);
  }

}
