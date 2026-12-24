<?php

declare(strict_types=1);

namespace Pair\Tests\Support;

use Pair\Core\Application;
use Pair\Core\Logger;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/** Run the real ORM against an isolated connection with MySQL-style column metadata. */
abstract class OrmTestCase extends TestCase {

	protected Database $db;
	protected \Pdo\Sqlite $pdo;
	private array $saved = [];

	/** Replace request-local singletons before any model can resolve a connection. */
	protected function setUp(): void {
		parent::setUp();

		if (!defined('BASE_TIMEZONE')) {
			define('BASE_TIMEZONE', 'UTC');
		}
		if (!defined('URL_PATH')) {
			define('URL_PATH', null);
		}
		$_ENV['PAIR_LOGGER_DISABLED'] = true;

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->headless();
		$this->replaceStatic(Application::class, 'instance', $app);
		$this->replaceStatic(Logger::class, 'instance', null);
		$this->replaceStatic(ActiveRecord::class, 'nullableColumns', []);
		$this->replaceStatic(ActiveRecord::class, 'tableClassMap', []);
		$this->replaceStatic(Database::class, 'instance', null);
		$this->db = Database::getInstance();
		$this->pdo = new \Pdo\Sqlite('sqlite::memory:');
		$this->setInaccessibleProperty($this->db, 'handler', $this->pdo);
		$this->pdo->exec('PRAGMA foreign_keys = ON');
		$this->pdo->exec('CREATE TABLE orm_clients (id INTEGER PRIMARY KEY, full_name TEXT NOT NULL)');
		$this->pdo->exec('CREATE TABLE orm_orders (
			id INTEGER PRIMARY KEY, client_id INTEGER REFERENCES orm_clients(id) ON DELETE RESTRICT,
			title TEXT NOT NULL, paid INTEGER NOT NULL, amount REAL NOT NULL, labels TEXT NOT NULL, details TEXT,
			placed_at TEXT, title_size INTEGER GENERATED ALWAYS AS (length(title)) VIRTUAL
		)');
		$this->pdo->exec("INSERT INTO orm_clients VALUES (1, 'Anna'), (2, 'Bruno'), (3, 'Carla')");
		$this->pdo->exec("INSERT INTO orm_orders (id, client_id, title, paid, amount, labels, details, placed_at) VALUES
			(10, 1, 'Red', 1, 12.5, 'a,b', '{\"qty\":2}', '2026-03-01 10:15:00'),
			(11, 1, 'Blue', 0, 7.5, '', NULL, NULL),
			(12, 2, 'Green', 1, 30, 'b', NULL, '2026-03-03 12:00:00'),
			(13, NULL, 'Grey', 0, 0, '', NULL, NULL)");

		// SQLite has no MySQL information_schema or DESCRIBE. Supply just those results.
		$key = (object)[
			'TABLE_NAME' => 'orm_orders', 'COLUMN_NAME' => 'client_id',
			'REFERENCED_TABLE_NAME' => 'orm_clients', 'REFERENCED_COLUMN_NAME' => 'id',
			'DELETE_RULE' => 'RESTRICT'
		];
		$this->setInaccessibleProperty($this->db, 'definitions', [
			'orm_clients' => ['foreignKeys' => [], 'inverseForeignKeys' => [$key]],
			'orm_orders' => ['foreignKeys' => [$key], 'inverseForeignKeys' => []]
		]);
		$id = ['int unsigned', 'NO', 'PRI', null, 'auto_increment'];
		$this->db->setTableDescription('orm_clients', [
			'id' => $id,
			'full_name' => ['varchar(80)', 'NO', '', null, '']
		]);
		$this->db->setTableDescription('orm_orders', [
			'id' => $id,
			'client_id' => ['int unsigned', 'YES', 'MUL', null, ''],
			'title' => ['varchar(50)', 'NO', '', null, ''],
			'paid' => ['tinyint(1)', 'NO', '', 0, ''],
			'amount' => ['decimal(9,2)', 'NO', '', 0, ''],
			'labels' => ["set('a','b')", 'NO', '', null, ''],
			'details' => ['json', 'YES', '', null, ''],
			'placed_at' => ['datetime', 'YES', '', null, ''],
			'title_size' => ['int', 'YES', '', null, 'VIRTUAL GENERATED']
		]);
	}

	/** Remember any existing state so focused tests and randomized runs use the same fixture. */
	private function replaceStatic(string $class, string $name, mixed $value): void {
		$property = new \ReflectionProperty($class, $name);
		$this->saved[] = [$property, $property->isInitialized() ? $property->getValue() : null];
		$property->setValue(null, $value);
	}

	/** Release the temporary connection and restore the caller's state after each example. */
	protected function tearDown(): void {
		foreach (array_reverse($this->saved) as [$property, $value]) {
			$property->setValue(null, $value);
		}
		$this->saved = [];
		parent::tearDown();
	}
}
