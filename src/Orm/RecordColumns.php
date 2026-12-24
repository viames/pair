<?php

namespace Pair\Orm;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\Translator;

/**
 * Translate database metadata into conventional record bindings and column descriptions.
 *
 * @internal
 */
final class RecordColumns {

	/**
	 * Derive a property for each column of a model without explicit bindings.
	 *
	 * @param	class-string<ActiveRecord>	$class	Concrete model being mapped.
	 */
	public static function bindings(string $class, array $columns): array {

		$maps = [];

		foreach ($columns as $col) {

			// Convert a snake_case column name to a camelCase property.
			$property = lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '\\'], ' ', $col->Field))));

			// A conventional binding requires a matching declared property.
			if (!property_exists($class, $property)) {
				throw new PairException(
					Translator::do(
						'ACTIVE_RECORD_MISSING_CLASS_PROPERTY',
						[$property, $class, $col->Field],
						false,
						'Missing property “%s” in class %s for DB column “%s”.'
					),
					ErrorCodes::PROPERTY_NOT_FOUND
				);
			}

			$maps[$property] = $col->Field;

		}

		return $maps;

	}

	/** Convert a model property to its expected database column name. */
	public static function columnName(string $property): string {

		return strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $property));

	}

	/** Decode the field type, size and options from a MySQL column description. */
	public static function describe(string $fieldName, ?\stdClass $column): ?\stdClass {

		if (is_null($column)) {
			return null;
		}

		// split the column Type to recognize field type and length
		preg_match('#^([\w]+)(\([^\)]+\))? ?(unsigned)?#i', $column->Type, $matches);

		$field = new \stdClass();

		$field->name = $fieldName;
		$field->type = $matches[1];
		$field->unsigned = isset($matches[3]);
		$field->nullable = 'YES' == $column->Null;
		$field->key = $column->Key;
		$field->default = $column->Default;
		$field->extra = $column->Extra;

		if (isset($matches[2])) {
			if (in_array($field->type, ['enum', 'set'])) {
				$field->length = explode("','", substr($matches[2], 2, -2));
			} else {
				$field->length = explode(",", substr($matches[2], 1, -1));
			}
		} else {
			$field->length = null;
		}

		return $field;

	}

}
