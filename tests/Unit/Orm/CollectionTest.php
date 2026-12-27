<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Exceptions\PairException;
use Pair\Orm\Collection;
use Pair\Tests\Support\TestCase;

/**
 * Covers Pair collection behavior that is not tied to database-backed records.
 */
class CollectionTest extends TestCase {

	/**
	 * Define the minimal Router constant needed when PairException logs failures.
	 */
	protected function setUp(): void {

		parent::setUp();

		if (!defined('URL_PATH')) {
			define('URL_PATH', null);
		}

	}

	/** A private or throwing clone hook must preserve the original object. */
	public function testCloneFallback(): void {

		$private = new class {
			/** Prevent cloning by the collection. */
			private function __clone() {}
		};
		$throwing = new class {
			/** Simulate a resource that cannot be duplicated. */
			public function __clone(): void {
				throw new \RuntimeException('Cannot duplicate');
			}
		};
		$plain = new \stdClass();
		$copy = (new Collection([$private, $throwing, $plain]))->copy(true);
		$this->assertSame($private, $copy->get(0));
		$this->assertSame($throwing, $copy->get(1));
		$this->assertNotSame($plain, $copy->get(2));

	}

	/**
	 * Verify associative collection keys are exposed correctly through Iterator.
	 */
	public function testAssociativeKeysRemainIterable(): void {

		$collection = new Collection([
			'a' => 1,
			'b' => 2,
		]);

		$items = [];

		foreach ($collection as $key => $value) {
			$items[$key] = $value;
		}

		$this->assertSame(['a' => 1, 'b' => 2], $items);

	}

	/**
	 * Verify key-preserving collection operations still return iterable collections.
	 */
	public function testKeyPreservingOperationsRemainIterable(): void {

		$collection = new Collection([
			'a' => 1,
			'b' => 2,
			'c' => 3,
		]);

		$items = [];

		foreach ($collection->slice(1) as $key => $value) {
			$items[$key] = $value;
		}

		$this->assertSame(['b' => 2, 'c' => 3], $items);

	}

	/**
	 * Verify numeric collections can be averaged directly and empty averages remain stable.
	 */
	public function testAverageHandlesNumericAndEmptyCollections(): void {

		$this->assertSame(2.0, (new Collection([1, 2, 3]))->avg());
		$this->assertSame(0.0, (new Collection())->avg());

	}

	/**
	 * Verify keyed numeric values still support average calculations.
	 */
	public function testAverageHandlesKeyedObjectValues(): void {

		$collection = new Collection([
			(object)['score' => 2],
			(object)['score' => 4],
		]);

		$this->assertSame(3.0, $collection->avg('score'));

	}

	/**
	 * Verify invalid chunk sizes fail instead of creating an infinite loop.
	 */
	public function testChunkRejectsNonPositiveSizes(): void {

		$this->expectException(PairException::class);

		(new Collection([1, 2, 3]))->chunk(0);

	}

	/** Fixed-size chunks preserve the final partial group. */
	public function testChunks(): void {

		$chunks = (new Collection([1, 2, 3]))->chunk(2);

		$this->assertSame([[1, 2], [3]], $chunks->all());

	}

	/** Verify both callback paths of the retained conditional helpers. */
	public function testConditions(): void {
		$yes = static fn(Collection $items): int => count($items);
		$no = static fn(Collection $items): int => -1;
		$empty = new Collection([]);
		$filled = new Collection([1, 2]);
		$this->assertSame(0, $empty->whenEmpty($yes, $no));
		$this->assertSame(-1, $filled->whenEmpty($yes, $no));
		$this->assertSame(2, $filled->whenNotEmpty($yes, $no));
		$this->assertSame(-1, $empty->whenNotEmpty($yes, $no));
	}

}
