[![Pair 5 — Build blazing-fast PHP apps with coding agents](.github/assets/cover-pair-5.jpg)](docs/benchmarks/pair-5/README.md)

# Pair 5

**Build blazing-fast PHP apps with coding agents**

Pair 5 is a development preview for server-rendered apps and APIs. Use the same
[Pair skills](#pair-for-coding-agents) with Claude Code, Codex or another coding agent.

- **25K+ JSON requests/s.** The full edition served 25,046 requests per second
  on a public JSON endpoint in a 60-second local HTTP test on Apple M4 with
  four PHP-FPM workers and 16 concurrent clients.
- **Zero third-party Composer packages required at runtime.** Both editions
  use PHP extensions. Install `psr/log` 2 or 3 for optional PSR-3 support.
- **Under 1 MiB for Pair 5 API.** The optimized `vendor/` directory measured
  1,032,822 bytes, including Composer's autoloader and the Pair CLI.

[See the results and reproduce the benchmark](docs/benchmarks/pair-5/README.md)
comparing Pair 5 with Laravel, Symfony, Slim, CodeIgniter and CakePHP.

See [Pair 5 installation and migration](UPGRADE_V5.md) to try either
edition locally. Existing applications can stay on the stable Pair 4 line.

[Website](https://viames.github.io/pair/) ·
[Packagist](https://packagist.org/packages/viames/pair) ·
[Documentation](https://github.com/viames/pair/wiki) ·
[Starter project](https://github.com/viames/pair_boilerplate) ·
[Pair plugin for coding agents](#pair-for-coding-agents) ·
[Releases](https://github.com/viames/pair/releases) ·
[Security](https://github.com/viames/pair/blob/main/SECURITY.md)

[![CI](https://github.com/viames/pair/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/viames/pair/actions/workflows/ci.yml?query=branch%3Amain)
[![Total downloads](https://poser.pugx.org/viames/pair/downloads)](https://packagist.org/packages/viames/pair)
[![Latest release](https://img.shields.io/packagist/v/viames/pair)](https://packagist.org/packages/viames/pair)
[![License](https://poser.pugx.org/viames/pair/license)](https://packagist.org/packages/viames/pair)
[![PHP requirement](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fviames%2Fpair%2Fmain%2Fcomposer.json&query=%24.require.php&label=PHP&color=777BB4)](https://github.com/viames/pair/blob/main/composer.json)

> The optional [Pair plugin](https://github.com/viames/pair-plugin) provides the
> same six version-aware skills for Claude Code, Codex and other coding agents.
> [Claude Code](#pair-plugin-for-claude-code) · [Codex](#pair-plugin-for-codex) ·
> [Other agents](https://github.com/viames/pair-plugin#install)

Pair is designed for small and medium PHP/MySQL applications where clear
architecture, low operational overhead and long-term maintainability matter
more than a heavy frontend toolchain.

It combines explicit MVC responses, an ActiveRecord-style ORM, CRUD and OpenAPI
tooling, progressive enhancement, authentication helpers and conservative
upgrade tooling in a codebase intended to remain inspectable by both people and
AI-assisted workflows.

[Quick start](#quick-start) · [Coding agents](#pair-for-coding-agents) · [Application development](#application-development) · [Requirements](#requirements) ·
[Documentation](#documentation) · [Development](#development)

## Status

| Line | Status | Use |
| --- | --- | --- |
| Pair 5 `v5` | Local preview | Test migrations and API-only installations |
| Pair 4 releases | Stable | New and current applications |
| Pair 4 `main` | Unreleased | Framework development and upcoming changes |
| Pair 3 | Maintenance | Existing applications awaiting migration |

The current stable release is [Pair 4.5.1](https://github.com/viames/pair/releases/tag/4.5.1).

Pair 4 is used in production across the maintainer's applications. The
[release history](https://github.com/viames/pair/releases) lists published versions;
see the [upgrade guide](https://github.com/viames/pair/blob/main/UPGRADE_V4.md)
for migration from earlier lines.

Pair 4.5.1 adds service contracts and lazy adapters, expands ORM regression
coverage, and adds PHPStan and repeatable benchmarks to framework CI.
Review the [4.5.1 upgrade notes](https://github.com/viames/pair/blob/main/UPGRADE_V4.md#pair-451-orm-adapter-contracts-and-framework-quality)
before updating an existing application.

## Quick start for stable Pair 4

With the [requirements](#requirements) installed, create an application with
authentication, ACL, migrations and localization:

```sh
composer create-project viames/pair_boilerplate my-project
cd my-project
```

The stable [starter 4.0.0](https://github.com/viames/pair_boilerplate/releases/tag/4.0.0)
requires Pair ^4.1.12. Composer resolves stable dependencies and creates the new
application's own `composer.lock`; commit that lock with your application.

1. Serve the project through Apache with `mod_rewrite` and `.htaccess` overrides
   enabled. If it is inside your local document root, open
   `http://localhost/my-project/`; otherwise use your configured virtual-host URL.
   See the [starter setup](https://github.com/viames/pair_boilerplate#installation)
   for the Apache configuration.
2. Follow the browser installer using a dedicated new or empty MySQL database
   and an account permitted to initialize it. The installer imports the schema and seed data,
   writes `.env` and creates the first administrator. It requires `fileinfo`
   in addition to the framework's required PHP extensions.
3. Log in with the generated credentials, change the initial password and run
   the administrator's **Self test** module.

For an existing application, install the framework directly:

```sh
composer require "viames/pair:^4.5.1"
```

Then follow the [bootstrap guide](https://github.com/viames/pair/wiki/index)
and [environment reference](https://github.com/viames/pair/wiki/Configuration-file)
to configure its database and `public/index.php`.

## Pair for coding agents

The [Pair plugin](https://github.com/viames/pair-plugin), maintained alongside the
framework, helps coding agents work with Pair applications and framework source. Its six
skills identify the installed Pair version and guide module development, API
validation and access checks, forms, migration reviews and generated CRUD reviews.
On-demand references cover authentication, ORM, integrations and upgrades.

See the [installation guide](https://github.com/viames/pair-plugin#install) for
GitHub Copilot CLI, Gemini CLI, Grok Build, Cursor and Google Antigravity.
OpenCode and compatible JetBrains agents can load the same skills from the
project's `.agents/skills/` directory.

### Pair plugin for Claude Code

```sh
claude plugin marketplace add viames/pair-plugin
claude plugin install pair@viames-pair
```

Start a new Claude Code session in your Pair project and invoke `/pair:pair`.

### Pair plugin for Codex

Install the plugin with a Codex version that supports Git marketplaces.

```sh
codex plugin marketplace add viames/pair-plugin
codex plugin add pair@viames-pair
```

Start a new Codex chat in your Pair project and invoke `@Pair`.

### Example request

> Review the orders API's validation and access checks using the installed
> Pair version, and run the relevant tests.

The plugin supplies instructions and references. It uses the agent's existing tools
and permissions. Your application's PHP/Composer environment is still required,
and installing the plugin does not upgrade Pair.

[Plugin documentation and updates](https://github.com/viames/pair-plugin#readme) ·
[Available skills](https://github.com/viames/pair-plugin#skills) ·
[Releases](https://github.com/viames/pair-plugin/releases)

## Why Pair

- [Explicit controllers](https://github.com/viames/pair/wiki/Controller), typed page state and page, fragment, JSON, text and empty responses
- [ActiveRecord](https://github.com/viames/pair/wiki/ActiveRecord) persistence, casting, relations and collections
- [Forms](https://github.com/viames/pair/wiki/Form), validation, CSRF, authentication, ACL and sessions
- [API and CRUD tooling](https://github.com/viames/pair/wiki/API) with explicit read models and OpenAPI contracts
- [PairUI](https://github.com/viames/pair/wiki/PairUI.js) progressive enhancement, PWA, push and passkeys without a mandatory frontend build
- [PairMotion](https://github.com/viames/pair/wiki/PairMotion.js) is a standalone, build-free JavaScript and CSS library for sites and dashboards. Start with the [animation catalog and minimal HTML](https://viames.github.io/pair/docs/examples/pair-motion-recipes.html), look up a [public API call by task](https://viames.github.io/pair/docs/examples/pair-motion-recipes.html#api), or try the [composed examples](https://viames.github.io/pair/docs/examples/pair-motion.html).
- [PairNavigation](https://github.com/viames/pair/wiki/PairNavigation.js) compact bottom navigation with optional tab-local section restoration, available since Pair 4.4.8
- Native iOS/Android helpers and [optional integrations](https://github.com/viames/pair/wiki/Integrations)
- Conservative upgrade tooling, logging, diagnostics and tests across supported PHP versions

## A Pair 4 page

An explicit controller passes a named, immutable state object to its layout.
These files belong to an application's `modules/welcome/` directory.

`classes/WelcomePageState.php`:

```php
<?php

/** Data rendered by the welcome page. */
final readonly class WelcomePageState {

	/** Create the page state. */
	public function __construct(public string $message) {}

}
```

`controller.php`:

```php
<?php

use Pair\Web\Controller;
use Pair\Web\PageResponse;

require_once __DIR__ . '/classes/WelcomePageState.php';

/** Render the welcome module. */
final class WelcomeController extends Controller {

	/** Return the default page with explicit state. */
	public function defaultAction(): PageResponse {

		return $this->page('default', new WelcomePageState('Hello Pair'), 'Welcome');

	}

}
```

`layouts/default.php`:

```php
<main>
	<h1><?= htmlspecialchars($state->message, ENT_QUOTES, 'UTF-8') ?></h1>
</main>
```

Default routes use the form `/<module>/<action>/<params...>`. Legacy Pair
controllers and views remain available as migration bridges, while new Pair 4
modules should use explicit response contracts.

For a complete controller/state/layout example, see the
[implementation patterns](https://github.com/viames/pair/blob/main/PAIR_PATTERNS.md#controller-and-page-response).

## Application development

In the starter project, run generators through its local CLI wrapper:

```sh
composer run pair -- make:module orders
composer run pair -- make:api catalogapi
composer run pair -- make:crud order --table=orders --fields=id,customer_id,total_amount
```

In the Pair 5 preview, `vendor/bin/pair db:indexes --json` inspects MySQL
indexes without changing the database. Add `--workload` to prioritize indexes
for application queries, including joins, correlated existence checks,
simple group counts and flat `UNION` queries. Pair reports its coverage,
weighs reads against write activity and estimates index space.
Use `--snapshot`, `--since` and `--compare` to compare two traffic intervals
without resetting MySQL counters. Add `--covering` to compare a wider key with
a shorter lookup and `--explain` to see SELECT plans with synthetic values.
See the [index guide](UPGRADE_V5.md#mysql-indexes).

Choose unused module names and review generated code using the
[generator guide](https://github.com/viames/pair/wiki/Generator).
For an existing application's major-version upgrade, follow
[UPGRADE_V4.md](https://github.com/viames/pair/blob/main/UPGRADE_V4.md), start from
a clean working tree or verified backup, and pass `--dry-run` explicitly before
writing changes. Tool mode defaults differ between upgrade generations.

## Requirements

- PHP 8.4.1 or later within PHP 8.x; PHP 8.5 recommended
- MySQL 8.0 or later for the default database driver
- Composer 2.2 or newer for CLI support with custom vendor or bin directories
- Apache 2.4 with `mod_rewrite` for the standard web setup
- PHP extensions: `curl`, `intl`, `json`, `mbstring`, `pdo`, `pdo_mysql`

Pair 4.1.12 supports MySQL 26.10 alongside MySQL 8.0/8.4 and uses `utf8mb4`
connection defaults. The test matrix is described under [Development](#development).
See the [database reference](https://github.com/viames/pair/wiki/Database#mysql-compatibility-and-unicode)
and [upgrade notes](https://github.com/viames/pair/blob/main/UPGRADE_V4.md#pair-4112-mysql-2610-and-utf8mb4)
for connection behavior, existing schema requirements and rollout guidance.

Feature-specific extensions are optional for the core runtime: `fileinfo` for
MIME detection, `openssl` for passkeys, `redis` for Redis integrations and
`xdebug` for debugging. AWS S3 and Stripe integrations also require their
respective SDKs; see [Integrations](https://github.com/viames/pair/wiki/Integrations).

## Development

For framework contributors, start with
[AGENTS.md](https://github.com/viames/pair/blob/main/AGENTS.md) and the
[source map](https://github.com/viames/pair/blob/main/SKILL.md).
Run checks from the framework checkout:

```sh
composer install
composer analyse
composer test
node --test tests/js/*.test.cjs
composer test:install
```

The [installation check](https://github.com/viames/pair/tree/main/tests/Integration/Composer)
tests real Composer archives and consuming projects offline. Add
`-- ../pair_boilerplate` to verify stable starter creation as well; it needs
the development-only PHP `zip` extension. Optional database checks use a guarded
disposable schema and never read an application's credentials.

Database compatibility has a separate real-server suite: `composer test:mysql`.
Provision a disposable schema and a restricted account using the
[MySQL integration guide](https://github.com/viames/pair/tree/main/tests/Integration/MySql).
The configured CI matrix targets PHP 8.4/8.5 with MySQL 8.0, 8.4 and 26.10;
the unit suite does not require a MySQL server.

See the [reproducible HTTP comparison](docs/benchmarks/pair-5/README.md) for
cross-framework results. Run `composer benchmark` for internal measurements or
`composer run benchmark-v4` for the original migration table. The
[quality guide](https://github.com/viames/pair/blob/main/docs/QUALITY.md)
covers the PHPStan baseline, JSON reports and optional regression thresholds.

For internals, see the [architecture](https://github.com/viames/pair/blob/main/PAIR_ARCHITECTURE.md)
and [database metadata cache](https://github.com/viames/pair/blob/main/docs/DATABASE_METADATA_CACHE.md).
For publication, follow the [release workflow](https://github.com/viames/pair/blob/main/RELEASING.md)
and [Composer package contents](https://github.com/viames/pair/blob/main/docs/COMPOSER_DIST_CONTENTS.md).

## Documentation

Choose a guide by task:

| Task | Guide |
| --- | --- |
| Start an application | [Starter project](https://github.com/viames/pair_boilerplate), [bootstrap](https://github.com/viames/pair/wiki/index), [configuration](https://github.com/viames/pair/wiki/Configuration-file) |
| Work on Pair with a coding agent | [Companion plugin](#pair-for-coding-agents), [installation by agent](https://github.com/viames/pair-plugin#install), [six skills](https://github.com/viames/pair-plugin#skills) |
| Build modules and APIs | [Wiki learning paths and class reference](https://github.com/viames/pair/wiki), [generator](https://github.com/viames/pair/wiki/Generator) |
| Enhance server-rendered pages | [PairUI](https://github.com/viames/pair/wiki/PairUI.js), [PairMotion](https://github.com/viames/pair/wiki/PairMotion.js), [PWA and service worker](https://github.com/viames/pair/wiki/PWA) |
| Upgrade an application | [Pair 4 upgrade guide](https://github.com/viames/pair/blob/main/UPGRADE_V4.md) |
| Contribute to Pair | [Framework development](#development), [implementation patterns](https://github.com/viames/pair/blob/main/PAIR_PATTERNS.md) |

For native clients, start with [mobile auth setup](https://github.com/viames/pair/blob/main/docs/MOBILE_AUTH_APP_SETUP.md),
then the [iOS](https://github.com/viames/pair/blob/main/docs/MOBILE_IOS_STACK.md)
or [Android](https://github.com/viames/pair/blob/main/docs/MOBILE_ANDROID_STACK.md) guide.

The wiki follows `main` and may document unreleased changes. Compare examples
with the source for the Pair version installed in your application.

## Maintainer

Pair is created and maintained by [Viames Marino](https://github.com/viames).
His professional practice, [VM Ingegneria](https://vmingegneria.it/), covers
external technical direction, software modernization and governed AI integration.

For a professional project, use the [VM Ingegneria contact form](https://vmingegneria.it/#contatti).
For framework usage and contributions, use the documentation and repository channels above.

## Security

Report vulnerabilities privately by following [SECURITY.md](https://github.com/viames/pair/blob/main/SECURITY.md). Do
not open a public issue for an unassessed security report.

## Contributing

Focused pull requests are welcome. Include tests when behavior changes and
update the owning documentation when commands, requirements or public contracts
change.

## License

MIT
