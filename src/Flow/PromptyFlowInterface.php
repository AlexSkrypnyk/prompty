<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the entry point to flows that the flow module adds to Prompty.
 *
 * @prompty-module flow
 */
interface PromptyFlowInterface {

  /**
   * Starts a flow, returning the builder that declares and runs its steps.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyFlow
   *   An empty flow.
   */
  public static function flow(): PromptyFlow;

}
