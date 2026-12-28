<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\Router;
use Pair\Tests\Support\TestCase;

/**
 * Covers focused Router behavior that is easy to regress while preserving legacy routing contracts.
 */
class RouterTest extends TestCase {

	/** Match literal path segments without partial names, URL decoding or route syntax. */
	public function testPrefix(): void {
		$this->assertTrue(Router::matchesPrefix('reports', 'reports'));
		$this->assertTrue(Router::matchesPrefix('/reports/2026/may', '/reports'));
		$this->assertTrue(Router::matchesPrefix('news.v2/', 'news.v2'));
		$this->assertFalse(Router::matchesPrefix('/reports-old', '/reports'));
		$this->assertFalse(Router::matchesPrefix('/reports%2Fmay', '/reports'));
		$this->assertFalse(Router::matchesPrefix('News/May', 'news'));
		$this->assertFalse(Router::matchesPrefix('/reports', ''));
		$this->assertFalse(Router::matchesPrefix('newsXv2/1', 'news.v2'));
	}

	/**
	 * Ensure the static parameter helpers are safe before the singleton is initialized.
	 */
	public function testStaticHelpersAreSafeBeforeRouterInitialization(): void {

		$result = $this->runPhpSnippet(<<<'PHP'
$value = \Pair\Core\Router::get(0);
\Pair\Core\Router::exceedingPaginationFallback();
print json_encode(['value' => $value, 'done' => true]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame(['value' => null, 'done' => true], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify parsed CGI parameters are decoded once and generated URLs encode path and query values safely.
	 */
	public function testQueryParsingAndGeneratedUrlEncodingAreSafe(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
$url = '/catalog/list/red%20shoes/%22%20onmouseover%3D%22alert(1)?token=abc%3D123&term=one+two&filter%5Bcolor%5D=dark+blue';
$property = new \ReflectionProperty($router, 'url');
$property->setValue($router, $url);
$router->parseRoutes();

print json_encode([
	'module' => $router->module,
	'action' => $router->action,
	'firstParam' => $router->getParam(0),
	'unsafeParam' => $router->getParam(1),
	'token' => $router->getParam('token'),
	'term' => $router->getParam('term'),
	'filter' => $router->getParam('filter'),
	'url' => $router->getUrl(),
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'module' => 'catalog',
			'action' => 'list',
			'firstParam' => 'red shoes',
			'unsafeParam' => '" onmouseover="alert(1)',
			'token' => 'abc=123',
			'term' => 'one two',
			'filter' => ['color' => 'dark blue'],
			'url' => 'catalog/list/red%20shoes/%22%20onmouseover%3D%22alert%281%29?token=abc%3D123&term=one%20two&filter%5Bcolor%5D=dark%20blue',
		], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify legacy raw and ajax URL prefixes set flags and are not treated as module names.
	 */
	public function testRouteModePrefixesAreParsedBeforeStandardRoutes(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
$property = new \ReflectionProperty($router, 'url');
$property->setValue($router, '/raw//ajax///report/download/noLog');
$router->parseRoutes();

print json_encode([
	'module' => $router->module,
	'action' => $router->action,
	'raw' => $router->raw,
	'ajax' => $router->ajax,
	'sendLog' => $router->sendLog(),
	'url' => $router->getUrl(),
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'module' => 'report',
			'action' => 'download',
			'raw' => true,
			'ajax' => true,
			'sendLog' => false,
			'url' => 'report/download',
		], $this->decodeJson($result['stdout']));

	}

	/** Decode the action and each remaining parameter once, keeping the empty action separator. */
	public function testActionParameters(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
(new \ReflectionProperty($router, 'url'))->setValue($router, '/catalog//page-3/%252F/noLog/0');
$router->parseRoutes();
echo json_encode([$router->getAction(), $router->getPage(), $router->sendLog(), $router->getParam(0), $router->getParam(1)]);
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame(['', 3, false, '%2F', '0'], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify repeated path separators cannot produce an empty module while query values remain unchanged.
	 */
	public function testRepeatedPathSeparatorsAreNormalizedBeforeRouteParsing(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
$property = new \ReflectionProperty($router, 'url');
$property->setValue($router, '//catalog///list?return=https%3A%2F%2Fexample.test%2Fcallback');
$router->parseRoutes();

print json_encode([
	'module' => $router->module,
	'action' => $router->action,
	'return' => $router->getParam('return'),
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'module' => 'catalog',
			'action' => 'list',
			'return' => 'https://example.test/callback',
		], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify the legacy empty action separator remains available for ordering and pagination modifiers.
	 */
	public function testDefaultActionModifiersPreserveEmptyActionSeparator(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
$property = new \ReflectionProperty($router, 'url');
$property->setValue($router, '/invoices//legacy-value/order-5/page-3');
$router->parseRoutes();

print json_encode([
	'module' => $router->module,
	'action' => $router->action,
	'firstParam' => $router->getParam(0),
	'order' => $router->order,
	'page' => $router->page,
	'url' => $router->getUrl(),
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'module' => 'invoices',
			'action' => '',
			'firstParam' => 'legacy-value',
			'order' => 5,
			'page' => 3,
			'url' => 'invoices//legacy-value/order-5/page-3',
		], $this->decodeJson($result['stdout']));

	}

	/** A route may enable raw mode and must preserve a raw URL prefix. */
	public function testRouteRawFlag(): void {

		foreach (['/export' => true, '/preview' => false, '/raw/preview' => true] as $path => $expected) {
			$result = $this->runRouterSnippet(<<<PHP
require 'tests/Fixtures/Core/HttpSapi.php';
\$_SERVER['REQUEST_URI'] = '$path';
\$router = \Pair\Core\Router::getInstance();
(new \ReflectionMethod(\$router, 'parseRouteModePrefixes'))->invoke(\$router);
\$matched = (new \ReflectionMethod(\$router, 'parseCustomRoutes'))->invoke(
	\$router, [], 'tests/Fixtures/Core/HttpRoutes.php'
);
print json_encode([\$matched, \$router->raw]);
PHP);
			$this->assertSame(0, $result['exitCode'], $result['stderr']);
			$this->assertSame([true, $expected], $this->decodeJson($result['stdout']), $path);
		}

	}

	/** A common string prefix is not a complete module segment. */
	public function testModuleBoundary(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
require 'tests/Fixtures/Core/HttpSapi.php';
$_SERVER['REQUEST_URI'] = '/report/reports/0/42';
$router = \Pair\Core\Router::getInstance();
$router->setModule('report');
$params = (new \ReflectionMethod($router, 'getParameters'))->invoke($router);
$matched = (new \ReflectionMethod($router, 'parseCustomRoutes'))->invoke(
	$router, $params, 'tests/Fixtures/Core/HttpRoutes.php', true
);
print json_encode([$matched, $router->getParam('id')]);
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([true, '42'], $this->decodeJson($result['stdout']));

	}

	/** Routes after the first match still need the module prefix for later lookups. */
	public function testModuleLookup(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
require 'tests/Fixtures/Core/HttpSapi.php';
$_SERVER['REQUEST_URI'] = '/reports/export';
$router = \Pair\Core\Router::getInstance();
$router->setModule('reports');
(new \ReflectionMethod($router, 'parseCustomRoutes'))->invoke(
	$router, ['reports', 'export'], 'tests/Fixtures/Core/HttpRoutes.php', true
);
print json_encode([
	$router->getAction(),
	$router->getModuleActionFromCustomUrl('/reports/preview')?->action,
	$router->getModuleActionFromCustomUrl('/preview')?->action,
	$router->getModuleActionFromCustomUrl('/reports/0/7')?->action
]);
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame(['download', 'show', null, 'show'], $this->decodeJson($result['stdout']));

	}

	/** An exception while importing routes must not discard prior registrations. */
	public function testFailedImport(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
\Pair\Core\Router::addRoute('/first', 'kept');
$path = tempnam(TEMP_PATH, 'routes-');
try {
	file_put_contents($path, '<?php \Pair\Core\Router::addRoute("/partial", "lost"); throw new \RuntimeException("fixture");');
	(new \ReflectionMethod($router, 'parseCustomRoutes'))->invoke($router, [], $path);
} catch (\RuntimeException $error) {
	print json_encode([
		$error->getMessage(),
		$router->getModuleActionFromCustomUrl('/first')?->action,
		$router->getModuleActionFromCustomUrl('/partial')?->action
	]);
} finally {
	unlink($path);
}
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame(['fixture', 'kept', null], $this->decodeJson($result['stdout']));

	}

	/** A literal zero occupies a real path position before a named placeholder. */
	public function testZeroSegment(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
require 'tests/Fixtures/Core/HttpSapi.php';
$_SERVER['REQUEST_URI'] = '/reports/0/42';
$router = \Pair\Core\Router::getInstance();
$params = (new \ReflectionMethod($router, 'getParameters'))->invoke($router);
$matched = (new \ReflectionMethod($router, 'parseCustomRoutes'))->invoke(
	$router, $params, 'tests/Fixtures/Core/HttpRoutes.php'
);
print json_encode([$matched, $router->getParam('id'), $router->vars]);
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([true, '42', ['id' => '42']], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify literal custom-route segments are escaped while placeholders still support regex constraints.
	 */
	public function testCustomRouteMatchingEscapesLiteralSegments(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();

print json_encode([
	'literalMatch' => $router->routePathMatchesUrl('/feed.xml', '/feed.xml'),
	'literalMismatch' => $router->routePathMatchesUrl('/feed.xml', '/feedXxml'),
	'prefixedRegexMatch' => $router->routePathMatchesUrl('/posts/:id(\d+)', '/ajax/posts/42'),
	'alternationRegexMatch' => $router->routePathMatchesUrl('/posts/:state(draft|published)', '/posts/draft'),
	'regexMismatch' => $router->routePathMatchesUrl('/posts/:id(\d+)', '/posts/abc'),
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'literalMatch' => true,
			'literalMismatch' => false,
			'prefixedRegexMatch' => true,
			'alternationRegexMatch' => true,
			'regexMismatch' => false,
		], $this->decodeJson($result['stdout']));

	}

	/**
	 * Verify custom route lookup memoizes repeated checks and clears stale misses when routes change.
	 */
	public function testCustomRouteLookupCacheClearsWhenRouteIsAdded(): void {

		$result = $this->runRouterSnippet(<<<'PHP'
$router = \Pair\Core\Router::getInstance();
$cache = new \ReflectionProperty($router, 'customRouteMatches');

$miss = $router->getModuleActionFromCustomUrl('/cached');
$cacheAfterMiss = count($cache->getValue($router));

\Pair\Core\Router::addRoute('/cached', 'default', 'dashboard');
$cacheAfterAdd = count($cache->getValue($router));

$match = $router->getModuleActionFromCustomUrl('/cached');

print json_encode([
	'miss' => $miss,
	'cacheAfterMiss' => $cacheAfterMiss,
	'cacheAfterAdd' => $cacheAfterAdd,
	'module' => $match?->module,
	'action' => $match?->action,
]);
PHP);

		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame([
			'miss' => null,
			'cacheAfterMiss' => 1,
			'cacheAfterAdd' => 0,
			'module' => 'dashboard',
			'action' => 'default',
		], $this->decodeJson($result['stdout']));

	}

	/**
	 * Run a Router-focused PHP snippet with the minimal constants required by the singleton constructor.
	 *
	 * @param	string	$body	PHP statements to execute after Router constants are prepared.
	 * @return	array{stdout: string, stderr: string, exitCode: int}
	 */
	private function runRouterSnippet(string $body): array {

		return $this->runPhpSnippet(<<<PHP
if (!defined('URL_PATH')) {
	define('URL_PATH', null);
}

\$_SERVER['REQUEST_METHOD'] = 'GET';
\$_SERVER['REQUEST_URI'] = '/';

$body
PHP);

	}

	/**
	 * Decode a JSON string into an associative array for assertions.
	 *
	 * @return	array<string, mixed>
	 */
	private function decodeJson(string $json): array {

		$decoded = json_decode($json, true);

		$this->assertIsArray($decoded, $json);

		return $decoded;

	}

}
