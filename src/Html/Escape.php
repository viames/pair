<?php

declare(strict_types=1);

namespace Pair\Html;

/** Encode raw values for a specific HTML output context. */
final class Escape {

	/** Escape text or a quoted attribute value, substituting malformed UTF-8. */
	public static function html(string|int|float|bool|\Stringable|null $value): string {

		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

	}

	/** Encode a complete JSON value for a script element. Throws JsonException on encoding errors. */
	public static function json(mixed $value): string {

		// Escape markup even when the data contains a closing script tag.
		return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			| JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

	}

}
