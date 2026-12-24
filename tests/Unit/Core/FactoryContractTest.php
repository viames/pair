<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Api\Resource;
use Pair\Helpers\Translator;
use Pair\Orm\Collection;
use Pair\Orm\Query;
use PHPUnit\Framework\TestCase;

/** Subclasses may add optional constructor arguments and retain late static binding. */
final class FactoryContractTest extends TestCase {

	/** The collection itself, derived values and split groups retain the subclass. */
	public function testCollection(): void {

		$source = new ExtendedCollection([1, 2]);
		$this->assertInstanceOf(ExtendedCollection::class, $source->copy(true));
		$this->assertInstanceOf(ExtendedCollection::class, $source->map(static fn(int $i) => 2 * $i));
		$groups = $source->split(2);
		$this->assertInstanceOf(ExtendedCollection::class, $groups);
		$this->assertInstanceOf(ExtendedCollection::class, $groups->first());
		$this->assertSame([1], $groups->first()->all());

	}

	/** Builders are created with a table name and also with no arguments. */
	public function testQuery(): void {

		$query = ExtendedQuery::table('orders');
		$this->assertInstanceOf(ExtendedQuery::class, $query);
		$query->whereNested(function (Query $nested): void {
			$this->assertInstanceOf(ExtendedQuery::class, $nested);
			$nested->where('id', 3);
		})->havingNested(function (Query $nested): void {
			$this->assertInstanceOf(ExtendedQuery::class, $nested);
			$nested->having('id', '>', 1);
		})->selectSub(function (Query $subquery): void {
			$this->assertInstanceOf(ExtendedQuery::class, $subquery);
			$subquery->from('other')->select('id');
		}, 'other_id');

	}

	/** Each item is passed to the concrete resource constructor. */
	public function testResource(): void {

		$this->assertSame([['value' => 0], ['value' => null]], ExtendedResource::collection([0, null]));

	}

	/** The private singleton constructor does not prevent independent subclass initialization. */
	public function testTranslator(): void {

		$instance = ExtendedTranslator::getInstance();
		$this->assertInstanceOf(ExtendedTranslator::class, $instance);
		$this->assertSame($instance, ExtendedTranslator::getInstance());

	}

}

final class ExtendedCollection extends Collection {

	/** Add an optional parameter without changing the array accepted by the factory. */
	public function __construct(?array $array = null, public bool $custom = false) {
		parent::__construct($array);
	}

}

/** @extends Query<\stdClass> */
final class ExtendedQuery extends Query {

	/** Support both the table factory and the anonymous nested builder. */
	public function __construct(?string $table = null, public bool $custom = false) {
		parent::__construct($table);
	}

}

final class ExtendedResource extends Resource {

	/** A resource may add optional presentation settings. */
	public function __construct(mixed $data, private string $key = 'value') {
		parent::__construct($data);
	}

	/** Expose the supplied value under the configured key. */
	public function toArray(): array {
		return [$this->key => $this->data];
	}

}

final class ExtendedTranslator extends Translator {

	protected static Translator $instance;

	/** Do not load a database locale for this independent singleton. */
	public function __construct(public string $language = 'it') {}

}
