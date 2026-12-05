# Contributing

Thank you for contributing to Import & Export. This document describes how the
repository is organised and how changes get from an idea into a release.

## Development environment

A DDEV based environment with one TYPO3 installation per supported major
version is available in
[t3import-export-bundle](https://github.com/dwenzel/t3import-export-bundle).
It checks out this repository into `packages/t3import_export` and lets you
switch between TYPO3 versions (`ddev t3-switch 12`) and run the tests of the
active branch (`ddev ext test:unit`).

## Branching model

The repository follows a branching model adapted from GitLab Flow.

### main

* `main` supports the newest TYPO3 version.
* `main` is protected. Changes are integrated only through pull requests,
  after the automated checks have passed.
* There are no `develop` or `release/*` branches.

### Support branches for older TYPO3 versions

Older TYPO3 major versions are maintained in support branches:

```
support/typo3-v{major}        e.g. support/typo3-v12
```

* A support branch is created from the last tag that supports that TYPO3
  version, as soon as a fix or change for that version is needed.
* Fixes and features for an older TYPO3 version are merged into its support
  branch through pull requests.
* Releases from a support branch continue the version line of that branch
  (e.g. 2.0.1 -> 2.0.2 on `support/typo3-v12`).
* Support branches are protected like `main`. They are deleted at the earliest
  when the TYPO3 major version is no longer maintained (no ELTS anymore).

The current branches and releases are listed in the
[support matrix](README.md#support-matrix).

### Feature branches

All work happens in feature branches. Every change starts with a GitHub issue;
name the branch after it:

```
feature/{issue-number}-{title-in-kebab-case}
feature/{title-in-kebab-case}        # only if there is no issue
```

Examples: `feature/22-typo3-13`, `feature/fix-csv-delimiter`

* Branch from `main`, or from `support/typo3-v{major}` if the change only
  concerns an older TYPO3 version.
* Branch names consist of lowercase alphanumeric characters and `-`. Other
  characters are not allowed, apart from the `/` after the prefix.
* The prefixes `environment/`, `hotfix/` and `renovate/` and the names `live`,
  `production`, `pre-production`, `staging`, `integration`, `hardening` and
  `acceptance` are reserved.

Branches that are no longer maintained but should not be lost are kept as tags
under `archive/` (for example `archive/develop`).

### Which branch does my pull request target?

| Change                                              | Target                       |
|-----------------------------------------------------|------------------------------|
| Feature or fix for the newest TYPO3 version         | `main`                       |
| Fix that also affects older TYPO3 versions          | `main` first, then one pull request per affected `support/typo3-v{major}` (cherry-pick) |
| Fix that only affects an older TYPO3 version        | `support/typo3-v{major}`     |
| Compatibility with a new TYPO3 major version        | `main` (results in a new major version, see below) |

## Workflow

1. Create or pick a GitHub issue.
2. Create a feature branch from the target branch.
3. Make the change, including tests. Add an entry to the section `Unreleased`
   of `CHANGELOG.md`. For a breaking change or a deprecation, also describe in
   [Deprecations](Documentation/DEPRECATIONS.rst) who is affected and how to
   migrate, and prefix the commit message with `[!!!]`.
4. Run tests and linters locally (see
   [Development guide](Documentation/DEVELOPMENT.rst)).
5. Open a pull request into the target branch and reference the issue
   (`Closes #12`).
6. The pull request is merged after the checks have passed and it has been reviewed.
7. Delete the feature branch after merging.

## Commit messages

Commit messages are short and start with one of these tags:

`[FEATURE]` `[TASK]` `[BUGFIX]` `[DOC]` `[CI]` `[SECURITY]` `[RELEASE]` `[WIP]` `[DRAFT]`

Example: `[BUGFIX] Write file without accessing default folder of storage`

Breaking changes are prefixed with `[!!!]`, e.g.
`[!!!][TASK] Remove rendering content with TypoScript`.

`[WIP]` and `[DRAFT]` commits are not merged into `main` or a support branch.

## Releases

* Only tags are released. Tags follow [Semantic Versioning](https://semver.org/)
  without prefix (e.g. `3.0.0`).
* Support for a new TYPO3 major version always results in a new major version
  of the extension. Before that, a support branch is created for the previous
  TYPO3 version from its last tag.
* The version that `main` is working towards is the branch alias in
  `composer.json` (e.g. `"dev-main": "4.0.x-dev"`), so that a project can
  require the development state as `4.0.x-dev`. Support branches have no
  branch alias.

### Release steps

1. Open a pull request into `main` or the support branch (commit tag
   `[RELEASE]`, e.g. `[RELEASE] Prepare 4.0.0`) that
   * replaces `## Unreleased` in `CHANGELOG.md` with the version and the
     date, e.g. `## 4.0.0 - 2026-12-01`, and adds an empty `## Unreleased`
     section above it,
   * after a major or minor release, renames the section `Unreleased` in
     `Documentation/DEPRECATIONS.rst` to the version (e.g. `Changed in 4.1`)
     and adds an empty section `Unreleased` above it,
   * sets the version in `ext_emconf.php`,
   * after a major or minor release from `main`, sets the branch alias in
     `composer.json` to the next minor version (e.g. `4.1.x-dev`),
   * updates the support matrix in `README.md` (on `main`; for a release from
     a support branch in a separate pull request into `main`).
2. After the pull request has been merged and the checks on the branch have
   passed, tag the merge commit:
   ```bash
   git tag 4.0.0 <merge-commit> && git push origin 4.0.0
   ```
3. Create a GitHub release for the tag with the section of `CHANGELOG.md` as
   description.
4. Check that the version is available on
   [Packagist](https://packagist.org/packages/cpsit/t3import_export) and in the
   [TYPO3 Extension Repository](https://extensions.typo3.org/extension/t3import_export).

Tags are published to the TYPO3 Extension Repository (TER) by the workflow
`publish.yml`. It checks that the tag matches the version in `ext_emconf.php`
and needs the repository secret `TYPO3_API_TOKEN`. An existing tag can be
published by starting the workflow manually. Packagist picks up new tags
automatically.

### Fixes for several branches

A fix that affects `main` and support branches is merged into `main` first.
It is then cherry-picked into one pull request per support branch, each with
its own entry in the `CHANGELOG.md` of that branch. Releases of the branches
are independent of each other.
