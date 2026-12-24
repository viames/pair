<?php

namespace Pair\Orm;

use Pair\Exceptions\PairException;

/**
 * Translate model properties to bound list and count conditions.
 * Keep the legacy validation and diagnostic conventions of each operation.
 *
 * @internal
 */
final readonly class RecordFilters {

	/**
	 * @param	class-string<ActiveRecord>	$class	Concrete model selected by late static binding.
	 * @param	array<string, string>		$binds	Model properties mapped to columns.
	 */
	public function __construct(private Database $db, private string $class, private array $binds) {}

	/**
	 * Apply equality and null predicates and return the suffix for the caller's debug log.
	 * countAllObjects() historically ignores a non-array argument.
	 */
	public function apply(Query $query, mixed $filters, bool $count = false): string {

		if (!is_array($filters)) {
			return '';
		}

		$conditions = [];
		foreach ($filters as $property => $value) {

			if (!$this->isMapped($property)) {
				$message = $this->invalidProperty($count ? 'countAllObjects' : 'getAllObjects', $property);
				if (!$count) {
					throw new PairException($message);
				}

				trigger_error($message);
				continue;
			}

			$field = $this->binds[$property];
			if (is_null($value)) {
				$query->whereNull($field);
				$conditions[] = '`' . $field . '` IS NULL';
				continue;
			}

			// Only the list path converts booleans and logs integer values without quotes.
			if (!$count and is_bool($value)) {
				$value = (int)$value;
			}

			$query->where($field, $value);
			$conditions[] = '`' . $field . '` = ' . (!$count && is_int($value) ? $value : $this->db->quote($value));

		}

		if (!$conditions) {
			return '';
		}

		return ($count ? ' under condition ' : ' under condition WHERE ') . implode(' AND ', $conditions);

	}

	/** Accept both a property list and an associative map of directions. */
	public function orderBy(Query $query, array $orderBy): void {

		foreach ($orderBy as $property => $direction) {

			if (is_int($property)) {
				$property = $direction;
				$direction = 'ASC';
			}

			if (!$this->isMapped($property)) {
				trigger_error($this->invalidProperty('getAllObjects', $property));
				continue;
			}

			if (!$direction or !in_array(strtolower($direction), ['asc', 'desc'])) {
				$direction = 'ASC';
			}

			$query->orderBy($this->binds[$property], $direction);

		}

	}

	/** Only an explicitly mapped property can become a column name. */
	private function isMapped(mixed $property): bool {

		return is_string($property) && '' !== $property && array_key_exists($property, $this->binds);

	}

	/** Keep the diagnostic attached to the original model and method. */
	private function invalidProperty(string $method, mixed $property): string {

		return 'In method ' . $this->class . '::' . $method . '() unexistent property “' . $property . '” can’t be used as filter';

	}

}
