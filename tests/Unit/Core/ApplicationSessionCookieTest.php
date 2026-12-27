<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Exceptions\ErrorCodes;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Covers app-scoped native PHP session cookie configuration.
 */
class ApplicationSessionCookieTest extends TestCase {

	/**
	 * Prepare a minimal web request fixture for session cookie assertions.
	 */
	protected function setUp(): void {

		parent::setUp();

		$this->writeEnvFile(implode("\n", [
			'APP_NAME="Pair Test Application"',
			'APP_ENV=development',
			'DB_UTF8=false',
		]));
		Env::load();

	}

	/**
	 * Verify native session cookies use an app-specific name and the current app URL path.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testSessionCookieUsesAppScopedNameAndPath(): void {

		$this->defineUrlPath('/pair-test');

		$this->assertSame('PairTestApplicationSession', Application::getSessionCookieName());
		$this->assertSame([
			'expires' => 123,
			'path' => '/pair-test',
			'samesite' => 'Lax',
			'secure' => false,
			'httponly' => true,
		], Application::getSessionCookieParams(123));

	}

	/**
	 * Verify numeric application names are normalized to valid session cookie names.
	 */
	public function testSessionCookieNameDoesNotStartWithNumber(): void {

		$this->writeEnvFile(implode("\n", [
			'APP_NAME="2026 Pair"',
			'APP_ENV=development',
			'DB_UTF8=false',
		]));
		Env::clearCache();
		Env::load();

		$this->assertSame('Pair2026PairSession', Application::getSessionCookieName());

	}

	/** Serialized false is valid while a malformed value must be discarded. */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testStoredValues(): void {
		$this->defineUrlPath('/pair-test');
		$app = Application::getInstance();
		$_COOKIE['PairTestApplicationView'] = 'b:0;';
		$this->assertFalse($app->getPersistentState('view'));
		$_COOKIE['PairTestApplicationView'] = 'invalid';
		$this->assertNull($app->getPersistentState('view'));
		$this->assertArrayNotHasKey('PairTestApplicationView', $_COOKIE);
	}

	/** A rejected cookie must raise the documented exception and preserve the last accepted state. */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testPersistentFailure(): void {

		require dirname(__DIR__, 2) . '/Fixtures/Core/StateCookie.php';

		$app = Application::getInstance();
		$app->setPersistentState('view', 'grid');
		$this->assertSame('grid', $app->getPersistentState('view'));

		try {
			$app->setPersistentState('view', 'list');
			$this->fail('A failed cookie write must throw.');
		} catch (\Exception $error) {
			$this->assertSame(ErrorCodes::COOKIE_ERROR, $error->getCode());
			$this->assertSame('Error setting persistent state cookie PairTestApplicationView', $error->getMessage());
		}

		$this->assertSame('grid', $app->getPersistentState('view'));
		try {
			$app->setPersistentState('draft', 'pending');
			$this->fail('A rejected cookie must not create new state.');
		} catch (\Exception $error) {
			$this->assertSame(ErrorCodes::COOKIE_ERROR, $error->getCode());
		}
		$this->assertFalse($app->issetPersistentState('draft'));

	}

	/**
	 * Define URL_PATH for a focused session-cookie unit test.
	 */
	private function defineUrlPath(string $urlPath): void {

		if (!defined('URL_PATH')) {
			define('URL_PATH', $urlPath);
		}

	}

}
