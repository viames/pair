<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Orm\Database;
use Pair\Orm\Query;
use Pair\Tests\Support\TestCase;

/** Exercise both queries of paginate() against a disposable in-memory database. */
final class QueryPaginationTest extends TestCase {

	private ?Database $previous;

	/** Each of three clients placed two orders. */
	protected function setUp(): void {

		parent::setUp();
		$instance = new \ReflectionProperty(Database::class, 'instance');
		$this->previous = $instance->getValue();
		$connection = new \PDO('sqlite::memory:');
		$connection->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, client INTEGER)');
		$connection->exec('INSERT INTO orders VALUES (1,1),(2,1),(3,2),(4,2),(5,3),(6,3)');
		$database = (new \ReflectionClass(Database::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($database, 'handler', $connection);
		$instance->setValue(null, $database);

	}

	/** Never leave the fixture connection in the shared singleton. */
	protected function tearDown(): void {

		(new \ReflectionProperty(Database::class, 'instance'))->setValue(null, $this->previous);
		parent::tearDown();

	}

	/** A grouped count must include all groups, even when the last page is short. */
	public function testGroupedPage(): void {

		$query = Query::table('orders')->groupBy('client')->orderBy('client');
		$page = $query->paginate(2, 2, ['client']);
		$this->assertSame(3, $page['total']);
		$this->assertSame(2, $page['lastPage']);
		$this->assertSame([3, 3], [$page['from'], $page['to']]);
		$this->assertSame([3], array_column($page['items']->all(), 'client'));

	}

	/** DISTINCT applies to the requested columns, not the underlying orders. */
	public function testDistinctPage(): void {

		$query = Query::table('orders')->distinct()->orderBy('client');
		$page = $query->paginate(2, 1, 'client');
		$this->assertSame(3, $page['total']);
		$this->assertSame(2, $page['lastPage']);
		$this->assertSame([1, 2], array_column($page['items']->all(), 'client'));
		$this->assertSame(6, $query->paginate(2, 1, ['id', 'client'])['total']);

	}

	/** Preserve the original projection and bindings when no replacement columns are requested. */
	public function testBoundProjection(): void {

		$query = Query::table('orders')->select('client')->selectRaw('COUNT(*) + ? AS adjusted', [10])
			->where('id', '>', 1)->groupBy('client')->havingRaw('COUNT(*) >= CAST(? AS INTEGER)', [2])
			->orderByDesc('client')->limit(1)->offset(1);
		$original = $query->toSql();
		$page = $query->paginate(1);
		$this->assertSame(2, $page['total']);
		$this->assertSame(3, $page['items']->first()->client);
		$this->assertSame(12, $page['items']->first()->adjusted);
		$this->assertSame($original, $query->toSql());
		$this->assertSame([10, 1, 2], $query->getBindings());
		$this->assertSame(2, $query->paginate(1, 2, ['client'])['total']);

	}

	/** Ordinary and empty pages keep the standard metadata contract. */
	public function testPlainPage(): void {

		$query = Query::table('orders')->orderBy('id');
		$page = $query->paginate(2, 2);
		$this->assertSame([6, 3, 3, 4], [$page['total'], $page['lastPage'], $page['from'], $page['to']]);
		$this->assertSame([3, 4], array_column($page['items']->all(), 'id'));

		$empty = $query->where('id', '>', 6)->distinct()->paginate(2, 1, ['client']);
		$this->assertSame([0, 0, null, null], [$empty['total'], $empty['lastPage'], $empty['from'], $empty['to']]);
		$this->assertCount(0, $empty['items']);

	}

}
