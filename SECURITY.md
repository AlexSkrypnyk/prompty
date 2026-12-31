# Security Policy

## Supported versions

Security fixes go into the newest [release](https://github.com/AlexSkrypnyk/prompty/releases) of each supported version, so upgrade to it before you report an issue:

| Version | Security fixes |
|---------|----------------|
| 2.x | Yes |
| 1.x | Until 28 February 2027 |
| Earlier than 1.0 | No |

To move from 1.x, follow [Upgrade from 1.x to 2.x](UPGRADING.md).

## Reporting a vulnerability

Don't report a security problem in a public issue. On the [Security tab](https://github.com/AlexSkrypnyk/prompty/security/advisories/new), choose **Report a vulnerability** to open a private thread between you and the maintainers. If you can't use private reporting, email <security@drevops.com>.

Include as much of the following as you can:

- What the issue is, and which file or function it's in.
- The version or commit you're on.
- Steps to reproduce, ideally as a short script.
- What an attacker could actually do with it.

You get a reply within 3 business days. After the report is confirmed, we agree on a disclosure timeline with you. The fix ships in a new release, and the report is published as a security advisory that credits you, unless you ask to stay anonymous.

## Verifying a release

Every release ships 2 files for verification:

- `SHA256SUMS`, with the checksum of every PHP file and payload
- `SHA256SUMS.asc`, a detached GPG signature of `SHA256SUMS`

The signing key is on [keys.openpgp.org](https://keys.openpgp.org/search?q=755E824E80F849135F5F4043E71EDB25C4F6D89D), confirmed for <alex+prompty@drevops.com>. Its fingerprint is:

```text
755E 824E 80F8 4913 5F5F  4043 E71E DB25 C4F6 D89D
```

Prompty ends up copied or embedded in your own script, so verify a download before you use it. To download `Prompty.php` and verify it, run the following commands. For another edition, change the filename, as in `Prompty.slim.php`:

```bash
BASE=https://github.com/AlexSkrypnyk/prompty/releases/latest/download
KEY=755E824E80F849135F5F4043E71EDB25C4F6D89D

curl -LO $BASE/Prompty.php
curl -LO $BASE/SHA256SUMS
curl -LO $BASE/SHA256SUMS.asc

gpg --keyserver hkps://keys.openpgp.org --recv-keys $KEY
gpg --verify SHA256SUMS.asc SHA256SUMS
sha256sum --ignore-missing -c SHA256SUMS
```

`--ignore-missing` lets the check pass when you've downloaded only some of the assets. If you've downloaded all of them, drop it. Confirm that the output lists every asset you downloaded as `OK`.

After `Good signature`, `gpg --verify` warns that the key `is not certified with a trusted signature`. gpg prints this for every key you haven't marked as trusted in your own keyring, so expect it on a first check.

Before it signs anything, the release workflow fetches the key that keys.openpgp.org has confirmed for <alex+prompty@drevops.com>. The release stops when that key isn't the workflow's signing key. The workflow checks the signature against the keyserver's copy with `gpgv` and runs `sha256sum`, before it uploads the assets and again on the uploaded copies.

Every PHP file, every payload and `SHA256SUMS` also have a build attestation from GitHub Actions. To check that an asset was built by the release workflow, run the [GitHub CLI](https://cli.github.com) instead of GPG. It passes only for a file that the release workflow built from the release's tag:

```bash
gh attestation verify Prompty.php --repo AlexSkrypnyk/prompty --cert-identity-regex '^https://github\.com/(?i:alexskrypnyk/prompty)/\.github/workflows/release\.yml@refs/tags/\QTAG\E$'
```

Replace `TAG` with the release's tag. The attestation names the repository with its exact case, so `(?i:...)` matches the repository in any case. `\Q...\E` matches the tag literally.

The command checks the attestation through GitHub's attestation API. Releases after `1.3.0` also attach `Prompty.intoto.jsonl`, the attestation bundle for those files. To check against that file instead, add `--bundle Prompty.intoto.jsonl` to the command.

The release workflow verifies every attestation twice: in the job that builds the assets, and again on the copies it uploads to the draft release. The build job has no write access and no access to the signing key. It builds the released `Prompty.php` from the root `Prompty.php` and `src/` at the tagged commit, because the repository doesn't track the assembled file. Every other edition, minified copy and payload is built from that file.

Before it publishes the release, the workflow runs 3 more checks on the uploaded files:

- The release and `SHA256SUMS` hold every expected asset and no other file.
- Every edition, minified copy and payload is what the uploaded `Prompty.php` builds, byte for byte.
- A script embedded with the uploaded `embed.php` passes `embed.php --check` against the uploaded `SHA256SUMS`. This check covers both modes, each edition and a custom set of modules.

[`RELEASING.md`](RELEASING.md) lists every step.

To check a script that already embeds Prompty, see [Verify an embedded script](docs/verifying.md). A script can embed any set of modules, so a release can't list a checksum for each one. `embed.php --check --sums` checks `embed.php` and `Prompty.php` against `SHA256SUMS`, then builds the embedded code again from them and compares every byte. An `embed.php` that was tampered with can report anything, so run `sha256sum -c` on it before you use it for a check.

### What this does and does not prove

A passing check proves 2 things:

- The files you downloaded match the signed checksums.
- The signature was made with a key in your keyring. Confirm that `gpg --verify` names `<alex+prompty@drevops.com>` and the fingerprint in the preceding block.

The key is also tied to the maintainer's release address. The keyserver publishes an address on a key only after it's confirmed from that mailbox. Replacing the key there requires control of <alex+prompty@drevops.com>, so taking over this repository isn't enough.

Anyone who controls the repository can still change the fingerprint on this page and the release workflow's check. A key swapped in that way can't carry a confirmed <alex+prompty@drevops.com>, so the name check in the preceding list fails.

An attestation has no such tie. It proves that a workflow run in this repository built the asset from the commit it names. Anyone who controls the repository can start that workflow.

Comparing fingerprints does catch a key swap after you've trusted the key. Record the fingerprint on your first download and compare it on every later download. If the fingerprint changes without a note in the release notes, treat that release as suspect. [Report it](#reporting-a-vulnerability) before you run anything from it.

## Scope

Prompty reads keystrokes from a stream and writes ANSI escape sequences to stdout. It runs `stty` through the shell to switch the terminal into raw mode and back. To restore the terminal, it passes only the value it read from `stty -g`, never a value from a caller or an environment variable.

The library opens no network connections and runs no input as code. It writes a file and runs a command besides `stty` in 1 case, which is off by default. A script turns it on for a `text` or `textarea` widget with [`editor: TRUE`](docs/widgets.md#your-own-editor), and the user then presses <kbd>Ctrl+G</kbd>:

- Prompty writes the typed text to a new file in the temporary directory of the system. Only its owner can read the file.
- It runs the command in the `VISUAL` or `EDITOR` environment variable through the shell, with the escaped path of the file as the last argument. The command never holds the text or a value from the script. Anyone who can set these variables can run a command as the user, as with `git commit`.
- Prompty removes the file after the editor exits. It also removes the file when the script exits or fails with a fatal error. A signal that ends PHP, such as `SIGKILL` or `SIGHUP`, leaves the file behind.
- The saved text goes through the same filter as typed text.

The `path` widget lists the directory of a typed path. The operating system contacts a server when the path is on a network drive or goes through a link to one. On macOS and Linux, it can also do so when the listed directory holds such a link.

`embed.php` is a build-time tool that does more. It reads a class file, minifies it and embeds it in the script you name. Then it runs these commands:

- `php -l`, to check that the embedded script parses
- `git`, to find the repository's GitHub remote for the snippets it prints
- `php` on the embedded script, to confirm that it runs

The last command runs your script, so point `embed.php` only at scripts you trust. `embed.php` runs the embedded script only when the script has a [kill switch](docs/embedding.md#kill-switch). The kill switch returns before the real work unless the `SHOULD_PROCEED` environment variable is set. Without a kill switch, `embed.php` prints a warning and skips the run. `--check` only reads the script, `SHA256SUMS`, `Prompty.php` and `embed.php` itself, and runs nothing.

Everything under `scripts/` is maintainer tooling, outside the library. It holds these scripts:

- The drift check that `composer lint`, CI and the release workflow run against the embedded playground demos
- The scripts that build and check the release assets, which CI and the release workflow run
- The bundler that assembles `Prompty.php`, and the script that tests each edition and module
- The scripts that record and render the demos in the documentation

Source archives and Composer's default dist installs leave out `scripts/`. They hold only the paths that `.gitattributes` marks with `-export-ignore`. A `--prefer-source` install clones the whole repository, so it includes `scripts/`.

The scripts run `php`, and the recording scripts also run `asciinema`, `expect` and `node`. When `scripts/recorder/node_modules/svg-term` is missing, the recorder runs `npm install svg-term@1.3.1`, which downloads the package and runs its install scripts. Shell commands get only paths built from each script's own location or named on its command line, and job names checked against a fixed list, each through `escapeshellarg()`. The `expect` sessions in `scripts/recorder/sessions/` get the playground script's path as an argument.
