<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the suggest step to a flow builder.
 *
 * @prompty-module suggest
 */
trait PromptySuggestStepTrait {

  /**
   * {@inheritdoc}
   */
  public function suggest(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    int|\Closure|null $scroll = NULL,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'default' => $default,
      'placeholder' => $placeholder,
      'description' => $description,
      'scroll' => $scroll,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['options' => $options, 'transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::suggest(...), $resolved, $fixed);
  }

}
