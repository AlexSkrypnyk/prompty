<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the names that embed.php --compact changes.
 */
#[CoversNothing]
#[Group('functional')]
final class EmbedCompactTest extends EmbedTestCase {

  /**
   * Tests which names compacting keeps, and that the code still runs.
   *
   * @param string $classes
   *   The classes of the class file.
   * @param string $call
   *   The expression that uses them.
   * @param mixed $expected
   *   What the expression returns, before and after compacting.
   * @param list<string> $kept
   *   Names the compacted code has to hold.
   * @param list<string> $renamed
   *   Names the compacted code must not hold.
   */
  #[DataProvider('dataProviderNames')]
  public function testNames(string $classes, string $call, mixed $expected, array $kept, array $renamed): void {
    $source = self::$tmp . '/Kitchen.php';
    $compacted = self::$tmp . '/Kitchen.compact.php';
    file_put_contents($source, "<?php\n\ndeclare(strict_types=1);\n\nnamespace Kitchen;\n\n" . $classes . "\n");

    $this->runEmbed('--compact', '--source', $source, '--stdout', $compacted);

    foreach ([$source, $compacted] as $path) {
      $this->processRun('php', ['-r', 'require $argv[1]; echo json_encode(' . $call . ');', $path]);
      $this->assertProcessSuccessful();
      $this->assertSame($expected, json_decode($this->processGet()->getOutput(), TRUE), basename($path));
    }

    preg_match_all('/\w+/', $this->readFile($compacted), $words);
    $this->assertSame([], array_values(array_diff($kept, $words[0])), 'Names that compacting has to keep.');
    $this->assertSame([], array_values(array_intersect($renamed, $words[0])), 'Names that compacting has to change.');
  }

  public static function dataProviderNames(): \Iterator {
    $api = "/**\n * Takes orders.\n */\nclass Kitchen {\n%s\n}\n\n";
    $internal = "/**\n * Cooks.\n *\n * @prompty-internal\n */\n%s {\n%s\n}\n\n";

    yield 'public members of an internal class' => [
      sprintf($api, 'public static function order(string $dish): string { $cook = new Cook(); $cook->plate = "warm"; return $cook->serve($dish) . $cook->plate; }')
      . sprintf($internal, 'class Cook', 'public string $plate = ""; public function serve(string $dish): string { return $this->garnish($dish); } protected function garnish(string $meal): string { return $meal . " with herbs, "; }'),
      '\Kitchen\Kitchen::order(dish: "soup")', 'soup with herbs, warm',
      ['order', 'dish'], ['plate', 'serve', 'garnish', 'meal'],
    ];

    yield 'final classes' => [
      "/**\n * Takes orders.\n */\nfinal class Kitchen {\n  public static function order(string \$dish): string { return (new Cook())->serve(\$dish); }\n}\n\n"
      . sprintf($internal, 'final class Cook', 'public function serve(string $meal): string { return $meal . " with herbs"; }'),
      '\Kitchen\Kitchen::order(dish: "soup")', 'soup with herbs',
      ['final', 'order', 'dish', 'Takes', 'orders'], ['serve', 'meal'],
    ];

    yield 'untagged class' => [
      sprintf($api, 'public static function order(): string { return (new Cook())->serve("soup"); }')
      . "/**\n * Cooks.\n */\nclass Cook {\n  public string \$plate = 'warm';\n  public function serve(string \$dish): string { return \$dish . \$this->plate; }\n}\n",
      '(new \Kitchen\Cook())->serve(dish: "tea") . \Kitchen\Kitchen::order()', 'teawarmsoupwarm',
      ['serve', 'plate', 'dish'], [],
    ];

    yield 'tag on a method, a trait and in a sentence' => [
      sprintf($api, "use Pantry;\n\n/**\n * Serves.\n *\n * @prompty-internal\n */\npublic function order(string \$dish): string { return \$this->fetch(\$dish); }")
      . sprintf($internal, 'trait Pantry', 'public function fetch(string $item): string { return $item; }')
      . "/**\n * Cooks, and is not '@prompty-internal'.\n */\nclass Cook {\n  public function serve(string \$meal): string { return \$meal; }\n}\n",
      '(new \Kitchen\Kitchen())->order(dish: "soup") . (new \Kitchen\Kitchen())->fetch(item: "salt") . (new \Kitchen\Cook())->serve(meal: "tea")', 'soupsalttea',
      ['order', 'dish', 'fetch', 'item', 'serve', 'meal'], [],
    ];

    yield 'internal and protected members that share a public name' => [
      sprintf($api, 'public string $plate = "deep"; public static function order(): string { return (new Cook())->serve("soup") . (new self())->plate; } public function serve(string $dish): string { return $dish; }')
      . sprintf($internal, 'class Cook', 'public string $plate = "flat, "; public function serve(string $dish): string { return $this->order($dish) . $this->plate; } protected function order(string $meal): string { return $meal; }'),
      '\Kitchen\Kitchen::order() . (new \Kitchen\Kitchen())->serve(dish: "tea") . (new \Kitchen\Kitchen())->plate', 'soupflat, deepteadeep',
      ['order', 'serve', 'plate', 'dish'], [],
    ];

    yield 'method names in another case' => [
      sprintf($api, 'public static function order(): string { return (new Cook())->SERVE() . (new Cook())->ORDER(); }')
      . sprintf($internal, 'class Cook', 'public function serve(): string { return "soup"; } public function Order(): string { return "tea"; }'),
      '\Kitchen\Kitchen::order()', 'souptea',
      ['order'], ['serve', 'SERVE'],
    ];

    yield 'constructor of an internal class' => [
      sprintf($api, 'public static function order(array $arguments): string { return (new Cook(...$arguments))->serve() . Cook::hire(...$arguments)->serve(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $dish, string $side = "bread") { $this->meal = $dish . $side; } public static function hire(string $side, string $dish): self { return new self(dish: $dish, side: $side); } public function serve(): string { return $this->meal; }'),
      '\Kitchen\Kitchen::order(["side" => "rice", "dish" => "stew"])', 'stewricestewrice',
      ['dish', 'side'], ['hire', 'serve', 'meal'],
    ];

    yield 'constructors of internal classes, called in order' => [
      sprintf($api, 'public static function order(): string { return (new Cook("soup", "bread"))->serve() . (new Baker("tart"))->serve(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $dish, string $side) { $this->meal = $dish . $side; } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Baker extends Cook', 'public function __construct(string $cake) { parent::__construct($cake, "cream"); }'),
      '\Kitchen\Kitchen::order()', 'soupbreadtartcream',
      ['order'], ['dish', 'side', 'cake', 'meal'],
    ];

    yield 'constructor that a child calls with names' => [
      sprintf($api, 'public static function order(): string { return (new Baker("tart"))->serve() . (new Potwash("lid"))->scrub(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Baker extends Cook', 'public function __construct(string $cake) { parent::__construct(dish: $cake, side: "cream"); }')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'tartcreamlid',
      ['dish', 'side'], ['cake', 'pan', 'pot'],
    ];

    yield 'constructor of a class that a variable names' => [
      sprintf($api, 'public static function order(): string { return self::hire(Baker::class, side: "cream", dish: "tart") . (new Potwash("lid"))->scrub(); } protected static function hire(string $cook, mixed ...$arguments): string { return (new $cook(...$arguments))->serve(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $dish, string $side) { $this->meal = $dish . $side; } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Baker extends Cook', '')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'tartcreamlid',
      ['dish', 'side'], ['meal', 'pan', 'pot'],
    ];

    yield 'constructor of a class that self::class names' => [
      sprintf($api, 'public static function order(): string { return (new Cook("rice", "stew"))->again() . (new Potwash("lid"))->scrub(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function again(): string { $cook = self::class; return (new $cook(dish: "soup", side: "bread"))->serve(); } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'soupbreadlid',
      ['dish', 'side'], ['pan', 'meal', 'pot'],
    ];
    yield 'constructor of a class that a string names' => [
      sprintf($api, 'public static function order(): string { return (new Cook("rice", "stew"))->again() . (new Potwash("lid"))->scrub(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function again(): string { $cook = "Kitchen\\\\Cook"; return (new $cook(dish: "soup", side: "bread"))->serve(); } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'soupbreadlid',
      ['dish', 'side'], ['pan', 'meal', 'pot'],
    ];

    yield 'constructor of a class that an object names' => [
      sprintf($api, 'public static function order(): string { return (new Cook("rice", "stew"))->again() . (new Potwash("lid"))->scrub(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function again(): string { $cook = $this::class; return (new $cook(dish: "soup", side: "bread"))->serve(); } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'soupbreadlid',
      ['dish', 'side'], ['meal', 'pot'],
    ];

    yield 'constructor of a class that get_class() names' => [
      sprintf($api, 'public static function order(): string { return (new Cook("rice", "stew"))->again() . (new Potwash("lid"))->scrub(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function again(): string { $cook = \get_class($this); return (new $cook(dish: "soup", side: "bread"))->serve(); } public function serve(): string { return $this->meal; }')
      . sprintf($internal, 'class Potwash', 'protected string $pot; public function __construct(string $pan) { $this->pot = $pan; } public function scrub(): string { return $this->pot; }'),
      '\Kitchen\Kitchen::order()', 'soupbreadlid',
      ['dish', 'side'], ['meal', 'pot'],
    ];

    yield 'constructor of a class that a property names' => [
      sprintf($api, 'protected static string $cook = Cook::class; public static function order(): string { return (new self::$cook(dish: "soup", side: "bread"))->serve(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function serve(): string { return $this->meal; }'),
      '\Kitchen\Kitchen::order()', 'soupbread',
      ['dish', 'side'], ['meal'],
    ];

    yield 'variables that a method reads by name' => [
      sprintf($api, 'public static function order(string $dish, string $side = "rice"): string { return self::plate(get_defined_vars()); } protected static function plate(array $arguments): string { return (new Cook(...$arguments))->serve(); }')
      . sprintf($internal, 'class Cook', 'protected string $meal; public function __construct(string $side, string $dish) { $this->meal = $dish . $side; } public function serve(): string { $sauce = "gravy"; $names = array_keys(\get_defined_vars()); return $this->meal . $this->meal . $this->meal . implode($names); } public function taste(): string { $spoon = "deep"; return $spoon; }'),
      '\Kitchen\Kitchen::order(dish: "stew")', 'stewricestewricestewricesauce',
      ['dish', 'side', 'sauce', 'names'], ['meal', 'spoon', 'plate'],
    ];

    yield 'constants of an internal class' => [
      sprintf($api, 'public const string SOUP = "leek, "; protected const string STOCK = "bone, "; public static function order(): string { return self::SOUP . self::STOCK . Cook::SAUCE . (new Baker())->bake(); }')
      . sprintf($internal, 'class Cook', 'public const string SAUCE = "gravy, "; protected const array HERBS = ["mint" => self::SAUCE, "dill" => PHP_INT_SIZE > 0]; public const string SOUP = "pea, "; const SALT = "sea, "; public function season(): string { return static::HERBS["mint"] . self::SOUP . self::SALT; }')
      . sprintf($internal, 'class Baker extends Cook', 'protected const array HERBS = ["mint" => "sweet mint, "]; public function bake(): string { return parent::HERBS["mint"] . $this->season(); }'),
      '\Kitchen\Kitchen::order() . \Kitchen\Kitchen::SOUP', 'leek, bone, gravy, gravy, sweet mint, pea, sea, leek, ',
      ['SOUP', 'STOCK', 'PHP_INT_SIZE'], ['SAUCE', 'HERBS', 'SALT'],
    ];

    yield 'constant of a class that an expression names' => [
      sprintf($api, 'public static function order(): string { $cook = new Cook(); return $cook::SAUCE . Cook::HERBS; }')
      . sprintf($internal, 'class Cook', 'public const string SAUCE = "gravy"; public const string HERBS = "mint";'),
      '\Kitchen\Kitchen::order()', 'gravymint',
      ['SAUCE'], ['HERBS'],
    ];

    yield 'several constants in 1 declaration' => [
      sprintf($api, 'public static function order(): string { return (new Cook())->season(); }')
      . sprintf($internal, 'class Cook', 'public const SAUCE = "gravy", a = "mint", HERBS = ["dill", self::SAUCE], b = "salt"; public function season(): string { return self::SAUCE . self::a . self::HERBS[0] . self::HERBS[1] . self::b; }'),
      '\Kitchen\Kitchen::order()', 'gravymintdillgravysalt',
      ['order'], ['SAUCE', 'HERBS'],
    ];

    yield 'constant read by constant()' => [
      sprintf($api, 'public static function order(): string { return (new Cook())->season(); }')
      . sprintf($internal, 'class Cook', 'public const string SAUCE = "gravy"; public function season(): string { return constant(self::class . "::SAUCE"); }'),
      '\Kitchen\Kitchen::order()', 'gravy',
      ['SAUCE'], ['season'],
    ];

    yield 'constant read by a computed name' => [
      sprintf($api, 'public static function order(): string { return (new Cook())->season("SAUCE"); }')
      . sprintf($internal, 'class Cook', 'public const string SAUCE = "gravy"; public function season(string $kind): string { return self::{$kind}; }'),
      '\Kitchen\Kitchen::order()', 'gravy',
      ['SAUCE'], ['season', 'kind'],
    ];

    yield 'trailing commas' => [
      sprintf($api, "public static function order(\n string \$dish,\n string \$side,\n ): array { [, \$second] = [\$dish, \$side,]; [\$first, , \$third,] = [1, 2, 3,]; return array_merge([\$second, \$first, \$third,], [match (TRUE) { \$dish === \"soup\", \$dish === \"stew\", => \"deep\", default => \"flat\", },],); }"),
      '\Kitchen\Kitchen::order("soup", "bread")', ['bread', 1, 3, 'deep'],
      ['order'], ['second'],
    ];

    yield 'arguments passed by name and unpacked' => [
      sprintf($api, 'public static function order(): string { $cook = new Cook(); return $cook->serve(dish: "soup") . $cook->clear([...["a", "b"]]) . $cook->plate(...["meal" => "stew", "side" => "rice"]); }')
      . sprintf($internal, 'class Cook', 'public function serve(string $starter = "tea", string $dish = ""): string { return $starter . $dish; } public function plate(string $side, string $meal): string { return $meal . $side; } public function clear(array $dirty): int { return count($dirty); }'),
      '\Kitchen\Kitchen::order()', 'teasoup2stewrice',
      ['dish', 'side', 'meal'], ['starter', 'dirty', 'serve', 'clear', 'plate'],
    ];

    yield 'arguments unpacked into a closure' => [
      sprintf($api, 'public static function order(): string { $serve = (new Cook())->serve(...); $arguments = ["dish" => "soup", "side" => "rice"]; return $serve(...$arguments) . (new Cook())->plate("deep"); }')
      . sprintf($internal, 'class Cook', 'public function serve(string $side, string $dish): string { return $dish . $side; } public function plate(string $shape): string { return $shape; }'),
      '\Kitchen\Kitchen::order()', 'soupricedeep',
      ['dish', 'side'], ['serve', 'plate', 'shape'],
    ];

    yield 'closures, static, nullsafe, self and parent calls' => [
      sprintf($api, 'public static function order(?Cook $cook = NULL): array { $cook ??= new Baker(); $none = NULL; $later = $cook->serve(...); $hire = Cook::hire(...); return [$later("soup"), $hire()?->serve("tea"), $none?->serve("stew"), array_map($cook->serve(...), ["tart"]), $cook::$count]; }')
      . sprintf($internal, 'class Cook', 'public static int $count = 0; public static function hire(): ?static { self::$count++; return new static(); } public function serve(string $dish): string { return static::label($dish); } public static function label(string $word): string { return self::shout($word); } public static function shout(string $word): string { return strtoupper($word); }')
      . sprintf($internal, 'class Baker extends Cook', 'public function serve(string $dish): string { return "baked " . parent::serve($dish); } public static function label(string $word): string { return "{$word} " . parent::label($word); }'),
      '\Kitchen\Kitchen::order()', ['baked soup SOUP', 'TEA', NULL, ['baked tart TART'], 1],
      ['order'], ['serve', 'hire', 'label', 'shout', 'count', 'word'],
    ];

    yield 'inherited and overridden across internal classes' => [
      sprintf($api, 'public static function order(): string { return (new Baker())->serve("tart") . (new Baker())->clean(); }')
      . sprintf($internal, 'abstract class Cook', 'abstract public function cook(string $meal): string; public function serve(string $meal): string { return $this->cook($meal) . $this->side(); } protected function side(): string { return " alone"; } public function clean(): string { return " on tables"; }')
      . sprintf($internal, 'class Baker extends Cook', '#[\Override] public function cook(string $meal): string { return "baked " . $meal; } #[\Override] public function side(): string { return " with cream"; }'),
      '\Kitchen\Kitchen::order()', 'baked tart with cream on tables',
      ['order'], ['cook', 'serve', 'side', 'clean', 'meal'],
    ];

    yield 'internal class that extends a public one' => [
      sprintf($api, 'public static function hire(): self { return new Cook(); } public function serve(string $dish): string { return $dish; }')
      . sprintf($internal, 'class Cook extends Kitchen', 'public function serve(string $dish): string { return $this->garnish($dish); } public function garnish(string $meal): string { return $meal . " with herbs"; }'),
      '\Kitchen\Kitchen::hire()->serve(dish: "soup")', 'soup with herbs',
      ['hire', 'serve', 'dish'], ['garnish', 'meal'],
    ];

    yield 'public class that extends an internal one' => [
      sprintf($internal, 'abstract class Worker', 'public function rest(string $place): string { return $place; }')
      . sprintf($internal, 'abstract class Cook extends Worker', 'public function serve(string $dish): string { return $dish; }')
      . "/**\n * Takes orders.\n */\nclass Kitchen extends Cook {\n}\n\n"
      . sprintf($internal, 'class Baker', 'public function bake(): string { return "tart"; }'),
      '(new \Kitchen\Kitchen())->serve(dish: "soup") . (new \Kitchen\Kitchen())->rest(place: "yard") . count(get_class_methods(\Kitchen\Baker::class))', 'soupyard1',
      ['serve', 'dish', 'rest', 'place'], ['bake'],
    ];

    yield 'internal classes with a parent or an interface of PHP' => [
      sprintf($api, 'public static function order(): array { return [count(new Tray()), count(new Rack(["a", "b"])), (new Cook())->serve()]; }')
      . sprintf($internal, 'class Tray implements \Countable', 'public function count(): int { return 7; }')
      . sprintf($internal, 'class Shelf extends \ArrayObject', 'public function dust(): string { return "clean"; }')
      . sprintf($internal, 'class Rack extends Shelf', 'public function count(): int { return parent::count() * 2; }')
      . sprintf($internal, 'class Cook', 'public function serve(): string { return "soup"; }'),
      '\Kitchen\Kitchen::order()', [7, 4, 'soup'],
      ['count', 'dust'], ['serve'],
    ];
  }

  /**
   * Tests that each edition prints the same before and after compacting.
   */
  #[DataProvider('dataProviderEditionRunsCompacted')]
  public function testEditionRunsCompacted(string $edition, string $keystrokes, string $expected): void {
    $build = $this->buildSource('edition', '--edition=' . $edition);
    $compacted = self::$tmp . '/Prompty.compact.php';
    $this->runEmbed('--compact', '--source', $build, '--stdout', $compacted);

    $directory = self::$tmp . '/paths';
    mkdir($directory . '/menus/summer', 0755, TRUE);
    mkdir($directory . '/menus/sunday');
    $runs = [];

    foreach ([$build, $compacted] as $path) {
      $runs[] = $this->runWithKeystrokes(sprintf('php %s %s %s', escapeshellarg(self::$root . '/tests/phpunit/Fixtures/edition-calls.php'), escapeshellarg($path), escapeshellarg($directory)), $keystrokes);
    }

    $this->assertSame(['', 0], [$runs[0]['stderr'], $runs[0]['exit_code']]);
    $this->assertStringContainsString($expected, $runs[0]['stdout']);
    $this->assertSame($runs[0], $runs[1]);
  }

  public static function dataProviderEditionRunsCompacted(): \Iterator {
    $enter = self::KEYS['ENTER'];
    $down = self::KEYS['DOWN'];
    // A rejected answer from the editor, then the cursor moved into the text
    // of a valid one.
    $text = "\x07" . $enter . "\177\177\177\177" . 'art' . "\033[D\033[D\033[D" . 't' . $enter;
    // A rejected answer, then the cursor moved to the row above and back.
    $textarea = "burnt\x04\177\177\177\177\177" . 'nuts' . $enter . 'no' . $enter . 'cream' . "\033[A\033[A" . '!' . $down . '?' . "\x04";
    // A rejected answer, then the cursor moved into the text of a valid one.
    $password = 'salt' . $enter . "\177\177\177\177" . 'pice' . "\033[H" . 's' . $enter;
    // A rejected answer, then a typed letter that does nothing.
    $number = "\033[A" . $enter . "\033[A" . 'x' . $enter;
    $select = $down . $down . $down . $enter;
    // The list opens on 'Herbs', which is checked. Clearing it is rejected.
    $multiselect = ' ' . $enter . $down . ' ' . $down . ' ' . $enter;

    // A directory completed with Tab, then 1 completed from the focused entry.
    $path = './me' . self::KEYS['TAB'] . 's' . $down . self::KEYS['TAB'] . $enter;

    yield 'full' => [
      'full', $text . $textarea . $password . $number . $select . $multiselect . 'pea' . $down . $down . $enter . $path . $enter . $enter . $enter . $down . $enter . $enter,
      '{"text":"tart","discovered":"tart","textarea":"nuts!\\nno?\\ncream","password":"spice","number":6,"select":"dessert","multiselect":["olives","bread"],"suggest":"Pear sorbet","path":".\\/menus\\/summer\\/","confirm":true,"pause":true,"flow":{"dish":"soup","course":"main","warm":true},"task":"pear","stream":false,"progress":{"main":"STEW","dessert":"TART"}}',
    ];

    yield 'slim' => [
      'slim', $text . $select . $multiselect . $enter . $enter . $down . $enter . $enter,
      '{"text":"tart","discovered":"tart","select":"dessert","multiselect":["olives","bread"],"confirm":true,"flow":{"dish":"soup","course":"main","warm":true}}',
    ];

    yield 'output' => ['output', '', '{"task":"pear","stream":false,"progress":{"main":"STEW","dessert":"TART"}}'];
  }

  /**
   * Tests that a renamed method shares no name with a method of a PHP class.
   *
   * A call does not name the class it calls, so compacting would rename the
   * call to the PHP method too.
   */
  public function testRenamedMethodsAreNotPhpMethods(): void {
    $this->processRun('php', [self::$root . '/tests/phpunit/Fixtures/compact-names.php', $this->buildSource()]);
    $this->assertProcessSuccessful();

    /** @var array{renamed: list<string>, php: array<string, list<string>>} $names */
    $names = json_decode($this->processGet()->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR);

    $this->assertContains('ask', $names['renamed']);
    $this->assertContains('getMessage', $names['php']['Throwable']);

    $renamed = array_map(strtolower(...), $names['renamed']);

    foreach ($names['php'] as $class => $methods) {
      $this->assertSame([], array_values(array_intersect(array_map(strtolower(...), $methods), $renamed)), sprintf('Methods of the source that --compact renames and that \%s has. Give them another name.', $class));
    }
  }

  public function testClassesAreInternal(): void {
    $paths = array_filter($this->listSources(), fn(string $path): bool => preg_match('/^src\/(?:Control\/(?:.*Control|PromptyEditor|PromptyInputBuffer|PromptyTextareaBuffer|PromptyMaskedBuffer|PromptyKeyReader)|(?:Core|Task|Terminal|Text|Display)\/.*|Flow\/Prompty(?:Flow(?:Runner|Step|Tree)|StepBack|StepContext))\.php$/', $path) === 1);
    $this->assertCount(41, $paths);

    foreach ($paths as $path) {
      $this->assertStringContainsString("\n * @prompty-internal\n", $this->readFile(self::$root . '/' . $path), $path);
    }
  }

}
