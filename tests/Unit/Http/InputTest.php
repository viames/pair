<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Http;

use Pair\Http\Input;
use Pair\Tests\Support\TestCase;

/**
 * Covers the immutable v4 request input object.
 */
class InputTest extends TestCase {

	/** Skip server metadata and non-scalars, preserving duplicate precedence and zero values. */
	public function testHeaderSnapshot(): void {

		$_SERVER = [
			0 => 'ignored', 'SERVER_NAME' => 'ignored', 'HTTP_X_SKIP' => [],
			'HTTP_CONTENT_TYPE' => 'text/plain', 'CONTENT_TYPE' => 'application/json',
			'CONTENT_LENGTH' => 33, 'HTTP_CONTENT_LENGTH' => 0, 'HTTP_X_ENABLED' => true,
			'HTTP_X_REQUEST_ID' => 'first', 'HTTP_X_MISSING' => null
		];
		$_POST = [];
		$input = Input::fromGlobals('{"ok":true}');
		$_SERVER['HTTP_X_REQUEST_ID'] = 'second';
		$this->assertSame([
			'content-type' => 'application/json', 'content-length' => '0',
			'x-enabled' => '1', 'x-request-id' => 'first'
		], $input->headers());
		$this->assertSame(['ok' => true], $input->body());

	}

	/** Numeric fields keep their keys and the body still takes precedence. */
	public function testNumericKeys(): void {

		$_GET = [9 => 'query', 3 => 'kept'];
		$_POST = [9 => 'body'];
		$input = Input::fromGlobals();
		$this->assertSame([9 => 'body', 3 => 'kept'], $input->all());
		$this->assertSame('body', $input->value('9'));
		$this->assertSame([3 => 'kept'], $input->only(['3']));
		$this->assertFalse($input->has('0'));

	}

	/** CLI bootstrap can remove the superglobals assumed by the analyser. */
	public function testMissingGlobals(): void {

		$result = $this->runPhpSnippet(<<<'PHP'
unset($_SERVER, $_GET, $_POST);
$input = \Pair\Http\Input::fromGlobals();
$request = new \Pair\Api\Request();
echo json_encode([$input->method(), $input->all(), $request->query(), $request->all(), $request->header('Authorization')]);
PHP);
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame('', $result['stderr']);
		$this->assertSame(['GET', [], [], [], null], json_decode($result['stdout'], true));

	}

	/**
	 * Verify merged values prefer body input and preserve typed accessors.
	 */
	public function testInputMergesBodyOverQueryAndCastsValues(): void {

		$input = new Input(
			'post',
			['status' => 'draft', 'page' => '2'],
			['status' => 'published', 'featured' => 'true', 'tags' => ['one', 'two']],
			['content-type' => 'application/json']
		);

		$this->assertSame('POST', $input->method());
		$this->assertSame('published', $input->string('status'));
		$this->assertSame(2, $input->int('page'));
		$this->assertTrue($input->bool('featured'));
		$this->assertSame(['one', 'two'], $input->array('tags'));
		$this->assertSame('application/json', $input->header('Content-Type'));

	}

	/**
	 * Verify scalar input accessors fall back instead of casting composite values.
	 */
	public function testScalarAccessorsFallBackForCompositeValues(): void {

		$input = new Input(
			'GET',
			[
				'status' => ['published'],
				'payload' => new \stdClass(),
				'title' => new StringableInputLabel('Published'),
				'page' => ['2'],
				'featured' => ['true'],
				'enabled' => new \stdClass(),
			]
		);

		$this->assertSame('fallback', $input->string('status', 'fallback'));
		$this->assertSame('fallback', $input->string('payload', 'fallback'));
		$this->assertSame('Published', $input->string('title', 'fallback'));
		$this->assertSame(9, $input->int('page', 9));
		$this->assertFalse($input->bool('featured', false));
		$this->assertTrue($input->bool('enabled', true));

	}

	/** Neither a media type suffix nor a parameter may masquerade as the JSON type. */
	public function testJsonMediaType(): void {

		$_POST = [];
		$body = '{"id":7}';
		foreach (['application/jsonp', 'text/plain; note="application/json"', 'application/json; broken', 'application/json; x="unfinished\\'] as $type) {
			$_SERVER['CONTENT_TYPE'] = $type;
			$this->assertSame([], Input::fromGlobals($body)->body(), $type);
		}

		$_SERVER['CONTENT_TYPE'] = 'Application/JSON; charset=UTF-8';
		$this->assertSame(['id' => 7], Input::fromGlobals($body)->body());

	}

	/**
	 * Verify fromGlobals parses JSON bodies only when the request advertises JSON input.
	 */
	public function testFromGlobalsParsesJsonBody(): void {

		$_SERVER['REQUEST_METHOD'] = 'PATCH';
		$_SERVER['CONTENT_TYPE'] = 'application/json';
		$_GET = ['page' => '4'];

		$input = Input::fromGlobals('{"name":"Alice","active":"1"}');

		$this->assertSame('PATCH', $input->method());
		$this->assertSame('Alice', $input->string('name'));
		$this->assertTrue($input->bool('active'));
		$this->assertSame(4, $input->int('page'));

	}

	/**
	 * Verify has() and only() keep falsy values that are still explicitly present in the merged input.
	 */
	public function testHasAndOnlyTreatFalsyValuesAsPresent(): void {

		$input = new Input(
			'POST',
			['page' => '0'],
			['featured' => false, 'title' => '', 'missing' => null]
		);

		$this->assertTrue($input->has('page'));
		$this->assertTrue($input->has('featured'));
		$this->assertTrue($input->has('title'));
		$this->assertFalse($input->has('missing'));
		$this->assertSame([
			'page' => '0',
			'featured' => false,
			'title' => '',
		], $input->only(['page', 'featured', 'title', 'missing']));

	}

	/**
	 * Verify fromGlobals() preserves form POST data and falls back to an empty body for invalid JSON.
	 */
	public function testFromGlobalsPreservesPostBodyAndIgnoresInvalidJson(): void {

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['CONTENT_TYPE'] = 'application/json';
		$_POST = ['name' => 'Form value'];

		$formInput = Input::fromGlobals('{"name":"Json value"}');

		$this->assertSame('Form value', $formInput->string('name'));

		$_POST = [];

		$invalidJsonInput = Input::fromGlobals('{"name":');

		$this->assertSame([], $invalidJsonInput->body());
		$this->assertSame([], $invalidJsonInput->all());

	}

}

/**
 * Test stringable object support in the Input string accessor.
 */
final class StringableInputLabel {

	/**
	 * Store the label returned by __toString().
	 */
	public function __construct(private readonly string $label) {

	}

	/**
	 * Return the test label as a string.
	 */
	public function __toString(): string {

		return $this->label;

	}

}
