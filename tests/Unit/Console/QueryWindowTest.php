<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Console;

use Pair\Console\QueryWindow;
use Pair\Tests\Support\TestCase;

/** Exercise adjacent counter intervals with fixed times and no database connection. */
final class QueryWindowTest extends TestCase {

	private const SQL = 'SELECT id FROM private_orders WHERE tenant_id = ?';
	private string $folder;

	/** Isolate checkpoint files even when running several suites in parallel. */
	protected function setUp(): void {
		parent::setUp();
		$this->folder = TEMP_PATH . 'pair-window-' . bin2hex(random_bytes(6)) . '/';
		mkdir($this->folder, 0700, true);
	}

	/** Remove only files created by this test. */
	protected function tearDown(): void {
		$this->removeDirectory($this->folder);
		parent::tearDown();
	}

	/** Return Performance Schema rows with a stable identity across captures. */
	private function row(int $calls, int $examined, int $time): array {
		return [self::SQL, $calls, $examined, $calls, 0, 0, $time, 0, 'digest-id', '1.000000'];
	}

	/** Use a controlled server clock in each capture. */
	private function window(int $seconds, array $rows): QueryWindow {
		$window = new QueryWindow(hash('sha256', 'shop'), $seconds * 1000000);
		$window->capture($rows);
		return $window;
	}

	/** Assert a specific diagnostic for an expected refusal, with no silent fallback to cumulative counts. */
	private function rejects(callable $run, string $reason = 'snapshot'): void {
		try {
			$run();
			$this->fail('Invalid snapshot accepted');
		} catch (\InvalidArgumentException $error) {
			$this->assertStringContainsString($reason, $error->getMessage());
		}
	}

	/** Subtract before computing means and rates. A new digest starts from zero. */
	public function testPeriods(): void {
		$a = $this->folder . 'a.json';
		$b = $this->folder . 'b.json';
		$this->window(1, [$this->row(90, 900, 9000000000)])->save($a);
		$this->window(6, [$this->row(100, 1000, 11000000000)])->save($b);
		$write = ['INSERT INTO private_orders VALUES (...)', 3, 0, 0, 0, 0, 6000000000, null, 'insert-id', '7.000000'];
		$end = $this->window(16, [
			$this->row(115, 1045, 12500000000), $write,
			['SELECT * FROM `information_schema` . `tables`', 8, 999, 1, 0, 0, 2000, 0, 'metadata', '4.000000']
		]);
		$middle = $end->before($b);
		[$rows, $second] = $end->rows($middle);
		[$prior, $first] = $middle->rows($middle->before($a));
		$this->assertSame([[self::SQL, 10, 100, 10, 0, 0, 2000000000, 0]], $prior);
		$this->assertSame([[self::SQL, 15, 45, 15, 0, 0, 1500000000, 0], array_slice($write, 0, 8)], $rows);
		$this->assertSame(5.0, $first['seconds']);
		$this->assertSame(10.0, $second['seconds']);
		$this->assertSame(1.5, $second['reads']['perSecond']);
		$this->assertSame(0.1, $second['reads']['avgMs']);
		$this->assertSame(3, $second['writes']['executions']);
		$this->assertNull($first['writes']['avgMs']);
		$comparison = QueryWindow::compare(['interval' => $second, 'suggestions' => []],
			['interval' => $first, 'suggestions' => []]);
		$this->assertSame(['perSecond' => -0.5, 'avgMs' => -0.1, 'avgExamined' => -7.0], $comparison['change']['reads']);
		$this->assertSame(0.3, $comparison['change']['writes']['perSecond']);
		$this->assertNull($comparison['change']['writes']['avgMs']);
	}

	/** Save private counters only and reject another source, invalid chronology, paths or an overwrite. */
	public function testFiles(): void {
		$file = $this->folder . 'a.json';
		$row = $this->row(3, 1000, 300000000);
		$first = $this->window(1, [$row]);
		$first->save($file);
		$raw = file_get_contents($file);
		foreach (['private_orders', 'tenant_id', 'shop', 'SELECT', 'digest-id', '1.000000'] as $name) {
			$this->assertStringNotContainsString($name, $raw);
		}
		if ('Windows' !== PHP_OS_FAMILY) {
			$this->assertSame(0600, fileperms($file) & 0777);
		}
		$this->rejects(static fn() => $first->save($file));
		$this->assertSame($raw, file_get_contents($file));
		$this->rejects(static fn() => $first->save('php://memory'));
		$this->rejects(static fn() => $first->before($file));
		$this->rejects(static fn() => (new QueryWindow('other', 2000000))->before($file));
		$next = $this->window(2, [$row]);
		$this->rejects(static fn() => $next->before('file://' . $file));
		[$rows, $interval] = $next->rows($next->before($file));
		$this->assertSame([], $rows);
		$this->assertSame(0, $interval['reads']['executions']);
		$this->assertNull($interval['reads']['avgExamined']);
	}

	/** Detect loss, replacement or regression, including resets followed by a busier workload. */
	public function testContinuity(): void {
		$file = $this->folder . 'a.json';
		$first = $this->row(2, 1000, 2000);
		$this->window(1, [$first])->save($file);
		$regrown = $this->row(20, 2000, 4000);
		$regrown[9] = '1.500000';
		$unknown = $first;
		$unknown[7] = null;
		foreach ([[], [$regrown], [$unknown], [$this->row(1, 2000, 3000)], [$this->row(4, 100, 3000)],
			[$this->row(4, 2000, 1000)], [$this->row(2, 1000, 2001)]] as $rows) {
			$next = $this->window(2, $rows);
			$this->rejects(static fn() => $next->rows($next->before($file)), 'new snapshot series');
		}
		$this->rejects(fn() => $this->window(2, [$first, $first]), 'new snapshot series');
		$first[6] = '18446744073709551615';
		$this->rejects(fn() => $this->window(2, [$first]), 'exact workload counters');
	}

	/** Do not accept malformed, oversized or non-integral checkpoint data. */
	public function testMalformed(): void {
		$file = $this->folder . 'case.json';
		$row = $this->row(1, 10, 1000);
		$this->window(1, [$row])->save($file);
		$data = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
		$id = array_key_first($data['counts']);
		$next = $this->window(2, [$row]);
		foreach (['version' => 2, 'time' => '1', 'sql' => self::SQL, 'counts' => 'invalid'] as $key => $value) {
			file_put_contents($file, json_encode([$key => $value] + $data, JSON_THROW_ON_ERROR));
			$this->rejects(static fn() => $next->before($file), 'Invalid');
		}
		foreach ([[], 'invalid', [1, 10, 1, 0, 0, -1, 0], [1, 10, 1, 0, 0, 1.1, 0], [1, 10, null, 0, 0, 0, null]] as $counts) {
			$data['counts'][$id] = $counts;
			file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR));
			$this->rejects(static fn() => $next->before($file), 'Invalid');
		}
		foreach (['{', 'null', str_repeat(' ', 4194305)] as $raw) {
			file_put_contents($file, $raw);
			$this->rejects(static fn() => $next->before($file), 'Invalid');
		}
	}

}
