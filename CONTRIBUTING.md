# Contributing

Use Node.js 24+ and a supported PHP version, then install both dependency sets:

```sh
composer install
npm ci
```

`npm ci` installs the local Husky hooks. Before a commit, lint-staged formats supported staged files, checks PHP syntax, and runs the Composer checks. Commit messages must follow [Conventional Commits](https://www.conventionalcommits.org/):

```text
feat: add an expression helper
fix: preserve query binding order
docs: clarify SQL safety
```

PR titles follow the same format because squash-merge titles become the release history. Use `!` or a `BREAKING CHANGE:` footer for breaking changes.

## Checks

```sh
npm run check
npm run format:check
printf '%s\n' 'feat: add an expression helper' | npm run commitlint -- --verbose
```

CI tests the supported PHP/Illuminate combinations. The conventions workflow checks tooling formatting and PR titles.

## Releases

Conventional commits on `main` drive release-please. It opens a release PR updating `CHANGELOG.md`, `VERSION`, and `.release-please-manifest.json`. Merging the release PR creates a draft release and tag. After CI passes, the release workflow builds the tagged source ZIP, generates `SHA256SUMS`, and publishes the release. The workflow explicitly dispatches CI and conventions checks for release PRs created by `GITHUB_TOKEN`.

A manually pushed stable `vMAJOR.MINOR.PATCH` tag follows the same verified archive-and-publish path. The tagged commit must be on `main`. Packagist consumes Git tags as Composer versions.
