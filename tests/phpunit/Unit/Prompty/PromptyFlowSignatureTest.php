<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyConfirmControl;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyMultiselectControl;
use AlexSkrypnyk\Prompty\PromptyNumberControl;
use AlexSkrypnyk\Prompty\PromptyPasswordControl;
use AlexSkrypnyk\Prompty\PromptyPathControl;
use AlexSkrypnyk\Prompty\PromptyPauseControl;
use AlexSkrypnyk\Prompty\PromptyProgress;
use AlexSkrypnyk\Prompty\PromptySelectControl;
use AlexSkrypnyk\Prompty\PromptySuggestControl;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyTextareaControl;
use AlexSkrypnyk\Prompty\PromptyTextControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests that each flow step method takes the parameters of its widget.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyFlowSignatureTest extends PromptyTestCase {

  protected const array WIDGETS = ['text', 'textarea', 'password', 'number', 'select', 'multiselect', 'suggest', 'path', 'confirm', 'pause', 'task', 'progress'];

  #[DataProvider('dataProviderStepMatchesWidget')]
  #[Group('module:text')]
  #[Group('module:textarea')]
  #[Group('module:password')]
  #[Group('module:number')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:path')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testStepMatchesWidget(string $name): void {
    $this->assertSame([], $this->findMismatches(new \ReflectionMethod(Prompty::class, $name), new \ReflectionMethod(PromptyFlow::class, $name)));
  }

  public static function dataProviderStepMatchesWidget(): \Iterator {
    foreach (self::WIDGETS as $name) {
      yield $name => [$name];
    }
  }

  /**
   * Tests that a widget, its class and its step belong to the same module.
   *
   * A step creates the class of its widget, so no build has a step without
   * its widget.
   */
  #[DataProvider('dataProviderStepIsInModuleOfWidget')]
  #[Group('source')]
  public function testStepIsInModuleOfWidget(string $name, string $class, ?string $module = NULL): void {
    /** @var class-string $class */
    $comments = [
      (string) (new \ReflectionMethod(Prompty::class, $name))->getDocComment(),
      (string) (new \ReflectionClass($class))->getDocComment(),
      (string) (new \ReflectionMethod(PromptyFlow::class, $name))->getDocComment(),
    ];

    foreach ($comments as $comment) {
      $this->assertStringContainsString('* @prompty-module ' . ($module ?? $name) . "\n", $comment);
    }
  }

  public static function dataProviderStepIsInModuleOfWidget(): \Iterator {
    yield from self::dataProviderControlMatchesWidget();

    yield 'task' => ['task', PromptyTask::class, 'tasks'];
    yield 'progress' => ['progress', PromptyProgress::class, 'tasks'];
  }

  #[Group('module:text')]
  #[Group('module:textarea')]
  #[Group('module:password')]
  #[Group('module:number')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:path')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:tasks')]
  public function testEveryWidgetIsCompared(): void {
    $widgets = [];

    foreach ((new \ReflectionClass(Prompty::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
      $first = $method->getParameters()[0] ?? NULL;

      if ($method->isStatic() && $first?->getName() === 'label') {
        $widgets[] = $method->getName();
      }
    }

    $this->assertEqualsCanonicalizing(self::WIDGETS, $widgets);
  }

  /**
   * Tests that a control takes the parameters of its widget.
   *
   * A control passes the ones it does not declare to PromptyControl. The widget
   * passes every argument by name, so the order does not matter.
   *
   * @param string $name
   *   The widget.
   * @param class-string $control
   *   The class of its control.
   */
  #[DataProvider('dataProviderControlMatchesWidget')]
  #[Group('module:text')]
  #[Group('module:textarea')]
  #[Group('module:password')]
  #[Group('module:number')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:path')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  public function testControlMatchesWidget(string $name, string $control): void {
    $describe = function (\ReflectionMethod $method): array {
      $parameters = [];

      foreach ($method->getParameters() as $parameter) {
        $parameters[$parameter->getName()] = [$this->typeNames($parameter), $this->defaultValue($parameter)];
      }

      return $parameters;
    };
    $parameters = $describe(new \ReflectionMethod($control, '__construct'));
    $this->assertSame(['runtime', 'context', 'label'], array_slice(array_keys($parameters), 0, 3));

    if (isset($parameters['shared'])) {
      $parameters += $describe(new \ReflectionMethod(PromptyControl::class, '__construct'));
    }

    unset($parameters['runtime'], $parameters['context'], $parameters['shared']);
    $this->assertEqualsCanonicalizing(array_keys($describe(new \ReflectionMethod(Prompty::class, $name))), array_keys($parameters));

    foreach ($describe(new \ReflectionMethod(Prompty::class, $name)) as $parameter => $expected) {
      $this->assertSame($expected, $parameters[$parameter], $parameter);
    }
  }

  public static function dataProviderControlMatchesWidget(): \Iterator {
    yield 'text' => ['text', PromptyTextControl::class];
    yield 'textarea' => ['textarea', PromptyTextareaControl::class];
    yield 'password' => ['password', PromptyPasswordControl::class];
    yield 'number' => ['number', PromptyNumberControl::class];
    yield 'select' => ['select', PromptySelectControl::class];
    yield 'multiselect' => ['multiselect', PromptyMultiselectControl::class];
    yield 'suggest' => ['suggest', PromptySuggestControl::class];
    yield 'path' => ['path', PromptyPathControl::class];
    yield 'confirm' => ['confirm', PromptyConfirmControl::class];
    yield 'pause' => ['pause', PromptyPauseControl::class];
  }

  /**
   * Tests that the class of a task takes the parameters of its static method.
   *
   * @param string $name
   *   The static method.
   * @param class-string $task
   *   The class of the task.
   */
  #[DataProvider('dataProviderTaskClassMatchesWidget')]
  #[Group('module:tasks')]
  public function testTaskClassMatchesWidget(string $name, string $task): void {
    $describe = fn(\ReflectionParameter $parameter): array => [$parameter->getName(), $this->typeNames($parameter), $this->defaultValue($parameter)];
    $parameters = (new \ReflectionMethod($task, '__construct'))->getParameters();

    $this->assertSame(['runtime', 'context'], array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), array_splice($parameters, 0, 2)));
    $this->assertSame(array_map($describe, (new \ReflectionMethod(Prompty::class, $name))->getParameters()), array_map($describe, $parameters));
  }

  public static function dataProviderTaskClassMatchesWidget(): \Iterator {
    yield 'task' => ['task', PromptyTask::class];
    yield 'progress' => ['progress', PromptyProgress::class];
  }

  /**
   * Tests that a step signature that drifts from its widget is reported.
   *
   * @param \Closure $step
   *   The step signature.
   * @param list<string> $expected
   *   The expected mismatches.
   */
  #[DataProvider('dataProviderMismatchIsFound')]
  public function testMismatchIsFound(\Closure $step, array $expected): void {
    $widget = static fn(string $label, string $help = '', ?int $scroll = NULL): null => NULL;

    $this->assertSame($expected, $this->findMismatches(new \ReflectionFunction($widget), new \ReflectionFunction($step)));
  }

  public static function dataProviderMismatchIsFound(): \Iterator {
    yield 'same types' => [
      static fn(string $key, string $label, string $help = '', ?int $scroll = NULL): null => NULL,
      [],
    ];

    yield 'types widened with a closure' => [
      static fn(string $key, string|\Closure $label, string|\Closure $help = '', int|\Closure|null $scroll = NULL): null => NULL,
      [],
    ];

    yield 'no key' => [
      static fn(string $label, string $help = '', ?int $scroll = NULL): null => NULL,
      ['The first parameter is not a required string $key.', 'Parameters differ: label, help, scroll; help, scroll.'],
    ];

    yield 'optional key' => [
      static fn(string $key = '', string $label = '', string $help = '', ?int $scroll = NULL): null => NULL,
      ['The first parameter is not a required string $key.', 'The default of $label differs.'],
    ];

    yield 'parameter added' => [
      static fn(string $key, string $label, string $help = '', ?int $scroll = NULL, bool $erase = FALSE): null => NULL,
      ['Parameters differ: label, help, scroll; label, help, scroll, erase.'],
    ];

    yield 'parameter removed' => [
      static fn(string $key, string $label, string $help = ''): null => NULL,
      ['Parameters differ: label, help, scroll; label, help.'],
    ];

    yield 'parameter renamed' => [
      static fn(string $key, string $label, string $hint = '', ?int $scroll = NULL): null => NULL,
      ['Parameters differ: label, help, scroll; label, hint, scroll.'],
    ];

    yield 'parameters reordered' => [
      static fn(string $key, string $label, ?int $scroll = NULL, string $help = ''): null => NULL,
      ['Parameters differ: label, help, scroll; label, scroll, help.'],
    ];

    yield 'ctx added' => [
      static fn(string $key, string $label, string $help = '', ?int $scroll = NULL, ?array $ctx = NULL): null => NULL,
      ['Parameters differ: label, help, scroll; label, help, scroll, ctx.'],
    ];

    yield 'type widened with another type' => [
      static fn(string $key, string|int $label, string $help = '', ?int $scroll = NULL): null => NULL,
      ['The type of $label differs.'],
    ];

    yield 'type narrowed' => [
      static fn(string $key, string $label, string $help = '', int|\Closure $scroll = 0): null => NULL,
      ['The type of $scroll differs.', 'The default of $scroll differs.'],
    ];

    yield 'default changed' => [
      static fn(string $key, string $label, string $help = 'Help', ?int $scroll = NULL): null => NULL,
      ['The default of $help differs.'],
    ];

    yield 'default removed' => [
      static fn(string $key, string $label, string $help, ?int $scroll): null => NULL,
      ['The default of $help differs.', 'The default of $scroll differs.'],
    ];
  }

  /**
   * Compare a step's parameters with its widget's.
   *
   * @return list<string>
   *   What differs, or an empty list when the signatures match.
   */
  protected function findMismatches(\ReflectionFunctionAbstract $widget, \ReflectionFunctionAbstract $step): array {
    $mismatches = [];
    $step_parameters = $step->getParameters();
    $key = array_shift($step_parameters);

    if ($key === NULL || $key->getName() !== 'key' || $this->typeNames($key) !== ['string'] || $key->isOptional()) {
      $mismatches[] = 'The first parameter is not a required string $key.';
    }

    $widget_parameters = $widget->getParameters();
    $get_name = static fn(\ReflectionParameter $parameter): string => $parameter->getName();
    $widget_names = array_map($get_name, $widget_parameters);
    $step_names = array_map($get_name, $step_parameters);

    if ($widget_names !== $step_names) {
      $mismatches[] = sprintf('Parameters differ: %s; %s.', implode(', ', $widget_names), implode(', ', $step_names));

      return $mismatches;
    }

    foreach ($widget_parameters as $index => $widget_parameter) {
      $step_parameter = $step_parameters[$index];
      $widget_types = $this->typeNames($widget_parameter);
      $step_types = $this->typeNames($step_parameter);

      if (array_diff($widget_types, $step_types) !== [] || array_diff($step_types, $widget_types, [\Closure::class]) !== []) {
        $mismatches[] = sprintf('The type of $%s differs.', $widget_parameter->getName());
      }

      if ($this->defaultValue($widget_parameter) !== $this->defaultValue($step_parameter)) {
        $mismatches[] = sprintf('The default of $%s differs.', $widget_parameter->getName());
      }
    }

    return $mismatches;
  }

  /**
   * List the types a parameter accepts, with NULL as its own type.
   *
   * @return list<string>
   *   The type names.
   */
  protected function typeNames(\ReflectionParameter $parameter): array {
    $type = $parameter->getType();

    if ($type instanceof \ReflectionUnionType) {
      return array_values(array_map(strval(...), $type->getTypes()));
    }

    if (!$type instanceof \ReflectionNamedType) {
      return [(string) $type];
    }

    $names = [$type->getName()];

    if ($type->allowsNull() && !in_array($type->getName(), ['mixed', 'null'], TRUE)) {
      $names[] = 'null';
    }

    return $names;
  }

  /**
   * Wrap a parameter's default value, so no default differs from NULL.
   *
   * @return list<mixed>
   *   The default value, or an empty list for a required parameter.
   */
  protected function defaultValue(\ReflectionParameter $parameter): array {
    return $parameter->isDefaultValueAvailable() ? [$parameter->getDefaultValue()] : [];
  }

}
