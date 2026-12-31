<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for methods with a module of their own, and final classes.
 */
#[CoversNothing]
#[Group('functional')]
final class EmbedMethodsTest extends EmbedTestCase {

  /**
   * Tests that a method leaves with its module, and nothing else changes.
   *
   * @param string $before
   *   The members before the method.
   * @param string $method
   *   The method of the module that is left out.
   * @param string $after
   *   The members after the method.
   */
  #[DataProvider('dataProviderRemovedMethod')]
  public function testRemovedMethod(string $before, string $method, string $after): void {
    $source = $this->writeKitchen($before . $method . $after);
    $expected = $this->writeKitchen($before . $after, ['base', 'soup'], 'expected');

    $this->assertPhpLintPasses($source);
    $this->assertSame($this->readFile($expected), $this->reduce($source, ['base', 'soup']));
    $this->assertSame($this->readFile($source), $this->reduce($source, ['base', 'soup', 'bread']));
  }

  public static function dataProviderRemovedMethod(): \Iterator {
    $serve = "  /**\n   * Serve a dish.\n   */\n  protected function serve(): string {\n    return 'stew';\n  }\n\n";
    $clear = "  /**\n   * Clear the table.\n   */\n  public function clear(): void {}\n\n";
    $pour = "  /**\n   * Pour soup.\n   *\n   * @prompty-module soup\n   */\n  protected function pour(): string {\n    return 'soup';\n  }\n\n";
    $doc = "  /**\n   * Slice bread.\n   *\n   * @prompty-module bread\n   */\n";
    $slice = $doc . "  protected function slice(): string {\n    return 'bread';\n  }\n\n";

    yield 'first' => ['', $slice, $clear];

    yield 'last' => [$serve, $slice, ''];

    yield 'only' => ['', $slice, ''];

    yield 'between methods of another module' => [$pour, $slice, str_replace('pour', 'ladle', $pour)];

    yield 'after a property' => ["  protected array \$plates = ['soup' => ['deep']];\n\n", $slice, $clear];

    yield 'before a property with a docblock' => ['', $slice, "  /**\n   * Plates.\n   */\n  protected array \$plates = [];\n\n"];

    yield 'tag in a docblock of 1 line' => [$serve, "  /** @prompty-module bread */\n  protected function slice(): void {}\n\n", $clear];

    yield 'braces in strings' => [$serve, $doc . "  protected function slice(string \$a = '}'): string {\n    \$b = \"{\$a} } { \\\$c \" . '{';\n\n    return \$b . \"{\$this->serve()}}\";\n  }\n\n", $clear];

    yield 'braces in a heredoc' => [$serve, $doc . "  protected function slice(string \$a): string {\n    return <<<TXT\n      } {\$a} }} function slice() {\n      TXT;\n  }\n\n", $clear];

    yield 'braces in a nowdoc' => [$serve, $doc . "  protected function slice(): string {\n    return <<<'TXT'\n      } \$a }} ; {\n      TXT;\n  }\n\n", $clear];

    yield 'braces in comments' => [$serve, $doc . "  protected function slice(): void {\n    // } }\n    /* } */\n  }\n\n", $clear];

    yield 'nested blocks and closures' => [$serve, $doc . "  protected function slice(array \$a): \\Closure {\n    foreach (\$a as \$b) {\n      if (\$b) {\n        return function () use (\$b): mixed { return \$b; };\n      }\n    }\n\n    return static fn(): null => NULL;\n  }\n\n", $clear];

    yield 'attributes' => [$serve, $doc . "  #[\\ReturnTypeWillChange]\n  #[\\Deprecated(message: 'Use a knife; {or} [tear] it.', since: '1')]\n  final protected static function slice(#[\\SensitiveParameter] array \$a = ['b' => [1, 2]]): ?static {\n    return NULL;\n  }\n\n", $clear];

    yield 'docblock below the attributes' => [$serve, "  #[\\ReturnTypeWillChange]\n" . $doc . "  public function slice(): void {}\n\n", $clear];

    yield 'comment below the docblock' => [$serve, $doc . "  // phpcs:ignore Kitchen.Bread\n  public function slice(): void {}\n\n", $clear];

    yield 'abstract' => [$serve, $doc . "  abstract protected function slice(string \$a = ';'): static;\n\n", $clear];

    yield 'returned by reference' => [$serve, $doc . "  protected function &slice(array &\$a): array {\n    return \$a;\n  }\n\n", $clear];

    yield 'named like a keyword' => [$serve, $doc . "  public static function list(): static {\n    return new static();\n  }\n\n", $clear];

    yield '2 in a row' => [$serve, $slice . str_replace('slice', 'toast', $slice), $clear];
  }

  /**
   * Tests that a tag of a member or a docblock the method lacks is not used.
   *
   * @param string $members
   *   The members, which every build keeps.
   */
  #[DataProvider('dataProviderKeptMethod')]
  public function testKeptMethod(string $members): void {
    $tagged = "  /**\n   * Slice bread.\n   *\n   * @prompty-module bread\n   */\n  protected function slice(): void {}\n\n";
    $source = $this->writeKitchen($members . $tagged);

    $this->assertSame($this->readFile($this->writeKitchen($members, ['base', 'soup'], 'expected')), $this->reduce($source, ['base', 'soup']));
  }

  public static function dataProviderKeptMethod(): \Iterator {
    yield 'tag in the text of a docblock' => ["  /**\n   * Use '@prompty-module bread' to name the module.\n   */\n  protected function serve(): void {}\n\n"];

    yield 'tag in an earlier docblock' => ["  /**\n   * @prompty-module bread\n   */\n\n  /**\n   * Serve.\n   */\n  protected function serve(): void {}\n\n"];

    yield 'tag in the body' => ["  protected function serve(): void {\n    /** @prompty-module bread */\n    \$a = 'soup';\n  }\n\n"];

    yield 'tag in a string' => ["  protected function serve(): string {\n    return '\n   * @prompty-module bread\n';\n  }\n\n"];
  }

  /**
   * Tests a tagged method in a class that has another module.
   *
   * @param list<string> $modules
   *   The modules of the build.
   * @param list<string> $expected
   *   What the build declares.
   */
  #[DataProvider('dataProviderMethodInOtherModule')]
  public function testMethodInOtherModule(array $modules, array $expected): void {
    $source = $this->writeKitchen('', NULL, 'kitchen', "\n/**\n * Tray.\n *\n * @prompty-module soup\n */\nclass Tray {\n\n  public function soup(): void {}\n\n  /**\n   * Add bread.\n   *\n   * @prompty-module bread\n   */\n  public function bread(): void {}\n\n}\n");

    $reduced = $this->reduce($source, $modules);

    preg_match_all('/^ *(?:public )?((?:class|function) \w+)/m', $reduced, $declared);
    $this->assertSame(['class Pantry', ...$expected], $declared[1]);
  }

  public static function dataProviderMethodInOtherModule(): \Iterator {
    yield 'both modules' => [['base', 'soup', 'bread'], ['class Tray', 'function soup', 'function bread']];

    yield 'module of the class' => [['base', 'soup'], ['class Tray', 'function soup']];

    yield 'module of the method' => [['base', 'bread'], []];

    yield 'neither' => [['base'], []];
  }

  public function testUnknownModule(): void {
    $source = $this->writeKitchen("  /**\n   * @prompty-module cheese\n   */\n  public function grate(): void {}\n\n");
    $payload = self::$tmp . '/Kitchen.payload';

    foreach ([[], ['--without=bread']] as $flags) {
      $this->processRun('php', [self::$root . '/build/embed.php', '--source', $source, ...$flags, ...['--payload', $payload]]);

      $this->assertProcessFailed();
      $this->assertProcessErrorOutputContains('Error: The class file has code of module "cheese", which its MODULES constant does not list.');
      $this->assertFileDoesNotExist($payload);
    }
  }

  /**
   * Tests that a build lists the methods it lost, whatever the steps to it.
   *
   * @param list<list<string>> $steps
   *   The modules of each reduction, in order.
   * @param array<string, string> $expected
   *   The module of each lost method of the static API.
   * @param array<string, string>|null $expected_steps
   *   The same for the instance API, or NULL when its class is left out.
   */
  #[DataProvider('dataProviderMissing')]
  public function testMissing(array $steps, array $expected, ?array $expected_steps): void {
    $source = $this->writeMenu();
    $content = $this->readFile($source);

    foreach ($steps as $modules) {
      $content = $this->reduce($source, $modules);
      file_put_contents($source, $content);
    }

    $this->assertPhpLintPasses($source);
    $this->assertSame($expected, $this->readMissing($content, 'Menu'));
    $this->assertSame($expected_steps, str_contains($content, 'class Order ') ? $this->readMissing($content, 'Order') : NULL);
    $this->assertDoesNotMatchRegularExpression('/\n\n\n/', $content);
  }

  public static function dataProviderMissing(): \Iterator {
    $soup = ['ladle' => 'soup', 'poursoup' => 'soup'];
    $bread = ['slice' => 'bread'];
    $sorted = ['ladle' => 'soup', 'poursoup' => 'soup', 'slice' => 'bread'];

    yield 'every module' => [[['base', 'soup', 'bread', 'order']], [], []];

    yield 'class and methods of 1 module' => [[['base', 'bread', 'order']], $soup, ['soup' => 'soup']];

    yield 'method' => [[['base', 'soup', 'order']], $bread, ['toast' => 'bread']];

    yield 'both' => [[['base', 'order']], $sorted, ['soup' => 'soup', 'toast' => 'bread']];

    yield 'both, in 2 steps' => [[['base', 'bread', 'order'], ['base', 'order']], $sorted, ['soup' => 'soup', 'toast' => 'bread']];

    yield 'both, in the other 2 steps' => [[['base', 'soup', 'order'], ['base', 'order']], $sorted, ['soup' => 'soup', 'toast' => 'bread']];

    yield 'class of the instance API' => [[['base', 'soup', 'bread']], ['order' => 'order'], NULL];

    yield 'same modules twice' => [[['base', 'soup', 'order'], ['base', 'soup', 'order']], $bread, ['toast' => 'bread']];
  }

  /**
   * Tests that the order of the reductions does not change the bytes.
   */
  public function testMissingIsRepeatable(): void {
    $contents = [];

    foreach ([[['base']], [['base', 'soup'], ['base']], [['base', 'bread', 'order'], ['base', 'order'], ['base']]] as $steps) {
      $source = $this->writeMenu();

      foreach ($steps as $modules) {
        file_put_contents($source, $this->reduce($source, $modules));
      }

      $contents[] = $this->readFile($source);
    }

    $this->assertCount(1, array_unique($contents));
  }

  /**
   * Tests that a re-embed compares only the methods an application calls.
   *
   * @param string $from
   *   The text of the embedded code to replace.
   * @param string $to
   *   The replacement.
   * @param string|null $expected
   *   The module the embedder names, or NULL when it embeds.
   */
  #[DataProvider('dataProviderReEmbed')]
  public function testReEmbed(string $from, string $to, ?string $expected): void {
    $source = $this->writeMenu();
    $target = $this->prepareTarget('in/starter.php');
    $this->runEmbed('--no-verify', '--no-payload-file', '--source', $source, '--without=bread', $target);
    file_put_contents($target, str_replace($from, $to, $this->readFile($target), $count));
    $this->assertSame(1, $count);
    $before = $this->readFile($target);

    $this->processRun('php', [self::$root . '/build/embed.php', '--no-verify', '--no-payload-file', '--source', $source, $target]);

    if ($expected === NULL) {
      $this->assertProcessSuccessful();

      return;
    }

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains(sprintf('Error: Module "%s" holds code that the script has, and the start marker does not list it.', $expected));
    $this->assertSame($before, $this->readFile($target));
  }

  public static function dataProviderReEmbed(): \Iterator {
    $internal = 'class Whisk {';
    $static = 'public static function menu()';

    yield 'method of an internal class' => [$internal, $internal . ' public static function slice(): void {}', NULL];

    yield 'protected method of the API class' => [$static, 'protected static function slice(): void {} ' . $static, NULL];

    yield 'method of the API class' => [$static, 'public static function slice(): void {} ' . $static, 'bread'];

    yield 'method of the API class, other case' => [$static, 'public static function SLICE(): void {} ' . $static, 'bread'];

    yield 'method of the other API class' => ['public function __call(', 'public function toast(): void {} public function __call(', 'bread'];

    yield 'parent of the embedded API class' => ['class Menu {', 'class MenuBase { public static function slice(): void {} } class Menu extends MenuBase {', 'bread'];

    yield 'trait of the embedded API class' => ['class Menu {', 'trait BreadTrait { public static function slice(): void {} } class Menu { use BreadTrait;', 'bread'];

    yield 'class that the embedded API class does not use' => ['class Menu {', 'class MenuBase { public static function slice(): void {} } class Menu {', NULL];
  }

  /**
   * Tests that a final class gives the payload of the same class, but final.
   */
  #[DataProvider('dataProviderFinalFixture')]
  public function testFinalFixture(bool $is_compact): void {
    $fixture = self::$root . '/tests/phpunit/Fixtures/EmbedSource.php';
    $bundle = "namespace AlexSkrypnyk\\Prompty\\Tests\\Fixtures;\n\n// Bundle: old.\n";
    $payloads = [];

    foreach (['class', 'final class', 'final readonly class'] as $header) {
      $source = self::$tmp . '/EmbedSource.php';
      $content = str_replace(["\nclass EmbedSource ", "namespace AlexSkrypnyk\\Prompty\\Tests\\Fixtures;\n"], ["\n" . $header . ' EmbedSource ', $bundle], $this->readFile($fixture), $count);
      $this->assertSame(2, $count);
      file_put_contents($source, $content);

      $this->runEmbed(...$this->withMode($is_compact, ['--source', $source, '--payload', self::$tmp . '/EmbedSource.payload']));
      $payloads[$header] = $this->readFile(self::$tmp . '/EmbedSource.payload');
    }

    $payload = $payloads['final class'];
    $this->assertStringStartsWith('// Bundle: EmbedSource 9.8.7, ', $payload);
    $this->assertStringContainsString("\n * @license MIT\n */\n// @phpstan-ignore-next-line\nfinal class EmbedSource", $payload);
    $this->assertSame($payloads['class'], str_replace("\nfinal class ", "\nclass ", $payload));
    $this->assertSame($payloads['class'], str_replace("\nfinal readonly class ", "\nclass ", $payloads['final readonly class']));
  }

  public static function dataProviderFinalFixture(): \Iterator {
    yield from self::modes();
  }

  /**
   * Tests that 'final' changes nothing else in the payload of an edition.
   */
  #[DataProvider('dataProviderFinalEdition')]
  public function testFinalEdition(string $edition, bool $is_compact): void {
    $source = $this->copyReleasedSource();
    $before = self::$tmp . '/before.payload';
    $after = self::$tmp . '/after.payload';
    $args = ['--source', $source, '--edition=' . $edition, '--payload'];
    $this->runEmbed(...$this->withMode($is_compact, [...$args, $after]));

    $released = $this->readFile($source);
    $content = preg_replace('/^final class Prompty /m', 'class Prompty ', $released, -1, $count);
    $this->assertSame(1, $count);
    file_put_contents($source, $content);
    $this->runEmbed(...$this->withMode($is_compact, [...$args, $before]));
    file_put_contents($source, $released);

    $payload = $this->readFile($after);
    $this->assertStringStartsWith('// Bundle: Prompty 1.2.3, ' . $edition . ' edition, ', $payload);
    $this->assertStringContainsString("\n * @license MIT\n", $payload);
    $this->assertStringContainsString("\n * This notice must be included in all copies of this file, including when\n", $payload);
    $this->assertStringContainsString("\n// @phpstan-ignore-next-line\nfinal class Prompty", $payload);
    $this->assertSame($this->readFile($before), preg_replace('/\bfinal (?=class Prompty\b)/', '', $payload));

    // An embedded copy still verifies against its release.
    $target = $this->prepareTarget('install.php');
    $sums = self::$tmp . '/SHA256SUMS';
    file_put_contents($sums, sprintf("%s  Prompty.php\n%s  embed.php\n", hash_file('sha256', $source), hash_file('sha256', self::$root . '/build/embed.php')));
    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--source', $source, '--edition=' . $edition, $target]));
    $output = $this->runEmbedWithOutput('--check', $target, '--sums', $sums, '--source', $source);
    $this->assertStringContainsString('OK    The embedded code matches a rebuild from Prompty.php.', $output);
  }

  public static function dataProviderFinalEdition(): \Iterator {
    foreach (['full', 'slim', 'output'] as $edition) {
      yield $edition . ', min' => [$edition, FALSE];

      yield $edition . ', compact' => [$edition, TRUE];
    }
  }

  /**
   * Tests that a region without a marker hash is known by its final class.
   */
  #[DataProvider('dataProviderFinalRegionIsEmbedded')]
  public function testFinalRegionIsEmbedded(bool $is_compact): void {
    $source = $this->copyReleasedSource();
    $target = $this->prepareTargetWithoutKillswitch();
    $args = $this->withMode($is_compact, ['--source', $source, $target]);

    $this->runEmbed('--no-killswitch', ...$args);
    file_put_contents($target, (string) preg_replace('/^\/\/ @embed-start.*$/m', '// @embed-start', $this->readFile($target)));
    $this->runEmbed('--no-verify', ...$args);

    $this->assertStringNotContainsString("getenv('SHOULD_PROCEED')", $this->cutRegion($this->readFile($target)));
  }

  public static function dataProviderFinalRegionIsEmbedded(): \Iterator {
    yield from self::modes();
  }

  /**
   * Write a class file with 1 class and the modules 'soup' and 'bread'.
   *
   * @param string $members
   *   The members of the class, each with a blank line below.
   * @param list<string>|null $modules
   *   The modules MODULES lists, or NULL for all of them.
   * @param string $name
   *   The file name, without its extension.
   * @param string $code
   *   The code below the class.
   *
   * @return string
   *   The path of the file.
   */
  protected function writeKitchen(string $members, ?array $modules = NULL, string $name = 'kitchen', string $code = ''): string {
    $path = self::$tmp . '/' . $name . '.php';
    $list = implode('', array_map(static fn(string $module): string => sprintf("    '%s',\n", $module), $modules ?? ['base', 'soup', 'bread']));
    file_put_contents($path, "<?php\n\ndeclare(strict_types=1);\n\nnamespace Kitchen;\n\n/**\n * Kitchen.\n */\nabstract class Kitchen {\n\n" . $members . "}\n\n/**\n * Pantry.\n */\nclass Pantry {\n\n  public const array MODULES = [\n" . $list . "  ];\n\n}\n" . $code);

    return $path;
  }

  /**
   * Write a class file with a static API, an instance API and other classes.
   */
  protected function writeMenu(): string {
    $path = self::$tmp . '/menu/Menu.php';

    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0755, TRUE);
    }

    file_put_contents($path, <<<'PHP'
      <?php

      declare(strict_types=1);

      namespace Kitchen;

      /**
       * Menu.
       */
      class Menu {

        /**
         * The modules.
         */
        public const array MODULES = [
          'base',
          'soup',
          'bread',
          'order',
        ];

        /**
         * The methods this build leaves out.
         */
        protected const array MISSING = [];

        public static function __callStatic(string $name, array $arguments): never {
          throw new \BadMethodCallException(self::MISSING[strtolower($name)] ?? $name);
        }

        public static function menu(): string {
          return 'menu';
        }

        /**
         * @prompty-module bread
         */
        public static function slice(): string {
          return 'bread';
        }

        /**
         * @prompty-module bread
         */
        public function crumb(): string {
          return 'crumb';
        }

        /**
         * @prompty-module bread
         */
        protected static function knead(): string {
          return 'dough';
        }

        /**
         * @prompty-module order
         */
        public static function order(): Order {
          return new Order();
        }

        /**
         * @prompty-module soup
         */
        public static function pourSoup(): string {
          return self::ladle();
        }

        /**
         * @prompty-module soup
         */
        public static function ladle(): string {
          return (new Pot())->stir();
        }

      }

      /**
       * Pot.
       *
       * @prompty-module soup
       */
      class Pot {

        public function stir(): string {
          return 'soup';
        }

      }

      /**
       * Order.
       *
       * @prompty-module order
       */
      class Order {

        /**
         * The methods this build leaves out.
         */
        protected const array MISSING = [];

        public function __call(string $name, array $arguments): never {
          throw new \BadMethodCallException(static::MISSING[strtolower($name)] ?? $name);
        }

        /**
         * @prompty-module bread
         */
        public function toast(): static {
          return $this;
        }

        /**
         * @prompty-module soup
         */
        public function soup(): static {
          return $this;
        }

      }

      /**
       * Whisk.
       */
      class Whisk {

        /**
         * @prompty-module bread
         */
        public static function dough(): string {
          return 'dough';
        }

      }

      PHP);

    return $path;
  }

  /**
   * Reduce a class file to some modules, with its comments.
   *
   * @param string $path
   *   The class file.
   * @param list<string> $modules
   *   The modules to keep.
   *
   * @return string
   *   The content of the reduced file.
   */
  protected function reduce(string $path, array $modules): string {
    $this->processRun('php', ['-r', 'define("EMBED_LIBRARY", TRUE); require $argv[1]; echo embed_source_select(file_get_contents($argv[2]), NULL, [], [], explode(",", $argv[3]))["source"];', self::$root . '/build/embed.php', $path, implode(',', $modules)]);
    $this->assertProcessSuccessful();

    return $this->processGet()->getOutput();
  }

  /**
   * Read the MISSING constant of a class.
   *
   * @return array<string, string>
   *   The module of each method, keyed by the method name.
   */
  protected function readMissing(string $content, string $class): array {
    if (preg_match('/class ' . $class . ' \{.*?const array MISSING = \[(.*?)\];/s', $content, $match) !== 1) {
      $this->fail(sprintf('%s has no MISSING constant.', $class));
    }

    preg_match_all("/'(\w+)' => '([\w-]+)',/", $match[1], $entries);

    return array_combine($entries[1], $entries[2]);
  }

}
