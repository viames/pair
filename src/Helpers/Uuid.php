<?php

declare(strict_types=1);

namespace Pair\Helpers;

/** Generate identifiers without requiring a database connection. */
final class Uuid {

	/** Return a random version 4 UUID in lowercase, hyphenated form. */
	public static function v4(): string {

		$bytes = random_bytes(16);
		// Set the version and variant bits, preserving the other random bits.
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

	}

}
