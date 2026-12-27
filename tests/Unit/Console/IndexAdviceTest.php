<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Console;

use Pair\Console\IndexSize;
use Pair\Console\QueryWorkload;
use Pair\Tests\Support\TestCase;

/** Exercise the workload ranking and storage model without relying on wall time or optimizer choices. */
final class IndexAdviceTest extends TestCase {

	private const RECENT = 'SELECT id , cents FROM orders WHERE tenant_id = ? ORDER BY created_at DESC LIMIT ?';

	/** Supply the same metadata as the workload query on an InnoDB table. */
	private function table(bool $indexed = false): array {
		$columns = array_fill_keys(['tenant_id', 'id', 'cents', 'note'], ['int', null]);
		$columns['status'] = ['varchar', 32, 128, 'YES'];
		$columns['created_at'] = ['datetime', null, null, 'NO', null, null, 0];
		$index = ['type' => 'BTREE', 'visible' => true];
		$indexes['PRIMARY'] = $index + ['unique' => true, 'parts' => [['id', null, 'A']]];
		if ($indexed) {
			$indexes['recent'] = $index + ['unique' => false, 'parts' => [['tenant_id', null, 'A'], ['created_at', null, 'A']]];
		}
		return compact('columns', 'indexes') + ['engine' => 'InnoDB', 'rows' => 100000, 'pageSize' => 16384];
	}

	/** Feed counters in digest order. No row samples are required. */
	private function analyze(array $rows, bool $covering = false, bool $indexed = false): array {
		$tables = ['orders' => $this->table($indexed), 'users' => $this->table()];
		return (new QueryWorkload())->analyze('shop', $tables, $rows, $covering, 'orders')['suggestions'];
	}

	/** Do not demote selective results that require a scan. Apply timing within each priority. */
	public function testRanking(): void {
		$items = $this->analyze([
			['SELECT id FROM orders WHERE status = ?', 100, 600, 300, 0, 0, 9000000000],
			['SELECT id FROM orders WHERE cents = ? LIMIT ?', 10, 10000, 10, 10, 0, 1000000000],
			['SELECT COUNT ( * ) FROM orders WHERE note = ?', 30, 3000, 30, 0, 0, 2000000000],
			[self::RECENT, 20, 400, 400, 0, 10, 3000000000],
		]);
		$this->assertSame(['note', 'cents', 'tenant_id,created_at', 'status'], array_column($items, 'key'));
		$this->assertSame(['high', 'high', 'medium', 'low'], array_column($items, 'priority'));
		$this->assertSame(['small-result'], $items[3]['warnings']);
		$this->assertSame(6.0, $items[3]['avgExamined']);
		$this->assertSame(3.0, $items[3]['avgReturned']);
		$this->assertSame(160, $items[0]['activity']['select']);
		$this->assertArrayNotHasKey('comparisons', $items[2]);
	}

	/** Count target statements once and exclude cross-schema, ambiguous and unrelated tables. */
	public function testWrites(): void {
		$rows = [
			[self::RECENT, 20, 10000, 400, 0, 0, 100, 0],
			['SELECT id FROM orders WHERE id = ?', 5, 5, 5, 0, 0, 10, 0],
			['INSERT IGNORE INTO `shop` . `orders` VALUES (...)', 3, 0, 0, 0, 0, 10, 6],
			['REPLACE INTO orders VALUES (...)', 2, 0, 0, 0, 0, 10, 4],
			['UPDATE orders SET tenant_id = ? , created_at = ? WHERE id = ?', 3, 3, 0, 0, 0, 10, 3],
			['UPDATE orders AS o SET o . note = CONCAT ( ? , REPEAT (...) ) WHERE o . id = ?', 40, 40, 0, 0, 0, 10, 40],
			['UPDATE orders SET id = ? WHERE id = ?', 1, 1, 0, 0, 0, 10, 1],
			['DELETE FROM shop . orders WHERE id = ?', 1, 1, 0, 0, 0, 10, 0],
			['DELETE orders FROM users orders WHERE orders.id = ?', 55, 55, 0, 0, 0, 10, 55],
			['INSERT INTO elsewhere.orders VALUES (...)', 77, 0, 0, 0, 0, 10, 77],
			['UPDATE users SET id = ?', 11, 11, 0, 0, 0, 10, 11],
		];
		[$item] = $this->analyze($rows);
		$this->assertSame([$item], $this->analyze(array_reverse($rows)));
		$this->assertSame(['insert' => 3, 'replace' => 2, 'update' => 44, 'delete' => 1,
			'affectedRows' => 54, 'select' => 25, 'writes' => 50], $item['activity']);
		$this->assertSame(10, $item['keyWrites']);
		$this->assertSame(14, $item['keyRows']);
		$this->assertSame('high', $item['priority']);
		$this->assertSame(['frequent-writes', 'frequent-updates'], $item['warnings']);
	}

	/** Include potential changes to generated columns and automatic timestamps outside the SET list. */
	public function testImplicit(): void {
		$table = $this->table();
		$table['implicit']['created_at'] = true;
		$report = (new QueryWorkload())->analyze('shop', ['orders' => $table], [
			[self::RECENT, 20, 2000, 400, 0, 0, 100, 0],
			['UPDATE orders SET note = ? WHERE id = ?', 20, 20, 0, 0, 0, 10, 20],
		], false);
		$this->assertSame(20, $report['suggestions'][0]['keyWrites']);
		$this->assertSame(20, $report['suggestions'][0]['keyRows']);
	}

	/** A write-heavy key or a large batch can demote a candidate even on a read-heavy table. */
	public function testBatches(): void {
		$read = [self::RECENT, 20, 2000, 400, 0, 0, 100, 0];
		$other = ['SELECT id FROM orders WHERE id = ?', 500, 500, 500, 0, 0, 10, 0];
		[$batch] = $this->analyze([$read, $other, ['INSERT INTO orders SELECT * FROM users', 1, 3000, 0, 0, 0, 10, 3000]]);
		$this->assertSame('medium', $batch['priority']);
		$this->assertSame(['bulk-writes'], $batch['warnings']);
		[$limited] = $this->analyze([$read, $other, ['UPDATE orders SET unknown_field = ? WHERE id = ?', 20, 20, 0, 0, 0, 10]]);
		$this->assertSame(['frequent-key-writes'], $limited['warnings']);
		$this->assertSame('medium', $limited['priority']);
		$this->assertNull($limited['activity']['affectedRows']);
		$this->assertNull($limited['keyRows']);
		$this->assertStringNotContainsString('unknown_field', json_encode($limited, JSON_THROW_ON_ERROR));
		[$write] = $this->analyze([['DELETE FROM orders WHERE cents = ?', 5, 10, 0, 0, 0, 10, 2]]);
		$this->assertNull($write['avgReturned']);
		$this->assertSame('medium', $write['priority']);
	}

	/** Price two alternatives when neither exists and charge the full new index if the lookup exists. */
	public function testAlternatives(): void {
		$read = [self::RECENT, 20, 2000, 400, 0, 0, 100, 0];
		$update = ['UPDATE orders SET cents = cents + ? WHERE id BETWEEN ? AND ?', 1, 100, 0, 0, 0, 10, 100];
		[$item] = $this->analyze([$read], true);
		$comparison = $item['comparisons'][0];
		$this->assertSame('test-covering', $comparison['preference']);
		$this->assertFalse($comparison['lookup']['covered']);
		$this->assertSame('tenant_id,created_at', $comparison['lookup']['key']);
		$this->assertSame(20, $comparison['projectionReads']);
		$this->assertSame($item['size']['estimatedBytes'] - $comparison['lookup']['size']['estimatedBytes'], $comparison['extraBytes']);
		$this->assertGreaterThan(0, $comparison['extraBytes']);
		$this->assertSame([], $this->analyze([$read, $update], false, true));
		[$item] = $this->analyze([$read, $update], true, true);
		$comparison = $item['comparisons'][0];
		$this->assertTrue($comparison['lookup']['covered']);
		$this->assertSame(0, $comparison['lookup']['additionalBytes']);
		$this->assertSame($item['size']['estimatedBytes'], $comparison['extraBytes']);
		$this->assertSame(1, $comparison['extraWrites']);
		$this->assertSame(100, $comparison['extraRows']);
		$this->assertSame('lookup', $comparison['preference']);
		[$cheap] = $this->analyze([[self::RECENT, 20, 60, 40, 0, 0, 10]], true);
		$this->assertSame('defer', $cheap['comparisons'][0]['preference']);
	}

	/** Different uses of the same column sequence can share a physical key. */
	public function testProjection(): void {
		[$item] = $this->analyze([
			[self::RECENT, 12, 2400, 240, 0, 0, 10],
			['SELECT * FROM orders WHERE tenant_id = ? ORDER BY created_at DESC , cents DESC', 20, 4000, 400, 0, 0, 10],
			['UPDATE orders SET cents = ? WHERE id = ?', 15, 15, 0, 0, 0, 10],
		], true);
		$this->assertSame(32, $item['reads']);
		$this->assertSame(12, $item['comparisons'][0]['projectionReads']);
		$this->assertSame('lookup', $item['comparisons'][0]['preference']);
		$this->assertNull($item['comparisons'][0]['extraRows']);
	}

	/** A permuted index can cover two equalities but fail to serve one equality and a sort. */
	public function testMixedCoverage(): void {
		$table = $this->table();
		$table['indexes']['recent'] = ['visible' => true, 'unique' => false, 'type' => 'BTREE',
			'parts' => [['status', null, 'A'], ['tenant_id', null, 'A'], ['created_at', null, 'A']]];
		$rows = [
			['SELECT cents FROM orders WHERE tenant_id = ? AND status = ? ORDER BY created_at LIMIT ?', 5, 800, 100, 0, 0, 10],
			['SELECT cents FROM orders WHERE tenant_id = ? ORDER BY status , created_at LIMIT ?', 15, 2000, 300, 0, 0, 10],
		];
		foreach ([$rows, array_reverse($rows)] as $digests) {
			$report = (new QueryWorkload())->analyze('shop', ['orders' => $table], $digests, true);
			$comparison = $report['suggestions'][0]['comparisons'][0];
			$this->assertSame(20, $comparison['projectionReads']);
			$this->assertFalse($comparison['lookup']['covered']);
			$this->assertGreaterThan(0, $comparison['lookup']['additionalBytes']);
		}
	}

	/** Include the primary key once, a nullable bitmap, byte lengths and whole pages. */
	public function testSize(): void {
		$table = $this->table();
		$size = IndexSize::estimate($table, ['tenant_id']);
		$this->assertSame(IndexSize::estimate($table, ['tenant_id', 'id']), $size);
		$this->assertSame(115 * 16384, $size['estimatedBytes']);
		$this->assertSame($size['estimatedBytes'], $size['fullWidthBytes']);
		$variable = IndexSize::estimate($table, ['status']);
		$this->assertSame(222 * 16384, $variable['estimatedBytes']);
		$this->assertSame(1076 * 16384, $variable['fullWidthBytes']);
		$table['columns']['total'] = ['decimal', null, null, 'NO', 12, 2];
		$table['columns']['time'] = ['timestamp', null, null, 'NO', null, null, 6];
		$this->assertSame(184 * 16384, IndexSize::estimate($table, ['total', 'time'])['estimatedBytes']);
		foreach ([['engine' => 'MEMORY'], ['rows' => 0], ['indexes' => []], ['pageSize' => null]] as $missing) {
			$this->assertNull(IndexSize::estimate($missing + $table, ['tenant_id']));
		}
		$this->assertNull(IndexSize::estimate($table, ['missing']));
	}

}
