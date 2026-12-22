<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the text input step to a flow builder.
 *
 * @prompty-module text
 */
trait PromptyTextStepTrait {

  /**
   * {@inheritdoc}
   */
  public function text(
    string $key,
    string|\Closure $label,
    string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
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
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::text(...), $resolved, $fixed);
  }

}
