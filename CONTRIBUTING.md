# Contributing to `poli-page/sdk`

Thanks for your interest. A few short rules:

## Working method

We use **TDD**: write a failing test first, then the minimum code to pass.
The test suites and the lint and static-analysis gates are described below.

## Commit messages

[Conventional Commits](https://www.conventionalcommits.org/):
`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`.

## Local development

```bash
composer install

composer test              # PHPUnit unit and API contract suites (needs POLI_CONTRACT, below)
composer analyse           # PHPStan max + strict-rules
composer lint              # PHP-CS-Fixer dry-run with diffs
composer format            # PHP-CS-Fixer auto-fix
composer audit             # composer security advisories
composer ci                # lint + analyse + audit + test (the CI gate)
```

The SDK targets PHP 8.3, 8.4, and 8.5; CI runs the full matrix on Linux
plus one job each on macOS and Windows for the newest version.

## API contract tests

CI also runs `tests/Contract` against the
[Poli Page API contract](https://github.com/poli-page/api-contract), pinned
by commit in `api-contract.pin`: every SDK case of `contract.json`
runs against a local mock server, through Guzzle and through Symfony
HttpClient, and every case this SDK runs has to pass with both (the cases that
require cancellation are left out). Without `POLI_CONTRACT` the contract tests
fail. To run them, download the `contract.json` of the commit
`api-contract.pin` names and run
`POLI_CONTRACT=<path to contract.json> composer test`.

The contract tests also run the contract's census (`census/census.py` of the
pinned commit) on `surface.map` and `src/`, which fails on any method, param or
error code that differs from the contract. They download it and its Python
dependencies, so they need Python 3.9 or newer and network access.

The API reference is generated: `scripts/extract-api/extract.php` takes its
methods, params and error codes from `contract.json` (`POLI_CONTRACT`, else it
downloads the pinned one), and the rest from the source. It needs the dev
dependencies, and fails when the SDK and the contract differ or a code has no
description on the errors page. `tests/Contract/DocsCoverageTest.php` checks the
generated pages and runs the contract's `check-consumer.py docs`.

## Integration tests

Integration tests hit the API at `POLI_PAGE_BASE_URL` (the SDK default,
`https://api.poli.page`, when unset). They render `getting-started`/`welcome`,
so they need a sandbox key of an organization whose `getting-started`
project is untouched. They are excluded by default (grouped under
`integration`); run with:

```bash
export POLI_PAGE_API_KEY=pp_sandbox_x
composer test:integration
```

The suite skips itself cleanly when `POLI_PAGE_API_KEY` is unset.

## Running the demo

```bash
composer install
php examples/demo.php
```

The first run prompts for a sandbox key (`pp_sandbox_…`) and saves it to `.env`.
Subsequent runs are silent. The demo walks every public method in the
order called out by the cross-SDK porter checklist; see
`examples/demo.php` for the annotated source.

## Releasing

How versions are numbered is in [RELEASING.md](RELEASING.md).

Releases are **manual** and gated by `scripts/release.sh`. Pushing the tag
starts the `Release` workflow (`.github/workflows/release.yml`), which
re-runs the test matrix and the version checks, then waits for a reviewer to
approve the `packagist-release` Environment before it pings Packagist
and creates the GitHub Release. There is no Packagist webhook. The script runs every CI gate locally, prompts
for confirmation, and creates a local annotated tag; pushing the tag
is left to you so you stay in the loop.

1. Check `VERSION` in `src/Internal/Version.php`: `main` already carries the
   next release's. Change it, with the alias in the README's "Install from a
   commit", when the next release gets another number.
2. Move `[Unreleased]` → `[X.Y.Z] - YYYY-MM-DD` in `CHANGELOG.md`.
3. If a MAJOR bump, add a section to `MIGRATION.md`.
4. Open a pull request titled `chore(release): X.Y.Z`, merge it once CI is
   green, then pull `main`.
5. Run the release script (dry-run first if you want):
   ```bash
   ./scripts/release.sh --dry-run    # everything except the tag
   ./scripts/release.sh              # interactive
   ```
6. Push the tag when ready: `git push origin vX.Y.Z`.
7. Approve the `packagist-release` deployment when the workflow pauses; the
   workflow then notifies Packagist, which indexes the version within seconds.
8. In a pull request, set `VERSION` to the next patch (`X.Y.Z+1`), and the alias in the
   README's "Install from a commit" with it, so a later commit does not install
   as the release you just made.

### Local pre-push hook

`scripts/install-hooks.sh` installs a `.git/hooks/pre-push` that runs
the same CI gate before every push, so you can't accidentally land a
broken main. Its test step needs `POLI_CONTRACT` set (see
[API contract tests](#api-contract-tests)):

```bash
./scripts/install-hooks.sh
# to skip in an emergency (doc-only changes etc.):
SKIP_PRE_PUSH=1 git push
```

### Stable vs. prerelease channels

Packagist uses Composer's standard stability flags for prereleases —
there is no separate registry tag like npm's `next`. Tag prereleases
as `vX.Y.Z-rc1`, `vX.Y.Z-beta1`, etc.; users opt in by version range:

```bash
composer require poli-page/sdk:^2.0@beta
composer require poli-page/sdk:2.0.0-rc1     # specific prerelease
```

Stable and prerelease tags must never point at the same commit — once a
prerelease is promoted, the next prerelease starts a new pre-suffix
sequence.
