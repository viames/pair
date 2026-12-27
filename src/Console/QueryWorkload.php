<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Match normalized, single-table MySQL statement shapes to visible application keys.
 * @internal
 */
final class QueryWorkload {

	/** Read cumulative statistics without fetching SQL samples, replaying statements or changing instrumentation. */
	public function read(\PDO $db, array $tables, bool $covering): array {
		try {
			[$schema, $enabled, $size] = $db->query('SELECT DATABASE(), @@performance_schema, @@performance_schema_digests_size')->fetch(\PDO::FETCH_NUM);
			if (!$enabled or !$size) {
				throw new \InvalidArgumentException('MySQL Performance Schema statement digests are disabled.');
			}
			// Stream digests and retain only the aggregated candidates.
			$db->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
			$rows = $db->query("SELECT DIGEST_TEXT, COUNT_STAR, SUM_ROWS_EXAMINED, SUM_ROWS_SENT,
					SUM_NO_INDEX_USED, SUM_SORT_ROWS, SUM_TIMER_WAIT
				FROM performance_schema.events_statements_summary_by_digest
				WHERE CAST(SCHEMA_NAME AS BINARY) = CAST(DATABASE() AS BINARY) AND COUNT_STAR > 0 AND SUM_ERRORS = 0
				AND (DIGEST_TEXT LIKE 'SELECT % FROM %' OR DIGEST_TEXT LIKE 'UPDATE %' OR DIGEST_TEXT LIKE 'DELETE %')");
			$rows->setFetchMode(\PDO::FETCH_NUM);
			return $this->analyze($schema, $tables, $rows, $covering);
		} catch (\PDOException) {
			throw new \InvalidArgumentException('Cannot read Performance Schema. Check SELECT on performance_schema.events_statements_summary_by_digest.');
		}
	}

	/** Keep only aggregate evidence and verified metadata names in the report. */
	public function analyze(string $schema, array $tables, iterable $rows, bool $covering): array {
		$groups = $shapes = [];
		$observed = $matched = 0;
		foreach ($rows as [$sql, $calls, $examined, $sent, $scans, $sorted, $time]) {
			// Do not count this command's own metadata queries.
			if (preg_match('/\bFROM `?(?:information_schema|performance_schema)`? *\./i', $sql)) {
				continue;
			}
			$observed++;
			$shape = $this->shape($sql, $schema, $tables);
			if (!$shape) {
				continue;
			}
			$matched++;
			[$table, $equal, $tail, $select, $nulls] = $shape;
			$data = $tables[$table];
			$fields = array_merge($equal, $tail);
			// On request include up to two narrow projected columns in an ordered lookup.
			$extra = $covering && $tail ? array_values(array_diff($select, $fields)) : [];
			if ($extra and (count($extra) > 2 or !$this->narrow($data, array_merge($fields, $extra)))) {
				$extra = [];
			}
			if ($this->covered($data, $equal, $tail, $extra, $nulls)) {
				continue;
			}
			$kind = $extra ? 'covering' : 'lookup';
			$fields = array_merge($fields, $extra);
			if (!$this->narrow($data, $fields)) {
				continue;
			}

			// Equivalent equality predicates may occur in different SQL orders.
			$key = implode(',', $fields);
			sort($equal);
			$shapeId = $table . ':' . implode(',', $equal) . ':' . implode(',', $tail) . ':' . implode(',', $extra);
			// Different predicates can lead to the same physical key.
			$id = $shapes[$shapeId] ??= $table . ':' . $key;
			$groups[$id] ??= compact('table', 'key', 'kind') + [
				'executions' => 0, 'examined' => 0, 'sent' => 0, 'noIndex' => 0, 'sortRows' => 0, 'totalMs' => 0
			];
			if ('lookup' === $kind) {
				$groups[$id]['kind'] = $kind;
			}
			$groups[$id]['executions'] += $calls;
			$groups[$id]['examined'] += $examined;
			$groups[$id]['sent'] += $sent;
			$groups[$id]['noIndex'] += $scans;
			$groups[$id]['sortRows'] += $sorted;
			$groups[$id]['totalMs'] += $time / 1e9;
		}

		$suggestions = array_values($groups);
		usort($suggestions, static fn(array $a, array $b): int =>
			($b['totalMs'] <=> $a['totalMs']) ?: ($b['examined'] <=> $a['examined'])
				?: ([$a['table'], $a['key']] <=> [$b['table'], $b['key']]));
		foreach ($suggestions as $i => $item) {
			$suggestions[$i]['totalMs'] = round($item['totalMs'], 3);
		}
		return compact('observed', 'matched', 'suggestions');
	}

	/** Restrict candidates to short, conventional indexable columns. */
	private function narrow(array $data, array $fields): bool {
		$bytes = 0;
		foreach ($fields as $field) {
			[$type, $length] = $data['columns'][$field];
			if (!in_array($type, ['int', 'enum', 'bigint', 'smallint', 'mediumint', 'tinyint', 'date', 'datetime',
				'timestamp', 'time', 'decimal', 'char', 'varchar', 'binary', 'varbinary'], true)) {
				return false;
			}
			$bytes += $length ? 4 * $length : 32;
		}
		return count($fields) <= 5 and $bytes <= 767;
	}

	/** Match equality columns in any order, followed by a range or a uniform sort direction. */
	private function covered(array $data, array $equal, array $tail, array $extra, array $nulls): bool {
		$indexes = $data['indexes'];
		$primary = $indexes['PRIMARY']['parts'] ?? [];
		foreach ($indexes as $index) {
			if (!$index['visible'] or !in_array($index['type'], ['BTREE', 'HASH'], true)) {
				continue;
			}
			$columns = $directions = [];
			foreach ($index['parts'] as [$column, $length, $order]) {
				if (!$column or $length) {
					break;
				}
				$columns[] = $column;
				$directions[] = $order;
			}
			$complete = count($columns) === count($index['parts']);
			// A unique key can still have multiple rows for a NULL predicate.
			if ($complete and $index['unique'] and !array_diff($columns, $equal) and !array_intersect($columns, $nulls)) {
				return true;
			}
			if ('HASH' === $index['type']) {
				if ($complete and !$tail and count($equal) === count($columns) and !array_diff($equal, $columns)) {
					return true;
				}
				continue;
			}
			// InnoDB secondary indexes include the primary key after their declared parts.
			if ($complete and 'InnoDB' === $data['engine']) {
				foreach ($primary as [$column, $length, $order]) {
					if ($column and !$length and !in_array($column, $columns, true)) {
						$columns[] = $column;
						$directions[] = $order;
					}
				}
			}
			$n = count($equal);
			if (!array_diff($equal, array_slice($columns, 0, $n))
				and $tail === array_slice($columns, $n, count($tail))
				and count(array_unique(array_slice($directions, $n, count($tail)))) <= 1
				and !array_diff($extra, $columns)) {
				return true;
			}
		}
		return false;
	}

	/** Parse only the supported digest grammar. Reject ambiguous shapes as a whole. */
	private function shape(string $sql, string $schema, array $tables): ?array {
		if (strlen($sql) > 4096 or substr_count($sql, '(') !== substr_count($sql, ')')) {
			return null;
		}
		$sql = preg_replace('/`(\w+)`/', '$1', trim($sql));
		$sql = preg_replace('/\s*\.\s*/', '.', $sql);
		if (strpbrk($sql, "`'\";") or preg_match('/\b(?:JOIN|UNION|OR|HAVING|GROUP BY|WITH)\b/i', $sql)) {
			return null;
		}
		$projection = '';
		if (preg_match('/^SELECT (.+?) FROM (.+)$/iD', $sql, $m)) {
			[, $projection, $sql] = $m;
			if (preg_match('/\bSELECT\b/i', $projection)) {
				return null;
			}
		} else if (preg_match('/^UPDATE ([\w.]+) SET [\w.]+ = \?(?: , [\w.]+ = \?)* (WHERE .+)$/iD', $sql, $m)) {
			$sql = "$m[1] $m[2]";
		} else if (str_starts_with($sql, 'DELETE FROM ')) {
			$sql = substr($sql, 12);
		} else {
			return null;
		}
		if (!preg_match('/^(?:(\w+)\.)?(\w+)(?: (?:AS )?(\w+))? (WHERE .+|ORDER BY .+)$/iD', $sql, $m)) {
			return null;
		}
		[, $database, $table, $alias, $clauses] = $m;
		if (('' !== $database and $database !== $schema) or !isset($tables[$table])) {
			return null;
		}

		return $this->access($tables[$table], $table, $alias ?: $table, $clauses, $projection);
	}

	/** Resolve only known columns. Put equality keys before the range and compatible sort. */
	private function access(array $data, string $table, string $qualifier, string $clauses, string $projection): ?array {
		$columns = [];
		foreach ($data['columns'] as $name => $_) {
			$columns[strtolower((string)$name)] = (string)$name;
		}
		$clauses = preg_replace('/\b' . $qualifier . '\./i', '', $clauses);
		$clauses = preg_replace('/ LIMIT \?(?:(?: ,| OFFSET) \?)?$/iD', '', $clauses, 1, $limited);
		$parts = preg_split('/\bORDER BY /i', $clauses);
		$filter = trim($parts[0]);
		$equal = $order = $nulls = [];
		$range = $direction = null;
		if ('' !== $filter) {
			if (!str_starts_with($filter, 'WHERE ')) {
				return null;
			}
			$filter = preg_replace('/\bBETWEEN \? AND \?/i', '>= ?', substr($filter, 6));
			$filter = preg_replace('/\bIN \(\.\.\.\)/i', '>= ?', $filter);
			foreach (preg_split('/ AND /i', $filter) as $test) {
				if (!preg_match('/^(\w+) (IS NULL|(?:=|>=?|<=?) \?)$/iD', trim($test, ' ()'), $m)) {
					return null;
				}
				$field = $columns[strtolower($m[1])] ?? null;
				if (!$field) {
					return null;
				}
				if ('= ?' === $m[2] or 'IS NULL' === $m[2]) {
					$equal[$field] = $field;
					if ('IS NULL' === $m[2]) {
						$nulls[] = $field;
					}
				} else if (!$range or $range === $field) {
					$range = $field;
				} else {
					return null;
				}
			}
		}
		if (isset($parts[1])) {
			foreach (explode(',', $parts[1]) as $term) {
				if (!preg_match('/^(\w+)(?: (ASC|DESC))?$/iD', trim($term), $m)) {
					return null;
				}
				$field = $columns[strtolower($m[1])] ?? null;
				$dir = $m[2] ?? 'ASC';
				if (!$field or ($direction and $direction !== $dir)) {
					return null;
				}
				$direction = $dir;
				if (!isset($equal[$field])) {
					$order[$field] = $field;
				}
			}
		}
		$tail = array_values($order);
		if ($range and !isset($equal[$range]) and ($tail[0] ?? null) !== $range) {
			$tail = [$range];
		}
		if ((!$equal and !$tail) or (!$filter and !$limited)) {
			return null;
		}
		$select = [];
		if ($limited and $order and $projection and $tail === array_values($order)) {
			foreach (explode(',', preg_replace('/\b' . $qualifier . '\./i', '', $projection)) as $name) {
				$field = $columns[strtolower(trim($name))] ?? null;
				if (!$field) {
					$select = [];
					break;
				}
				$select[$field] = $field;
			}
		}
		// InnoDB already carries the primary key as payload in secondary indexes.
		if ('InnoDB' === $data['engine']) {
			foreach ($data['indexes']['PRIMARY']['parts'] ?? [] as [$name]) {
				unset($select[$name]);
			}
		}
		return [$table, array_values($equal), $tail, array_values($select), $nulls];
	}

}
