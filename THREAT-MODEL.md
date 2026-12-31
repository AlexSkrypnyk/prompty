# Threat model: Prompty
<!-- threat-model-format: 1 -->

## System
Prompty is a zero-dependency, single-file PHP library for interactive CLI prompts. The source is the root `Prompty.php` and `src/`, and `scripts/build.php` assembles them into `dist/Prompty.php`. The repository doesn't track `dist/`: the released `Prompty.php` exists only as a build of the source at the tag. Applications copy `Prompty.php` from a release, autoload the source through Composer or embed a minified copy into their own script with `embed.php`. The library runs inside the consuming application's CLI process. It reads keystrokes from a stream, writes ANSI escape sequences to the terminal and runs `stty`. It makes no network requests and writes no files. The release workflow builds, signs and attests the assets. Source archives and Composer's dist installs hold only `Prompty.php`, `src/`, `PromptyTestTrait.php`, `embed.php`, `composer.json`, `README.md` and `LICENSE`. `.gitattributes` export-ignores everything else, including `scripts/`.

## Principals
- P1 Remote party: whoever controls data that an application passes to the public API. Controls: widget labels, options and option labels, hints, the reasons of disabled options, descriptions, defaults, placeholders, `discovered` values, note and box text, table cells and the output of a streamed task. Trusted for: nothing.
- P2 Pull request contributor: opens a pull request, often from a fork. Controls: the code and title of the pull request. Trusted for: nothing. A fork run gets a read-only token and no secrets.
- P3 Third-party publisher: publishes a GitHub Action or Docker image that the workflows use. Controls: the code behind a new tag or digest. Trusted for: code that a maintainer merged by digest.
- P4 Local user: types at the terminal. Controls: keystrokes and pasted text. Trusted for: their own session.
- P5 Application developer: calls the library. Controls: configuration, callbacks such as transform, validate, order and task actions, the environment, `env_prefix`, step keys, section titles and the output target. Trusted for: everything their process can already do.
- P6 Maintainer: cuts releases. Controls: tags, the `release` environment approval and the signing key. Trusted for: releases.
- P7 Collaborator with write access: pushes branches and commits. Controls: the assets and notes of a draft release, and the titles of merged pull requests and direct commits. Trusted for: repository content, but not for changing the assets of a release. (assumed)

## Assets
- A1 Terminal integrity: the prompts, answers and results that the local user reads. A forged or hidden line makes the user answer a question they didn't see.
- A2 Release integrity: the signing key and the signed `SHA256SUMS`, which every consumer checks a download against.
- A3 Consumer scripts: scripts that embed Prompty and run on their users' machines.

## Wanted
- W1 Text from P1 that reaches the terminal as a control sequence and forges or hides a prompt line. Control sequences include cursor moves, erases, OSC titles, OSC hyperlinks and C1 bytes. Where: S1. Why: the library's main promise to applications. (assumed)
- W2 Code from P2 or P3 that reaches the release job before it signs, or reaches the signed assets. Where: S3. Why: every consumer trusts the signature. (assumed)
- W3 `embed.php --check` passing for embedded code that differs from the signed release. Where: S2. Why: consumers gate pull requests on it. (assumed)
- W4 An answer from `discovered`, a default or the environment that skips the options, required or validate checks of a typed answer. Where: S1. (assumed)

## Not wanted

## Validation
- V1 A terminal finding names the public API parameter that carries P1 text and the bytes that reach the terminal. Reproduce it with a test of the widget or renderer that draws the text, and run `composer test`. (assumed)
- V2 A finding that depends on a terminal behavior names the terminal and its mode, such as an 8-bit mode that acts on C1 bytes. (assumed)
- V3 A release finding names the workflow job and step, and the permission or secret that the attacker's code reaches. (assumed)

## Surfaces
### S1 Library public API
- paths: `Prompty.php`, `src/`
- reached by: P1, P4, P5
- input: widget arguments, flow steps, notes, tables, boxes and task output from P1; keystrokes from P4; configuration and callbacks from P5.
- invariants:
  - I1 Caller text reaches the terminal only through `printable()` or `styled()`. `styled()` keeps whole SGR sequences and runs the rest through `printable()`. `output()` prints the caller's lines as given. `PromptyLayout::label()` and `markedLabel()` draw the label as given, and `settled()` draws its content as given, so each caller passes text that went through one of the 2. Enforced: `src/Text/PromptyText.php` `printable`; `src/Text/PromptyStyle.php` `styled`; the other renderers in `src/Display/`; `src/Task/PromptyTask.php` `renderResult`, `renderLine`, `renderWindow`; `src/Flow/PromptyStepContext.php` `label`, which every override has to call, as `src/Flow/PromptyFlowStep.php` `label` does.
  - I2 `printable()` removes CSI sequences, control strings, C0 bytes, DEL and UTF-8 encoded C1 pairs. In text that isn't valid UTF-8, it also removes each single byte 0x80-0x9F outside a UTF-8 sequence. Enforced: `src/Text/PromptyText.php` `printable`, `stripAnsi`, `ESCAPE_PATTERN`, `LONE_C1_PATTERN`.
  - I3 An exception message that holds a label, value or discovered answer passes through `printable()`. Enforced: `src/Control/PromptyControl.php` `assertAnswer`, `rejectTransformed`, `check`; `src/Control/PromptyConfirmControl.php` `discoveredBool`; `src/Control/PromptyOptionsControl.php` `resolveScroll`, because `PromptyConfig::assertScroll()` prints its subject as given, and `rejectOptionKey`, `assertDeclaredOptions`, `setDisabled`; `src/Control/PromptyMultiselectControl.php` `assertOrder`, `ordered`; `src/Task/PromptyTask.php` `text`.
  - I4 A discovered or environment answer, and a default answered without input, goes through the transform, required and validate checks before the widget draws. In an interactive widget, those checks run on the default or typed answer when the user accepts it. Enforced: `src/Control/PromptyControl.php` `ask`, `readAnswer`, `assertAnswer`.
  - I22 A disabled option can't take focus, be checked, or come from a step back, a default or a discovered answer. A transform can still return its key. Enforced: `src/Control/PromptyOptionsControl.php` `setDisabled`, `moveFocus`, `assertOptionKey`, `isEnabledKey`; the constructors of `PromptySelectControl` and `PromptyMultiselectControl`.
  - I5 `stty` runs only with constant arguments or the value read from `stty -g`. Enforced: `src/Terminal/PromptyTerminal.php` `stty`, the only method that calls it, and `begin`, `suspend`, `release`, `enterRawMode`, `measureColumns`, which pass the arguments.
  - I6 The suggest filter builds its pattern with `preg_quote()`. Enforced: `src/Control/PromptySuggestControl.php` `matches`.
  - I7 An environment variable name built from `env_prefix` and a step key holds only letters, digits and underscores. Enforced: `src/Flow/PromptyFlowRunner.php` `assertSteps`.
  - I21 Caller text can't make a wrapped row wider than the terminal when the terminal has at least 4 columns after the gutter. A redraw erases the number of rows that the measured width predicts, so a wider row could erase the lines above it. A grapheme cluster never breaks, so it holds at most 4 columns. Enforced: `src/Text/PromptyText.php` `joinsCluster`, `wrapRuns`, `wrapRows`.
  - I15 The assembled `dist/Prompty.php` holds the code of the root `Prompty.php` and `src/`, so Composer consumers and consumers of the single file run the same code. The title and license notice that the build adds sit inside a docblock, so they run no code. The build fails when it can't place them. Git ignores `dist/`, so the assembled file can't be committed out of step with the source by accident. The build reads every folder of `src/` and joins every file it finds with the root `Prompty.php`, in an order that depends only on the paths and on which class extends which. It fails when 2 files have the same name, when a file doesn't hold exactly 1 declaration, when a class extends one that the source doesn't have, or when `Prompty::MODULES` and the `@prompty-module` tags name different modules. Enforced: `scripts/build.php` `assemble`, `add_file_header`, `order_files`, `assert_modules`; `.gitignore`.
- sinks: `PromptyOutput::write()` to the terminal, `shell_exec('stty ...')` and exception messages that the application prints.

### S2 Embedder and embed check
- paths: `embed.php`
- reached by: P2, through a consumer's embedded script, and P5
- input: the script that `--check` reads, including the mode and the modules in its marker; its `SHA256SUMS` and class file; the class file and target script that the embedder reads, including the code an earlier embed left between the markers.
- invariants:
  - I8 `--check` reads the script, `SHA256SUMS`, the class file and `embed.php` itself as text, and runs none of them. Enforced: `embed.php` `embed_check`, `embed_check_rebuild`.
  - I9 `--check` hashes only the region between the markers. It rejects a marker line that differs from the line `embed_marker_build()` writes. Enforced: `embed.php` `embed_check`.
  - I17 `--check --sums` passes only when the embedded code equals a rebuild, byte for byte. It rebuilds from the class file only after `embed.php` and the class file match `SHA256SUMS`, and skips the rebuild and fails otherwise. The class, version, mode and modules come from the marker. The check fails when the class file has another class or version, or when the modules aren't the list `embed.php` writes. `embed.php` hashes itself, so the check means nothing when `embed.php` wasn't verified first. An embed and a rebuild both remove the methods of the modules that are left out and list them in `MISSING`, because both call `embed_source_select()`. The list is sorted by name, so it doesn't depend on the steps that led to the modules. `embed_payload()`, which both call, writes the `// Bundle:` line at the top of the code from the class file and the mode, so the check covers that line. In `compact` mode, the names it shortens depend only on the class file, including its `@prompty-internal` tags, so the same class file always gives the same bytes. Enforced: `embed.php` `embed_check`, `embed_check_rebuild`, `embed_source_select`, `embed_payload`, `embed_compact`, `embed_compact_internal_classes`.
  - I18 A set of modules that doesn't resolve stops the embedder before it writes any file. So does a class file with a `@prompty-module` tag that its `MODULES` constant doesn't list. So does a re-embed that would drop a public method held by a module the marker doesn't list, unless `--edition`, `--with` or `--without` decides it. The embedder reads the embedded code as text to find such a module, and compares only the classes that have a `MISSING` constant in the class file. It also reads the parents and traits of those classes in the embedded code. Enforced: `embed.php` `embed_source_select`, `embed_modules_resolve`, `embed_modules_dropped`.
  - I10 The embedder runs the target only when the target's source contains `if (!getenv('SHOULD_PROCEED'))`, the kill-switch check it writes. Every path it passes to a command goes through `escapeshellarg()`. Enforced: `embed.php` `embed_git` and the `php -l` and verification runs.
- sinks: `exec()`, `passthru()` and `proc_open()` of `php` and `git`; the workflow snippets that consumers copy.

### S3 Release and dependency pipeline
- paths: `.github/workflows/*.yml`, `.github/release-drafter.yml`, `scripts/build.php`, `scripts/lib/release.php`, `scripts/build-release.php`, `scripts/check-embed.php`, `scripts/check-release.php`, `scripts/lib/script.php`, `embed.php`, which these scripts load for its functions through `scripts/lib/embed-library.php`, `renovate.json`
- reached by: P2, P3, P6, P7
- input: pull request code and titles; titles and author names of direct commits; assets attached to a draft release; new action tags and image digests; release tags.
- invariants:
  - I11 The build job has read-only repository access and no access to the signing key. Enforced: `.github/workflows/release.yml` build job `permissions`.
  - I12 The publish job runs in the `release` environment. It signs only after the key that keys.openpgp.org confirms for the release address matches the signing key. Enforced: `.github/workflows/release.yml` `Sign checksums`.
  - I13 The workflow checks the uploaded assets with `gpgv`, `sha256sum` and the attestation before it publishes the release. It publishes only when the names and digests of the draft's assets match the files the run built and signed. Enforced: `.github/workflows/release.yml` `Verify uploaded assets`, `Publish the release`.
  - I14 A maintainer merges every GitHub Actions update, major update and security update. Minor, patch and digest updates to Docker images in workflows still merge automatically. Enforced: `renovate.json` `packageRules`, `vulnerabilityAlerts`.
  - I16 The build job builds the released `Prompty.php` from the root `Prompty.php` and `src/` at the tag, after it checks that the tag is on the default branch. The build replaces every file in `dist/`, the directory that the workflow publishes. It writes the version into the assembled code itself, and accepts only letters, digits and `.+_-` in it. It runs before the checksums and the attestation, and installs no dependencies. Every other edition, minified copy and payload is built from that `Prompty.php`, and matches a rebuild from the released `Prompty.php` byte for byte. Enforced: `.github/workflows/release.yml` `Build the release assets and their checksums from the source`; `scripts/build.php` `main`; `scripts/build-release.php` `main`, `empty_directory`; `scripts/check-release.php` `check_content`.
  - I19 Every released file is in the signed `SHA256SUMS` and has an attestation, except `SHA256SUMS.asc` and `Prompty.intoto.jsonl`. `SHA256SUMS` has an attestation and a signature. `scripts/lib/release.php` is the only list of the assets. The build job, before it attests, and the publish job, on the downloaded assets, fail when the directory or `SHA256SUMS` lacks a listed asset or holds another file. The workflow reads the names it verifies from `SHA256SUMS`. Enforced: `scripts/check-release.php` `check_list`; `.github/workflows/release.yml` `Attest build provenance`, `Verify the attestation`, `Verify uploaded assets`, `Check embedding from the uploaded assets`.
  - I20 Pull request and commit titles reach the draft release notes with the characters that form Markdown links, images, mentions, code spans, HTML tags and bare URLs escaped. Enforced: `.github/release-drafter.yml` `change-title-escapes`.
- sinks: the signing key, `SHA256SUMS.asc`, the attestation and the published release.

## Global invariants
- G1 The library makes no network requests, writes no files and runs no input as code. Enforced: `Prompty.php`, `src/`.
