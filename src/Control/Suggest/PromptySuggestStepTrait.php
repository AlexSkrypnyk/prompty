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
   * Adds a text input step that suggests matching options.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   them. This closure does not receive the answers.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure|null $scroll
   *   Suggestions drawn at once. NULL uses the configured value.
   * @param string|\Closure $help
   *   Optional help rendered below the suggestions.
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
   * @see \AlexSkrypnyk\Prompty\Prompty::suggest()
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

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::suggest(...$arguments, ctx: $context->ctx()), $resolved, $fixed);
  }

}
