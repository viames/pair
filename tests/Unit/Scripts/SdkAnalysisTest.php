<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Scripts;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;

/** A partially installed SDK set must not be hidden by the PHPStan fallback files. */
final class SdkAnalysisTest extends TestCase {

	/** Simulate one package becoming available without including any provider code. */
	public function testPrecedence(): void {

		$directory = sys_get_temp_dir() . '/pair-sdk-' . bin2hex(random_bytes(6));
		mkdir($directory);
		$file = $directory . DIRECTORY_SEPARATOR . 'Event.php';
		touch($file);
		$loader = new ClassLoader($directory);
		$loader->register(true);

		try {
			// A negative lookup must not poison the loader before a new PSR-4 mapping.
			$before = $this->signatures();
			$loader->addPsr4('Stripe\\', $directory);
			$this->assertSame($file, $loader->findFile(\Stripe\Event::class));
			$expected = array_values(array_diff($before, ['stripe.stub']));
			$this->assertSame($expected, $this->signatures());
		} finally {
			$loader->unregister();
			unlink($file);
			rmdir($directory);
		}

		$this->assertSame($before, $this->signatures());

	}

	/** Read configuration in its own scope, just as PHPStan does. */
	private function signatures(): array {

		$config = require dirname(__DIR__, 3) . '/tools/phpstan/sdk.php';
		return array_map('basename', $config['parameters']['scanFiles']);

	}

}
