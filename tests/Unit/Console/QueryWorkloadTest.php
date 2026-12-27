<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Console;

use Pair\Console\QueryShape;
use Pair\Console\QueryWorkload;
use Pair\Tests\Support\TestCase;

/** Normalized shapes seen in MySQL Performance Schema, without access to a server. */
final class QueryWorkloadTest extends TestCase {

	/** Feed the analyzer realistic key metadata and statement summary counters. */
	private function runShapes(array $statements, array $indexes = [], bool $covering = false, ?string $only = null): array {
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
		$users = ['columns' => array_fill_keys(['id', 'tenant_id'], ['int', null]),
			'indexes' => ['PRIMARY' => $indexes['PRIMARY']], 'engine' => 'InnoDB'];
		$tables = ['orders' => $table, 'users' => $users, 'items' => $table];
		return (new QueryWorkload())->analyze('shop', $tables, $rows, $covering, $only);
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
			$item = $this->runShapes($sql, [$index])['suggestions'][0];
			$this->assertSame('status,created_at', $item['key']);
			$this->assertSame(!$index['visible'], in_array('invisible-index', $item['warnings'], true));
		}
		$this->assertSame([], $this->runShapes($sql, [['visible' => false] + $key, $key])['suggestions']);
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

	/** Reverse the inner edge for a unique parent, and fold equivalent digests for the same key. */
	public function testJoins(): void {
		$queries = [
			'SELECT u.id , o.cents FROM users AS u INNER JOIN orders o ON u.id = o.user_id WHERE u.tenant_id = ? AND o.status = ?',
			'SELECT o.* FROM shop.orders o JOIN users u ON u.id = o.user_id WHERE o.status = ? AND u.tenant_id = ?',
		];
		$report = $this->runShapes($queries);
		$this->assertSame(2, $report['matched']);
		$this->assertSame(['orders', 'users'], array_column($report['suggestions'], 'table'));
		$this->assertSame(['user_id,status', 'tenant_id'], array_column($report['suggestions'], 'key'));
		$this->assertSame([20, 20], array_column($report['suggestions'], 'executions'));
		$filtered = $this->runShapes($queries, only: 'orders');
		$this->assertSame([$report['suggestions'][0]], $filtered['suggestions']);
		$keys = ['owner' => $this->key(['status', 'user_id'])];
		$this->assertSame([], $this->runShapes($queries, $keys, only: 'orders')['suggestions']);
	}

	/** Respect outer join direction, composite relations, chained edges and ON filters. */
	public function testOuterJoins(): void {
		$query = 'SELECT u.id , o.cents FROM users u LEFT OUTER JOIN orders o ON ( o.user_id = u.id AND '
			. 'u.tenant_id = o.tenant_id AND o.status = ? ) WHERE u.id = ? ORDER BY o.created_at DESC LIMIT ?';
		$report = $this->runShapes([$query], covering: true);
		$this->assertSame(['user_id,tenant_id,status,created_at'], array_column($report['suggestions'], 'key'));
		$this->assertSame('lookup', $report['suggestions'][0]['kind']);
		$chain = 'SELECT COUNT ( * ) FROM users u JOIN orders o ON u.id = o.user_id LEFT JOIN items i ON i.user_id = o.id';
		$this->assertSame(['items', 'orders'], array_column($this->runShapes([$chain])['suggestions'], 'table'));
		$reverse = 'SELECT o.id FROM orders o LEFT JOIN users u ON u.id = o.user_id';
		$this->assertSame([], $this->runShapes([$reverse])['suggestions']);
	}

	/** Do not salvage a partial advice record from an unverified join. */
	public function testJoinScope(): void {
		$report = $this->runShapes([
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id WHERE tenant_id = ?',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id WHERE bad.id = ?',
			'SELECT * FROM orders o JOIN orders p ON o.user_id = p.id',
			'SELECT * FROM orders o JOIN users o ON o.id = o.user_id',
			'SELECT * FROM orders o JOIN elsewhere.users u ON o.user_id = u.id',
			'SELECT * FROM orders o JOIN users u ON o.unknown = u.id',
			'SELECT * FROM orders o JOIN users u ON o.user_id = o.id',
			'SELECT * FROM orders o JOIN users u ON o.user_id > u.id',
			'SELECT * FROM orders o LEFT JOIN users u ON o.user_id = u.id AND o.cents = ?',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id OR o.id = u.id',
			'SELECT * FROM orders o CROSS JOIN users u WHERE o.cents = ?',
			'SELECT * FROM orders o JOIN users u USING ( id ) WHERE o.cents = ?',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id ORDER BY o.id , u.id',
			'SELECT o.id AS cents FROM orders o JOIN users u ON o.user_id = u.id ORDER BY cents',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id AND ...',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id AND o.status IN (...) WHERE o.cents > ?',
			'SELECT call_me ( ) FROM orders o JOIN users u ON o.user_id = u.id',
			'SELECT * FROM orders o JOIN users u ON o.user_id = u.id ; DELETE FROM users',
		]);
		$this->assertSame(0, $report['matched']);
		$this->assertSame([], $report['suggestions']);
	}

	/** Only metadata names and type-appropriate constants can enter a synthetic SELECT. */
	public function testProbes(): void {
		$tables = [
			'orders' => ['columns' => ['user_id' => ['int'], 'status' => ['varchar']], 'engine' => 'InnoDB'],
			'users' => ['columns' => ['id' => ['int'], 'day' => ['date']], 'engine' => 'InnoDB']
		];
		$sql = 'SELECT secret.id FROM users secret LEFT JOIN orders t ON t.user_id = secret.id AND t.status IN (...) '
			. 'WHERE secret.id = ? AND secret.day BETWEEN ? AND ? ORDER BY secret.day DESC LIMIT ? OFFSET ?';
		[, $probe] = (new QueryShape())->parse($sql, 'shop', $tables);
		$this->assertSame('SELECT `users`.`id` FROM `users` LEFT JOIN `orders` ON `users`.`id` = `orders`.`user_id`'
			. " AND `orders`.`status` IN ('1', '2') WHERE `users`.`id` = 1 AND `users`.`day` BETWEEN '2000-01-01' AND '2000-01-02'"
			. ' ORDER BY `users`.`day` DESC LIMIT 20', $probe);
		foreach (['DELETE FROM users WHERE id = ?', 'UPDATE users SET id = ? WHERE id = ?',
			'SELECT SUM ( id ) FROM users WHERE day = ?'] as $statement) {
			[$paths, $probe] = (new QueryShape())->parse($statement, 'shop', $tables);
			$this->assertNotEmpty($paths['users']);
			$this->assertNull($probe);
		}
	}

	/** Preserve exclusions in probes but never build an index from a negative condition. */
	public function testExclusions(): void {
		$rows = [
			'SELECT id , cents FROM orders WHERE tenant_id = ? AND status NOT IN (...) ORDER BY created_at DESC LIMIT ?',
			'SELECT * FROM orders WHERE memo IS NOT NULL AND user_id = ?',
			'SELECT id FROM orders WHERE status NOT IN (...)',
			'SELECT id FROM users WHERE tenant_id = ?',
			'SELECT id FROM orders WHERE tenant_id = ? OR user_id = ?',
		];
		$report = $this->runShapes($rows, covering: true, only: 'orders');
		$this->assertSame(5, $report['observed']);
		$this->assertSame(2, $report['matched']);
		$this->assertSame(['user_id', 'tenant_id,created_at'], array_column($report['suggestions'], 'key'));
		$this->assertSame([2, 1, 1, 1], array_column($report['coverage'], 'digests'));
		$this->assertSame([20, 10, 10, 10], array_column($report['coverage'], 'executions'));
		$this->assertSame(5.0, $report['coverage']['unsupported']['totalMs']);
		$this->assertSame(6000, $report['coverage']['matched']['examined']);
		$tables = ['orders' => ['columns' => ['tenant_id' => ['int'], 'memo' => ['text']], 'engine' => 'InnoDB']];
		[, $probe] = (new QueryShape())->parse(
			'SELECT * FROM orders WHERE tenant_id NOT IN (...) AND memo IS NOT NULL ORDER BY tenant_id LIMIT ?', 'shop', $tables);
		$this->assertSame('SELECT * FROM `orders` WHERE `orders`.`tenant_id` NOT IN (4, 5) AND `orders`.`memo` IS NOT NULL'
			. ' ORDER BY `orders`.`tenant_id` ASC LIMIT 20', $probe);
	}

	/** Synthetic open and half-open intervals need room for at least one value. */
	public function testProbeBounds(): void {
		$tables = ['events' => ['columns' => ['day' => ['date'], 'id' => ['int']], 'engine' => 'InnoDB']];
		[, $probe] = (new QueryShape())->parse(
			'SELECT * FROM events WHERE day >= ? AND day < ?', 'shop', $tables);
		$this->assertStringContainsString("`day` >= '2000-01-01' AND `events`.`day` < '2000-01-03'", $probe);
		[, $probe] = (new QueryShape())->parse(
			'SELECT * FROM events WHERE id < ? AND id > ? AND id NOT IN (...)', 'shop', $tables);
		$this->assertStringContainsString('`id` < 3 AND `events`.`id` > 1 AND `events`.`id` NOT IN (4, 5)', $probe);
	}

	/** A correlated lookup can use the child's equality prefix separately from the outer page order. */
	public function testCorrelations(): void {
		$sub = '( SELECT ? FROM orders t WHERE t.user_id = u.id AND t.status = ? AND t.cents IN (...)';
		$queries = [];
		foreach (["EXISTS $sub )", "NOT EXISTS $sub )", "? = $sub LIMIT ? )", "$sub LIMIT ? ) IS NULL"] as $test) {
			$queries[] = "SELECT u.id FROM users u WHERE u.id NOT IN (...) AND $test AND u.tenant_id = ? ORDER BY u.id DESC LIMIT ?";
		}
		$report = $this->runShapes($queries, covering: true);
		$this->assertSame(4, $report['matched']);
		$this->assertSame(40, $report['coverage']['matched']['executions']);
		$this->assertSame(['user_id,status,cents', 'tenant_id,id'], array_column($report['suggestions'], 'key'));
		$this->assertSame([40, 40], array_column($report['suggestions'], 'executions'));
		$index = $this->key(['user_id','status','cents']);
		$this->assertSame([], $this->runShapes($queries, [$index], only: 'orders')['suggestions']);
		$tables = [
			'users' => ['columns' => ['id' => ['int'], 'tenant_id' => ['int']], 'engine' => 'InnoDB'],
			'orders' => ['columns' => ['user_id' => ['int'], 'status' => ['varchar'], 'cents' => ['int']], 'engine' => 'InnoDB'],
		];
		foreach ($queries as $i => $query) {
			[, $probe] = (new QueryShape())->parse($query, 'shop', $tables);
			$this->assertStringContainsString('SELECT 1 FROM `orders` WHERE `users`.`id` = `orders`.`user_id`', $probe);
			$this->assertStringContainsString(['EXISTS (', 'NOT EXISTS (', '1 = (', 'LIMIT 1) IS NULL'][$i], $probe);
			$this->assertStringNotContainsString('`t`', $probe);
		}
	}

	/** Never salvage a partial filter or silently rewrite unsupported subqueries. */
	public function testCorrelationScope(): void {
		$prefix = 'SELECT u.id FROM users u WHERE ';
		$tests = [
			'EXISTS ( SELECT ? FROM elsewhere.orders t WHERE t.user_id = u.id )',
			'EXISTS ( SELECT ? FROM users t WHERE t.id = u.id )',
			'EXISTS ( SELECT ? FROM orders u WHERE u.user_id = u.id )',
			'EXISTS ( SELECT ? FROM orders t WHERE t.user_id = t.id )',
			'EXISTS ( SELECT ? FROM orders t WHERE t.user_id = u.id OR t.status = ? )',
			'EXISTS ( SELECT ? FROM orders t WHERE t.user_id = u.id AND u.tenant_id = ? )',
			'EXISTS ( SELECT ? FROM orders t WHERE t.user_id = u.id AND t.status = ? ) AND t.cents = ?',
			'EXISTS ( SELECT ? FROM orders t WHERE t.status = ? )',
			'EXISTS ( SELECT unsupported ( ) FROM orders t WHERE t.user_id = u.id )',
			'EXISTS ( SELECT ? FROM orders t WHERE t.user_id = u.id AND EXISTS ( SELECT ? FROM items x WHERE x.id = t.id ) )',
			'? = ( SELECT ? FROM orders t WHERE t.user_id = u.id )',
			'( SELECT ? FROM orders t WHERE t.user_id = u.id LIMIT ? ) IS NOT NULL',
			'u.id NOT IN ( SELECT user_id FROM orders )',
			'u.id NOT IN (...) AND u.private_name IS NOT NULL',
			'u.id NOT IN (...) AND u.private_name = ?',
		];
		$report = $this->runShapes(array_map(static fn(string $test): string => $prefix . $test, $tests));
		$this->assertSame(0, $report['matched']);
		$this->assertSame(count($tests), $report['coverage']['unsupported']['digests']);
		$this->assertStringNotContainsString('private_name', json_encode($report, JSON_THROW_ON_ERROR));
	}

	/** Group counts can reuse the equality prefix and one verified grouping column. */
	public function testGroupedCounts(): void {
		$query = 'SELECT o.status , COUNT ( * ) AS private_count FROM orders o WHERE o.tenant_id = ? GROUP BY o.status';
		$report = $this->runShapes([$query, 'SELECT status , COUNT ( * ) FROM orders GROUP BY status']);
		$this->assertSame(['status', 'tenant_id,status'], array_column($report['suggestions'], 'key'));
		$this->assertSame([], $this->runShapes([$query], [$this->key(['tenant_id', 'status'])])['suggestions']);
		$tables = ['orders' => ['columns' => ['status' => ['varchar'], 'tenant_id' => ['int']], 'engine' => 'InnoDB']];
		[, $probe] = (new QueryShape())->parse($query, 'shop', $tables);
		$this->assertSame('SELECT `orders`.`status`, COUNT(*) FROM `orders` WHERE `orders`.`tenant_id` = 1'
			. ' GROUP BY `orders`.`status`', $probe);
		$unsupported = $this->runShapes([
			$query . ' HAVING COUNT ( * ) > ?',
			$query . ' ORDER BY private_count DESC',
			$query . ' , o.tenant_id',
			'SELECT status , COUNT ( * ) FROM orders GROUP BY tenant_id',
			'SELECT LOWER ( status ) , COUNT ( * ) FROM orders GROUP BY status',
			'SELECT o.status , COUNT ( * ) FROM orders o JOIN users u ON u.id = o.user_id GROUP BY o.status',
		]);
		$this->assertSame(6, $unsupported['coverage']['unsupported']['digests']);
	}

	/** Reusing a table and an equality prefix across arms must not inflate traffic. */
	public function testUnion(): void {
		$query = 'SELECT o.id FROM orders o WHERE o.status = ? AND o.tenant_id = ?'
			. ' UNION ALL SELECT id FROM orders WHERE tenant_id = ? AND status = ?'
			. ' UNION DISTINCTROW SELECT id FROM orders WHERE user_id = ?'
			. ' UNION SELECT o.id FROM users o WHERE o.tenant_id = ? LIMIT ? OFFSET ?';
		$report = $this->runShapes([$query], [], true);
		$this->assertSame(1, $report['matched']);
		$this->assertSame(10, $report['coverage']['matched']['executions']);
		$this->assertSame(['status,tenant_id', 'user_id', 'tenant_id'], array_column($report['suggestions'], 'key'));
		foreach ($report['suggestions'] as $item) {
			$this->assertSame(10, $item['activity']['select']);
			$this->assertSame(10, $item['executions']);
			$this->assertSame(3000, $item['examined']);
			$this->assertSame(1.0, $item['totalMs']);
		}
		$scoped = $this->runShapes([$query], [], false, 'users');
		$this->assertSame(['users'], array_column($scoped['suggestions'], 'table'));
		$this->assertSame(1, $this->runShapes([$query], [], false, 'items')['coverage']['outsideTable']['digests']);
	}

	/** Reconstruct one probe from verified names, including a joined arm and one global limit. */
	public function testUnionProbe(): void {
		$tables = ['orders' => ['columns' => ['id' => ['int'], 'user_id' => ['int']], 'engine' => 'InnoDB'],
			'users' => ['columns' => ['id' => ['int']], 'indexes' => [], 'engine' => 'InnoDB']];
		$sql = 'SELECT o.id AS private_name FROM orders o JOIN users u ON u.id = o.user_id WHERE u.id = ?'
			. ' UNION ALL SELECT `id` FROM `users` WHERE `id` IN (...)'
			. ' UNION DISTINCT SELECT id FROM orders WHERE id = ? LIMIT ? , ?';
		[, $probe] = (new QueryShape())->parse($sql, 'shop', $tables);
		$this->assertSame('SELECT `orders`.`id` FROM `orders` INNER JOIN `users` ON `orders`.`user_id` = `users`.`id`'
			. ' WHERE `users`.`id` = 1 UNION ALL SELECT `users`.`id` FROM `users` WHERE `users`.`id` IN (1, 2)'
			. ' UNION SELECT `orders`.`id` FROM `orders` WHERE `orders`.`id` = 1 LIMIT 20', $probe);
	}

	/** Never suggest a key for just the recognized half of an unsupported set operation. */
	public function testUnionRejections(): void {
		$arm = 'SELECT id FROM orders WHERE status = ?';
		$prefix = $arm . ' UNION ALL ';
		$cases = [
			$prefix . 'SELECT id FROM other.orders WHERE status = ?',
			$prefix . 'SELECT * FROM orders WHERE user_id = ?',
			$prefix . 'SELECT id , status FROM orders WHERE user_id = ?',
			$prefix . 'SELECT SUM ( id ) FROM orders WHERE user_id = ?',
			$prefix . 'SELECT id FROM orders WHERE user_id = ? OR cents = ?',
			$prefix . 'SELECT id FROM orders WHERE status = "private"',
			$prefix . 'DELETE FROM users WHERE id = ?',
			$prefix . $arm . ' ORDER BY id LIMIT ?',
			$arm . ' LIMIT ? UNION ' . $arm,
			'SELECT id FROM users WHERE EXISTS ( ' . $prefix . $arm . ' )',
			str_repeat($prefix, 4) . $arm,
			str_repeat($prefix, 100) . $arm,
		];
		$report = $this->runShapes($cases);
		$this->assertSame([], $report['suggestions']);
		$this->assertSame(count($cases), $report['coverage']['unsupported']['digests']);
	}

	/** Pair's Bearer lookup uses result aliases and already has both unique keys. */
	public function testBearerPlan(): void {
		$base = ['engine' => 'InnoDB', 'indexes' => ['PRIMARY' => $this->key(['id'], true)]];
		$tables = [
			'users' => ['columns' => ['id' => ['int', null]]] + $base,
			'api_tokens' => ['columns' => [
				'id' => ['int', null], 'user_id' => ['int', null], 'access_token_hash' => ['char', 64],
				'access_expires_at' => ['datetime', null], 'revoked_at' => ['datetime', null]
			]] + $base
		];
		$tables['api_tokens']['indexes']['token'] = $this->key(['access_token_hash'], true);
		$sql = 'SELECT u.* , t.id AS bearer_id , t.user_id AS bearer_owner FROM api_tokens t LEFT JOIN users u '
			. 'ON u.id = t.user_id WHERE t.access_token_hash = ? AND t.access_expires_at > ? AND t.revoked_at IS NULL LIMIT ?';
		$report = (new QueryWorkload())->analyze('shop', $tables, [[$sql, 5, 10, 5, 0, 0, 100]], false);
		$this->assertSame(1, $report['matched']);
		$this->assertSame([], $report['suggestions']);
		[, $probe] = (new QueryShape())->parse($sql, 'shop', $tables);
		$this->assertStringContainsString('LEFT JOIN `users`', $probe);
		$this->assertStringNotContainsString('bearer_', $probe);
	}

}
