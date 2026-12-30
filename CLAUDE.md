# CLAUDE.md

## Project Overview

Prompty is a zero-dependency, single-file PHP CLI prompt library.
Namespace: `AlexSkrypnyk\Prompty`. Key files: `src/` (library source, 1
declaration per file, in 1 folder per module), `Prompty.php` (the
single file consumers download from a release, assembled from `src/` and
git-ignored), `PromptyTestTrait.php` (test helper).

`main` holds 2.x. The `1.x` branch gets security fixes only, until
28 February 2027, and has its own `CLAUDE.md` and release workflow.

## Architecture

- **Source layout** - `src/Prompty.php` is the composed class. Every other file
  is in the folder of its module, such as `src/Task/` for `tasks`, or in a
  folder named after what it does, such as `src/Display/`. The build reads
  every folder and takes a module from the tag alone. Folders are not
  namespaces: every file stays in
  `AlexSkrypnyk\Prompty`, because `embed.php` handles 1 namespace.

  ```text
  src/Prompty.php              The composed class.
  src/Base/                    PromptySeams, PromptyBase, PromptyInterface,
                               PromptyManifestInterface.
  src/Core/                    PromptyConfig, PromptySettings and
                               PromptyRuntime.
  src/Terminal/                PromptyTerminal, PromptyOutput and
                               PromptyCapture.
  src/Text/                    PromptyText and PromptyStyle.
  src/Display/                 PromptyLayout, PromptyBanner and PromptyNote, and
                               PromptyFrame, PromptyTable and PromptyBox of the
                               `table-box` module.
  src/Flow/                    PromptyFlowTrait, PromptyFlow, PromptyFlowBase, the
                               tree traits, PromptyFlowRunner, PromptyFlowTree,
                               PromptyStepBack and its trait, their
                               interfaces, PromptyStepInterface,
                               PromptyInterimStepContext and
                               PromptyStepContext, which has no module tag.
  src/Control/                 PromptyControl, PromptyInputBuffer and
                               PromptyKeyReader of the `input` module, and
                               Prompty<Name>Control and Prompty<Name>StepTrait
                               of each widget. PromptyOptionsControl is in the
                               `select` module.
  src/Task/                    PromptyTask, PromptyRunningTasks,
                               PromptyTaskStreams and PromptySpinner, of the
                               `tasks` module.
  src/Tasks/                   PromptyTasksStepTrait and its interface.
  ```

- **Controls** - `text`, `select`, `multiselect`, `suggest`, `confirm` and
  `pause` are controls: 1 class each, extending the abstract `PromptyControl`.
  It owns the lifecycle in `ask()` and `readAnswer()`: transform, required
  and validate checks, key loop, frame, cancel, step back and tty. The
  constructor of a control takes the runtime, the step context and the
  parameters of its widget, in the same order, and sets `$given` from the
  discovered value. A control overrides the
  hooks (`input()`, `press()`, `transformed()`, `display()`, `inputLines()`, ...).
  `PromptyOptionsControl` adds the scrolling list for the 3 list controls. The
  widget method in `Prompty` creates the control with a neutral context and
  calls `ask()`, and a flow step creates it with the context of the step. A task
  reads no input, so it is not a control.
- **Legend** - `legendKeys()` of a control lists its keys, and
  `PromptyControl::legendLines()` draws them. It adds the back key when
  `canStepBack()` of the context is true.
- **Instance methods** - a control writes, wraps, styles and renders through the
  runtime, and never gets the `Prompty` instance. `PromptyInterimStepContext`
  calls the seams of `Prompty` on the instance, so those are
  public. The API of an application is static, and
  `instance()` stays protected. `embed.php --compact` keeps the public names of
  a class with no `@prompty-internal` tag, so make a method of `Prompty` public
  only when the context or `PromptyOutput` calls it.
- **Internal classes** - `@prompty-internal` in a class docblock says that no
  script calls the class, and `--compact` then shortens its public methods and
  properties too. Without the tag, a class is public API, which costs bytes but
  breaks nothing. The compactor renames by name alone, so it keeps a name in
  every class when 1 public API class declares it public. Constructor
  parameters keep their names. Never give a renamed method the name of a method
  of a PHP class that `src/` names, such as `getMessage()`: `EmbedCompactTest`
  fails when one does.
- **Interfaces** - controls have none. The widget methods in `Prompty` and the
  step traits hold the documentation.
  Each other public static method of `Prompty` and public method of
  `PromptyFlow` is declared by exactly 1 interface, which `PromptyModulesTest`
  checks along with the parameter names. `Prompty<Module>Interface` declares
  what a module adds to `Prompty`, `Prompty<Module>StepInterface` what it adds
  to `PromptyFlow`. The interface holds the documentation, and the trait has `{@inheritdoc}`.
  `PromptyFlowBase` implements `PromptyFlowBuilderInterface`. `PromptyInterface`
  and `PromptyManifestInterface` declare the methods of `PromptyBase`, but
  `Prompty` implements them and `PromptyBase` keeps its full docblocks: PHP
  must be able to declare `PromptyBase` before it runs the file, which rules
  out an interface or a trait on it. A method of `Prompty` with a module tag of
  its own has no interface, and holds its documentation. `PromptyStepInterface` is the only
  interface an application implements.
- **Interfaces in payloads** - `embed_payload()` drops an interface that only
  the library's own classes name (`embed_source_without_contracts()`), because
  a payload runs the same without them. An interface used as a type stays.
- **Modules** - `Prompty` is `PromptyBase` plus the 3 traits of `flow`:
  `PromptyFlowTrait`, `PromptyFlowTreeTrait` and `PromptyStepBackTrait`. Each
  widget module is a tagged method of `Prompty` and its control class. `tasks` is
  the tagged method `task()` and the classes in `src/Task/`. `table-box` is the
  tagged methods `table()` and `box()`. `input` holds only classes.
  `PromptyFlow` is `PromptyFlowBase` plus
  `PromptyFlowTreeStepTrait` and 1 `Prompty<Module>StepTrait` for each widget
  module. `$pending`, the step in progress, stays in `PromptyBase`, because the
  `input` module reads it too.
- **Module manifest** - the docblock of each trait and each module interface
  names its module with `@prompty-module`, and a trait or a control names the
  modules it calls with `@prompty-requires`, which a method can't have.
  `PromptyFlow`, `PromptyFlowBase` and `PromptyStepInterface` belong to `flow`;
  a declaration with no tag is in every build. `Prompty::MODULES` lists the
  modules of the build in order, `base` first. Minifying strips the tags.
- **Tagged methods** - a method with `@prompty-module` in its docblock is in
  that module, whatever the module of its class. A build without the module
  loses the method with its docblock and attributes. `embed.php` and the build
  reject a tag with a name that `MODULES` doesn't list.
- **Left-out modules** - `Prompty::has()` reads `MODULES`.
  `PromptyBase::__callStatic()` and `PromptyFlowBase::__call()` throw a
  `BadMethodCallException` that names the module of a missing method, from the
  `MISSING` constant of their class. It's empty in `src/` and in a full build.
  `embed.php` writes the methods a reduced build lost into it, and keeps the
  ones it already lists, so never fill it by hand. A class that has `MISSING`
  or inherits it is a public API class. `configure()` accepts the options of
  every module in every build.
- **Seams** - `PromptyBase` never calls a module method; PHPStan fails when it
  does. It calls a seam instead: a method of `PromptySeams`, the
  parent of `PromptyBase`, that exactly 1 module overrides. `PromptySeams`
  returns a neutral result, or declares the seam abstract when the result needs
  the state of `PromptyBase`. A seam that `PromptyInterimStepContext` calls is
  public. Every override has `#[\Override]`. The flow tree overrides `numberLabel()`, `settleOpen()`
  and the seams under "Flow tree"; step back `previousAnswer()`, `requestBack()`, `recordAsked()`,
  `recordInput()`, `backTarget()`, `openStep()`,
  `reopenStep()` and `resetStepBack()`. `PromptyModulesTest` lists them.
- **Step back** - `PromptyStepBack` holds the journal, the previous answers and
  inputs, the replay and the requested step, and mutes the output while it
  replays. `PromptyStepBackTrait` connects the seams to it, and checks
  `$pending`, because a widget outside a flow step never steps back.
- **Singleton** - `static::$instance`, never `new Prompty()`.
- **Widgets** - `text`, `select`, `multiselect`, `suggest`, `confirm`,
  `pause` and `task` always run and return their answer.
- **Tasks** - `PromptyTask` runs 1 task. It takes the runtime and a
  `PromptyStepContext`, then the arguments of `Prompty::task()` in the same
  order. A flow passes the context of the step. `Prompty::task()` passes a
  neutral one, so a task called inside a callback draws at the top level and
  leaves the step around it alone. `PromptyRunningTasks::of()` returns what the
  tasks of 1 runtime share: the streams, the spinner and the hidden cursors. A
  task redraws only when its `isLive()` is `TRUE`; tests set its `isTerminal`
  property to force it. Otherwise a spinner task prints its label after the
  action, with the final symbol. A streamed task, and a task captured by a
  stream, print the label first. A flow calls a task's action with the answers and
  stores its outcome as a bool. An action's exception draws the failure line,
  then is rethrown. `PromptySpinner` runs in a `pcntl_fork()` child.
- **Task streams** - `PromptyTaskStreams` holds the open streams, and is the
  `PromptyCapture` of the output while there is one. A stream captures echoed
  output with `ob_start()` at chunk size 1; a buffer handler can't echo, so
  `capture()` collects drawn output in `$buffer` for the handler to return.
  PHP hands that text to the handler of the stream below. Output for a stream or
  callable target never reaches a buffer, so `capture()` feeds it to the stream.
- **Tasks that end the process** - `exit()` and a fatal error skip `finally`, so
  the first task registers `PromptyRunningTasks::end()` as a shutdown function. It stops the
  spinners, ends the streams from the innermost out, then shows the cursor,
  because an open stream captures that sequence. `TaskEndTest` runs each case
  in a pseudo-terminal.
- **Configuration** - `PromptyConfig` holds every value, its default and its
  check, and never changes. `with()` checks the values it is given and returns
  a new object, so a rejected value changes nothing. `PromptySettings` holds
  the object in force: `configure()` calls `apply()`, and `run()` calls
  `override()` and `restore()`. Both pass their arguments to `with()` by
  position, so the 3 signatures keep the same options in the same order, which
  `PromptySettingsTest` checks. Never keep a `PromptyConfig` across a call that
  can change it: read `$this->settings->current()` again.
- **Runtime** - `PromptyRuntime` creates the settings, the terminal, the text,
  the style, the output, the layout, the banner and the notes. It holds the
  answers of the flow, `$hasDrawn`, the input stream, the handler for rejected
  answers and the exceptions `throwDrawn()` threw. `Prompty` takes one in its constructor, and
  `PromptyTestTrait` builds one per test instance.
- **Text and style** - every caller text goes through `PromptyText::printable()`
  or `PromptyStyle::styled()` before it is drawn. `PromptyText` also measures
  and wraps. `PromptyStyle` reads the configured colors, symbols and labels.
- **Display** - the classes in `src/Display/` turn values into rows, and print
  nothing. They take the depth and `$open` as arguments and keep no state of a
  flow. `PromptyLayout` draws the gutter and every row that controls and tasks
  share, `PromptyBanner` the intro and outro, and `PromptyNote` a note. All 3
  are on the runtime. `PromptyFrame` holds what `PromptyTable` and `PromptyBox`
  share, and `table()` and `box()` create those. `PromptyFlowTree` renders a
  section, and `PromptyControl` the legend.
- **Step context** - `PromptyStepContext` tells a control or a task about the
  step it runs in, and answers neutrally outside a flow. Its docblocks also say
  what a step of a flow answers. `label()` makes the label printable, so an
  override has to call it. `walkFlow()` passes `PromptyInterimStepContext`, which
  reads the context array and calls the instance.
- **Widgets in callbacks** - a widget that a callback of a step calls gets the
  neutral context. It draws at the top level, ignores the back key, and doesn't
  mark the step as asked or settle its connector.
- **Output** - `PromptyOutput::write()` is the only way to the output target.
  `printLines()` and `clearRows()` count the rows on screen, except captured
  ones. `drawTo()` pins a target for 1 draw, and `mute()` drops printed lines
  during a replay. `captureWith()` attaches a `PromptyCapture`, which takes
  each write or names its target. A build without `tasks` keeps that abstract
  class and never extends it.
- **Terminal sessions** - `PromptyTerminal::begin()` returns `TRUE` to the
  caller that owns the session, and only that caller calls `finish()`. A flow
  and a standalone control begin one, so a widget called inside a callback
  leaves raw mode as it is. It still draws at the top level, because only a step
  gives it a depth. A task never begins one: it calls `suspend()` before its
  action, and `resume()` after it when `suspend()` returned `TRUE`. A flow or a
  control inside that action begins a session of its own. Every `stty` call goes through `stty()`, which
  `PromptyTerminalTest` overrides.
- **Flow builder** - `Prompty::flow()` returns a `PromptyFlow`. Its widget
  methods take the step key first, then the static widget's arguments; a
  `\Closure` given for a value argument runs with the answers when the step
  is reached. `when()` sets a condition, and `run()` takes the per-flow
  options. The builder can't reach `Prompty`'s protected members, so `flow()`
  hands it a closure that calls `runFlow()`.
- **Step arrays** - the builder compiles to lists of step arrays:
  `__key`/`__call`/`__children`/`__condition`/`__numbered` for a step,
  `__section` and `__note` for the keyless kinds. `walkFlow()` walks them.
- **Flow runner** - `PromptyFlowRunner` runs a flow around its walk: it checks the
  steps, overrides the configuration, owns the terminal session, draws the
  messages and walks again after a step back. `runFlow()` creates one per flow and
  hands it a closure that calls `walkFlow()`.
- **Flow tree** - `PromptyFlowTrait` walks 1 level of steps. The tree traits
  add `children()`, `end()`, `unnumbered()`, `section()`, `note()` and
  `add()` to the builder, and nesting, connectors and numbering to the walk.
  `PromptyFlowTrait` calls them only through seams: `placeStep()`,
  `drawEntry()`, `assertEntry()`, `skipSteps()` and `walkChildren()` in
  `PromptyBase`, `assertClosed()` and `emptyScopeMessage()` in
  `PromptyFlowBase`. The seams of the walk delegate to `PromptyFlowTree`, which
  decides which steps are due, numbers them, renders sections and notes and holds
  the open connectors. It takes the answers as an argument, prints nothing and
  never calls the walk.
- **Unnumbered steps** - `PromptyFlow::unnumbered()` sets `__numbered` to
  `FALSE`. The step takes no number, `PromptyFlowTree::dueCount()` leaves it out of the
  total, and its children walk with numbering off.
- **Skipped steps** - a step skipped by its condition answers `NULL`, and so
  does every step under it (`skipSteps()`). A condition tested ahead of its step
  gets the same `NULL`s in a copy of the answers, and `settle()` gives one to
  each child of the answered step, so no condition reads a missing key. Step
  back keeps `NULL`s out of its previous answers, so a replay never mistakes one
  for a cancellation.
- **Failed flows** - `PromptyFlowRunner` catches an exception from the walk, draws the
  `failed` banner when the flow has printed rows, and rethrows.
- **Drawn failures** - a discovered or default answer that fails `required` or
  `validate` draws `PromptyLayout::failed()` in `assertAnswer()`, then throws.
  That exception and a task's rethrown one go through
  `PromptyRuntime::throwDrawn()`, which records them in the WeakMap that
  `isDrawn()` reads. The record belongs to 1 runtime, so to 1 instance.
- **Defaults** - a widget's `default` is what it shows pre-filled, what
  <kbd>Enter</kbd> accepts and its non-interactive answer. In `text` and
  `suggest`, the first printable key replaces an untouched default
  (`PromptyInputBuffer::edit()`); an answer replayed by stepping back is
  edited, not replaced. `placeholder` is a hint and never an answer.
- **Step providers** - `PromptyFlow::add()` takes a `PromptyStepInterface`;
  its `widget()` and `arguments()` are asked when the step is reached.
- **Sections** - `drawEntry()` draws a section only when a step in its group
  (the steps up to the next section) renders, and stores no result. Top
  level only.
- **Notes** - the static `note()` prints. A flow note is a `PromptyFlow::note()`
  entry that `drawEntry()` draws at its depth; it stores no result. A closure
  message or type resolves against the answers in `entryLines()`, so `run()`
  checks only a string type up front.
- **Tree rendering** - nested children use bar connectors; `open` array
  tracks continuing siblings.
- **Widget signatures** - all 5 widgets share one parameter order, and any
  new widget follows it:

  ```
  label, [options], default, [placeholder], description, [hints], [scroll],
  [order], [cancel_on_no], help, discovered, transform, required, validate
  ```

  Bracketed parameters appear only where they apply: `options` and `scroll`
  on `select`/`multiselect`/`suggest`, `hints` on `select`/`multiselect`,
  `placeholder` on `text`/`suggest`, `order` on `multiselect`,
  `cancel_on_no` on `confirm`. `help`,
  `discovered`, `transform`, `required` and `validate` are common to
  every widget.
  `required` sits between `transform` and `validate` because it runs between
  them. `pause` has no answer to resolve, so it takes only `label`,
  `description`, `help` and its own `enter_only` and `erase`.
  Callers pass `label` positionally and everything else by name, so the order
  matters to the signature, not to call sites. Each `PromptyFlow` widget
  method takes `key` first, then the same parameters. `addWidget()` takes the
  class of the control, or a closure for a task.

### Assembled `Prompty.php`

Edit `src/`, never the root `Prompty.php`. The root file is a git-ignored build
output of `composer build`: never commit it, and never tell a consumer to fetch
it from the repository. `release.yml` builds it from `src/` at the tag.
`scripts/build.php` joins every file in `src/`: `Prompty.php` first, then the
others by path, with each class after the class it extends. It fails when a file
doesn't hold exactly 1 declaration, when a declaration names a trait, an
interface or a parent that `src/` doesn't have, or when `MODULES` and the tags
differ.
`Prompty` comes first, because `embed.php` takes the license header from the
first class. A parent comes before its child, because PHP declares a class early
only after its parent. Run `composer dump-autoload` after you add or
move a file.

`composer build` also writes every release file to the git-ignored `build/`,
through `scripts/build-release.php`, which empties the directory first. The
release workflow publishes from there. A call of `scripts/build.php` with paths,
or with `--edition` or `--modules`, leaves `build/` alone, so the tests and the
recorder pass paths. `--version` is the only way to imprint a version.

Each class file and payload has a `// Bundle:` line with its version, edition,
modules and rebuild command. `embed_bundle_line()` in `embed.php` is the only
code that writes it, from the class file, the modules and the mode alone, so
`embed.php --check` can rebuild it. A class file without the line gets none.

A local root file can be stale, so whatever loads it rebuilds it first:
`composer lint`, `FunctionalTestCase::setUpBeforeClass()` and
`scripts/update-assets.php`. Run `composer build` yourself before `embed.php`,
`starter.php`, a playground script or `update-assets.php --record`. Extend
`FunctionalTestCase` in a test that loads the root file.

`composer build -- --edition=<name>` or `-- --modules=<list>` builds some of the
modules into `.artifacts/build/`, which is git-ignored. The `--` is required:
Composer drops an option before it. `embed.php` holds the 1 resolver
(`embed_modules_resolve()`), the code that removes modules
(`embed_source_reduce()`) and the editions (`EMBED_EDITIONS`). A script that needs
them loads `scripts/lib/embed-library.php`, which gives it the functions without
running the embedder. Never copy that logic.

A re-embed keeps the modules the marker lists. When a public API class in the
script has a method that is now in a module the marker does not list,
`embed_modules_dropped()` finds it
and `embed.php` stops until `--with` or `--without` names that module. Moving
code into a new module therefore needs no change to `embed.php`.

`embed.php --check --sums` compares `embed.php` and `Prompty.php` with
`SHA256SUMS`, then rebuilds the payload from the marker's mode and modules and
compares the bytes. Read `THREAT-MODEL.md` S2 before changing it.

### Release assets

`scripts/lib/release.php` is the only list of the assets.
`scripts/build-release.php` builds them and `SHA256SUMS`,
`scripts/check-release.php` rejects a missing or extra one, and `release.yml`
reads the names from `SHA256SUMS`. Never write asset names into the workflow. The `Check embed release` job in `test-php.yml`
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

### Scripts

Every file directly in `scripts/` is a script to run, listed in
`scripts/README.md`. `scripts/lib/` holds what several scripts load, and
`scripts/recorder/` what only `update-assets.php` uses. A new script loads
`lib/script.php` and ends with `run_script(main(...), $argv)`. To change what a
recording types, edit its file in `scripts/recorder/sessions/`.

### Playground

`playground/` holds runnable demos named `NN-topic-name.php`, numbered in
README order: `01`-`02` widgets, `03` notes, tables and boxes, `04` tasks,
`05` flows, `06` answer sources, validation and transforms, `07` long lists
and the legend, `08` configuration, `09` the bundles in `build/`. Related demos
share 1 script whose sections run top to bottom; a script never branches on a
flag to pick what it shows. `CONTRIBUTING.md` lists what each one shows and
which accept `--no-unicode` / `--no-ansi`.

### Method order

`PromptyBase` groups its methods by concern: lifecycle, then the public API
(configuration, output, text helpers), then the seams it implements. A trait holds its public methods first, then its helpers.
Add a method to its group. A boolean method about state is named `is*`.

### Where new code goes

- **A public method** - in the trait of its module, declared and documented in
  the module's interface. A module that
  keeps no state needs no trait: put the method in `Prompty` with a module tag
  and its documentation, as the widgets do.
- **A renderer** - in the class of `src/Display/` that draws the same thing. It
  returns rows, and passes caller text through `printable()` or `styled()`.
- **A control** - a class in `src/Control/` that extends `PromptyControl`, with
  the tags `@prompty-internal`, `@prompty-module` and `@prompty-requires`. Its
  widget is a tagged method of `Prompty`.
- **A module** - a folder named after it, its traits and interfaces tagged, each
  added to the `use` and `implements` lists of the composed class, and its name
  in `Prompty::MODULES`.
- **A configuration option** - a property, a constructor parameter, a `with()`
  parameter and a `toArray()` entry in `PromptyConfig`, then a parameter in the
  same place in `configure()` and `run()` and in the interfaces that declare
  them.
- **A seam** - in `PromptySeams`, or in `PromptyFlowBase` for the builder, with
  a row in `PromptyModulesTest`.

## Demo content

All example content - playground demos, `starter.php`, README snippets, recorded
assets - uses the kitchen-order theme defined in
`.claude/demo_content_reference.md`, and contains no software, product or
technology references. Take vocabulary from that file rather than inventing it;
if a demo needs a concept it does not cover, add it there first.

## Commands

```bash
composer build         # Assemble Prompty.php from src/, and the release files in build/
composer lint          # Build + PHPCS + PHPStan + Rector dry-run + embed check
composer lint-fix      # Rector + PHPCBF
composer test          # PHPUnit (no coverage)
composer test-builds   # Unit tests per edition and per module
composer test-coverage # PHPUnit with coverage
composer reset         # rm vendor/, composer.lock
```

## Code Quality

1. **PHPCS** - Drupal standard, DrevOps standard + strict types (`phpcs.xml`)
2. **PHPStan** - Level 9 (`phpstan.neon`)
3. **Rector** - PHP 8.3 modernization (`rector.php`)

## Conventions

- `strict_types=1` in all PHP files
- Single quotes, `snake_case` locals, `camelCase` methods/properties
- A boolean property or variable is named as the yes/no question it answers, with the prefix that reads naturally: `is` (`$isTerminal`, `$is_live`), `has` (`$hasDrawn`, `$has_killswitch`), `was` (`$was_called`), `should` (`$should_proceed`), `use` / `show` for settings (`$useAnsi`, `$showLegend`). Public named arguments (`unicode`, `legend`, `erase`, ...) keep their option names.
- Files end with newline

## Testing

- Namespace: `AlexSkrypnyk\Prompty\Tests\Unit\Prompty`
- Base class: `PromptyTestCase` (uses `PromptyTestTrait`)
- PHPUnit 12: `#[CoversClass()]`, `#[DataProvider()]`
- Unit tests in `tests/phpunit/Unit/Prompty/`
- Tag each unit test class with the modules it calls, `#[Group('module:<name>')]`, and a method that needs more than its class. `module:base` marks a test that calls no module, `source` one that reads `src/`. `composer test-builds` skips the groups a build leaves out, through `tests/phpunit/bootstrap-build.php`. A data row that needs 1 more module than its test goes inside `if (Prompty::has('<name>'))` in the provider
- Functional tests in `tests/phpunit/Functional/` - these run `scripts/build.php`, `embed.php`, `starter.php` and the scripts in `tests/phpunit/Fixtures/` in real subprocesses, the fixtures in a pseudo-terminal
- Autoload: classmap (no PSR-4)

## Releasing

`RELEASING.md` describes how to release: the pushed tag that starts a release,
the assets `release.yml` publishes and the environment and secrets it needs.
When asked to release a version, follow it. Update it in the same change as
any release workflow.

Every job that publishes a release uses the `release` environment, which only
version tags can deploy to and a reviewer must approve. Keep it that way in any
new or changed release workflow.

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

2. Find the tag of the latest template release:

   ```bash
   gh release view --repo AlexSkrypnyk/scaffold --json tagName --jq .tagName
   ```

3. Download the skill of that release, with `TAG` replaced by the tag from
   step 2. A published release can't change, so the skill is the one that
   release shipped:

   ```bash
   curl -fsSL https://raw.githubusercontent.com/AlexSkrypnyk/scaffold/refs/tags/TAG/.scaffold/skills/update-consumer-scaffold/SKILL.md -o .claude/skills/update-consumer-scaffold/SKILL.md
   ```

   The `-f` flag makes curl fail on an HTTP error instead of writing the error
   body into `SKILL.md`. If the download fails, stop; do not invoke the skill.

4. Invoke the `update-consumer-scaffold` skill and follow its steps.

The skill directory is fetched on demand and is git-ignored; it is not committed
to the project.
