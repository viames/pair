<?php

declare(strict_types=1);

namespace Pair\Http;

/**
 * Interpret the client, CDN and configuration hints used to negotiate origin compression.
 *
 * @internal
 */
final class OutputCompression {

	/**
	 * Checks whether the client accepts gzip while honoring exact tokens, wildcards and HTTP quality values.
	 */
	public static function acceptsGzip(string $acceptEncoding): bool {

		$acceptEncoding = strtolower(trim($acceptEncoding));

		if ('' === $acceptEncoding) {
			return false;
		}

		$wildcardAccepted = false;

		foreach (explode(',', $acceptEncoding) as $rawEncoding) {
			$parts = array_map('trim', explode(';', $rawEncoding));
			$encoding = array_shift($parts);

			if ('' === $encoding) {
				continue;
			}

			$quality = self::encodingQuality($parts);

			if ('gzip' === $encoding) {
				return $quality > 0.0;
			}

			if ('*' === $encoding) {
				$wildcardAccepted = $quality > 0.0;
			}
		}

		return $wildcardAccepted;

	}

	/**
	 * Reads the `q` parameter from an Accept-Encoding token and returns a normalized quality value.
	 *
	 * @param	string[]	$parameters	Accept-Encoding token parameters without the encoding name.
	 */
	private static function encodingQuality(array $parameters): float {

		$quality = 1.0;

		foreach ($parameters as $parameter) {
			[$name, $value] = array_pad(explode('=', $parameter, 2), 2, '');

			if ('q' !== strtolower(trim($name))) {
				continue;
			}

			$value = trim($value);
			$quality = is_numeric($value) ? max(0.0, min(1.0, (float)$value)) : 0.0;
		}

		return $quality;

	}

	/**
	 * Returns the configured origin gzip mode for Pair.
	 */
	public static function mode(mixed $value): string {

		if (is_bool($value)) {
			return $value ? 'on' : 'off';
		}

		$value = strtolower(trim((string)$value));

		if (in_array($value, ['1', 'true', 'on', 'yes'], true)) {
			return 'on';
		}

		if (in_array($value, ['0', 'false', 'off', 'no'], true)) {
			return 'off';
		}

		return 'auto';

	}

	/**
	 * Detects requests that are already candidates for compression at the CDN edge in front of the origin.
	 */
	public static function atEdge(array $server): bool {

		if (!empty($server['HTTP_CF_RAY']) || !empty($server['HTTP_CF_VISITOR'])) {
			return true;
		}

		$cdnLoop = strtolower((string)($server['HTTP_CDN_LOOP'] ?? ''));

		return '' !== $cdnLoop && str_contains($cdnLoop, 'cloudflare');

	}

}
