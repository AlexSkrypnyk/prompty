<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the files of the Composer package.
 *
 * Composer dist installs and source archives come from 'git archive', which
 * reads the export-ignore attributes.
 */
#[CoversNothing]
#[Group('functional')]
final class PackageTest extends FunctionalTestCase {

  /**
   * The files of the package outside src/.
   */
  protected const array ROOT_FILES = [
    'LICENSE',
    'Prompty.php',
    'PromptyTestTrait.php',
    'README.md',
    'composer.json',
    'embed.php',
  ];

  public function testArchiveHoldsOnlyPackageFiles(): void {
    $this->processRun('git', ['-C', self::$root, 'ls-tree', '-r', '--name-only', 'HEAD', 'src']);
    $this->assertProcessSuccessful();
    $sources = array_values(array_filter(explode("\n", $this->processGet()->getOutput())));
    $this->assertContains('src/Core/PromptyRuntime.php', $sources);

    $this->assertEqualsCanonicalizing([...self::ROOT_FILES, ...$sources], $this->listFiles($this->extractPackage()));
  }

  public function testInstalledPackageAutoloads(): void {
    $package_dir = $this->extractPackage();
    $project_dir = self::$tmp . '/project';
    mkdir($project_dir);
    file_put_contents($project_dir . '/composer.json', json_encode([
      'repositories' => [
        ['type' => 'path', 'url' => $package_dir, 'options' => ['symlink' => FALSE, 'versions' => ['alexskrypnyk/prompty' => '2.0.0']]],
        ['packagist.org' => FALSE],
      ],
      'require' => ['alexskrypnyk/prompty' => '2.0.0'],
    ], JSON_THROW_ON_ERROR));

    $this->processRun('composer', ['install', '--working-dir=' . $project_dir, '--no-interaction', '--no-plugins'], [], [], 120, 120);
    $this->assertProcessSuccessful();

    $script = $project_dir . '/load.php';
    file_put_contents($script, <<<'PHP'
<?php
require __DIR__ . '/vendor/autoload.php';

$names = [];

foreach (require __DIR__ . '/vendor/composer/autoload_classmap.php' as $name => $path) {
  if (!str_starts_with($name, 'AlexSkrypnyk\\Prompty\\')) {
    continue;
  }

  if (!class_exists($name) && !interface_exists($name) && !trait_exists($name)) {
    throw new \RuntimeException($name . ' did not load.');
  }

  $names[] = substr($name, strlen('AlexSkrypnyk\\Prompty\\'));
}

echo implode("\n", $names);
PHP);

    $this->processRun('php', [$script]);
    $this->assertProcessSuccessful();

    $expected = array_map(static fn(string $path): string => basename($path, '.php'), $this->listFiles($package_dir . '/src'));
    $this->assertEqualsCanonicalizing([...$expected, 'Prompty', 'PromptyTestTrait', 'PromptyValidationException'], explode("\n", $this->processGet()->getOutput()));
  }

  /**
   * Tests that a constraint on the major version installs the main branch.
   */
  public function testBranchAliasInstallsMain(): void {
    $package_dir = $this->extractPackage();
    $git = ['-C', $package_dir, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false'];

    foreach ([['init', '--initial-branch=main'], ['add', '--all'], ['commit', '--message=Package']] as $arguments) {
      $this->processRun('git', [...$git, ...$arguments]);
      $this->assertProcessSuccessful();
    }

    $project_dir = self::$tmp . '/project';
    mkdir($project_dir);
    file_put_contents($project_dir . '/composer.json', json_encode([
      'repositories' => [
        ['type' => 'git', 'url' => $package_dir],
        ['packagist.org' => FALSE],
      ],
      'require' => ['alexskrypnyk/prompty' => '^2.0@dev'],
    ], JSON_THROW_ON_ERROR));

    $env = ['COMPOSER_CACHE_DIR' => self::$tmp . '/composer-cache'];
    $this->processRun('composer', ['install', '--working-dir=' . $project_dir, '--no-interaction', '--no-plugins'], [], $env, 120, 120);
    $this->assertProcessSuccessful();

    $lock = json_decode((string) file_get_contents($project_dir . '/composer.lock'), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertIsArray($lock);
    $this->assertIsArray($lock['packages']);
    $this->assertCount(1, $lock['packages']);
    $this->assertIsArray($lock['packages'][0]);
    $this->assertSame('dev-main', $lock['packages'][0]['version']);
    $this->assertSame(['branch-alias' => ['dev-main' => '2.x-dev']], $lock['packages'][0]['extra']);
    $this->assertFileExists($project_dir . '/vendor/alexskrypnyk/prompty/Prompty.php');
  }

  /**
   * Tests that the embedder of the package rejects the class file beside it.
   */
  public function testPackagedEmbedderRejectsSourceClass(): void {
    $package_dir = $this->extractPackage();
    $target = self::$tmp . '/starter.php';
    copy(self::$root . '/starter.php', $target);

    $this->processRun('php', [$package_dir . '/embed.php', $target]);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Prompty.php holds only 1 class of the library. Download Prompty.php from a release');
    $this->assertFileEquals(self::$root . '/starter.php', $target);
  }

  /**
   * Extract the archive that a dist install downloads.
   *
   * @return string
   *   Path to the extracted package.
   */
  protected function extractPackage(): string {
    $archive = self::$tmp . '/package.tar';
    $package_dir = self::$tmp . '/package';

    // The files come from HEAD. The attributes come from the working tree, so
    // an edit of .gitattributes is tested before it is committed.
    $this->processRun('git', ['-C', self::$root, 'archive', '--worktree-attributes', '--format=tar', '--output=' . $archive, 'HEAD']);
    $this->assertProcessSuccessful();

    (new \PharData($archive))->extractTo($package_dir);

    return $package_dir;
  }

  /**
   * List the files in a directory, relative to it.
   *
   * @return list<string>
   *   The paths, with '/' between folders.
   */
  protected function listFiles(string $dir): array {
    $paths = [];

    /** @var \SplFileInfo $file */
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
      $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
    }

    return $paths;
  }

}
