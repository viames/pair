<?php

declare(strict_types=1);

namespace Pair\Models;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/**
 * Stores mobile/API bearer sessions with short-lived access tokens and optional rotating refresh tokens.
 *
 * @property-read int|null $id
 * @property-write int|numeric-string $id
 * @property-read int|null $userId
 * @property-write int|numeric-string $userId
 * @property-read string|null $accessTokenHash
 * @property-write string $accessTokenHash
 * @property string|null $refreshTokenHash
 * @property-read \DateTime|null $accessExpiresAt
 * @property-write \DateTime|string|int $accessExpiresAt
 * @property-read \DateTime|null $refreshExpiresAt
 * @property-write \DateTime|string|int|null $refreshExpiresAt
 * @property string|null $deviceHash
 * @property string|null $passwordVersionHash
 * @property string|null $deviceName
 * @property string|null $ipAddress
 * @property string|null $userAgent
 * @property-read \DateTime|null $lastUsedAt
 * @property-write \DateTime|string|int|null $lastUsedAt
 * @property-read \DateTime|null $revokedAt
 * @property-write \DateTime|string|int|null $revokedAt
 * @property-read \DateTime|null $createdAt
 * @property-write \DateTime|string|int $createdAt
 * @property-read \DateTime|null $updatedAt
 * @property-write \DateTime|string|int $updatedAt
 */
class ApiToken extends ActiveRecord {

	/** @var \WeakMap<self,array{int, int, string, 3?:array{id:int, username:string, email:?string, name:string, surname:string}}>|null */
	private static ?\WeakMap $verified = null;

	/**
	 * Token row identifier.
	 */
	protected int $id;

	/**
	 * ID of the authenticated user.
	 */
	protected int $userId;

	/**
	 * SHA-256 hash of the current access token.
	 */
	protected string $accessTokenHash;

	/**
	 * SHA-256 hash of the current refresh token, when persistent refresh is enabled.
	 */
	protected ?string $refreshTokenHash = null;

	/**
	 * Access-token expiration timestamp.
	 */
	protected \DateTime $accessExpiresAt;

	/**
	 * Refresh-token expiration timestamp.
	 */
	protected ?\DateTime $refreshExpiresAt = null;

	/**
	 * Optional stable device hash associated with the bearer session.
	 */
	protected ?string $deviceHash = null;

	/**
	 * Optional password-version hash captured when the token was issued.
	 */
	protected ?string $passwordVersionHash = null;

	/**
	 * Optional client-provided device label.
	 */
	protected ?string $deviceName = null;

	/**
	 * Client IP address observed when the token was issued.
	 */
	protected ?string $ipAddress = null;

	/**
	 * Client user agent observed when the token was issued.
	 */
	protected ?string $userAgent = null;

	/**
	 * Last successful refresh timestamp.
	 */
	protected ?\DateTime $lastUsedAt = null;

	/**
	 * Revocation timestamp. Null means the token is active.
	 */
	protected ?\DateTime $revokedAt = null;

	/**
	 * Creation timestamp.
	 */
	protected \DateTime $createdAt;

	/**
	 * Last update timestamp.
	 */
	protected \DateTime $updatedAt;

	/**
	 * Name of related db table.
	 */
	const TABLE_NAME = 'api_tokens';

	/**
	 * Name of primary key db field.
	 */
	const TABLE_KEY = 'id';

	/**
	 * Table structure [Field => Type, Null, Key, Default, Extra].
	 */
	const TABLE_DESCRIPTION = [
		'id'					=> ['int unsigned', 'NO', 'PRI', null, 'auto_increment'],
		'user_id'				=> ['int unsigned', 'NO', 'MUL', null, ''],
		'access_token_hash'		=> ['char(64)', 'NO', 'UNI', null, ''],
		'refresh_token_hash'	=> ['char(64)', 'YES', 'UNI', null, ''],
		'access_expires_at'		=> ['datetime', 'NO', 'MUL', null, ''],
		'refresh_expires_at'	=> ['datetime', 'YES', 'MUL', null, ''],
		'device_hash'			=> ['varchar(64)', 'YES', 'MUL', null, ''],
		'password_version_hash'	=> ['char(64)', 'YES', '', null, ''],
		'device_name'			=> ['varchar(120)', 'YES', '', null, ''],
		'ip_address'			=> ['varchar(45)', 'YES', '', null, ''],
		'user_agent'			=> ['varchar(255)', 'YES', '', null, ''],
		'last_used_at'			=> ['datetime', 'YES', '', null, ''],
		'revoked_at'			=> ['datetime', 'YES', 'MUL', null, ''],
		'created_at'			=> ['datetime', 'NO', '', null, ''],
		'updated_at'			=> ['datetime', 'NO', '', null, '']
	];

	/**
	 * Called by constructor after object population.
	 */
	protected function _init(): void {

		$this->bindAsInteger('id', 'userId');

		$this->bindAsDatetime('accessExpiresAt', 'refreshExpiresAt', 'lastUsedAt', 'revokedAt', 'createdAt', 'updatedAt');

	}

	/**
	 * Remove the auto-increment key from insert payloads before the row exists.
	 */
	protected function afterPrepareData(\stdClass &$dbObj) {

		if (property_exists($dbObj, 'id') and !$this->getId()) {
			unset($dbObj->id);
		}

	}

	/**
	 * Generate a random token value safe for bearer use.
	 */
	public static function generateToken(int $bytes = 32): string {

		if ($bytes < 16) {
			$bytes = 16;
		}

		return bin2hex(random_bytes($bytes));

	}

	/**
	 * Return the deterministic database hash for a bearer token.
	 */
	public static function hashToken(string $token): string {

		return hash('sha256', trim($token));

	}

	/**
	 * Return the configured access-token lifetime in seconds.
	 */
	public static function getAccessLifetimeSeconds(): int {

		$lifetime = Env::get('PAIR_MOBILE_ACCESS_TOKEN_LIFETIME');

		return (is_numeric($lifetime) and (int)$lifetime > 0) ? (int)$lifetime : 900;

	}

	/**
	 * Return the configured refresh-token lifetime in seconds.
	 */
	public static function getRefreshLifetimeSeconds(): int {

		$lifetime = Env::get('PAIR_MOBILE_REFRESH_TOKEN_LIFETIME');

		return (is_numeric($lifetime) and (int)$lifetime > 0) ? (int)$lifetime : 2592000;

	}

	/**
	 * Issue a new bearer session for the given user.
	 *
	 * @return	array{token: self, accessToken: string, refreshToken: string|null}
	 */
	public static function issueForUser(User $user, bool $withRefreshToken = true, ?string $deviceName = null, ?string $ipAddress = null, ?string $userAgent = null, ?string $deviceHash = null, ?string $passwordVersionHash = null): array {

		$accessToken = self::generateToken();
		$refreshToken = $withRefreshToken ? self::generateToken(48) : null;
		$now = new \DateTime();

		$token = new self();
		$token->userId = (int)$user->id;
		$token->accessTokenHash = self::hashToken($accessToken);
		$token->refreshTokenHash = $refreshToken ? self::hashToken($refreshToken) : null;
		$token->accessExpiresAt = (clone $now)->modify('+' . self::getAccessLifetimeSeconds() . ' seconds');
		$token->refreshExpiresAt = $refreshToken ? (clone $now)->modify('+' . self::getRefreshLifetimeSeconds() . ' seconds') : null;
		$token->deviceHash = self::truncateNullable($deviceHash, 64);
		$token->passwordVersionHash = self::normalizeHash($passwordVersionHash);
		$token->deviceName = self::truncateNullable($deviceName, 120);
		$token->ipAddress = self::truncateNullable($ipAddress, 45);
		$token->userAgent = self::truncateNullable($userAgent, 255);
		$token->createdAt = clone $now;
		$token->updatedAt = clone $now;
		$token->store();

		return [
			'token'			=> $token,
			'accessToken'	=> $accessToken,
			'refreshToken'	=> $refreshToken,
		];

	}

	/**
	 * Return the active token row for a bearer access token.
	 */
	public static function getActiveByAccessToken(string $accessToken): ?self {

		$hash = self::hashToken($accessToken);
		$now = self::nowString();
		$query =
			'SELECT *
			FROM `' . self::TABLE_NAME . '`
			WHERE `access_token_hash` = ?
			AND `access_expires_at` > ?
			AND `revoked_at` IS NULL
			LIMIT 1';

		try {
			$token = self::getObjectByQuery($query, [$hash, $now]);
		} catch (\Throwable $e) {
			// Keep legacy OAuth2 bearer validation working until the api_tokens migration is applied.
			return null;
		}

		return ($token and $token->areKeysPopulated()) ? $token : null;

	}

	/**
	 * Resolve the live bearer and owner policy in one database snapshot.
	 * A GET can also request a public snapshot. Lazy ORM fields always retain their own live guard.
	 * @internal
	 * @return array{?self, ?User} A missing owner must still allow revocation of the matching token.
	 */
	public static function resolveBearer(string $accessToken, string $userClass, bool $deferProfile = false, bool $withProfile = false): array {

		// Preserve application-specific table names, loading hooks and account policies.
		if (User::class !== $userClass) {
			$token = self::getActiveByAccessToken($accessToken);
			return [$token, $token?->getUser()];
		}

		// Always read ownership, account eligibility, ACL and locale from the live join.
		// Keep the token aliases last so custom columns cannot shadow them.
		// The token carries the key even when the owner is missing. In that case all user fields are NULL.
		$columns = $deferProfile ? 'u.enabled, u.faults, u.locale_id, u.group_id, u.super' : 'u.*';
		if ($deferProfile and $withProfile) {
			$columns .= ', u.username, u.email, u.name, u.surname';
		}
		$query = 'SELECT ' . $columns . ', t.id AS bearer_id, t.user_id AS bearer_owner
			FROM api_tokens t LEFT JOIN users u ON u.id = t.user_id
			WHERE t.access_token_hash = ? AND t.access_expires_at > ? AND t.revoked_at IS NULL
			LIMIT 1';
		$hash = self::hashToken($accessToken);
		try {
			$row = Database::initialRow($query, [$hash, self::nowString()]);
		} catch (\Throwable $e) {
			// Missing public columns must not change the ordinary guarded GET path.
			if ($deferProfile and $withProfile) {
				return self::resolveBearer($accessToken, $userClass, true);
			}
			// Older schemas may support only the original lookup or OAuth2.
			$token = self::getActiveByAccessToken($accessToken);
			return [$token, $token?->getUser()];
		}

		if (!$row instanceof \stdClass or empty($row->bearer_id)) {
			return [null, null];
		}

		// Read metadata only when used. Never expose a replacement session after rotation.
		$id = (int)$row->bearer_id;
		$owner = (int)$row->bearer_owner;
		$token = (new \ReflectionClass(self::class))->newLazyProxy(static function () use ($id, $owner, $hash): self {
			$record = self::getObjectByQuery(
				'SELECT * FROM api_tokens WHERE id = ? AND user_id = ? AND access_token_hash = ?
					AND access_expires_at > ? AND revoked_at IS NULL LIMIT 1',
				[$id, $owner, $hash, self::nowString()]
			);
			if (!$record) {
				OAuth2Token::unauthorized(\Pair\Api\ApiResponse::localizedMessage('AUTHENTICATION_FAILED'));
			}
			return $record;
		});
		// Keep the exact row identity for conditional revocation without forcing metadata hydration.
		self::$verified ??= new \WeakMap();
		self::$verified[$token] = [$id, $owner, $hash];
		// Incomplete policy fields must never become an enabled account through scalar casts.
		$missing = $deferProfile
			? !isset($row->bearer_owner, $row->enabled, $row->faults, $row->locale_id, $row->group_id, $row->super)
			: !isset($row->id);
		if ($missing) {
			return [$token, null];
		}

		// Transfer only the five public fields. Never seed the ORM with a stale profile.
		if ($deferProfile and $withProfile) {
			if (1 !== (int)$row->enabled or (int)$row->faults > 9) {
				return [$token, null];
			}
			$profile = [
				'id' => $owner, 'username' => (string)$row->username, 'email' => isset($row->email) ? (string)$row->email : null,
				'name' => (string)$row->name, 'surname' => (string)$row->surname
			];
			self::$verified[$token] = [$id, $owner, $hash, $profile];
			unset($row->username, $row->email, $row->name, $row->surname);
		}

		$user = $deferProfile ? self::deferProfile($row, $hash) : User::hydrateFromRow($row);
		return [$token, $user];

	}

	/**
	 * Transfer the optional profile once, leaving the verified session key intact for revocation.
	 * @internal
	 * @return array{id:int, username:string, email:?string, name:string, surname:string}|null
	 */
	public static function takeProfile(self $token): ?array {

		$profile = self::$verified[$token][3] ?? null;
		if (null !== $profile) {
			[$id, $owner, $hash] = self::$verified[$token];
			self::$verified[$token] = [$id, $owner, $hash];
		}
		return $profile;

	}

	/** Keep the authenticated identity ready without transferring password and profile data on every read. */
	private static function deferProfile(\stdClass $row, string $hash): User {

		$class = new \ReflectionClass(User::class);
		$user = $class->newLazyGhost(static function (User $user) use ($row, $hash): void {
			// A later profile read must still belong to this exact live session and account policy.
			$profile = self::loadProfile($row, $hash);
			if (!$profile) {
				OAuth2Token::unauthorized(\Pair\Api\ApiResponse::localizedMessage('AUTHENTICATION_FAILED'));
				return;
			}
			$user->__construct($profile);
		});

		// These are the only fields needed by dispatch, requireAuth() and owner-scoped reads.
		$fields = [
			'id' => (int)$row->bearer_owner, 'enabled' => (bool)$row->enabled, 'faults' => (int)$row->faults,
			'localeId' => (int)$row->locale_id, 'groupId' => (int)$row->group_id, 'super' => (bool)$row->super
		];
		foreach ($fields as $property => $value) {
			$class->getProperty($property)->setRawValueWithoutLazyInitialization($user, $value);
		}
		(new \ReflectionProperty(ActiveRecord::class, 'loadedFromDb'))->setRawValueWithoutLazyInitialization($user, true);
		return $user;

	}

	/** Reject stale credentials and policy changes before exposing any additional user fields. */
	private static function loadProfile(\stdClass $row, string $hash): ?\stdClass {

		$user = Database::load(
			'SELECT u.* FROM api_tokens t INNER JOIN users u ON u.id = t.user_id
			WHERE t.id = ? AND t.user_id = ? AND t.access_token_hash = ?
				AND t.access_expires_at > ? AND t.revoked_at IS NULL
				AND u.enabled = 1 AND u.faults < 10 AND u.faults = ?
				AND u.group_id = ? AND u.super = ? AND u.locale_id = ? LIMIT 1',
			[$row->bearer_id, $row->bearer_owner, $hash, self::nowString(),
				$row->faults, $row->group_id, $row->super, $row->locale_id],
			Database::OBJECT
		);
		return $user instanceof \stdClass ? $user : null;

	}

	/**
	 * Rotate a refresh token and return a fresh bearer session payload.
	 *
	 * @return	array{token: self, accessToken: string, refreshToken: string}|null
	 */
	public static function refresh(string $refreshToken): ?array {

		$refreshToken = trim($refreshToken);

		if ('' === $refreshToken) {
			return null;
		}

		$oldRefreshHash = self::hashToken($refreshToken);
		$now = self::nowString();
		$query =
			'SELECT *
			FROM `' . self::TABLE_NAME . '`
			WHERE `refresh_token_hash` = ?
			AND `refresh_expires_at` > ?
			AND `revoked_at` IS NULL
			LIMIT 1';

		$token = self::getObjectByQuery($query, [$oldRefreshHash, $now]);

		if (!$token or !$token->areKeysPopulated()) {
			return null;
		}

		$accessToken = self::generateToken();
		$newRefreshToken = self::generateToken(48);
		$newAccessHash = self::hashToken($accessToken);
		$newRefreshHash = self::hashToken($newRefreshToken);
		$issuedAt = new \DateTime();
		$accessExpiresAt = (clone $issuedAt)->modify('+' . self::getAccessLifetimeSeconds() . ' seconds');
		$refreshExpiresAt = (clone $issuedAt)->modify('+' . self::getRefreshLifetimeSeconds() . ' seconds');

		// The old refresh hash in the WHERE clause makes rotation atomic for concurrent callers.
		$updated = Database::run(
			'UPDATE `' . self::TABLE_NAME . '`
			SET `access_token_hash` = ?,
				`refresh_token_hash` = ?,
				`access_expires_at` = ?,
				`refresh_expires_at` = ?,
				`last_used_at` = ?,
				`updated_at` = ?
			WHERE `id` = ?
			AND `refresh_token_hash` = ?
			AND `refresh_expires_at` > ?
			AND `revoked_at` IS NULL',
			[
				$newAccessHash,
				$newRefreshHash,
				$accessExpiresAt->format('Y-m-d H:i:s'),
				$refreshExpiresAt->format('Y-m-d H:i:s'),
				$issuedAt->format('Y-m-d H:i:s'),
				$issuedAt->format('Y-m-d H:i:s'),
				(int)$token->id,
				$oldRefreshHash,
				$now,
			]
		);

		if (1 !== $updated) {
			return null;
		}

		$token->accessTokenHash = $newAccessHash;
		$token->refreshTokenHash = $newRefreshHash;
		$token->accessExpiresAt = $accessExpiresAt;
		$token->refreshExpiresAt = $refreshExpiresAt;
		$token->lastUsedAt = $issuedAt;
		$token->updatedAt = $issuedAt;

		return [
			'token'			=> $token,
			'accessToken'	=> $accessToken,
			'refreshToken'	=> $newRefreshToken,
		];

	}

	/**
	 * Revoke only the verified owner's live access token without loading device metadata.
	 * A concurrent refresh changes the hash and must never revoke the replacement session.
	 * @internal
	 */
	public static function revokeAccess(self $token): bool {

		// Explicit token objects and custom user models retain their original hooks.
		if (!isset(self::$verified[$token])) {
			return $token->revoke();
		}
		[$id, $owner, $hash] = self::$verified[$token];
		$now = self::nowString();
		return (bool)Database::run(
			'UPDATE api_tokens SET revoked_at = ?, updated_at = ?
			WHERE id = ? AND user_id = ? AND access_token_hash = ? AND access_expires_at > ? AND revoked_at IS NULL',
			[$now, $now, $id, $owner, $hash, $now]
		);

	}

	/**
	 * Revoke the active row matching a refresh token.
	 */
	public static function revokeByRefreshToken(string $refreshToken): bool {

		$hash = self::hashToken($refreshToken);
		$now = new \DateTime();

		return (bool)Database::run(
			'UPDATE `' . self::TABLE_NAME . '`
			SET `revoked_at` = ?, `updated_at` = ?
			WHERE `refresh_token_hash` = ?
			AND `revoked_at` IS NULL',
			[$now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'), $hash]
		);

	}

	/**
	 * Revoke one active bearer session owned by the given user.
	 */
	public static function revokeByIdForUser(int $tokenId, User $user): bool {

		if ($tokenId < 1) {
			return false;
		}

		$now = new \DateTime();

		return (bool)Database::run(
			'UPDATE `' . self::TABLE_NAME . '`
			SET `revoked_at` = ?, `updated_at` = ?
			WHERE `id` = ?
			AND `user_id` = ?
			AND `revoked_at` IS NULL',
			[$now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'), $tokenId, (int)$user->id]
		);

	}

	/**
	 * Revoke every active bearer session owned by the given user.
	 */
	public static function revokeAllForUser(User $user): int {

		$now = new \DateTime();

		return Database::run(
			'UPDATE `' . self::TABLE_NAME . '`
			SET `revoked_at` = ?, `updated_at` = ?
			WHERE `user_id` = ?
			AND `revoked_at` IS NULL',
			[$now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'), (int)$user->id]
		);

	}

	/**
	 * Revoke every active bearer session owned by the given user and device hash.
	 */
	public static function revokeAllForUserAndDevice(User $user, string $deviceHash): int {

		$deviceHash = trim($deviceHash);

		if ('' === $deviceHash) {
			return 0;
		}

		$now = new \DateTime();

		return Database::run(
			'UPDATE `' . self::TABLE_NAME . '`
			SET `revoked_at` = ?, `updated_at` = ?
			WHERE `user_id` = ?
			AND `device_hash` = ?
			AND `revoked_at` IS NULL',
			[$now->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'), (int)$user->id, $deviceHash]
		);

	}

	/**
	 * Revoke this bearer session.
	 */
	public function revoke(): bool {

		$this->revokedAt = new \DateTime();
		$this->updatedAt = new \DateTime();

		return $this->update(['revokedAt', 'updatedAt']);

	}

	/**
	 * Return the user associated with this bearer session.
	 */
	public function getUser(): ?User {

		$userClass = Application::getInstance()->userClass;
		$user = new $userClass((int)$this->userId);

		return ($user instanceof User and $user->isLoaded()) ? $user : null;

	}

	/**
	 * Return response metadata for the current token expiration.
	 */
	public function accessExpiresAtIso(): string {

		return $this->accessExpiresAt->format(\DateTimeInterface::ATOM);

	}

	/**
	 * Returns mapping [propertyName => db_field_name].
	 */
	protected static function getBinds(): array {

		return [
			'id'				=> 'id',
			'userId'			=> 'user_id',
			'accessTokenHash'	=> 'access_token_hash',
			'refreshTokenHash'	=> 'refresh_token_hash',
			'accessExpiresAt'	=> 'access_expires_at',
			'refreshExpiresAt'	=> 'refresh_expires_at',
			'deviceHash'		=> 'device_hash',
			'passwordVersionHash' => 'password_version_hash',
			'deviceName'		=> 'device_name',
			'ipAddress'			=> 'ip_address',
			'userAgent'			=> 'user_agent',
			'lastUsedAt'		=> 'last_used_at',
			'revokedAt'			=> 'revoked_at',
			'createdAt'			=> 'created_at',
			'updatedAt'			=> 'updated_at'
		];

	}

	/**
	 * Format the current second in the application timezone without allocating a date object.
	 */
	private static function nowString(): string {

		return \date('Y-m-d H:i:s');

	}

	/**
	 * Trim and truncate optional metadata before storage.
	 */
	private static function truncateNullable(?string $value, int $length): ?string {

		$value = trim((string)$value);

		if ('' === $value) {
			return null;
		}

		return mb_substr($value, 0, $length);

	}

	/**
	 * Normalize optional SHA-256 hashes before persisting token metadata.
	 */
	private static function normalizeHash(?string $value): ?string {

		$value = strtolower(trim((string)$value));

		return preg_match('/^[a-f0-9]{64}$/', $value) ? $value : null;

	}

}
