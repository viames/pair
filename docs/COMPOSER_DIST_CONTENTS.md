# Composer Dist Contents

This guide describes the full Pair 5 package at `vendor/viames/pair` and the
API package at `vendor/viames/pair-api` for the 5.0.0-alpha.4 preview.

## Include In Composer Dist

The full edition includes the following application files. The [API edition](#api-edition) uses a smaller selection.

- `src/`: framework runtime classes loaded through Composer autoload.
- `assets/`: JavaScript and CSS copied into web projects by `scripts/copy-assets.php`.
- `translations/`: framework translation files.
- `migrations/`: framework schema migrations that applications may need to apply.
  In Pair 5, `migrations/optional/` contains review templates. Exclude that
  directory from automatic migration discovery. See [index rollout](../UPGRADE_V5.md#mysql-indexes).
- `bin/pair`: Composer binary entry point.
- `scripts/copy-assets.php`: asset installation helper.
- `scripts/update-version-from-tag.php`: application version helper used by consuming Composer scripts.
- `scripts/upgrade-to-v4.php` for the preceding migration. Use the historical
  [Pair 4 tools](https://github.com/viames/pair/blob/4.6.0/UPGRADE_V4.md#upgrade-tool)
  for earlier upgrades.
- `scripts/benchmark-v4.php` and `scripts/BenchmarkRunner.php` for the migration and performance commands.
- `composer.json`, `README.md`, `UPGRADE_V5.md`, `UPGRADE_V4.md`,
  `SECURITY.md` and `LICENSE`.

## API edition

Build `viames/pair-api` with [the preview instructions](../UPGRADE_V5.md).
The full package is the source of the API archive. The API edition retains
the CLI, shared PHP runtime, translations, migrations,
license and security policy. The build omits the `assets/` and `scripts/` trees
and the long upgrade guides. It links to the migration guide online.
HTML forms and controls, the visual LogBar inspector and renderer, and
Markdown rendering ship only in the full package. API calls to
`ActiveRecord::getForm()` throw a descriptive `LogicException`.
The API package retains SQL diagnostics, the built-in logger and reports. See [the build script](../scripts/package-api.php) for the
exact service and standalone view helper exclusions.
The full edition includes browser assets, geocoding, Gemini, Meilisearch,
Resend and Supabase. Both editions retain server-side push and the
OpenTelemetry exporter. [Retired helpers](../UPGRADE_V5.md#retired-pair-4-helpers)
are absent from both. The build tool stays in Git.

The API artifact has its own short README. The build compacts PHP under
`src/` only in that artifact. It removes comments, including PHPDoc, and
shortens whitespace. It reparses each file and compares token IDs and text,
including literal strings and attributes, before adding it. A changed
executable token or a shifted `__LINE__` causes a build failure. Use the
matching source checkout for static analysis and comments. Stack trace line
numbers refer to the installed compact files. Code reading PHPDoc through
reflection needs the full edition.

`composer test:install` installs the API edition in a clean consumer with
optimized autoloading and checks that all regular files under `vendor/`,
including Composer metadata and the CLI proxy, total less than 921,600 bytes (900 KiB).
This measures logical file lengths. Allocated filesystem blocks, developer
tools, PHP extensions and application dependencies are outside that budget.

## Keep Only In Git

Repository-only material should stay in Git but not be copied into `vendor/viames/pair`:

- `.github/` and CI configuration.
- `index.md` and `_config.yml`: GitHub Pages entry point and presentation configuration.
- `tests/`, `phpunit.xml.dist`, and PHPUnit cache files.
- `phpstan.neon.dist`, `tools/phpstan/` and the local `.phpstan.cache/` directory.
- `docs/`, including mobile stack and packaging notes.
- `mobile/`, including `PairMobileKit` and `PairMobileAndroid`.
- `vendor/`, because Composer installs Pair dependencies in the consuming project.
- internal planning files such as `PAIR_*`, `RELEASING.md`, and agent/tool instructions.
- `tools/release/` and release-maintenance scripts such as `scripts/update-version-from-release.php`.
- local editor, environment, and generated files.

Consume the iOS and Android stacks from the matching Pair source checkout.

## Verify the installed package

Run `composer test:install` from the framework checkout after installing dev
dependencies. The [installation test](../tests/Integration/Composer/README.md)
archives the working tree using Composer's dist filters, installs it through a
local artifact repository, checks that repository-only files and nested vendor
trees are absent, and executes real generated binaries in normal/custom vendor
directories. Unit tests of `MakeCommand` alone cannot verify this packaging path.
