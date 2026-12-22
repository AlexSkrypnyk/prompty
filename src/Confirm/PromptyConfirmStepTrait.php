<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the yes/no step to a flow builder.
 *
 * @prompty-module confirm
 */
trait PromptyConfirmStepTrait {

  /**
   * {@inheritdoc}
   */
  public function confirm(
    string $key,
    string|\Closure $label,
    bool|\Closure $default = TRUE,
    string|\Closure $description = '',
    bool|\Closure $cancel_on_no = FALSE,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'default' => $default,
      'description' => $description,
      'cancel_on_no' => $cancel_on_no,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::confirm(...), $resolved, $fixed);
  }

}
