<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Takes the output that PromptyOutput would write to its target.
 *
 * PromptyOutput asks it about every write while it is attached.
 *
 * @prompty-internal
 */
abstract class PromptyCapture {

  /**
   * Returns the target of the output that is not taken.
   *
   * It replaces the target that is configured or pinned.
   *
   * @return resource|\Closure|null
   *   The output target (NULL = echo).
   */
  abstract public function target();

  /**
   * Takes a chunk, unless it goes to the target.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   *
   * @return bool
   *   TRUE when the chunk was taken, FALSE when it goes to the target.
   */
  abstract public function capture(string $chunk): bool;

  /**
   * Checks whether the rows of output written now are counted elsewhere.
   *
   * @return bool
   *   TRUE when the output does not reach the target as it was written.
   */
  abstract public function isCapturing(): bool;

}
