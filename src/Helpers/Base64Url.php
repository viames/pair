<?php

declare(strict_types=1);

namespace Pair\Helpers;

/** Convert arbitrary bytes to and from unpadded Base64URL. */
final class Base64Url {

	/** Encode bytes using the URL-safe alphabet. */
	public static function encode(string $bytes): string {

		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

	}

	/** Decode canonical input, throwing InvalidArgumentException for malformed values. */
	public static function decode(string $value): string {

		$bytes = base64_decode(strtr($value, '-_', '+/'), true);

		// The native decoder also accepts whitespace, padding and non-zero unused bits.
		if (false === $bytes or self::encode($bytes) !== $value) {
			throw new \InvalidArgumentException('Expected unpadded Base64URL.');
		}

		return $bytes;

	}

}
