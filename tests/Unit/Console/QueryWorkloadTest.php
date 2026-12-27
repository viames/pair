<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Console;

use Pair\Console\QueryWorkload;
use Pair\Tests\Support\TestCase;

/** Normalized shapes seen in MySQL Performance Schema, without access to a server. */
final class QueryWorkloadTest extends TestCase {

	/** Feed the analyzer realistic key metadata and statement summary counters. */
	private function runShapes(array $statements, array $indexes = [], bool $covering = false): array {
		$columns = array_fill_keys(['tenant_id', 'user_id', 'id', 'cents'], ['int', null]);
		$columns['status'] = ['varchar', 30];
		$columns['created_at'] = ['datetime', null];
		$columns['memo'] = ['text', 65535];
		$indexes['PRIMARY'] = $this->key(['id'], true);
		$table = compact('columns', 'indexes') + ['engine' => 'InnoDB'];
		$rows = [];
		foreach ($statements as $i => $statement) {
			$rows[] = [$statement, 10, 3000, 20, 7, 42, ($i + 1) * 1000000000];
		}
		return (new QueryWorkload())->analyze('shop', ['orders' => $table], $rows, $covering);
	}

	/** Build the same ordered index metadata returned by IndexAudit. */
	private function key(array $fields, bool $unique = false): array {
		$parts = array_map(static fn(string $column): array => [$column, null, 'A'], $fields);
		return compact('unique', 'parts') + ['type' => 'BTREE', 'visible' => true];
	}

	/** Consolidate equalities across aliases and SQL operations, then prioritize cumulative time. */
	public function testWorkload(): void {
		$result = $this->runShapes([
			'SELECT * FROM `orders` WHERE `tenant_id` = ? AND STATUS = ?',
			'UPDATE `orders` SET `cents` = ? WHERE STATUS = ? AND `tenant_id` = ?',
			'DELETE FROM `orders` WHERE STATUS = ? AND `tenant_id` = ?',
			'SELECT `o` . `id` FROM `shop` . `orders` AS `o` WHERE ( `o` . `user_id` = ? AND `o` . `created_at` >= ? ) ORDER BY `o` . `created_at` DESC LIMIT ? OFFSET ?',
		]);
		$this->assertSame(4, $result['matched']);
		$this->assertSame(['tenant_id,status', 'user_id,created_at'], array_column($result['suggestions'], 'key'));
		$first = $result['suggestions'][0];
		$this->assertSame(30, $first['executions']);
		$this->assertSame(9000, $first['examined']);
		$this->assertSame(60, $first['sent']);
		$this->assertSame(21, $first['noIndex']);
		$this->assertSame(126, $first['sortRows']);
		$this->assertSame(6.0, $first['totalMs']);
	}

	/** Report a physical key only once even if predicates and sorts use it differently. */
	public function testConsolidation(): void {
		$result = $this->runShapes([
			'SELECT * FROM orders WHERE tenant_id = ? ORDER BY created_at DESC',
			'SELECT * FROM orders WHERE tenant_id = ? AND created_at = ?',
			'SELECT * FROM orders WHERE created_at = ? AND tenant_id = ?',
		]);
		$this->assertCount(1, $result['suggestions']);
		$this->assertSame(30, $result['suggestions'][0]['executions']);
		$this->assertSame('tenant_id,created_at', $result['suggestions'][0]['key']);
	}

	/** Account for equality permutations, exact unique lookups and implicit primary key suffixes. */
	public function testExistingKeys(): void {
		$result = $this->runShapes([
			'SELECT * FROM orders WHERE STATUS = ? AND tenant_id = ? ORDER BY created_at DESC , id DESC',
			'SELECT * FROM orders WHERE id = ? AND tenant_id = ? ORDER BY created_at',
			'SELECT * FROM orders WHERE user_id = ? ORDER BY id LIMIT ?',
			'SELECT * FROM orders WHERE user_id IS NULL ORDER BY created_at DESC',
		], [
			'by_status' => $this->key(['tenant_id', 'status', 'created_at']),
			'by_user' => $this->key(['user_id'], true),
		]);
		$this->assertSame(4, $result['matched']);
		$this->assertSame(['user_id,created_at'], array_column($result['suggestions'], 'key'));
	}

	/** Only opt in to narrow covering proposals when the projection is known. */
	public function testCovering(): void {
		$sql = ['SELECT id , cents FROM orders WHERE user_id = ? ORDER BY id LIMIT ?'];
		$owner = ['owner' => $this->key(['user_id'])];
		$this->assertSame([], $this->runShapes($sql, $owner)['suggestions']);
		$cover = $this->runShapes($sql, $owner, true)['suggestions'];
		$this->assertSame('covering', $cover[0]['kind']);
		$this->assertSame('user_id,id,cents', $cover[0]['key']);
		$index = $this->key(['user_id', 'id', 'cents']);
		$this->assertSame([], $this->runShapes($sql, [$index], true)['suggestions']);
		$this->assertSame([], $this->runShapes([
			'SELECT id , memo FROM orders WHERE user_id = ? ORDER BY id LIMIT ?',
			'SELECT * FROM orders WHERE user_id = ? ORDER BY id LIMIT ?'
		], $owner, true)['suggestions']);
	}

	/** Prefix, hidden and HASH keys do not provide a full ordered BTREE lookup. */
	public function testIndexTypes(): void {
		$sql = ['SELECT * FROM orders WHERE STATUS = ? ORDER BY created_at DESC'];
		$key = $this->key(['status', 'created_at']);
		$partial = $key;
		$partial['parts'][0][1] = 4;
		foreach ([$partial, ['visible' => false] + $key, ['type' => 'HASH'] + $key] as $index) {
			$this->assertSame('status,created_at', $this->runShapes($sql, [$index])['suggestions'][0]['key']);
		}
	}

	/** Skip unsupported expressions, truncated statements, other schemas and unverified names. */
	public function testScope(): void {
		$report = $this->runShapes([
			'SELECT * FROM `elsewhere` . `orders` WHERE user_id = ?',
			'SELECT * FROM orders WHERE private_name = ?',
			'SELECT * FROM orders WHERE STATUS = ? OR cents = ?',
			'SELECT * FROM orders WHERE STATUS = ? AND ...',
			'SELECT * FROM orders WHERE ( STATUS = ?',
			'SELECT * FROM orders WHERE STATUS IN ( SELECT STATUS FROM orders )',
			'SELECT * FROM orders JOIN other ON other.id = orders.id WHERE user_id = ?',
			'SELECT * FROM orders WHERE STATUS = ? ORDER BY created_at DESC , id ASC',
			'SELECT * FROM orders WHERE LOWER ( STATUS ) = ?',
			'SELECT * FROM orders WHERE STATUS = \'private_value\'',
			'SELECT * FROM `information_schema` . `COLUMNS` WHERE TABLE_NAME = ?',
		]);
		$this->assertSame(10, $report['observed']);
		$this->assertSame(0, $report['matched']);
		$this->assertSame([], $report['suggestions']);
		$this->assertStringNotContainsString('private', json_encode($report, JSON_THROW_ON_ERROR));
	}

	/** Keep a single range after equality keys even with a different sort column. */
	public function testRange(): void {
		$report = $this->runShapes([
			'SELECT * FROM orders WHERE created_at BETWEEN ? AND ? AND tenant_id = ? ORDER BY id DESC',
			'SELECT * FROM orders WHERE STATUS IN (...) AND tenant_id = ?',
			'SELECT * FROM orders WHERE cents > ? AND cents <= ?',
			'SELECT * FROM orders ORDER BY created_at DESC LIMIT ?',
		]);
		$this->assertSame(['created_at', 'cents', 'tenant_id,status', 'tenant_id,created_at'],
			array_column($report['suggestions'], 'key'));
	}

}
