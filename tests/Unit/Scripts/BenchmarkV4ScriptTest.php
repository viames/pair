<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Scripts;

use Pair\Tests\Support\TestCase;

/** Exercise the real CLI without using host timings as test expectations. */
class BenchmarkV4ScriptTest extends TestCase {

	private string $directory;

	/** Isolate templates and reports from concurrent benchmark processes. */
	protected function setUp(): void {

		parent::setUp();
		$this->directory = TEMP_PATH . 'benchmarks-' . bin2hex(random_bytes(6));
		mkdir($this->directory, 0700);

	}

	/** Remove only fixtures owned by this test. */
	protected function tearDown(): void {

		$this->removeDirectory($this->directory);
		parent::tearDown();

	}

	/** Preserve the five migration lines, labels, units and iteration counts. */
	public function testLegacyTable(): void {

		$result = $this->runBenchmark();
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame('', $result['stderr']);
		$this->assertStringStartsWith("Pair v4 benchmarks\n==================\n", $result['stdout']);
		$this->assertSame(7, substr_count($result['stdout'], "\n"));

		foreach ([
			'bootstrap_minimal_v4_input' => 100000,
			'record_payload_v3_to_array' => 200000,
			'record_payload_v4_read_model' => 200000,
			'json_endpoint_v4_prepare' => 200000,
			'server_rendered_v4_page' => 20000
		] as $name => $count) {
			$pattern = '/^' . $name . '\s+total=\s*[0-9]+\.[0-9]{3}ms avg=\s*[0-9]+\.[0-9]{3}us iterations=' . $count . '$/m';
			$this->assertMatchesRegularExpression($pattern, $result['stdout']);
		}

	}

	/** Verify the schema, workloads, units and ordering of the measured percentiles. */
	public function testReport(): void {

		$report = $this->report();
		$this->assertSame(1, $report['version']);
		$this->assertSame(3, $report['samples']);
		$this->assertSame(PHP_VERSION, $report['environment']['php']);
		$this->assertCount(9, $report['scenarios']);
		foreach (['orm_hydrate_row', 'orm_compile_select', 'collection_filter_100', 'adapter_lookup'] as $name) {
			$this->assertArrayHasKey($name, $report['scenarios']);
		}
		foreach ($report['scenarios'] as $result) {
			$this->assertSame(100, $result['iterations']);
			$this->assertGreaterThan(0, $result['medianUs']);
			$this->assertGreaterThanOrEqual($result['medianUs'], $result['p95Us']);
			$this->assertGreaterThanOrEqual(0, $result['peakBytes']);
			$this->assertEqualsWithDelta(1e6, $result['medianUs'] * $result['opsPerSecond'], 0.001);
			$this->assertArrayNotHasKey('changePercent', $result);
		}

	}

	/** Use synthetic medians to force a deterministic improvement and one regression. */
	public function testComparison(): void {

		$report = $this->report();
		foreach ($report['scenarios'] as $name => $result) {
			$report['scenarios'][$name]['medianUs'] = 1e9;
		}

		$option = $this->reference($report);
		$pass = $this->runBenchmark('--quick', $option, '--threshold=10');
		$this->assertSame(0, $pass['exitCode'], $pass['stderr']);
		$this->assertStringContainsString('Change', $pass['stdout']);

		$report['scenarios']['orm_hydrate_row']['medianUs'] = 1e-9;
		$option = $this->reference($report);
		$info = $this->runBenchmark('--quick', '--json', $option);
		$this->assertSame(0, $info['exitCode'], $info['stderr']);
		$this->assertSame('', $info['stderr']);

		$fail = $this->runBenchmark('--quick', '--json', $option, '--threshold=10');
		$this->assertSame(2, $fail['exitCode']);
		$this->assertStringContainsString('orm_hydrate_row', $fail['stderr']);
		$compared = json_decode($fail['stdout'], true, flags: JSON_THROW_ON_ERROR);
		$this->assertGreaterThan(10, $compared['scenarios']['orm_hydrate_row']['changePercent']);
		$this->assertLessThan(0, $compared['scenarios']['adapter_lookup']['changePercent']);

	}

	/** Fail closed on incompatible runs, incomplete reports and zero denominators. */
	public function testInvalidReference(): void {

		$report = $this->report();
		$this->assertInvalid($this->reference(['version' => 0] + $report));
		$this->assertInvalid($this->reference(['environment' => []] + $report));
		$this->assertInvalid($this->reference(['samples' => 21] + $report));
		$report['scenarios']['adapter_lookup']['iterations']++;
		$this->assertInvalid($this->reference($report));
		$report['scenarios']['adapter_lookup']['iterations']--;
		$report['scenarios']['adapter_lookup']['medianUs'] = 0;
		$this->assertInvalid($this->reference($report));
		unset($report['scenarios']['adapter_lookup']);
		$this->assertInvalid($this->reference($report));
		file_put_contents($this->directory . '/broken.json', '{');
		$this->assertInvalid('--compare=' . $this->directory . '/broken.json');
		$this->assertInvalid('--compare=' . $this->directory . '/missing.json');

	}

	/** A typo must never silently turn off the regression threshold. */
	public function testInvalidOptions(): void {

		foreach (['--unknown', '--threshold=10', '--threshold=-1', '--threshold=NaN', '--quick', '--json=0'] as $option) {
			$this->assertInvalid($option);
		}

	}

	/** Capture a report in a short isolated run. */
	private function report(): array {

		$result = $this->runBenchmark('--suite', '--quick', '--json');
		$this->assertSame(0, $result['exitCode'], $result['stderr']);
		$this->assertSame('', $result['stderr']);
		return json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);

	}

	/** Write a local fixture and return the argument that selects it. */
	private function reference(array $report): string {

		$file = $this->directory . '/reference.json';
		file_put_contents($file, json_encode($report, JSON_THROW_ON_ERROR));
		return '--compare=' . $file;

	}

	/** Invalid input must be distinct from a measured slowdown. */
	private function assertInvalid(string $option): void {

		$result = $this->runBenchmark('--quick', $option);
		$this->assertSame(1, $result['exitCode'], $option);
		$this->assertNotSame('', $result['stderr']);
		$this->assertSame('', $result['stdout']);

	}

	/**
	 * Execute the real entry point using the current PHP binary.
	 *
	 * @return array{stdout: string, stderr: string, exitCode: int}
	 */
	private function runBenchmark(string ...$arguments): array {

		$command = [PHP_BINARY, '-d', 'sys_temp_dir=' . $this->directory, 'scripts/benchmark-v4.php', ...$arguments];
		$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 3));
		if (!is_resource($process)) {
			$this->fail('Unable to start benchmark process.');
		}

		$stdout = stream_get_contents($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$exitCode = proc_close($process);
		$this->assertSame([], glob($this->directory . '/pair-benchmark-layout-*'));
		return compact('stdout', 'stderr', 'exitCode');

	}

}
