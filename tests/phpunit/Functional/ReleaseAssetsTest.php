<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use AlexSkrypnyk\Prompty\Prompty;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the scripts that build and check the release assets.
 */
#[CoversNothing]
#[Group('functional')]
final class ReleaseAssetsTest extends EmbedTestCase {

  protected const array ASSETS = [
    'Prompty.compact.payload',
    'Prompty.compact.php',
    'Prompty.min.payload',
    'Prompty.min.php',
    'Prompty.output.compact.payload',
    'Prompty.output.compact.php',
    'Prompty.output.min.payload',
    'Prompty.output.min.php',
    'Prompty.output.php',
    'Prompty.php',
    'Prompty.slim.compact.payload',
    'Prompty.slim.compact.php',
    'Prompty.slim.min.payload',
    'Prompty.slim.min.php',
    'Prompty.slim.php',
    'PromptyTestTrait.php',
    'embed.php',
    'starter.php',
  ];

  /**
   * The content of each file of the first build, keyed by file name.
   *
   * @var array<string, string>
   */
  protected static array $built = [];

  /**
   * Path to the directory the assets are built into.
   */
  protected string $releaseDir;

  protected function setUp(): void {
    parent::setUp();

    $this->releaseDir = self::$tmp . '/release';
  }

  public function testBuildPassesCheck(): void {
    $this->buildRelease();

    $this->assertEqualsCanonicalizing([...self::ASSETS, 'SHA256SUMS'], $this->listRelease());
    $this->assertSame($this->hashAssets(), $this->readFile($this->releaseDir . '/SHA256SUMS'));

    foreach (glob($this->releaseDir . '/Prompty.*') ?: [] as $path) {
      $this->assertStringNotContainsString("VERSION = '__", $this->readFile($path), basename($path) . ' has the version imprinted.');
      $this->assertStringContainsString('// Bundle: Prompty 1.2.3, ', $this->readFile($path), basename($path) . ' names its build.');
      $this->assertHoldsFileHeaderOnce($this->readFile($path), basename($path));
    }

    // The signature and the attestation bundle join the assets later.
    file_put_contents($this->releaseDir . '/SHA256SUMS.asc', 'signature');
    file_put_contents($this->releaseDir . '/Prompty.intoto.jsonl', '{}');
    $before = $this->listRelease();

    $this->processRun('php', [self::$root . '/scripts/check-release.php', $this->releaseDir], [], [], 120, 120);

    $this->assertProcessSuccessful();
    $this->assertSame($before, $this->listRelease());
    $output = $this->processGet()->getOutput();

    foreach (['full', 'slim', 'output', 'custom', 'Prompty.slim.php', 'Prompty.output.php'] as $set) {
      foreach (['min', 'compact'] as $mode) {
        $this->assertStringContainsString(sprintf('The %s %s embed verifies against SHA256SUMS, and a changed copy does not.', $set, $mode), $output);
      }
    }
  }

  /**
   * Tests the class file of each edition, loaded with require.
   */
  #[DataProvider('dataProviderClassFile')]
  public function testClassFile(string $edition, string $expected): void {
    $this->buildRelease();

    foreach (['', '.min', '.compact'] as $mode) {
      $path = sprintf('%s/Prompty%s%s.php', $this->releaseDir, $edition, $mode);
      $this->processRun('php', ['-r', 'require $argv[1]; echo implode(",", ' . Prompty::class . '::MODULES), " ", ' . Prompty::class . '::version();', $path]);
      $this->assertProcessSuccessful();
      $this->assertSame($expected . ' 1.2.3', $this->processGet()->getOutput());
    }
  }

  public static function dataProviderClassFile(): \Iterator {
    yield 'full' => ['', 'base,input,text,textarea,password,number,select,multiselect,suggest,path,confirm,pause,flow,tasks,table-box'];

    yield 'slim' => ['.slim', 'base,input,text,select,multiselect,confirm,flow'];

    yield 'output' => ['.output', 'base,tasks,table-box'];
  }

  /**
   * Tests that a release that differs from the list of assets is rejected.
   *
   * @param string $file
   *   The file to change.
   * @param string|null $append
   *   The text to append to the file, or NULL to remove it.
   * @param bool $should_update_sums
   *   Whether to write SHA256SUMS again after the change.
   * @param string $expected
   *   Text the error holds.
   */
  #[DataProvider('dataProviderCheckRejects')]
  public function testCheckRejects(string $file, ?string $append, bool $should_update_sums, string $expected): void {
    $this->buildRelease();
    $path = $this->releaseDir . '/' . $file;

    if ($append === NULL) {
      unlink($path);
    }
    else {
      file_put_contents($path, $append, FILE_APPEND);
    }

    if ($should_update_sums) {
      file_put_contents($this->releaseDir . '/SHA256SUMS', $this->hashAssets());
    }

    $this->processRun('php', [self::$root . '/scripts/check-release.php', $this->releaseDir]);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains($expected);
  }

  public static function dataProviderCheckRejects(): \Iterator {
    yield 'no checksums' => ['SHA256SUMS', NULL, FALSE, 'SHA256SUMS is missing from'];

    yield 'asset not in the directory' => ['Prompty.slim.php', NULL, FALSE, 'Prompty.slim.php is missing from "'];

    yield 'file that is not an asset' => ['Prompty.soup.php', '<?php', FALSE, 'Prompty.soup.php is in "'];

    yield 'checksum of a file that is not an asset' => ['SHA256SUMS', "0000000000000000000000000000000000000000000000000000000000000000  Prompty.soup.php\n", FALSE, 'Prompty.soup.php is in SHA256SUMS, and scripts/lib/release.php does not list it.'];

    yield 'changed class file' => ['Prompty.output.php', "\n", TRUE, 'Prompty.output.php is not what embed.php writes from Prompty.php.'];

    yield 'changed minified class file' => ['Prompty.slim.min.php', "\n", TRUE, 'Prompty.slim.min.php is not what embed.php writes from Prompty.php.'];

    yield 'changed payload' => ['Prompty.output.compact.payload', "\n", TRUE, 'Prompty.output.compact.payload is not what embed.php writes from Prompty.php.'];
  }

  public function testCheckRejectsAssetWithoutChecksum(): void {
    $this->buildRelease();
    $sums = $this->releaseDir . '/SHA256SUMS';
    file_put_contents($sums, (string) preg_replace('/^.*  Prompty\.slim\.min\.payload\n/m', '', $this->readFile($sums)));

    $this->processRun('php', [self::$root . '/scripts/check-release.php', $this->releaseDir]);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Prompty.slim.min.payload is missing from SHA256SUMS.');
  }

  public function testBuildRejectsDirectoryWithFiles(): void {
    mkdir($this->releaseDir);
    file_put_contents($this->releaseDir . '/.notes', '');

    $this->processRun('php', [self::$root . '/scripts/build-release.php', $this->releaseDir]);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('is not empty, and every file in it would be released.');
    $this->assertSame(['.notes'], $this->listRelease());
  }

  public function testBuildRejectsTooManyArguments(): void {
    $this->processRun('php', [self::$root . '/scripts/build-release.php', $this->releaseDir, 'Prompty.php', 'extra']);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Usage: php scripts/build-release.php');
  }

  /**
   * Tests that the documents that list the assets name each one.
   */
  #[DataProvider('dataProviderDocumentNamesAssets')]
  public function testDocumentNamesAssets(string $document): void {
    preg_match_all('/`([\w.]+)`/', $this->readFile(self::$root . '/' . $document), $names);

    $this->assertSame([], array_values(array_diff(self::ASSETS, $names[1])));
  }

  public static function dataProviderDocumentNamesAssets(): \Iterator {
    yield 'release guide' => ['RELEASING.md'];

    yield 'release notes' => ['.github/release-drafter.yml'];

    yield 'installation page' => ['docs/installation.md'];
  }

  /**
   * Tests that the release notes escape what Markdown acts on in a title.
   */
  public function testReleaseNotesEscapeTitles(): void {
    $config = $this->readFile(self::$root . '/.github/release-drafter.yml');

    $this->assertSame(1, preg_match("/^change-title-escapes: '([^']+)'/m", $config, $matches));
    $this->assertEqualsCanonicalizing(str_split('\<*_&@`[]:.'), str_split($matches[1] ?? ''));
  }

  /**
   * Build the assets, or write the ones an earlier test built.
   */
  protected function buildRelease(): void {
    if (self::$built !== []) {
      mkdir($this->releaseDir);

      foreach (self::$built as $file => $content) {
        file_put_contents($this->releaseDir . '/' . $file, $content);
      }

      return;
    }

    $this->processRun('php', [self::$root . '/scripts/build-release.php', $this->releaseDir, $this->buildSource('source', '--version=1.2.3')]);
    $this->assertProcessSuccessful();

    foreach ($this->listRelease() as $file) {
      self::$built[$file] = $this->readFile($this->releaseDir . '/' . $file);
    }
  }

  /**
   * List the files in the release directory.
   *
   * @return list<string>
   *   The file names, sorted.
   */
  protected function listRelease(): array {
    return array_values(array_diff(scandir($this->releaseDir) ?: [], ['.', '..']));
  }

  protected function hashAssets(): string {
    $sums = '';

    foreach (self::ASSETS as $asset) {
      $sums .= hash_file('sha256', $this->releaseDir . '/' . $asset) . '  ' . $asset . "\n";
    }

    return $sums;
  }

}
