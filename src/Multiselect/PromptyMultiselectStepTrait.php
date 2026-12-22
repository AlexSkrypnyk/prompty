<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the multi-select step to a flow builder.
 *
 * @prompty-module multiselect
 */
trait PromptyMultiselectStepTrait {

  /**
   * {@inheritdoc}
   */
  public function multiselect(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    array|\Closure $default = [],
    string|\Closure $description = '',
    array|\Closure $hints = [],
    int|\Closure|null $scroll = NULL,
    string|\Closure $order = 'options',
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

    $fixed = ['order' => $order, 'transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::multiselect(...), $resolved, $fixed);
  }

}
