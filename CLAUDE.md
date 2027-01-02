# CLAUDE.md

## Project Overview

Prompty is a zero-dependency, single-file PHP CLI prompt library.
Namespace: `AlexSkrypnyk\Prompty`. Key files: `Prompty.php` (the static API),
`src/` (every other class, 1 declaration per file, in 1 folder per module),
`dist/Prompty.php` (the single file consumers download from a release,
assembled from both and git-ignored), `PromptyTestTrait.php` (test helper).

`main` holds 2.x. The `1.x` branch gets security fixes only, until
28 February 2027, and has its own `CLAUDE.md` and release workflow.

## Architecture

- **Source layout** - `Prompty.php` in the root is the static API. Every other
  file is in `src/`, in the folder of its module, such as `src/Task/` for `tasks`, or in a
  folder named after what it does, such as `src/Display/`. The build reads
  every folder and takes a module from the tag alone. Folders are not
  namespaces: every file stays in
  `AlexSkrypnyk\Prompty`, because `embed.php` handles 1 namespace.

  ```text
  Prompty.php                  The static API, MODULES and VERSION.
  src/Core/                    PromptyConfig, PromptySettings and
                               PromptyRuntime.
  src/Terminal/                PromptyTerminal, PromptyOutput and
                               PromptyCapture.
  src/Text/                    PromptyText and PromptyStyle.
  src/Display/                 PromptyLayout, PromptyBanner and PromptyNote, and
                               PromptyFrame, PromptyTable and PromptyBox of the
                               `table-box` module.
  src/Flow/                    PromptyFlow, PromptyFlowRunner, PromptyFlowTree,
                               PromptyFlowStep, PromptyStepBack,
                               PromptyStepInterface and PromptyStepContext,
                               which has no module tag.
  src/Control/                 PromptyControl, PromptyInputBuffer and
                               PromptyKeyReader of the `input` module, and
                               Prompty<Name>Control of each widget.
                               PromptyEditor is in the `input` module,
                               PromptyMaskedBuffer in `password` and
                               PromptyTextareaBuffer in `textarea`.
                               PromptyOptionsControl is in the `select` module.
  src/Task/                    PromptyTask, PromptyProgress,
                               PromptyRunningTasks, PromptyTaskStreams and
                               PromptySpinner, of the `tasks` module.
  ```

- **Controls** - `text`, `textarea`, `password`, `number`, `select`,
  `multiselect`, `suggest`, `path`, `confirm` and `pause` are controls: 1 class each,
  extending the abstract `PromptyControl`. It owns the lifecycle in `ask()` and
  `readAnswer()`: transform, required and validate checks, key loop, frame,
  cancel, step back and tty. The constructor
  of a control takes the runtime, the step context and the parameters of its
  widget by name, passes the ones every control has to its parent through
  `...$shared`, and sets `$given` from the discovered value. A control overrides
  the hooks (`input()`, `press()`, `transformed()`, `display()`, `inputLines()`,
  ...). `PromptyOptionsControl` adds the scrolling list for `select`,
  `multiselect`, `suggest` and `path`.
  Its `$optionLabels` and `$listedKeys` hold the listed options, which are the
  matches when a list has a filter. `$buffer` is `NULL` in a list that takes no
  text. `$disabled` is keyed by option key, because the filter changes the
  index of an option. Ctrl+A and Ctrl+R change the listed options only.
  <kbd>Space</kbd> always toggles in `multiselect`, so its filter never
  gets one.
  The widget method in `Prompty` passes `get_defined_vars()` to
  `Prompty::ask()`, which creates the control with a neutral context and calls
  its `ask()`, and a flow step creates it with the context of the step when the
  step is reached, because the constructor reads the answers and can run a
  closure of the application. A task reads no input, so it is not a control.
- **Hidden answers** - `password` draws a mask for its input, and a mask of a
  fixed length for its answer. `display()` returns the drawn form of an answer,
  and `reported()` the form that exception messages and the handler for rejected
  answers get. Never pass an answer to either in another way. A parameter that
  holds an answer, or an array of answers or widget arguments, has
  `#[\SensitiveParameter]`, because a stack trace holds the arguments of each
  call.
- **Textarea** - <kbd>Enter</kbd> inserts a newline and
  `PromptyTextareaControl::SUBMIT_KEY` submits. `canStepBack()` is false when the
  back key is that key, so submitting wins. `PromptyTextareaBuffer::rowStarts()`
  is the only code that wraps the text: drawing, scrolling and `moveRow()` all
  use its offsets. Text goes through `PromptyText::printableLines()`, which keeps
  newlines, and `PromptyLayout` draws 1 row for each line of an answer.
- **Editor** - `PromptyEditor` opens the text of `text` and `textarea` in
  `$VISUAL` or `$EDITOR`, only with `editor: TRUE`. `readAnswer()` erases the
  control before the editor runs and draws it anew after, because an editor can
  leave the cursor on any row. `replaceInput()` takes the saved text. The back
  key wins over `PromptyEditor::KEY`. The file is closed while
  the editor runs, because Windows lets no program replace an open one.
  `remove()` is also a shutdown function, for `exit()` and fatal errors. Never
  pass `STDIN` to `proc_open()`: it drops the keys that PHP has read ahead.
  Never give `password` an editor.
- **Rejected input** - `inputError()` of a control returns the message for an
  input that has no answer, before the transform. Only `number` overrides it. A
  number that comes from anywhere goes through `PromptyNumberControl::number()`,
  and `transform` and `validate` receive an `int`.
- **Timeout** - before its key loop, `readAnswer()` calls
  `PromptyKeyReader::waitForKey()`, which redraws the control each second and
  leaves the first key unread. When the time is up, the control erases its rows
  and answers through `answerWith()`, as `ask()` does without input. A seekable
  stream holds all its keys from the start, so there a NUL byte, `KEY_TIMEOUT` of
  the test trait, stands for the wait. A terminal is not seekable, so a NUL typed
  there is a key.
- **Plain mode** - `PromptyConfig::$isPlain` is on through `plain` or `PLAIN_PROMPTS`.
  The configuration then has no colors, spacing or symbols, except the ones that
  are words, so renderers draw without a gutter. `readAnswer()` calls
  `readTyped()`, which prints `questionLines()` once and reads lines in the
  cooked mode of the terminal. A control overrides `parseLine()`, `promptText()`,
  `defaultText()` and `choiceLines()`. `submitted()` runs the checks in both
  modes. `clearRows()` does nothing, so no code may depend on a redraw.
- **Path** - `PromptyPathControl` extends the control of `suggest` and gives it
  the entries of the typed directory. `listEntries()` is the only code of the
  library that lists directories. It keeps `./` in front of a relative path,
  so PHP opens no stream wrapper, and leaves out names that `printable()`
  changes. 1 listing serves all the names typed in a directory. `transformed()`
  replaces `~`, so the input keeps it and every check gets the full path. Tests
  override `separators()` to run the Windows rules.
- **Legend** - `legendKeys()` of a control lists its keys, and
  `PromptyControl::legendLines()` draws them. It adds the back key when
  `canStepBack()` of the context is true.
- **Public API** - `Prompty` and `PromptyFlow` are final, with no parent, no
  interface and no trait, and hold the documentation of their methods. PHP
  declares such a class before it runs the file, so a script can call Prompty
  above the code it embeds. Every method of `Prompty` is static and reads
  `runtime()`, which creates the only instance on the first call. No other class
  names `Prompty` in its code: a control, a task and a flow get the runtime.
  `PromptyModulesTest` checks these rules, and that the source has no trait.
- **Internal classes** - `@prompty-internal` in a class docblock says that no
  script calls the class, and `--compact` then shortens its public methods and
  properties too. Without the tag, a class is public API, which costs bytes but
  breaks nothing. The compactor renames by name alone, so it keeps a name in
  every class when 1 public API class declares it public. Constants of an
  internal class get short names too. The parameters of a constructor keep
  theirs only when a call in the file can pass them by name, as with `new
  $control(...$arguments)`. A method that calls `get_defined_vars()` keeps the
  names of all its variables. Never give a renamed method the name of a method
  of a PHP class that the source names, such as `getMessage()`: `EmbedCompactTest`
  fails when one does.
- **Interfaces** - `PromptyStepInterface` is the only one, because applications
  implement it. It belongs to `flow`.
- **Modules** - each widget module is a method of `Prompty`, a method of
  `PromptyFlow` and its control class. `tasks` is `task()` and
  `progress()` in both classes, and the classes in `src/Task/`. `table-box` is `table()` and `box()`, and `flow` is
  `flow()` and the classes in `src/Flow/`. `input` is `Prompty::ask()` and the
  classes that read keys.
- **Module manifest** - the docblock of each class of a module, and of
  `PromptyStepInterface`, names the module with `@prompty-module`, and a class
  names the modules it calls with `@prompty-requires`, which a method can't
  have. A declaration with no tag is in every build. `Prompty::MODULES` lists
  the modules of the build in order, `base` first. Minifying strips the tags.
- **Tagged methods** - a method with `@prompty-module` in its docblock is in
  that module, whatever the module of its class. A build without the module
  loses the method with its docblock and attributes. `embed.php` and the build
  reject a tag with a name that `MODULES` doesn't list.
- **Left-out modules** - `Prompty::has()` reads `MODULES`.
  `Prompty::__callStatic()` and `PromptyFlow::__call()` pass the `MISSING`
  constant of their class to `PromptyRuntime::rejectCall()`, which throws a
  `BadMethodCallException` that names the module of a missing method. It's empty
  in the source and in a full build. `embed.php` writes the methods a reduced build
  lost into it, and keeps the ones it already lists, so never fill it by hand. A
  class that has `MISSING` is a public API class. `configure()` accepts the
  options of every module in every build.
- **Untagged code** - code with no module tag never calls a method of a module,
  because a build can leave it out. `composer test-builds` fails when it does.
- **Step back** - `PromptyStepBack` holds the journal, the previous answers and
  inputs, the replay and the requested step, and mutes the output while it
  replays. `PromptyFlowRunner` starts each step on it and reopens the requested
  one, and `PromptyFlowStep` passes it the keys and inputs of a control.
- **Singleton** - `Prompty::runtime()`, never `new Prompty()`.
- **Widgets** - `text`, `textarea`, `password`, `number`, `select`,
  `multiselect`, `suggest`, `path`, `confirm`, `pause` and `task` always run and return their answer.
- **Tasks** - `PromptyTask` runs 1 task. It takes the runtime and a
  `PromptyStepContext`, then the arguments of `Prompty::task()` in the same
  order. A flow passes the context of the step. `Prompty::task()` passes a
  neutral one, so a task called inside a callback draws at the top level and
  leaves the step around it alone. `PromptyRunningTasks::of()` returns what the
  tasks of 1 runtime share: the streams, the spinner and the hidden cursors. A
  task redraws only when its `isLive()` is `TRUE`; tests set its `isTerminal`
  property to force it. Otherwise a spinner task prints its label after the
  action, with the final symbol. A streamed task, and a task captured by a
  stream, print the label first, and so does every task in plain mode. A flow
  calls a task's action with the answers and stores its outcome as a bool. An
  action's exception draws the failure line, then is rethrown. `PromptySpinner`
  runs in a `pcntl_fork()` child.
- **Progress bars** - `PromptyProgress` extends `PromptyTask` and overrides 4
  hooks: `perform()` runs the action for each item and redraws after it,
  `frame()` draws the bar, `details()` draws no results, and `animate()` starts
  no child process, which would draw the count it was forked with. Only an
  exception fails it. A flow passes the item, then the answers, to the action.
- **Task streams** - `PromptyTaskStreams` holds the open streams, and is the
  `PromptyCapture` of the output while there is one. A stream captures echoed
  output with `ob_start()` at chunk size 1; a buffer handler can't echo, so
  `capture()` collects drawn output in `$buffer` for the handler to return.
  PHP hands that text to the handler of the stream below. Output for a stream or
  callable target never reaches a buffer, so `capture()` feeds it to the stream.
- **Tasks that end the process** - `exit()` and a fatal error skip `finally`, so
  the first task registers `PromptyRunningTasks::end()` as a shutdown function. It stops the
  spinners, ends the streams from the innermost out, then shows the cursor,
  because an open stream drops that sequence. `TaskEndTest` runs each case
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
  override has to call it. `PromptyFlowRunner` passes `PromptyFlowStep`, which
  knows the step, its place in the tree and the answers so far, and asks
  `PromptyFlowTree` and `PromptyStepBack` for the rest.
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
- **Paste** - raw mode turns bracketed paste on, and `suspend()` and `release()`
  turn it off. `readKey()` returns `paste` and `pasted()` the text, which
  `PromptyControl::paste()` ignores unless a control overrides it. `readPaste()`
  reads ahead to find an end marker inside the text, and keeps the bytes in
  `PromptyRuntime::$unread`, because the next control has its own reader.
- **Flow builder** - `Prompty::flow()` returns a `PromptyFlow`. Its widget
  methods take the step key first, then the static widget's arguments; a
  `\Closure` given for a value argument runs with the answers when the step
  is reached. `when()` sets a condition, and `run()` takes the per-flow
  options. Every method is in `PromptyFlow`, and the step of a widget has the
  module tag of that widget. `flow()` hands it a closure that creates a
  `PromptyFlowRunner` with the runtime of the instance in place when the flow
  runs.
- **Step arrays** - the builder compiles to lists of step arrays:
  `__key`/`__call`/`__children`/`__condition`/`__numbered` for a step,
  `__section` and `__note` for the keyless kinds. `PromptyFlowRunner` walks them.
- **Flow runner** - `PromptyFlowRunner` runs 1 flow: it checks the steps,
  overrides the configuration, owns the terminal session, draws the messages,
  walks the steps and walks them again after a step back. It has its own answers,
  tree and step back, so a flow that a step runs leaves the flow around it alone.
  `store()` also copies the answers to the runtime, for `Prompty::results()`.
- **Flow tree** - `PromptyFlowTree` decides which steps are due, numbers them,
  renders sections and notes and holds the open connectors. It takes the answers
  as an argument, prints nothing and never calls the walk.
- **Unnumbered steps** - `PromptyFlow::unnumbered()` sets `__numbered` to
  `FALSE`. The step takes no number, `PromptyFlowTree::dueCount()` leaves it out of the
  total, and its children walk with numbering off.
- **Skipped steps** - a step skipped by its condition answers `NULL`, and so
  does every step under it (`PromptyFlowTree::withSkipped()`). A condition tested ahead of its step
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
  <kbd>Enter</kbd> accepts and its non-interactive answer. In `text`,
  `number` and `suggest`, the first printable key replaces an untouched default
  (`PromptyInputBuffer::edit()`); an answer replayed by stepping back is
  edited, not replaced. `placeholder` is a hint and never an answer.
- **Editing keys** - `PromptyKeyReader` reads an escape byte followed by another
  byte as <kbd>Alt</kbd> with that key, and only a lone one as `escape`. It
  names the word keys `word-left`, `word-right` and `word-backspace`, and any
  other <kbd>Alt</kbd> key `unknown`. `PromptyInputBuffer::edit()` applies them
  and the Ctrl keys. `readAnswer()` drops the back key when no step can reopen,
  so it never edits.
- **List keys** - `PromptyOptionsControl::jumpTarget()` finds the option that Home,
  End and the page keys focus. It never wraps, and skips disabled options.
  `moveFocus()` handles all 4 keys, and `suggest` calls it for the page keys only.
  With a filter, `navigate()` leaves Home and End to the typed text.
- **Option groups** - `PromptyOptionsControl::setOptions()` flattens the groups
  of `select` and `multiselect` into `$options`, and keeps the number of the
  group of each option in `$groups`, by option key, and the headings in
  `$headings`, by group number. Every index, count and page is of listed
  options, so a heading is never one. A filter matches labels only, and a
  heading is drawn while an option of its group is listed. `headingLines()`
  draws the rows above an option, and `headingPadding()` counts the blank rows
  that keep the height of a window. `suggest` takes no groups.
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
- **Widget signatures** - all 9 widgets share one parameter order, and any
  new widget follows it:

  ```
  label, [options], default, [placeholder], description, [hints], [disabled],
  [scroll], [directories_only], [filter], [rows], [editor], [order], [min],
  [max], [step], [cancel_on_no], help, discovered, transform, required, validate, timeout
  ```

  Bracketed parameters appear only where they apply: `options` on
  `select`/`multiselect`/`suggest`, `scroll` on those and `path`,
  `directories_only` on `path`, `hints`, `disabled` and `filter` on
  `select`/`multiselect`, `placeholder` on
  `text`/`textarea`/`suggest`/`path`, `rows` on `textarea`, `editor` on
  `text`/`textarea`, `order` on `multiselect`, `min` and `max` on
  `multiselect`/`number`, `step` on `number`, `cancel_on_no` on `confirm`.
  `password` has no `default`, because a default secret would be in the source.
  `help`, `discovered`, `transform`, `required`, `validate` and `timeout` are
  common to every widget.
  `required` sits between `transform` and `validate` because it runs between
  them. The limits of a `multiselect` run after `required`, through
  `limitError()`. `pause` has no answer to resolve, so it takes only `label`,
  `description`, `help`, its own `enter_only` and `erase`, and `timeout`.
  Callers pass `label` positionally and everything else by name, so the order
  matters to the signature, not to call sites. Each `PromptyFlow` widget
  method takes `key` first, then the same parameters. `addWidget()` takes the
  class of the control, or a closure for a task.

### Assembled `Prompty.php`

The root `Prompty.php` is source: edit and commit it. It needs the classes in
`src/`, so never tell a consumer to fetch it from the repository. The assembled
file is `dist/Prompty.php`, a git-ignored output of `composer build`: never
edit it. `release.yml` builds it from the source at the tag.
`scripts/build.php` joins `Prompty.php` and every file in `src/`: `Prompty.php`
first, then the others by path, with each class after the class it extends. It
fails when a file doesn't hold exactly 1 declaration, when a name doesn't start
with `Prompty` or match its file, when a class extends one that the source
doesn't have, or when `MODULES` and the tags differ. The embedded code has no
namespace, so the prefix keeps its names apart from the ones in a script, and
`embed.php` stops when a script takes one of them. `Prompty` comes first, because
`embed.php` keeps only the docblock of the first class. A parent comes before
its child, because PHP declares a class early only after its parent. Run
`composer dump-autoload` after you add or move a file.

`FILE_HEADER` in `scripts/build.php` holds the title and the license notice of
the files that people embed or download. The build replaces the summary line of
the `Prompty` docblock with it, and fails when it can't. Never add either to
the source: the Composer package has `LICENSE`. Never pass a source file to
`embed.php --source`, because it holds 1 class and no notice.

`composer build` also writes every other release file to `dist/`, through
`scripts/build-release.php`, which first removes every file there but
`Prompty.php`. The release workflow publishes from there. A call of
`scripts/build.php` with paths, or with `--edition` or `--modules`, leaves
`dist/` alone. `--version` is the only way to imprint a version.

Each class file and payload has a `// Bundle:` line with its version, edition,
modules and rebuild command. `embed_bundle_line()` in `embed.php` is the only
code that writes it, from the class file, the modules and the mode alone, so
`embed.php --check` can rebuild it. A class file without the line gets none.

The files in `dist/` can be stale, so whatever loads them rebuilds them first:
`composer lint`, `FunctionalTestCase::setUpBeforeClass()` and
`scripts/update-assets.php`. Run `composer build` yourself before
`dist/embed.php`, `dist/starter.php`, a playground script or
`update-assets.php --record`. Extend `FunctionalTestCase` in a test that loads
a file in `dist/`.

`embed.php` and `starter.php` load the `Prompty.php` beside them, so in the
repository run only their copies in `dist/`. The root copies would load the
root `Prompty.php`, which doesn't work without `src/`.

`composer build -- --edition=<name>` or `-- --modules=<list>` builds some of the
modules into `.artifacts/build/`, which is git-ignored. The `--` is required:
Composer drops an option before it. `embed.php` holds the 1 resolver
(`embed_modules_resolve()`), the code that removes modules
(`embed_source_reduce()`) and the editions (`EMBED_EDITIONS`). A script that needs
them loads `scripts/lib/embed-library.php`, which gives it the functions without
running the embedder. Never copy that logic.

A re-embed keeps the modules the marker lists. When a public API class in the
script has a method that is now in a module the marker does not list,
`embed_modules_dropped()` finds it, also in a parent or a trait of the embedded
class, and `embed.php` stops until `--with` or `--without` names that module.
Moving code into a new module therefore needs no change to `embed.php`.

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

Composer autoloads the root `Prompty.php` and `src/`, and unit tests, coverage
and linting use them. The playground, the functional tests and their fixtures,
and the release use the files in `dist/`. The classmap leaves `dist/` out,
because it declares the same classes.

`.gitattributes` is an allowlist: `/* export-ignore` leaves every root path out
of the Composer package and source archives, and a `-export-ignore` line keeps 1.
The package has no `dist/`, so never add `starter.php` or `playground/`, which
need the assembled file. It has `embed.php`, because the ZIP file that GitHub
offers is the same archive. `embed.php` rejects the root `Prompty.php`, and its
error says where to download the assembled one. `PackageTest` checks the exact
file list.

### Scripts

Every file directly in `scripts/` is a script to run, listed in
`scripts/README.md`. `scripts/lib/` holds what several scripts load, and
`scripts/recorder/` what only `update-assets.php` uses. A new script loads
`lib/script.php` and ends with `run_script(main(...), $argv)`. To change what a
recording types, edit its file in `scripts/recorder/sessions/`.

### Playground

`playground/` holds runnable demos named `NN-topic-name.php`, numbered in
the order of the pages in `docs/`: `01`-`02` widgets, `03` notes, tables and boxes, `04` tasks,
`05` flows, `06` answer sources, validation and transforms, `07` long lists
and the legend, `08` configuration, `09` the bundles in `dist/`. Related demos
share 1 script whose sections run top to bottom; a script never branches on a
flag to pick what it shows. `CONTRIBUTING.md` lists what each one shows and
which accept `--no-unicode` / `--no-ansi`.

### Method order

`Prompty` groups its methods by concern: the instance, then the public API
(configuration, output, text helpers, widgets, flows, tasks, tables and boxes),
then `ask()`. Every other class holds its public methods first, then its
helpers. Add a method to its group. A boolean method about state is named `is*`.

### Where new code goes

- **A public method** - in `Prompty`, or in `PromptyFlow` for the builder, with a
  module tag and its documentation. State and helpers go in a class of the module.
- **A renderer** - in the class of `src/Display/` that draws the same thing. It
  returns rows, and passes caller text through `printable()` or `styled()`.
- **A control** - a class in `src/Control/` that extends `PromptyControl`, with
  the tags `@prompty-internal`, `@prompty-module` and `@prompty-requires`. Its
  widget is a tagged method of `Prompty`, and its step one of `PromptyFlow`.
- **A module** - a folder named after it, its classes and methods tagged, and its
  name in `Prompty::MODULES`.
- **A configuration option** - a property, a constructor parameter, a `with()`
  parameter and a `toArray()` entry in `PromptyConfig`, then a parameter in the
  same place in `configure()` and `run()`.

## Documentation

`README.md` stays short: the animation, features, installation, a quick start,
embedding and links. Everything else is in `docs/`, 1 page per topic, and
`docs/README.md` is its index. State each fact on 1 page and link to it.
`CONTRIBUTING.md` describes the layout and what a new page or widget needs.

## Demo content

All example content - playground demos, `starter.php`, snippets in `README.md` and
`docs/`, recorded assets - uses the kitchen-order theme defined in
`.claude/demo_content_reference.md`, and contains no software, product or
technology references. Take vocabulary from that file rather than inventing it;
if a demo needs a concept it does not cover, add it there first.

## Commands

```bash
composer build         # Assemble dist/Prompty.php, and the other release files in dist/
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
- Tag each unit test class with the modules it calls, `#[Group('module:<name>')]`, and a method that needs more than its class. `module:base` marks a test that calls no module, `source` one that reads the source files. `composer test-builds` skips the groups a build leaves out, through `tests/phpunit/bootstrap-build.php`. A data row that needs 1 more module than its test goes inside `if (Prompty::has('<name>'))` in the provider
- Functional tests in `tests/phpunit/Functional/` - these run `scripts/build.php`, `dist/embed.php`, `dist/starter.php` and the scripts in `tests/phpunit/Fixtures/` in real subprocesses, the fixtures in a pseudo-terminal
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
