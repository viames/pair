<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Orm\Query;
use Pair\Tests\Support\TestCase;

/** Check SQL and binding order for MySQL syntax that SQLite cannot execute. */
final class QueryDialectTest extends TestCase {

	/** Union branches retain their projections, duplicate policy and independent filters. */
	public function testUnions(): void {
		$query = Query::table('orders')->select('id')->where('client_id', 4)
			->union(Query::table('returns')->select('id')->where('user_id', 9))
			->unionAll(fn(Query $q) => $q->from('archive')->select('id')->where('year_id', 2026));
		$this->assertSame('(SELECT `id` FROM `orders` WHERE `client_id` = ?)'
			. ' UNION (SELECT `id` FROM `returns` WHERE `user_id` = ?)'
			. ' UNION ALL (SELECT `id` FROM `archive` WHERE `year_id` = ?)', $query->toSql());
		$this->assertSame([4, 9, 2026], $query->getBindings());
	}

	/** Locks follow the page window and must not affect sibling query clones. */
	public function testLocks(): void {
		$base = Query::table('jobs')->where('state', 'open')->oldest()->limit(1);
		$sql = 'SELECT * FROM `jobs` WHERE `state` = ? ORDER BY `created_at` ASC LIMIT 1';
		$this->assertSame($sql . ' FOR UPDATE', (clone $base)->lockForUpdate()->toSql());
		$this->assertSame($sql . ' LOCK IN SHARE MODE', (clone $base)->sharedLock()->toSql());
		$this->assertSame($sql . ' FOR UPDATE SKIP LOCKED', (clone $base)->lock('FOR UPDATE SKIP LOCKED')->toSql());
		$this->assertSame($sql, $base->toSql());
		$this->assertSame(['open'], $base->getBindings());
	}

	/** Date helpers wrap qualified names and keep date parts out of SQL literals. */
	public function testDateParts(): void {
		$query = Query::table('orders o')->whereYear('o.created_at', '>=', 2025)
			->where(fn(Query $q) => $q->whereMonth('o.created_at', 12)->orWhereDay('o.created_at', 1));
		$this->assertSame('SELECT * FROM `orders` AS `o` WHERE YEAR(`o`.`created_at`) >= ?'
			. ' AND (MONTH(`o`.`created_at`) = ? OR DAY(`o`.`created_at`) = ?)', $query->toSql());
		$this->assertSame([2025, 12, 1], $query->getBindings());
	}
}
