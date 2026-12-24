# Releasing

## Versions

`poli-page/sdk` shares its major.minor with the Poli Page API: SDK `0.25.x`
talks to API `0.25` and passes the [API contract](https://github.com/poli-page/api-contract)
`v0.25.0`, and is released once the API runs that version. Patch numbers are
free: a fix to the SDK alone is a patch, whatever the API's patch. A change
of the API contract, a new SDK feature and a raise of the minimum PHP version
are each a minor. The SDK may skip minors when it has nothing to ship for
one. Both `scripts/release.sh` and the Release workflow refuse a tag whose
major.minor differs from the contract version pinned in
`api-contract.pin`.

A release that removes a public symbol of the last one is a major bump (before
1.0.0, a minor). `scripts/check-contract-version.sh`, which both of the above
run, compares the public symbols of `src/` with those of the highest stable tag
below the release, and names what is gone. What is under `PoliPage\Internal` or
marked `@internal` is not public, nor is a method an internal type declares.

`main` carries the version of the next release in `src/Internal/Version.php`,
and the [README](README.md#install-from-a-commit) installs a commit under it.

## Steps

The release steps, from the version bump to the Packagist approval, are in
[CONTRIBUTING.md](CONTRIBUTING.md#releasing).
