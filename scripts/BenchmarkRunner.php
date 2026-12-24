<?php

declare(strict_types=1);

/**
 * CLI measurements for the framework checkout and the packaged v4 helper.
 *
 * @internal
 * @phpstan-type Scenario array{iterations: int, run: Closure}
 */
final class BenchmarkRunner {

	/** Bump this when changing a workload or the measurement protocol. */
	private const VERSION = 1;

	/**
	 * Preserve the single-pass migration table when invoked without arguments.
	 *
	 * @param array<string, Scenario> $scenarios
	 * @param list<string> $arguments
	 */
	public static function run(array $scenarios, array $arguments): int {

		if (!$arguments) {
			print "Pair v4 benchmarks\n==================\n";
			foreach ($scenarios as $name => $scenario) {
				$count = $scenario['iterations'];
				$ns = self::time($scenario['run'], $count);
				printf("%-28s total=%8.3fms avg=%8.3fus iterations=%d\n", $name, $ns / 1e6, $ns / $count / 1000, $count);
			}
			return 0;
		}

		$options = self::options($arguments);
		$quick = isset($options['--quick']);
		// Use a single workload plan for both timing and reference validation.
		foreach ($scenarios as $name => $scenario) {
			$scenarios[$name]['iterations'] = $quick ? 100 : intdiv($scenario['iterations'], 20);
		}
		$report = [
			'version' => self::VERSION,
			'environment' => self::environment(),
			'samples' => $quick ? 3 : 21,
			'scenarios' => []
		];
		$reference = isset($options['--compare']) ? self::reference($options['--compare'], $report, $scenarios) : null;
		$limit = isset($options['--threshold']) ? (float)$options['--threshold'] : null;
		$failed = false;

		foreach ($scenarios as $name => $scenario) {
			$result = self::measure($scenario['run'], $scenario['iterations'], $report['samples']);
			if (null !== $reference) {
				$previous = $reference[$name]['medianUs'];
				$delta = 100 * ($result['medianUs'] - $previous) / $previous;
				$result['changePercent'] = $delta;
				if (null !== $limit and $delta > $limit) {
					$failed = true;
					fwrite(STDERR, sprintf("%s exceeded the %.2f%% threshold (+%.2f%%).\n", $name, $limit, $delta));
				}
			}
			$report['scenarios'][$name] = $result;
		}

		if (isset($options['--json'])) {
			print json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
		} else {
			self::table($report);
		}

		return $failed ? 2 : 0;

	}

	/** Parse only explicit flags. Reject ambiguous comparisons before running any timings. */
	private static function options(array $arguments): array {

		$options = [];
		foreach ($arguments as $argument) {
			[$key, $value] = array_pad(explode('=', $argument, 2), 2, null);
			$valid = match ($key) {
				'--suite', '--quick', '--json' => null === $value,
				'--compare' => null !== $value and '' !== trim($value),
				'--threshold' => is_numeric($value) and is_finite((float)$value) and (float)$value >= 0,
				default => false
			};
			if (!$valid or isset($options[$key])) {
				throw new InvalidArgumentException('Invalid or duplicate option. Use --suite [--quick] [--json] [--compare=FILE [--threshold=PERCENT]].');
			}
			$options[$key] = $value ?? true;
		}

		if (isset($options['--threshold']) and !isset($options['--compare'])) {
			throw new InvalidArgumentException('--threshold requires --compare=FILE.');
		}

		return $options;

	}

	/** Record factors that change the cost of the same workload. */
	private static function environment(): array {

		$opcache = function_exists('opcache_get_status') ? opcache_get_status(false) : false;

		return [
			'php' => PHP_VERSION,
			'os' => PHP_OS_FAMILY,
			'architecture' => php_uname('m'),
			'opcache' => $opcache['opcache_enabled'] ?? false,
			'jit' => $opcache['jit']['on'] ?? false,
			'xdebug' => function_exists('xdebug_info') ? xdebug_info('mode') : []
		];

	}

	/** Validate the entire reference before reporting any timing differences. */
	private static function reference(string $path, array $report, array $scenarios): array {

		$file = realpath($path);
		if (!$file or !is_file($file) or !is_readable($file) or filesize($file) > 1024 * 1024) {
			throw new InvalidArgumentException('Expected a readable local JSON report up to 1 MiB.');
		}

		$data = json_decode((string)file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
		foreach (['version', 'environment', 'samples'] as $key) {
			if (($data[$key] ?? null) !== $report[$key]) {
				throw new InvalidArgumentException('Incompatible benchmark ' . $key . '.');
			}
		}

		$results = $data['scenarios'] ?? null;
		if (!is_array($results) or count($results) !== count($scenarios)) {
			throw new InvalidArgumentException('Incompatible benchmark scenarios.');
		}

		foreach ($scenarios as $name => $scenario) {
			$median = $results[$name]['medianUs'] ?? null;
			if (($results[$name]['iterations'] ?? null) !== $scenario['iterations']
				or (!is_float($median) and !is_int($median)) or !is_finite($median) or $median <= 0) {
				throw new InvalidArgumentException('Invalid reference for ' . $name . '.');
			}
		}

		return $results;

	}

	/** Measure a batch with a monotonic clock and no I/O from the harness. */
	private static function time(Closure $operation, int $count): int {

		$start = hrtime(true);
		for ($i = 0; $i < $count; $i++) {
			$operation();
		}
		return hrtime(true) - $start;

	}

	/** Exclude warm-up. Percentiles use the mean operation time of each batch. */
	private static function measure(Closure $operation, int $count, int $samples): array {

		self::time($operation, $count);
		$times = [];
		$peak = 0;

		for ($i = 0; $i < $samples; $i++) {
			memory_reset_peak_usage();
			$start = memory_get_usage();
			$elapsed = self::time($operation, $count);
			$peak = max($peak, memory_get_peak_usage() - $start);
			$times[] = $elapsed / $count / 1000;
		}

		sort($times, SORT_NUMERIC);
		$median = $times[intdiv($samples, 2)];
		if ($median <= 0) {
			throw new RuntimeException('Insufficient timer resolution.');
		}

		return [
			'iterations' => $count,
			'medianUs' => $median,
			'p95Us' => $times[(int)ceil($samples * 0.95) - 1],
			'opsPerSecond' => 1e6 / $median,
			'peakBytes' => $peak
		];

	}

	/** Print the same measurements as the JSON report in a compact table. */
	private static function table(array $report): void {

		printf("Pair benchmarks | PHP %s | %d samples | times in us/op\n", PHP_VERSION, $report['samples']);
		printf("%-30s %10s %10s %12s %10s %10s %10s\n", 'Scenario', 'Median', 'p95', 'Ops/sec', 'Peak B', 'Iterations', 'Change');
		foreach ($report['scenarios'] as $name => $result) {
			printf("%-30s %10.3f %10.3f %12.0f %10d %10d %10s\n",
				$name, $result['medianUs'], $result['p95Us'], $result['opsPerSecond'], $result['peakBytes'],
				$result['iterations'], isset($result['changePercent']) ? sprintf('%+.2f%%', $result['changePercent']) : '-');
		}

	}

}
