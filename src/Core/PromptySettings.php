<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds the configuration in force.
 *
 * A configuration never changes, so a change replaces it. Code that outlives a
 * change keeps this object and calls current() each time it needs a value.
 *
 * @prompty-internal
 */
class PromptySettings {

  /**
   * The configuration in force.
   */
  protected PromptyConfig $config;

  /**
   * Constructs the settings.
   *
   * @param PromptyConfig $config
   *   The configuration to start with.
   */
  public function __construct(PromptyConfig $config) {
    $this->config = $config;
  }

  /**
   * Returns the configuration in force.
   */
  public function current(): PromptyConfig {
    return $this->config;
  }

  /**
   * Puts changed values in force.
   *
   * @param array<int|string, mixed> $arguments
   *   The options, keyed by name or in the order PromptyConfig::with() takes
   *   them.
   * @param resource|null $input
   *   The stream that keys are read from, or NULL for STDIN.
   *
   * @throws \InvalidArgumentException
   *   When a value is not valid. The configuration in force stays.
   */
  public function apply(array $arguments, $input): void {
    // @phpstan-ignore argument.type
    $this->config = $this->config->with(...$arguments, input: $input);
  }

  /**
   * Puts changed values in force until restore() is called.
   *
   * @param array<int|string, mixed> $arguments
   *   The options, keyed by name or in the order PromptyConfig::with() takes
   *   them.
   * @param resource|null $input
   *   The stream that keys are read from, or NULL for STDIN.
   *
   * @return PromptyConfig|null
   *   The configuration to hand to restore(), or NULL when every option is
   *   NULL.
   *
   * @throws \InvalidArgumentException
   *   When a value is not valid. The configuration in force stays.
   */
  public function override(array $arguments, $input): ?PromptyConfig {
    if (array_filter($arguments, static fn(mixed $argument): bool => $argument !== NULL) === []) {
      return NULL;
    }

    $replaced = $this->config;
    $this->apply($arguments, $input);

    return $replaced;
  }

  /**
   * Puts the configuration that override() replaced back in force.
   *
   * @param PromptyConfig|null $replaced
   *   The value override() returned. NULL keeps the configuration in force.
   */
  public function restore(?PromptyConfig $replaced): void {
    $this->config = $replaced ?? $this->config;
  }

}
