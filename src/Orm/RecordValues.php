<?php

namespace Pair\Orm;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;

/**
 * Convert bound record values at the PHP and SQL boundaries.
 *
 * @internal
 */
final class RecordValues {

	/** Convert a value on both hydration and explicit assignment. */
	public static function cast(ActiveRecord $record, string $name, mixed $value): mixed {

		$type = $record->getPropertyType($name);

		// Null CSV fields become empty lists. Empty strings can still represent SQL null.
		if (is_null($value)) {
			return 'csv' == $type ? [] : null;
		}

		if ('' === $value and $record::isNullable((string)$record::getMappedField($name))) {
			return null;
		}

		switch ($type) {
			case 'bool':
				return (bool)$value;
			case 'float':
				return (float)$value;
			case 'int':
				return (int)$value;
			case 'json':
				return is_string($value) && json_validate($value) ? json_decode($value) : $value;
			case 'DateTime':
				return self::dateTime($value);
			case 'csv':
				if (is_string($value)) {
					return '' == $value ? [] : explode(',', $value);
				}

				return (array)$value;
			default:
				return $value;
		}

	}

	/**
	 * Normalize timestamps, date strings and mutable DateTime values in the application time zone.
	 */
	private static function dateTime(mixed $value): ?\DateTime {

		$zone = Application::getTimeZone();

		if (Env::get('UTC_DATE') and (is_int($value) or (is_string($value) and ctype_digit($value)))) {
			return (new \DateTime('@' . (int)$value))->setTimezone($zone);
		}

		if (is_string($value)) {
			if (in_array($value, ['0000-00-00 00:00:00', '0000-00-00', ''])) {
				return null;
			}

			return new \DateTime($value, $zone);
		}

		// Existing setters expose the original mutable instance with the new time zone.
		if ($value instanceof \DateTime) {
			$value->setTimezone($zone);
			return $value;
		}

		return null;

	}

	/**
	 * Convert a bound property for insert or update using the concrete model's getters.
	 * Resolve column metadata lazily, only for a missing non-nullable date.
	 *
	 * @param	\Closure(string): ?\stdClass	$columnType	Column lookup in model scope.
	 */
	public static function forDatabase(ActiveRecord $record, string $property, \Closure $columnType): mixed {

		$field = (string)$record::getMappedField($property);
		if (is_null($record->__get($property)) and $record::isNullable($field)) {
			return null;
		}

		switch ($record->getPropertyType($property)) {

			case 'int':
			case 'bool':
				return (int)$record->__get($property);

			case 'DateTime':
				if (is_a($record->__get($property), 'DateTime')) {
					$dt = clone $record->__get($property);
					$dt->setTimezone(Application::getTimeZone());
					return $dt->format('Y-m-d H:i:s');
				}

				if ($record::isNullable($field)) {
					return null;
				}

				return 'date' == $columnType($field)->type ? '0000-00-00' : '0000-00-00 00:00:00';

			case 'csv':
				$values = array_filter((array)$record->__get($property), static fn($value) => '' !== (string)$value);
				return implode(',', $values);

			case 'float':
				if (is_null($record->__get($property))) {
					throw new PairException(
						'Non-nullable float property “' . $property . '” is null for class ' . $record::class .
						' (column “' . $field . '” in table “' . $record::TABLE_NAME . '”). Initialize it before store().',
						ErrorCodes::ERROR_INVALID_DATA
					);
				}

				// Float-to-string conversion is locale-independent on supported PHP versions.
				return (string)$record->__get($property);

			case 'json':
				return json_encode($record->__get($property));

			default:
				return $record->__get($property);
		}

	}

}
