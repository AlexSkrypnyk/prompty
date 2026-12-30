<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBase;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlowTree;
use AlexSkrypnyk\Prompty\PromptyRunningTasks;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyTestTrait;
use PHPUnit\Framework\TestCase;

/**
 * Base test case for Prompty unit tests.
 */
abstract class PromptyTestCase extends TestCase {

  use PromptyTestTrait;

  /**
   * Environment variables set during the test.
   *
   * @var list<string>
   */
  protected array $envKeys = [];

  /**
   * Create a control of the singleton, placed at a step of a flow.
   *
   * @param array{depth?: int, open?: array<int, bool>, number?: string|null, discovered?: mixed} $step
   *   What the context of the step returns.
   * @param string $widget
   *   The name of the widget method.
   * @param mixed ...$arguments
   *   The arguments of the widget method.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyControl<string|bool|list<string>>
   *   The control.
   */
  protected static function createControl(array $step, string $widget, mixed ...$arguments): PromptyControl {
    $p = (new \ReflectionMethod(Prompty::class, 'instance'))->invoke(NULL);
    self::assertInstanceOf(Prompty::class, $p);
    $runtime = (new \ReflectionProperty($p, 'runtime'))->getValue($p);
    self::assertInstanceOf(PromptyRuntime::class, $runtime);
    /** @var class-string<\AlexSkrypnyk\Prompty\PromptyControl<string|bool|list<string>>> $control */
    $control = Prompty::class . ucfirst($widget) . 'Control';

    return new $control($runtime, new PromptyStepContextStub($runtime->text, $step), ...$arguments);
  }

  /**
   * Ask with a control that createControl() creates from the same arguments.
   *
   * @param array{depth?: int, open?: array<int, bool>, number?: string|null, discovered?: mixed} $step
   *   What the context of the step returns.
   * @param string $widget
   *   The name of the widget method.
   * @param mixed ...$arguments
   *   The arguments of the widget method.
   *
   * @return mixed
   *   The answer.
   */
  protected static function askStep(array $step, string $widget, mixed ...$arguments): mixed {
    return self::createControl($step, $widget, ...$arguments)->ask();
  }

  /**
   * Create a Prompty instance and set it as the singleton.
   */
  protected function createAndSetInstance(array $config = [], bool $is_in_flow = FALSE): Prompty {
    $p = $this->promptyCreateInstance($config);
    $this->promptySetStatic('instance', $p);

    if ($is_in_flow) {
      $this->promptyRuntime($p)->terminal->begin(FALSE);
    }

    return $p;
  }

  /**
   * Configure an instance, which does not have to be the singleton.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $p
   *   The instance.
   * @param mixed ...$options
   *   The options, named as Prompty::configure() names them.
   */
  protected function configureInstance(Prompty $p, mixed ...$options): void {
    $runtime = $this->promptyRuntime($p);
    $runtime->settings->apply($options, $runtime->input());
  }

  /**
   * Return what the tasks of an instance share.
   */
  protected function runningTasks(Prompty $p): PromptyRunningTasks {
    return PromptyRunningTasks::of($this->promptyRuntime($p));
  }

  /**
   * Create a task of an instance.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $p
   *   The instance.
   * @param int $depth
   *   The nesting depth of the task.
   * @param array<int, bool> $open
   *   Which depth levels have siblings to come.
   * @param string $success
   *   The result line.
   */
  protected function createTask(Prompty $p, int $depth = 0, array $open = [], string $success = ''): PromptyTask {
    $runtime = $this->promptyRuntime($p);
    $context = $this->createStub(PromptyStepContext::class);
    $context->method('depth')->willReturn($depth);
    $context->method('open')->willReturn($open);
    $context->method('settle')->willReturn($open);
    $context->method('label')->willReturnArgument(0);

    return new PromptyTask($runtime, $context, 'Ring the bell', static fn(): bool => TRUE, success: $success);
  }

  /**
   * Create a tree that draws as an instance does.
   */
  protected function flowTree(Prompty $p): PromptyFlowTree {
    $runtime = $this->promptyRuntime($p);

    return new PromptyFlowTree($runtime->settings, $runtime->text, $runtime->style, $runtime->layout, $runtime->note);
  }

  /**
   * Assert that the singleton holds no terminal session.
   */
  protected function assertTerminalReleased(): void {
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);
    $this->assertFalse($this->promptyRuntime($p)->terminal->isActive());
  }

  /**
   * Create a Prompty subclass that keeps its own singleton.
   */
  protected function createSubclassInstance(): Prompty {
    return new class() extends Prompty {

      /**
       * {@inheritdoc}
       */
      protected static ?PromptyBase $instance = NULL;

      public function __construct() {
        parent::__construct();
        static::$instance = $this;
      }

    };
  }

  /**
   * Set environment variables for a test.
   *
   * @param array<string, string> $vars
   *   Key-value pairs to set.
   * @param string $prefix
   *   Env prefix.
   */
  protected function setEnvVars(array $vars, string $prefix = 'PROMPTY_'): void {
    foreach ($vars as $key => $value) {
      $env_key = $prefix . strtoupper($key);
      putenv($env_key . '=' . $value);
      $this->envKeys[] = $env_key;
    }
  }

  /**
   * Clear environment variables after a test.
   *
   * @param array<string> $keys
   *   Keys to clear.
   * @param string $prefix
   *   Env prefix.
   */
  protected function clearEnvVars(array $keys, string $prefix = 'PROMPTY_'): void {
    foreach ($keys as $key) {
      putenv($prefix . strtoupper($key));
    }
  }

  protected function createInstance(array $config = []): Prompty {
    return $this->promptyCreateInstance($config);
  }

  protected function callProtected(object $instance, string $method, mixed ...$args): mixed {
    return $this->promptyCallProtected($instance, $method, ...$args);
  }

  /**
   * Call a protected method and assert it returns an array of strings.
   *
   * @return string[]
   *   The array of strings returned by the method.
   */
  protected function callProtectedLines(object $instance, string $method, mixed ...$args): array {
    $result = $this->promptyCallProtected($instance, $method, ...$args);
    $this->assertIsArray($result);
    $lines = [];

    foreach ($result as $item) {
      $this->assertIsString($item);
      $lines[] = $item;
    }

    return $lines;
  }

  protected function setStaticProperty(string $name, mixed $value): void {
    $this->promptySetStatic($name, $value);
  }

  protected function getStaticProperty(string $name): mixed {
    return $this->promptyGetStatic($name);
  }

  protected function getProperty(object $instance, string $name): mixed {
    return $this->promptyGetProperty($instance, $name);
  }

  protected function setProperty(object $instance, string $name, mixed $value): void {
    $this->promptySetProperty($instance, $name, $value);
  }

  protected function stripAnsi(string $text): string {
    return $this->promptyStripAnsi($text);
  }

  /**
   * Run a callable and return its ANSI-stripped output.
   *
   * The buffer is closed even when the callable throws, so a test asserting on
   * an exception does not leak its buffer into the next test.
   */
  protected function captureOutput(callable $fn): string {
    ob_start();

    try {
      $fn();
    }
    finally {
      $output = ob_get_clean();
    }

    return $this->promptyNormalizeOutput($output ?: '');
  }

  /**
   * Assert that a callable throws, and return the output produced before it.
   *
   * @param class-string<\Throwable> $exception
   *   Expected exception class.
   * @param string $message
   *   Expected exception message, matched exactly.
   * @param callable $fn
   *   The callable expected to throw.
   * @param bool|null $is_drawn
   *   Whether Prompty::isDrawn() reports the exception as drawn, or NULL to
   *   leave it unchecked.
   *
   * @return string
   *   ANSI-stripped output emitted before the throw.
   */
  protected function captureOutputThrows(string $exception, string $message, callable $fn, ?bool $is_drawn = NULL): string {
    ob_start();

    try {
      $fn();
    }
    catch (\Throwable $throwable) {
      $output = ob_get_clean();

      $this->assertInstanceOf($exception, $throwable);
      $this->assertSame($message, $throwable->getMessage());

      if ($is_drawn !== NULL) {
        $this->assertSame($is_drawn, Prompty::isDrawn($throwable));
      }

      return $this->promptyNormalizeOutput($output ?: '');
    }

    $this->fail(sprintf('Expected %s was not thrown. Output: %s', $exception, ob_get_clean() ?: ''));
  }

  /**
   * Install a singleton whose input stream carries the given keystrokes.
   *
   * Without an installed stream, widgets read STDIN and can block, so any
   * test that can reach an interactive loop feeds it from memory. A widget
   * that reads past the last keystroke gets 'eof' and cancels.
   *
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   * @param bool $is_in_flow
   *   Whether to mark a flow as already running.
   *
   * @return resource
   *   The stream, positioned at the first keystroke.
   */
  protected function installKeystrokes(string $keystrokes, bool $is_in_flow = TRUE) {
    $p = $this->createAndSetInstance(['unicode' => FALSE], $is_in_flow);

    $stream = fopen('php://memory', 'r+') ?: NULL;
    $this->assertNotNull($stream);
    fwrite($stream, $keystrokes);
    rewind($stream);
    $this->promptyRuntime($p)->readFrom($stream);

    return $stream;
  }

  /**
   * Build the ASCII output of a top-level widget whose answer was rejected.
   *
   * @param string $label
   *   The widget label.
   * @param string $value
   *   The rejected answer as drawn, or '' for no value row.
   * @param string $error
   *   The error message.
   *
   * @return string
   *   The expected output.
   */
  protected static function failedOutput(string $label, string $value, string $error): string {
    return 'o  ' . $label . "\n" . ($value === '' ? '' : '|  ' . $value . "\n") . '|  ! ' . $error . "\n|\n";
  }

  /**
   * Assert a widget call throws before it reads a key.
   *
   * @param callable $run
   *   The widget call under test.
   * @param string $message
   *   The expected exception message.
   * @param string $keystrokes
   *   Raw keystroke bytes made available to the widget.
   * @param string $output
   *   The output drawn before the throw. Any output marks the exception as
   *   drawn.
   */
  protected function assertWidgetRejects(callable $run, string $message, string $keystrokes = self::KEY_ENTER, string $output = ''): void {
    $stream = $this->installKeystrokes($keystrokes);

    $actual = $this->captureOutputThrows(\InvalidArgumentException::class, $message, $run, $output !== '');

    $this->assertSame($output, $actual);
    $this->assertSame(0, ftell($stream));

    fclose($stream);
  }

  protected function tearDown(): void {
    array_map(putenv(...), $this->envKeys);
    $this->envKeys = [];

    $this->promptyTearDown();
    parent::tearDown();
  }

}
