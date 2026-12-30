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
   * Adds a yes/no step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param bool|\Closure $default
   *   The answer focused initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param bool|\Closure $cancel_on_no
   *   Cancel the flow when the answer is no.
   * @param string|\Closure $help
   *   Optional help rendered below the answers.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   Accepted so every widget shares 1 signature.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::confirm()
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

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::confirm(...$arguments, ctx: $context->ctx()), $resolved, $fixed);
  }

}
