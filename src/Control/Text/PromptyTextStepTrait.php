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
   * Adds a text input step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::text()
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

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::text(...$arguments, ctx: $context->ctx()), $resolved, $fixed);
  }

}
