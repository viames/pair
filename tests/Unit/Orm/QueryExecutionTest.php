<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Orm\JoinClause;
use Pair\Orm\Query;
use Pair\Tests\Support\OrmTestCase;

/** Execute builder compositions and compare results to the independent order fixture. */
final class QueryExecutionTest extends OrmTestCase {

	/** Page numbers clamp to one and reuse the same offset and limit as an explicit window. */
	public function testPageBounds(): void {
		$base = Query::table('orm_orders')->where('id', '>=', 10)->orderBy('id');
		foreach ([0 => [10, 11], 1 => [10, 11], 2 => [12, 13], 3 => []] as $page => $ids) {
			$query = (clone $base)->forPage($page, 2);
			$window = (clone $base)->offset(max(0, $page - 1) * 2)->limit(2);
			$this->assertSame($window->toSql(), $query->toSql());
			$this->assertSame([10], $query->getBindings());
			$this->assertSame($ids, $query->pluck('id'));
		}
	}

	/** Aggregate clones discard the window and preserve the original builder. */
	public function testAggregates(): void {
		$query = Query::table('orm_orders')->whereNotNull('client_id')->orderByDesc('amount')->forPage(2, 1);
		$sql = $query->toSql();
		$this->assertSame(3, $query->count());
		$this->assertSame(50.0, $query->sum('amount'));
		$this->assertSame(7.5, $query->min('amount'));
		$this->assertSame(30.0, $query->max('amount'));
		$this->assertEqualsWithDelta(50 / 3, $query->avg('amount'), 0.0001);
		$this->assertSame($sql, (string)$query);
		$this->assertSame('Red', $query->value('title'));
		$this->assertSame(10, $query->firstOrFail()->id);
	}

	/** Scalar and keyed projections do not change the following lookup. */
	public function testLookups(): void {
		$query = Query::table('orm_clients')->orderBy('id');
		$this->assertFalse($query->hasModel());
		$this->assertSame([1 => 'Anna', 2 => 'Bruno', 3 => 'Carla'], $query->pluck('full_name', 'id'));
		$this->assertSame(['Anna', 'Bruno', 'Carla'], $query->pluck('full_name'));
		$this->assertSame('Bruno', $query->firstWhere('id', 2)->full_name);
		$this->assertNull($query->firstWhere('id', '>', 4));
		$this->assertTrue($query->exists());
		$this->assertTrue($query->whereIn('id', [])->doesntExist());
		$this->assertNull($query->value('id'));
	}

	/** A grouped disjunction must not bring unpaid orders back into the paid result. */
	public function testNestedFilters(): void {
		$query = Query::table('orm_orders')->where('paid', true)
			->where(fn(Query $q) => $q->whereBetween('amount', [5, 15])->orWhereIn('id', [12, 13]))
			->whereNotIn('title', [])->orderBy('id');
		$this->assertSame([true, 5, 15, 12, 13], $query->getBindings());
		$this->assertSame([10, 12], $query->pluck('id'));

		$pending = Query::table('orm_orders')->where(['paid' => false, ['amount', '<', 10], ['client_id', 1]]);
		$this->assertSame([11], $pending->pluck('id'));
		$this->assertSame([13], Query::table('orm_orders')->where('client_id', '=', null)->pluck('id'));
		$this->assertSame(3, Query::table('orm_orders')->where('client_id', '!=', null)->count());
	}

	/** A conventional join yields only matched rows, including both orders for one client. */
	public function testInnerJoin(): void {
		$query = Query::table('orm_clients c')->join('orm_orders o', 'c.id', 'o.client_id')
			->whereNotBetween('o.id', [12, 13])->orderBy('o.id');
		$this->assertSame([10 => 'Anna', 11 => 'Anna'], $query->pluck('c.full_name', 'o.id'));
	}

	/** A filter inside the join keeps a client with no matching orders in the result. */
	public function testLeftJoin(): void {
		$query = Query::table('orm_clients AS c')->select('c.full_name', 'o.title')
			->leftJoin('orm_orders o', static function (JoinClause $join): void {
				$join->on('c.id', '=', 'o.client_id')->where('o.paid', true)
					->whereIn('o.id', [10, 12])->whereNotNull('o.placed_at')
					->whereRaw('o.amount > ?', [5]);
			})->where('c.id', '<=', 3)->orderBy('c.id');
		$this->assertSame([true, 10, 12, 5, 3], $query->getBindings());
		$this->assertSame(['Anna' => 'Red', 'Bruno' => 'Green', 'Carla' => null],
			array_column($query->get()->all(), 'title', 'full_name'));
	}

	/** A subquery's placeholders belong before the outer WHERE even when added later. */
	public function testJoinSubquery(): void {
		$paid = Query::table('orm_orders')->select('client_id')->selectRaw('SUM(amount) AS total')
			->where('paid', 1)->groupBy(['client_id']);
		$query = Query::table('orm_clients c')->where('c.id', '>', 0)
			->leftJoinSub($paid, 'p', 'p.client_id', 'c.id')->orderBy('c.id');
		$this->assertSame([1, 0], $query->getBindings());
		$this->assertSame([12.5, 30.0, null], $query->pluck('p.total'));
	}

	/** A cross join has no predicate and produces every pairing, including unmatched orders. */
	public function testCrossJoin(): void {
		$query = Query::table('orm_clients c')->crossJoin('orm_orders o');
		$this->assertSame(12, $query->count());
		$this->assertSame([1, 2, 3], $query->where('o.id', 13)->orderBy('c.id')->pluck('c.id'));
	}

	/** Subquery, ON and outer WHERE bindings must follow SQL order. */
	public function testJoinSubqueryCallback(): void {
		$paid = Query::table('orm_orders')->where('paid', 1);
		$query = Query::table('orm_clients c')->where('c.id', '<=', 3)
			->leftJoinSub($paid, 'p', static function (JoinClause $join): void {
				$join->on('c.id', '=', 'p.client_id')->where('p.amount', '>', 20);
			})->orderBy('c.id');
		$this->assertSame([1, 20, 3], $query->getBindings());
		$this->assertSame([null, 'Green', null], $query->pluck('p.title'));
	}

	/** The literal value in a subquery join must be bound as a value, never a column. */
	public function testJoinSubqueryValue(): void {
		$orders = Query::table('orm_orders')->where('client_id', 1);
		$query = Query::table('orm_clients c')->where('c.id', 2)
			->joinSub($orders, 'o', 'o.title', '=', 'Blue', where: true);
		$this->assertSame([1, 'Blue', 2], $query->getBindings());
		$this->assertSame([11], $query->pluck('o.id'));
	}

	/** Correlated subqueries, inclusion and exclusion return complementary clients. */
	public function testExistence(): void {
		$orders = Query::table('orm_orders o')->select('o.client_id')->where('paid', 1);
		$clients = Query::table('orm_clients c')->orderBy('c.id');
		$this->assertSame([1, 2], (clone $clients)->whereIn('c.id', $orders)->pluck('id'));
		$this->assertSame([3], (clone $clients)->whereNotIn('c.id', $orders)->pluck('id'));
		$orders->whereColumn('o.client_id', 'c.id')->where('amount', '>', 20);
		$this->assertSame([2], (clone $clients)->whereExists($orders)->pluck('id'));
		$this->assertSame([1, 3], (clone $clients)->whereNotExists($orders)->pluck('id'));
	}

	/** Projection, source and filter parameters keep SQL order, independent of call order. */
	public function testSubqueries(): void {
		$query = (new Query())->where('c.id', '<', 3)
			->fromSub(fn(Query $q) => $q->from('orm_clients')->where('id', '>=', 1), 'c')
			->select('c.id')->selectSub(fn(Query $q) => $q->from('orm_orders')->selectRaw('COUNT(*)')
				->whereColumn('client_id', 'c.id')->where('amount', '>', 8), 'orders')
			->orderBy('c.id');
		$this->assertSame([8, 1, 3], $query->getBindings());
		$this->assertSame([1 => 1, 2 => 1], array_column($query->get()->all(), 'orders', 'id'));
	}

	/** Nested HAVING predicates keep aliases usable and retain both branches' bindings. */
	public function testHaving(): void {
		$query = Query::table('orm_orders')->select('client_id')->selectRaw('SUM(amount) AS spent')
			->whereNotNull('client_id')->groupBy('client_id')
			->havingNested(fn(Query $q) => $q->having('client_id', 1)->orHaving('client_id', '=', 2))
			->havingRaw('SUM(amount) > CAST(? AS INTEGER)', [25]);
		$this->assertSame([1, 2, 25], $query->getBindings());
		$this->assertSame(2, $query->first()->client_id);
	}
}
