<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Compare cumulative Performance Schema counters at adjacent boundaries.
 * Only the live read supplies statement text. Files hold opaque IDs and counters.
 * @internal
 */
final class QueryWindow {

	private const MAX_BYTES = 4194304;
	private const INVALID = 'Invalid or incompatible workload snapshot. Use an earlier snapshot of the same database.';
	private const GAP = 'Workload counters changed or disappeared. Start a new snapshot series.';

	private array $counts = [];
	private array $queries = [];

	/** Bind every boundary to one server, database and server-clock instant in microseconds. */
	public function __construct(private string $source, private int $time) {}

	/** Require exact non-negative counters. The optional affected-row count may be unknown. */
	private function valid(mixed $values): bool {
		if (!is_array($values) or !array_is_list($values) or 7 !== count($values)) {
			return false;
		}
		foreach ($values as $i => $value) {
			if (6 === $i and null === $value) {
				continue;
			}
			if (!is_int($value) or $value < 0) {
				return false;
			}
		}
		return $values[0] > 0;
	}

	/** Include the first observation in the identity to catch regrown counters after a reset. */
	public function capture(iterable $rows): void {
		foreach ($rows as $row) {
			if (QueryWorkload::metadata($row[0])) {
				continue;
			}
			$counts = array_slice($row, 1, 7);
			if (empty($row[8]) or empty($row[9]) or !$this->valid($counts)) {
				throw new \InvalidArgumentException('Cannot capture exact workload counters.');
			}
			$id = hash('sha256', $row[8] . ':' . $row[9]);
			if (isset($this->counts[$id])) {
				throw new \InvalidArgumentException(self::GAP);
			}
			$this->counts[$id] = $counts;
			$this->queries[$id] = $row[0];
		}
	}

	/** Create a private local file exclusively. Never truncate an earlier boundary. */
	public function save(string $path): void {
		$data = json_encode(['version' => 1, 'source' => $this->source, 'time' => $this->time,
			'counts' => $this->counts], JSON_THROW_ON_ERROR);
		if (strlen($data) > self::MAX_BYTES or str_contains($path, '://')) {
			throw new \InvalidArgumentException('Use a local snapshot file of at most 4 MiB.');
		}
		$mask = umask(0077);
		try {
			$file = @fopen($path, 'xb');
		} finally {
			umask($mask);
		}
		if (!$file) {
			throw new \InvalidArgumentException('Choose a new writable local snapshot path.');
		}
		$written = @fwrite($file, $data);
		if (!@fclose($file) or $written !== strlen($data)) {
			throw new \InvalidArgumentException('Incomplete snapshot. Discard this file.');
		}
	}

	/** Validate scope, order and continuity before trusting any counter in the earlier file. */
	public function before(string $path): self {
		if (str_contains($path, '://') or is_link($path) or !is_file($path)) {
			throw new \InvalidArgumentException(self::INVALID);
		}
		$raw = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
		$data = $raw && strlen($raw) <= self::MAX_BYTES ? json_decode($raw, true, 5) : null;
		if (1 !== ($data['version'] ?? null) or 4 !== count($data) or $this->source !== ($data['source'] ?? null)
			or !is_int($data['time'] ?? null) or $data['time'] <= 0 or $data['time'] >= $this->time
			or !is_array($data['counts'] ?? null)) {
			throw new \InvalidArgumentException(self::INVALID);
		}
		$start = new self($this->source, $data['time']);
		foreach ($data['counts'] as $id => $counts) {
			if (!is_string($id) or !preg_match('/^[a-f0-9]{64}$/D', $id) or !$this->valid($counts)) {
				throw new \InvalidArgumentException(self::INVALID);
			}
			if (!isset($this->counts[$id])) {
				throw new \InvalidArgumentException(self::GAP);
			}
		}
		$start->counts = $data['counts'];
		$start->queries = $this->queries;
		return $start;
	}

	/** Subtract before ranking, including INSERT and REPLACE activity and already indexed queries. */
	public function rows(?self $start): array {
		$rows = [];
		$totals = ['reads' => [0, 0, 0], 'writes' => [0, 0, 0]];
		foreach ($this->counts as $id => $counts) {
			$base = $start->counts[$id] ?? null;
			if ($base) {
				foreach ($counts as $i => $value) {
					if ((null === $value) !== (null === $base[$i]) or $value < $base[$i]) {
						throw new \InvalidArgumentException(self::GAP);
					}
					if (null !== $value) {
						$counts[$i] -= $base[$i];
					}
				}
			}
			if (!$counts[0]) {
				// A partial counter update cannot be assigned to any completed execution.
				if (array_sum($counts)) {
					throw new \InvalidArgumentException(self::GAP);
				}
				continue;
			}
			$sql = $this->queries[$id];
			$rows[] = [$sql, ...$counts];
			$kind = str_starts_with($sql, 'SELECT ') ? 'reads' : 'writes';
			$totals[$kind][0] += $counts[0];
			$totals[$kind][1] += $counts[1];
			$totals[$kind][2] += $counts[5];
		}
		if (!$start) {
			return [$rows, null];
		}
		$seconds = ($this->time - $start->time) / 1e6;
		$interval = ['fromUs' => $start->time, 'toUs' => $this->time, 'seconds' => $seconds];
		foreach ($totals as $kind => [$executions, $examined, $wait]) {
			$interval[$kind] = compact('executions', 'examined') + [
				'perSecond' => round($executions / $seconds, 6), 'totalMs' => round($wait / 1e9, 3),
				'avgMs' => $executions ? round($wait / 1e9 / $executions, 6) : null,
				'avgExamined' => $executions ? round($examined / $executions, 3) : null
			];
		}
		return [$rows, $interval];
	}

	/** Normalize unequal durations and keep past-only advice out of current findings. */
	public static function compare(array $current, array $prior): array {
		$previous = $prior['interval'];
		$change = $keys = [];
		foreach (['reads', 'writes'] as $kind) {
			foreach (['perSecond', 'avgMs', 'avgExamined'] as $metric) {
				$a = $previous[$kind][$metric];
				$b = $current['interval'][$kind][$metric];
				$change[$kind][$metric] = null === $a || null === $b ? null : round($b - $a, 6);
			}
		}
		foreach (['previous' => $prior, 'current' => $current] as $side => $report) {
			foreach ($report['suggestions'] as $item) {
				$id = $item['table'] . ':' . $item['key'];
				$keys[$id] ??= ['table' => $item['table'], 'key' => $item['key'], 'previous' => null, 'current' => null];
				$keys[$id][$side] = [
					'priority' => $item['priority'], 'executions' => $item['executions'],
					'perSecond' => round($item['executions'] / $report['interval']['seconds'], 6),
					'avgExamined' => $item['avgExamined'], 'keyWrites' => $item['keyWrites']
				];
			}
		}
		return compact('previous', 'change') + ['keys' => array_values($keys)];
	}

}
