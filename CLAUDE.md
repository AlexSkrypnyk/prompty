# CLAUDE.md

## Project Overview

Prompty is a zero-dependency, single-file PHP CLI prompt library.
Namespace: `AlexSkrypnyk\Prompty`. Key files: `src/` (library source, 1
declaration per file: `PromptyBase` and the module traits that make up the
`Prompty` class, the `PromptyStepInterface` interface, and `PromptyFlowBase` and
the step traits that make up the `PromptyFlow` builder), `Prompty.php` (the
single file consumers download from a release, assembled from `src/` and
git-ignored), `PromptyTestTrait.php` (test helper).

## Architecture

- **Modules** - `Prompty` is `PromptyBase` plus 1 trait per module: `input`,
  `text`, `select`, `multiselect`, `suggest`, `confirm`, `pause`, `legend`,
  `flow`, `flow-tree`, `step-back`, `tasks` and `table-box`, in
  `Prompty<Module>Trait`. `PromptyFlow` is `PromptyFlowBase` plus 1
  `Prompty<Module>StepTrait` for `flow-tree` and for each widget module. State that more than 1 module reads, such as `$pending`,
  `$open` and `$rows`, and every config default stay in `PromptyBase`.
- **Module manifest** - each trait's docblock names its module with
  `@prompty-module` and the modules it calls with `@prompty-requires`.
  `PromptyFlow` and `PromptyFlowBase` belong to `flow`, and
  `PromptyStepInterface` to `flow-tree`; a declaration with no tag is in every build. `Prompty::MODULES` lists the
  modules of the build in order, `base` first. Minifying strips the tags.
- **Left-out modules** - `Prompty::has()` reads `MODULES`.
  `PromptyBase::__callStatic()` and `PromptyFlowBase::__call()` throw a
  `BadMethodCallException` that names the module of a missing method, from
  `METHOD_MODULES` and `STEP_MODULES`. `configure()` accepts the options of
  every module in every build.
- **Seams** - `PromptyBase` never calls a module method; PHPStan fails when it
  does. It calls a seam instead: a base method with a neutral result, its
  docblock opening with "Seam:", that exactly 1 module overrides. Tasks
  override `outputTarget()`, `captureWrite()` and `isCapturedByStream()`;
  the legend `renderLegend()`; the flow tree `numberLabel()`, `settleOpen()`
  and the seams under "Flow tree"; step back `previousAnswer()`, `requestBack()`, `recordAsked()`,
  `recordInput()`, `isReplaying()`, `backTarget()`, `openStep()`,
  `reopenStep()` and `resetStepBack()`. `PromptyModulesTest` lists them.
- **Singleton** - `static::$instance`, never `new Prompty()`.
- **Widgets** - `text`, `select`, `multiselect`, `suggest`, `confirm`,
  `pause` and `task` always run and return their answer. A flow passes them
  `ctx`.
- **Tasks** - `task()` redraws only when `isLive()`; tests set the `isTerminal`
  property to force it. Otherwise a spinner task prints its label after the
  action, with the final symbol. A streamed task, and a task captured by a
  stream, print the label first. A flow calls a task's action with the answers and
  stores its outcome as a bool. An action's exception draws the failure line,
  then is rethrown. The spinner runs in a `pcntl_fork()` child. `stream: TRUE` captures output with
  `ob_start()` at chunk size 1; a buffer handler can't echo, so
  `captureWrite()` collects drawn output in `$streamBuffer` for the handler to
  return.
- **Typed config properties** - `cfgUseUnicode`, `cfgSymbols`, `cfgColors`,
  `cfgSpacing`, `cfgLabels`, `cfgEnvPrefix`, `cfgTruthy`, `cfgFalsy`, etc.
  Configured via `Prompty::configure(...)` named arguments.
- **Flow builder** - `Prompty::flow()` returns a `PromptyFlow`. Its widget
  methods take the step key first, then the static widget's arguments; a
  `\Closure` given for a value argument runs with the answers when the step
  is reached. `when()` sets a condition, and `run()` takes the per-flow
  options. The builder can't reach `Prompty`'s protected members, so `flow()`
  hands it a closure that calls `runFlow()`.
- **Step arrays** - the builder compiles to lists of step arrays:
  `__key`/`__call`/`__children`/`__condition`/`__numbered` for a step,
  `__section` and `__note` for the keyless kinds. `walkFlow()` walks them.
- **Flow tree** - the `flow` module walks 1 level of steps. The `flow-tree`
  module adds `children()`, `end()`, `unnumbered()`, `section()`, `note()` and
  `add()` to the builder, and nesting, connectors and numbering to the walk.
  `flow` calls it only through seams: `placeStep()`, `drawEntry()`,
  `assertEntry()`, `skipSteps()` and `walkChildren()` in `PromptyBase`,
  `assertClosed()` and `emptyScopeMessage()` in `PromptyFlowBase`. The `slim`
  edition leaves it out. `bodyPrefix()` stays in the base, because notes and
  tasks draw at a depth without a flow.
- **Unnumbered steps** - `PromptyFlow::unnumbered()` sets `__numbered` to
  `FALSE`. The step takes no number, `dueStepCount()` leaves it out of the
  total, and its children walk with numbering off.
- **Skipped steps** - a step skipped by its condition answers `NULL`, and so
  does every step under it (`skipSteps()`). Step back keeps `NULL`s out of
  `$previous`, so a replay never mistakes one for a cancellation.
- **Failed flows** - `runFlow()` catches an exception from the walk, draws the
  `failed` banner when the flow has printed rows, and rethrows.
- **Drawn failures** - a discovered or default answer that fails `required` or
  `validate` draws `renderFailed()` in `assertResolvedValid()`, then throws.
  That exception and a task's rethrown one go through `throwDrawn()`, which
  records them in the `drawnFailures` WeakMap that `isDrawn()` reads.
- **Defaults** - a widget's `default` is what it shows pre-filled, what
  <kbd>Enter</kbd> accepts and its non-interactive answer. In `text` and
  `suggest`, the first printable key replaces an untouched default
  (`isEditKey()`, `editInput()`); an answer replayed by stepping back is
  edited, not replaced. `placeholder` is a hint and never an answer.
- **Step providers** - `PromptyFlow::add()` takes a `PromptyStepInterface`;
  its `widget()` and `arguments()` are asked when the step is reached.
- **Sections** - `walkFlow()` draws a section only when a step in its group
  (the steps up to the next section) renders, and stores no result. Top
  level only.
- **Notes** - the static `note()` prints. A flow note is a `PromptyFlow::note()`
  entry that `drawNote()` draws at its depth; it stores no result. A closure
  message or type resolves against the answers in `drawNote()`, so `run()`
  checks only a string type up front.
- **Tree rendering** - nested children use bar connectors; `open` array
  tracks continuing siblings.
- **Widget signatures** - all 5 widgets share one parameter order, and any
  new widget follows it:

  ```
  label, [options], default, [placeholder], description, [hints], [scroll],
  [order], [cancel_on_no], help, discovered, transform, required, validate,
  ctx
  ```

  Bracketed parameters appear only where they apply: `options` and `scroll`
  on `select`/`multiselect`/`suggest`, `hints` on `select`/`multiselect`,
  `placeholder` on `text`/`suggest`, `order` on `multiselect`,
  `cancel_on_no` on `confirm`. `help`,
  `discovered`, `transform`, `required`, `validate` and `ctx` are common to
  every widget.
  `required` sits between `transform` and `validate` because it runs between
  them. `pause` has no answer to resolve, so it takes only `label`,
  `description`, `help`, its own `enter_only` and `erase`, then `ctx`.
  Callers pass `label` positionally and everything else by name, so the order
  matters to the signature, not to call sites. Each `PromptyFlow` widget
  method takes `key` first, then the same parameters without `ctx`.

### Assembled `Prompty.php`

Edit `src/`, never the root `Prompty.php`. The root file is a git-ignored build
output of `composer build`: never commit it, and never tell a consumer to fetch
it from the repository. `release.yml` builds it from `src/` at the tag.
`.util/build.php` joins the files its `SOURCES` constant lists,
in that order, then the traits `Prompty` and `PromptyFlow` use. It fails when
`src/` holds a file neither names, or when `MODULES` and the tags differ.
`Prompty` comes first, because `embed.php` takes the license header from the
first class.

A local root file can be stale, so whatever loads it rebuilds it first:
`composer lint`, `FunctionalTestCase::setUpBeforeClass()` and
`.util/update-assets.php`. Run `composer build` yourself before `embed.php`,
`starter.php`, a playground script or `update-assets.php --record`. Extend
`FunctionalTestCase` in a test that loads the root file.

`composer build -- --edition=<name>` or `-- --modules=<list>` builds some of the
modules into `.artifacts/build/`, which is git-ignored. The `--` is required:
Composer drops an option before it. `embed.php` holds the 1 resolver
(`embed_modules_resolve()`), the code that removes modules
(`embed_source_reduce()`) and the editions (`EMBED_EDITIONS`). `.util/build.php`
and `.util/test-builds.php` define `EMBED_LIBRARY` and load it, which gives them
the functions without running the embedder. Never copy that logic.

A re-embed keeps the modules the marker lists. When the script has a method that
is now in a module the marker does not list, `embed_modules_dropped()` finds it
and `embed.php` stops until `--with` or `--without` names that module. Moving
code into a new module therefore needs no change to `embed.php`.

`embed.php --check --sums` compares `embed.php` and `Prompty.php` with
`SHA256SUMS`, then rebuilds the payload from the marker's mode and modules and
compares the bytes. Read `THREAT-MODEL.md` S2 before changing it.

### Release assets

`.util/release.php` is the only list of the assets. `.util/build-release.php`
builds them and `SHA256SUMS`, `.util/check-embed-release.php` rejects a missing
or extra one, and `release.yml` reads the names from `SHA256SUMS`. Never write
asset names into the workflow. The `Check embed release` job in `test-php.yml`
runs the same steps up to the attestation, so change both together.

`PayloadSizeTest::CEILINGS` holds the most bytes each edition's payloads can
have, set to their current sizes. The test fails 1 byte over and passes under,
so a change that saves bytes lowers the ceiling itself, in the same pull
request.

Composer autoloads `src/`, and unit tests, coverage and linting use it.
`embed.php`, `starter.php`, the playground, the functional fixtures and the
release use the root `Prompty.php`. The classmap leaves that file out, because
it declares the same classes. The Composer package has no root file, so
`.gitattributes` leaves `starter.php` and `playground/` out of it too.

### Playground

`playground/` holds runnable demos named `NN-topic-name.php`, numbered in
README order: `01`-`02` widgets, `03` notes, tables and boxes, `04` tasks,
`05` flows, `06` answer sources, validation and transforms, `07` long lists
and the legend, `08` configuration. Related demos share 1 script whose
sections run top to bottom; a script never branches on a flag to pick what
it shows. `CONTRIBUTING.md` lists what each one shows and which accept
`--no-unicode` / `--no-ansi`.

### Method order

`PromptyBase` groups its methods by concern: lifecycle, then the public API
(configuration, output, text helpers), then protected helpers (config
validation, terminal, writing, styling, wrapping, chrome, renderers), then the
seams. A trait holds its public methods first, then its helpers. Add a method
to its group. A boolean method about state is named `is*`.

## Demo content

All example content - playground demos, `starter.php`, README snippets, recorded
assets - uses the kitchen-order theme defined in
`.claude/demo_content_reference.md`, and contains no software, product or
technology references. Take vocabulary from that file rather than inventing it;
if a demo needs a concept it does not cover, add it there first.

## Commands

```bash
composer build         # Assemble Prompty.php from src/
composer lint          # Build + PHPCS + PHPStan + Rector dry-run + embed check
composer lint-fix      # Rector + PHPCBF
composer test          # PHPUnit (no coverage)
composer test-builds   # Unit tests per edition and per module
composer test-coverage # PHPUnit with coverage
composer reset         # rm vendor/, composer.lock
```

## Code Quality

1. **PHPCS** - Drupal standard + strict types (`phpcs.xml`)
2. **PHPStan** - Level 9 (`phpstan.neon`)
3. **Rector** - PHP 8.3 modernization (`rector.php`)

## Conventions

- `strict_types=1` in all PHP files
- Single quotes, `snake_case` locals, `camelCase` methods/properties
- A boolean property or variable is named as the yes/no question it answers, with the prefix that reads naturally: `is` (`$isTerminal`, `$is_live`), `has` (`$hasDrawn`, `$has_killswitch`), `was` (`$was_called`), `should` (`$should_proceed`), `use` / `show` for settings (`$cfgUseAnsi`, `$cfgShowLegend`). Public named arguments (`unicode`, `legend`, `erase`, ...) keep their option names.
- Files end with newline

## Testing

- Namespace: `AlexSkrypnyk\Prompty\Tests\Unit\Prompty`
- Base class: `PromptyTestCase` (uses `PromptyTestTrait`)
- PHPUnit 12: `#[CoversClass()]`, `#[DataProvider()]`
- Unit tests in `tests/phpunit/Unit/Prompty/`
- Tag each unit test class with the modules it calls, `#[Group('module:<name>')]`, and a method that needs more than its class. `module:base` marks a test that calls no module, `source` one that reads `src/`. `composer test-builds` skips the groups a build leaves out, through `tests/phpunit/bootstrap-build.php`. A data row that needs 1 more module than its test goes inside `if (Prompty::has('<name>'))` in the provider
- Functional tests in `tests/phpunit/Functional/` - these run `.util/build.php`, `embed.php`, `starter.php` and the scripts in `tests/phpunit/Fixtures/` in real subprocesses, the fixtures in a pseudo-terminal
- Autoload: classmap (no PSR-4)

## Releasing

`RELEASING.md` describes how to release: the pushed tag that starts a release,
the assets `release.yml` publishes and the environment and secrets it needs.
When asked to release a version, follow it. Update it in the same change as
any release workflow.

## Updating from the template

This project was generated from the
[Scaffold](https://github.com/AlexSkrypnyk/scaffold) template and can pull the
template's latest infrastructure (CI workflows, linting and test configuration,
docs) at any time. When you are asked to "update scaffold", fetch the updater
skill into the local `.claude/skills/` directory, then invoke it:

1. Create the target directory if it does not exist:

   ```bash
   mkdir -p .claude/skills/update-consumer-scaffold
   ```

2. Download the skill:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/AlexSkrypnyk/scaffold/main/.scaffold/skills/update-consumer-scaffold/SKILL.md -o .claude/skills/update-consumer-scaffold/SKILL.md
   ```

   The `-f` flag makes curl fail on an HTTP error instead of writing the error
   body into `SKILL.md`. If the download fails, stop; do not invoke the skill.

3. Invoke the `update-consumer-scaffold` skill and follow its steps.

The skill directory is fetched on demand and is git-ignored; it is not committed
to the project.
