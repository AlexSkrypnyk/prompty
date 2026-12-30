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
   * Adds a multi-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   Map of option key to display label.
   * @param list<int|string>|\Closure $default
   *   Option keys to pre-check.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param string|\Closure $order
   *   The order of the answer's keys, or a comparator.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::multiselect()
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

    return $this->addWidget($key, static fn(PromptyRuntime $runtime, PromptyInterimStepContext $context, array $arguments): mixed => Prompty::multiselect(...$arguments, ctx: $context->ctx()), $resolved, $fixed);
  }

}
