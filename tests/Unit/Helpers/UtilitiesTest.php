<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Core\Router;
use Pair\Helpers\Utilities;
use Pair\Html\UiTheme;
use Pair\Tests\Support\TestCase;

/**
 * Covers diagnostic, CSV and theme-aware HTML helpers.
 */
class UtilitiesTest extends TestCase {

	/** Existing extensionless files and dotfiles keep their complete stem. */
	public function testUniqueStem(): void {

		$folder = TEMP_PATH . 'names-' . bin2hex(random_bytes(6));
		mkdir($folder);
		try {
			foreach (['README', '.settings'] as $name) {
				touch($folder . '/' . $name);
				$next = Utilities::uniqueFilename($name, $folder);
				$this->assertMatchesRegularExpression('/^' . preg_quote($name, '/') . '-[a-f0-9]{6}$/', $next);
			}
			$this->assertSame('free.txt', Utilities::uniqueFilename('free.txt', $folder));
		} finally {
			$this->removeDirectory($folder);
		}

	}

	/** Repeated calls and broken links must never yield a path already in use. */
	public function testUniqueCollision(): void {

		$folder = TEMP_PATH . 'names-' . bin2hex(random_bytes(6));
		mkdir($folder);
		try {
			touch($folder . '/data.tar.gz');
			// Preoccupy the old timestamp-based candidates without relying on a sleep.
			$now = time();
			foreach (range($now, $now + 5) as $second) {
				touch($folder . '/data.tar-' . substr(md5((string)$second), 0, 6) . '.gz');
			}
			$next = Utilities::uniqueFilename('data.tar.gz', $folder . '/');
			$this->assertMatchesRegularExpression('/^data\.tar-[a-f0-9]{6}\.gz$/', $next);
			$this->assertFileDoesNotExist($folder . '/' . $next);
			symlink($folder . '/missing', $folder . '/used.txt');
			$this->assertNotSame('used.txt', Utilities::uniqueFilename('used.txt', $folder));
			$this->assertMatchesRegularExpression('/^[a-f0-9]{10}\.gz$/', Utilities::randomFilename('data.tar.gz', $folder));
		} finally {
			$this->removeDirectory($folder);
		}

	}

	/** Remove links themselves, including broken links, without traversing their targets. */
	public function testDeleteFolderLinks(): void {
		$base = sys_get_temp_dir() . '/pair-links-' . bin2hex(random_bytes(6));
		mkdir($base);
		try {
			mkdir($base . '/tree');
			mkdir($base . '/target');
			file_put_contents($base . '/target/keep', 'untouched');
			symlink($base . '/target', $base . '/tree/live');
			symlink($base . '/missing', $base . '/tree/broken');
			$this->assertTrue(Utilities::deleteFolder($base . '/tree'));
			$this->assertDirectoryDoesNotExist($base . '/tree');
			$this->assertSame('untouched', file_get_contents($base . '/target/keep'));
		} finally {
			$this->removeDirectory($base);
		}
	}

	/**
	 * Reset Router singleton state so the no-data helper does not trigger redirects.
	 */
	protected function setUp(): void {

		parent::setUp();

		if (!defined('URL_PATH')) {
			define('URL_PATH', null);
		}

		if (!defined('BASE_HREF')) {
			define('BASE_HREF', '/');
		}

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI'] = '/helpers/default';
		$_SERVER['SCRIPT_NAME'] = '/public/index.php';
		$_SERVER['HTTP_HOST'] = 'pair.test';

		$router = Router::getInstance();
		$router->module = 'helpers';
		$router->action = 'default';
		$router->vars = [];
		$router->page = 1;
		$router->order = null;

	}

	/** Preserve the Excel dialect, including the legacy backslash escape, under E_ALL. */
	public function testCsvFormat(): void {

		$bom = "\xEF\xBB\xBF";
		$this->assertSame($bom, $this->csv([]));

		$special = 'a;b "c" \\"d';
		$quoted = '"a;b ""c"" \\"d"';
		$this->assertSame(
			$bom . $quoted . ";note;empty\n" . $quoted . ";\"Caffè\nline 2\";\n",
			$this->csv([(object)[$special => $special, 'note' => "Caffè\nline 2", 'empty' => null]])
		);

		$rows = array_fill(0, 1000, (object)['id' => 42, 'status' => 'ok']);
		$this->assertSame($bom . "id;status\n" . str_repeat("42;ok\n", 1000), $this->csv($rows));

	}

	/** Later rows cannot move values under different columns or extend the header. */
	public function testCsvColumns(): void {

		$rows = [
			(object)['client' => 'A', 'amount' => 25],
			(object)['amount' => 50, 'client' => 'B'],
			(object)['other' => 'ignored', 'amount' => 0],
			(object)['client' => 'C']
		];

		$expected = "\xEF\xBB\xBFclient;amount\nA;25\nB;50\n;0\nC;\n";
		$this->assertSame($expected, $this->csv($rows));
		$this->assertSame($expected, $this->csv(array_combine([11, 12, 13, 14], $rows)));

	}

	/** Capture the actual download and fail on warnings or deprecations. */
	private function csv(array $rows): string {

		set_error_handler(static function (int $level, string $message): never {
			throw new \ErrorException($message, 0, $level);
		});
		ob_start();
		try {
			$this->assertTrue(Utilities::exportCsvForExcel($rows, 'fixture.csv'));
			return (string)ob_get_contents();
		} finally {
			ob_end_clean();
			restore_error_handler();
		}

	}

	/** Nulls retain their optional type prefix even in nested diagnostic values. */
	public function testNullText(): void {

		$this->assertSame('NULL:null', Utilities::varToText(null));
		$this->assertSame('null', Utilities::varToText(null, false));
		$this->assertStringContainsString('"key"=NULL:null', Utilities::varToText((object)['key' => null]));
		$this->assertSame('boolean:false', Utilities::varToText(false));

	}

	/** Limit memory in a subprocess so a regression cannot exhaust the whole PHPUnit worker. */
	public function testBoundedBacktrace(): void {

		$result = $this->runPhpSnippet(<<<'PHP'
ini_set('memory_limit', '32M');

// Pass the same large string through several calls without copying it in the fixture.
function traceProbe(string $payload, int $depth): array {
	return $depth > 0 ? traceProbe($payload, $depth - 1) : \Pair\Helpers\Utilities::getDebugBacktrace();
}

$large = traceProbe(str_repeat('x', 8 * 1024 * 1024), 3);
$deep = traceProbe('private argument', 100);
print json_encode([$large, $deep], JSON_THROW_ON_ERROR);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr'] . substr($result['stdout'], 0, 512));
		[$large, $deep] = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
		$this->assertCount(4, $large);
		$this->assertCount(32, $deep);
		foreach (array_merge($large, $deep) as $frame) {
			$this->assertMatchesRegularExpression('/^traceProbe\(\) \| file .+ line \d+$/D', $frame);
		}

	}

	/**
	 * Verify the no-data helper emits native HTML when no UI framework is selected.
	 */
	public function testShowNoDataAlertUsesNativeMarkupByDefault(): void {

		ob_start();
		Utilities::showNoDataAlert('Nothing to show');
		$html = (string)ob_get_clean();

		$this->assertStringContainsString('<div role="alert">', $html);
		$this->assertStringNotContainsString('class="alert alert-primary"', $html);
		$this->assertStringContainsString('Nothing to show', $html);

	}

	/**
	 * Verify Bootstrap alert markup remains available when configured explicitly.
	 */
	public function testShowNoDataAlertUsesBootstrapMarkupWhenConfigured(): void {

		UiTheme::setCurrent('bootstrap');

		ob_start();
		Utilities::showNoDataAlert('Nothing to show');
		$html = (string)ob_get_clean();

		$this->assertStringContainsString('class="alert alert-primary"', $html);
		$this->assertStringContainsString('Nothing to show', $html);

	}

	/**
	 * Verify the no-data helper respects a renderer supplied by an application.
	 */
	public function testCustomAlert(): void {

		UiTheme::registerRenderer(new \Pair\Tests\Fixtures\Html\LazyUiRenderer());
		UiTheme::setCurrent('lazy-fixture');

		ob_start();
		Utilities::showNoDataAlert('Nothing to show');
		$html = (string)ob_get_clean();

		$this->assertStringContainsString('class="lazy-fixture-alert"', $html);
		$this->assertStringContainsString('Nothing to show', $html);

	}

}
