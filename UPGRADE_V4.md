## Upgrade to Pair v4

### Goal

Pair v4 moves application code away from implicit `ActiveRecord` payloads and hidden MVC state toward:

- explicit read models
- immutable request input
- explicit page and JSON responses

The API documentation path follows the same rule: CRUD OpenAPI response schemas now derive from `readModel` when configured.

### Pair 4.6.0

[Pair 4.6.0](https://github.com/viames/pair/releases/tag/4.6.0) keeps the
PHP and MySQL requirements of 4.5.1. In a separate application checkout,
check `composer why psr/log` and resolve packages limited to 1.x. Pair
now requires `psr/log` 2 or 3 for its typed logger.

```sh
composer require "viames/pair:^4.6.0" --with-all-dependencies
composer show viames/pair
```

Review the lock file and test the routes and sessions below. To roll back,
restore the previous application build with its configuration and lock file.

#### Startup and session cleanup

Application startup now defers new database connections until first use.
Public API actions without credentials can avoid SQL entirely when their
middleware and handlers do not use storage. The controller shares the
request captured before its boot hook. Session lifetime is read separately
when it is the first option requested.

Bulk session cleanup defaults to once per 60 seconds per application temp
directory. Expiration checks remain immediate. Use a private writable temp
directory per application. Set `PAIR_SESSION_CLEANUP_INTERVAL=0` for the
previous cleanup frequency. No schema change is needed.

#### Compatibility checks

Review the names passed to [`setApiModules()`](https://github.com/viames/pair/wiki/Application#api-module-names).
Each matching route now runs its own controller. Check public actions, middleware
and authenticated responses for every configured module. A missing controller
file returns HTTP 404 with JSON code `NOT_FOUND`. Keep the default `api` module
for compatibility with 4.5.1.

[`Pair\Core\Model::getLastError()`](https://github.com/viames/pair/wiki/Model#error-tracking-helpers)
returns the last message unchanged or `false` for an empty list. Use `!== false`
to distinguish empty strings and `'0'` from an empty list. The native return
type includes `string` and still accepts existing `array|bool` overrides.

`Options::getInstance()->refresh()` now replaces the cached snapshot.
A newly opened PDO connection initializes its charset only once.
Cookie reads preserve serialized false and discard malformed state.

### Pair 4.5.1: ORM, adapter contracts and framework quality

Pair 4.5.1 keeps the PHP and MySQL requirements of 4.4.11 and introduces no
schema migrations. Existing controllers, records and form subclasses keep
their public and protected contracts. Runtime extensions can register lazy
adapter factories and implement the interfaces in `Pair\Contracts`.

Before upgrading an existing application, review callers that rely on these
corrected behaviors:

- `Database::value()` and `Database::load(..., Database::RESULT)` return `null`
  when a query has no row. Use a strict comparison if zero is a valid result.
  The deferred loaders `loadCount()` and `loadObjectList()` use the query
  configured by `setQuery()`.
- `Collection::flatten()` accepts an omitted depth and handles nested arrays
  as well as collections. Pass `0` for a shallow copy or `1` for one level.
- ORM forms submit the stored literals for MySQL `ENUM` and `SET` values.
  Select controls distinguish values such as `1` and `01`. Date controls accept
  native `\DateTime` bounds and preserve the inherited property types.
- Backtraces omit argument values. Deployments with local patches in
  `vendor/viames/pair` should account for those changes before resolving a new
  package. Optional integrations still require their own SDKs.

Update Pair in a separate application checkout, then verify the affected queries,
forms, APIs and optional services before deploy.

```sh
composer require "viames/pair:^4.5.1"
```

Keep the previous `composer.json`, `composer.lock` and deployable application
build. To roll back, promote that build or restore both Composer files and run
`composer install` in a separate release directory before activation.

See the [release notes](https://github.com/viames/pair/releases/tag/4.5.1),
[adapter reference](https://github.com/viames/pair/wiki/AdapterRegistry) and
[quality guide](https://github.com/viames/pair/blob/4.5.1/docs/QUALITY.md).

### Pair 4.4.11: Text wrapping in shared CSS

Refresh the copied public assets with `php vendor/viames/pair/scripts/copy-assets.php`
while preparing the application release. Navigation, choice controls and section
lists use normal text wrapping. To roll back, restore the previous lockfile and
its matching public assets.

### Pair 4.4.10: Camera scanning, section lists and scoped skeletons

Refresh the copied public assets with `php vendor/viames/pair/scripts/copy-assets.php`
while preparing the application release. Load [PairCodeScanner.js](https://github.com/viames/pair/wiki/PairCodeScanner.js)
on pages with a camera action and connect the application's decoder. The
[section list stylesheet](https://github.com/viames/pair/wiki/PairSectionList) is
optional. An existing skeleton may now reveal multiple placeholders in the same
region and restore each placeholder's initial state on completion. No migration
or environment change is required. To roll back, restore the previous
application release with its lockfile and matching assets.

### Pair 4.4.9: Reusable PairMotion controls

Refresh the copied public assets with `php vendor/viames/pair/scripts/copy-assets.php`
while preparing the application release. Standalone sites can copy `PairMotion.js`
and `pair-motion.css` together. The [animation catalog](https://viames.github.io/pair/docs/examples/pair-motion-recipes.html)
provides minimal markup and a public API call for each interaction. Existing
applications can keep their current markup. To roll back, restore the previous
lockfile and its matching public assets.

### Pair 4.4.8: Motion and navigation assets

Refresh copied public assets with `php vendor/viames/pair/scripts/copy-assets.php`
when preparing the new application release. PairNavigation and the elastic
choice stylesheet are optional. `Application::loadSkeletonAssets()` registers
the skeleton stylesheet and script, and `loadPwaScripts()` now includes both.
No database migration or environment change is required. To roll back,
restore the previous application release with its lockfile and matching assets.

### Pair 4.4.7: Scoped loading skeletons

Refresh the copied Pair assets before opting into a
[scoped skeleton](https://github.com/viames/pair/wiki/PairUI.js#skeletons-for-an-area).
On 4.4.7, include both `PairSkeleton.js` and `pair-skeleton.css` in the
page. Use the same server-rendered region markup for full and fragment requests
so regular navigation and independently refreshed regions both work. No schema
or environment changes are required.

To roll back the integration, restore the previous markup and public assets
together with the application's previous locked release.

### Pair 4.2.0: PairMotion

PairMotion ships as optional, build-free JavaScript and CSS assets. Copy the
assets with the standard asset copy step, then load both files on the pages
that opt in. The [PairMotion guide](https://github.com/viames/pair/wiki/PairMotion.js)
covers counters, sliding selection, progress, keyed list motion, disclosures
and region transitions. Existing applications can keep their current markup
and asset list. No migration or configuration changes are required.

To remove the integration, remove the page-level asset includes and keep the
server-rendered controls and values. To downgrade Pair, restore the previous
Composer constraint and lockfile, then reinstall the locked version.

### Pair 4.1.16: Microsoft Edge Web Push

Applications can accept Microsoft WNS endpoints with the shared
`Pair\Push\PushEndpoint::isSupported()` validator. Pair sends those
notifications with `aes128gcm` and the WNS raw header. Edge delivery uses
`minishlink/web-push` 11. Applications can pass a PSR-3 logger to the sender
when using that library version. Existing subscriptions and database schema
stay compatible. To roll back, restore the application's previous constraint
and lockfile and reinstall its locked dependencies.

### Pair 4.1.15: Smaller ACL reads

User authorization loads only the module name and action for ordinary group
rules. The indexed ACL map remains local to the user object. A newly loaded
user reads the current rules for its group, so permission changes remain visible
subject to the database transaction. No schema or configuration change is needed.
To roll back, restore the previous Composer constraint and lockfile and reinstall.

### Pair 4.1.14: Unknown controller actions

Controllers without `renderView()` now return HTTP 404 for unknown actions,
including a missing `defaultAction()`, before controller construction. The
application must provide its usual `404.php` template. Existing actions still
follow the explicit response contract; returning no response remains a
configuration error unless the request is headless.

Legacy controllers implementing `renderView()` retain view-only routes without
a corresponding action method. No migration, configuration change or client
contract update is required. To roll back this patch, restore the application's
previous Pair constraint and lockfile and reinstall its locked dependencies.

### Pair 4.1.12: MySQL 26.10 and utf8mb4

Pair 4.1.12 adds the connection and compatibility changes described below.
MySQL 8.0 and 8.4 remain integration-test targets alongside MySQL 26.10, with
PHP 8.4 and 8.5. No new application setting or framework schema migration is required.

Normal and persistent PDO connections now declare `charset=utf8mb4` and apply
`utf8mb4_unicode_ci` before use. The session settings are reapplied when PDO
reuses a persistent connection. `disconnect()` leaves the instance reconnectable.
The existing `setUtf8unicode(): void` method remains available and changes only
session communication settings, without administrative privileges or queries
against privilege tables.

`DB_UTF8` still defaults to `true` and controls the legacy Application startup
call to `setUtf8unicode()`. Setting it to `false` skips that call but does not
disable the new connection default, including in CLI scripts using `Database` directly.

Update only Pair through Composer and review the resulting lock-file diff. Review application
Composer hooks before running them: this framework change does not require
database migrations or asset regeneration. Applications with a local Composer
path repository must refresh their installed copy and verify its source reference;
editing the framework checkout alone does not update a mirrored vendor directory.

Before rollout:

1. Verify application reads and writes on its current MySQL version, including
   quoted and prepared values, JSON and four-byte Unicode where the schema permits it.
2. Check existing column character sets separately. A connection charset change
   does not convert databases, tables or columns; emoji storage requires `utf8mb4`
   columns. Preserve application-specific collation and SQL-mode requirements.
3. Exercise reconnects, persistent connections, transactions/savepoints and
   application login, save and export paths. Test against a restored copy before
   upgrading a database server.
4. Follow the [database upgrade guidance](https://github.com/viames/pair/wiki/Database#mysql-compatibility-and-unicode)
   for backup, supported server-version steps and one-server-at-a-time rollout.

For a framework rollback, restore the previous `composer.json`/`composer.lock`
and reinstall their locked dependencies through the application's normal release
process. This does not undo a MySQL data-directory upgrade or a separate schema
conversion: those require their own verified backup and recovery procedure.

Framework maintainers can run the separate real-server suite with `composer test:mysql`;
see the [MySQL integration guide](https://github.com/viames/pair/tree/main/tests/Integration/MySql) for its isolated
schema, restricted account and environment variables. It does not validate an
application's SQL or authorize a server upgrade.

### Pair 4.1.12: Composer CLI and stable starter

The executable bootstrap in Pair 4.1.12 uses the consuming project's autoloader
provided by Composer's proxy. This fixes `vendor/bin/pair` trying to load a
nonexistent nested `vendor/viames/pair/vendor/autoload.php`. The framework
checkout and direct execution from a conventional vendor tree retain fallbacks;
custom vendor/bin paths use the Composer proxy metadata available since Composer 2.2.
Missing dependencies produce a concise installation hint and a nonzero exit status.

Starter 4.0.0 requires the fixed Pair release, declares its PHP/extensions, and excludes the old template
lock from dist so a new app resolves current stable Pair 4 dependencies and writes
its own lock. Its fresh schema/seed includes passkey storage, Pair 4 `super` users and
the baseline migration markers. Login and Self test use the current Pair APIs.
Fresh installation accepts only a new or empty database and does not reseed an
existing populated application database. Use migrations for existing applications.

See the [installation test guide](https://github.com/viames/pair/tree/main/tests/Integration/Composer) and the
[starter release procedure](https://github.com/viames/pair_boilerplate/blob/4.0.0/RELEASING.md)
for installation verification and publication order. Existing application upgrades
remain separate from preparing or publishing these packages.

### Pair 4.1.3 session responses and Supabase keys

Explicit browser document navigations now take precedence over AJAX and JSON headers when a web session is missing or expired. Protected pages redirect to login; background fetch/XHR requests retain the existing HTTP 401 session-expired payload. API modules and native bearer-token flows keep their contracts. No schema migration or new session setting is required.

Supabase anonymous, user-token, and Realtime flows require `SUPABASE_ANON_KEY`. A missing public key raises a configuration error instead of falling back to `SUPABASE_SERVICE_ROLE_KEY`; server-only credentials must remain confined to service-role operations.

### Shared password hashes with Pair 1

Pair 4.1.2 adds two optional `.env` settings. When omitted, the previous behavior is unchanged:

| Setting | Default | Behavior |
| --- | --- | --- |
| `PAIR_PASSWORD_HASH_ALGORITHM` | `auto` | Argon2id when supported by PHP, otherwise bcrypt. `bcrypt` forces bcrypt at cost 12; `argon2id` requires runtime support. Invalid values raise an exception. |
| `PAIR_PASSWORD_REHASH_ON_LOGIN` | `true` | Successful web and token logins upgrade verified hashes to the selected policy when needed. `false` preserves the stored hash without writing it. |

Before allowing Pair 4 to authenticate against a users table still shared with Pair 1, configure both:

```dotenv
PAIR_PASSWORD_HASH_ALGORITHM=bcrypt
PAIR_PASSWORD_REHASH_ON_LOGIN=false
```

These settings preserve existing hashes at login and produce bcrypt hashes for new users and password changes/resets through `User::getHashedPasswordWithSalt()`. Password verification remains unchanged. Applications generating hashes independently must follow the same compatible policy.

Disabling rehash alone does not make newly generated Argon2id hashes compatible with Pair 1. Existing Argon2id hashes cannot be converted directly: the original password or a password reset is required. No schema migration or bulk password rewrite is needed. Before deployment, verify that a test account can log in to both applications and that Pair 4 login leaves its stored hash identical.

### Upgrade Tool

Pair v4 includes three composable tools. Choose the sequence from the application's current major version:

| Starting version | Required sequence |
| --- | --- |
| Pair v1 | `upgrade-to-v2`, `upgrade-to-v3`, `upgrade-to-v4` |
| Pair v2 | `upgrade-to-v3`, `upgrade-to-v4` |
| Pair v3 | `upgrade-to-v4` |

Run each command from a clean working tree or a verified backup. Always inspect `--dry-run` output before using `--write`:

```sh
php vendor/viames/pair/scripts/upgrade-to-v2.php --dry-run
php vendor/viames/pair/scripts/upgrade-to-v2.php --write
php vendor/viames/pair/scripts/upgrade-to-v3.php --dry-run
php vendor/viames/pair/scripts/upgrade-to-v3.php --write
```

The legacy tools preserve their historical write-mode default when no mode is passed, but explicit mode flags are recommended. Both accept `--path=/absolute/app/path`. The v1 tool keeps `config.php` after successful conversion and refuses to generate a partial `.env` when it encounters PHP expressions or other unsupported statements.

Run the upgrader from the application root:

```sh
php vendor/viames/pair/scripts/upgrade-to-v4.php --dry-run
php vendor/viames/pair/scripts/upgrade-to-v4.php --write
```

In a consuming project that declares the `upgrade-to-v4` Composer script
(such as the starter), use the wrapper:

```sh
composer run upgrade-to-v4 -- --dry-run
composer run upgrade-to-v4 -- --write
```

The v4 upgrader defaults to dry run and accepts `--path=/absolute/app/path`.

All three upgraders skip `.git`, `node_modules`, `vendor`, and `tests` folders so they update application runtime code and package metadata without rewriting external code or test assertions.

Write failures are collected in the final report and produce a non-zero process exit code. This makes the tools safe to use in scripted validation without mistaking a partial write for a successful upgrade.

### What the Upgrader Rewrites Automatically

- controller imports from `Pair\Core\Controller` to `Pair\Web\Controller`, including aliased imports, only when the controller already returns an explicit `PageResponse`, `JsonResponse`, or `ResponseInterface`
- legacy `_init()` hooks to `boot()` in controllers already migrated to the new response-oriented base
- legacy controller `lang()` calls to an explicit `translate()` helper when the controller is already safe to switch to `Pair\Web\Controller`
- `ApiExposable::apiConfig()` blocks that still lack both `readModel` and `resource`
- common `ApiResponse::respond($object->toArray())` and `Utilities::jsonResponse($object->toArray())` patterns by wrapping them through `Pair\Data\Payload`
- readonly `*PageState` skeleton classes inside `modules/*/classes/` for legacy `View` files, including the imports required by the generated code
- dedicated warnings for legacy `View::assignState()` usage so existing typed state wiring is moved into the controller without generating redundant skeletons
- old Runtime Plugin API references to Runtime Extension names, including `PluginInterface`, `RuntimePluginInterface`, `registerPlugin()`, and `registerRuntimePlugin()`
- old installable plugin API references to Installable Package names, including `Plugin`, `PluginBase`, `InstallablePlugin`, `installPackage()`, `downloadPackage()`, `createManifestFile()`, `getManifestByFile()`, `getPlugin()`, `pluginExists()`, and `storeByPlugin()`
- installable package manifests from `<plugin>` nodes to `<package>` nodes
- package-related Composer keywords and known package translation keys

### What the Upgrader Reports but Does Not Rewrite Blindly

- controllers that still depend on implicit MVC state such as `setView()`, `$this->model`, `$this->view`, `loadModel()`, or `getObjectRequestedById()`
- legacy `View` classes, especially when they still own `pageTitle()`, `Breadcrumb::path()`, or active-menu mutations
- `setView()` and `assign()`/`assignState()` calls
- `ActiveRecord::html()` usage
- `reload()` flows
- Runtime Extension classes whose class name still ends with `Plugin`; rename the class and file manually when autoloading permits it

These cases need manual migration because they depend on application-specific state and layout intent.

The upgrader reports legacy controllers for manual review and generates
page-state skeletons for legacy views. Check controller inheritance and
complete each state class before switching the corresponding layout.

The framework now also emits deprecation notices in non-production environments when a module still extends `Pair\Core\Controller` or `Pair\Core\View`, so the remaining runtime legacy path stays visible during the migration.

Pair v4 native PHP sessions now use an app-scoped cookie name derived from `APP_NAME` and a cookie path derived from the current `URL_PATH`, instead of the shared `PHPSESSID` default. This avoids local multi-application collisions on the same host. Existing browser sessions created with `PHPSESSID` are not reused after the upgrade, so users may need to log in once.

Pair v4 remember-me tokens are now device-scoped. Creating or renewing a remember-me cookie no longer deletes the user's other remember-me records, and logout removes only the token represented by the current browser cookie. Applications that previously relied on login from one browser to revoke remembered access from all other browsers should add an explicit account-level revocation flow.

Pair v4 also ships reusable native mobile stacks for apps that use Pair APIs. `mobile/ios/PairMobileKit` and `mobile/android/PairMobileAndroid` standardize cookie-free transport, Bearer auth with `remember_me=true`, short-lived access tokens, optional persistent refresh tokens, migratable local storage, verified startup bootstrap, single-flight refresh, and remote image caching. The PHP API layer includes default mobile auth endpoints under `Pair\Api\ApiController::authAction()`, backed by `api_tokens` and `Pair\Models\ApiToken`; apply the Pair auth migrations, including `migrations/20260510_api_tokens.sql` and `migrations/20260510_api_tokens_device_metadata.sql`, and review `PAIR_MOBILE_ACCESS_TOKEN_LIFETIME` / `PAIR_MOBILE_REFRESH_TOKEN_LIFETIME` before enabling native apps. Use `Pair\Api\OpenApi\SpecGenerator::addMobileAuthPaths()` to publish the mobile auth contract in OpenAPI. See [mobile auth setup](https://github.com/viames/pair/blob/main/docs/MOBILE_AUTH_APP_SETUP.md)
and the [iOS](https://github.com/viames/pair/blob/main/docs/MOBILE_IOS_STACK.md)
or [Android](https://github.com/viames/pair/blob/main/docs/MOBILE_ANDROID_STACK.md)
integration guide.

### Documentation Style

Code examples in this document prefer imported class names over fully-qualified type paths.

Use this style:

```php
use Pair\Web\PageResponse;

public function defaultAction(): PageResponse {
	// ...
}
```

Avoid this style in documentation examples:

```php
public function defaultAction(): \Pair\Web\PageResponse {
	// ...
}
```

Fully-qualified names should only be used when they improve clarity or when the surrounding code intentionally has no import section.

### Target Pair v4 Shape

#### Web controller

```php
<?php

use Pair\Web\Controller;
use Pair\Web\PageResponse;

final class UserController extends Controller {

	/**
	 * Run controller setup before actions execute.
	 */
	protected function boot(): void {}

	/**
	 * Render the default user page with explicit state.
	 */
	public function defaultAction(): PageResponse {

		$user = new User(7);
		$state = UserPageState::fromRecord($user);

		return $this->page('default', $state, 'User');

	}

}
```

#### Read model

```php
<?php

use Pair\Data\ArraySerializableData;
use Pair\Data\MapsFromRecord;
use Pair\Data\ReadModel;
use Pair\Orm\ActiveRecord;

final readonly class UserPageState implements ReadModel, MapsFromRecord {

	use ArraySerializableData;

	/**
	 * Create the read model from explicit public fields.
	 */
	public function __construct(
		public int $id,
		public string $name
	) {}

	/**
	 * Map an ORM record to the public read model.
	 */
	public static function fromRecord(ActiveRecord $record): static {

		return new self(
			(int)$record->id,
			(string)$record->name
		);

	}

	/**
	 * Export the read model for JSON responses.
	 */
	public function toArray(): array {

		return [
			'id' => $this->id,
			'name' => $this->name,
		];

	}

}
```

#### API config

```php
<?php

use Pair\Api\ApiExposable;
use Pair\Orm\ActiveRecord;

final class User extends ActiveRecord {

	use ApiExposable;

	/**
	 * Return the explicit CRUD API contract.
	 */
	public static function apiConfig(): array {

		return [
			'readModel' => UserReadModel::class,
			'includes' => ['group'],
			'includeReadModels' => ['group' => GroupReadModel::class],
		];

	}

}
```

### Recommended Manual Migration Order

1. Run the upgrader in `--dry-run`.
2. Fix every warning related to legacy controllers, `View`, `setView()`, `assign()`, `html()`, and `reload()`.
3. Replace `Pair\Data\Payload` bridges with app-specific readonly read models.
4. Refine the generated `*PageState` skeleton classes by replacing `mixed` with concrete application types.
5. Update layouts to read from the typed `$state` object.
6. Update API resources from legacy `resource` adapters to `readModel` classes.

### Validation

After the migration:

- run the application test suite
- hit one HTML route using the new `PageResponse` path
- hit one JSON route using the new `readModel` path
- run `scripts/benchmark-v4.php` to compare common-path costs
