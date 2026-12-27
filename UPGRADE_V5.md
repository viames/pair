# Pair 5 preview

Pair 4 remains the stable line. Test this branch in a separate application
copy. Keep the original application, its lock and its deployed vendor tree
available together for rollback. There is no automatic production migration.

## Installation

The default `viames/pair` package includes the frontend assets, CLI and
service adapters. To build the API preview from the Pair 5 checkout with
PHP zip available, choose a fresh directory outside the repository.

```sh
dist=$(mktemp -d)
composer archive --format=zip --dir="$dist" --file=pair
php scripts/package-api.php "$dist/pair.zip" "$dist/pair-api.zip" 5.0.0-dev
```

For the **full framework**, point a disposable app at the absolute checkout
path using a Composer path repository. Disable symlinks so bootstrap resolves
the installed application directory. In the app, run the following commands.

```sh
composer config repositories.preview '{"type":"path","url":"/absolute/path/to/pair-v5","options":{"symlink":false,"versions":{"viames/pair":"5.0.0-dev"}}}'
composer require viames/pair:5.0.0-dev
```

For an **API-only application**, use a separate empty app and place only
`pair-api.zip` in its `artifacts/` directory. The artifact has its version
embedded. Composer requires the zip extension to read this local repository.

```sh
composer config repositories.preview artifact ./artifacts
composer require viames/pair-api:5.0.0-dev
vendor/bin/pair make:api catalogapi
```

Initialize a new composer.json with `composer init --name=example/app --no-interaction`
first if needed. Install exactly one edition. Both use the same `Pair\` namespace,
PHP and extension requirements, routing, middleware, ORM and authentication.
The API edition omits browser assets, distribution scripts and standalone clients
for Claude, Gemini, OpenAI, Google Maps/geocoding, Meilisearch,
Resend, social sign-in, Stripe and Supabase. It retains shared HTML helpers used
by the runtime. Use the full edition for the standalone view helpers
`ChartJs`, `ChartJsDataset`, `GoogleMaps`, `OpenStreetMap`, `BootstrapMenu`,
`Breadcrumb`, `Menu` and `MenuEntry`, web pages or omitted integrations.
Both editions include the server-side push classes and OpenTelemetry exporter.
These preview artifacts are local and have no public update channel.

## Shared helpers

Both editions include `Uuid`, `Base64Url`, `Escape`, `Router::matchesPrefix()`
and `MigrationFile`. See the [examples](https://github.com/viames/pair/wiki/Pair-5-preview#shared-helpers).
Toast configuration now uses `Escape::json()`. Invalid data such as malformed UTF-8
throws `JsonException` during rendering. Pass valid UTF-8 to the template.
Compare statement order and saved migration indexes before switching parsers.

## Before leaving Pair 4

1. Replace `Pair\Core\Controller` and `Pair\Core\View` with `Pair\Web\Controller`,
   explicit action methods, typed page state and response objects. A view-only
   route now returns 404. See [the v4 migration guide](UPGRADE_V4.md).
2. Replace `Utilities::pairJsonError/Message/Success/Data` and
   `Web\Controller::pairJsonDataResponse()` with `dataResponse()`,
   `problemResponse()` or an explicit `JsonResponse`. Verify status codes,
   payload fields and clients that expected the old envelope.
3. Replace `OAuth2Client::sendLegacyAccessTokenResponse()` with a returned
   `accessTokenResponse()` after client authentication. Use `OAuth2Token::isValid()`
   or `validateBearer()` in place of `isLegacyValid()`. Verify expiry, client
   revocation and case-sensitive matching with your clients.
   With built-in mobile Bearer authentication, call `Translator::getInstance()`
   before relying on PHP's process locale. Pair applies the user's locale on
   first translator access. Check logout and requests overlapping a refresh.
   Reading token metadata after rotation, expiry or revocation returns 401.
   Bearer requests no longer run web session cleanup. Session-based requests
   retain the existing expiry checks and cleanup schedule.
4. The built-in logger works standalone. If a consumer needs
   `Psr\Log\LoggerInterface`, require `psr/log:^2 || ^3` and inject the object
   returned by `Logger::getInstance()`. With the package present this object
   implements PSR-3. The base class itself no longer declares that interface.
   The optional Web Push logger argument still expects PSR-3.
5. Run the v2 and v3 upgrade scripts from a separate Pair `4.5.1` checkout if needed.
   Run the application tests, verify authentication and error paths, inspect
   `composer show --tree` and review the new lock before switching versions.

### Retired Pair 4 helpers

Check imports, callbacks, configuration and subclass overrides in your app
before upgrading. Both Pair 5 editions omit these entry points.

| Pair 4 | Migration |
|---|---|
| `Exceptions\AjaxException` | Use `Exceptions\ApiException` for the same JSON reply and error logging. Update catch clauses too. |
| `Html\UiRenderers\BulmaUiRenderer`, `UiTheme::BULMA` and `isBulma()` | Choose native HTML, Bootstrap or register an application renderer through `UiTheme`. |
| `SweetToast::displayMode()/overlay()` | Drop these calls for SweetAlert2. When switching drivers, apply them only to `IziToast` instances. |
| `Helpers\PwaManifest`, `Helpers\PwaConfig` | Own the manifest and service worker settings in the app. The full edition keeps the PWA browser assets. |
| `Services\OneSignalNotification` | Supply your own provider if you use OneSignal. Pair Web Push uses separate subscriptions. |
| `Services\GooglePlacesService` and `GoogleMapsClient::placesGet()/placesPost()` | Move Places calls to your integration. Remove the fifth constructor argument. Geocoding and browser address controls remain available. |
| `Collection::chunkWhile()/unlessEmpty()/unlessNotEmpty()` | Use `chunk()`, `whenNotEmpty()` and `whenEmpty()` respectively. |
| `Collection::skip($n)`, `take($n)` | Use `slice($n)` for skip or negative take, `slice(0, $n)` for nonnegative take. |
| `Collection::dump()/dd()` | Inspect `all()` in a local debugger. |
| `Query::skip()/take()` | Use `offset()/limit()` or `forPage()`. |
| `LogBar::getErrorCount()/getWarningCount()/getQueryCount()` | The inspector still displays totals. Track custom metrics separately. |
| `Report::setCsvDelimiter()/setOutputFormat()` | Use `setCsvOptions(delimiter: ...)` and `setDownloadFormat()`. |
| `TelegramBotClient::chatId()/message()/photo()` | Store the chat ID. Use `sendMessage()` with a `parse_mode` option if needed, or `sendPhoto()`. |
| `Utilities::arrayToPositive()/getDatesFromRange()/getDateTimeFromRfc()` | Map absolute integers explicitly. Choose inclusive date bounds and explicit input formats in the app. |
| `Utilities::isUserAgentMobile()/jsonSuccess()/printXmlData()` | Prefer feature detection, `jsonResponse(['message' => $message])` and explicit XML responses with download headers. |

See the [Pair 5 migration notes](https://github.com/viames/pair/wiki/Pair-5-preview#retired-helpers)
for configuration changes and verification steps.

## MySQL indexes

Run from the application root with a readable `.env` and metadata access.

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

See [index diagnostics](https://github.com/viames/pair/wiki/Index-diagnostics)
for flags, scope, measurements and rollback.
