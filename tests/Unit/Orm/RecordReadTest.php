<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Core\Observability;
use Pair\Exceptions\PairException;
use Pair\Html\FormControls;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;
use Pair\Tests\Support\OrmClient;
use Pair\Tests\Support\OrmOrder;
use Pair\Tests\Support\OrmTestCase;

/** Check model resolution, filtering and the shape exposed to consumers. */
final class RecordReadTest extends OrmTestCase {

	/** Compare the persisted row without mutating the local record or its change tracker. */
	public function testChangeComparison(): void {
		$client = new OrmClient(1);
		$this->assertFalse($client->hasChanged());
		$client->fullName = 'New';
		$this->assertTrue($client->hasChanged());
		$this->assertSame('New', $client->fullName);
		$client->fullName = 'Anna';
		$this->pdo->exec("UPDATE orm_clients SET full_name = 'Changed' WHERE id = 1");
		$this->assertTrue($client->hasChanged());
		$this->assertTrue((new OrmClient(999))->hasChanged());
		$this->assertTrue((new OrmClient())->hasChanged());
	}

	/** The comparison must reload both parts of the key, in table order. */
	public function testCompoundComparison(): void {
		$order = new class([10, 1]) extends ActiveRecord {
			public const TABLE_NAME = OrmOrder::TABLE_NAME;
			public const TABLE_KEY = ['id', 'client_id'];
			protected ?int $id = null;
			protected ?int $clientId = null;
			protected string $title = '';

			/** Limit this model to the columns involved in the comparison. */
			protected static function getBinds(): array {
				return ['id' => 'id', 'clientId' => 'client_id', 'title' => 'title'];
			}
		};
		$this->assertFalse($order->hasChanged());
		$this->pdo->exec('UPDATE orm_orders SET client_id = 2 WHERE id = 10');
		$this->assertTrue($order->hasChanged());
	}

	/** A successful lookup keeps the stored key even when the comparison ignores case. */
	public function testStoredKey(): void {
		$this->pdo->exec('CREATE TABLE orm_codes (code TEXT PRIMARY KEY COLLATE NOCASE)');
		$this->pdo->exec("INSERT INTO orm_codes VALUES ('AbC')");
		$this->db->setTableDescription('orm_codes', ['code' => ['varchar(20)', 'NO', 'PRI', null, '']]);
		$record = new class('abc') extends ActiveRecord {
			public const TABLE_NAME = 'orm_codes';
			public const TABLE_KEY = 'code';
			protected ?string $code = null;
		};

		$this->assertTrue($record->isLoaded());
		$this->assertSame('AbC', $record->getId());
		$this->assertSame([], $record->updatedProperties);
		$missing = new $record('none');
		$this->assertFalse($missing->isLoaded());
		$this->assertSame('none', $missing->getId());
		$list = new \Pair\Orm\Collection([$record]);
		$this->assertTrue($list->contains(new $record('AbC')));
		$this->assertFalse($list->contains($missing));
	}

	/** Membership must use the mapped key, including every part of a compound key. */
	public function testRecordMembership(): void {
		$record = new class((object)['id' => 10, 'client_id' => 1]) extends ActiveRecord {
			public const TABLE_NAME = OrmOrder::TABLE_NAME;
			public const TABLE_KEY = ['id', 'client_id'];
			protected ?int $order = null;
			protected ?int $client = null;

			/** Neither key property is named id. */
			protected static function getBinds(): array {
				return ['order' => 'id', 'client' => 'client_id'];
			}
		};

		$list = new \Pair\Orm\Collection([$record]);
		$this->assertTrue($list->contains(new $record((object)['id' => 10, 'client_id' => 1])));
		$this->assertFalse($list->contains(new $record((object)['id' => 10, 'client_id' => 2])));
		$this->assertFalse($list->contains(new $record((object)['id' => null, 'client_id' => 1])));

		$clients = new \Pair\Orm\Collection([new OrmClient(1), new OrmClient()]);
		$this->assertFalse($clients->contains(new OrmOrder(1)));
		$this->assertFalse($clients->contains(new OrmClient(0)));
	}

	/** Map property names to columns and keep list and count filters in agreement. */
	public function testFilters(): void {
		$this->assertSame('client_id', OrmOrder::getMappedField('clientId'));
		$this->assertSame('clientId', OrmOrder::getMappedProperty('client_id'));
		$this->assertNull(OrmOrder::getMappedProperty('missing'));
		$this->assertSame(2, OrmOrder::countAllObjects(['clientId' => 1]));
		$this->assertSame(1, OrmOrder::countAllObjects(['clientId' => null]));
		$this->assertSame(13, OrmOrder::getAllObjects(['clientId' => null])->first()->id);
		$list = OrmOrder::getAllObjects(['paid' => true], ['amount' => 'desc', 'title']);
		$this->assertSame([12, 10], $list->pluck('id')->all());
		$this->assertTrue($list->first()->isLoaded());
		$this->assertSame('Bruno', OrmClient::getAllObjects(['fullName' => 'Bruno'], 'id')->first()->fullName);
		$this->assertCount(3, OrmClient::all());
	}

	/** Filtering, counting and hydrating several rows must not trigger per-row queries. */
	public function testQueryCount(): void {

		$_ENV['PAIR_OBSERVABILITY_ENABLED'] = true;
		$_ENV['PAIR_OBSERVABILITY_TRACE_SAMPLE_RATE'] = 1.0;
		$filters = ['clientId' => 1];

		$this->assertSame(2, OrmOrder::countAllObjects($filters));
		$orders = OrmOrder::getAllObjects($filters, ['paid' => 'desc', 'id']);
		$this->assertSame([10, 11], $orders->pluck('id')->all());

		$queries = array_filter(Observability::spans(), static fn($span) => 'db.query' === $span->name());
		$modes = array_map(static fn($span) => $span->attributes()['resultMode'], $queries);
		$this->assertSame([Database::COUNT, Database::OBJECT_LIST], array_values($modes));

	}

	/** A subclass can override column names, hydration and the prepared row by reference. */
	public function testModelHooks(): void {

		$model = new class extends ActiveRecord {

			public const TABLE_NAME = OrmClient::TABLE_NAME;
			public const TABLE_KEY = 'id';

			protected ?int $id = null;
			protected string $display = '';
			public array $events = [];

			/** Use a property name independent of the default schema mapping. */
			protected static function getBinds(): array {
				return ['id' => 'id', 'display' => 'full_name'];
			}

			/** Replace the row before type conversion. */
			protected function beforePopulate(\stdClass &$dbRow): void {
				$this->events[] = 'read';
				$dbRow = (object)['id' => $dbRow->id, 'full_name' => strtoupper($dbRow->full_name)];
			}

			/** Observe the mapped value after hydration. */
			protected function afterPopulate(): void {
				$this->events[] = $this->display;
			}

			/** Observe the value supplied by the caller. */
			protected function beforePrepareData(): void {
				$this->events[] = 'write ' . $this->display;
			}

			/** Replace the outgoing row without changing the model property. */
			protected function afterPrepareData(\stdClass &$dbObj): void {
				$this->events[] = array_keys((array)$dbObj);
				$dbObj = (object)['full_name' => strtolower($dbObj->full_name)];
			}
		};

		$this->assertSame(1, $model::countAllObjects(['display' => 'Anna']));
		$client = $model::getAllObjects(['display' => 'Anna'], ['display' => 'desc'])->first();
		$this->assertInstanceOf($model::class, $client);
		$this->assertTrue($client->isLoaded());
		$this->assertSame('ANNA', $client->getForm()->control('display')->value);
		$client->display = 'Anita';
		$this->assertTrue($client->update('display'));
		$this->assertSame(['read', 'ANNA', 'write Anita', ['full_name']], $client->events);
		$this->assertSame('Anita', $client->display);
		$this->assertSame('anita', $this->pdo->query('SELECT full_name FROM orm_clients WHERE id = 1')->fetchColumn());

	}

	/** Retain legacy notice handling for invalid count filters and list ordering. */
	public function testFilterNotices(): void {

		$notices = [];
		set_error_handler(static function (int $severity, string $message) use (&$notices): bool {
			$notices[] = $message;
			return true;
		}, E_USER_NOTICE);
		try {
			$this->assertSame(2, OrmOrder::countAllObjects(['missing' => 1, 'paid' => false]));
			$rows = OrmOrder::getAllObjects(['paid' => false], ['missing', 'id' => 'invalid']);
			$this->assertSame([11, 13], $rows->pluck('id')->all());
		} finally {
			restore_error_handler();
		}

		$this->assertCount(2, $notices);
		$this->assertStringContainsString('::countAllObjects()', $notices[0]);
		$this->assertStringContainsString('::getAllObjects()', $notices[1]);
		$this->assertSame(4, OrmOrder::countAllObjects(null));
		$this->assertSame(4, OrmOrder::getAllObjects(null)->count());

	}

	/** Refuse an unmapped property instead of silently returning the entire table. */
	public function testInvalidFilter(): void {
		$this->expectException(PairException::class);
		OrmOrder::getAllObjects(['absent' => 'x']);
	}

	/** Null, boolean and date criteria match stored values after conversion. */
	public function testAttributes(): void {
		$date = new \DateTime('2026-03-01 10:15:00');
		$this->assertSame(10, OrmOrder::findByAttributes((object)['paid' => true, 'placedAt' => $date])->id);
		$this->assertSame(13, OrmOrder::findByAttributes((object)['clientId' => null])->id);
		$this->assertNull(OrmOrder::findByAttributes((object)['title' => 'missing']));
		$this->assertSame(11, OrmOrder::firstWhere('title', 'Blue')->id);
		$this->assertSame(13, OrmOrder::firstWhere('amount', '<', 1)->id);
		$this->assertNull(OrmOrder::firstWhere('id', 99));
	}

	/** Immutable date filters follow the same binding rules as mutable dates. */
	public function testImmutableFilter(): void {
		$date = new \DateTimeImmutable('2026-03-01 10:15:00 UTC');
		$this->assertSame(10, OrmOrder::findByAttributes((object)['placedAt' => $date, 'paid' => true])?->id);
		$this->assertSame('UTC', $date->getTimezone()->getName());
	}

	/** A stdClass subclass can supply its fields through an iterator. */
	public function testAttributeIterator(): void {
		$fields = new class extends \stdClass implements \IteratorAggregate {
			/** This field is deliberately different from the iterator output. */
			public string $title = 'Red';

			/** Return only the effective filter. */
			public function getIterator(): \Traversable {
				yield 'title' => 'Blue';
			}
		};
		$this->assertSame(11, OrmOrder::findByAttributes($fields)?->id);
	}

	/** Model queries hydrate records and preserve key-based output across collection helpers. */
	public function testModelQueries(): void {
		$query = OrmOrder::where('paid', true)->orderBy('id');
		$this->assertTrue($query->hasModel());
		$this->assertSame(OrmOrder::class, $query->getModelClass());
		$orders = $query->get();
		$orders->eachInstanceOf(OrmOrder::class);
		$this->assertTrue($orders->first()->isLoaded());
		$this->assertSame([10, 12], array_keys($orders->toArray()));
		$this->assertSame(['Red', 'Green'], array_column($orders->toArray(), 'title'));
		$this->assertTrue($orders->contains(OrmOrder::find(10)));
		$this->assertFalse($orders->containsStrict(OrmOrder::find(11)));
		$this->assertSame([1 => 1, 2 => 1], $orders->countBy('clientId')->all());
		$this->assertSame($orders->last(), $orders->firstWhere('clientId', 2));
		$this->assertSame(12, $orders->where('amount', '>', 20)->first()->id);
		$this->assertSame(10, $orders->shift()->id);
		$this->assertTrue($orders->containsOneItem());
	}

	/** Each static shortcut keeps the model and targets the requested subset. */
	public function testScopes(): void {
		$this->assertSame(12, OrmOrder::latest('placed_at')->first()->id);
		$this->assertSame(10, OrmOrder::oldest('id')->first()->id);
		$this->assertSame(13, OrmOrder::orderBy('amount')->first()->id);
		$this->assertSame(2, OrmOrder::where('amount', '>', 10)->count());
		$this->assertSame(2, OrmOrder::whereBetween('id', [11, 12])->count());
		$this->assertSame(2, OrmOrder::whereIn('id', [11, 12])->count());
		$this->assertSame(1, OrmOrder::whereNotIn('id', [10, 11, 12])->count());
		$this->assertSame(1, OrmOrder::whereNull('client_id')->count());
		$this->assertSame(3, OrmOrder::whereNotNull('client_id')->count());
		$this->assertSame(10, OrmOrder::whereDate('placed_at', '2026-03-01')->first()->id);
		$this->assertSame(12, OrmOrder::whereTime('placed_at', '=', '12:00:00')->first()->id);
	}

	/** Calculated columns are accessible on reads but excluded from mapped persistence data. */
	public function testCustomColumns(): void {
		$sql = 'SELECT *, upper(full_name) AS display_name FROM orm_clients WHERE id >= ? ORDER BY id';
		$client = OrmClient::getObjectByQuery($sql, [2]);
		$this->assertSame('BRUNO', $client->displayName);
		$this->assertSame('BRUNO', $client->html('displayName'));
		$this->assertSame(['fullName' => 'Bruno'], (array)$client->convertToStdClass(['fullName']));
		$list = OrmClient::getObjectsByQuery($sql, [2]);
		$this->assertSame('CARLA', $list->last()->displayName);
		$this->assertSame(['id' => 3, 'fullName' => 'Carla'], $list->last()->toArray());
		$this->assertCount(0, OrmClient::getObjectsByQuery($sql, [4]));
	}

	/** Each relation must use the mapped key and ignore other clients' orders. */
	public function testRelations(): void {
		$order = OrmOrder::find(10);
		$client = $order->getParent('clientId', OrmClient::class);
		$this->assertSame('Anna', $client->fullName);
		$this->assertSame($client, $order->getParent('clientId'));
		$this->assertSame('Anna', $order->getParentProperty('clientId', 'fullName'));
		$this->assertNull(OrmOrder::find(13)->getParentProperty('clientId', 'fullName'));
		$this->assertEqualsCanonicalizing([10, 11], $client->getRelateds(OrmOrder::class)->pluck('id')->all());
		$this->assertFalse($client->isDeletable());
		$this->assertTrue($client->isReferenced());
		$unused = OrmClient::find(3);
		$this->assertCount(0, $unused->getRelateds(OrmOrder::class));
		$this->assertTrue($unused->isDeletable());
		$this->assertFalse($unused->isReferenced());
		$this->assertNull($order->getParent('amount'));
		$this->assertStringContainsString('amount', $order->getLastError());
	}

	/** Cached lists survive an external write only until explicit invalidation. */
	public function testCachedList(): void {
		$client = OrmClient::getObjectByCachedList('fullName', 'Anna');
		$this->pdo->exec("UPDATE orm_clients SET full_name = 'Anita' WHERE id = 1");
		$this->assertSame($client, OrmClient::getObjectByCachedList('id', 1));
		$this->assertNull(OrmClient::getObjectByCachedList('fullName', 'Anita'));
		OrmClient::unsetCachedList();
		$this->assertSame('Anita', OrmClient::getObjectByCachedList('id', 1)->fullName);
	}

	/** Internal state and dynamic columns do not leak into exported records. */
	public function testExport(): void {
		$client = OrmClient::find(1);
		$client->temporary = 'transient';
		$client->setCache('cache', 'internal');
		$client->addError('diagnostic');
		$expected = ['id' => 1, 'fullName' => 'Anna'];
		$this->assertSame($expected, $client->__debugInfo());
		$this->assertSame($expected, (array)$client->convertToStdClass([]));
		$this->assertSame($expected, json_decode(json_encode($client), true));
		$this->assertSame($expected, json_decode($client->toJson(), true));
		$restored = new OrmClient();
		$restored->unserialize($client->serialize());
		$this->assertSame($expected, $restored->toArray());
	}

	/** Date, CSV and HTML rendering must distinguish empty values from actual data. */
	public function testPresentation(): void {
		$order = OrmOrder::find(11);
		$this->assertSame([], $order->labels);
		$this->assertNull($order->formatDate('placedAt'));
		$this->assertNull($order->formatDateTime('placedAt'));
		$order->placedAt = 1700000000;
		$this->assertSame(1700000000, $order->placedAt->getTimestamp());
		$order->placedAt = '0000-00-00';
		$this->assertNull($order->placedAt);
		$order->title = "A&B\n<C>";
		$order->labels = ['a', 'b&c'];
		$this->assertSame("A&amp;B<br />\n&lt;C&gt;", $order->html('title'));
		$this->assertSame('a, b&amp;c', $order->html('labels'));
		$this->assertSame('11', $order->html('getId()'));
		$this->assertSame('', $order->html('unknown()'));
		$this->assertStringContainsString('unknown', $order->getLastError());
	}

	/** Form control types and limits follow the record bindings and column descriptions. */
	public function testForm(): void {
		// A native datetime input needs no localized picker or locale tables.
		$_COOKIE['InputTypesDatetime'] = '1';
		$form = OrmOrder::find(11)->getForm();
		$this->assertInstanceOf(FormControls\Hidden::class, $form->control('id'));
		$this->assertInstanceOf(FormControls\Number::class, $form->control('amount'));
		$this->assertInstanceOf(FormControls\Checkbox::class, $form->control('paid'));
		$this->assertInstanceOf(FormControls\Select::class, $form->control('labels'));
		$this->assertInstanceOf(FormControls\Datetime::class, $form->control('placedAt'));
		$this->assertInstanceOf(FormControls\Textarea::class, $form->control('details'));
		$this->assertSame(50, $form->control('title')->maxLength);
		$this->assertSame('Blue', $form->control('title')->value);
	}
}
