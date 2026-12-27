# Enable Mobile Auth In A Pair App

Pair 4 and Pair 5 expose the built-in mobile authentication contract used by
`PairMobileKit` and `PairMobileAndroid`. Both Pair 5 editions retain it. Review
[the Bearer dispatch changes](../UPGRADE_V5.md#mobile-bearer-requests) before upgrading.

## 1. Apply The Token Migration

Run the application’s standard migration runner. In an installed stable Pair 4
starter, use:

```sh
php migrate-cli.php
```

If the application runs framework migrations separately, apply these files from
the installed Pair package in order. With the API edition, use
`vendor/viames/pair-api/migrations/` in place of the path below:

```text
vendor/viames/pair/migrations/20260510_api_tokens.sql
vendor/viames/pair/migrations/20260510_api_tokens_device_metadata.sql
```

The table stores only token hashes. Raw access and refresh tokens are returned once, in login, registration, or refresh responses.

## 2. Configure Token Lifetimes

Use short-lived access tokens and longer refresh tokens:

```ini
PAIR_MOBILE_ACCESS_TOKEN_LIFETIME=900
PAIR_MOBILE_REFRESH_TOKEN_LIFETIME=2592000
```

Invalid or non-positive values fall back to the framework defaults above.

## 3. Expose The Standard API Module

Applications that extend `Pair\Api\ApiController` get these routes through `authAction()`:

```text
POST /api/auth/login
POST /api/auth/register
POST /api/auth/refresh
GET  /api/auth/me
POST /api/auth/logout
POST /api/auth/passkey/options
POST /api/auth/passkey/verify
GET /api/auth/passkeys
POST /api/auth/passkeys/options
POST /api/auth/passkeys/verify
DELETE /api/auth/passkeys/{id}
```

Use a prefix such as `/api/v1` when your application routes requests there.
The runtime also accepts `DELETE` for logout. The OpenAPI helper publishes
`POST` as the standard logout method.

## 4. Override Registration And Payload Hooks

`login`, `refresh`, `me`, and `logout` are usable without app code. Registration is intentionally app-owned because products differ on required fields, privacy consent, tenant bootstrap, and welcome flows.

```php
<?php

namespace App\Modules\Api;

use Pair\Api\ApiController as BaseApiController;
use Pair\Models\User;

class ApiController extends BaseApiController {

	/** Return the user snapshot exposed to native clients. */
	protected function mobileAuthUserSnapshot(User $user): array {

		return [
			'id' => (int)$user->id,
			'email' => $user->email,
			'name' => $user->fullName(),
		];

	}

	/** Return optional application context restored at startup. */
	protected function mobileAuthContext(User $user): ?array {

		return ['tenant' => 'default'];

	}

}
```

To enable registration, override
`protected function mobileAuthRegisterUser(array $body): User|ApiErrorResponse`.
Apply the application's signup validation, consent and tenant policy, then
return the stored user or an explicit error. The default hook returns
`NOT_IMPLEMENTED`. Use the same public user fields in the snapshot and the
native models.

## 5. Publish The OpenAPI Contract

Use `SpecGenerator::addMobileAuthPaths()` when generating the application OpenAPI document:

```php
use Pair\Api\OpenApi\SpecGenerator;

$spec = new SpecGenerator('Example API', '1.0.0');
$spec->addMobileAuthPaths('/api/v1');

return $spec->toJson();
```

The helper adds the standard auth paths, component schemas, and `bearerAuth` security scheme.

## 6. Wire The Native Client

Use the API prefix configured in each native client. Calls that require a
session send `Authorization: Bearer <access_token>`. The built-in Pair
handlers return successful payloads under `data`.

### Password login and registration

Send JSON to `POST /api/auth/login`. Use the application's configured login
identifier. Both native libraries send `remember_me: true`.

```json
{
  "email": "mario@example.test",
  "password": "example-password",
  "remember_me": true
}
```

Registration sends JSON to `POST /api/auth/register`. Include the extra fields
your application requires, such as a display name or explicit privacy consent.
Login, registration, refresh and verified passkey login return a session:

```json
{
  "data": {
    "user": {
      "id": 1,
      "email": "mario@example.test",
      "name": "Mario Rossi"
    },
    "access_token": "short-lived-access-token",
    "refresh_token": "persistent-refresh-token",
    "token_type": "Bearer",
    "expires_in": 900,
    "expires_at": "2027-01-01T12:15:00+00:00"
  }
}
```

The example uses a custom user snapshot. Pair can also return `context`.
The native clients accept either expiry field. A response can omit
`refresh_token` if no persistent session was issued.

### Restore, refresh and logout

Run the platform session manager before showing internal screens. Use
`GET /api/auth/me` to validate an access token and retrieve the user snapshot.
Send `{"refresh_token":"persistent-refresh-token"}` as JSON to
`POST /api/auth/refresh` to rotate a session. Persist the new token snapshot
after a successful refresh. Pair rotates the old refresh token atomically.

Send `POST /api/auth/logout` with the current Bearer token and, when available,
the same JSON shape with the stored refresh token. The refresh token allows
revocation even if the access token has expired. On startup, preserve the
stored session for a temporary network failure and clear it after a definitive
authentication failure.

See the platform integration steps for [iOS](MOBILE_IOS_STACK.md) and
[Android](MOBILE_ANDROID_STACK.md).

## 7. Administrative Revocation

Pair does not expose generic admin revocation endpoints in the core API because admin ACL, tenant scope, support impersonation, and audit policy are application-specific.

Recommended application endpoints:

```text
GET    /api/admin/users/{userId}/tokens
DELETE /api/admin/users/{userId}/tokens/{tokenId}
DELETE /api/admin/users/{userId}/tokens
```

Implementation rules:

* require an explicit admin permission before reading or mutating token rows
* resolve `userId` inside the application's tenant or ownership scope
* never return raw token hashes
* show only safe metadata such as token ID, device name, created time, last used time, expiration, and revocation state
* use `ApiToken::revokeByIdForUser()` for device/session revocation
* use `ApiToken::revokeAllForUserAndDevice()` when the app records a stable device hash and needs to revoke all bearer tokens for one device
* use `ApiToken::revokeAllForUser()` for account-wide mobile logout
* write an audit record when support or admin users revoke another user's tokens

This keeps the generic token model reusable while leaving sensitive authorization policy in the application.

## 8. Enable Native Passkeys

Apply `migrations/20260918_user_passkeys.sql`, then configure the relying party and every trusted web or signed Android origin:

```ini
PASSKEY_RP_ID=example.test
PASSKEY_RP_NAME="Example App"
PASSKEY_ALLOWED_ORIGINS="https://example.test,android:apk-key-hash:BASE64URL_SHA256_CERTIFICATE"
PASSKEY_REQUIRE_USER_VERIFICATION=true
```

The mobile endpoints always request and enforce user verification, use discoverable credentials for username-free login, keep challenges in short-lived cookie-free flow sessions, and issue the same `api_tokens` Bearer session used by password login. Registration accepts browser-extracted public keys as well as native iOS and Android CBOR attestation objects.

Only `POST /auth/passkey/options` and `POST /auth/passkey/verify` are public. Listing, registration, and revocation under `/auth/passkeys*` require a valid Bearer token and return `401` when it is missing. Revocation is owner-scoped, exposes a foreign identifier as not found, and remains idempotent when the owned credential is already revoked.

For iOS, add `webcredentials:example.test` to Associated Domains and publish an AASA file containing the app identifier. For Android, publish `/.well-known/assetlinks.json` with the production package and signing-certificate fingerprint. A simulator, debug signature, or local unit test does not prove either signed association chain.
