<?php

declare(strict_types=1);

namespace Pair\Http;

/**
 * Immutable request input object for Pair v4 controllers.
 */
final readonly class Input {

	/**
	 * HTTP method in uppercase.
	 */
	private string $method;

	/**
	 * Query-string parameters.
	 *
	 * @var	array<array-key, mixed>
	 */
	private array $query;

	/**
	 * Body parameters from form or JSON input.
	 *
	 * @var	array<array-key, mixed>
	 */
	private array $body;

	/**
	 * Request headers normalized to lowercase keys.
	 *
	 * @var	array<string, string>
	 */
	private array $headers;

	/**
	 * Build an immutable input object.
	 *
	 * @param	array<array-key, mixed>	$query	Query-string parameters.
	 * @param	array<array-key, mixed>	$body	Body parameters.
	 * @param	array<string, string>	$headers	Normalized request headers.
	 */
	public function __construct(string $method = 'GET', array $query = [], array $body = [], array $headers = []) {

		$this->method = \strtoupper($method);
		$this->query = $query;
		$this->body = $body;
		$this->headers = $headers;

	}

	/**
	 * Build the input object from PHP superglobals.
	 */
	public static function fromGlobals(?string $rawBody = null): self {

		$headers = self::extractHeaders($_SERVER ?? []);
		$body = $_POST ?? [];

		if (!\count($body) and self::isJsonRequest($headers)) {

			if (\is_null($rawBody)) {
				$rawBody = \file_get_contents('php://input') ?: '';
			}

			$body = self::parseJsonBody($rawBody);

		}

		return new self(
			(string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
			$_GET ?? [],
			$body,
			$headers
		);

	}

	/**
	 * Return the request method.
	 */
	public function method(): string {

		return $this->method;

	}

	/**
	 * Return a header value by case-insensitive name.
	 */
	public function header(string $name, ?string $default = null): ?string {

		$headerName = strtolower($name);

		return $this->headers[$headerName] ?? $default;

	}

	/**
	 * Return all normalized headers.
	 *
	 * @return	array<string, string>
	 */
	public function headers(): array {

		return $this->headers;

	}

	/**
	 * Return a single query parameter or the full query array.
	 */
	public function query(?string $key = null, mixed $default = null): mixed {

		if (is_null($key)) {
			return $this->query;
		}

		return $this->query[$key] ?? $default;

	}

	/**
	 * Return a single body parameter or the full body array.
	 */
	public function body(?string $key = null, mixed $default = null): mixed {

		if (is_null($key)) {
			return $this->body;
		}

		return $this->body[$key] ?? $default;

	}

	/**
	 * Return a merged view of query and body data with body values taking precedence.
	 *
	 * @return	array<array-key, mixed>
	 */
	public function all(): array {

		// A numeric field name must retain its key when merging form or JSON data.
		return array_replace($this->query, $this->body);

	}

	/**
	 * Return a merged input value by key.
	 */
	public function value(?string $key = null, mixed $default = null): mixed {

		if (is_null($key)) {
			return $this->all();
		}

		$data = $this->all();

		return $data[$key] ?? $default;

	}

	/**
	 * Return whether the merged input contains a non-null key.
	 */
	public function has(string $key): bool {

		return !is_null($this->value($key));

	}

	/**
	 * Return only the requested merged keys.
	 *
	 * @param	string[]	$keys	List of keys to extract.
	 * @return	array<array-key, mixed>
	 */
	public function only(array $keys): array {

		$data = [];

		foreach ($keys as $key) {
			if ($this->has($key)) {
				$data[$key] = $this->value($key);
			}
		}

		return $data;

	}

	/**
	 * Read a merged input value as string.
	 */
	public function string(string $key, ?string $default = null): ?string {

		$value = $this->value($key);

		if (is_null($value)) {
			return $default;
		}

		// Composite values cannot be represented as a scalar input string without ambiguity.
		if (!is_scalar($value) and !$value instanceof \Stringable) {
			return $default;
		}

		return (string)$value;

	}

	/**
	 * Read a merged input value as integer.
	 */
	public function int(string $key, ?int $default = null): ?int {

		$value = $this->value($key);

		if (is_null($value) or $value === '') {
			return $default;
		}

		// Composite values cannot be represented as a scalar input integer without ambiguity.
		if (!is_scalar($value)) {
			return $default;
		}

		return (int)$value;

	}

	/**
	 * Read a merged input value as boolean.
	 */
	public function bool(string $key, ?bool $default = null): ?bool {

		$value = $this->value($key);

		if (is_null($value) or $value === '') {
			return $default;
		}

		if (is_bool($value)) {
			return $value;
		}

		// Composite values cannot be represented as a scalar input boolean without ambiguity.
		if (!is_scalar($value) and !$value instanceof \Stringable) {
			return $default;
		}

		$normalized = strtolower(trim((string)$value));

		if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
			return true;
		}

		if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
			return false;
		}

		return $default;

	}

	/**
	 * Read a merged input value as array.
	 *
	 * @return	array<mixed>
	 */
	public function array(string $key, array $default = []): array {

		$value = $this->value($key);

		if (is_null($value)) {
			return $default;
		}

		return is_array($value) ? $value : [$value];

	}

	/**
	 * Detect whether the request body should be parsed as JSON.
	 *
	 * @param	array<string, string>	$headers	Normalized request headers.
	 */
	private static function isJsonRequest(array $headers): bool {

		if (!isset($headers['content-type'])) {
			return false;
		}

		try {
			return 'application/json' === MediaType::parse($headers['content-type'])[0];
		} catch (\InvalidArgumentException) {
			return false;
		}

	}

	/**
	 * Extract HTTP headers from the PHP server array.
	 *
	 * @param	array<array-key, mixed>	$server	Raw PHP server array.
	 * @return	array<string, string>
	 */
	private static function extractHeaders(array $server): array {

		$headers = [];

		// Most server entries are not headers. Keep the original iteration order for duplicate names.
		foreach ($server as $key => $value) {
			if (!\is_string($key)) {
				continue;
			}
			if (\str_starts_with($key, 'HTTP_')) {
				if (\is_scalar($value)) {
					$headers[\strtolower(\str_replace('_', '-', \substr($key, 5)))] = (string)$value;
				}
			} else if ('CONTENT_TYPE' === $key and \is_scalar($value)) {
				$headers['content-type'] = (string)$value;
			} else if ('CONTENT_LENGTH' === $key and \is_scalar($value)) {
				$headers['content-length'] = (string)$value;
			}
		}

		return $headers;

	}

	/**
	 * Decode a JSON body into an associative array.
	 *
	 * @return	array<string, mixed>
	 */
	private static function parseJsonBody(string $rawBody): array {

		$trimmed = trim($rawBody);

		if ($trimmed === '') {
			return [];
		}

		$decoded = json_decode($trimmed, true);

		return is_array($decoded) ? $decoded : [];

	}

}
