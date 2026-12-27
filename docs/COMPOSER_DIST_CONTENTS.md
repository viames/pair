# Composer Dist Contents

This document defines what should be shipped inside `vendor/viames/pair` when web projects install Pair through Composer.

## Include In Composer Dist

Composer dist archives must include the files that a Pair web application can use directly:

- `src/`: framework runtime classes loaded through Composer autoload.
- `assets/`: JavaScript and CSS copied into web projects by `scripts/copy-assets.php`.
- `translations/`: framework translation files.
- `migrations/`: framework schema migrations that applications may need to apply.
  In Pair 5, `migrations/optional/` contains review templates. Exclude that
  directory from automatic migration discovery. See [index rollout](../UPGRADE_V5.md#mysql-indexes).
- `bin/pair`: Composer binary entry point.
- `scripts/copy-assets.php`: asset installation helper.
- `scripts/update-version-from-tag.php`: application version helper used by consuming Composer scripts.
- `scripts/upgrade-to-v4.php` for the preceding migration. The v2 and v3 tools remain in the [Pair 4 checkout](../UPGRADE_V4.md#upgrade-tool).
- `scripts/benchmark-v4.php` and `scripts/BenchmarkRunner.php` for the migration and performance commands.
- `composer.json`, `README.md`, `UPGRADE_V4.md`, `SECURITY.md`, and `LICENSE`: package metadata and project-facing reference material.

## API edition

Build `viames/pair-api` with [the preview instructions](../UPGRADE_V5.md).
The full package is the source of the API archive. The API edition retains
the CLI, shared PHP runtime, translations and migrations. See the exact
service and standalone view helper exclusions in `scripts/package-api.php`.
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
including Composer metadata and the CLI proxy, total less than 1,048,576 bytes.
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
- release-maintenance scripts such as `scripts/update-version-from-release.php`.
- local editor, environment, and generated files.

The mobile stacks are useful source assets for native app development, but they are not required by PHP web applications using Pair 4. They should be consumed from the Pair Git repository or from future dedicated package distribution channels, not from a web project's Composer vendor directory.

## Verify the installed package

Run `composer test:install` from the framework checkout after installing dev
dependencies. The [installation test](../tests/Integration/Composer/README.md)
archives the working tree using Composer's dist filters, installs it through a
local artifact repository, checks that repository-only files and nested vendor
trees are absent, and executes real generated binaries in normal/custom vendor
directories. Unit tests of `MakeCommand` alone cannot verify this packaging path.
