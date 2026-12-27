<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Approximate the space for a new InnoDB secondary key without sampling application rows.
 * @internal
 */
final class IndexSize {

	/** Include the clustered row locator only once, even for an explicitly projected primary key. */
	public static function estimate(array $data, array $fields): ?array {
		$rows = (int)($data['rows'] ?? 0);
		$page = (int)($data['pageSize'] ?? 0);
		$primary = $data['indexes']['PRIMARY']['parts'] ?? [];
		if ('InnoDB' !== $data['engine'] or $rows < 1 or $page < 1 or !$primary) {
			return null;
		}

		// Seven bytes per entry allow for a record header and directory space.
		$width = $full = 7;
		$nullable = 0;
		foreach (array_unique(array_merge($fields, array_column($primary, 0))) as $field) {
			if (!$field or !isset($data['columns'][$field])) {
				return null;
			}
			[$type, $length, $octets, $null, $precision, $scale, $fraction] = array_pad($data['columns'][$field], 7, null);
			$nullable += 'YES' === $null ? 1 : 0;
			$bytes = match ($type) {
				'tinyint', 'year' => 1,
				'smallint', 'enum' => 2,
				'mediumint', 'date' => 3,
				'int', 'float' => 4,
				'bigint', 'double' => 8,
				'time' => 3 + (int)ceil($fraction / 2),
				'timestamp' => 4 + (int)ceil($fraction / 2),
				'datetime' => 5 + (int)ceil($fraction / 2),
				'decimal' => self::digits((int)$precision - (int)$scale) + self::digits((int)$scale),
				'char', 'binary', 'varchar', 'varbinary' => (int)($octets ?? $length),
				default => 0
			};
			if ($bytes < 1) {
				return null;
			}
			// A second scenario prices variable columns at their declared byte capacity.
			if ('varchar' === $type or 'varbinary' === $type) {
				$prefix = $bytes > 255 ? 2 : 1;
				$width += min(16, $bytes) + $prefix;
				$full += $bytes + $prefix;
			} else {
				$width += $bytes;
				$full += $bytes;
			}
		}

		$bitmap = (int)ceil($nullable / 8);
		// Page rounding and 80% fill are planning assumptions, not physical allocation statistics.
		$pages = static fn(int $bytes): int => (int)ceil($rows * ($bytes + $bitmap) / ($page * 0.8)) * $page;
		return ['rows' => $rows, 'estimatedBytes' => $pages($width), 'fullWidthBytes' => $pages($full)];
	}

	/** Price each part of a packed decimal separately, in groups of nine digits. */
	private static function digits(int $digits): int {
		return intdiv($digits, 9) * 4 + (int)ceil(($digits % 9) * 4 / 9);
	}

}
