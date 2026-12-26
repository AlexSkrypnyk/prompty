# Releasing

Follow this guide to release a new version of Prompty. It's for maintainers with write access to the repository. It covers what a release publishes, the settings the release workflow needs and the steps to publish a version. To change the code, follow [`CONTRIBUTING.md`](CONTRIBUTING.md).

## What a release publishes

A version tag is 3 numbers with an optional suffix, such as `1.2.3` or `1.2.3-rc.1`, with no `v`. Pushing a version tag starts [`release.yml`](.github/workflows/release.yml), which attaches these assets to the release:

| Asset | Contents |
|-------|----------|
| `Prompty.php` | The full class, with comments |
| `Prompty.min.php` | The class with comments stripped and its body on 1 line |
| `Prompty.compact.php` | The minified class with shortened internal names |
| `Prompty.min.payload`, `Prompty.compact.payload` | The exact code `embed.php` writes between the markers, in each mode |
| `PromptyTestTrait.php` | The PHPUnit helper for testing scripts that use Prompty |
| `starter.php` | The example script template |
| `embed.php` | The embedder |
| `SHA256SUMS` | The checksum of every PHP file and payload |
| `SHA256SUMS.asc` | The detached GPG signature of `SHA256SUMS` |
| `Prompty.intoto.jsonl` | The build provenance attestation bundle for the PHP files, the payloads and `SHA256SUMS` |

[`SECURITY.md`](SECURITY.md#verifying-a-release) shows how to verify the assets with GPG or the GitHub CLI.

## Set up the release workflow

The publishing job runs in the `release` environment. Set up the environment before the first release:

1. Create the `release` environment, as [Release approval](#release-approval) describes. The job reads the signing key only after a reviewer approves the run.
2. Add these environment secrets:

   | Secret | Value |
   |--------|-------|
   | `GPG_PRIVATE_KEY` | The armored private signing key. It must hold exactly 1 key. |
   | `RELEASE_GPG_KEY_EMAIL` | The address confirmed for the signing key on [keys.openpgp.org](https://keys.openpgp.org). |
   | `GPG_PASSPHRASE` | Optional: the passphrase of the signing key. |

3. Upload the public signing key to keys.openpgp.org and confirm the `RELEASE_GPG_KEY_EMAIL` address from its mailbox. The workflow stops when the key confirmed for that address isn't the signing key.

Turn on release immutability under **Settings > General > Releases**. An immutable release accepts no assets after it's published, so the workflow attaches every asset to a draft first.

### Release approval

The publishing job waits until a required reviewer of the `release` environment approves it, so a pushed tag publishes nothing by itself. Only version tags can deploy to the environment, and only its jobs read its secrets.

The approval covers only the release workflow. Anyone with write access to the repository can publish a GitHub release for an existing tag, so give write access only to people you trust to release.

To create the environment, run the following command in the project's root directory:

```bash
curl -fsSL https://getscaffold.dev/install.sh | bash -s -- github --no-github-ruleset --no-github-labels-prune
```

The command needs [GitHub CLI](https://cli.github.com) and a GitHub token in `SCAFFOLD_GITHUB_TOKEN`. It runs without prompts and applies every section of [GitHub repository setup](https://getscaffold.dev/github) except the default branch ruleset. The `tags` ruleset it applies lets only the Maintain and Admin roles create, move or delete tags. When the environment has no reviewers, the command makes the token's user its reviewer. To pick the reviewers, add `--github-release-reviewers=LOGIN1,LOGIN2` to the command.

Keep both options in the command, because they protect settings this repository already has:

- `--no-github-ruleset` leaves the `default-branch` ruleset and its required checks unchanged. Without it, the command replaces the required GitHub Actions checks with the ones from the latest commit on `main`, so a job canceled or skipped there is no longer required.
- `--no-github-labels-prune` keeps the labels that aren't in the command's list. Without it, the command deletes them.

Confirm that the output has a `Release environment: created`, `updated` or `unchanged` line before you store a secret in the environment. An environment with deployment rules from before keeps them. Under **Settings > Environments > release**, add a `*.*.*` tag rule when no rule matches your version tags. Then delete every branch rule and every tag rule that matches more than your version tags, such as `*`. Then check that **Required reviewers** lists at least 1 maintainer.

A job reads the environment's secrets only when it runs from a version tag. Without this policy, a collaborator with write access can push a branch whose workflow uses the environment and read its secrets.

## Release a version

Release only by pushing the tag. Never click **Publish release** on the draft: a release published before the workflow runs can never get its assets, and the only fix is a new version.

Only maintainers can create tags. Release Drafter keeps 1 draft release. Its notes list every pull request merged into `main` and every commit pushed there without one. To publish a release:

1. Open the draft release on GitHub and edit its notes, if they need it. The draft's version is Release Drafter's guess, and the tag you push replaces it.
2. On an up-to-date `main` with no uncommitted changes, tag the last commit:

   ```bash
   git tag 1.2.3
   ```

3. Push the tag:

   ```bash
   git push origin 1.2.3
   ```

4. On the **Actions** tab, open the run of `release.yml` for the tag. Click **Review deployments**, select `release` and click **Approve and deploy**.
5. Confirm that the run passes and that the release lists every asset in [What a release publishes](#what-a-release-publishes).

Release runs queue behind each other, so tags pushed together release 1 at a time. When you push 3 or more tags together, GitHub cancels every waiting run except the newest. Re-run each canceled release from the **Actions** tab.

## What the release workflow does

The `build` job has read-only access to the repository and no access to the signing key. It runs these steps:

1. Checks that the tag is a version and points to a commit on the default branch.
2. Substitutes the tag name for the `__PROMPTY_VERSION__` token in `Prompty.php`, so `Prompty::version()` reports the release instead of `development`.
3. Runs `starter.php` once as a smoke test.
4. Builds `Prompty.min.php` and `Prompty.compact.php` with `embed.php --stdout`, and `Prompty.min.payload` and `Prompty.compact.payload` with `embed.php --payload`.
5. Generates `SHA256SUMS` over every PHP file and payload, and checks it.
6. Runs [`.util/check-embed-release.php`](.util/check-embed-release.php) on the built assets. The script embeds `Prompty.php` into a copy of `starter.php` with `embed.php`, in both modes. It then confirms that `embed.php --check` passes the embed and fails a copy with 1 changed byte.
7. Creates a build attestation for every PHP file and payload, and for `SHA256SUMS`. It saves the attestation bundle as `Prompty.intoto.jsonl`.
8. Verifies every asset against the bundle with `gh attestation verify`.

The `publish` job runs in the `release` environment, after a reviewer approves it. It's the only job that can write to the repository. It runs these steps:

1. Signs `SHA256SUMS` with the key from `GPG_PRIVATE_KEY`, after checking that keys.openpgp.org confirms the same key for `RELEASE_GPG_KEY_EMAIL`. It checks the signature against the keyserver's copy with `gpgv`.
2. Stops when the tag no longer points to the commit the assets were built from.
3. Renames Release Drafter's draft to the tag's version, or creates a draft with generated notes when none exists. A prerelease tag, such as `1.2.3-rc.1`, always gets its own draft.
4. Uploads every asset to the draft.
5. Downloads the assets again and verifies the signature, the checksums and the attestations.
6. Runs `.util/check-embed-release.php` on the downloaded assets.
7. Fixes the version in the notes' compare link, and stops when the tag has moved since the assets were attached.
8. Compares the name and SHA-256 digest of every asset on the draft with the files the run built and signed, and stops on any difference. To recover, delete the assets that the error output marks with `>` from the draft, then re-run the failed jobs.
9. Publishes the release. A release becomes the latest GitHub release only when no published release has a higher version.

The `Check embed release, ubuntu-latest` job in [`test-php.yml`](.github/workflows/test-php.yml) builds the same payloads and an unsigned `SHA256SUMS` on every pull request, and runs the same script against them.

[`draft-release-notes.yml`](.github/workflows/draft-release-notes.yml) drafts the release notes, using the categories in [`.github/release-drafter.yml`](.github/release-drafter.yml).

## Change the release process

Update this guide in the same pull request as any change to `release.yml` or `draft-release-notes.yml`. Keep these parts current:

- The steps that start a release
- The assets the workflow publishes
- The secrets and settings the workflow needs
- The checks that confirm a release worked
