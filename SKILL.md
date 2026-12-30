---
name: "Pair Framework"
slug: "pair"
version: "5.0.0-alpha.3"
description: "Entry skill for assistants working on the Pair v5 preview repository."
tags:
  - php
  - pair
  - framework
  - review
language: "en"
---

# Pair Framework v5 preview — Quick start

Read [AGENTS.md](AGENTS.md) first. It owns version scope, workflow, conventions,
change hygiene, document ownership, conflict resolution, and completion format.
This file provides navigation and commands for framework development.

## Choose the next document

| Need | Read |
| --- | --- |
| Framework internals and request flow | [Architecture](PAIR_ARCHITECTURE.md) |
| Concrete implementation examples | [Patterns](PAIR_PATTERNS.md) |
| Avoiding assumptions from other frameworks | [Context](PAIR_CONTEXT.md) |
| Work crossing layers, migration, or performance risk | [Task guidance](PAIR_TASKS.md) |
| Installing or migrating to Pair 5 | [Pair 5 preview](UPGRADE_V5.md) |
| Migrating a consuming application to v4 | [Upgrade guide](UPGRADE_V4.md) |
| Application setup and public API reference | [Pair wiki](https://github.com/viames/pair/wiki) |
| Releases and package contents | [Release workflow](RELEASING.md), [Composer dist contents](docs/COMPOSER_DIST_CONTENTS.md) |

For a small local task, stop after this file unless a specific uncertainty
requires another document.

## Component map

Paths are relative to the framework repository, not a consuming application's
`vendor/viames/pair` directory.

| Area | Responsibility and starting points |
| --- | --- |
| `src/Core` | Bootstrap, routing, environment, logging, runtime adapters; `Application.php`, `Router.php`. `Model.php` remains available for models. Web controllers use `Pair\Web\Controller`. |
| `src/Web` | Explicit web controllers, page and fragment responses; `Controller.php`, `PageResponse.php`, `FragmentResponse.php`. |
| `src/Http` | Immutable input, uploads, response contracts, JSON/text responses and HTTP caching; `Input.php`, `ResponseInterface.php`. |
| `src/Data` | Explicit read contracts and mapping; `ReadModel.php`, `RecordMapper.php`, `Payload.php`. |
| `src/Api` | API controllers, request validation, CRUD, middleware, throttling, OpenAPI; `ApiController.php`, `Request.php`, `RequestData.php`. |
| `src/Orm` | Persistence, queries and collections in `ActiveRecord.php`, `Query.php`, `Collection.php` and `Database.php`. `MigrationFile.php` reads MySQL scripts without executing them. |
| `src/Models` | Built-in framework records, including users, sessions, ACL and API tokens. |
| `src/Html` | Forms, controls, menus and templates in `Form.php`, `FormControl.php` and related classes. Use `Escape.php` for text, quoted attributes and embedded JSON. |
| `src/Helpers`, `src/Traits` | Shared utilities and small reusable behaviors, including `Uuid::v4()` and `Base64Url`. |
| `src/Cache`, `src/Search` | Cache stores and search indexing contracts. |
| `src/Services`, `src/Push` | External integrations, notification delivery and subscriptions. |
| `src/Packages` | Installable ZIP/manifest packages, separate from runtime extensions. |
| `src/Console` | Generators via `MakeCommand.php` and read-only MySQL diagnostics via `IndexesCommand.php`, `IndexAudit.php`, `QueryWorkload.php` and `QueryShape.php`. See `QueryWindow.php` for snapshot intervals, `IndexAdvice.php` for priorities and `IndexSize.php` for space estimates. |
| `src/Exceptions` | Framework exceptions and error codes. |
| `assets`, `translations`, `migrations` | Frontend helpers, localization and framework schema migrations. |
| PairMotion | `assets/PairMotion.js`, `assets/pair-motion.css`, and optional `assets/PairMotionBoot.js`. See the [PairMotion guide](https://github.com/viames/pair/wiki/PairMotion.js) and [interactive examples](docs/examples/pair-motion.html). |
| Scoped loading | `assets/PairSkeleton.js` and `assets/pair-skeleton.css`. See [skeletons for an area](https://github.com/viames/pair/wiki/PairUI.js#skeletons-for-an-area). |
| PairNavigation | Optional bottom navigation since Pair 4.4.8. See the [PairNavigation guide](https://github.com/viames/pair/wiki/PairNavigation.js) and `tests/js/pair-navigation.test.cjs`. |
| `mobile` | Native iOS and Android client sources; excluded from Composer dist. |
| `tests/Unit`, `tests/Support`, `tests/Fixtures` | Behavioral tests, isolated doubles and fixture applications. |

## Targeted searches

Search by class or namespace, then by method within the owning component.
Read one complete nearby class and its tests before editing.

```sh
rg --files src/Web src/Http tests/Unit/Web tests/Unit/Http
rg -n 'function page|function pageOrFragment' src/Web
rg -n 'checkToken|validateToken' src/Html tests/Unit/Html
rg -n 'data-text|data-show' assets/PairUI.js
```

For web requests, start in `src/Web` and `src/Http`; inspect `src/Core` for
application dispatch. For APIs, start in `src/Api`.
Search forms and frontend behavior in `src/Html` and `assets` together.

The wiki provides focused references for [controllers](https://github.com/viames/pair/wiki/Controller),
[ORM](https://github.com/viames/pair/wiki/ActiveRecord), [forms](https://github.com/viames/pair/wiki/Form),
[PairUI](https://github.com/viames/pair/wiki/PairUI.js), and
[environment configuration](https://github.com/viames/pair/wiki/Configuration-file).
Compare them with the checked-out source when behavior is uncertain.

## Local verification

From the framework root, after installing development dependencies:

```sh
composer install
composer analyse
composer test
vendor/bin/phpunit -c phpunit.xml.dist tests/Unit/Web/ControllerTest.php
```

For database compatibility, provision the disposable schema described in
[the MySQL integration guide](tests/Integration/MySql/README.md), then run
`composer test:mysql`. This separate suite targets real MySQL 8.0, 8.4 and 26.10
connections; never configure it with an application's database.

Run `composer test:install` to test the actual Composer dist and executable in
isolated consuming projects for both editions. Test the pinned preview with
`php tests/install.php` from the boilerplate root. See the [starter checks](tests/Integration/Composer/README.md#include-the-starter)
for the difference between the public preview and the offline fixture.

Use `composer benchmark` to measure the common paths or `composer run benchmark-v4`
for the original migration table. See the [quality guide](docs/QUALITY.md) for
PHPStan baseline maintenance and performance comparisons.
For documentation-only work, check links, source references and example syntax.
Run `node --test tests/js/*.test.cjs` to check the JavaScript assets. For a focused
run, pass the matching test file, such as `tests/js/pair-motion.test.cjs`.

Run `vendor/bin/pair upgrade:check --path=/path/to/app --json` from an isolated Pair 5 project to flag possible v4 incompatibilities without executing target code.

Run generators from a consuming application with Pair installed. Use the full
edition for the web module example.

```sh
vendor/bin/pair make:module orders
vendor/bin/pair make:api api
vendor/bin/pair make:crud order --table=orders --fields=id,customer_id,total_amount
```

See the [Pair 5 migration checklist](UPGRADE_V5.md#before-leaving-pair-4)
for compatibility changes. Legacy script flags and write modes are documented
in the [Pair 4 upgrade guide](UPGRADE_V4.md#upgrade-tool).
