<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Orm\Collection;
use Pair\Tests\Support\TestCase;

/** Exercise transformations on keyed rows, nested collections and mixed scalar types. */
final class CollectionDataTest extends TestCase {

	/** Keep exception logging independent of the application's router. */
	protected function setUp(): void {
		parent::setUp();
		if (!defined('URL_PATH')) {
			define('URL_PATH', null);
		}
	}

	/** Repeated clients and equal amounts distinguish grouping from indexing and tie breaking. */
	private function orders(): Collection {
		return new Collection([
			['id' => 3, 'client' => 'B', 'amount' => 10],
			['id' => 1, 'client' => 'A', 'amount' => 20],
			['id' => 2, 'client' => 'A', 'amount' => 10]
		]);
	}

	/** Omitting the depth flattens nested arrays and collections without losing values. */
	public function testFlattenAll(): void {
		$items = new Collection([1, [2, new Collection([3, [4]])], [], null]);
		$this->assertSame([1, 2, 3, 4, null], $items->flatten()->all());
	}

	/** A finite depth must stop at the requested level and leave the input unchanged. */
	public function testFlattenDepth(): void {
		$inner = new Collection([2]);
		$items = new Collection([new Collection([1, $inner]), [3, [4]]]);
		$this->assertSame([1, $inner, 3, [4]], $items->flatten(1)->all());
		$this->assertSame($items->all(), $items->flatten(0)->all());
		$this->assertCount(2, $items);
	}

	/** Invalid group counts must fail consistently before division or iteration. */
	public function testSplitCount(): void {
		$this->assertCount(2, (new Collection([1, 2]))->split(5));
		foreach ([0, -1] as $count) {
			try {
				(new Collection([1, 2]))->split($count);
				$this->fail('Invalid group count accepted.');
			} catch (PairException $e) {
				$this->assertSame(ErrorCodes::INVALID_COLLECTION_VALUE, $e->getCode());
			}
		}
	}

	/** Grouping retains all matches, while an index uses one row per key. */
	public function testGrouping(): void {
		$orders = $this->orders();
		$groups = $orders->groupBy('client');
		$this->assertSame(['B' => 1, 'A' => 2], $orders->countBy('client')->all());
		$this->assertSame([1, 2], array_column($groups['A'], 'id'));
		$this->assertSame($groups->all(), $orders->groupBy(fn($row) => $row['client'])->all());
		$this->assertSame([3, 1, 2], $orders->keyBy('id')->keys()->all());
		$this->assertSame(2, $orders->keyBy(fn($row) => $row['client'])['A']['id']);
		$this->assertSame([3 => 10, 1 => 20, 2 => 10], $orders->pluck('amount', 'id')->all());
		$this->assertSame(10, $orders->min('amount'));
		$this->assertSame('B,A,A', $orders->implode(',', 'client'));
	}

	/** The same data can be queried by exact type or loose scalar equivalence. */
	public function testMembership(): void {
		$rows = new Collection([['id' => 1], ['id' => '1'], ['id' => 2]]);
		$this->assertTrue($rows->contains('id', '2'));
		$this->assertFalse($rows->containsStrict('id', '2'));
		$this->assertTrue($rows->containsStrict('id', 2));
		$this->assertTrue($rows->doesntContain('id', 3));
		$this->assertSame([1, '1'], $rows->whereIn('id', [1])->pluck('id')->all());
		$this->assertSame(['1'], $rows->whereInStrict('id', ['1'])->pluck('id')->all());
		$this->assertSame([2], $rows->whereNotIn('id', ['1'])->pluck('id')->all());
		$this->assertSame(['1', 2], $rows->whereNotInStrict('id', [1])->pluck('id')->all());
		$this->assertSame([1], $rows->whereStrict('id', '=', 1)->pluck('id')->all());
		$this->assertSame([1, 2], $rows->whereStrict('id', '!=', '1')->pluck('id')->all());
		$this->assertSame(['id' => 1], $rows->firstWhere('id', 1));
		$this->assertNull($rows->firstWhere('id', 9));
	}

	/** Null filters must partition the rows without losing zero, false or empty strings. */
	public function testNullFilters(): void {
		$rows = new Collection([['v' => 0], ['v' => null], ['v' => false], ['v' => '']]);
		$this->assertSame([['v' => null]], array_values($rows->whereNull('v')->all()));
		$this->assertSame([0, false, ''], array_column($rows->whereNotNull('v')->all(), 'v'));
	}

	/** Between includes both endpoints and its complement excludes both. */
	public function testRanges(): void {
		$rows = $this->orders();
		$this->assertSame([1, 2], $rows->whereBetween('id', [1, 2])->pluck('id')->all());
		$this->assertSame([3], $rows->whereNotBetween('id', [1, 2])->pluck('id')->all());
		$this->assertSame([1], $rows->before('id', '2')->pluck('id')->all());
		foreach (['=' => [2], '!=' => [3, 1], '<' => [1], '<=' => [1, 2], '>' => [3], '>=' => [3, 2]] as $op => $ids) {
			$this->assertSame($ids, $rows->where('id', $op, 2)->pluck('id')->all(), $op);
			$this->assertSame($ids, $rows->whereStrict('id', $op, 2)->pluck('id')->all(), $op);
		}
		$this->assertSame(66.67, $rows->percentage(fn($row) => $row['client'] === 'A'));
	}

	/** Sorting with ties must retain input order until a secondary key resolves the tie. */
	public function testSorting(): void {
		$rows = $this->orders();
		$this->assertSame([3, 2, 1], $rows->sortBy('amount')->pluck('id')->all());
		$this->assertSame([2, 3, 1], $rows->sortBy(['amount' => SORT_REGULAR, 'id' => SORT_REGULAR])->pluck('id')->all());
		$objects = $rows->map(fn($row) => (object)$row);
		$this->assertSame([1, 2, 3], $objects->sortBy('id')->pluck('id')->all());
		$this->assertSame([3, 2, 1], $objects->sortBy(fn($a, $b) => $b->id <=> $a->id)->pluck('id')->all());
		$this->assertSame([3, 1, 2], $rows->pluck('id')->all());
		$this->assertSame([3, 2, 1], $rows->pluck('id')->sortDesc()->values()->all());
	}

	/** A deep copy isolates objects inside arrays and preserves callable identities. */
	public function testCopy(): void {
		$tag = (object)['name' => 'original'];
		$format = static fn(string $text) => strtoupper($text);
		$rows = new Collection(['a' => ['tag' => $tag, 'format' => $format, 'n' => 1]]);
		$shallow = $rows->copy();
		$deep = $rows->copy(true);
		$tag->name = 'changed';
		$this->assertSame('changed', $shallow->get('a')['tag']->name);
		$this->assertSame('original', $deep->get('a')['tag']->name);
		$this->assertSame($format, $deep['a']['format']);
		$this->assertSame(1, $deep['a']['n']);
		$this->assertSame(['a'], $deep->keys()->all());
	}

	/** Selecting keys preserves identity, while values() explicitly reindexes them. */
	public function testKeys(): void {
		$rows = new Collection(['a' => 3, 'b' => 1, 'c' => 2]);
		$this->assertTrue($rows->has('a', 'b'));
		$this->assertFalse($rows->has(['a', 'missing']));
		$this->assertTrue($rows->hasAny(['missing', 'c']));
		$this->assertFalse($rows->hasAny('missing', 'other'));
		$this->assertFalse((new Collection())->hasAny('a'));
		$this->assertSame('fallback', $rows->get('missing', 'fallback'));
		$this->assertSame(['a' => 3, 'c' => 2], $rows->only(['a', 'c'])->all());
		$this->assertSame(['b' => 1], $rows->except(['a', 'c'])->all());
		$this->assertSame(['c' => 2, 'b' => 1, 'a' => 3], $rows->reverse()->all());
		$this->assertSame(['b' => 1, 'c' => 2], $rows->slice(1)->all());
		$this->assertSame(['a' => 3], $rows->slice(0, 1)->all());
		$this->assertSame(['c' => 2], $rows->slice(-1)->all());
		$this->assertSame([], $rows->slice(0, 0)->all());
		$this->assertSame($rows->all(), $rows->slice(-10)->all());
		$this->assertSame('b', $rows->search('1'));
		$this->assertFalse($rows->search('1', true));
		$this->assertSame($rows->all(), iterator_to_array($rows->getIterator()));
	}

	/** Combining by key, by position and by value have different collision policies. */
	public function testCombining(): void {
		$left = new Collection(['a' => 3, 'b' => 5]);
		$right = new Collection(['b' => 7, 'c' => 3]);
		$this->assertSame(['a' => 3, 'b' => 5, 'c' => 3], $left->union($right)->all());
		$this->assertSame(['a' => 3, 'b' => 7, 'c' => 3], $left->replace($right)->all());
		$this->assertSame(['a' => 3], $left->intersect($right)->all());
		$this->assertSame([], $left->intersectAssoc($right)->all());
		$this->assertSame([3 => 'a', 5 => 'b'], $left->flip()->all());
		$this->assertSame(['a' => 7, 'b' => 3], $left->keys()->combine($right->values()->all())->all());
		$this->assertSame([[3, 7], [5, 3]], $left->values()->zip($right->values())->all());
		$this->assertSame([3, 5, 7, 3], $left->values()->concat($right->values())->all());
		$this->assertSame(['a' => 3, 'b' => 5], $left->all());
	}

	/** Remainders belong to the earliest partitions and no empty group is appended. */
	public function testPartitioning(): void {
		$numbers = new Collection([1, 2, 3, 4, 5]);
		$groups = $numbers->split(3);
		$this->assertSame([[1, 2], [3, 4], [5]], $groups->map(fn(Collection $g) => $g->all())->all());
		$this->assertSame($numbers->all(), $groups->collapse()->all());
		$this->assertSame([3, 4], $numbers->forPage(2, 2)->all());
		$this->assertSame([2, 4], $numbers->nth(2, 1)->all());
		$this->assertSame([1, 1, 2, 2], $numbers->slice(0, 2)->multiply(2)->all());
		$this->assertSame([1, 2, 0], $numbers->slice(0, 2)->pad(3, 0)->all());
		$this->assertCount(0, (new Collection())->split(3));
	}

	/** Mutations must be visible to subsequent array access and iteration. */
	public function testMutation(): void {
		$rows = new Collection([2]);
		$rows->prepend(1)->push(3, 4);
		$this->assertSame(2, $rows->pull(1));
		$this->assertSame([1, 3, 4], $rows->all());
		$rows[] = 5;
		$rows[0] = 2;
		$this->assertSame(5, $rows->pop());
		$this->assertSame([4, 3], $rows->pop(2)->all());
		$this->assertSame(2, $rows->firstOrFail());
		unset($rows[0]);
		$this->assertFalse(isset($rows[0]));
		$this->assertCount(0, $rows->pop(2));
		$this->assertSame(10, $rows->getOrPut('key', 10));
		$this->assertSame(10, $rows->getOrPut('key', 20));
		$this->assertSame(['key' => 10], iterator_to_array($rows));
	}

	/** Callback operations expose both keys and values, and reduce accepts a nonzero seed. */
	public function testCallbacks(): void {
		$rows = new Collection(['a' => 1, 'b' => 2]);
		$seen = [];
		$rows->each(static function ($value, $key) use (&$seen): void {
			$seen[$key] = $value;
		});
		$this->assertSame($rows->all(), $seen);
		$this->assertSame(['a' => 'a1', 'b' => 'b2'], $rows->transform(fn($v, $k) => $k . $v)->all());
		$this->assertTrue($rows->every(fn($v) => $v > 0));
		$this->assertFalse($rows->every(fn($v) => $v > 1));
		$this->assertSame(13, $rows->reduce(fn($sum, $v) => $sum + $v, 10));
		$this->assertSame([1, -1, 2, -2], $rows->flatMap(fn($v) => new Collection([$v, -$v]))->all());
		$this->assertSame([1, 2], (new Collection([0, 1, false, 2]))->filter()->all());
	}

	/** An empty collection fails explicitly when the caller requires a result. */
	public function testMissingFirst(): void {
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::INVALID_COLLECTION_VALUE);
		(new Collection())->firstOrFail();
	}

	/** Reject non-numeric inputs to prevent partial totals. */
	public function testInvalidSum(): void {
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::INVALID_COLLECTION_VALUE);
		(new Collection([2, 'missing']))->sum();
	}
}
