<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Models;

use Pair\Models\ApiToken;
use Pair\Models\User;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;
use Pair\Tests\Support\TestCase;

/**
 * Covers mobile/API bearer token issuance and refresh rotation.
 */
class ApiTokenTest extends TestCase {

	/**
	 * Ensure framework constants used by ActiveRecord timestamps are available.
	 */
	protected function setUp(): void {

		parent::setUp();

		if (!defined('BASE_TIMEZONE')) {
			define('BASE_TIMEZONE', 'UTC');
		}

	}

	/**
	 * Reset the database singleton after each test.
	 */
	protected function tearDown(): void {

		$this->resetDatabaseSingleton();

		parent::tearDown();

	}

	/**
	 * Verify token values are opaque and only hashes are stored.
	 */
	public function testIssueForUserStoresHashesAndOptionalRefreshToken(): void {

		$this->setSqliteDatabase([$this->apiTokensSchema()]);
		$user = $this->newLoadedUser(7);

		$passwordVersionHash = hash('sha256', 'password-version');
		$issued = ApiToken::issueForUser($user, true, 'iPhone 15', '203.0.113.10', 'PairMobileKit', 'device-a', $passwordVersionHash);
		$row = Database::load('SELECT * FROM `api_tokens` LIMIT 1', [], Database::OBJECT);

		$this->assertNotSame($issued['accessToken'], $row->access_token_hash);
		$this->assertSame(ApiToken::hashToken($issued['accessToken']), $row->access_token_hash);
		$this->assertSame(ApiToken::hashToken((string)$issued['refreshToken']), $row->refresh_token_hash);
		$this->assertSame('device-a', $row->device_hash);
		$this->assertSame($passwordVersionHash, $row->password_version_hash);
		$this->assertSame('iPhone 15', $row->device_name);
		$this->assertSame('203.0.113.10', $row->ip_address);

	}

	/**
	 * Exercise the authenticated identity and the controller token independently.
	 */
	public function testBearerIdentity(): void {

		$this->seedAccount();
		$issued = ApiToken::issueForUser($this->newLoadedUser(7), true, 'Phone');
		$key = $issued['accessToken'];
		[$token, $user] = ApiToken::resolveBearer($key, User::class);

		$this->assertInstanceOf(User::class, $user);
		$this->assertTrue($user->isLoaded());
		$this->assertSame(7, $user->id);
		$this->assertSame(52, $user->localeId);
		$this->assertSame('Example', $user->name);
		$this->assertTrue($user->enabled);
		$this->assertSame(9, $user->faults);
		$this->assertInstanceOf(ApiToken::class, $token);
		$this->assertTrue($token->isLoaded());
		$this->assertSame(1, $token->id);
		$this->assertSame(7, $token->userId);
		$this->assertSame('Phone', $token->deviceName);
		$this->assertInstanceOf(\DateTime::class, $token->accessExpiresAt);
		$this->assertSame(ApiToken::hashToken($key), $token->accessTokenHash);
		$this->assertTrue($token->revoke());
		$this->assertSame([null, null], ApiToken::resolveBearer($key, User::class));

	}

	/** Owner and policy reads use the original join. Read additional fields once with normal ORM casts. */
	public function testDeferredProfile(): void {

		$this->seedAccount();
		$key = ApiToken::issueForUser($this->newLoadedUser(7), true)['accessToken'];
		[$token, $user] = ApiToken::resolveBearer($key, User::class, true);

		$this->assertInstanceOf(User::class, $user);
		$this->assertInstanceOf(ApiToken::class, $token);
		$this->assertTrue($user->isLoaded());
		$this->assertSame(7, $user->id);
		$this->assertTrue($user->enabled);
		$this->assertSame(9, $user->faults);
		$this->assertSame(52, $user->localeId);
		$this->assertSame(1, $user->groupId);
		$this->assertFalse($user->super);
		$reflection = new \ReflectionClass(User::class);
		$this->assertTrue($reflection->isUninitializedLazyObject($user));

		Database::run("UPDATE users SET name = 'Current', last_login = '2026-04-04 12:00:00'");
		$this->assertSame('Current User', $user->fullName);
		$this->assertFalse($reflection->isUninitializedLazyObject($user));
		$this->assertInstanceOf(\DateTime::class, $user->lastLogin);
		$this->assertSame([], $user->updatedProperties);
		$this->assertTrue($user->isLoaded());
		$this->assertTrue((new \ReflectionClass($token))->isUninitializedLazyObject($token));
		Database::run("UPDATE users SET name = 'Next'");
		$this->assertSame('Current', $user->name);

	}

	/** An explicit public snapshot never carries secrets or primes a subsequent ORM read. */
	public function testPublicProfile(): void {

		$this->seedAccount();
		$key = ApiToken::issueForUser($this->newLoadedUser(7), true)['accessToken'];
		[$plain] = ApiToken::resolveBearer($key, User::class, true);
		$this->assertNull(ApiToken::takeProfile($plain));
		[$token, $user] = ApiToken::resolveBearer($key, User::class, true, true);
		$this->assertSame([
			'id' => 7, 'username' => 'example', 'email' => null, 'name' => 'Example', 'surname' => 'User'
		], ApiToken::takeProfile($token));
		$this->assertNull(ApiToken::takeProfile($token));
		$this->assertTrue((new \ReflectionClass($user))->isUninitializedLazyObject($user));
		Database::run("UPDATE users SET name = 'Current'");
		$this->assertSame('Current User', $user->fullName);
		$this->assertTrue(ApiToken::revokeAccess($token));
		$this->assertNull(ApiToken::getActiveByAccessToken($key));

	}

	/** Missing or ineligible owners never produce a public snapshot. */
	public function testDeniedProfile(): void {

		$this->seedAccount();
		$key = ApiToken::issueForUser($this->newLoadedUser(7), false)['accessToken'];
		foreach (['enabled = 0', 'enabled = 1, faults = 10', 'faults = NULL', 'faults = 0, super = NULL'] as $values) {
			Database::run('UPDATE users SET ' . $values);
			[$token, $user] = ApiToken::resolveBearer($key, User::class, true, true);
			$this->assertNull($user);
			$this->assertNull(ApiToken::takeProfile($token));
		}

	}

	/** A missing failed-attempt count must never be treated as zero by the projected read. */
	public function testIncompletePolicy(): void {

		$this->seedAccount();
		$key = ApiToken::issueForUser($this->newLoadedUser(7), false)['accessToken'];
		Database::run('UPDATE users SET faults = NULL');
		[$token, $user] = ApiToken::resolveBearer($key, User::class, true);

		$this->assertNull($user);
		$this->assertInstanceOf(ApiToken::class, $token);
		$this->assertTrue(ApiToken::revokeAccess($token));

	}

	/** An orphaned credential still carries its own key for conditional revocation, never a user. */
	public function testDeferredOrphan(): void {

		$this->seedAccount();
		$key = ApiToken::issueForUser($this->newLoadedUser(7), false)['accessToken'];
		$other = ApiToken::issueForUser($this->newLoadedUser(7), false)['accessToken'];
		Database::run('DELETE FROM users');
		[$token, $user] = ApiToken::resolveBearer($key, User::class, true);

		$this->assertNull($user);
		$this->assertInstanceOf(ApiToken::class, $token);
		$this->assertTrue(ApiToken::revokeAccess($token));
		$this->assertNull(ApiToken::getActiveByAccessToken($key));
		$this->assertNotNull(ApiToken::getActiveByAccessToken($other));

	}

	/** A late read must never hydrate a replaced session, deleted owner or different authorization policy. */
	public function testStaleProfile(): void {

		// The production denial handler terminates dispatch. Run each case in its own PHP process.
		$script = <<<'PHP'
use Pair\Models\ApiToken;
use Pair\Models\User;
use Pair\Orm\Database;

define('BASE_TIMEZONE', 'UTC');
$pdo = new PDO('sqlite::memory:');
(new ReflectionProperty(Database::class, 'handler'))->setValue(Database::getInstance(), $pdo);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, enabled INTEGER, faults INTEGER,
	locale_id INTEGER, group_id INTEGER, super INTEGER, name TEXT, surname TEXT, username TEXT, email TEXT)');
$pdo->exec("INSERT INTO users VALUES (7,1,0,52,1,0,'Private','Person','person',NULL)");
$pdo->exec('CREATE TABLE api_tokens (id INTEGER PRIMARY KEY, user_id INTEGER, access_token_hash TEXT,
	access_expires_at TEXT, revoked_at TEXT)');
$key = ApiToken::generateToken();
Database::run("INSERT INTO api_tokens VALUES (3,7,?,'2099-01-01 00:00:00',NULL)", [ApiToken::hashToken($key)]);
[, $user] = ApiToken::resolveBearer($key, User::class, true, $snapshot);
if (7 !== $user?->id) {
	exit(2);
}
$pdo->exec($change);
echo $user->name;
exit(3);
PHP;

		foreach ([
			'UPDATE api_tokens SET id = 4',
			'UPDATE api_tokens SET user_id = 8',
			"UPDATE api_tokens SET access_token_hash = 'rotated'",
			"UPDATE api_tokens SET access_expires_at = '2000-01-01'",
			"UPDATE api_tokens SET revoked_at = '2026-01-01'",
			'UPDATE users SET enabled = 0',
			'UPDATE users SET faults = 10',
			'UPDATE users SET group_id = 8',
			'UPDATE users SET super = 1',
			'UPDATE users SET locale_id = 9',
			'DELETE FROM users'
		] as $change) {
			foreach ([false, true] as $snapshot) {
				$setup = '$snapshot = ' . var_export($snapshot, true) . '; $change = ' . var_export($change, true) . ";\n";
				$result = $this->runPhpSnippet($setup . $script);
				$this->assertSame(0, $result['exitCode'], $change . ': ' . $result['stderr']);
				$this->assertSame(401, json_decode($result['stdout'], true)['status'] ?? null, $change);
				$this->assertStringNotContainsString('Private', $result['stdout']);
			}
		}

	}

	/** Logout must not affect another owner, rotated token or previously revoked session. */
	public function testAccessLogout(): void {

		$this->seedAccount();
		$issued = ApiToken::issueForUser($this->newLoadedUser(7), true);
		[$token] = ApiToken::resolveBearer($issued['accessToken'], User::class);
		$this->assertInstanceOf(ApiToken::class, $token);
		Database::run('UPDATE api_tokens SET user_id = 8');
		$this->assertFalse(ApiToken::revokeAccess($token));
		Database::run('UPDATE api_tokens SET user_id = 7, id = 2');
		$this->assertFalse(ApiToken::revokeAccess($token));
		Database::run('UPDATE api_tokens SET id = 1');
		$next = ApiToken::refresh((string)$issued['refreshToken']);
		$this->assertNotNull($next);
		$this->assertFalse(ApiToken::revokeAccess($token));
		[$live] = ApiToken::resolveBearer($next['accessToken'], User::class);
		$this->assertInstanceOf(ApiToken::class, $live);
		$this->assertTrue(ApiToken::revokeAccess($live));
		$this->assertFalse(ApiToken::revokeAccess($live));
		$this->assertNull(ApiToken::getActiveByAccessToken($next['accessToken']));
		$this->assertNull(ApiToken::refresh((string)$next['refreshToken']));

	}

	/**
	 * Resolve current account state on each request, retaining an orphan for revocation.
	 */
	public function testBearerChanges(): void {

		$this->seedAccount();
		$issued = ApiToken::issueForUser($this->newLoadedUser(7), true);
		$rotated = ApiToken::refresh((string)$issued['refreshToken']);
		$this->assertNotNull($rotated);
		$this->assertSame([null, null], ApiToken::resolveBearer($issued['accessToken'], User::class));
		$key = $rotated['accessToken'];
		$this->assertTrue(ApiToken::resolveBearer($key, User::class)[1]->enabled);

		Database::run('UPDATE users SET enabled = 0, faults = 10 WHERE id = 7');
		[, $blocked] = ApiToken::resolveBearer($key, User::class);
		$this->assertFalse($blocked->enabled);
		$this->assertSame(10, $blocked->faults);
		Database::run('DELETE FROM users WHERE id = 7');
		[$orphan, $missing] = ApiToken::resolveBearer($key, User::class);
		$this->assertNull($missing);
		$this->assertTrue($orphan->revoke());
		$this->assertNull(ApiToken::getActiveByAccessToken($key));

		$expired = ApiToken::issueForUser($this->newLoadedUser(7), false);
		Database::run("UPDATE api_tokens SET access_expires_at = '2000-01-01 00:00:00'");
		$this->assertSame([null, null], ApiToken::resolveBearer($expired['accessToken'], User::class));

	}

	/**
	 * Respect the user class configured by the application, including its table mapping.
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
	public function testCustomOwner(): void {

		$this->seedAccount();
		Database::run('ALTER TABLE users RENAME TO custom_users');
		$app = \Pair\Core\Application::getInstance();
		$app->setUserClass(BearerOwnerFixture::class);
		$issued = ApiToken::issueForUser($this->newLoadedUser(7), false);
		[$token, $user] = ApiToken::resolveBearer($issued['accessToken'], $app->userClass, true);

		$this->assertInstanceOf(BearerOwnerFixture::class, $user);
		$this->assertSame(7, $user->id);
		$this->assertSame($user->id, $token->userId);

	}

	/**
	 * Include extra user columns with conflicting names and different user and token IDs.
	 */
	private function seedAccount(): void {

		$this->setSqliteDatabase([
			$this->apiTokensSchema(),
			'CREATE TABLE users (id INTEGER PRIMARY KEY, group_id INTEGER, locale_id INTEGER, username TEXT,
				hash TEXT, name TEXT, surname TEXT, email TEXT, super INTEGER, enabled INTEGER, last_login TEXT,
				faults INTEGER, pw_reset TEXT, bearer_id INTEGER, bearer_owner INTEGER)',
			"INSERT INTO users VALUES (7, 1, 52, 'example', 'fixture', 'Example', 'User', NULL, 0, 1, NULL, 9, NULL, 99, 99)"
		]);

	}

	/**
	 * Verify refresh rotation invalidates the previous refresh token atomically.
	 */
	public function testRefreshRotatesTokensAndRejectsReplay(): void {

		$this->setSqliteDatabase([$this->apiTokensSchema()]);
		$user = $this->newLoadedUser(12);
		$issued = ApiToken::issueForUser($user, true);

		$rotated = ApiToken::refresh((string)$issued['refreshToken']);

		$this->assertNotNull($rotated);
		$this->assertNotSame($issued['accessToken'], $rotated['accessToken']);
		$this->assertNotSame($issued['refreshToken'], $rotated['refreshToken']);
		$this->assertNull(ApiToken::refresh((string)$issued['refreshToken']));
		$this->assertNull(ApiToken::getActiveByAccessToken($issued['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($rotated['accessToken']));

	}

	/**
	 * Verify issuing a non-persistent token leaves refresh metadata empty.
	 */
	public function testIssueForUserCanSkipRefreshToken(): void {

		$this->setSqliteDatabase([$this->apiTokensSchema()]);
		$user = $this->newLoadedUser(13);

		$issued = ApiToken::issueForUser($user, false);
		$row = Database::load('SELECT * FROM `api_tokens` LIMIT 1', [], Database::OBJECT);

		$this->assertNull($issued['refreshToken']);
		$this->assertNull($row->refresh_token_hash);
		$this->assertNull($row->refresh_expires_at);

	}

	/**
	 * Verify account and device revocation methods only affect tokens owned by the target user.
	 */
	public function testRevokeByIdForUserAndRevokeAllForUserScopeByUser(): void {

		$this->setSqliteDatabase([$this->apiTokensSchema()]);
		$firstUser = $this->newLoadedUser(21);
		$secondUser = $this->newLoadedUser(22);
		$first = ApiToken::issueForUser($firstUser, true);
		$second = ApiToken::issueForUser($firstUser, true);
		$other = ApiToken::issueForUser($secondUser, true);
		$firstId = (int)Database::load('SELECT id FROM `api_tokens` WHERE `access_token_hash` = ?', [ApiToken::hashToken($first['accessToken'])], Database::OBJECT)->id;
		$secondId = (int)Database::load('SELECT id FROM `api_tokens` WHERE `access_token_hash` = ?', [ApiToken::hashToken($second['accessToken'])], Database::OBJECT)->id;
		$otherId = (int)Database::load('SELECT id FROM `api_tokens` WHERE `access_token_hash` = ?', [ApiToken::hashToken($other['accessToken'])], Database::OBJECT)->id;

		$this->assertFalse(ApiToken::revokeByIdForUser($otherId, $firstUser));
		$this->assertTrue(ApiToken::revokeByIdForUser($firstId, $firstUser));
		$this->assertNull(ApiToken::getActiveByAccessToken($first['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($second['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($other['accessToken']));

		$this->assertSame(1, ApiToken::revokeAllForUser($firstUser));
		$this->assertNull(ApiToken::getActiveByAccessToken($second['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($other['accessToken']));
		$this->assertSame(0, ApiToken::revokeAllForUser($firstUser));
		$this->assertSame($otherId, (int)Database::load('SELECT id FROM `api_tokens` WHERE `access_token_hash` = ?', [ApiToken::hashToken($other['accessToken'])], Database::OBJECT)->id);
		$this->assertSame($secondId, (int)Database::load('SELECT id FROM `api_tokens` WHERE `access_token_hash` = ?', [ApiToken::hashToken($second['accessToken'])], Database::OBJECT)->id);

	}

	/**
	 * Verify device-scoped revocation only affects matching active bearer tokens.
	 */
	public function testRevokeAllForUserAndDeviceScopesByDeviceHash(): void {

		$this->setSqliteDatabase([$this->apiTokensSchema()]);
		$user = $this->newLoadedUser(31);
		$otherUser = $this->newLoadedUser(32);
		$first = ApiToken::issueForUser($user, true, null, null, null, 'device-a');
		$second = ApiToken::issueForUser($user, true, null, null, null, 'device-b');
		$other = ApiToken::issueForUser($otherUser, true, null, null, null, 'device-a');

		$this->assertSame(1, ApiToken::revokeAllForUserAndDevice($user, 'device-a'));
		$this->assertNull(ApiToken::getActiveByAccessToken($first['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($second['accessToken']));
		$this->assertInstanceOf(ApiToken::class, ApiToken::getActiveByAccessToken($other['accessToken']));
		$this->assertSame(0, ApiToken::revokeAllForUserAndDevice($user, ''));
		$this->assertSame(0, ApiToken::revokeAllForUserAndDevice($user, 'device-a'));

	}

	/**
	 * Install a real Database singleton backed by in-memory SQLite.
	 *
	 * @param	list<string>	$statements	Schema or seed statements.
	 */
	private function setSqliteDatabase(array $statements): void {

		$reflection = new \ReflectionClass(Database::class);
		$database = $reflection->newInstanceWithoutConstructor();
		$handler = new \PDO('sqlite::memory:');
		$handler->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

		foreach ($statements as $statement) {
			$handler->exec($statement);
		}

		$handlerProperty = new \ReflectionProperty(Database::class, 'handler');
		$handlerProperty->setValue($database, $handler);

		$instanceProperty = new \ReflectionProperty(Database::class, 'instance');
		$instanceProperty->setValue(null, $database);

	}

	/**
	 * Reset the shared database singleton.
	 */
	private function resetDatabaseSingleton(): void {

		$property = new \ReflectionProperty(Database::class, 'instance');
		$property->setValue(null, null);

	}

	/**
	 * Create a lightweight loaded user with only an ID.
	 */
	private function newLoadedUser(int $id): User {

		$reflection = new \ReflectionClass(User::class);
		$user = $reflection->newInstanceWithoutConstructor();

		$this->setInaccessibleProperty($user, 'id', $id);
		$this->setPrivateProperty($user, ActiveRecord::class, 'loadedFromDb', true);

		return $user;

	}

	/**
	 * Assign a private property value through reflection.
	 */
	private function setPrivateProperty(object $object, string $class, string $name, mixed $value): void {

		$reflection = new \ReflectionProperty($class, $name);
		$reflection->setValue($object, $value);

	}

	/**
	 * Return the SQLite schema used by token tests.
	 */
	private function apiTokensSchema(): string {

		return 'CREATE TABLE api_tokens (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			user_id INTEGER NOT NULL,
			access_token_hash TEXT NOT NULL UNIQUE,
			refresh_token_hash TEXT NULL UNIQUE,
			access_expires_at TEXT NOT NULL,
			refresh_expires_at TEXT NULL,
			device_hash TEXT NULL,
			password_version_hash TEXT NULL,
			device_name TEXT NULL,
			ip_address TEXT NULL,
			user_agent TEXT NULL,
			last_used_at TEXT NULL,
			revoked_at TEXT NULL,
			created_at TEXT NOT NULL,
			updated_at TEXT NOT NULL
		)';

	}

}

/** Model supplied by an application with a custom account table. */
final class BearerOwnerFixture extends User {

	const TABLE_NAME = 'custom_users';

}
