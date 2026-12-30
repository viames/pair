[![Pair 5 — Build blazing-fast PHP apps with coding agents](https://raw.githubusercontent.com/viames/pair/v5/.github/assets/cover-pair-5.jpg)](https://viames.github.io/pair/docs/benchmarks/pair-5/)

# Pair 5

**Build blazing-fast PHP apps with coding agents**

[Pair 5.0.0-alpha.4](https://github.com/viames/pair/releases/tag/5.0.0-alpha.4)
is a development preview for server-rendered apps and APIs. Use the same
[Pair skills](#pair-for-coding-agents) with Claude Code, Codex or another coding agent.

[Try Pair 5](#try-pair-5) · [Changes in alpha.4](https://github.com/viames/pair/wiki/Pair-5-preview#changes-in-alpha4) · [Stable Pair 4](#quick-start-for-stable-pair-4)

- **Zero third-party Composer packages required at runtime.** Both editions
  use PHP extensions. Install `psr/log` 2 or 3 for optional PSR-3 support.
- **Under 900 KiB for Pair 5 API.** The [installation test](https://github.com/viames/pair/blob/v5/tests/Integration/Composer/README.md)
  counts all regular files in an optimized `vendor/`, including the autoloader and CLI.
  The alpha.4 release build fits this limit with optimized autoloading.

## Pair 5.0.0-alpha.2 benchmarks on Apple M4

[Compare all six scenarios](https://viames.github.io/pair/docs/benchmarks/pair-5/) ·
[Methodology, confirmation runs and CSV data](https://viames.github.io/pair/docs/benchmarks/pair-5/alpha2-m4/)

The table shows median HTTP requests per second across five starts in the main
series. The local test used Apple M4, PHP 8.5.12, four PHP-FPM workers and 16
concurrent clients. Both Pair editions use the published `5.0.0-alpha.2` packages.
Bold indicates the highest median in each column.

| Framework | Public JSON | Escaped HTML | 20 public rows | API key | Bearer profile | Bearer + 20 orders |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Pair 5 | 21,471 | **25,832** | 6,278 | **12,909** | **12,725** | 3,611 |
| Pair 5 API | **22,954** | 25,264 | **6,416** | 11,761 | 12,681 | **3,742** |
| Slim 4.16.3 | 20,425 | 22,988 | 5,443 | 12,294 | 12,442 | 3,593 |
| CakePHP 5.4.6 | 13,404 | 15,417 | 5,771 | 9,053 | 9,580 | 3,278 |
| Symfony 8.2.2 | 11,356 | 14,305 | 5,626 | 9,016 | 9,100 | 3,261 |
| CodeIgniter 4.7.7 | 8,389 | 10,713 | 5,071 | 7,042 | 6,890 | 2,996 |
| Laravel 13.49.0 | 4,806 | 5,456 | 3,570 | 4,462 | 4,411 | 2,248 |

[Linux results for 5.0.0-alpha.2](https://github.com/viames/pair/blob/v5/docs/benchmarks/pair-5/README.md#linux-http-results-for-alpha2)

## Development build benchmarks

On Apple M4, the [development build `1e92f7f`](https://viames.github.io/pair/docs/benchmarks/pair-5/?mode=http)
served 25,046 public JSON requests per second in a separate 60-second run of the full edition.

In a [Linux benchmark against Slim 4.16.3](https://github.com/viames/pair/blob/v5/docs/benchmarks/pair-5/tail.md),
both **Pair 5 development builds** delivered **lower p99 latency and higher
throughput in all six tests** with [prepared PHP settings](https://github.com/viames/pair/blob/v5/UPGRADE_V5.md#prepared-configuration).
Each authenticated request returned the customer's public profile and 20
orders. At 32, 64 and 128 concurrent clients, median p99 was **2.85% to
6.84% lower** for Pair 5 and **1.93% to 4.46% lower** for Pair 5 API.
With the default `.env` file, the full edition had lower p99 in six tests
and the API edition in five.

## Try Pair 5

### Create a web application with MySQL

[Pair Boilerplate 5.0.0-alpha.4](https://github.com/viames/pair_boilerplate/releases/tag/5.0.0-alpha.4)
installs the full `viames/pair` package with sign-in, user and group management,
permissions, localization, migrations and a REST API.

Install the [requirements](#requirements) plus the PHP `fileinfo` extension.
Check the [Apache rules](https://github.com/viames/pair/wiki/htaccess) and enable `mod_rewrite` and `.htaccess` overrides. Run these commands
from your local Apache document root.

```sh
composer create-project viames/pair_boilerplate my-app 5.0.0-alpha.4
cd my-app
composer show viames/pair
```

Open `http://localhost/my-app/` or your virtual host URL. Use a new or empty
MySQL database and save the generated administrator password. Sign in, change
the password and run **Self test**. Commit the new application's `composer.lock`
and keep `.env` private.

The [Pair 5 setup guide](https://github.com/viames/pair/wiki/Pair-5-preview#create-a-web-application-with-mysql)
walks you through the installer and your first module.

### Try the local demo without MySQL

With [PHP and Composer](#requirements), use [Pair Starter](https://github.com/viames/pair-starter)
to explore a local API example.

```sh
composer create-project viames/pair-starter pair-demo 5.0.0-alpha.4
cd pair-demo
php pair serve
```

Open [the welcome page](http://127.0.0.1:8080/) and try [GET /api/health](http://127.0.0.1:8080/api/health).
Expect `{"ok":true}`. Run `composer test` in a second terminal from `pair-demo`
for the authenticated customers example.

For an existing test project, [choose full or API](UPGRADE_V5.md#installation).
Use [Pair 4](#quick-start-for-stable-pair-4) for the stable line.

[Website](https://viames.github.io/pair/) ·
[Packagist](https://packagist.org/packages/viames/pair) ·
[Documentation](https://github.com/viames/pair/wiki) ·
[Pair Boilerplate](https://packagist.org/packages/viames/pair_boilerplate#5.0.0-alpha.4) ·
[Pair Starter](https://github.com/viames/pair-starter) ·
[Pair plugin for coding agents](#pair-for-coding-agents) ·
[Releases](https://github.com/viames/pair/releases) ·
[Security](https://github.com/viames/pair/blob/main/SECURITY.md)

[![CI](https://github.com/viames/pair/actions/workflows/ci.yml/badge.svg?branch=v5)](https://github.com/viames/pair/actions/workflows/ci.yml?query=branch%3Av5)
[![Total downloads](https://poser.pugx.org/viames/pair/downloads)](https://packagist.org/packages/viames/pair)
[![Pair 5 preview](https://img.shields.io/badge/preview-5.0.0--alpha.4-2854cf)](https://github.com/viames/pair/releases/tag/5.0.0-alpha.4)
[![License](https://poser.pugx.org/viames/pair/license)](https://packagist.org/packages/viames/pair)
[![PHP requirement](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fviames%2Fpair%2Fv5%2Fcomposer.json&query=%24.require.php&label=PHP&color=777BB4)](https://github.com/viames/pair/blob/v5/composer.json)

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

[Try Pair 5](#try-pair-5) · [Stable Pair 4 quick start](#quick-start-for-stable-pair-4) · [Coding agents](#pair-for-coding-agents) · [Application development](#application-development) · [Requirements](#requirements) ·
[Documentation](#documentation) · [Development](#development)

## Status

| Line | Status | Use |
| --- | --- | --- |
| Pair 5 `v5` | Development preview | Try the full or API edition and test upgrades |
| Pair 4 releases | Stable | New and current applications |
| [Pair 4 `main`](https://github.com/viames/pair/tree/main) | Development | [Compare with 4.6.0](https://github.com/viames/pair/compare/4.6.0...main) |
| Pair 3 | Maintenance | Existing applications awaiting migration |

The current stable release is [Pair 4.6.0](https://github.com/viames/pair/releases/tag/4.6.0).

Pair 4 is used in production across the maintainer's applications. The
[release history](https://github.com/viames/pair/releases) lists published versions;
see the [upgrade guide](https://github.com/viames/pair/blob/main/UPGRADE_V4.md)
for migration from earlier lines.

Pair 4.6.0 defers database connections until first use and reduces session
cleanup work. Both 4.6.0 and 5.0.0-alpha.4 route each configured API module
to its own controller and preserve model error messages. Review the
[4.6.0 upgrade notes](https://github.com/viames/pair/blob/4.6.0/UPGRADE_V4.md#pair-460)
for the `psr/log` requirement and checks for existing applications.

## Quick start for stable Pair 4

With the [requirements](#requirements) installed, create an application with
authentication, ACL, migrations and localization:

```sh
composer create-project viames/pair_boilerplate my-project "^4.0"
cd my-project
composer show viames/pair
```

The stable [starter 4.0.0](https://github.com/viames/pair_boilerplate/releases/tag/4.0.0)
requires Pair ^4.1.12. Composer resolves stable dependencies and creates the new
application's own `composer.lock`; commit that lock with your application.

1. Serve the project through Apache with `mod_rewrite` and `.htaccess` overrides
   enabled. If it is inside your local document root, open
   `http://localhost/my-project/`; otherwise use your configured virtual-host URL.
   See the [starter setup](https://github.com/viames/pair_boilerplate/blob/4.0.0/README.md#apache-configuration)
   for the Apache configuration.
2. Follow the browser installer using a dedicated new or empty MySQL database
   and an account permitted to initialize it. The installer imports the schema and seed data,
   writes `.env` and creates the first administrator. It requires `fileinfo`
   in addition to the framework's required PHP extensions.
3. Log in with the generated credentials, change the initial password and run
   the administrator's **Self test** module.

For an existing application, install the framework directly:

```sh
composer require "viames/pair:^4.6.0"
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

### Build the same API with Claude Code or Codex

Start from the [clean exercise](https://github.com/viames/pair-starter#agent-exercise)
and give either tool the same task.

> Build an authenticated read-only customers API with Pair 5. Check the
> API key before validating pagination. Document the endpoint in OpenAPI,
> keep the health route working and run the HTTP tests.

Compare your changes with the [reference controller](https://github.com/viames/pair-starter/blob/main/modules/api/controller.php),
[contract](https://github.com/viames/pair-starter/blob/main/openapi.json) and
[tests](https://github.com/viames/pair-starter/blob/main/tests/http.php).
Without a key the endpoint returns HTTP 401. With a valid demo key,
`GET /api/customers?page=2` returns the second page.

```json
{"data":[{"id":3,"name":"Kai"}],"page":2,"total":3}
```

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

## A Pair 5 page

In the full edition, an explicit controller passes a named, immutable state
object to its layout.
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

Default routes use the form `/<module>/<action>/<params...>`. Web actions
return an explicit response. A missing action returns HTTP 404. See the
[Pair 5 migration checklist](UPGRADE_V5.md#before-leaving-pair-4) for modules
that use the old controller or view base.

For a complete controller/state/layout example, see the
[implementation patterns](PAIR_PATTERNS.md#controller-and-page-response).

## Application development

From a consuming project with Pair 5 installed, use the Composer binary.
Use the full edition for a web module.

```sh
vendor/bin/pair make:module orders
vendor/bin/pair make:crud order --table=orders --fields=id,customer_id,total_amount
```

For a project without an API module, `vendor/bin/pair make:api api` creates
the default controller. Pair Boilerplate already includes this module. See
[API dispatch](https://github.com/viames/pair/wiki/Application#api-module-names)
and the [alpha.4 upgrade notes](UPGRADE_V5.md#changes-in-alpha4) before
using another module name.

Before upgrading an app, run [`vendor/bin/pair upgrade:check --json`](UPGRADE_V5.md#check-a-pair-4-application)
on a copy to get file names, line numbers and migration suggestions.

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
For an existing application, follow the
[Pair 5 migration checklist](UPGRADE_V5.md#before-leaving-pair-4) on a copy.
Applications on Pair 3 or earlier should first follow the
[Pair 4 upgrade guide](UPGRADE_V4.md).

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
[AGENTS.md](AGENTS.md) and the
[source map](SKILL.md).
Run checks from the framework checkout:

```sh
composer install
composer analyse
composer test
node --test tests/js/*.test.cjs
composer test:install
```

The [installation check](tests/Integration/Composer/README.md) tests both
Composer editions offline in clean consuming projects and requires PHP `zip`.
For [Pair Boilerplate 5.0.0-alpha.4](https://github.com/viames/pair_boilerplate/tree/5.0.0-alpha.4),
run `php tests/install.php` in the starter checkout. The framework's
[optional starter fixture](tests/Integration/Composer/README.md#include-the-starter)
uses a different Composer version constraint.

Database compatibility has a separate real-server suite: `composer test:mysql`.
Provision a disposable schema and a restricted account using the
[MySQL integration guide](tests/Integration/MySql/README.md).
The configured CI matrix targets PHP 8.4/8.5 with MySQL 8.0, 8.4 and 26.10;
the unit suite does not require a MySQL server.

See the [reproducible HTTP comparison](https://github.com/viames/pair/blob/v5/docs/benchmarks/pair-5/README.md) for
cross-framework results. Run `composer benchmark` for internal measurements or
`composer run benchmark-v4` for the original migration table. The
[quality guide](docs/QUALITY.md)
covers the PHPStan baseline, JSON reports and optional regression thresholds.

For internals, see the [architecture](PAIR_ARCHITECTURE.md)
and [database metadata cache](docs/DATABASE_METADATA_CACHE.md).
For publication, follow the [release workflow](RELEASING.md)
and [Composer package contents](docs/COMPOSER_DIST_CONTENTS.md).

## Documentation

Choose a guide by task:

| Task | Guide |
| --- | --- |
| Create a Pair 5 application | [Pair Boilerplate with MySQL](#create-a-web-application-with-mysql), [standalone demo](#try-the-local-demo-without-mysql) |
| Add Pair 5 to an existing project | [Install the full or API preview](UPGRADE_V5.md#installation) |
| Start a stable Pair 4 application | [Pair 4 quick start](#quick-start-for-stable-pair-4), [bootstrap](https://github.com/viames/pair/wiki/index), [configuration](https://github.com/viames/pair/wiki/Configuration-file) |
| Work on Pair with a coding agent | [Companion plugin](#pair-for-coding-agents), [installation by agent](https://github.com/viames/pair-plugin#install), [six skills](https://github.com/viames/pair-plugin#skills) |
| Build modules and APIs | [Wiki learning paths and class reference](https://github.com/viames/pair/wiki), [generator](https://github.com/viames/pair/wiki/Generator) |
| Enhance server-rendered pages | [PairUI](https://github.com/viames/pair/wiki/PairUI.js), [PairMotion](https://github.com/viames/pair/wiki/PairMotion.js), [PWA and service worker](https://github.com/viames/pair/wiki/PWA) |
| Upgrade an application | [Pair 5 migration checklist](UPGRADE_V5.md#before-leaving-pair-4), [Pair 4 upgrade guide](UPGRADE_V4.md) |
| Contribute to Pair | [Framework development](#development), [implementation patterns](PAIR_PATTERNS.md) |

For native clients, start with [mobile auth setup](docs/MOBILE_AUTH_APP_SETUP.md),
then the [iOS](docs/MOBILE_IOS_STACK.md)
or [Android](docs/MOBILE_ANDROID_STACK.md) guide.

The wiki uses Pair 4 as its stable reference. The versioned guides in this
checkout cover the Pair 5 preview. Compare class examples with the installed
Pair version.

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
