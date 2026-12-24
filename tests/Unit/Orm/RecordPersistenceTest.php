<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Tests\Support\OrmClient;
use Pair\Tests\Support\OrmOrder;
use Pair\Tests\Support\OrmTestCase;

/** Verify persisted values independently of the model that wrote them. */
final class RecordPersistenceTest extends OrmTestCase {

	/** Explicitly clearing a cached miss must permit a subsequent lookup. */
	public function testCachedNull(): void {

		$order = OrmOrder::findOrFail(10);
		$order->setCache('customer', null);
		$order->setCache('zero', 0);
		$this->assertTrue($order->issetCache('customer'));
		$order->unsetCache('customer');
		$this->assertFalse($order->issetCache('customer'));
		$this->assertSame(0, $order->getCache('zero'));
		$order->unsetCache('customer');
		$this->assertNull($order->getCache('customer'));

	}

	/** A deleted instance must be usable again without stale data or uninitialized trackers. */
	public function testDeleteState(): void {

		$order = new OrmOrder(10);
		$order->title = 'Changed';
		$order->setCache('note', 'cached');
		$order->extra = 'dynamic';

		// SQLite builds without DELETE LIMIT still support the same unique key predicate.
		$pdo = new class('sqlite::memory:') extends \PDO {
			/** Adapt only the final MySQL clause on a primary-key delete. */
			public function prepare(string $query, array $options = []): \PDOStatement|false {
				if (str_starts_with($query, 'DELETE FROM ') and str_ends_with($query, ' LIMIT 1')) {
					$query = substr($query, 0, -8);
				}
				return parent::prepare($query, $options);
			}
		};
		$pdo->exec('CREATE TABLE orm_orders (id INTEGER PRIMARY KEY)');
		$pdo->exec('INSERT INTO orm_orders VALUES (10), (11)');
		$this->setInaccessibleProperty($this->db, 'handler', $pdo);

		$this->assertTrue($order->delete());
		$this->assertSame([11], $pdo->query('SELECT id FROM orm_orders')->fetchAll(\PDO::FETCH_COLUMN));
		$this->assertFalse($order->loadedFromDb);
		$this->assertNull($order->id);
		$this->assertSame([], $order->changes());
		$this->assertSame([], $order->dynamicProperties);
		$this->assertNull($order->getCache('note'));
		$order->title = 'New';
		$this->assertSame(['title'], $order->changes());

	}

	/** Reload clears model properties independently of the model's public iterator. */
	public function testIterableReload(): void {

		$record = new class(1) extends \Pair\Orm\ActiveRecord implements \IteratorAggregate {
			public const TABLE_NAME = 'orm_clients';
			public const TABLE_KEY = 'id';
			protected int $id;
			protected string $fullName;
			public string $note = 'stale';

			/** Expose a public projection that deliberately omits internal properties. */
			public function getIterator(): \Traversable {
				yield 'fullName' => $this->fullName;
			}
		};
		$this->pdo->exec("UPDATE orm_clients SET full_name = 'Alba' WHERE id = 1");
		$record->reload();
		$this->assertSame(['fullName' => 'Alba'], iterator_to_array($record));
		$this->assertFalse(isset($record->note));

	}

	/** A partial update must not make the instance report audit values absent from SQL. */
	public function testAuditSubset(): void {

		$this->pdo->exec('CREATE TABLE orm_audit (id INTEGER PRIMARY KEY, title TEXT, created_at TEXT, created_by INTEGER, updated_at TEXT, updated_by INTEGER)');
		$this->db->setTableDescription('orm_audit', [
			'id' => ['int', 'NO', 'PRI', null, ''],
			'title' => ['varchar(80)', 'NO', '', null, ''],
			'created_at' => ['datetime', 'NO', '', null, ''],
			'created_by' => ['int', 'NO', '', null, ''],
			'updated_at' => ['datetime', 'NO', '', null, ''],
			'updated_by' => ['int', 'NO', '', null, '']
		]);
		$user = (new \ReflectionClass(\Pair\Models\User::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($user, 'id', 11);
		\Pair\Core\Application::getInstance()->currentUser = $user;

		$record = new class extends \Pair\Orm\ActiveRecord {
			public const TABLE_NAME = 'orm_audit';
			public const TABLE_KEY = 'id';
			protected int $id;
			protected string $title;
			protected \DateTime $createdAt;
			protected int $createdBy;
			protected \DateTime $updatedAt;
			protected int $updatedBy;

			/** Register only the mapped timestamp conversions. */
			protected function _init(): void {
				$this->bindAsDatetime('createdAt', 'updatedAt');
			}
		};
		$record->id = 1;
		$record->title = 'First';
		$record->updatedAt = '2000-01-01 10:00:00';
		$this->assertTrue($record->create());
		$this->assertInstanceOf(\DateTime::class, $record->createdAt);
		$this->assertSame(11, $record->createdBy);
		$this->assertSame(11, $record->updatedBy);

		$this->setInaccessibleProperty($user, 'id', 22);
		$record->title = 'Changed';
		$this->assertTrue($record->update('title'));
		$row = $this->pdo->query('SELECT * FROM orm_audit')->fetch(\PDO::FETCH_OBJ);
		$this->assertSame('Changed', $row->title);
		$this->assertSame('2000-01-01 10:00:00', $row->updated_at);
		$this->assertSame($row->updated_at, $record->updatedAt->format('Y-m-d H:i:s'));
		$this->assertSame($row->updated_by, $record->updatedBy);

		$this->assertTrue($record->update(['updatedAt', 'updatedBy']));
		$row = $this->pdo->query('SELECT * FROM orm_audit')->fetch(\PDO::FETCH_OBJ);
		$this->assertNotSame('2000-01-01 10:00:00', $row->updated_at);
		$this->assertSame($row->updated_at, $record->updatedAt->format('Y-m-d H:i:s'));
		$this->assertSame(22, $row->updated_by);
		$this->assertSame(11, $row->created_by);

	}

	/** A generated SET control must submit column values and retain every selected item. */
	public function testSetControl(): void {

		$_COOKIE['InputTypesDatetime'] = '1';
		$order = OrmOrder::findOrFail(11);
		$order->labels = ['a', 'b'];
		$field = $order->getForm()->control('labels');
		$html = $field->render();
		$this->assertStringContainsString('name="labels[]"', $html);
		$this->assertStringContainsString('value="a" selected="selected"', $html);
		$this->assertStringContainsString('value="b" selected="selected"', $html);

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = ['labels' => ['b', 'a']];
		$request = $_REQUEST;
		try {
			$_REQUEST = $_POST;
			$this->assertTrue($field->validate());
			$order->populateByRequest('labels');
		} finally {
			$_REQUEST = $request;
		}
		$this->assertSame(['b', 'a'], $order->labels);
		$this->assertTrue($order->update('labels'));
		$this->assertSame(['b', 'a'], OrmOrder::findOrFail(11)->labels);

	}

	/** A malformed multiple selection must never become the literal string "Array". */
	public function testNestedChoices(): void {

		$order = OrmOrder::findOrFail(10);
		$labels = $order->labels;
		$request = $_REQUEST;
		try {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_REQUEST = $_POST = ['labels' => ['a', ['b']]];
			$this->assertFalse($order->populateByRequest('labels'));
			$this->assertSame($labels, $order->labels);
			$_REQUEST = $_POST = ['labels' => ['', '0']];
			$this->assertTrue($order->populateByRequest('labels'));
			$this->assertSame(['0'], $order->labels);
			$title = $order->title;
			$_REQUEST = $_POST = ['title' => ['a']];
			$this->assertFalse($order->populateByRequest('title'));
			$this->assertSame($title, $order->title);
		} finally {
			$_REQUEST = $request;
		}

	}

	/** Zero is a valid CSV value and must survive storage as well as validation. */
	public function testCsvZero(): void {

		$order = OrmOrder::findOrFail(10);
		$order->labels = ['a', '0', ''];
		$this->assertTrue($order->update('labels'));
		$this->assertSame(['a', '0'], OrmOrder::findOrFail(10)->labels);

	}

	/** A decoded JSON object can be edited in a textarea and round-tripped as JSON. */
	public function testJsonField(): void {

		$_COOKIE['InputTypesDatetime'] = '1';
		$order = OrmOrder::findOrFail(10);
		$field = $order->getForm()->control('details');
		$this->assertSame('{"qty":2}', $field->caption);
		$this->assertStringContainsString('{&quot;qty&quot;:2}', $field->render());
		$order->details = ['a', 'b'];
		$this->assertSame('["a","b"]', $order->getForm()->control('details')->caption);

	}

	/** A single token revocation must persist both timestamps in the same row. */
	public function testTokenRevocation(): void {
		$this->pdo->exec('CREATE TABLE api_tokens (id INTEGER PRIMARY KEY, revoked_at TEXT, updated_at TEXT)');
		$this->pdo->exec("INSERT INTO api_tokens VALUES (1, NULL, '2000-01-01 00:00:00')");
		$this->db->setTableDescription('api_tokens', \Pair\Models\ApiToken::TABLE_DESCRIPTION);
		$token = new \Pair\Models\ApiToken();
		$token->id = 1;
		$this->assertTrue($token->revoke());
		$row = $this->pdo->query('SELECT * FROM api_tokens WHERE id = 1')->fetch(\PDO::FETCH_ASSOC);
		$this->assertSame($token->revokedAt->format('Y-m-d H:i:s'), $row['revoked_at']);
		$this->assertSame($token->updatedAt->format('Y-m-d H:i:s'), $row['updated_at']);
	}

	/** Round-trip typed values, then prove a partial update leaves other columns alone. */
	public function testStore(): void {
		// SQLite treats an explicit zero as an ID, unlike MySQL AUTO_INCREMENT.
		$order = new OrmOrder(14);
		$order->title = "L'ordine";
		$order->clientId = '2';
		$order->amount = '23.75';
		$order->paid = 1;
		$order->labels = ['a', 'b'];
		$order->details = (object)['qty' => 3];
		$order->placedAt = '2026-03-05 13:15:00';
		$this->assertTrue($order->store());
		$this->assertSame(14, $order->getId());
		$this->assertSame([], $order->changes());
		$row = $this->pdo->query('SELECT * FROM orm_orders WHERE id = 14')->fetch(\PDO::FETCH_ASSOC);
		$this->assertSame([
			'id' => 14, 'client_id' => 2, 'title' => "L'ordine", 'paid' => 1,
			'amount' => 23.75, 'labels' => 'a,b', 'details' => '{"qty":3}',
			'placed_at' => '2026-03-05 13:15:00', 'title_size' => 8
		], $row);

		$loaded = OrmOrder::findOrFail(14);
		$this->assertTrue($loaded->paid);
		$this->assertSame(['a', 'b'], $loaded->labels);
		$this->assertSame(3, $loaded->details->qty);
		$this->assertSame('2026-03-05', $loaded->formatDate('placedAt', 'Y-m-d'));
		$this->assertSame('13:15', $loaded->formatDateTime('placedAt', 'H:i'));
		$loaded->title = 'New';
		$loaded->amount = 999;
		$this->assertTrue($loaded->update('title'));
		$loaded->reload();
		$this->assertSame(23.75, $loaded->amount);
		$this->assertSame('New', $loaded->title);
		$this->assertSame(3, $loaded->titleSize);
	}

	/** A missing mandatory date uses the column-specific zero value on write. */
	public function testDateColumns(): void {

		$this->pdo->exec('CREATE TABLE orm_dates (id INTEGER PRIMARY KEY, day TEXT, moment TEXT)');
		$this->pdo->exec('INSERT INTO orm_dates (id) VALUES (1)');
		$this->db->setTableDescription('orm_dates', [
			'id' => ['int', 'NO', 'PRI', null, ''],
			'day' => ['date', 'NO', '', null, ''],
			'moment' => ['datetime', 'NO', '', null, '']
		]);

		$record = new class((object)['id' => 1, 'day' => '0000-00-00', 'moment' => '0000-00-00 00:00:00']) extends \Pair\Orm\ActiveRecord {
			public const TABLE_NAME = 'orm_dates';
			public const TABLE_KEY = 'id';
			protected int $id;
			protected ?\DateTime $day;
			protected ?\DateTime $moment;

			/** Both bindings use the same cast, but different SQL column types. */
			protected function _init(): void {
				$this->bindAsDatetime('day', 'moment');
			}
		};

		$this->assertNull($record->day);
		$this->assertNull($record->moment);
		$this->assertTrue($record->update(['day', 'moment']));
		$this->assertSame(['0000-00-00', '0000-00-00 00:00:00'],
			$this->pdo->query('SELECT day, moment FROM orm_dates WHERE id = 1')->fetch(\PDO::FETCH_NUM));

		$moment = new \DateTime('2026-03-01 10:00:00+02:00');
		$record->moment = $moment;
		$this->assertSame($moment, $record->moment);
		$this->assertTrue($record->update('moment'));
		$this->assertSame($moment->format('Y-m-d H:i:s'),
			$this->pdo->query('SELECT moment FROM orm_dates WHERE id = 1')->fetchColumn());

	}

	/** The update branch must not insert a duplicate or erase omitted nullable columns. */
	public function testUpdate(): void {
		$order = OrmOrder::findOrFail(10);
		$order->clientId = null;
		$order->paid = false;
		$order->updateNotNull();
		$order->reload();
		$this->assertSame(1, $order->clientId);
		$this->assertFalse($order->paid);
		$order->clientId = '';
		$this->assertTrue($order->store());
		$this->assertNull(OrmOrder::find(10)->clientId);
		$this->assertSame(4, OrmOrder::countAllObjects());
	}

	/** Retain the requested primary key after a lookup misses without claiming a loaded row. */
	public function testMissingRow(): void {
		$client = new OrmClient(42);
		$this->assertFalse($client->isLoaded());
		$this->assertFalse($client->existsInDb());
		$this->assertTrue($client->areKeysPopulated());
		$this->assertNull(OrmClient::find(42));
		$client->fullName = 'Dora';
		$client->store();
		$this->assertTrue(OrmClient::exists(42));
		$this->assertSame('Dora', OrmClient::getLast()->fullName);
		$this->assertSame(3, $client->getPrevious()->id);
		$this->assertNull(OrmClient::find(1)->getPrevious());
	}

	/** Reject an absent amount before any insert can reach the table. */
	public function testMissingAmount(): void {
		try {
			(new OrmOrder())->create();
			$this->fail('A non-nullable amount is required.');
		} catch (PairException $e) {
			$this->assertSame(ErrorCodes::ERROR_INVALID_DATA, $e->getCode());
			$this->assertSame(4, OrmOrder::countAllObjects());
		}
	}

	/** Duplicate assignments are tracked once and generated columns remain read-only. */
	public function testChanges(): void {
		$order = OrmOrder::find(10);
		$order->title = 'Red';
		$this->assertSame([], $order->changes());
		$order->title = 'Rose';
		$order->title = 'Orange';
		$order->titleSize = 100;
		$this->assertSame(['title'], $order->changes());
		$this->assertSame(3, $order->titleSize);
		$this->assertStringContainsString('title_size', $order->getLastError());
		$order->setCache('preview', 10);
		$order->reload();
		$this->assertSame('Red', $order->title);
		$this->assertSame([], $order->changes());
		$this->assertFalse($order->issetCache('preview'));
		$this->assertSame([], $order->getErrors());
	}

	/** Request hydration only touches allowlisted fields, including unchecked checkboxes. */
	public function testPostFields(): void {
		$order = OrmOrder::find(10);
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = ['title' => 'New', 'amount' => '999', 'id' => '22'];
		$request = $_REQUEST;
		try {
			$_REQUEST = $_POST;
			$order->populateByRequest('title', 'paid');
		} finally {
			$_REQUEST = $request;
		}
		$this->assertSame(10, $order->id);
		$this->assertSame('New', $order->title);
		$this->assertFalse($order->paid);
		$this->assertSame(12.5, $order->amount);
	}

	/** A clone has independent identity, diagnostics and cached values. */
	public function testClone(): void {
		$client = OrmClient::find(1);
		$client->addError('original');
		$client->setCache('hint', 'saved');
		$copy = clone $client;
		$this->assertFalse($copy->isLoaded());
		$this->assertFalse($copy->areKeysPopulated());
		$this->assertSame('Anna', $copy->fullName);
		$this->assertSame([], $copy->getErrors());
		$this->assertNull($copy->getCache('hint'));
		$this->assertSame('saved', $client->getCache('hint'));
		$client->unsetCache('hint');
		$this->assertFalse($client->issetCache('hint'));
		$this->assertSame(1, $client->id);
	}
}
