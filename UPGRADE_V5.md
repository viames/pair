# Pair 5 preview

Pair 4 remains the stable line. Test this branch in a separate application
copy. Keep the original application, its lock and its deployed vendor tree
available together for rollback. There is no automatic production migration.

## Changes in alpha.4

In both editions, [`setApiModules()`](https://github.com/viames/pair/wiki/Application#api-module-names)
selects each configured module's own controller. Check public actions, middleware
and authentication for every enabled module. A missing controller file returns
HTTP 404 with JSON code `NOT_FOUND`. On alpha.3, use only the default `api` module.

[`Pair\Core\Model::getLastError()`](https://github.com/viames/pair/wiki/Model#error-tracking-helpers)
returns the last message unchanged or `false` for an empty list. Use `!== false`
to distinguish empty strings and `'0'` from an empty list. The native return
type includes `string` and still accepts existing `array|bool` overrides.

To update an alpha.3 project, run the command below for the edition you
already use. Review the new lock file and test each public and protected
route before switching builds. No framework schema migration is required
from alpha.3.

## Installation

Use PHP 8.4.1 or later within PHP 8, Composer 2.2 or newer and the PHP
extensions `curl`, `intl`, `json`, `mbstring`, `pdo` and `pdo_mysql`.
The full edition includes browser assets, web page helpers, the CLI and
optional service adapters. Both editions provide the API and index CLI.

For a new web application with MySQL and an administrator account, follow the
[Pair Boilerplate 5.0.0-alpha.4 setup guide](https://github.com/viames/pair/wiki/Pair-5-preview#create-a-web-application-with-mysql).
The stable 4.x boilerplate remains available for Pair 4.

For a local demo without a database, use [Pair Starter](https://github.com/viames/pair-starter).

```sh
composer create-project viames/pair-starter pair-demo 5.0.0-alpha.4
cd pair-demo
php pair serve
```

For an existing sandbox, install exactly one edition.

| Package | Command |
| --- | --- |
| [Full](https://github.com/viames/pair/tree/v5) | `composer require viames/pair:5.0.0-alpha.4` |
| [API](https://github.com/viames/pair-api) | `composer require viames/pair-api:5.0.0-alpha.4` |

Run `composer show viames/pair` or `composer show viames/pair-api` to check
the installed package and version. Both 5.0.0-alpha.4 releases are available
on Packagist. Keep the application lock file. The following local builds
are for contributors testing an unreleased checkout.

### Build the API artifact

From the Pair 5 checkout with PHP `zip` enabled, run:

```sh
dist=$(mktemp -d)
composer archive --format=zip --dir="$dist" --file=pair
php scripts/package-api.php "$dist/pair.zip" "$dist/pair-api.zip" 5.0.0-dev
```

### Install a local full build

In a disposable application, point a Composer path repository at the absolute
Pair 5 checkout path. Set `symlink` to `false` so bootstrap resolves the
installed application directory. This is a local development install. Use
`composer test:install` from the framework checkout to verify the dist archive.
For a new application, first run `composer init --name=example/app --no-interaction`.

```sh
composer config repositories.preview '{"type":"path","url":"/absolute/path/to/pair-v5","options":{"symlink":false,"versions":{"viames/pair":"5.0.0-dev"}}}'
composer require viames/pair:5.0.0-dev
vendor/bin/pair make:module welcome
```

### Install a local API build

From a separate empty app, copy only the API ZIP built above into
`artifacts/`. Keep the same shell so `$dist` still points to the build output.
Composer requires PHP `zip` to read the artifact repository.

```sh
composer init --name=example/api --no-interaction
mkdir -p artifacts
cp "$dist/pair-api.zip" artifacts/
composer config repositories.preview artifact ./artifacts
composer require viames/pair-api:5.0.0-dev
vendor/bin/pair make:api api
```

### Edition boundaries

Install one edition per application. Both use the same `Pair\` namespace,
PHP and extension requirements, routing, middleware, ORM and authentication.
The API edition omits browser assets, distribution scripts and standalone clients
for Claude, Gemini, OpenAI, Google Maps/geocoding, Meilisearch,
Resend, social sign-in, Stripe and Supabase. It retains shared HTML helpers used
by the runtime. Use the full edition for the standalone view helpers
`ChartJs`, `ChartJsDataset`, `GoogleMaps`, `OpenStreetMap`, `BootstrapMenu`,
`Breadcrumb`, `Menu` and `MenuEntry`, web pages or omitted integrations.
Both editions include the server-side push classes and OpenTelemetry exporter.
From alpha.2, HTML forms, controls, visual LogBar rendering and inspection,
and Markdown rendering require the full package. `ActiveRecord::getForm()`
throws a `LogicException` in the API edition. The API edition retains
`Html\Escape`, SQL diagnostics, authentication, server-side push, reports
and logging. Use the full edition for PHPDoc reflection.

### Prepared configuration

Starting with alpha.3, both editions can start with typed settings from a trusted source.
This is optional. The usual `Application::getInstance()->run()` reads `.env`.

Call `Application::fromConfig()` once in the front controller after loading
Composer, before resolving the application or defining `APPLICATION_PATH`.
Use the built-in `Application` class. For example, an application with a
private `config` directory outside its public web root can use this entry point.

```php
use Pair\Core\Application;

require dirname(__DIR__) . '/vendor/autoload.php';
$settings = require dirname(__DIR__) . '/config/runtime.php';
Application::fromConfig($settings)->run();
```

Have `runtime.php` return an array with the application settings, including
a nonempty string `APP_ENV`. Use string keys and scalar values. Supply PHP
booleans for flags such as `APP_DEBUG` and `PAIR_API_RATE_LIMIT_ENABLED`.
Keep database settings as strings, including numeric-looking passwords.
Fetch secrets from a trusted deployment source. Keep them out of source
control and logs. Never pass request input or headers to `fromConfig()`.

- Pass all settings your app needs. The file installer and `.env` are skipped.
  Supplied values override existing `$_ENV` entries. Other entries and
  `Env::DEFAULTS` still apply. `Env::load(true)` reapplies the supplied values.
- The router, security headers, middleware, rate limits and authorization
  checks run as usual. The database opens on first use. Normal connections
  still use a fresh MySQL session. No schema or PHP extension changes are needed.
- To revert, restore the application's complete `.env` and the ordinary entry
  point together. Keep the original entry point for custom application classes.

## Check a Pair 4 application

Run the Pair 5 binary from an isolated installation, before replacing the
target application's dependencies. Use PHP with `tokenizer` enabled.

```sh
vendor/bin/pair upgrade:check --path=/path/to/app-copy
vendor/bin/pair upgrade:check --path=/path/to/app-copy --json
```

The scanner tokenizes PHP, INC and PHTML source without executing it or
reading the app's `.env`. It reports relative paths, lines, removed classes
and possible legacy calls, plus a migration hint for each match. Exit code
0 means no matches, 1 means review findings and 2 means incomplete scan or
incorrect invocation. The JSON fields are `files`, `issues` and `errors`.
Symlinks, hidden paths, vendor, node_modules, cache, storage, temp and
uploads are skipped. Unreadable PHP files, parse errors and files over
2 MiB are reported as incomplete. Review dynamic calls, application aliases,
unrelated methods with the same name, stored configuration, view-only
routes and installed dependencies manually. A clean report cannot establish
compatibility.

## Shared helpers

Both editions include the following entry points.

| Entry point | Use |
|---|---|
| `Pair\Helpers\Uuid::v4()` | Generate a random UUID. |
| `Pair\Helpers\Base64Url::encode($bytes)` and `decode($value)` | Convert binary data for transport in URLs. |
| `Pair\Html\Escape::html($value)` and `json($value)` | Escape HTML text, quoted attributes or inline JSON. |
| `Pair\Core\Router::matchesPrefix($path, $prefix)` | Match a path exactly or below a nonempty prefix at a slash boundary. |
| `Pair\Orm\MigrationFile::read($path)` and `parse($sql)` | Read ordered MySQL migration statements without executing them. |

Toast configuration now uses `Escape::json()`. Invalid data such as malformed UTF-8
throws `JsonException` during rendering. Pass valid UTF-8 to the template.
Compare statement order and saved migration indexes before switching parsers.

## Before leaving Pair 4

1. Replace `Pair\Core\Controller` and `Pair\Core\View` with `Pair\Web\Controller`,
   explicit action methods, typed page state and response objects. A view-only
   route now returns 404. `Pair\Core\Model` remains available. See the
   [Pair 4 migration guide](https://github.com/viames/pair/blob/4.6.0/UPGRADE_V4.md#web-controller)
   for examples of moving to explicit responses.
2. Replace `Utilities::pairJsonError/Message/Success/Data` and
   `Web\Controller::pairJsonDataResponse()` with `dataResponse()`,
   `problemResponse()` or an explicit `JsonResponse`. Verify status codes,
   payload fields and clients that expected the old envelope.
3. Replace `OAuth2Client::sendLegacyAccessTokenResponse()` with a returned
   `accessTokenResponse()` after client authentication. Use `OAuth2Token::isValid()`
   or `validateBearer()` in place of `isLegacyValid()`. Verify expiry, client
   revocation and case-sensitive matching with your clients.
   Review [mobile Bearer dispatch](#mobile-bearer-requests) if your app uses
   the built-in mobile authentication contract.
4. The built-in logger works standalone. If a consumer needs
   `Psr\Log\LoggerInterface`, require `psr/log:^2 || ^3` and inject the object
   returned by `Logger::getInstance()`. With the package present this object
   implements PSR-3. The base class itself no longer declares that interface.
   The optional Web Push logger argument still expects PSR-3.
5. For apps on Pair 3 or earlier, follow the
   [Pair 4 upgrade steps](https://github.com/viames/pair/blob/4.6.0/UPGRADE_V4.md#upgrade-tool)
   using a separate Pair `4.6.0` checkout.
6. Run the application tests, verify authentication and error paths, inspect
   `composer show --tree` and review the new lock before switching versions.

### Mobile Bearer requests

A supplied mobile Bearer credential takes precedence over a web session ID.
For the built-in user class, Pair checks the token and owner in one read.
Bearer dispatch skips web session cleanup. Session-based requests still run
their expiry checks and cleanup schedule.

From alpha.3, the built-in application and user class can defer profile reads
on GET requests outside `auth` and `signup`. Accessing another profile field
checks the live token and account policy again. A mismatch returns HTTP 401.
For actions that need the public profile at authentication time, review
[`BEARER_PROFILE_ACTIONS`](https://github.com/viames/pair/wiki/ApiController#pair-5-public-profile-on-get).
Keep the usual user checks and a fallback for requests without a snapshot.

The first built-in lookup can send MySQL charset setup and the bound query
together. Native prepares or a rejected batch can use the same fresh
connection with separate statements. See [the request flow](https://github.com/viames/pair/blob/v5/PAIR_ARCHITECTURE.md#api-request-flow).

Call `Translator::getInstance()` before relying on PHP’s process locale. Pair
applies the user’s locale on first translator access. Built-in Bearer logout
uses one conditional write checking the token ID, owner, hash, expiry and
revocation state. Reading token metadata after rotation, expiry or revocation
returns HTTP 401. On an application copy,
check login, logout, disabled users and a request overlapping a token refresh.

### Retired Pair 4 helpers

Check imports, callbacks, configuration and subclass overrides in your app
before upgrading. Both Pair 5 editions omit these entry points.

| Pair 4 | Migration |
|---|---|
| `Exceptions\AjaxException` | Use `Exceptions\ApiException` for the same JSON reply and error logging. Update catch clauses too. |
| `Html\UiRenderers\BulmaUiRenderer`, `UiTheme::BULMA` and `isBulma()` | Choose native HTML, Bootstrap or register an application renderer through `UiTheme`. |
| `SweetToast::displayMode()/overlay()` | Drop these calls for SweetAlert2. When switching drivers, apply them only to `IziToast` instances. |
| `Helpers\PwaManifest`, `Helpers\PwaConfig` | Own the manifest and service worker settings in the app. The full edition keeps the PWA browser assets. |
| `Services\OneSignalNotification` | Own the OneSignal integration and its `ONE_SIGNAL_APP_ID` and `ONE_SIGNAL_REST_API_KEY` settings in your app. Pair Web Push uses separate subscriptions. |
| `Services\GooglePlacesService` and `GoogleMapsClient::placesGet()/placesPost()` | Move Places calls to your integration. Remove the fifth constructor argument and move or remove `GOOGLE_MAPS_PLACES_BASE_URL`. The full edition retains geocoding and browser address controls. |
| `Collection::chunkWhile()/unlessEmpty()/unlessNotEmpty()` | Use `chunk()`, `whenNotEmpty()` and `whenEmpty()` respectively. |
| `Collection::skip($n)`, `take($n)` | Use `slice($n)` for skip or negative take, `slice(0, $n)` for nonnegative take. |
| `Collection::dump()/dd()` | Inspect `all()` in a local debugger. |
| `Query::skip()/take()` | Use `offset()/limit()` or `forPage()`. |
| `LogBar::getErrorCount()/getWarningCount()/getQueryCount()` | The inspector still displays totals. Track custom metrics separately. |
| `Report::setCsvDelimiter()/setOutputFormat()` | Use `setCsvOptions(delimiter: ...)` and `setDownloadFormat()`. |
| `TelegramBotClient::chatId()/message()/photo()` | Store the chat ID. Use `sendMessage()` with a `parse_mode` option if needed, or `sendPhoto()`. |
| `Utilities::arrayToPositive()/getDatesFromRange()/getDateTimeFromRfc()` | Map absolute integers explicitly. Choose inclusive date bounds and explicit input formats in the app. |
| `Utilities::isUserAgentMobile()/jsonSuccess()/printXmlData()` | Prefer feature detection, `jsonResponse(['message' => $message])` and explicit XML responses with download headers. |

Check any stored callback or renderer setting before switching. Test the
web manifest and service worker scope, AJAX error envelopes and form rendering
when those features are in use.

## MySQL indexes

Run from the application root with a readable `.env` and metadata access.
Use `vendor/bin/pair db:indexes --help` for the available modes and flags.
Use `--check` in automation. It exits 2 when the command succeeds with findings,
and exits 1 on an input, configuration or inspection error.

```sh
vendor/bin/pair db:indexes --json > before.json
vendor/bin/pair db:indexes --sql > proposed.sql
```

The default mode reads MySQL 8+ metadata only. Review `up` and save `down` before
applying a plan. The opt-in template under `migrations/optional/` assumes
the original starter indexes. Prefer the generated statements on custom
schemas. Keep the two unique token hashes. Verify foreign keys, query plans,
index hints and write costs on a copy. Apply only reviewed changes through
your application migration process. DDL can commit per table and take locks.
Reverse only completed changes, in reverse order. Refresh schema caches
after external DDL. Recheck with `db:indexes --check`.

For application tables, `vendor/bin/pair db:indexes --workload --json` reads
normalized statement statistics for the configured database. It requires
MySQL Performance Schema digest collection and read access to selected
statistics. Check `workload.coverage` for execution counts and time outside
the analysis, including unsupported statements. Simple joins, correlated
existence checks, single-column group counts and flat `UNION` queries
with up to four SELECTs are supported. Add
`--table=orders` to focus on one table. Review an `invisible-index` warning
before adding a potentially redundant key. Review `priority`, estimated InnoDB space
and writes that could affect the key. Access to `SUM_ROWS_AFFECTED` is
optional. Include `--covering` to compare a short lookup with an alternative
that also stores projected columns. Check the observation period for imports
or unusual write bursts before making a decision.

To compare adjacent intervals, choose new files in a private directory.
Run the commands below at three different times with traffic between them.
Snapshots also require SELECT on `DIGEST` and `FIRST_SEEN`.

```sh
dir=$(mktemp -d)
vendor/bin/pair db:indexes --workload --snapshot="$dir/a.json"
vendor/bin/pair db:indexes --workload --since="$dir/a.json" --snapshot="$dir/b.json"
vendor/bin/pair db:indexes --workload --since="$dir/b.json" --compare="$dir/a.json" --json
```

Compare `workload.interval` with `workload.comparison.previous`. Both
use current metadata. Keep separate reports to preserve historical plans.
Start again if counters reset or disappear. Files contain hashed identifiers,
timestamps and counters. Protect them as operational data.

Run `vendor/bin/pair db:indexes --workload --explain --json` before and
after a reviewed migration on a copy. Pair reconstructs up to 20 SELECT
plans using synthetic values and the indexes currently installed. Compare
`shape`, `access`, `key` and `estimatedRows`. Planning requires SELECT access.
Pair never fetches query samples, runs EXPLAIN ANALYZE or creates indexes.
Verify the plan with representative values and measure write costs separately.

From the framework checkout, the fixtures under `tests/Benchmarks/Indexes/`
exercise the SQL plan, workload mode and interval comparisons on private MySQL.
