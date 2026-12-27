# Pair Mobile Android Stack

This document describes the reusable native Android stack for apps that talk to Pair APIs. The goal matches the iOS stack: avoid rebuilding auth, session handling, networking, and image loading differently in every project.

This is not a mechanical port of `PairMobileKit`. Android gets Android-native defaults: OkHttp for transport and cache, Kotlin coroutines for async work, Kotlin serialization for app models, private `SharedPreferences` for migratable sessions, and no imposed UI framework.

## Boundaries

Pair provides:

- stable API contracts for login, registration, `/auth/me`, and logout;
- built-in Pair 4 and Pair 5 mobile auth endpoints in `Pair\Api\ApiController`;
- short-lived Bearer access tokens and optional persistent refresh tokens;
- Bearer tokens stored in `api_tokens`;
- mobile `remember_me` enabled by default;
- mobile sessions separated from cookies, PHP sessions, and web remember-me records;
- Android library `PairMobileAndroid` in `mobile/android/PairMobileAndroid`.

Each app provides:

- domain-specific models, such as municipality, venue, customer, or tenant;
- native Android UI and navigation;
- city, tenant, or default-context management;
- application endpoints beyond authentication.

## Android Library

The library lives at:

```text
mobile/android/PairMobileAndroid
```

Main components:

- `PairOkHttpClientFactory`: OkHttp client with cookies disabled, HTTP cache, conservative timeouts, and shared cache locations.
- `PairOkHttpTransport`: transport adapter used by the Pair API client.
- `PairApiClient`: JSON and binary client with Bearer auth, protected application headers, `data` envelopes, and 401 invalidation.
- `PairAuthService`: login, registration, refresh, and logout with `remember_me=true` forced and not exposed to users.
- `PairAuthSession` and `PairStoredAuthSession`: token metadata, user snapshot, expiration, and optional app context.
- `PairSharedPreferencesSessionStore`: migratable session store using private app preferences.
- `PairAuthSessionManager`: startup bootstrap, token refresh, and single-flight refresh coalescing.
- `PairPasskeyClient`: Credential Manager assertion and registration using standard WebAuthn JSON.
- `PairPasskeyService`: standard native passkey login, list, registration, and revocation endpoints.
- `PairRemoteImageClient`: remote image bytes and bitmap loading through the shared HTTP cache.
- `PairMobileStack`: convenience facade that wires the default components for common apps.

## Build Compatibility

`PairMobileAndroid` currently uses Gradle 8.14.5, Android Gradle Plugin 8.13.2, Kotlin 2.2.20, JDK 17, `compileSdk 35`, and `minSdk 23`. AGP 8.13 supports API levels through 36.1 and requires Gradle 8.13 or newer.

Applications that include this checkout as a Gradle subproject should align their Gradle, AGP, Kotlin, and JDK versions with the library. A host may use a newer `compileSdk`, but it must not use one lower than the library value. Toolchain changes must pass both the standalone library checks and the consuming application's build.

## Minimum API Contract

The built-in backend contract for both native libraries is documented in
[Expose the standard API module](MOBILE_AUTH_APP_SETUP.md#3-expose-the-standard-api-module)
and [Wire the native client](MOBILE_AUTH_APP_SETUP.md#6-wire-the-native-client).
Use the API prefix and user snapshot configured by your application.

## Backend Storage

Pair stores SHA-256 token hashes in `api_tokens`. Install the
[token migrations](MOBILE_AUTH_APP_SETUP.md#1-apply-the-token-migration) and
configure [token lifetimes](MOBILE_AUTH_APP_SETUP.md#2-configure-token-lifetimes).
Pair atomically rotates refresh tokens. It can store a device hash and a
password-version hash for device-scoped revocation and password-change
invalidation. See [administrative revocation](MOBILE_AUTH_APP_SETUP.md#7-administrative-revocation)
for app-owned support flows.

## Session and Device Transfer

The default Android store writes the session snapshot to app-private `SharedPreferences`. The snapshot includes the access token, optional refresh token, access-token expiration, user snapshot, and optional app context. This keeps implementation lightweight and allows the snapshot to participate in Android backup and device-transfer flows when the host app allows backup.

The default store deliberately does not use Android Keystore encryption because hardware-backed keys normally do not migrate to another phone. Projects that prefer device-only storage can implement `PairSessionStore` and keep the rest of the stack unchanged.

Startup must run through `PairAuthSessionManager.bootstrap(validate:refresh:)` before showing internal screens:

- if there is no snapshot, the result is `Missing`;
- if the access token is valid, the manager validates the session;
- if the access token is expired or inside the refresh leeway, the manager refreshes it first;
- if validation succeeds, the result is `Valid`;
- if validation or refresh fails because the network is unavailable, the result is `Offline` and the saved snapshot is preserved;
- if validation or refresh fails with a definitive auth error, the result is `Invalidated` and local storage is cleared.
- if validation, refresh, or the OkHttp request is cancelled, `CancellationException` is propagated unchanged; cancellation is never reported as `Offline`, `Invalidated`, or a transport failure.

Before authenticated API calls, use `validAccessToken(refresh:)`. Concurrent callers share one refresh operation, so rotated refresh tokens do not race each other.

## Separation From Web Login

Native apps must not use Pair cookies, `sid`, `PHPSESSID`, or `user_remembers` records. Mobile uses only Bearer tokens in `api_tokens`.

App login must not close or renew web login. Web login must not revoke mobile tokens except for account deactivation or explicit revocation.

## Native Passkeys

`PairMobileAndroid` uses the stable AndroidX Credentials 1.6.0 artifacts. Create `PairPasskeyClient` with an Activity context so Credential Manager can present its UI, then pass it to `PairPasskeyService`. Login produces the same `PairAuthSession` as password login.

```kotlin
val passkeys = PairPasskeyService(
    client = pair.client,
    userSerializer = AppUser.serializer(),
    passkeyClient = PairPasskeyClient(activity)
)

val session = passkeys.login(deviceName = "Android")
val registered = passkeys.register(displayName = session.user.name, label = "Android")
val activePasskeys = passkeys.passkeys()
passkeys.revoke(registered.id)
```

Credential Manager cancellation and provider exceptions remain distinct from API, connectivity, and authentication failures.

### Android origin and Digital Asset Links

`Pair\Services\PasskeyAuth` accepts the Credential Manager client-data origin `android:apk-key-hash:<SHA-256 base64url without padding>` in addition to normalized HTTP(S) origins. Applications must explicitly list every trusted origin in `PASSKEY_ALLOWED_ORIGINS`; accepting the syntax does not trust an Android certificate automatically.

Production must use the fingerprint of the certificate that actually signs the installed app. For Google Play App Signing this is the Play signing certificate, not the upload or debug certificate. The relying-party domain must publish a matching `/.well-known/assetlinks.json`, and application deployment must keep Pair, backend configuration, Digital Asset Links and the installed package/fingerprint aligned. Local unit tests or a debug build do not prove that signed chain.

## Example

```kotlin
import kotlinx.serialization.Serializable
import dev.pair.mobile.android.PairMobileStack

@Serializable
data class AppUser(
    val id: Int,
    val email: String,
    val name: String
)

val pair = PairMobileStack.create(
    context = applicationContext,
    apiBaseUrl = "https://example.test/api/v1",
    userSerializer = AppUser.serializer()
)

val session = pair.auth.login(
    email = "mario@example.test",
    password = "password"
)

pair.sessionManager.save(pair.storedSession(session = session, context = "crotone"))
```

## Application Headers and Binary Transfers

`PairApiClient.send()` and `sendData()` accept application-owned headers such as `Idempotency-Key`. The client reserves `Accept`, `Authorization`, `Content-Type`, and `Cookie`: callers cannot replace the Bearer token, re-enable cookie auth, or disguise the request representation through `additionalHeaders`.

Use `sendRawData()` for a byte body such as multipart form data when the successful response remains a standard Pair `data` envelope. Use `sendRawResponse()` for binary success responses such as PDFs. Both paths preserve Pair error decoding and definitive authentication invalidation.

The host app remains responsible for building multipart bodies, validating selected files, checking response media types and signatures, and decoding domain-specific models.

## Adoption Rules

1. Use `PairOkHttpClientFactory` or an equivalent cookie-free transport.
2. Do not expose a `remember me` toggle in native apps.
3. Store the auth snapshot only in the configured `PairSessionStore`.
4. Gate internal screens behind `PairAuthSessionManager.bootstrap(validate:refresh:)`.
5. Use `validAccessToken(refresh:)` before authenticated API calls.
6. Clear the session store on logout, account deactivation, or definitive auth failure.
7. Preserve session snapshots for network and offline errors.
8. Keep application models out of `PairMobileAndroid`.
9. Keep UI decisions in the host Android app.

## Required Checks

Every Android stack change must pass:

```sh
./gradlew testDebugUnitTest
./gradlew lintDebug
./gradlew assembleRelease
```

Pair CI runs these commands on Ubuntu, separately from the PHP matrix and the iOS mobile job.

See also: `docs/MOBILE_AUTH_APP_SETUP.md`, `docs/MOBILE_IOS_STACK.md`, `Pair\Api\ApiController`, and `Pair\Models\ApiToken`.
