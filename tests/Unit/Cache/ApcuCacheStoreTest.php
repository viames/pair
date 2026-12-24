<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Cache;

use Pair\Tests\Support\TestCase;

/** Exercise the optional extension without touching the machine's shared cache. */
final class ApcuCacheStoreTest extends TestCase {

	/** A partially disabled extension cannot back a functioning store. */
	public function testPartialApcu(): void {

		$source = <<<'PHP'
require 'vendor/autoload.php';
function apcu_enabled(): bool { return true; }
function apcu_fetch(string $key): mixed { return false; }
function apcu_exists(string $key): bool { return false; }
function apcu_store(string $key, mixed $value): bool { return true; }
echo (int)\Pair\Cache\ApcuCacheStore::isAvailable();
try {
	new \Pair\Cache\ApcuCacheStore();
	echo ' accepted';
} catch (\RuntimeException) {
	echo ' unavailable';
}
PHP;
		$process = proc_open([PHP_BINARY, '-n', '-d', 'disable_functions=apcu_enabled,apcu_fetch,apcu_store,apcu_exists,apcu_delete', '-r', $source], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
		$this->assertIsResource($process);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$this->assertSame(0, proc_close($process), $error);
		$this->assertSame('0 unavailable', $output);

	}

}
