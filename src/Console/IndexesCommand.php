<?php

declare(strict_types=1);

namespace Pair\Console;

use Pair\Core\Env;

/** Read-only MySQL index diagnostics for developers and automation. */
final class IndexesCommand {

	private const USAGE = 'pair db:indexes [--path=/app] [--table=name [--columns=a,b]] [--workload [--covering] [--explain]'
		. ' [--snapshot=file] [--since=file [--compare=file]]] [--json|--sql] [--check]';

	/** Parse strict options before attempting to open a connection. */
	private function options(array $args): array {
		$options = [];
		foreach ($args as $argument) {
			[$key, $value] = array_pad(explode('=', $argument, 2), 2, null);
			if (isset($options[$key]) or !match ($key) {
				'--json', '--sql', '--check', '--workload', '--covering', '--explain' => null === $value,
				'--path' => '' !== (string)$value,
				'--snapshot', '--since', '--compare' => '' !== trim((string)$value) && !str_contains($value, '://'),
				'--table' => preg_match('/^[a-zA-Z0-9_]+$/D', (string)$value),
				'--columns' => preg_match('/^[a-zA-Z0-9_]+(?:,[a-zA-Z0-9_]+)*$/D', (string)$value),
				default => false
			}) {
				throw new \InvalidArgumentException(self::USAGE);
			}
			$options[$key] = $value ?? true;
		}
		if (isset($options['--json'], $options['--sql'])
			or (isset($options['--workload']) and (isset($options['--sql']) or isset($options['--columns'])))
			or (isset($options['--compare']) and !isset($options['--since']))
			or (!isset($options['--workload']) and (isset($options['--covering']) or isset($options['--explain'])
				or isset($options['--snapshot']) or isset($options['--since'])))
			or (isset($options['--columns'])
			and (!isset($options['--table']) or isset($options['--sql'])))) {
			throw new \InvalidArgumentException(self::USAGE);
		}
		return $options;
	}

	/** Isolate metadata reads from the web error logger and its database writes. */
	private function connection(string $path): \PDO {
		$root = realpath($path);
		if (!$root or !is_file($root . '/.env') or !is_readable($root . '/.env')
			or (defined('APPLICATION_PATH') and APPLICATION_PATH !== $root)) {
			throw new \InvalidArgumentException('Use --path to select an application with a readable .env.');
		}
		if (!defined('APPLICATION_PATH')) {
			define('APPLICATION_PATH', $root);
		}
		Env::load();
		foreach (['DB_HOST', 'DB_NAME', 'DB_USER'] as $setting) {
			if ('' === trim((string)Env::get($setting))) {
				throw new \InvalidArgumentException('Missing database configuration.');
			}
		}
		$dsn = 'mysql:host=' . Env::get('DB_HOST') . ';dbname=' . Env::get('DB_NAME') . ';charset=utf8mb4';
		$db = new \PDO($dsn, (string)Env::get('DB_USER'), (string)Env::get('DB_PASS'), [
			\PDO::ATTR_TIMEOUT => 5, \Pdo\Mysql::ATTR_MULTI_STATEMENTS => false
		]);
		$db->exec('START TRANSACTION READ ONLY');
		return $db;
	}

	/** Generate paired statements exclusively from the built-in policy. Never execute them. */
	private function report(array $tables, array $fields, IndexAudit $audit): array {
		$findings = $up = $down = [];
		foreach ($tables as $table => $data) {
			$forward = $reverse = [];
			foreach ($audit->findings((string)$table, $data, $fields) as $item) {
				[$action, $key, $reason] = $item;
				$findings[] = compact('table', 'action', 'key', 'reason');
				if ('review' === $action) {
					continue;
				}
				$add = "ADD INDEX `$key` ($item[3]) USING BTREE";
				$drop = "DROP INDEX `$key`";
				$forward[] = 'add' === $action ? $add : $drop;
				$reverse[] = 'add' === $action ? $drop : $add;
			}
			if ($forward) {
				$up[] = "ALTER TABLE `$table` " . implode(', ', $forward) . ';';
				$down[] = "ALTER TABLE `$table` " . implode(', ', $reverse) . ';';
			}
			unset($tables[$table]['columns']);
		}
		$down = array_reverse($down);
		return compact('tables', 'findings', 'up', 'down');
	}

	/** Keep workload suggestions out of both migration directions. */
	private function workload(\PDO $db, array $tables, array $options): array {
		$workload = (new QueryWorkload())->read($db, $tables, isset($options['--covering']),
			$options['--table'] ?? null, isset($options['--explain']), $options);
		if (!$workload['observed'] and !isset($options['--snapshot']) and !isset($options['--since'])) {
			throw new \InvalidArgumentException('No eligible digests in this database. Check collection and run application queries first.');
		}
		$findings = [];
		foreach ($workload['suggestions'] as $item) {
			$findings[] = [
				'table' => $item['table'], 'action' => 'review', 'key' => $item['key'],
				'reason' => sprintf('%s priority, %s, %d executions, %d rows examined, %.3f ms total',
					$item['priority'], $item['kind'], $item['executions'], $item['examined'], $item['totalMs'])
					. (isset($item['planIds']) ? ', plans ' . implode(',', $item['planIds']) : '')
			];
		}
		return compact('findings', 'workload') + ['up' => [], 'down' => []];
	}

	/** Format planning estimates without turning unavailable metadata into a zero cost. */
	private function space(?int $bytes): string {
		if (null === $bytes) {
			return 'unknown';
		}
		return $bytes < 1048576 ? sprintf('%d KiB', $bytes / 1024) : sprintf('%.2f MiB', $bytes / 1048576);
	}

	/** Show observed traffic separately from estimated size and alternative key costs. */
	private function advice(array $item): void {
		$activity = $item['activity'];
		$size = $item['size'];
		echo "    Table totals   SELECTs=$activity[select]  writes=$activity[writes]  updates=$activity[update]\n",
			"    This key       matching SELECTs=$item[reads]  potential writes=$item[keyWrites]  affected rows=",
			$item['keyRows'] ?? 'unknown', PHP_EOL;
		echo "    Averages       returned per SELECT=", $item['avgReturned'] ?? 'n/a',
			"  examined per execution=$item[avgExamined]\n";
		echo '    Estimated space ', $this->space($size['estimatedBytes'] ?? null);
		if ($size and $size['fullWidthBytes'] !== $size['estimatedBytes']) {
			echo ' (full width ', $this->space($size['fullWidthBytes']), ')';
		}
		echo $item['warnings'] ? '  [' . implode(', ', $item['warnings']) . ']' : '', PHP_EOL;
		if (in_array('invisible-index', $item['warnings'], true)) {
			echo "    Review the existing invisible index before adding a new key.\n";
		}
		foreach ($item['comparisons'] ?? [] as $comparison) {
			$base = $comparison['lookup'];
			echo "    Lookup $base[key] ", $base['covered'] ? '(already covered)' : '(candidate)',
				'  additional space=', $this->space($base['additionalBytes']), "  potential writes=$base[keyWrites]\n",
				"    Covering [$comparison[preference]]  matching SELECTs=$comparison[projectionReads]  extra space=",
				$this->space($comparison['extraBytes']), "  $comparison[extraWrites] more updates (",
				$comparison['extraRows'] ?? 'unknown', " rows)\n";
		}
	}

	/** Show rates and averages for each period, even when the current one is idle. */
	private function intervals(array $stats): void {
		foreach (['Previous' => $stats['comparison']['previous'] ?? null, 'Current' => $stats['interval']] as $name => $period) {
			if (!$period) {
				continue;
			}
			echo "$name schema interval (", $period['seconds'], " s)\n";
			foreach (['reads', 'writes'] as $kind) {
				$item = $period[$kind];
				echo "  $kind  executions=$item[executions]  rate=$item[perSecond]/s  mean ms=",
					$item['avgMs'] ?? 'n/a', '  mean rows examined=', $item['avgExamined'] ?? 'n/a', PHP_EOL;
			}
		}
		foreach ($stats['comparison']['keys'] ?? [] as $key) {
			echo "  $key[table]($key[key])  previous -> current  ",
				$key['previous']['priority'] ?? 'absent', ' -> ', $key['current']['priority'] ?? 'absent',
				'  executions/s ', $key['previous']['perSecond'] ?? '-', ' -> ', $key['current']['perSecond'] ?? '-', PHP_EOL;
		}
	}

	/** Label synthetic estimates separately from observed counters and flag missing plans. */
	private function plans(array $stats): void {
		echo "EXPLAIN with synthetic values for ", count($stats['plans']), " SELECTs, $stats[omittedPlans] omitted by limit.\n";
		foreach ($stats['plans'] as $plan) {
			echo "  Plan $plan[id] $plan[status] $plan[shape]\n";
			foreach ($plan['steps'] as $step) {
				echo "    $step[table] $step[access] key=", $step['key'] ?? 'none', ' rows=', $step['estimatedRows'] ?? '?',
					$step['filesort'] ? ' filesort' : '', $step['temporary'] ? ' temporary' : '', PHP_EOL;
			}
		}
	}

	/** Show key parts and their declared order, including hidden and partial indexes. */
	private function inventory(array $tables): void {
		foreach ($tables as $name => $table) {
			echo $name, ' (', $table['engine'], ') ', $table['indexBytes'] ?? '?', " index bytes\n";
			foreach ($table['indexes'] as $key => $index) {
				$parts = [];
				foreach ($index['parts'] as [$column, $length, $order]) {
					$parts[] = ($column ?? '<expression>') . ($length ? "($length)" : '') . ('D' === $order ? ' DESC' : '');
				}
				echo '  ', $key, ' ', $index['unique'] ? 'UNIQUE ' : '', $index['type'],
					' (', implode(', ', $parts), ')', $index['visible'] ? '' : ' INVISIBLE', PHP_EOL;
			}
		}
	}

	/** Print inventory, machine-readable results or a reviewable application migration. */
	public function run(array $args, string $directory): int {
		if (['--help'] === $args or ['-h'] === $args) {
			echo self::USAGE, "\nRead-only metadata check. --sql prints a plan. --check exits 2 on findings.\n";
			echo "--workload reviews Performance Schema digests without --sql or --columns.\n";
			echo "--snapshot=A saves counters in a new local file. Use --since=A --snapshot=B for the next interval.\n";
			echo "--since=B --compare=A compares A to B with B to now. Snapshots require DIGEST and FIRST_SEEN.\n";
			echo "Coverage counts matched executions, unsupported shapes, missing paths and other tables.\n";
			echo "Priorities weigh reads, writes and small results. Space is estimated. --covering compares alternative keys.\n";
			echo "--explain adds estimated SELECT plans using synthetic values. No queries are replayed.\n";
			return 0;
		}
		try {
			$options = $this->options($args);
			$audit = new IndexAudit();
			$db = $this->connection($options['--path'] ?? $directory);
			// Join predicates require metadata on both sides, even with a single target table.
			$only = $options['--table'] ?? null;
			$workload = isset($options['--workload']);
			$tables = $audit->inspect($db, $workload ? null : $only, $workload);
			if (!$tables or (isset($options['--workload'], $only) and !isset($tables[$only]))) {
				throw new \InvalidArgumentException('No matching tables visible.');
			}
			$fields = isset($options['--columns']) ? explode(',', $options['--columns']) : [];
			$report = isset($options['--workload'])
				? $this->workload($db, $tables, $options)
				: $this->report($tables, $fields, $audit);
			$db->rollBack();
			if (isset($options['--json'])) {
				echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
			} else if (isset($options['--sql'])) {
				echo "-- Review before running. Applies only to the inspected schema.\n";
				foreach ($report['findings'] as $finding) {
					if ('review' === $finding['action']) {
						fwrite(STDERR, "Some findings require manual review. See --json.\n");
						break;
					}
				}
				foreach ($report['up'] as $sql) {
					echo $sql, PHP_EOL;
				}
				foreach ($report['down'] as $sql) {
					echo '-- Undo ', $sql, PHP_EOL;
				}
			} else {
				if (isset($report['workload'])) {
					$stats = $report['workload'];
					if (isset($stats['interval'])) {
						$this->intervals($stats);
					}
					if (isset($options['--snapshot'])) {
						echo "Saved workload snapshot.\n";
					}
					echo "$stats[matched] matched out of $stats[observed] schema digests.\n";
					foreach ($stats['coverage'] as $bucket => $counts) {
						if ($counts['digests']) {
							echo "  $bucket  digests=$counts[digests]  executions=$counts[executions]  ",
								"examined=$counts[examined]  total=$counts[totalMs] ms\n";
						}
					}
					if (isset($stats['plans'])) {
						$this->plans($stats);
					}
				} else {
					$this->inventory($tables);
				}
				foreach ($report['findings'] as $i => $finding) {
					echo '  ', implode(' ', $finding), PHP_EOL;
					if (isset($report['workload'])) {
						$this->advice($report['workload']['suggestions'][$i]);
					}
				}
				$count = count($report['findings']);
				echo $count, 1 === $count ? ' finding' : ' findings', ". No changes applied.\n";
			}
			return isset($options['--check']) && $report['findings'] ? 2 : 0;
		} catch (\InvalidArgumentException $error) {
			fwrite(STDERR, $error->getMessage() . PHP_EOL);
		} catch (\Throwable) {
			fwrite(STDERR, "Cannot inspect MySQL metadata. Check configuration and privileges.\n");
		}
		return 1;
	}

}
