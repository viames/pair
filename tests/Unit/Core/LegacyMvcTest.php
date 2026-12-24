<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\LegacyMvc;
use Pair\Tests\Support\TestCase;

/**
 * Covers the Pair v4 legacy MVC bridge notices.
 */
class LegacyMvcTest extends TestCase {

	/**
	 * Restore the environment after each test.
	 */
	protected function tearDown(): void {

		unset($_ENV['APP_ENV']);

		parent::tearDown();

	}

	/**
	 * Verify controller notices are emitted only once outside production.
	 */
	public function testControllerNoticeIsEmittedOnlyOnceInDevelopment(): void {

		$_ENV['APP_ENV'] = 'development';
		$messages = [];

		set_error_handler(
			static function(int $level, string $message) use (&$messages): bool {

				if ($level !== E_USER_DEPRECATED) {
					return false;
				}

				$messages[] = $message;
				return true;

			}
		);

		try {
			LegacyMvc::emitControllerDeprecation('Fixtures\\LegacyController');
			LegacyMvc::emitControllerDeprecation('Fixtures\\LegacyController');
		} finally {
			restore_error_handler();
		}

		$this->assertCount(1, $messages);
		$this->assertStringContainsString('Pair\Core\Controller', $messages[0]);
		$this->assertStringContainsString('Pair\Web\Controller', $messages[0]);

	}

	/** The theme controls wrapping, while the active sort still links to the opposite order. */
	public function testSortableHeader(): void {

		$result = $this->runPhpSnippet(<<<'PHP'
define('URL_PATH', null);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';

// Only sortable() is under test, so the legacy model and layout bootstrap are unnecessary.
class OrdersViewDefault extends \Pair\Core\View {
	protected function render(): void {}
}

$router = \Pair\Core\Router::getInstance();
$router->module = 'orders';
$router->action = 'list';
$router->order = 1;
$view = (new ReflectionClass(OrdersViewDefault::class))->newInstanceWithoutConstructor();
$view->sortable('Order date', 1, 2);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame('<div><a href="orders/list/order-2">Order date</a> <i class="fa fa-arrow-up"></i></div>', $result['stdout']);

	}

	/**
	 * Verify view notices stay silent in production.
	 */
	public function testViewNoticeIsSilentInProduction(): void {

		$_ENV['APP_ENV'] = 'production';
		$messages = [];

		set_error_handler(
			static function(int $level, string $message) use (&$messages): bool {

				if ($level !== E_USER_DEPRECATED) {
					return false;
				}

				$messages[] = $message;
				return true;

			}
		);

		try {
			LegacyMvc::emitViewDeprecation('Fixtures\\LegacyView');
		} finally {
			restore_error_handler();
		}

		$this->assertSame([], $messages);

	}

}
