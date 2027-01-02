<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use AlexSkrypnyk\Prompty\Prompty;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for embed.php.
 */
#[CoversNothing]
#[Group('functional')]
final class EmbedScriptTest extends EmbedTestCase {

  protected function createRectorConfig(): string {
    $config_path = self::$tmp . '/rector.php';
    copy(self::$root . '/rector.php', $config_path);

    return $config_path;
  }

  protected function assertRectorClean(string $target): void {
    $rector_config = $this->createRectorConfig();
    $this->processRun('php', [self::$root . '/vendor/bin/rector', 'process', '--dry-run', '--config=' . $rector_config, $target]);
    $this->assertProcessSuccessful('Rector would make further changes');
  }

  protected function embedAndReturnTarget(bool $is_compact): string {
    $target = $this->prepareTarget();
    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', $target]));

    return $target;
  }

  protected function writeAndRead(bool $is_compact, string $flag, string $path): string {
    $this->runEmbed(...$this->withMode($is_compact, [$flag, $path]));

    return $this->readFile($path);
  }

  public function testEmbed(): void {
    $target = $this->prepareTarget();

    $this->runEmbed($target);

    $this->assertPhpLintPasses($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);

    $this->assertStringContainsString('// @embed-start', $content);
    $this->assertStringContainsString('// @embed-end', $content);

    // Class header docblock preserved.
    $this->assertStringContainsString('Zero-dependency interactive CLI prompt library', $content);
    $this->assertStringContainsString('@license MIT', $content);

    // Other Prompty.php docblocks stripped.
    $this->assertStringNotContainsString('Singleton instance', $content);
    $this->assertStringNotContainsString('Stored TTY settings', $content);

    $this->assertStringNotContainsString('require_once', $content);

    $this->assertStringNotContainsString('use ' . Prompty::class, $content);

    // Every declaration is on 1 line.
    $this->assertMatchesRegularExpression('/^(final class Prompty \{.+\})$/m', $content);

    $this->assertStringContainsString('\033[', $content);

    $this->assertDoesNotMatchRegularExpression('/^namespace\s+AlexSkrypnyk\\\\Prompty\s*;/m', $content);

    $this->assertMatchesRegularExpression('/\/\/ @phpstan-ignore-next-line\nfinal class Prompty/', $content);

    $this->assertStarterFlowWorks($target);
  }

  public function testEmbedCompact(): void {
    $target = $this->prepareTarget();

    $this->runEmbed('--compact', $target);

    $this->assertPhpLintPasses($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);

    $this->assertStringContainsString('\033[', $content);

    $this->assertStringContainsString('function flow', $content);
    $this->assertStringContainsString('function text', $content);
    $this->assertStringContainsString('function select', $content);
    $this->assertStringContainsString('function confirm', $content);
    $this->assertStringContainsString('function configure', $content);

    $this->assertStringNotContainsString('symbolsUnicode', $content);
    $this->assertStringNotContainsString('renderMarkedLabel', $content);
    $this->assertStringNotContainsString('wrapWithin', $content);

    $normal_target = self::$tmp . '/normal.php';
    copy(self::$root . '/starter.php', $normal_target);
    $this->runEmbed($normal_target);
    $this->assertLessThan(filesize($normal_target), filesize($target));

    $this->assertStarterFlowWorks($target);
  }

  public function testEmbedWithOutputArgument(): void {
    $source = $this->prepareTarget();
    $output_path = self::$tmp . '/output.php';

    $this->runEmbed($source, $output_path);

    $source_content = file_get_contents($source);
    $this->assertIsString($source_content);
    $this->assertStringContainsString('require_once', $source_content);

    $this->assertFileExists($output_path);
    $output_content = file_get_contents($output_path);
    $this->assertIsString($output_content);
    $this->assertStringNotContainsString('require_once', $output_content);
    $this->assertStringContainsString('// @embed-start', $output_content);
    $this->assertStringContainsString('class Prompty', $output_content);

    $this->assertPhpLintPasses($output_path);
  }

  public function testReEmbed(): void {
    $target = $this->prepareTarget();

    $this->runEmbed($target);
    $first_content = file_get_contents($target);
    $this->assertIsString($first_content);
    $this->assertStringContainsString('class Prompty', $first_content);
    $this->assertStringNotContainsString('require_once', $first_content);

    $this->assertStarterFlowWorks($target);

    // Simulate a user editing the script outside the embedded block.
    $modified = str_replace("intro: 'Compose an order'", "intro: 'Compose an ORDER'", $first_content);
    $this->assertNotSame($first_content, $modified);
    file_put_contents($target, $modified);

    $this->runEmbed($target);
    $re_embedded = file_get_contents($target);
    $this->assertIsString($re_embedded);

    $this->assertPhpLintPasses($target);

    $this->assertStringContainsString("intro: 'Compose an ORDER'", $re_embedded);

    $this->assertStringContainsString('// @embed-start', $re_embedded);
    $this->assertStringContainsString('// @embed-end', $re_embedded);

    $this->assertStringContainsString('class Prompty', $re_embedded);
    $this->assertStringNotContainsString('require_once', $re_embedded);

    $this->assertSame(1, substr_count($re_embedded, "if (!getenv('SHOULD_PROCEED'))"), 'Kill switch should appear exactly once after re-embed.');
  }

  #[DataProvider('dataProviderReEmbedWithoutKillswitch')]
  public function testReEmbedWithoutKillswitch(bool $is_marker_bare): void {
    $target = self::$tmp . '/target.no-killswitch.php';
    $source = "<?php\n// @embed-start\nrequire_once '" . self::$root . "/dist/Prompty.php';\nuse AlexSkrypnyk\\Prompty\\Prompty;\n// @embed-end\n\n\n\necho 'VERSION:' . Prompty::version() . PHP_EOL;\n";
    file_put_contents($target, $source);

    $this->runEmbed('--no-killswitch', $target);

    if ($is_marker_bare) {
      file_put_contents($target, preg_replace('/^\/\/ @embed-start[^\n]*/m', '// @embed-start', $this->readFile($target)));
    }

    $output = $this->runEmbedWithOutput($target);
    $re_embedded = $this->readFile($target);

    $this->assertStringNotContainsString("if (!getenv('SHOULD_PROCEED'))", $re_embedded);
    $this->assertStringNotContainsString('Added a kill switch', $output);
    $this->assertSame($this->cutRegion($source), $this->cutRegion($re_embedded), 'Embedding changed the script outside the embed region.');
    $this->assertStringContainsString('VERSION:', $this->runScriptWithoutInput($target));
  }

  public static function dataProviderReEmbedWithoutKillswitch(): \Iterator {
    yield 'marker with a hash' => [FALSE];

    yield 'bare marker' => [TRUE];
  }

  public function testStdout(): void {
    $output_path = $this->generateMinified();

    $this->assertPhpLintPasses($output_path);

    $content = file_get_contents($output_path);
    $this->assertIsString($content);

    $this->assertStringContainsString('<?php', $content);
    $this->assertStringContainsString('declare(strict_types=1)', $content);
    $this->assertStringContainsString('namespace AlexSkrypnyk\Prompty', $content);
    $this->assertStringContainsString('class Prompty', $content);

    $this->assertStringContainsString('Zero-dependency interactive CLI prompt library', $content);
    $this->assertStringContainsString('\033[', $content);

    $this->assertLessThan(filesize(self::$root . '/dist/Prompty.php'), filesize($output_path));
  }

  public function testStdoutCompact(): void {
    $min_path = $this->generateMinified();
    $compact_path = $this->generateCompacted();

    $this->assertPhpLintPasses($compact_path);

    $this->assertLessThan(filesize($min_path), filesize($compact_path));

    $content = file_get_contents($compact_path);
    $this->assertIsString($content);
    $this->assertStringContainsString('function flow', $content);
    $this->assertStringContainsString('function text', $content);

    $this->assertStringNotContainsString('symbolsUnicode', $content);
    $this->assertStringNotContainsString('renderMarkedLabel', $content);
  }

  #[DataProvider('dataProviderPayloadFile')]
  public function testPayloadFile(bool $is_compact): void {
    $target = $this->prepareTarget();
    $payload_file = self::$tmp . '/Prompty.' . ($is_compact ? 'compact' : 'min') . '.payload';

    $output = $this->runEmbedWithOutput(...$this->withMode($is_compact, ['--no-verify', $target]));

    $this->assertStringContainsString('Wrote the embeddable Prompty to ' . $payload_file, $output);
    $this->assertFileExists($payload_file);
    $this->assertSame($this->readRegion($target), $this->readFile($payload_file));
    $this->assertSame(hash_file('sha256', $payload_file), $this->readMarker($target)['sha256']);
  }

  public static function dataProviderPayloadFile(): \Iterator {
    yield from self::modes();
  }

  public function testPayloadFileBesideOutputScript(): void {
    $input = $this->prepareTarget('in/starter.php');
    $output_path = self::$tmp . '/out/starter.php';
    mkdir(dirname($output_path));

    $this->runEmbed('--no-verify', $input, $output_path);

    $this->assertFileExists(self::$tmp . '/out/Prompty.min.payload');
    $this->assertFileDoesNotExist(self::$tmp . '/in/Prompty.min.payload');
  }

  public function testNoPayloadFile(): void {
    $target = $this->prepareTarget();

    $output = $this->runEmbedWithOutput('--no-verify', '--no-payload-file', $target);

    $this->assertFileDoesNotExist(self::$tmp . '/Prompty.min.payload');
    $this->assertStringNotContainsString('Wrote the embeddable', $output);
    $this->assertStatsRow($output, 'Prompty embeddable', $this->readRegion($target), $this->payloadNote($this->readRegion($target), $this->readFile(self::$root . '/dist/Prompty.php')) . ' (not written to a file)');
  }

  #[DataProvider('dataProviderStats')]
  public function testStats(bool $is_compact): void {
    $target = $this->prepareTarget();
    $before = $this->readFile($target);
    $source = $this->readFile(self::$root . '/dist/Prompty.php');
    $payload_file = self::$tmp . '/Prompty.' . ($is_compact ? 'compact' : 'min') . '.payload';

    $output = $this->runEmbedWithOutput(...$this->withMode($is_compact, ['--no-verify', $target]));

    $after = $this->readFile($target);
    $payload = $this->readFile($payload_file);

    $this->assertStringContainsString(PHP_EOL . 'Sizes:' . PHP_EOL, $output);
    $this->assertStatsRow($output, 'Target script before', $before, $target);
    $this->assertStatsRow($output, 'Prompty source', $source, self::$root . DIRECTORY_SEPARATOR . 'dist/Prompty.php');
    $this->assertStatsRow($output, 'Prompty embeddable', $payload, $payload_file . ' ' . $this->payloadNote($payload, $source));
    $this->assertStatsRow($output, 'Target script after', $after, $target . ' (+' . number_format(strlen($after) - strlen($before)) . ' bytes)');
  }

  public static function dataProviderStats(): \Iterator {
    yield from self::modes();
  }

  public function testStatsAfterReEmbedShrinks(): void {
    $target = $this->prepareTarget();
    $this->runEmbed('--no-verify', $target);
    $before = $this->readFile($target);

    $output = $this->runEmbedWithOutput('--no-verify', '--compact', $target);

    $after = $this->readFile($target);
    $this->assertLessThan(strlen($before), strlen($after));
    $this->assertStatsRow($output, 'Target script after', $after, $target . ' (-' . number_format(strlen($before) - strlen($after)) . ' bytes)');
  }

  #[DataProvider('dataProviderStatsWithoutTarget')]
  public function testStatsWithoutTarget(string $flag, string $label): void {
    $path = self::$tmp . '/Prompty.out';
    $source = $this->readFile(self::$root . '/dist/Prompty.php');

    $output = $this->runEmbedWithOutput($flag, $path);

    $written = $this->readFile($path);
    $this->assertStatsRow($output, 'Prompty source', $source, self::$root . DIRECTORY_SEPARATOR . 'dist/Prompty.php');
    $this->assertStatsRow($output, $label, $written, $path . ($flag === '--payload' ? ' ' . $this->payloadNote($written, $source) : ''));
    $this->assertStringNotContainsString('Target script', $output);
  }

  public static function dataProviderStatsWithoutTarget(): \Iterator {
    yield '--payload' => ['--payload', 'Prompty embeddable'];

    yield '--stdout' => ['--stdout', 'Prompty standalone'];
  }

  /**
   * Tests that an embed and a re-embed hold the file header once.
   */
  #[DataProvider('dataProviderEmbedHoldsFileHeader')]
  public function testEmbedHoldsFileHeader(bool $is_compact): void {
    $target = $this->embedAndReturnTarget($is_compact);
    $this->assertHoldsFileHeaderOnce($this->readFile($target));

    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--edition=slim', $target]));
    $this->assertHoldsFileHeaderOnce($this->readFile($target));
  }

  public static function dataProviderEmbedHoldsFileHeader(): \Iterator {
    yield from self::modes();
  }

  #[DataProvider('dataProviderNoToolTags')]
  public function testNoToolTags(bool $is_compact, string $kind): void {
    $path = self::$tmp . '/Prompty.out';

    $content = match ($kind) {
      'embed' => $this->readRegion($this->embedAndReturnTarget($is_compact)),
      default => $this->writeAndRead($is_compact, $kind, $path),
    };

    $this->assertStringContainsString(" * Copyright (c) 2026 Alex Skrypnyk\n * https://github.com/AlexSkrypnyk/prompty\n", $content);
    $this->assertDoesNotMatchRegularExpression('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/', $content);
    $this->assertStringContainsString('@license MIT', $content);
    $this->assertStringContainsString(" * used as a part of other files.\n */\n// @phpstan-ignore-next-line\nfinal class Prompty", $content);
    $this->assertStringNotContainsString('PromptyFlowOptions', $content);
    $this->assertDoesNotMatchRegularExpression('/@(?:phpstan|psalm|phan)-/', str_replace('// @phpstan-ignore-next-line', '', $content));
  }

  public static function dataProviderNoToolTags(): \Iterator {
    foreach (['minified' => FALSE, 'compacted' => TRUE] as $mode => $is_compact) {
      foreach (['embed', '--stdout', '--payload'] as $kind) {
        yield $mode . ', ' . $kind => [$is_compact, $kind];
      }
    }
  }

  public function testEmbedIsRectorClean(): void {
    $target = $this->prepareTarget();

    $embed_output = $this->runEmbedWithOutput($target);
    $this->assertStringNotContainsString('Rector', $embed_output);
    $this->assertStringContainsString('class Prompty', $this->readFile($target));

    $this->assertRectorClean($target);
  }

  public function testStdoutIsRectorClean(): void {
    $output_path = $this->generateMinified();

    $this->assertRectorClean($output_path);
  }

  public function testEmbedKillswitchInjected(): void {
    $target = $this->prepareTargetWithoutKillswitch();

    $this->runEmbed($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);

    $this->assertStringContainsString("if (!getenv('SHOULD_PROCEED'))", $content);

    $embed_end_pos = strpos($content, '@embed-end');
    $killswitch_pos = strpos($content, "if (!getenv('SHOULD_PROCEED'))");
    $this->assertNotFalse($embed_end_pos);
    $this->assertNotFalse($killswitch_pos);
    $this->assertGreaterThan($embed_end_pos, $killswitch_pos);
  }

  /**
   * Tests that the kill switch goes right below the embedded code.
   *
   * @param string $content
   *   The script, with markers.
   * @param string $expected
   *   The pattern that follows the embedded code.
   */
  #[DataProvider('dataProviderEmbedKillswitchPlacement')]
  public function testEmbedKillswitchPlacement(string $content, string $expected): void {
    $target = self::$tmp . '/script.php';
    file_put_contents($target, $content);

    $this->runEmbed('--no-verify', $target);

    $embedded = $this->readFile($target);
    $this->assertSame(1, substr_count($embedded, "if (!getenv('SHOULD_PROCEED'))"));
    $this->assertMatchesRegularExpression('#^// @embed-end' . $expected . '#m', $embedded);
    $this->assertPhpLintPasses($target);
  }

  public static function dataProviderEmbedKillswitchPlacement(): \Iterator {
    yield 'code right below the markers' => ["<?php\n\n// @embed-start\n// @embed-end\necho 'served';\n", "\n\n// Kill switch[^}]+}\necho 'served';\n\\z"];

    yield 'phpcs comment below the markers' => ["<?php\n\n// @embed-start\n// @embed-end\n// phpcs:enable\n\necho 'served';\n", "\n// phpcs:enable\n\n// Kill switch[^}]+}\n\necho 'served';\n\\z"];

    yield 'phpcs comment that names a rule' => ["<?php\n\n// @embed-start\n// @embed-end\n// phpcs:enable Drupal.Files\n\necho 'served';\n", "\n// phpcs:enable Drupal\\.Files\n\n// Kill switch[^}]+}\n\necho 'served';\n\\z"];

    yield 'phpcs comment above the markers' => ["<?php\n\n// phpcs:enable\necho 'first';\n\n// @embed-start\n// @embed-end\n\necho 'served';\n", "\n\n// Kill switch[^}]+}\n\necho 'served';\n\\z"];

    yield 'windows line endings' => ["<?php\r\n\r\n// @embed-start\r\n// @embed-end\r\n\r\necho 'served';\r\n", "\n\n// Kill switch[^}]+}\n\r\necho 'served';\r\n\\z"];

    yield 'no newline at the end' => ["<?php\n\n// @embed-start\n// @embed-end", "\n// Kill switch[^}]+}\n\\z"];
  }

  #[DataProvider('dataProviderEmbedKillswitchAndVerification')]
  public function testEmbedKillswitchAndVerification(bool $has_killswitch, string $flags, bool $expects_killswitch, bool $expects_verification): void {
    $target = $has_killswitch ? $this->prepareTarget() : $this->prepareTargetWithoutKillswitch();

    $args = $flags === '' ? [] : explode(' ', $flags);
    $args[] = $target;

    $embed_output = $this->runEmbedWithOutput(...$args);

    $content = file_get_contents($target);
    $this->assertIsString($content);

    $this->assertSame($expects_killswitch ? 1 : 0, substr_count($content, "if (!getenv('SHOULD_PROCEED'))"), 'Kill switch count in the embedded file.');
    $this->assertSame($expects_verification, str_contains($embed_output, 'Verifying embedded script'), 'Verification run in the embedder output.');
    $this->assertSame(!$expects_killswitch, str_contains(strtolower($embed_output), 'no kill switch'), 'Missing kill switch warning in the embedder output.');
    $this->assertSame(!$has_killswitch && $expects_killswitch, str_contains($embed_output, 'Added a kill switch'), 'Added kill switch notice in the embedder output.');
  }

  public static function dataProviderEmbedKillswitchAndVerification(): \Iterator {
    yield 'own kill switch' => [TRUE, '', TRUE, TRUE];

    yield 'own kill switch, --no-killswitch' => [TRUE, '--no-killswitch', TRUE, FALSE];

    yield 'own kill switch, --no-verify' => [TRUE, '--no-verify', TRUE, FALSE];

    yield 'own kill switch, both flags' => [TRUE, '--no-killswitch --no-verify', TRUE, FALSE];

    yield 'no kill switch' => [FALSE, '', TRUE, TRUE];

    yield 'no kill switch, --no-killswitch' => [FALSE, '--no-killswitch', FALSE, FALSE];

    yield 'no kill switch, --no-verify' => [FALSE, '--no-verify', TRUE, FALSE];

    yield 'no kill switch, both flags' => [FALSE, '--no-killswitch --no-verify', FALSE, FALSE];
  }

  public function testSourceFlag(): void {
    $target = $this->prepareTarget();
    $alt_source = $this->copyPromptySource();

    $this->runEmbed('--source', $alt_source, $target);

    $this->assertPhpLintPasses($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);

    $this->assertStringContainsString('// @embed-start', $content);
    $this->assertStringContainsString('// @embed-end', $content);
    $this->assertStringContainsString('class Prompty', $content);
    $this->assertStringNotContainsString('require_once', $content);

    $this->assertStarterFlowWorks($target);
  }

  public function testSourceFlagStdout(): void {
    $output_path = self::$tmp . '/Prompty.source.php';
    $alt_source = $this->copyPromptySource();

    $this->runEmbed('--source', $alt_source, '--stdout', $output_path);

    $this->assertPhpLintPasses($output_path);

    $content = file_get_contents($output_path);
    $this->assertIsString($content);
    $this->assertStringContainsString('class Prompty', $content);
    $this->assertStringContainsString('namespace AlexSkrypnyk\Prompty', $content);
  }

  public function testReEmbedWithSourceFlag(): void {
    $target = $this->prepareTarget();

    $this->runEmbed($target);

    $new_version = $this->copyPromptySource();

    $this->runEmbed('--source', $new_version, $target);

    $this->assertPhpLintPasses($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);
    $this->assertStringContainsString('class Prompty', $content);
    $this->assertStringContainsString('// @embed-start', $content);
    $this->assertStringContainsString('// @embed-end', $content);

    $this->assertStarterFlowWorks($target);
  }

  #[DataProvider('dataProviderSourceFlagWithGeneratedInput')]
  public function testSourceFlagWithGeneratedInput(bool $is_compact_source, bool $has_compact_flag): void {
    $target = $this->prepareTarget();
    $source = $is_compact_source ? $this->generateCompacted() : $this->generateMinified();

    $args = ['--source', $source];

    if ($has_compact_flag) {
      $args[] = '--compact';
    }

    $args[] = $target;

    $this->runEmbed(...$args);

    $this->assertPhpLintPasses($target);

    $content = file_get_contents($target);
    $this->assertIsString($content);
    $this->assertStringContainsString('class Prompty', $content);
    $this->assertStringContainsString('// @embed-start', $content);

    $this->assertStarterFlowWorks($target);
  }

  public static function dataProviderSourceFlagWithGeneratedInput(): \Iterator {
    yield 'minified source' => [FALSE, FALSE];

    yield 'compacted source' => [TRUE, FALSE];

    yield 'compacted source, --compact' => [TRUE, TRUE];
  }

  /**
   * Run embed.php with invalid arguments and assert the error output.
   *
   * @param array<int, string> $args
   *   Arguments for embed.php. '<target>', '<target-no-markers>' and
   *   '<target-two-regions>' resolve to prepared scripts, '<tmp>' to the
   *   temporary directory.
   * @param array<int, string> $expected_output
   *   Strings the combined output must contain.
   */
  #[DataProvider('dataProviderEmbedErrors')]
  public function testEmbedErrors(array $args, array $expected_output): void {
    $resolved = [];

    foreach ($args as $arg) {
      $resolved[] = match ($arg) {
        '<target>' => $this->prepareTarget(),
        '<target-no-markers>' => $this->prepareTargetWithoutMarkers(),
        '<target-two-regions>' => $this->prepareTargetWithTwoRegions(),
        '<target-payload-name>' => $this->prepareTarget('Prompty.min.payload'),
        default => str_replace('<tmp>', self::$tmp, $arg),
      };
    }

    $this->processRun('php', array_merge([self::$root . '/dist/embed.php'], $resolved));
    $this->assertProcessFailed();
    $this->assertProcessAnyOutputContains($expected_output);
  }

  public static function dataProviderEmbedErrors(): \Iterator {
    yield 'no arguments' => [[], ['Usage:', '--source', '--compact', '--stdout', '--payload', '--check', '--sums', '--no-killswitch', '--no-verify', '--no-payload-file', 'Embedding:', 'Re-embedding', 'Verifying:', 'Arguments:', 'Options:']];

    yield 'target without markers' => [['<target-no-markers>'], ['marker']];

    yield 'target with 2 embed regions' => [['<target-two-regions>'], ['Found 2 embed regions in target file, expected 1.']];

    yield 'missing target' => [['<tmp>/missing.php'], ['Target script not found']];

    yield 'output path in missing directory' => [['<target>', '<tmp>/no-such-dir/output.php'], ['Could not copy target script to output']];

    yield 'unknown option' => [['--unknown', '<target>'], ['Error: Unknown option --unknown.']];

    yield 'misspelled option after the target' => [['<target>', '--no-kilswitch'], ['Error: Unknown option --no-kilswitch.']];

    yield '--source without a path' => [['--source'], ['--source requires a path']];

    yield '--sums without a path' => [['--check', '<target>', '--sums'], ['--sums requires a path']];

    yield '--sums without --check' => [['--sums', '<tmp>/SHA256SUMS', '<target>'], ['--sums is only used with --check.']];

    yield '--stdout and --payload' => [['--stdout', '--payload', '<tmp>/out.php'], ['Use only 1 of --stdout, --payload and --check.']];

    yield '--payload and --check' => [['--payload', '--check', '<target>'], ['Use only 1 of --stdout, --payload and --check.']];

    yield '--source with missing class' => [['--source', '/nonexistent/Prompty.php', '<target>'], ['Source class not found: /nonexistent/Prompty.php. Download Prompty.php from a release']];

    yield '--no-payload-file and --stdout' => [['--no-payload-file', '--stdout', '<tmp>/out.php'], ['--no-payload-file is only used when embedding into a script.']];

    yield '--no-payload-file and --check' => [['--no-payload-file', '--check', '<target>'], ['--no-payload-file is only used when embedding into a script.']];

    yield 'target named like the payload file' => [['<target-payload-name>'], ['The payload file would overwrite the target script', 'Pass --no-payload-file.']];
  }

  /**
   * Tests that a script that takes the name of an embedded class is rejected.
   *
   * @param string $before
   *   The code above the markers.
   * @param string $after
   *   The code below the markers.
   * @param string $expected
   *   The names in the error.
   */
  #[DataProvider('dataProviderEmbedRejectsClashingNames')]
  public function testEmbedRejectsClashingNames(string $before, string $after, string $expected): void {
    $target = $this->prepareTargetAround($before, $after);
    $content = $this->readFile($target);
    $output = self::$tmp . '/output.php';

    foreach ([[$target], [$target, $output]] as $paths) {
      $this->processRun('php', [self::$root . '/dist/embed.php', ...$paths]);

      $this->assertProcessFailed();
      $this->assertProcessErrorOutputContains('Error: The script outside the markers declares or imports "' . $expected . '", and the embedded code declares the same name.');
      $this->assertStringEqualsFile($target, $content);
      $this->assertFileDoesNotExist($output);
      $this->assertFileDoesNotExist(self::$tmp . '/Prompty.min.payload');
    }
  }

  public static function dataProviderEmbedRejectsClashingNames(): \Iterator {
    yield 'class below the markers' => ['', 'class PromptyConfig {}', 'PromptyConfig'];

    yield 'class above the markers' => ['class PromptyConfig {}', '', 'PromptyConfig'];

    yield 'other case' => ['', 'final class promptyconfig {}', 'PromptyConfig'];

    yield 'interface' => ['', 'interface PromptyText {}', 'PromptyText'];

    yield 'trait' => ['', 'trait PromptyText {}', 'PromptyText'];

    yield 'enum' => ['', 'enum PromptyText {}', 'PromptyText'];

    yield '2 classes' => ['', "class PromptyText {}\nclass PromptyConfig {}", 'PromptyConfig", "PromptyText'];

    yield 'import of Prompty' => ['use ' . Prompty::class . ';', '', 'Prompty'];

    yield 'import below the markers' => ['', 'use Kitchen\PromptyConfig;', 'PromptyConfig'];

    yield 'alias' => ['use Kitchen\Soup as PromptyConfig;', '', 'PromptyConfig'];

    yield 'import in a list' => ['use Kitchen\Soup, Kitchen\PromptyConfig;', '', 'PromptyConfig'];

    yield 'import in a group' => ['use Kitchen\{Soup, Stew as PromptyConfig};', '', 'PromptyConfig'];

    yield 'comment before the name' => ['', 'class /* order */ PromptyConfig {}', 'PromptyConfig'];

    yield 'class after a block with a colon' => ['', "if (strlen('soup') > 3):\n  \$dish = 'soup';\nelse:\n  \$dish = 'stew';\nendif;\nclass PromptyConfig {}", 'PromptyConfig'];

    yield 'class in another block of the namespace' => ["namespace Kitchen;\nclass PromptyConfig {}\nnamespace Kitchen;", '', 'PromptyConfig'];

    yield 'class in the namespace of the markers' => ['namespace Kitchen;', 'class PromptyConfig {}', 'PromptyConfig'];
  }

  /**
   * Tests that a script whose names do not clash is embedded and runs.
   *
   * @param string $before
   *   The code above the markers.
   * @param string $after
   *   The code below the markers.
   */
  #[DataProvider('dataProviderEmbedAcceptsOtherNames')]
  public function testEmbedAcceptsOtherNames(string $before, string $after): void {
    $target = $this->prepareTargetAround($before, $after);

    // The second run embeds over the classes of the first one.
    $this->runEmbed('--no-killswitch', $target);
    $this->runEmbed('--no-killswitch', $target);

    $this->processRun('php', [$target]);
    $this->assertProcessSuccessful();
    $this->assertSame('served', $this->processGet()->getOutput());
  }

  public static function dataProviderEmbedAcceptsOtherNames(): \Iterator {
    yield 'other class' => ['', 'class Config {}'];

    yield 'class in another namespace' => ['namespace Kitchen;', "namespace Pantry;\nclass PromptyConfig {}"];

    yield 'guarded class' => ['', "if (!class_exists('PromptyConfig')) {\n  class PromptyConfig {}\n}"];

    yield 'guarded class, block with a colon' => ['', "if (!class_exists('PromptyConfig')):\n  class PromptyConfig {}\nendif;"];

    yield 'import in another block of the namespace' => ["namespace Kitchen;\nuse Pantry\PromptyConfig;\nnamespace Kitchen;", ''];

    yield 'alias of a class with the same name' => ['use Kitchen\PromptyConfig as Config;', ''];

    yield 'import from its own namespace' => ["namespace Kitchen;\nuse Kitchen\PromptyConfig;", ''];

    yield 'imported function' => ['use function Kitchen\PromptyConfig;', ''];

    yield 'function in a group' => ['use Kitchen\{function PromptyConfig, const PromptyText};', ''];

    yield 'closure, anonymous class and class name' => ['', "\$PromptyConfig = Prompty::class;\n\$serve = function () use (\$PromptyConfig): object { return new class {}; };\n\$dish = new class extends PromptyConfig {};"];

    yield 'method and text' => ['', "class Kitchen { public function PromptyConfig(): string { return \"{\$this->name} class PromptyConfig\"; } }\n// class PromptyConfig {}"];
  }

  protected function prepareTargetAround(string $before, string $after): string {
    $target = self::$tmp . '/script.php';
    file_put_contents($target, sprintf("<?php\n\n%s\n\n// @embed-start\n// @embed-end\n\n%s\n\necho 'served';\n", $before, $after));

    return $target;
  }

  /**
   * Run embed.php against a read-only file and assert it stops at the write.
   *
   * @param array<int, string> $args
   *   Arguments for embed.php. '<target>' resolves to a prepared script and
   *   '<tmp>' to the temporary directory.
   * @param string $read_only
   *   The file made read-only, relative to the temporary directory.
   * @param string $expected_error
   *   The error embed.php must print to stderr.
   */
  #[DataProvider('dataProviderEmbedUnwritableFile')]
  public function testEmbedUnwritableFile(array $args, string $read_only, string $expected_error): void {
    $resolved = [];

    foreach ($args as $arg) {
      $resolved[] = $arg === '<target>' ? $this->prepareTarget() : str_replace('<tmp>', self::$tmp, $arg);
    }

    $read_only_path = self::$tmp . '/' . $read_only;

    if (!file_exists($read_only_path)) {
      file_put_contents($read_only_path, "original\n");
    }

    $before = $this->readFile($read_only_path);
    chmod($read_only_path, 0444);

    if (PHP_OS_FAMILY === 'Windows' || is_writable($read_only_path)) {
      $this->markTestSkipped('A read-only file mode does not stop this process from writing.');
    }

    $this->processRun('php', array_merge([self::$root . '/dist/embed.php'], $resolved));

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains(str_replace('<tmp>', self::$tmp, $expected_error));
    $this->assertProcessAnyOutputNotContains(['PHP lint failed', 'Embedded into', 'Written to']);
    $this->assertSame($before, $this->readFile($read_only_path));
  }

  public static function dataProviderEmbedUnwritableFile(): \Iterator {
    yield 'target script' => [['--no-verify', '<target>'], 'starter.php', 'Error: Could not write the target script <tmp>/starter.php'];

    yield 'payload file' => [['--no-verify', '<target>'], 'Prompty.min.payload', 'Error: Could not write the payload file <tmp>/Prompty.min.payload'];

    yield '--stdout' => [['--stdout', '<tmp>/out.php'], 'out.php', 'Error: Could not write <tmp>/out.php'];

    yield '--payload' => [['--payload', '<tmp>/out.payload'], 'out.payload', 'Error: Could not write <tmp>/out.payload'];
  }

  public function testVersionAfterImprinting(): void {
    $target = $this->prepareTarget();

    $this->runEmbed('--no-killswitch', $target);

    // Simulate release version imprinting.
    $content = file_get_contents($target);
    $this->assertIsString($content);
    $content = str_replace('__PROMPTY_VERSION__', '1.2.3', $content);

    $content = str_replace("if (!getenv('SHOULD_PROCEED'))", "echo 'VERSION:' . Prompty::version() . PHP_EOL;\nif (!getenv('SHOULD_PROCEED'))", $content);
    file_put_contents($target, $content);

    $keystrokes = $this->keys('plum compote', self::KEYS['ENTER'], self::KEYS['ENTER'], self::KEYS['ENTER'], self::KEYS['ENTER']);

    $output = $this->runScript($target, $keystrokes);

    $this->assertStringContainsString('VERSION:1.2.3', $output);
  }

}
