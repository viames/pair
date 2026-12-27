<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Combine observed access paths with table traffic. Keep only counts and validated column sets.
 * @internal
 */
final class IndexAdvice {

	private const EMPTY_WRITES = ['insert' => 0, 'replace' => 0, 'update' => 0, 'delete' => 0, 'affectedRows' => 0];

	private array $reads = [];
	private array $writes = [];
	private array $updates = [];

	/** Count each recognized SELECT once per participating table, including already indexed lookups. */
	public function read(string $table, int $calls): void {
		$this->reads[$table] = ($this->reads[$table] ?? 0) + $calls;
	}

	/** Count simple write targets even when their predicates cannot produce index suggestions. */
	public function write(string $sql, string $schema, array $tables, ?string $only, int $calls, ?int $rows): void {
		if (strlen($sql) > 4096) {
			return;
		}
		$sql = preg_replace('/`(\w+)`/', '$1', trim($sql));
		$sql = preg_replace('/\s*\.\s*/', '.', $sql);
		if (!preg_match('/^(INSERT|REPLACE|UPDATE|DELETE) (?:(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED|IGNORE|QUICK) )*'
			. '(?:INTO |FROM )?(?:(\w+)\.)?(\w+)(?: (.*))?$/iD', $sql, $m)) {
			return;
		}
		$table = $m[3];
		if (('' !== $m[2] and $m[2] !== $schema) or !isset($tables[$table]) or (null !== $only and $only !== $table)) {
			return;
		}
		$verb = strtolower($m[1]);
		$rest = $m[4] ?? '';
		if ('update' === $verb) {
			if (!preg_match('/^(?:(?:AS )?\w+ )?SET (.+)$/iD', $rest, $set)) {
				return;
			}
			// Group assignments by their column set so multi-column updates count just once per key.
			$fields = $this->assignments($set[1], $tables[$table]['columns']);
			$id = implode(',', $fields);
			$this->updates[$table][$id] ??= ['fields' => $fields, 'calls' => 0, 'rows' => 0];
			$this->updates[$table][$id]['calls'] += $calls;
			$this->updates[$table][$id]['rows'] += $rows ?? 0;
		} else if ('delete' === $verb and (!preg_match('/^DELETE (?:(?:LOW_PRIORITY|QUICK|IGNORE) )*FROM /i', $sql)
			or preg_match('/\b(?:USING|JOIN)\b/i', $rest))) {
			return;
		}

		$this->writes[$table] ??= self::EMPTY_WRITES;
		$this->writes[$table][$verb] += $calls;
		if (null === $rows) {
			$this->writes[$table]['affectedRows'] = null;
		} else if (isset($this->writes[$table]['affectedRows'])) {
			$this->writes[$table]['affectedRows'] += $rows;
		}
	}

	/** Treat ambiguous assignments as potentially changing every key. Never retain expressions. */
	private function assignments(string $set, array $columns): array {
		$names = array_change_key_case($columns);
		$fields = [];
		$terms = preg_split('/ (?:WHERE|ORDER BY|LIMIT) /i', $set, 2)[0];
		// MySQL collapses literal lists inside functions to (...). Split only top-level assignments.
		for ($depth = 0; $depth < 8 and str_contains($terms, '('); $depth++) {
			$terms = preg_replace('/\([^()]*\)/', '?', $terms);
		}
		if (strpbrk($terms, '()') or str_contains($terms, '...')) {
			return [];
		}
		foreach (explode(',', $terms) as $term) {
			if (!preg_match('/^(?:\w+\.)?(\w+) = .+$/D', trim($term), $match)
				or !isset($names[strtolower($match[1])])) {
				return [];
			}
			$fields[] = strtolower($match[1]);
		}
		sort($fields);
		return array_unique($fields);
	}

	/** Discount updates that only change other columns. InnoDB also stores the primary key. */
	private function exposure(string $table, array $data, string $key, array $activity): array {
		$fields = explode(',', $key);
		$size = IndexSize::estimate($data, $fields);
		if ('InnoDB' === $data['engine']) {
			$fields = array_merge($fields, array_filter(array_column($data['indexes']['PRIMARY']['parts'] ?? [], 0)));
		}
		$keyWrites = $activity['writes'];
		$keyRows = $activity['affectedRows'];
		if (array_intersect_key($data['implicit'] ?? [], array_flip($fields))) {
			return compact('key', 'size', 'keyWrites', 'keyRows');
		}
		$fields = array_map('strtolower', $fields);
		foreach ($this->updates[$table] ?? [] as $update) {
			if ($update['fields'] and !array_intersect($fields, $update['fields'])) {
				$keyWrites -= $update['calls'];
				if (null !== $keyRows) {
					$keyRows -= $update['rows'];
				}
			}
		}
		return compact('key', 'size', 'keyWrites', 'keyRows');
	}

	/** Rank review work, without predicting speedups or altering the migration policy. */
	public function assess(array $item, array $data, array $lookups): array {
		$table = $item['table'];
		$activity = $this->writes[$table] ?? self::EMPTY_WRITES;
		$activity['select'] = $this->reads[$table] ?? 0;
		$activity['writes'] = $activity['insert'] + $activity['replace'] + $activity['update'] + $activity['delete'];
		$item['activity'] = $activity;
		$item += $this->exposure($table, $data, $item['key'], $activity);
		$calls = $item['executions'];
		$reads = $item['reads'];
		$item['avgReturned'] = $reads ? round($item['readRows'] / $reads, 2) : null;
		$item['avgExamined'] = round($item['examined'] / $calls, 2);
		unset($item['readRows']);

		$warnings = isset($item['invisible']) ? ['invisible-index'] : [];
		unset($item['invisible']);
		$level = $item['examined'] >= 100 * $calls ? 2 : 1;
		// A LIMIT 1 lookup may still scan thousands of rows. Protect expensive filters.
		if ($reads === $calls and $item['sent'] <= 5 * $reads and $item['examined'] <= 10 * $reads) {
			$warnings[] = 'small-result';
			$level = 0;
		}
		if ($activity['writes'] >= max(10, $activity['select'])) {
			$warnings[] = 'frequent-writes';
		}
		if ($activity['update'] >= max(10, $activity['select'])) {
			$warnings[] = 'frequent-updates';
		}
		$frequent = $item['keyWrites'] >= max(10, $calls);
		$bulk = $item['keyRows'] >= max(100, 10 * $item['keyWrites']);
		if ($frequent) {
			$warnings[] = 'frequent-key-writes';
		}
		if ($bulk) {
			$warnings[] = 'bulk-writes';
		}
		if ($frequent or ($bulk and $item['keyRows'] >= $item['examined'])) {
			$level = max(0, $level - 1);
		}
		$item['priority'] = ['low', 'medium', 'high'][$level];
		$item['warnings'] = $warnings;

		// A covering proposal is an alternative to the shorter lookup, never a request to add both.
		foreach ($lookups as ['key' => $key, 'covered' => $covered, 'reads' => $projectionReads]) {
			$lookup = $this->exposure($table, $data, $key, $activity);
			$lookup['covered'] = $covered;
			$lookup['additionalBytes'] = $covered ? 0 : ($lookup['size']['estimatedBytes'] ?? null);
			$extraWrites = $item['keyWrites'] - $lookup['keyWrites'];
			$extraRows = null === $item['keyRows'] ? null : $item['keyRows'] - $lookup['keyRows'];
			$extraBytes = $item['size'] ? $item['size']['estimatedBytes'] - $lookup['additionalBytes'] : null;
			$heavy = ($extraWrites >= $projectionReads or $extraRows >= $projectionReads);
			$preference = $level ? 'test-covering' : 'defer';
			if ($heavy and ($level or $covered)) {
				$preference = 'lookup';
			}
			$item['comparisons'][] = compact('lookup', 'projectionReads', 'extraWrites', 'extraRows', 'extraBytes', 'preference');
		}
		return $item;
	}

}
