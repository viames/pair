<?php

namespace Pair\Html;

/**
 * Build a form control from an ActiveRecord binding and its database column.
 *
 * @internal
 */
final class RecordForm {

	/** Explicit record casts take precedence over the underlying SQL type. */
	public static function control(Form $form, string $property, ?string $type, ?\stdClass $column, bool $optional): FormControl {

		switch ($type) {
			case 'bool':
				return $form->checkbox($property);

			case 'DateTime':
				return 'date' == $column->type ? $form->date($property) : $form->datetime($property);

			case 'float':
				return $form->number($property)->step(0.01);

			case 'int':
				return $form->number($property);

			case 'json':
				return $form->textarea($property);
		}

		if ('csv' == $type or in_array($column->type, ['enum', 'set'])) {
			// ENUM and SET store the literal values, not their positions.
			$values = $column->length ?? [];
			$control = $form->select($property)->options(array_combine($values, $values));
			if ($optional) {
				$control->empty();
			}
			if ('csv' == $type or 'set' == $column->type) {
				$control->multiple()->arrayName();
			}

			return $control;
		}

		if (in_array($column->type, ['tinytext', 'text', 'mediumtext', 'longtext'])) {
			return $form->textarea($property);
		}

		$control = $form->text($property);
		if (isset($column->length[0])) {
			$control->maxLength($column->length[0]);
		}

		return $control;

	}

}
