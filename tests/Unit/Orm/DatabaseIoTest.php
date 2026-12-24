<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Models\Acl;
use Pair\Orm\Database;
use Pair\Tests\Support\OrmTestCase;

/** Exercise the PDO paths through public reads, writes and streaming. */
final class DatabaseIoTest extends OrmTestCase {

	/** Preserve zero and SQL NULL while binding booleans and dates. */
	public function testScalars(): void {
		$this->assertSame(0, Database::value('SELECT paid FROM orm_orders WHERE id = ?', [11]));
		$this->assertNull(Database::value('SELECT client_id FROM orm_orders WHERE id = ?', [13]));
		$this->assertSame(10, Database::value('SELECT id FROM orm_orders WHERE paid = ? AND placed_at = ?',
			[true, new \DateTime('2026-03-01 10:15:00')]));
		$this->assertSame([['value' => null]], Database::load('SELECT ? AS value', [null], Database::DICTIONARY));
		$this->assertSame([], Database::load('SELECT * FROM orm_orders WHERE 0', [], Database::DICTIONARY));
	}

	/** Missing rows must remain distinct from zero and an empty string. */
	public function testMissingScalar(): void {
		$sql = 'SELECT paid FROM orm_orders WHERE id = ?';
		$this->assertSame(0, Database::value($sql, [11]));
		$this->assertSame('', Database::value('SELECT labels FROM orm_orders WHERE id = ?', [11]));
		$this->assertSame([], Database::load($sql, [42]));
		$this->assertNull(Database::value($sql, [42]));
		$this->assertNull(Database::load($sql, [42], Database::RESULT));
	}

	/** A read without setQuery must not execute a previous write or access an uninitialized property. */
	public function testUnstagedRead(): void {
		$this->db->exec("UPDATE orm_clients SET full_name = full_name || '!' WHERE id = 1");
		foreach (['loadCount', 'loadObjectList'] as $method) {
			try {
				$this->db->$method();
				$this->fail('A legacy read requires an explicitly staged query.');
			} catch (\LogicException $e) {
				$this->assertStringContainsString('setQuery', $e->getMessage());
			}
		}
		$this->assertSame('Anna!', Database::value('SELECT full_name FROM orm_clients WHERE id = 1'));
	}

	/** A scalar consumer with a string return type must handle missing relations. */
	public function testAclModuleName(): void {
		$this->pdo->exec('CREATE TABLE rules (id INTEGER PRIMARY KEY, module_id INTEGER)');
		$this->pdo->exec('CREATE TABLE modules (id INTEGER PRIMARY KEY, name TEXT)');
		$this->pdo->exec('INSERT INTO rules VALUES (1, 2)');
		$acl = new Acl((object)['id' => 3, 'rule_id' => 1, 'group_id' => 4, 'is_default' => 0]);
		$this->assertSame('', $acl->getModuleName());
		$this->pdo->exec("INSERT INTO modules VALUES (2, 'orders')");
		$this->assertSame('orders', $acl->getModuleName());
	}

	/** Reusing a stored statement with new parameters must not reuse old rows. */
	public function testStoredReads(): void {
		$this->db->setQuery('SELECT COUNT(*) FROM orm_orders WHERE client_id = ?');
		$this->assertSame(2, $this->db->loadCount([1]));
		$this->assertSame(0, $this->db->loadCount([3]));
		$this->db->setQuery('SELECT title FROM orm_orders WHERE client_id = :client ORDER BY id');
		$this->assertSame(['Red', 'Blue'], array_column($this->db->loadObjectList(['client' => 1]), 'title'));
		$this->assertSame([], $this->db->loadObjectList(['client' => 3]));
	}

	/** A partially consumed stream must also release the cursor before subsequent writes. */
	public function testStreaming(): void {
		$sql = 'SELECT id, title FROM orm_orders WHERE paid = ? ORDER BY id';
		$source = Database::iterateDictionary($sql, [true]);
		$this->assertSame(['id' => 10, 'title' => 'Red'], $source->current());
		unset($source);
		$this->assertSame(1, Database::run('UPDATE orm_orders SET paid = 0 WHERE id = ?', [10]));
		$this->assertSame([['id' => 12, 'title' => 'Green']], iterator_to_array(Database::iterateDictionary($sql, [true])));
		$this->assertSame([], iterator_to_array(Database::iterateDictionary('SELECT * FROM orm_orders WHERE 0')));
	}

	/** Deferred failures surface on iteration and preserve their original PDO cause. */
	public function testStreamFailure(): void {
		$rows = Database::iterateDictionary('SELECT * FROM missing_fixture');
		try {
			$rows->rewind();
			$this->fail('An invalid cursor must raise an exception.');
		} catch (PairException $e) {
			$this->assertSame(ErrorCodes::DB_QUERY_FAILED, $e->getCode());
			$this->assertInstanceOf(\PDOException::class, $e->getPrevious());
		}
	}

	/** Generated values come from the database, and an empty key must never update all rows. */
	public function testObjectWrites(): void {
		$row = (object)[
			'client_id' => null, 'title' => "Caffè d'orzo", 'paid' => true, 'amount' => 0,
			'labels' => 'a', 'placed_at' => new \DateTime('2026-01-03 15:00:00'), 'title_size' => -1
		];
		$this->assertTrue($this->db->insertObject('orm_orders', $row));
		$id = $this->db->getLastInsertId();
		[$saved] = Database::load('SELECT * FROM orm_orders WHERE id = ?', [$id], Database::DICTIONARY);
		$this->assertSame(1, $saved['paid']);
		$this->assertSame('2026-01-03 15:00:00', $saved['placed_at']);
		$this->assertSame($row->title, $saved['title']);
		$this->assertSame(mb_strlen($row->title), $saved['title_size']);
		$this->assertNull($saved['client_id']);

		$change = (object)['title_size' => 0, 'title' => 'New'];
		$this->assertSame(0, $this->db->updateObject('orm_orders', $change, new \stdClass()));
		$this->assertSame(0, $this->db->updateObject('orm_orders', $change, (object)['id' => $id, 'paid' => 0]));
		$this->assertSame(1, $this->db->updateObject('orm_orders', $change, (object)['id' => $id, 'paid' => 1]));
		$this->assertSame(3, Database::value('SELECT title_size FROM orm_orders WHERE id = ?', [$id]));
		$this->assertSame(1, Database::value("SELECT COUNT(*) FROM orm_orders WHERE title = 'New'"));
	}

	/** Scalar and streaming reads must bind immutable timestamps identically. */
	public function testImmutableBindings(): void {
		$date = new \DateTimeImmutable('2026-03-01 10:15:00 UTC');
		$sql = 'SELECT id FROM orm_orders WHERE placed_at = ?';
		$this->assertSame(10, Database::value($sql, [$date]));
		$this->assertSame([['id' => 10]], iterator_to_array(Database::iterateDictionary($sql, [$date])));
	}

	/** Reading version metadata must not replace the legacy staged query. */
	public function testStagedVersion(): void {
		$this->pdo->createFunction('VERSION', static fn(): string => '8.4.fixture');
		$this->db->setQuery('SELECT COUNT(*) FROM orm_clients');
		$this->assertSame('8.4.fixture', $this->db->getMysqlVersion());
		$this->assertSame(3, $this->db->loadCount());
	}

	/** An intervening write must never be replayed by a subsequent read. */
	public function testStagedWrite(): void {
		$this->db->setQuery('SELECT full_name FROM orm_clients WHERE id = 1');
		$this->db->exec("UPDATE orm_clients SET full_name = full_name || '!' WHERE id = 1");
		$rows = $this->db->loadObjectList();
		$this->assertSame('Anna!', Database::value('SELECT full_name FROM orm_clients WHERE id = 1'));
		$this->assertSame(['Anna!'], array_column($rows, 'full_name'));
	}

	/** Inserting an object leaves the staged count available for reuse. */
	public function testStagedInsert(): void {
		$this->db->setQuery('SELECT COUNT(*) FROM orm_clients');
		$this->assertTrue($this->db->insertObject('orm_clients', (object)['full_name' => 'New']));
		$this->assertSame(4, $this->db->loadCount());
		$this->assertSame(4, Database::value('SELECT COUNT(*) FROM orm_clients'));
	}

	/** Only one server version lookup should be needed during a connection. */
	public function testVersionCache(): void {
		$calls = 0;
		$this->pdo->createFunction('VERSION', static function () use (&$calls): string {
			$calls++;
			return '8.4.fixture';
		});
		$this->assertTrue($this->db->isConnected());
		$this->assertSame('8.4.fixture', $this->db->getMysqlVersion());
		$this->assertSame('8.4.fixture', $this->db->getMysqlVersion());
		$this->assertSame(1, $calls);
		$this->db->disconnect();
		$this->assertFalse($this->db->isConnected());
	}
}
