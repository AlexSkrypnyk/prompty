# Contributing

Thanks for helping with Prompty. This guide covers local setup, the checks and tests every change passes and the playground demos. [`RELEASING.md`](RELEASING.md) covers releases. To report a bug or send a change, see [Submit a change](#submit-a-change).

## Requirements

You need PHP 8.3 or later and Composer. CI runs the suite on Ubuntu with PHP 8.3, 8.4, 8.5 and 8.6, with both the latest and the lowest dependency versions. It also runs it with PHP 8.4 on macOS 26 and Windows Server 2025. A change that needs PHP newer than 8.3 fails CI.

`composer.lock` isn't committed, so a fresh clone resolves dependencies from scratch.

## Setup

Clone the repository, install its dependencies and build the single-file library:

```bash
git clone https://github.com/AlexSkrypnyk/prompty.git
cd prompty
composer install
composer build
```

## Commands

The project's commands run through Composer:

| Command                     | What it does                                          |
|-----------------------------|-------------------------------------------------------|
| `composer build`            | Assembles `dist/Prompty.php`, and writes the other release files to `dist/`.     |
| `composer lint`             | Runs `composer build`, then runs PHPCS, PHPStan, Rector in dry-run mode and the embedded playground demos check. |
| `composer lint-fix`         | Rector, then PHPCBF. Fixes what can be fixed.          |
| `composer test`             | PHPUnit without coverage.                              |
| `composer test-builds`      | The unit tests against each edition, and each module.  |
| `composer test-coverage`    | PHPUnit with coverage, written to `.logs/`.            |
| `composer reset`            | Removes `vendor/` and `composer.lock`.                 |

`composer reset` only deletes files. Run `composer install` after it to restore a working tree.

## Code quality

`composer lint` runs `composer build` and 4 checks, and CI runs it on every change:

- **PHPCS** - the Drupal standard plus DrevOps rules, with `strict_types` required in every file. Config in [`phpcs.xml`](phpcs.xml).
- **PHPStan** - level 9. Config in [`phpstan.neon`](phpstan.neon).
- **Rector** - PHP 8.3 modernization plus the dead-code, code-quality, coding-style, type-declaration and PHPUnit code-quality sets. Linting runs it in dry-run mode. Config in [`rector.php`](rector.php).
- **Embedded demos check** - embeds a demo with each edition and fails if the copy prints anything different from the original. See [The embedded demos](#the-embedded-demos).

CI fails when coverage drops below a threshold: 80% by default, or the value of the `CI_CODE_COVERAGE_THRESHOLD` repository variable. New code needs tests.

## Conventions

Follow these code conventions:

- `declare(strict_types=1)` at the top of every PHP file.
- Single quotes for strings, unless the string contains a single quote.
- `snake_case` for local variables and method arguments; `camelCase` for method names and class properties.
- Every file ends with a newline.

Consumers get the library as 1 file with no dependencies, by design. A change that requires them to ship a file besides `Prompty.php` needs a strong reason.

## Library source

The source is `Prompty.php` in the root and the files in `src/`, with 1 class or interface per file. `Prompty.php` is the main class, and every other file is in the folder of its module. 4 more folders hold what the modules share. `src/Core/` has the configuration and the objects that hold it. `src/Terminal/` has raw mode and output, `src/Text/` has wrapping and styling, and `src/Display/` has the classes that render rows. The build reads every folder in `src/`, so it accepts a file in any of them. All the files share 1 namespace. Start the name of every class and interface with `Prompty`, and give its file the same name. `embed.php` removes the namespace, so the prefix keeps the names apart from the ones in a consumer's script. The build rejects any other name. `composer build` assembles the source into `dist/Prompty.php`, which is git-ignored. Consumers download the copy that the release workflow builds from the source at the tag. The root `Prompty.php` doesn't work without `src/`.

The source files hold no license notice, because the Composer package includes `LICENSE`. The files that people embed or download open with a header: the title of the library and the notice. `scripts/build.php` replaces the summary of the `Prompty` docblock with that header, and `embed.php` keeps it. To change the text, edit `FILE_HEADER` in `scripts/build.php`. Keep the summary in the root `Prompty.php` on 1 line, or the build fails.

Scripts call 2 classes. `Prompty` holds the static methods, and `PromptyFlow` the methods that build a flow. Both are final and extend nothing, so a script can call Prompty above the code that `embed.php` adds. Each method of a module names that module in its docblock:

| Module        | Folder         | In `Prompty`          | In `PromptyFlow`                 |
|---------------|----------------|-----------------------|----------------------------------|
| `input`       | `src/Control/` | No public method      | None                             |
| `text`        | `src/Control/` | `text()`              | `text()`                         |
| `textarea`    | `src/Control/` | `textarea()`          | `textarea()`                     |
| `password`    | `src/Control/` | `password()`          | `password()`                     |
| `number`      | `src/Control/` | `number()`            | `number()`                       |
| `select`      | `src/Control/` | `select()`            | `select()`                       |
| `multiselect` | `src/Control/` | `multiselect()`       | `multiselect()`                  |
| `suggest`     | `src/Control/` | `suggest()`           | `suggest()`                      |
| `path`        | `src/Control/` | `path()`              | `path()`                         |
| `confirm`     | `src/Control/` | `confirm()`           | `confirm()`                      |
| `pause`       | `src/Control/` | `pause()`             | `pause()`                        |
| `flow`        | `src/Flow/`    | `flow()`              | The class and its other methods  |
| `tasks`       | `src/Task/`    | `task()` and `progress()` | `task()` and `progress()`    |
| `table-box`   | `src/Display/` | `table()` and `box()` | None                             |

A control is a widget that waits for a key: `text`, `textarea`, `password`, `number`, `select`, `multiselect`, `suggest`, `path`, `confirm` and `pause`. Each control has its own class in `src/Control/`, such as `PromptyTextControl`. Every control extends the abstract `PromptyControl`, which checks the answer, reads the keys and draws the lines around the input. `select`, `multiselect` and `suggest` extend it through `PromptyOptionsControl`, which adds the scrolling list and its filter. `path` extends the control of `suggest`, and its suggestions are the entries of a directory. `PromptyKeyReader` turns the bytes of the input into key names, and `PromptyInputBuffer` holds the text typed into `text`, `number`, `suggest`, `path` and a filter. `password` uses `PromptyMaskedBuffer`, which draws the same text as a mask, and `textarea` uses `PromptyTextareaBuffer`, which lays the text out in rows. `PromptyEditor` opens the text of `text` and `textarea` in the user's own editor. The widget method in `Prompty` passes its arguments by name to `Prompty::ask()`, which creates the control and calls its `ask()` method. A control declares the parameters that only its widget has, and passes the others on to `PromptyControl` through `...$shared`. A control lists its keys for the legend in `legendKeys()`.

A control asks a `PromptyStepContext` about the step it runs in: its depth, its number, the earlier answers and stepping back. A flow passes a subclass, `PromptyFlowStep`, that knows the step. A widget method passes the neutral `PromptyStepContext`, so a widget that a callback calls leaves the step around it alone.

`PromptyFlow` only collects the steps. When the flow runs, `PromptyFlowRunner` checks the steps, walks them in order and stores the answers. It asks `PromptyFlowTree` which steps are due and how the tree looks, and `PromptyStepBack` which step to reopen. Each run has its own runner, so a step can run another flow.

The classes in `src/Display/` turn values into rows and print nothing. `PromptyLayout` draws the gutter, the labels and the other rows that controls and tasks share. `PromptyBanner` draws the intro and the outro, and `PromptyNote` draws notes. `PromptyTable` and `PromptyBox` extend `PromptyFrame`, which draws their borders.

The classes in `src/Task/` run a task. `PromptyTask` runs 1 action and draws its label, output and result. It takes the runtime and a step context, then the arguments of `Prompty::task()` in the same order. `PromptyProgress` extends it to run the action for each item and draw a bar. `PromptyRunningTasks` holds what nested tasks share: the open streams in `PromptyTaskStreams`, the spinner in `PromptySpinner` and the cursor. It ends the tasks when the process exits.

The methods in `Prompty.php` and `src/Flow/PromptyFlow.php` hold their own documentation. The library has 1 interface, `PromptyStepInterface` in `src/Flow/`, which applications implement. It has no traits.

Code without a module tag is in every build. It calls no module, because a build can leave out any of them.

Each class of a module names the module in its docblock with `@prompty-module`. A module that calls another one lists it with `@prompty-requires` in its class. `Prompty::MODULES` lists every module in order.

A class that scripts never call has the `@prompty-internal` tag in its docblock, as `PromptyFlowRunner`, `PromptyFlowTree`, `PromptyFlowStep`, `PromptyStepBack`, every control and every class in `src/Core/`, `src/Task/`, `src/Terminal/`, `src/Text/` and `src/Display/` do. `embed.php --compact` shortens the names of its public methods, properties and constants, and of the parameters that no call passes by name. A name stays as it is when a class without the tag makes it public. A class without the tag counts as public API, so a forgotten tag makes compact files larger but breaks no script.

A method can have a module of its own. When its docblock has `@prompty-module`, a build without that module leaves out the method, its docblock and its attributes. The class keeps its other methods. `Prompty::text()` and `Prompty::table()` are 2 examples.

A call to a method that the build leaves out throws an exception that names the module. The names come from the `MISSING` constant in `Prompty` and `PromptyFlow`. It's empty in the source, and `embed.php` fills it when it reduces a build, so don't edit it.

To change the library:

1. Edit `Prompty.php` or the files in `src/`. If you add a public method, put it in `Prompty` or `PromptyFlow` with a module tag and its documentation. If you add a module, put its files in their own folder and add the module to `Prompty::MODULES`. If you add a control, extend `PromptyControl`, tag the class with `@prompty-internal`, put it in `src/Control/`, and add its widget method to `Prompty` and its step method to `PromptyFlow`, both with a module tag. The build finds every file in `src/` by itself. It puts `Prompty.php` first and the other files in the order of their paths, with each class after the class it extends.
2. If you added or moved a file, update the autoloader:

   ```bash
   composer dump-autoload
   ```

3. Assemble `dist/Prompty.php`:

   ```bash
   composer build
   ```

4. Commit your change to `Prompty.php` and `src/`. Git ignores `dist/`.

### The release files

`composer build` also writes the files of a release to `dist/`, which is git-ignored: each edition with its minified copies and payloads, `embed.php`, `starter.php`, `PromptyTestTrait.php` and `SHA256SUMS`. The release workflow runs the same script and publishes the files from `dist/`. Each build replaces every file in the directory.

A local build reports the version `development`. To build the files of a version, check out its tag and pass the version:

```bash
composer build -- --version=2.0.0
```

Every class file and payload has a `// Bundle:` line that names its version, edition, modules and the command that builds it again. `scripts/build.php` writes the line into `dist/Prompty.php`, and `embed.php` writes it into every file it derives from that file. To compare the bundles on screen, run [`playground/09-bundles.php`](playground/09-bundles.php).

### Editions and other builds

A build can hold some of the modules. To build a named edition or a set of your own, pass `--edition` or `--modules` after `--`:

```bash
composer build -- --edition=slim
composer build -- --modules=input,text,pause
```

Composer drops an option that comes before `--` without a message, and `composer build` then builds every module. These builds go to `.artifacts/build/slim/Prompty.php` and `.artifacts/build/custom/Prompty.php`, which are git-ignored. To write elsewhere, add the directory that holds `Prompty.php` and `src/`, and an output path. None of these builds change `dist/`.

The functions that resolve modules are in `embed.php`, because it ships as 1 file. `scripts/build.php` loads them from there, so a build and an embed of the same modules hold the same code. The editions are in the `EMBED_EDITIONS` constant of `embed.php`.

Unit tests load the root `Prompty.php` and `src/`. The functional tests and the playground load `dist/Prompty.php`. `composer lint` and the functional tests build it again on each run, so they never use an old copy. Before you run a playground script yourself, run `composer build`.

`embed.php` and `starter.php` load the `Prompty.php` beside them. In a clone, run `dist/embed.php` and `dist/starter.php`, because the root `Prompty.php` holds only 1 class of the library.

## Tests

The tests and their fixtures live in 3 directories:

```text
tests/phpunit/Unit/Prompty/   Unit tests, driven through PromptyTestTrait.
tests/phpunit/Functional/     Runs build.php, the files in dist/ and fixtures as subprocesses.
tests/phpunit/Fixtures/       Scripts the functional tests run.
```

Unit tests extend `PromptyTestCase` and use `PromptyTestTrait` to feed keystrokes from a memory stream, so they need no terminal. Functional tests run subprocesses. They're slower, but they catch what unit tests can't, such as an embedded script that no longer parses. `TerminalInputTest` runs a fixture in a pseudo-terminal to test keys that arrive over time, and skips itself on PHP builds that can't open one.

`embed.php` must produce the same bytes on every PHP version, so a consumer's embed matches the release's `.payload` assets. `EmbedIntegrityTest` minifies `tests/phpunit/Fixtures/EmbedSource.php` on each PHP version in CI and compares the result with the committed `EmbedSource.min.payload` and `EmbedSource.compact.payload`. After a deliberate change to the minifier, regenerate both:

```bash
php embed.php --source tests/phpunit/Fixtures/EmbedSource.php --payload tests/phpunit/Fixtures/EmbedSource.min.payload
php embed.php --compact --source tests/phpunit/Fixtures/EmbedSource.php --payload tests/phpunit/Fixtures/EmbedSource.compact.payload
```

`EmbedIntegrityTest` also runs `tests/phpunit/Fixtures/embed-source-calls.php` against the fixture and both minified copies, and fails if their results differ. When you add a construct to `EmbedSource.php`, call it from that script.

`PackageTest` checks the exact list of files in the Composer package, then installs the package and loads every class. `.gitattributes` leaves every root path out of the package unless a `-export-ignore` line keeps it. To add a root path to the package, add that line and list the path in `ROOT_FILES` of the test.

`PayloadSizeTest` sets a ceiling, in bytes, for the payload of each edition in each mode, and fails when a payload is 1 byte over. The ceilings are in its `CEILINGS` constant, and each one is the exact size of the payload, with no headroom. When a change needs more bytes, raise the ceiling in the same pull request. When a change saves bytes, lower it to the new size, so a later change can't use them up unnoticed. To see the sizes, run `composer build`.

The ceilings count the 19 bytes of the `__PROMPTY_VERSION__` token and the word `development` in the bundle line. A release replaces both with its version, so a released payload differs from these sizes by the difference in length.

`composer test-builds` runs the unit tests against `full`, `slim` and `output`, then against each module on top of only the modules it needs. A module that calls another one without `@prompty-requires` fails its own run. To test some of them, pass their names after `--`, as in `composer test-builds -- slim tasks`.

Tag every unit test class with the modules it calls, as in `#[Group('module:text')]`. When 1 method needs more modules than the rest of its class, tag the method too. A build skips the tests of the modules it leaves out, so a missing tag fails `composer test-builds`. Tag a test that calls no module with `module:base`, and a test that reads the source files with `source` as well. PHPUnit runs the data providers of skipped tests, so build the library's objects in the test.

Use data providers where you can. Name the provider `dataProvider<Something>` and put it *after* the test method it feeds.

Arguments after `--` go to PHPUnit. To run 1 file or filter by test name:

```bash
composer test -- tests/phpunit/Unit/Prompty/PromptyRenderTest.php
composer test -- --filter testRenderIntro
```

## Playground

The [`playground/`](playground) directory holds runnable demos. Each filename starts with a numbered `NN-topic-` prefix that follows the order of the pages in [`docs/`](docs/README.md), so demos on the same topic sort together. Every script runs its sections in order, top to bottom. Run one to see a change in a real terminal:

| Script                         | Shows                                                                                      |
|--------------------------------|--------------------------------------------------------------------------------------------|
| `01-widgets.php`               | Each widget type standalone, one after another.                                            |
| `02-widgets-text.php`          | Text widget variants.                                                                      |
| `02-widgets-textarea.php`      | Textarea widget variants: a default, scrolling text and an answer with newlines.           |
| `02-widgets-editor.php`        | Text and textarea widgets that open in your own editor.                                    |
| `02-widgets-password.php`      | Password widget variants, and a rejected value that stays hidden.                          |
| `02-widgets-number.php`        | Number widget variants, and a rejected value outside the limits.                           |
| `02-widgets-select.php`        | Select widget variants.                                                                    |
| `02-widgets-multiselect.php`   | Multiselect widget variants.                                                               |
| `02-widgets-suggest.php`       | Suggest widget variants, from a list and from a closure.                                   |
| `02-widgets-path.php`          | Path widget variants, on the files in `playground/menus/`.                                 |
| `02-widgets-confirm.php`       | Confirm widget variants.                                                                   |
| `02-widgets-pause.php`         | Pauses that wait for any key or for Enter only, or erase the message.                      |
| `03-output.php`                | Notes of each type, standalone and in a nested flow, then summary tables and titled boxes. |
| `03-output-embed.php`          | Tasks, a table and a box with no questions. The embedder is tested against it.             |
| `04-tasks.php`                 | Tasks behind a spinner, and tasks streaming a child process's output.                      |
| `04-tasks-nested.php`          | Streamed tasks nested 1, 2 and 3 levels deep, then a nested failure.                       |
| `04-tasks-progress.php`        | Progress bars that finish, run inside a streamed task, fail and have no items.             |
| `05-flows.php`                 | A linear flow with descriptions, hints and help, ending on a No that cancels it.           |
| `05-flows-nested.php`          | A nested flow with conditionals, 3 levels deep.                                            |
| `05-flows-steps.php`           | Earlier answers as arguments, sections, an unnumbered task, a step provider and failures.  |
| `05-flows-step-keys.php`       | What a step key becomes, and which are turned down.                                        |
| `05-flows-scope.php`           | Several flows, and how long a flow's own configuration lasts.                              |
| `05-flows-embed.php`           | The flow the embedder is tested against.                                                   |
| `06-answers-values.php`        | Where an answer comes from, and what each source is held to.                               |
| `06-answers-validate.php`      | `validate` and `required` rejecting answers, in widgets and a flow.                        |
| `06-answers-transform.php`     | A transform rewriting each widget's answer, and a wrong return type.                       |
| `06-answers-timeout.php`       | Prompts that count down and take their default, alone and in a flow.                       |
| `06-answers-control-chars.php` | What a control character in a value draws as.                                              |
| `07-display.php`               | Long lists that scroll, have headings or filter as you type, then the key legend.          |
| `07-display-plain.php`         | Every widget, a note, a table and a flow in plain mode.                                    |
| `08-config.php`                | What `configure()` accepts, how a flow adds to it, what it turns down.                     |
| `09-bundles.php`               | The bundles in `dist/`: pick some, and answer the same questions in each one.              |
| `09-bundles-questions.php`     | 1 order with 3 questions, a task and a table, asked with any class file.                   |

To run a demo on the current source:

```bash
composer build
php playground/05-flows-nested.php
```

To try 1 bundle, pass its path to `09-bundles-questions.php`. The output shows what the bundle leaves out, such as the task and the table in `slim`:

```bash
php playground/09-bundles-questions.php dist/Prompty.slim.min.php
```

Every demo except `07-display-plain.php` and the `09-bundles` pair accepts `--no-unicode` and `--no-ansi` to force a display mode:

```bash
php playground/05-flows.php --no-unicode --no-ansi
```

`02-widgets-pause.php`, `03-output.php`, `04-tasks.php`, `04-tasks-nested.php`, `04-tasks-progress.php`, `05-flows.php`, `05-flows-nested.php` and `05-flows-steps.php` also accept `--no-interaction`, which switches on [non-interactive mode](docs/answers.md#non-interactive-mode). In that mode, tasks print without redrawing and pauses continue without a key.

CI runs every demo on each PHP version it tests, with 10 <kbd>Enter</kbd> presses as input. Each <kbd>Enter</kbd> accepts a default, and the end of the input cancels any widget still waiting. A demo fails the run when it exits with an error or writes to stderr.

### The embedded demos

Consumer scripts run an embedded copy of Prompty, so that copy has to keep working. `05-flows-embed.php` is the demo that tests it for the `full` edition. `starter.php` tests the `slim` edition. `03-output-embed.php` asks nothing, so it tests the `output` edition. Embedding `05-flows-embed.php` writes `05-flows-embed.dist.php`, which carries the class inline and runs from any directory. To build the copy and run both versions:

```bash
composer build
php dist/embed.php --no-verify \
  playground/05-flows-embed.php playground/05-flows-embed.dist.php
php playground/05-flows-embed.php
cp playground/05-flows-embed.dist.php ~/order.php
php ~/order.php
```

Both versions render the same flow, so any difference between them is an embedder bug. Edit `05-flows-embed.php` only. The built copy is git-ignored, so build it when you need it.

2 things catch a difference between the pair:

- `composer lint` runs [`scripts/check-embed.php`](scripts/check-embed.php). For each edition, it embeds the script into a temporary path in both modes, `min` and `compact`. It runs each copy and the original with every answer set through the environment and fails if their output differs. The failure prints both outputs.
- The asset recorder captures the embedded copy answering its prompts in `scripts/assets/flow-embed.svg`. The documentation doesn't show that SVG. A change in what the embedded script draws shows up as a diff in its frames, and a text comparison can't catch that kind of change.

## Demo content

Every example in the repository uses 1 kitchen-order theme, with no software or technology references. That covers the playground scripts, `starter.php`, snippets in `README.md` and `docs/` and recorded assets. [`.claude/demo_content_reference.md`](.claude/demo_content_reference.md) defines the vocabulary.

Take labels, keys and hints from that file. If a demo needs a concept the file doesn't cover, add the concept there first.

## Documentation layout

`README.md` holds what a new reader needs: the features, the installation, a quick start, embedding and a list of the pages. Everything else is in [`docs/`](docs/README.md), with 1 page per topic. State each fact on 1 page, and link to it from the others.

Pick the change that fits the new content:

- For a new widget, add a `##` section to [`docs/widgets.md`](docs/widgets.md):
  1. Record its 4 display variants as `widget-<name>` SVGs, as described in [Regenerating the recorded assets](#regenerating-the-recorded-assets).
  2. Put the Unicode and ANSI screenshot, `widget-<name>.svg`, directly under the heading.
  3. Write what the widget does, then add an example and the details.
  4. End the section with a `<details>` toggle that holds the grid of all 4 screenshots, as the other widgets do.
- For a new configuration option, add a row to **Available options** in [`docs/configuration.md`](docs/configuration.md#available-options). When the option needs more than its row, add a section to the page of its topic and link the row to it.
- For a new topic, add a page to `docs/`. List it in [`docs/README.md`](docs/README.md) and in the **Documentation** section of `README.md`.

Keep the **Features** list in `README.md` to 1 bullet per topic. When you rename a heading, update every link to its anchor. In a toggle, leave a blank line after `<summary>` and before `</details>`, so GitHub renders the Markdown between them.

## Regenerating the recorded assets

The SVGs under `scripts/assets/` are recorded from the playground scripts. Regenerate them after any change to rendering:

```bash
php scripts/update-assets.php
```

The command builds the files in `dist/`, then records 16 scripts in 4 flag variants each, plus the embedded copy of the flow. It runs a few recordings at a time. To record 1 asset again, run `composer build` and pass the asset's filename without `.svg`:

```bash
composer build
php scripts/update-assets.php --record widgets
```

The keys each recording presses are in [`scripts/recorder/sessions/`](scripts/recorder/sessions). When you change the prompts of a recorded demo, update its session.

The recorder needs `asciinema`, `expect`, `node` and `npm` on your `PATH`. To hide progress output, set `SCRIPT_QUIET=1`. To keep the recordings in `.artifacts/tmp/asciinema` for inspection, set `SCRIPT_KEEP_CASTS=1`.

Recording the same session twice produces the same SVG, byte for byte. After a regeneration, a clean `git status` means the rendering didn't change, and any diff is a real change. 3 design choices keep recordings reproducible, and changing any of them can break that:

- Sessions type at a fixed rate, because `expect`'s humanized typing varies its delays.
- The recorder treats the output as 1 stream and cuts a frame wherever a widget redraws. A terminal splitting a write never creates a frame.
- The recorder sets every gap between frames to 1 of 2 fixed durations before rendering, so the SVG doesn't depend on how fast the recording ran.

Recordings run a few at a time. Running every session at once stalls them enough to blur the pauses between steps into the gaps within a step.

## Submit a change

Report a bug or request a feature in [GitHub issues](https://github.com/AlexSkrypnyk/prompty/issues). Report a vulnerability privately instead, as [`SECURITY.md`](SECURITY.md) describes.

To submit a change, open a pull request against `main`. A security fix for 1.x goes against the `1.x` branch, until 28 February 2027. A pull request merges after it meets these requirements:

- `composer lint` reports no errors.
- `composer test` passes, and coverage stays at or above the threshold in [Code quality](#code-quality).
- New behavior and every bug fix come with a test.

The `default-branch` ruleset requires every **PHP** test job in [`test-php.yml`](.github/workflows/test-php.yml), plus the **Lint, ubuntu-latest**, **Check embed release, ubuntu-latest** and **Test editions and modules, ubuntu-latest** checks. The last one runs `composer test-builds`. The ruleset also requires the 2 Codecov checks, and the **Audit** and **Security** checks from [`audit.yml`](.github/workflows/audit.yml). **Security** runs CodeQL on the workflows and Semgrep on the PHP code, and a new high or critical alert from either blocks the merge. **Audit** runs OpenSSF Scorecard on pushes to `main` and every week, and skips pull requests.

## Releases

Maintainers release a version by pushing its tag. Follow [`RELEASING.md`](RELEASING.md) for the setup, the steps and what the release workflow checks.

## Updating from the template

This repository comes from the [Scaffold](https://getscaffold.dev/) template, and can pull the template's latest CI workflows, linting configuration and docs.

To update, ask Claude Code to "update scaffold". Claude Code fetches the updater skill and follows it. [`CLAUDE.md`](CLAUDE.md) lists the steps it takes.
