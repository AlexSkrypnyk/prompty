<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for .util/build.php.
 */
#[CoversNothing]
#[Group('functional')]
final class BuildScriptTest extends FunctionalTestCase {

  /**
   * Path to a copy of src/ that a test can change.
   */
  protected string $sourceDir;

  /**
   * Path the build writes to.
   */
  protected string $output;

  protected function setUp(): void {
    parent::setUp();

    $this->sourceDir = self::$tmp . '/src';
    $this->output = self::$tmp . '/Prompty.php';
    mkdir($this->sourceDir);

    foreach (glob(self::$root . '/src/*.php') ?: [] as $path) {
      copy($path, $this->sourceDir . '/' . basename($path));
    }
  }

  public function testBuildIsRepeatable(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
    $first = file_get_contents($this->output);

    unlink($this->output);
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    $this->assertIsString($first);
    $this->assertStringEqualsFile($this->output, $first);
    $this->assertFileEquals(self::$root . '/Prompty.php', $this->output);
  }

  public function testBuildJoinsDeclarationsUnderOnePreamble(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    $content = (string) file_get_contents($this->output);
    $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n/**\n * 🧙Prompty - ", $content);
    $this->assertStringEndsWith("\n}\n", $content);
    $this->assertSame(1, substr_count($content, 'declare(strict_types=1);'));
    $this->assertSame(1, preg_match_all('/^namespace /m', $content));

    preg_match_all('/^(?:abstract )?(?:class|interface|trait) (\w+)/m', $content, $declarations);
    $this->assertSame(['Prompty', 'PromptyStepInterface', 'PromptyFlow', 'PromptyBase', 'PromptyFlowBase'], array_slice($declarations[1], 0, 5));
    $this->assertEqualsCanonicalizing(array_map(static fn(string $path): string => basename($path, '.php'), glob(self::$root . '/src/*.php') ?: []), $declarations[1]);
  }

  public function testBuildReadsDirectoryNamedLikeGlobPattern(): void {
    $source_dir = self::$tmp . '/src[1]';
    rename($this->sourceDir, $source_dir);
    file_put_contents($source_dir . '/.hidden', '');

    $this->runBuild($source_dir, $this->output);

    $this->assertProcessSuccessful();
    $this->assertFileEquals(self::$root . '/Prompty.php', $this->output);
  }

  public function testCheckPassesFreshBuildAndFailsStaleOne(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->runBuild('--check', $this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    $built = (string) file_get_contents($this->output);
    file_put_contents($this->sourceDir . '/PromptyFlow.php', "// Changed.\n", FILE_APPEND);

    $this->runBuild('--check', $this->sourceDir, $this->output);
    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('does not match a fresh build');
    $this->assertStringEqualsFile($this->output, $built);

    $this->runBuild($this->sourceDir, $this->output);
    $this->runBuild('--check', $this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
  }

  public function testCheckFailsWithoutOutputFile(): void {
    $this->runBuild('--check', $this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('does not match a fresh build');
    $this->assertFileDoesNotExist($this->output);
  }

  public function testCheckPassesCommittedFile(): void {
    $this->runBuild('--check');

    $this->assertProcessSuccessful();
  }

  /**
   * Tests that a source directory the build cannot assemble is rejected.
   *
   * @param string $file
   *   The source file to write.
   * @param string|null $content
   *   The content to write, or NULL to remove the file.
   * @param string $expected
   *   Text the error holds.
   */
  #[DataProvider('dataProviderBuildRejectsSources')]
  public function testBuildRejectsSources(string $file, ?string $content, string $expected): void {
    $path = $this->sourceDir . '/' . $file;

    if ($content === NULL) {
      unlink($path);
    }
    else {
      file_put_contents($path, $content);
    }

    $this->runBuild($this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains($expected);
    $this->assertFileDoesNotExist($this->output);
  }

  public static function dataProviderBuildRejectsSources(): \Iterator {
    yield 'missing file' => ['PromptyFlow.php', NULL, 'has no PromptyFlow.php'];

    yield 'missing trait' => ['PromptyTableBoxTrait.php', NULL, 'has no PromptyTableBoxTrait.php'];

    yield 'composed class without its traits' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase {\n\n  use PromptyExtraTrait;\n\n}\n", 'Prompty.php does not use exactly the traits'];

    yield 'composed class without a use statement' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase {\n\n}\n", 'needs 1 block of use statements, and has 0'];

    yield 'unlisted file' => ['PromptyExtra.php', "<?php\n", 'holds PromptyExtra.php'];

    yield 'no strict types' => ['PromptyFlow.php', "<?php\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];

    yield 'other namespace' => ['PromptyFlow.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Other;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];
  }

  /**
   * Tests that arguments the script does not take print its usage.
   *
   * @param list<string> $args
   *   The arguments.
   */
  #[DataProvider('dataProviderBuildRejectsArguments')]
  public function testBuildRejectsArguments(array $args): void {
    $this->runBuild(...$args);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Usage: php .util/build.php');
  }

  public static function dataProviderBuildRejectsArguments(): \Iterator {
    yield 'source without output' => [['src']];

    yield 'unknown option' => [['--unknown', 'Prompty.php']];

    yield 'too many paths' => [['src', 'Prompty.php', 'extra']];
  }

  protected function runBuild(string ...$args): void {
    $this->processRun('php', [self::$root . '/.util/build.php', ...$args]);
  }

}
