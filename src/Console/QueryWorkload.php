<?php

declare(strict_types=1);

namespace Pair\Console;

use Pair\Helpers\LogBarSql;

/**
 * Match normalized MySQL statement shapes to visible application keys.
 * @internal
 */
final class QueryWorkload {

	private const PLAN_LIMIT = 20;

	/** Keep the diagnostic's own metadata queries out of coverage and saved counters. */
	public static function metadata(string $sql): bool {
		return (bool)preg_match('/\bFROM `?(?:information_schema|performance_schema)`? *\./i', $sql);
	}

	/** Stream cumulative digests by default. Only interval mode needs stable IDs and timestamps. */
	public function read(\PDO $db, array $tables, bool $covering, ?string $only = null, bool $explain = false, array $options = []): array {
		$timed = (isset($options['--snapshot']) or isset($options['--since']));
		try {
			$context = $db->query('SELECT DATABASE(), @@performance_schema, @@performance_schema_digests_size'
				. ($timed ? ', @@server_uuid, UNIX_TIMESTAMP(NOW(6)) * 1000000' : ''))->fetch(\PDO::FETCH_NUM);
			[$schema, $enabled, $size] = $context;
			if (!$enabled or !$size) {
				throw new \InvalidArgumentException('MySQL Performance Schema statement digests are disabled.');
			}
			// The same read supplies all boundaries and any requested output snapshot.
			$db->setAttribute(\Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
			$sql = "SELECT DIGEST_TEXT, COUNT_STAR, SUM_ROWS_EXAMINED, SUM_ROWS_SENT,
					SUM_NO_INDEX_USED, SUM_SORT_ROWS, SUM_TIMER_WAIT, SUM_ROWS_AFFECTED"
				. ($timed ? ', DIGEST, UNIX_TIMESTAMP(FIRST_SEEN)' : '')
				. " FROM performance_schema.events_statements_summary_by_digest
				WHERE CAST(SCHEMA_NAME AS BINARY) = CAST(DATABASE() AS BINARY) AND COUNT_STAR > 0 AND SUM_ERRORS = 0
				AND (DIGEST_TEXT LIKE 'SELECT % FROM %' OR DIGEST_TEXT LIKE 'UPDATE %' OR DIGEST_TEXT LIKE 'DELETE %'
					OR DIGEST_TEXT LIKE 'INSERT %' OR DIGEST_TEXT LIKE 'REPLACE %')"
				. ($explain && !$timed ? ' ORDER BY SUM_TIMER_WAIT DESC, DIGEST_TEXT' : '');
			try {
				$rows = $db->query($sql);
			} catch (\PDOException $error) {
				// Keep the original column-level grant usable. Missing row counts are not zeroes.
				if (1143 !== ($error->errorInfo[1] ?? null)) {
					throw $error;
				}
				$rows = $db->query(str_replace('SUM_ROWS_AFFECTED', 'NULL', $sql));
			}
			$rows->setFetchMode(\PDO::FETCH_NUM);
			if (!$timed) {
				return $this->analyze($schema, $tables, $rows, $covering, $only, $explain ? $db : null);
			}
			$window = new QueryWindow(hash('sha256', $context[3] . "\0" . $schema), (int)$context[4]);
			$window->capture($rows);
		} catch (\PDOException) {
			throw new \InvalidArgumentException('Cannot read Performance Schema. Check SELECT on performance_schema.events_statements_summary_by_digest.'
				. ($timed ? ' Snapshots also need DIGEST and FIRST_SEEN.' : ''));
		}
		$start = isset($options['--since']) ? $window->before($options['--since']) : null;
		[$current, $interval] = $window->rows($start);
		if ($explain) {
			// Apply the plan limit to the most expensive statements in this interval.
			usort($current, static fn(array $a, array $b): int => ($b[6] <=> $a[6]) ?: strcmp($a[0], $b[0]));
		}
		$report = $this->analyze($schema, $tables, $current, $covering, $only, $explain ? $db : null);
		if ($interval) {
			$report['interval'] = $interval;
		}
		if ($start and isset($options['--compare'])) {
			[$prior, $earlier] = $start->rows($start->before($options['--compare']));
			$previous = $this->analyze($schema, $tables, $prior, $covering, $only);
			$previous['interval'] = $earlier;
			$report['comparison'] = QueryWindow::compare($report, $previous);
		}
		if (isset($options['--snapshot'])) {
			$window->save($options['--snapshot']);
		}
		return $report;
	}

	/** Keep only aggregate evidence and verified metadata names in the report. */
	public function analyze(string $schema, array $tables, iterable $rows, bool $covering, ?string $only = null, ?\PDO $explain = null): array {
		$advice = new IndexAdvice();
		$groups = $shapes = $probes = $lookups = [];
		$coverage = array_fill_keys(['matched', 'unsupported', 'noPath', 'outsideTable'],
			['digests' => 0, 'executions' => 0, 'examined' => 0, 'totalMs' => 0]);
		$observed = $matched = $eligible = 0;
		foreach ($rows as $row) {
			[$sql, $calls, $examined, $sent, $scans, $sorted, $time] = $row;
			if ($calls < 1) {
				continue;
			}
			$read = str_starts_with($sql, 'SELECT ');
			if (!$read) {
				$advice->write($sql, $schema, $tables, $only, (int)$calls, isset($row[7]) ? (int)$row[7] : null);
				// Inserts and replacements contribute maintenance work but have no lookup to propose.
				if (str_starts_with($sql, 'INSERT ') or str_starts_with($sql, 'REPLACE ')) {
					continue;
				}
			}
			// Do not count this command's own metadata queries.
			if (self::metadata($sql)) {
				continue;
			}
			$observed++;
			$shape = (new QueryShape())->parse($sql, $schema, $tables);
			[$paths, $probe] = $shape ?? [[], null];
			$hasPath = (bool)$paths;
			if (null !== $only) {
				$paths = array_intersect_key($paths, [$only => true]);
			}
			// Count a statement once, even if a join produces several suggestions or none.
			$bucket = match (true) {
				!$shape => 'unsupported',
				!$hasPath => 'noPath',
				!$paths => 'outsideTable',
				default => 'matched'
			};
			$coverage[$bucket]['digests']++;
			$coverage[$bucket]['executions'] += $calls;
			$coverage[$bucket]['examined'] += $examined;
			$coverage[$bucket]['totalMs'] += $time / 1e9;
			if (!$paths) {
				continue;
			}
			$matched++;
			$plan = null;
			if ($explain and $probe and ++$eligible <= self::PLAN_LIMIT) {
				// Include covered reads too, so another run can show the optimizer's choice after migration.
				$plan = count($probes) + 1;
				$probes[$plan] = [$probe, $calls, $time];
			}
			$candidates = [];
			foreach ($paths as $table => $variants) {
				if ($read) {
					$advice->read((string)$table, (int)$calls);
				}
				foreach ($variants as $path) {
					if (!$path or !($candidate = $this->candidate($tables[$table], $path, $covering))) {
						continue;
					}
					// Repeated UNION arms and equivalent equality orders share the statement counters.
					[$key, , $signature] = $candidate;
					$id = $shapes[$table . ':' . $signature] ??= $table . ':' . $key;
					$candidates[$id] ??= [$table, $candidate];
				}
			}
			foreach ($candidates as $id => [$table, [$key, $kind, , $lookup, $invisible]]) {
				$groups[$id] ??= compact('table', 'key', 'kind') + [
					'executions' => 0, 'reads' => 0, 'readRows' => 0, 'examined' => 0, 'sent' => 0,
					'noIndex' => 0, 'sortRows' => 0, 'totalMs' => 0
				];
				if ($invisible) {
					$groups[$id]['invisible'] = true;
				}
				if ($lookup) {
					// The same prefix can serve different filters and sorts. Check coverage for every use.
					[$fields, $covered] = $lookup;
					$length = count($fields);
					$lookups[$id][$length] ??= ['key' => implode(',', $fields), 'covered' => true, 'reads' => 0];
					if (!$covered) {
						$lookups[$id][$length]['covered'] = false;
					}
					$lookups[$id][$length]['reads'] += $calls;
				}
				if ($read) {
					$groups[$id]['reads'] += $calls;
					$groups[$id]['readRows'] += $sent;
				}
				if ('lookup' === $kind) {
					$groups[$id]['kind'] = $kind;
				}
				if ($plan) {
					$groups[$id]['planIds'][] = $plan;
				}
				$groups[$id]['executions'] += $calls;
				$groups[$id]['examined'] += $examined;
				$groups[$id]['sent'] += $sent;
				$groups[$id]['noIndex'] += $scans;
				$groups[$id]['sortRows'] += $sorted;
				$groups[$id]['totalMs'] += $time / 1e9;
			}
		}

		// Rank only after consuming all writes, regardless of digest order.
		$suggestions = [];
		foreach ($groups as $id => $item) {
			$suggestions[] = $advice->assess($item, $tables[$item['table']], $lookups[$id] ?? []);
		}
		$rank = ['low' => 0, 'medium' => 1, 'high' => 2];
		usort($suggestions, static fn(array $a, array $b): int =>
			($rank[$b['priority']] <=> $rank[$a['priority']])
				?: ($b['totalMs'] <=> $a['totalMs']) ?: ($b['examined'] <=> $a['examined'])
				?: ([$a['table'], $a['key']] <=> [$b['table'], $b['key']]));
		foreach ($suggestions as $i => $item) {
			$suggestions[$i]['totalMs'] = round($item['totalMs'], 3);
		}
		foreach ($coverage as $bucket => $counts) {
			$coverage[$bucket]['totalMs'] = round($counts['totalMs'], 3);
		}
		$result = compact('observed', 'matched', 'suggestions', 'coverage');
		if ($explain) {
			// MySQL must finish the unbuffered digest read before planning any SELECT.
			$result['plans'] = [];
			$result['omittedPlans'] = $eligible - count($probes);
			foreach ($probes as $id => [$probe, $calls, $time]) {
				$steps = $this->estimate($explain, $probe, $only);
				$result['plans'][] = [
					'id' => $id, 'shape' => LogBarSql::fingerprint($probe), 'synthetic' => true,
					'status' => $steps ? 'estimated' : 'unavailable',
					'executions' => (int)$calls, 'totalMs' => round($time / 1e9, 3), 'steps' => $steps
				];
			}
		}
		return $result;
	}

	/** Inspect a reconstructed SELECT only. Do not expose SQL, optimizer messages, references or values. */
	private function estimate(\PDO $db, string $probe, ?string $only): array {
		try {
			$steps = [];
			$rows = $db->query('EXPLAIN FORMAT=TRADITIONAL ' . $probe);
			while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
				if (!$row['table'] or (null !== $only and $only !== $row['table'])) {
					continue;
				}
				$extra = $row['Extra'] ?? '';
				$steps[] = [
					'table' => $row['table'], 'access' => $row['type'], 'key' => $row['key'],
					'estimatedRows' => null === $row['rows'] ? null : (int)$row['rows'],
					'filesort' => str_contains($extra, 'Using filesort'), 'temporary' => str_contains($extra, 'Using temporary')
				];
			}
			return $steps;
		} catch (\PDOException) {
			// Missing SELECT grants or concurrent schema changes do not invalidate digest evidence.
			return [];
		}
	}

	/** Group equality permutations and include at most two narrow projected columns on request. */
	private function candidate(array $data, array $path, bool $covering): ?array {
		[$equal, $tail, $select, $nulls] = $path;
		$fields = array_merge($equal, $tail);
		$extra = $covering && $tail ? array_values(array_diff($select, $fields)) : [];
		if ($extra and (count($extra) > 2 or !$this->narrow($data, array_merge($fields, $extra)))) {
			$extra = [];
		}
		$coverage = $this->coverage($data, $equal, $tail, $extra, $nulls);
		if ('visible' === $coverage) {
			return null;
		}
		$lookup = $extra ? [$fields, 'visible' === $this->coverage($data, $equal, $tail, [], $nulls)] : [];
		$fields = array_merge($fields, $extra);
		if (!$this->narrow($data, $fields)) {
			return null;
		}
		sort($equal);
		$signature = implode(',', $equal) . ':' . implode(',', $tail) . ':' . implode(',', $extra);
		return [implode(',', $fields), $extra ? 'covering' : 'lookup', $signature, $lookup, 'invisible' === $coverage];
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

	/** Prefer visible keys. An invisible match merits review before proposing another physical index. */
	private function coverage(array $data, array $equal, array $tail, array $extra, array $nulls): string {
		$primary = $data['indexes']['PRIMARY']['parts'] ?? [];
		$status = 'missing';
		foreach ($data['indexes'] as $index) {
			if (!in_array($index['type'], ['BTREE', 'HASH'], true)) {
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
			$unique = ($complete and $index['unique'] and !array_diff($columns, $equal) and !array_intersect($columns, $nulls));
			$hash = 'HASH' === $index['type'];
			// InnoDB secondary indexes include the primary key after their declared parts.
			if (!$hash and $complete and 'InnoDB' === $data['engine']) {
				foreach ($primary as [$column, $length, $order]) {
					if ($column and !$length and !in_array($column, $columns, true)) {
						$columns[] = $column;
						$directions[] = $order;
					}
				}
			}
			$n = count($equal);
			// BTREE accepts equality permutations followed by a range or a uniform sort direction.
			$matches = $hash
				? ($complete and !$tail and $n === count($columns) and !array_diff($equal, $columns))
				: (!array_diff($equal, array_slice($columns, 0, $n))
					and $tail === array_slice($columns, $n, count($tail))
					and count(array_unique(array_slice($directions, $n, count($tail)))) <= 1
					and !array_diff($extra, $columns));
			if ($unique or $matches) {
				if ($index['visible']) {
					return 'visible';
				}
				$status = 'invisible';
			}
		}
		return $status;
	}

}
