<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Models;

use Pair\Core\Application;
use Pair\Models\Session;
use Pair\Orm\Database;
use Pair\Tests\Support\FakeCrudDatabase;
use Pair\Tests\Support\TestCase;

/** Verifies activity persistence at DATETIME precision without changing session validity. */
final class SessionActivityTest extends TestCase {

	private FakeCrudDatabase $database;
	private mixed $oldApplication;
	private mixed $oldDatabase;
	private bool $oldLoggerEnabled;

	/** Installs isolated framework doubles without opening a network connection. */
	protected function setUp(): void {
		parent::setUp();
		if (!defined('BASE_TIMEZONE')) { define('BASE_TIMEZONE', 'UTC'); }
		$logger = \Pair\Core\Logger::getInstance();
		$this->oldLoggerEnabled = (new \ReflectionProperty($logger, 'enabled'))->getValue($logger);
		$logger->disable();
		$application = new \ReflectionProperty(Application::class, 'instance');
		$this->oldApplication = $application->isInitialized() ? $application->getValue() : null;
		$application->setValue(null, (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor());
		$database = new \ReflectionProperty(Database::class, 'instance');
		$this->oldDatabase = $database->isInitialized() ? $database->getValue() : null;
		$this->database = (new \ReflectionClass(FakeCrudDatabase::class))->newInstanceWithoutConstructor();
		$database->setValue(null, $this->database);
	}

	/** Restores singletons so later authentication tests keep their own environment. */
	protected function tearDown(): void {
		(new \ReflectionProperty(\Pair\Core\Logger::class, 'enabled'))->setValue(\Pair\Core\Logger::getInstance(), $this->oldLoggerEnabled);
		(new \ReflectionProperty(Application::class, 'instance'))->setValue(null, $this->oldApplication);
		(new \ReflectionProperty(Database::class, 'instance'))->setValue(null, $this->oldDatabase);
		parent::tearDown();
	}

	/** Simulate independent requests, including a busy worker and a disabled interval. */
	public function testCleanupInterval(): void {
		$marker = TEMP_PATH . 'session-cleanup.lock';
		$previous = $_ENV['PAIR_SESSION_CLEANUP_INTERVAL'] ?? null;
		$cache = new \ReflectionProperty(Session::class, 'cleanedSessionTimes');
		$original = $cache->getValue();
		$pdo = $this->createMock(\PDO::class);
		$pdo->expects($this->exactly(3))->method('prepare')->willReturn($this->createStub(\PDOStatement::class));
		$db = (new \ReflectionClass(Database::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(Database::class, 'handler'))->setValue($db, $pdo);
		(new \ReflectionProperty(Database::class, 'instance'))->setValue(null, $db);

		$lock = fopen($marker, 'w+');
		try {
			$_ENV['PAIR_SESSION_CLEANUP_INTERVAL'] = 60;
			$cache->setValue(null, []);
			flock($lock, LOCK_EX);
			Session::cleanIfDue(30);
			$this->assertSame([], $cache->getValue());
			flock($lock, LOCK_UN);
			Session::cleanIfDue(30);
			$this->assertSame([30 => true], $cache->getValue());
			$cache->setValue(null, []);
			Session::cleanIfDue(30);
			$this->assertSame([], $cache->getValue());
			Session::cleanIfDue(20);
			$this->assertSame([20 => true], $cache->getValue());
			$cache->setValue(null, []);
			$_ENV['PAIR_SESSION_CLEANUP_INTERVAL'] = 0;
			Session::cleanIfDue(20);
		} finally {
			fclose($lock);
			unlink($marker);
			$cache->setValue(null, $original);
			unset($_ENV['PAIR_SESSION_CLEANUP_INTERVAL']);
			if (null !== $previous) {
				$_ENV['PAIR_SESSION_CLEANUP_INTERVAL'] = $previous;
			}
		}
	}

	/** Different seconds are persisted, while repeated touches retain the newest in-memory time. */
	public function testActivityPrecision(): void {
		$session = new Session();
		(new \ReflectionProperty(Session::class, 'id'))->setValue($session, 'synthetic-session');
		$touch = new \ReflectionMethod(Session::class, 'extendTimeoutAt');
		$first = new \DateTime('2026-01-01 10:00:00.100000', new \DateTimeZone('UTC'));
		$touch->invoke($session, $first);
		$this->assertCount(1, $this->database->updatedObjects);
		$repeated = new \DateTime('2026-01-01 10:00:00.900000', new \DateTimeZone('UTC'));
		for ($i = 0; $i < 20; $i++) { $touch->invoke($session, $repeated); }
		$this->assertCount(1, $this->database->updatedObjects);
		$this->assertSame($repeated, (new \ReflectionProperty(Session::class, 'startTime'))->getValue($session));
		$touch->invoke($session, new \DateTime('2026-01-01 10:00:01', new \DateTimeZone('UTC')));
		$this->assertCount(2, $this->database->updatedObjects);
		$this->assertSame('sessions', $this->database->updatedObjects[1]['table']);
		$this->assertSame('synthetic-session', $this->database->updatedObjects[1]['key']->id);
	}

	/** Missing and stale activity still expire; a genuine touch renews the original lifetime. */
	public function testValidityIsPreserved(): void {
		$session = new Session();
		(new \ReflectionProperty(Session::class, 'id'))->setValue($session, 'synthetic-session');
		$this->assertTrue($session->isExpired(1));
		(new \ReflectionProperty(Session::class, 'startTime'))->setValue($session, new \DateTime('-10 minutes'));
		$this->assertTrue($session->isExpired(1));
		$session->extendTimeout();
		$this->assertFalse($session->isExpired(1));
		$this->assertCount(1, $this->database->updatedObjects);
	}

	/** The same wall-clock text in another timezone is a different instant and must be written. */
	public function testTimezoneChange(): void {
		$session = new Session();
		(new \ReflectionProperty(Session::class, 'id'))->setValue($session, 'synthetic-session');
		$touch = new \ReflectionMethod(Session::class, 'extendTimeoutAt');
		$touch->invoke($session, new \DateTime('2026-01-01 10:00:00', new \DateTimeZone('UTC')));
		$touch->invoke($session, new \DateTime('2026-01-01 10:00:00', new \DateTimeZone('Europe/Rome')));
		$this->assertCount(2, $this->database->updatedObjects);
	}

}
