<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the steps of a flow as 1 chain, then runs them.
 *
 * Each widget method adds a step under a key. children() opens a scope under
 * the step added last and end() closes it, so the chain nests the way the
 * tree draws.
 *
 * A widget argument given as a closure receives the answers collected so far
 * when the step is reached, and its return value is the argument. Arguments
 * that take a callable on the widget itself keep their meaning: transform,
 * validate, order, a suggest's options and a task's action, hint, success
 * and failure.
 *
 * @prompty-module flow
 */
class PromptyFlow extends PromptyFlowBase implements
  PromptyTextStepInterface,
  PromptySelectStepInterface,
  PromptyMultiselectStepInterface,
  PromptySuggestStepInterface,
  PromptyConfirmStepInterface,
  PromptyPauseStepInterface,
  PromptyTasksStepInterface,
  PromptyFlowTreeStepInterface {

  use PromptyTextStepTrait;
  use PromptySelectStepTrait;
  use PromptyMultiselectStepTrait;
  use PromptySuggestStepTrait;
  use PromptyConfirmStepTrait;
  use PromptyPauseStepTrait;
  use PromptyTasksStepTrait;
  use PromptyFlowTreeStepTrait;

}
