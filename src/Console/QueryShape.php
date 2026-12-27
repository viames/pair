<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Parse a single normalized digest. Build probes exclusively from verified names and fixed SQL.
 * @internal
 */
final class QueryShape {

	private array $aliases = [];
	private array $columns = [];
	private array $links = [];
	private array $equal = [];
	private array $nulls = [];
	private array $range = [];
	private array $order = [];
	private array $selected = [];
	private array $residual = [];
	private array $subquery = [];

	/** Resolve one visible base table per alias. Repeated tables need distinct access paths. */
	private function table(string $source, string $schema, array $tables): ?string {
		if (!preg_match('/^(?:(\w+)\.)?(\w+)(?: (?:AS )?(\w+))?$/iD', $source, $m)) {
			return null;
		}
		$name = $m[2];
		$alias = strtolower($m[3] ?? $name);
		if (('' !== $m[1] and $schema !== $m[1]) or !isset($tables[$name])
			or isset($this->aliases[$alias]) or isset($this->columns[$name])) {
			return null;
		}
		$this->aliases[$alias] = $name;
		foreach ($tables[$name]['columns'] as $field => $_) {
			$this->columns[$name][strtolower((string)$field)] = (string)$field;
		}
		return $name;
	}

	/** Reject ambiguous, unknown or non-conventional names before generating a quoted reference. */
	private function column(string $term): ?array {
		if (!preg_match('/^(?:(\w+)\.)?(\w+)$/D', strtolower($term), $m)) {
			return null;
		}
		$table = $this->aliases[$m[1]] ?? null;
		if ('' === $m[1]) {
			foreach ($this->columns as $name => $columns) {
				if (isset($columns[$m[2]])) {
					if (null !== $table) {
						return null;
					}
					$table = (string)$name;
				}
			}
		}
		$field = null === $table ? null : ($this->columns[$table][$m[2]] ?? null);
		return null === $field ? null : [$table, $field, "`$table`.`$field`"];
	}

	/** Supply representative types without fetching any values from the application. */
	private function literal(string $type, int $n): string {
		return match ($type) {
			'date', 'timestamp', 'datetime' => "'2000-01-0$n'",
			'time' => "'00:00:0$n'",
			'int', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'float', 'double' => (string)$n,
			default => "'$n'"
		};
	}

	/** Preserve conjunctions and comparison types, including normalized IN lists and BETWEEN. */
	private function predicate(string $test, array $tables, ?string $right): ?string {
		if (!preg_match('/^([\w.]+) (IS (?:NOT )?NULL|(?:NOT )?IN \?|BETWEEN \?&\?|(?:=|>=?|<=?) \?)$/iD', $test, $m)
			or !($column = $this->column($m[1]))) {
			return null;
		}
		[$table, $field, $ref] = $column;
		// In LEFT JOIN an ON filter on the preserved side cannot be treated as WHERE.
		if (null !== $right and $right !== $table) {
			return null;
		}
		$op = strtoupper($m[2]);
		if ('NOT IN ?' === $op or 'IS NOT NULL' === $op) {
			// Preserve exclusions in the plan. They do not supply a selective leading key.
			$this->residual[$table] = true;
			if ('IS NOT NULL' === $op) {
				return "$ref IS NOT NULL";
			}
		} else if ('= ?' === $op or 'IS NULL' === $op) {
			$this->equal[$table][$field] = $field;
			if ('IS NULL' === $op) {
				$this->nulls[$table][] = $field;
				return "$ref IS NULL";
			}
		} else if (($this->range[$table] ?? $field) === $field) {
			$this->range[$table] = $field;
		} else if ('IN ?' === $op) {
			// Keep a second list filter in the probe, without claiming a second range in the key.
			$this->residual[$table] = true;
		} else {
			return null;
		}
		$type = $tables[$table]['columns'][$field][0];
		// Leave room between strict bounds and keep exclusions away from positive probe values.
		$a = $this->literal($type, str_starts_with($op, '<') ? 3 : 1);
		$b = $this->literal($type, 2);
		return match ($op) {
			'BETWEEN ?&?' => "$ref BETWEEN $a AND $b",
			'IN ?' => "$ref IN ($a, $b)",
			'NOT IN ?' => "$ref NOT IN (" . $this->literal($type, 4) . ', ' . $this->literal($type, 5) . ')',
			default => $ref . ' ' . substr($op, 0, -1) . $a
		};
	}

	/** A complete visible unique key can serve as the parent side of an inner join in either order. */
	private function unique(array $indexes, array $fields): bool {
		foreach ($indexes as $index) {
			if (!$index['unique'] or !$index['visible']) {
				continue;
			}
			foreach ($index['parts'] as [$name, $prefix]) {
				if (!$name or $prefix or !isset($fields[$name])) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}

	/** Accept only equijoins connecting a new table to one earlier table, plus simple filters. */
	private function conditions(string $clause, array $tables, ?string $right = null, bool $outer = false): ?string {
		// Protect BETWEEN's internal AND and the parentheses in MySQL's collapsed IN list.
		$clause = preg_replace(['/\bBETWEEN \? AND \?/i', '/\bIN \(\.\.\.\)/i'], ['BETWEEN ?&?', 'IN ?'], $clause);
		$terms = $local = $foreign = [];
		$left = null;
		foreach (preg_split('/ AND /i', $clause) as $test) {
			$test = trim($test, ' ()');
			if ($right and preg_match('/^(\w+\.\w+) = (\w+\.\w+)$/D', $test, $m)) {
				$a = $this->column($m[1]);
				$b = $this->column($m[2]);
				if (!$a or !$b) {
					return null;
				}
				if ($a[0] === $right) {
					[$a, $b] = [$b, $a];
				}
				if ($b[0] !== $right or $a[0] === $right or ($left and $left !== $a[0])) {
					return null;
				}
				$left = $a[0];
				$local[$a[1]] = $a[1];
				$foreign[$b[1]] = $b[1];
				$terms[] = "$a[2] = $b[2]";
			} else {
				$term = $this->predicate($test, $tables, $right);
				if (!$term) {
					return null;
				}
				$terms[] = $term;
			}
		}
		if ($right) {
			if (!$left) {
				return null;
			}
			// Prefer the non-unique side of an inner join. Never combine unrelated edges.
			if (!$outer and $this->unique($tables[$right]['indexes'], $foreign)) {
				$this->links[$left] ??= $local;
			} else {
				$this->links[$right] = $foreign;
			}
		}
		return implode(' AND ', $terms);
	}

	/** Resolve one correlated existence test in a separate scope. Keep the inner lookup on the child. */
	private function correlated(string $where, string $schema, array $tables): ?string {
		if (count($this->aliases) !== 1 or 1 !== preg_match_all('/\bSELECT\b/i', $where)
			or !preg_match('/^(?:(.+?) AND )?(?:(NOT EXISTS|EXISTS|\? =) )?\( SELECT \? FROM ([\w. ]+?) WHERE '
				. '(.+?)( LIMIT \?)? \)( IS NULL)?(?: AND (.+))?$/iD', $where, $m, PREG_UNMATCHED_AS_NULL)) {
			return null;
		}
		[, $before, $op, $source, $clause, $limit, $null, $after] = $m;
		$op = strtoupper($op ?? '');
		// Scalar checks require a bounded one-row projection and one explicit comparison.
		if (('' === $op) !== (bool)$null or (('' === $op or '? =' === $op) and !$limit)) {
			return null;
		}
		$scope = clone $this;
		$child = $scope->table($source, $schema, $tables);
		if (!$child or !($inner = $scope->conditions($clause, $tables, $child, true))) {
			return null;
		}
		$this->subquery[$child] = $scope->paths($tables, false)[$child];
		$test = "(SELECT 1 FROM `$child` WHERE $inner" . ($limit ? ' LIMIT 1)' : ')');
		$test = match ($op) {
			'EXISTS' => "EXISTS $test",
			'NOT EXISTS' => "NOT EXISTS $test",
			'? =' => "1 = $test",
			default => "$test IS NULL"
		};
		// Resolve outer filters in their own scope, even when they follow the inner SELECT.
		if (null !== $before and !($prefix = $this->conditions($before, $tables))) {
			return null;
		}
		if (null !== $after and !($suffix = $this->conditions($after, $tables))) {
			return null;
		}
		return implode(' AND ', array_filter([$prefix ?? null, $test, $suffix ?? null]));
	}

	/** Avoid copying expressions, aliases or function calls from the digest into a probe. */
	private function projection(string $list, ?string $sort): ?string {
		if ('*' === $list) {
			return '*';
		}
		$fields = [];
		foreach (explode(',', $list) as $item) {
			$term = trim($item);
			// Result aliases have no bearing on the plan unless referenced by ORDER BY.
			if (preg_match('/^(.+) AS (\w+)$/iD', $term, $alias)) {
				if ($sort and preg_match('/(?:^|, *)' . $alias[2] . '(?: |,|$)/i', $sort)) {
					return null;
				}
				$term = $alias[1];
			}
			if (preg_match('/^(\w+)\.\*$/D', $term, $m) and isset($this->aliases[strtolower($m[1])])) {
				$fields[] = '`' . $this->aliases[strtolower($m[1])] . '`.*';
			} else if (preg_match('/^COUNT \( \* \)$/iD', $term)) {
				$fields[] = 'COUNT(*)';
			} else if ($column = $this->column($term)) {
				[$table, $name, $fields[]] = $column;
				$this->selected[$table][$name] = $name;
			} else {
				return null;
			}
		}
		return implode(', ', $fields);
	}

	/** A single index cannot order across multiple tables or mixed directions. */
	private function ordering(string $list): ?string {
		$table = $direction = null;
		$terms = [];
		foreach (explode(',', $list) as $term) {
			if (!preg_match('/^([\w.]+)(?: (ASC|DESC))?$/iD', trim($term), $m)
				or !($column = $this->column($m[1]))) {
				return null;
			}
			[$owner, $name, $ref] = $column;
			$dir = strtoupper($m[2] ?? 'ASC');
			$table ??= $owner;
			$direction ??= $dir;
			if ($table !== $owner or $direction !== $dir) {
				return null;
			}
			$this->order[$table][$name] = $name;
			$terms[] = "$ref $dir";
		}
		return implode(', ', $terms);
	}

	/** Collect one access path per table so a digest contributes its counters at most once per key. */
	private function paths(array $tables, bool $limited): array {
		$paths = [];
		foreach ($this->aliases as $table) {
			$equal = ($this->links[$table] ?? []) + ($this->equal[$table] ?? []);
			$order = array_diff_key($this->order[$table] ?? [], $equal);
			$tail = array_values($order);
			$range = $this->range[$table] ?? null;
			if ($range and !isset($equal[$range]) and ($tail[0] ?? null) !== $range) {
				$tail = [$range];
			}
			if (!$equal and !$tail) {
				// The driver can have a meaningful plan even without an indexable predicate.
				if (count($this->aliases) > 1 or $this->subquery) {
					$paths[$table] = [];
				}
				continue;
			}
			// Only single-table probes can safely infer all columns needed for a covering lookup.
			$select = $limited && $order && count($this->aliases) === 1 && !$this->subquery
				&& !isset($this->residual[$table]) && $tail === array_values($order)
				? ($this->selected[$table] ?? []) : [];
			if ('InnoDB' === $tables[$table]['engine']) {
				foreach ($tables[$table]['indexes']['PRIMARY']['parts'] ?? [] as [$name]) {
					unset($select[$name]);
				}
			}
			$paths[$table] = [array_values($equal), $tail, array_values($select), $this->nulls[$table] ?? []];
		}
		return $paths + $this->subquery;
	}

	/** Resolve each flat UNION arm independently. Only the complete statement can supply a plan. */
	private function union(string $sql, string $schema, array $tables): ?array {
		// A global LIMIT never belongs to the last table. Global ordering needs result-column resolution.
		$sql = preg_replace('/ LIMIT \?(?:(?: ,| OFFSET) \?)?$/iD', '', $sql, 1, $limited);
		$parts = preg_split('/ (UNION(?: ALL| DISTINCT(?:ROW)?)?) /i', $sql, -1, PREG_SPLIT_DELIM_CAPTURE);
		if (count($parts) < 3 or count($parts) > 7 or preg_match('/\b(?:ORDER BY|LIMIT)\b/i', $sql)) {
			return null;
		}
		$paths = [];
		$probe = '';
		$width = null;
		foreach ($parts as $i => $part) {
			if ($i % 2) {
				// MySQL can normalize DISTINCT to DISTINCTROW. Both have UNION's default semantics.
				$probe .= 'UNION ALL' === strtoupper($part) ? ' UNION ALL ' : ' UNION ';
				continue;
			}
			if (!str_starts_with($part, 'SELECT ') or 1 !== preg_match_all('/\bSELECT\b/i', $part)
				or substr_count($part, '(') !== substr_count($part, ')')) {
				return null;
			}
			$arm = (new self())->branch($part, $schema, $tables);
			if (!$arm or !$arm[1]) {
				return null;
			}
			// Check only the reconstructed projection. Wildcards have an unknown expansion.
			$fields = explode(' FROM ', $arm[1], 2)[0];
			$commas = substr_count($fields, ',');
			$width ??= $commas;
			if ($width !== $commas or str_contains(str_replace('COUNT(*)', '', $fields), '*')) {
				return null;
			}
			foreach ($arm[0] as $table => $path) {
				$paths[$table][] = $path;
			}
			$probe .= $arm[1];
		}
		return [$paths, $probe . ($limited ? ' LIMIT 20' : '')];
	}

	/** Return all paths by table and a synthetic SELECT, or reject the entire digest. */
	public function parse(string $sql, string $schema, array $tables): ?array {
		if (strlen($sql) > 4096 or substr_count($sql, '(') !== substr_count($sql, ')')) {
			return null;
		}
		if (false !== stripos($sql, ' UNION ')) {
			return $this->union(trim($sql), $schema, $tables);
		}
		$shape = $this->branch($sql, $schema, $tables);
		return $shape ? [array_map(static fn(array $path): array => [$path], $shape[0]), $shape[1]] : null;
	}

	/** Resolve a single SELECT, UPDATE or DELETE within its own alias scope. */
	private function branch(string $sql, string $schema, array $tables): ?array {
		$sql = preg_replace('/`(\w+)`/', '$1', trim($sql));
		$sql = preg_replace('/\s*\.\s*/', '.', $sql);
		if (strpbrk($sql, "`'\";") or preg_match('/\b(?:UNION|OR|HAVING|WITH|RIGHT|CROSS|NATURAL|STRAIGHT_JOIN)\b/i', $sql)) {
			return null;
		}
		$projection = null;
		if (preg_match('/^SELECT (.+?) FROM (.+)$/iD', $sql, $m) and !preg_match('/\bSELECT\b/i', $m[1])) {
			[, $projection, $sql] = $m;
		} else if (preg_match('/^UPDATE ([\w.]+) SET [\w.]+ = \?(?: , [\w.]+ = \?)* (WHERE .+)$/iD', $sql, $m)) {
			$sql = "$m[1] $m[2]";
		} else if (str_starts_with($sql, 'DELETE FROM ')) {
			$sql = substr($sql, 12);
		} else {
			return null;
		}

		$sql = preg_replace('/ LIMIT \?(?:(?: ,| OFFSET) \?)?$/iD', '', $sql, 1, $limited);
		[$sql, $sort] = array_pad(preg_split('/ ORDER BY /i', $sql, 2), 2, null);
		[$sql, $group] = array_pad(preg_split('/ GROUP BY /i', $sql, 2), 2, null);
		[$from, $where] = array_pad(preg_split('/ WHERE /i', $sql, 2), 2, null);
		$parts = preg_split('/ ((?:(?:INNER|LEFT(?: OUTER)?) )?JOIN) /i', $from, -1, PREG_SPLIT_DELIM_CAPTURE);
		if (count($parts) > 9 or (!$projection and count($parts) > 1)
			or (1 === count($parts) and !$where and !$limited and !$group)) {
			return null;
		}
		$first = $this->table($parts[0], $schema, $tables);
		if (!$first) {
			return null;
		}
		$body = " FROM `$first`";
		for ($i = 1; $i < count($parts); $i += 2) {
			$outer = str_starts_with(strtoupper($parts[$i]), 'LEFT');
			$join = preg_split('/ ON /i', $parts[$i + 1], 2);
			if (!isset($join[1]) or !($right = $this->table($join[0], $schema, $tables))
				or !($on = $this->conditions($join[1], $tables, $right, $outer))) {
				return null;
			}
			$body .= ($outer ? ' LEFT' : ' INNER') . " JOIN `$right` ON $on";
		}
		if (null !== $where) {
			$filter = $projection && preg_match('/\bSELECT\b/i', $where)
				? $this->correlated($where, $schema, $tables) : $this->conditions($where, $tables);
			if (!$filter) {
				return null;
			}
			$body .= ' WHERE ' . $filter;
		}
		if (null !== $group) {
			// A count by a single field can use the same key prefix as an ordered lookup.
			if (!$projection or $sort or count($parts) > 1 or $this->subquery
				or !preg_match('/^([\w.]+) , COUNT \( \* \)(?: AS \w+)?$/iD', $projection, $m)
				or !($column = $this->column($group)) or $column !== $this->column($m[1])) {
				return null;
			}
			$this->order[$first][$column[1]] = $column[1];
			$body .= ' GROUP BY ' . $column[2];
		}
		if (null !== $sort) {
			if (!($order = $this->ordering($sort))) {
				return null;
			}
			$body .= ' ORDER BY ' . $order;
		}
		$probe = null;
		if (null !== $projection) {
			$fields = $this->projection($projection, $sort);
			if ($fields) {
				$probe = "SELECT $fields$body" . ($limited ? ' LIMIT 20' : '');
			} else if (count($parts) > 1 or $this->subquery) {
				return null;
			} else {
				// Preserve single-table filter advice for opaque projections without planning them.
				$this->selected = [];
			}
		}
		return [$this->paths($tables, (bool)$limited), $probe];
	}

}
