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
   * Adds a single-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   Map of option key to display label.
   * @param string|\Closure $default
   *   Option key to focus initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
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
   * @see \AlexSkrypnyk\Prompty\Prompty::select()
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

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::select(...$arguments, ctx: $context->ctx()), $resolved, $fixed);
  }

}
