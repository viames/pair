<?php

namespace Pair\Orm;

use Pair\Cache\SchemaCache;
use Pair\Core\Env;
use Pair\Core\Logger;
use Pair\Core\Observability;
use Pair\Core\ObservabilitySpan;
use Pair\Exceptions\CriticalException;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\LogBar;

/**
 * Manages a PDO DB connection using the singleton pattern.
 */
class Database {

	/** Session collation, also negotiated as utf8mb4 by the PDO client. */
	private const CHARSET_SQL = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';

	/** Share the immutable connection options, never the session or credentials. */
	private const OPTIONS = [
		\Pdo\Mysql::ATTR_FOUND_ROWS => true,
		\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION
	];

	/**
	 * Number of single table checks before loading the full table list becomes cheaper.
	 */
	private const TABLE_EXISTS_BULK_LOAD_THRESHOLD = 8;

	/**
	 * Singleton object for database.
	 */
	protected static ?self $instance = null;

	/**
	 * DB Handler.
	 */
	private ?\PDO $handler = null;

	/**
	 * SQL explicitly staged by setQuery() for legacy reads.
	 */
	private ?string $query = null;

	/**
	 * List of temporary table structures (describe, foreignKeys, inverseForeignKeys).
	 */
	private array $definitions = [];

	/** Disable shared metadata after switching schemas or using temporary tables. */
	private bool $schemaCacheBypassed = false;

	/**
	 * Request-local cache for table existence checks.
	 *
	 * @var	array<string, bool>
	 */
	private array $tableExistsCache = [];

	/**
	 * Tracks whether the full table list was loaded for existence checks.
	 */
	private bool $tableExistsCacheLoaded = false;

	/**
	 * Number of uncached table existence checks made during the current request.
	 */
	private int $tableExistsLookupCount = 0;

	/**
	 * Request-local cache for the MySQL server version.
	 */
	private false|string|null $mysqlVersion = null;

	/**
	 * Constant for array of objects return of the load() method.
	 */
	const OBJECT_LIST = 1;

	/**
	 * Costant for single object return of the load() method.
	 */
	const OBJECT = 2;

	/**
	 * Constant for array of results return of the load() method.
	 */
	const RESULT_LIST = 3;

	/**
	 * Constant for single result return of the load() method.
	 */
	const RESULT = 4;

	/**
	 * Used as constant for count return of the load() method as integer.
	 */
	const COUNT = 5;

	/**
	 * Constant for dictionary return of the load() method.
	 */
	const DICTIONARY = 6;

	/**
	 * Constant for Collection return of the load() method.
	 */
	const COLLECTION = 7;

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Commits a transaction.
	 */
	public static function commit(): void {

		static::run('COMMIT');

	}

	/** Normalize bound values for scalar, list and streaming reads. */
	private function castParams(&$params): void {

		foreach ($params as $key=>$value) {
			if (\is_bool($value)) {
				$params[$key] = $value ? 1 : 0;
			} else if ($value instanceof \DateTimeInterface) {
				$params[$key] = $value->format('Y-m-d H:i:s');
			}
		}

	}

	/**
	 * Proxy to open a connection to DBMS if current PDO handler is null.
	 *
	 * @throws	PairException
	 */
	public function connect(): void {

		$this->openConnection(false);

	}

	/**
	 * Proxy to open a persistent connection to DBMS if current PDO handler is null.
	 *
	 * @throws	PairException
	 */
	public function connectPersistent(): void {

		$this->openConnection(true);

	}

	/**
	 * Return a column from the complete cached table description, or null for an unknown column.
	 *
	 * @param	string	$tableName	Name of table to describe.
	 * @param	string	$column	Column name.
	 */
	public function describeColumn(string $tableName, string $column): ?\stdClass {

		// share the full description; an absent column is also an authoritative result.
		foreach ($this->describeTable($tableName) as $description) {
			if ($column === $description->Field) {
				return $description;
			}
		}

		return null;

	}

	/**
	 * Return table metadata with request-local and optional versioned shared caching.
	 *
	 * @param	string	$tableName	Name of table to describe.
	 * @return	\stdClass[]
	 */
	public function describeTable(string $tableName): array {

		// check if was set in the object cache property
		if (!isset($this->definitions[$tableName]['describe'])) {

			$load = fn(): array => self::load('DESCRIBE `' . str_replace('`', '``', $tableName) . '`') ?? [];
			$this->definitions[$tableName]['describe'] = $this->schemaCacheBypassed
				? $load()
				: SchemaCache::remember($tableName . ':describe', $load);

		}

		return $this->definitions[$tableName]['describe'];

	}

	/**
	 * Close PDO connection explicitly.
	 */
	public function disconnect(): void {

		$this->handler = null;
		$this->clearSchemaMetadataCache();
		$this->mysqlVersion = null;

		$logger = Logger::getInstance();
		$logger->info('Database connection closed');

	}

	/**
	 * Wrap a column name in a couple of backticks.
	 *
	 * @param	string	$text	The column name.
	 */
	public function escape(string $text): string {

		return '`' . $text . '`';

	}

	/**
	 * Execute a query and return the number of affected rows.
	 *
	 * @param	string		$query	SQL query to run.
	 * @param	array	$params	Values to bind to the SQL query.
	 * @return	int					Number of affected items.
	 */
	public function exec(string $query, array $params = []): int {

		$this->openConnection();

		// A write must never become the statement for a later loadObjectList() or loadCount().
		$span = self::startQuerySpan($query);

		try {
			$stat = $this->handler->prepare($query);
			$stat->execute($params);
		} catch (\PDOException $e) {
			self::finishQuerySpan($span, 0, 'error', $e);
			$this->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);
		}

		$affected = $stat->rowCount();
		$stat->closeCursor();
		$this->logParamQuery($query, $affected, $params, $span);
		self::finishQuerySpan($span, $affected);
		$this->clearSchemaMetadataCacheForQuery($query);

		return $affected;

	}

	/**
	 * Returns the list of columns that are restricting a passed DB-table, an fk list.
	 * Require grant on “references” permissions of connected db-user. Memory cached.
	 *
	 * @param	string	$tableName Name of table to check.
	 * @return	\stdClass[]
	 */
	public function getForeignKeys(string $tableName): array {

		// check the internal memory-cache
		if (!isset($this->definitions[$tableName]['foreignKeys'])) {

			// match the complete constraint identity before filtering the requested table.
			$query =
				'SELECT k.`CONSTRAINT_NAME`, k.`COLUMN_NAME`, k.`REFERENCED_TABLE_NAME`,
				k.`REFERENCED_COLUMN_NAME`, r.`UPDATE_RULE`, r.`DELETE_RULE`
				FROM information_schema.`KEY_COLUMN_USAGE` AS k
				JOIN information_schema.`REFERENTIAL_CONSTRAINTS` AS r
				ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
				AND r.TABLE_NAME = k.TABLE_NAME
				AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
				WHERE k.`CONSTRAINT_NAME` != "PRIMARY"
				AND k.`TABLE_SCHEMA` = :dbName AND k.`TABLE_NAME` = :tableName
				AND r.`CONSTRAINT_SCHEMA` = :dbName AND r.`TABLE_NAME` = :tableName
				AND k.`CONSTRAINT_NAME` = r.`CONSTRAINT_NAME`';

			$params = [
				'dbName' => Env::get('DB_NAME'),
				'tableName' => $tableName
			];

			$this->definitions[$tableName]['foreignKeys'] = $this->schemaCacheBypassed ? self::load($query, $params) : SchemaCache::remember($tableName . ':foreign', fn(): array => self::load($query, $params));

		}

		return $this->definitions[$tableName]['foreignKeys'];

	}

	/**
	 * Return the request-local database wrapper without opening a connection.
	 */
	public static function getInstance(): self {

		return self::$instance ??= new self();

	}

	/**
	 * Load and return the list of columns that are restricted by a passed DB-table, the inverse fk list.
	 * Require grant on “references” permissions of connected db-user. Memory cached.
	 *
	 * @param	string	$tableName	Name of external table to check.
	 * @return	\stdClass[]
	 */
	public function getInverseForeignKeys(string $tableName): array {

		// check the internal memory-cache
		if (!isset($this->definitions[$tableName]['inverseForeignKeys'])) {

			// match the complete constraint identity before filtering the requested table.
			$query =
				'SELECT k.CONSTRAINT_NAME, k.REFERENCED_COLUMN_NAME, k.TABLE_NAME,
				k.COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE
				FROM information_schema.`KEY_COLUMN_USAGE` AS k
				JOIN information_schema.`REFERENTIAL_CONSTRAINTS` AS r
				ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
				AND r.TABLE_NAME = k.TABLE_NAME
				AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
				WHERE k.CONSTRAINT_NAME != "PRIMARY"
				AND k.TABLE_SCHEMA = :dbName AND k.REFERENCED_TABLE_NAME = :tableName
				AND r.CONSTRAINT_SCHEMA = :dbName AND r.REFERENCED_TABLE_NAME = :tableName
				AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME';

			$params = [
				'dbName' => Env::get('DB_NAME'),
				'tableName' => $tableName
			];

			$this->definitions[$tableName]['inverseForeignKeys'] = $this->schemaCacheBypassed ? self::load($query, $params) : SchemaCache::remember($tableName . ':inverse', fn(): array => self::load($query, $params));

		}

		return $this->definitions[$tableName]['inverseForeignKeys'];

	}

	/**
	 * Returns last inserted ID, if any.
	 */
	public function getLastInsertId(): string|bool {

		$this->openConnection();

		return $this->handler->lastInsertId();

	}

	/**
	 * Return the MySQL version number.
	 */
	public function getMysqlVersion(): false|string {

		if (is_null($this->mysqlVersion)) {
			$this->mysqlVersion = $this->loadResult('SELECT VERSION()');
		}

		return $this->mysqlVersion;

	}

	/**
	 * Inserts a new row in param table with all properties value as columns value.
	 *
	 * @param	string	$table	Table name.
	 * @param	\stdClass	$object	Object with property name as each column name.
	 * @param	array|null	$encryptables	Optional list of encryptable columns.
	 */
	public function insertObject(string $table, \stdClass $object, ?array $encryptables = []): bool {

		$columns = [];
		$values  = [];

		// converts all object properties in vars SQL ready
		foreach (get_object_vars($object) as $column => $v) {

			// skip virtual generated columns
			if ($this->isVirtualGenerated($table, $column)) {
				continue;
			}

			$columns[] = '`' . $column . '`';
			
			if (is_null($v)) {
				$values[] = 'NULL';
			} else if (Env::get('AES_CRYPT_KEY') and in_array($column, $encryptables)) {
				$values[] = 'AES_ENCRYPT(' . $this->quote($v) . ',' . $this->quote(Env::get('AES_CRYPT_KEY')) . ')';
			} else if (is_string($v)) {
				$values[] = $this->quote($v);
			} else if (is_bool($v)) {
				$values[] = $v ? '1' : '0';
			} else if (is_a($v, \DateTime::class)) {
				$values[] = $this->quote($v->format('Y-m-d H:i:s'));
			} else {
				$values[] = $v;
			}

		}

		$sql = 'INSERT INTO `' . $table . '` (%s) VALUES (%s)';
		$query = sprintf($sql, implode(',', $columns), implode(',', $values));

		$res = $this->exec($query);

		return (bool)$res;

	}

	/**
	 * Check if parameter table has auto-increment primary key by using cached method.
	 *
	 * @param	string	$tableName	Name of table to check auto-increment flag.
	 */
	public function isAutoIncrement(string $tableName): bool {

		$columns = $this->describeTable($tableName);

		foreach ($columns as $column) {
			if ('auto_increment' == $column->Extra) {
				return true;
			}
		}

		return false;

	}

	/**
	 * Check if the current instance is connected to the DBMS.
	 */
	public function isConnected(): bool {

		return is_a($this->handler, 'PDO');

	}

	/**
	 * Checks if the indicated column is generated automatically and in this case returns true
	 *
	 * @param	string	$tableName	Name of table to check.
	 * @param	string	$columnName	Name of the column in the table to check
	 */
	public function isVirtualGenerated(string $tableName, string $columnName): bool {

		$columns = $this->describeTable($tableName);

		foreach ($columns as $column) {
			if ($column->Field == $columnName) {
				return ('VIRTUAL GENERATED' == $column->Extra);
			}
		}

		return false;

	}

	/**
	 * Return the driver-specific database error code when PDO exposes one.
	 */
	private static function pdoDriverCode(\PDOException $e): ?int {

		$driverCode = $e->errorInfo[1] ?? null;

		if (is_int($driverCode)) {
			return $driverCode;
		}

		if (is_string($driverCode) and preg_match('/^-?\d+$/', $driverCode)) {
			return (int)$driverCode;
		}

		return null;

	}

	/**
	 * Convert low-level PDO query failures into framework-level exceptions.
	 *
	 * @throws	PairException
	 */
	private static function throwQueryException(\PDOException $e): never {

		$message = $e->getMessage();

		// MySQL driver codes are more precise than broad SQLSTATE classes.
		switch (self::pdoDriverCode($e)) {

			case 1049:
				throw new CriticalException($message, ErrorCodes::MISSING_DB, $e);

			case 1146:
				throw new CriticalException($message, ErrorCodes::MISSING_DB_TABLE, $e);

			case 1062:
				throw new PairException($message, ErrorCodes::DUPLICATE_ENTRY, $e);

			case 1451:
			case 1452:
				throw new PairException($message, ErrorCodes::FOREIGN_KEY_CONSTRAINT, $e);

			case 2002:
			case 2003:
			case 2006:
			case 2013:
				throw new CriticalException($message, ErrorCodes::MYSQL_GENERAL_ERROR, $e);

		}

		switch ((string)$e->getCode()) {

			case '21000':
				throw new PairException($message, ErrorCodes::DB_CARDINALITY_VIOLATION, $e);

			case '42000':
			case '42S02':
			case 'HY093':
				throw new PairException($message, ErrorCodes::INVALID_QUERY_SYNTAX, $e);

			default:
				throw new PairException($message, ErrorCodes::DB_QUERY_FAILED, $e);

		}

	}

	/**
	 * Return data in various formats by third string parameter. Default is self::OBJECT_LIST parameters
	 * as array. Support PDO parameters bind.
	 *
	 * @param	string	$query	SQL query.
	 * @param	array	$params	List of parameters to bind on the sql query.
	 * @param	int	$option	Returned type (see class constants). self::OBJECT_LIST is default.
	 * @throws	PairException
	 */
	public static function load(string $query, array $params = [], int $option=self::OBJECT_LIST): array|Collection|\stdClass|string|int|float|null {

		$res = null;

		$self = static::getInstance();
		$self->openConnection();
		$self->castParams($params);

		$span = self::startQuerySpan($query, $option);

		try {

			$stat = $self->handler->prepare($query);
			$stat->execute($params);

		} catch (\PDOException $e) {

			self::finishQuerySpan($span, 0, 'error', $e);
			$self->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);

		}

		switch ($option) {

			// list of \stdClass objects
			default:
			case self::OBJECT_LIST:
				$res = $stat->fetchAll(\PDO::FETCH_OBJ);
				$count = count($res);
				break;

			// first row as \stdClass object
			case self::OBJECT:
				$res = $stat->fetch(\PDO::FETCH_OBJ);
				if (!$res) $res = null;
				$count = (bool)$res;
				break;

			// array of first column results
			case self::RESULT_LIST:
				$res = $stat->fetchAll(\PDO::FETCH_COLUMN);
				$count = count($res);
				break;

			// first column of first row
			case self::RESULT:
				$res = $stat->fetch(\PDO::FETCH_COLUMN);
				// A scalar read touches one row at most; avoid a hidden FOUND_ROWS() round trip.
				$count = false === $res ? 0 : 1;
				// Normalize missing rows before the return type coerces PDO's false to zero.
				if (false === $res) {
					$res = null;
				}
				break;

			// result count as integer
			case self::COUNT:
				$res = (int)$stat->fetch(\PDO::FETCH_COLUMN);
				$count = $res;
				break;

			// associative array
			case self::DICTIONARY:
				$res = $stat->fetchAll(\PDO::FETCH_ASSOC);
				$count = count($res);
				break;

			case self::COLLECTION:
				$res = new Collection($stat->fetchAll(\PDO::FETCH_OBJ));
				$count = $res->count();
				break;

		}

		$self->logParamQuery($query, $count, $params, $span);

		$stat->closeCursor();
		self::finishQuerySpan($span, (int)$count);

		return $res;

	}

	/**
	 * Iterate query rows as associative arrays without loading the full result in memory.
	 *
	 * @param	string	$query	SQL query.
	 * @param	array	$params	List of parameters to bind on the sql query.
	 * @return	\Generator<int, array<string, mixed>>
	 * @throws	PairException
	 */
	public static function iterateDictionary(string $query, array $params = []): \Generator {

		$self = static::getInstance();
		$self->openConnection();
		$self->castParams($params);

		$span = self::startQuerySpan($query, self::DICTIONARY);

		try {

			$stat = $self->handler->prepare($query);
			$stat->execute($params);

		} catch (\PDOException $e) {

			self::finishQuerySpan($span, 0, 'error', $e);
			$self->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);

		}

		$count = 0;

		try {

			while (true) {

				$row = $stat->fetch(\PDO::FETCH_ASSOC);

				if (false === $row) {
					break;
				}

				$count++;
				yield $row;

			}

		} finally {

			$self->logParamQuery($query, $count, $params, $span);
			$stat->closeCursor();
			self::finishQuerySpan($span, $count);

		}

	}

	/**
	 * Return the query count as integer number.
	 *
	 * @param	array	$params	Optional list of parameters to bind on sql query.
	 * @throws	PairException
	 * @throws	\LogicException If no SQL has been staged with setQuery().
	 */
	public function loadCount(array $params = []): int {

		$query = $this->stagedQuery();
		$this->openConnection();

		$res = 0;
		$span = self::startQuerySpan($query, self::COUNT);

		try {
			$stat = $this->handler->prepare($query);
			$stat->execute($params);
		} catch (\PDOException $e) {
			self::finishQuerySpan($span, 0, 'error', $e);
			$this->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);
		}

		$res = (int)$stat->fetch(\PDO::FETCH_COLUMN);

		$this->logParamQuery($query, $res, $params, $span);

		$stat->closeCursor();
		self::finishQuerySpan($span, $res);

		return $res;

	}

	/**
	 * Returns a recordset executing the query previously set with setQuery() method and
	 * optional parameters as array.
	 *
	 * @param	array	$params	List of parameters to bind on sql query.
	 * @throws	PairException
	 * @throws	\LogicException If no SQL has been staged with setQuery().
	 */
	public function loadObjectList(array $params = []): array {

		$ret = null;

		$query = $this->stagedQuery();
		$this->openConnection();

		$span = self::startQuerySpan($query, self::OBJECT_LIST);

		try {
			$stat = $this->handler->prepare($query);
			$stat->execute($params);
		} catch (\PDOException $e) {
			self::finishQuerySpan($span, 0, 'error', $e);
			$this->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);
		}

		$ret = $stat->fetchAll(\PDO::FETCH_OBJ);

		// logBar
		$this->logParamQuery($query, count($ret), $params, $span);

		$stat->closeCursor();
		self::finishQuerySpan($span, count($ret));

		return $ret;

	}

	/**
	 * Return a metadata scalar without changing the staged query.
	 *
	 * @param	string	$query	Metadata SQL.
	 * @param	array	$params	List of parameters to bind on sql query.
	 * @throws	PairException
	 */
	private function loadResult(string $query, array $params = []): false|string {

		$this->openConnection();

		$res = null;
		$span = self::startQuerySpan($query, self::RESULT);

		try {
			$stat = $this->handler->prepare($query);
			$stat->execute((array)$params);
		} catch (\PDOException $e) {
			self::finishQuerySpan($span, 0, 'error', $e);
			$this->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);
		}

		$res = $stat->fetch(\PDO::FETCH_COLUMN);

		// logBar
		// A scalar read touches one row at most; avoid a hidden FOUND_ROWS() round trip.
		$count = false === $res ? 0 : 1;
		$this->logParamQuery($query, $count, $params, $span);

		$stat->closeCursor();
		self::finishQuerySpan($span, (int)$count);

		return $res;

	}

	/**
	 * Finish an observability span for one database query without exposing SQL parameters.
	 */
	private static function finishQuerySpan(?ObservabilitySpan $span, int $rows, string $status = 'ok', ?\Throwable $exception = null): void {

		if (null === $span) {
			return;
		}

		$attributes = [
			'rows' => $rows,
		];

		if ($exception) {
			$attributes['exception'] = get_class($exception);
		}

		Observability::finish($span, $attributes, $status);

	}

	/**
	 * Record a query with parameters and timing without rendering raw values by default.
	 *
	 * @param	string	$query	SQL query.
	 * @param	int	$result	Number of items in result-set or affected rows.
	 * @param	array	$params	Optional parameters to bind.
	 * @param	ObservabilitySpan|null	$span	Optional span with query timing data.
	 */
	private function logParamQuery(string $query, int $result, array $params = [], ?ObservabilitySpan $span = null): void {

		if (!LogBar::isRuntimeAvailable()) {
			return;
		}

		LogBar::query($query, $result, $params, $span?->durationMs(), $span?->startedAt());

	}

	/**
	 * Record a failed database query in LogBar before the exception is rethrown.
	 *
	 * @param	string			$query	SQL query.
	 * @param	array			$params	Optional parameters to bind.
	 * @param	\PDOException	$exception	Query failure raised by PDO.
	 */
	private function logFailedParamQuery(string $query, array $params, ?ObservabilitySpan $span, \PDOException $exception): void {

		if (!LogBar::isRuntimeAvailable()) {
			return;
		}

		LogBar::query($query, 0, $params, $span?->durationMs(), $span?->startedAt(), 'error', $exception->getMessage());

	}

	/**
	 * Return the leading SQL operation without storing the query text or bound parameters.
	 */
	private static function queryOperation(string $query): string {

		if (preg_match('/^\s*([A-Za-z]+)/', $query, $matches)) {
			return strtoupper($matches[1]);
		}

		return 'UNKNOWN';

	}

	/**
	 * Start an observability span for one database query using only safe metadata.
	 */
	private static function startQuerySpan(string $query, ?int $option = null): ?ObservabilitySpan {

		if (!Observability::traceRecordingConfigured()) {
			// LogBar still needs the query clock when tracing is disabled.
			if (!LogBar::isRuntimeAvailable()) {
				return null;
			}
			return new ObservabilitySpan('db.query', [], '', microtime(true), false);
		}

		$attributes = [
			'operation' => self::queryOperation($query),
		];

		if (!is_null($option)) {
			$attributes['resultMode'] = $option;
		}

		return Observability::start('db.query', $attributes);

	}

	/** Create a handle privately. Only expose it to other queries after session initialization. */
	private static function newConnection(bool $persistent): \PDO {

		// Declare the client charset to PDO as well as MySQL so quoting uses the same encoding.
		$dsn = 'mysql:host=' . Env::get('DB_HOST') . ';dbname=' . Env::get('DB_NAME') . ';charset=utf8mb4';
		$options = $persistent ? self::OPTIONS + [\PDO::ATTR_PERSISTENT => true] : self::OPTIONS;

		try {
			return new \PDO($dsn, Env::get('DB_USER'), Env::get('DB_PASS'), $options);
		} catch (\PDOException $e) {
			throw new CriticalException($e->getMessage(), ErrorCodes::DB_CONNECTION_FAILED, $e);
		}

	}

	/** Initialize a fresh or reused connection, including on persistent pool checkout. */
	private function openConnection(bool $persistent = false): void {

		if (null !== $this->handler) {
			return;
		}

		$this->initializeConnection(self::newConnection($persistent));

	}

	/** Publish a private handle only after charset setup succeeds. */
	private function initializeConnection(\PDO $handler): void {

		try {
			$handler->exec(self::CHARSET_SQL);
		} catch (\PDOException $e) {
			throw new CriticalException($e->getMessage(), ErrorCodes::DB_CONNECTION_FAILED, $e);
		}
		$this->handler = $handler;

	}

	/**
	 * Send session setup and a fixed first read in one round trip. Never enable extra driver features.
	 * @internal For framework-owned, single, parameterized SELECT statements only.
	 * @param literal-string $query
	 */
	public static function initialRow(string $query, array $params): ?\stdClass {

		if (!\str_starts_with($query, 'SELECT ') or \str_contains($query, ';')) {
			throw new \InvalidArgumentException('Expected a single framework SELECT.');
		}

		$db = self::getInstance();
		if (null === $db->handler and !Observability::traceRecordingConfigured() and !LogBar::isRuntimeAvailable()) {
			$handler = self::newConnection(false);
			// Native server-side prepares support a single statement. Respect the driver's mode.
			if ($handler->getAttribute(\PDO::ATTR_EMULATE_PREPARES)) {
				$db->castParams($params);
				try {
					$statement = $handler->prepare(self::CHARSET_SQL . '; ' . $query);
					$statement->execute($params);
					if ($statement->nextRowset()) {
						$row = $statement->fetch(\PDO::FETCH_OBJ);
						$statement->closeCursor();
						$db->handler = $handler;
						return $row ?: null;
					}
				} catch (\PDOException $e) {
					// Drivers or proxies rejecting the combined syntax can use the normal path.
					if (1064 !== self::pdoDriverCode($e)) {
						self::throwQueryException($e);
					}
				}
			}
			// Native prepares and drivers rejecting a batch can keep their already authenticated socket.
			unset($statement);
			$db->initializeConnection($handler);
		}

		// Respect existing transactions, alternate drivers and query instrumentation.
		$row = self::load($query, $params, self::OBJECT);
		return $row instanceof \stdClass ? $row : null;

	}

	/**
	 * Quotes a string for use in a query.
	 *
	 * @param	string	$text	String to quote.
	 */
	public function quote(string $text): string {

		$this->openConnection();

		return $this->handler->quote($text);

	}

	/**
	 * Does the rollback of the transaction.
	 */
	public static function rollback(): void {

		static::run('ROLLBACK');

	}

	/**
	 * Run a query with parameters and return the number of affected rows. Support PDO parameters bind.
	 *
	 * @param	string	$query	SQL query to run.
	 * @param	array	$params	List of parameters to bind on the sql query.
	 * @throws	PairException
	 */
	public static function run(string $query, array $params = []): int {

		$self = static::getInstance();
		$self->openConnection();

		$span = self::startQuerySpan($query);

		try {
			$stat = $self->handler->prepare($query);
			$stat->execute((array)$params);
		} catch (\PDOException $e) {
			self::finishQuerySpan($span, 0, 'error', $e);
			$self->logFailedParamQuery($query, $params, $span, $e);
			self::throwQueryException($e);
		}

		// count affected rows
		$affected = $stat->rowCount();

		$stat->closeCursor();
		$self->logParamQuery($query, $affected, $params, $span);
		self::finishQuerySpan($span, $affected);
		$self->clearSchemaMetadataCacheForQuery($query);

		return $affected;

	}

	/**
	 * Set query for next result-set load.
	 *
	 * @param	string	$query	SQL query.
	 */
	public function setQuery(string $query): void {

		$this->query = $query;

	}

	/** Only explicitly staged SQL may be executed by the legacy read methods. */
	private function stagedQuery(): string {

		return $this->query ?? throw new \LogicException('Call setQuery() before loading a stored query.');

	}

	/**
	 * Reapply utf8mb4 and utf8mb4_unicode_ci to this connection without changing
	 * database/server defaults or requiring administrative privileges.
	 */
	public function setUtf8unicode(): void {

		$this->openConnection();

		try {

			// SET NAMES changes only the client, connection and result character sets.
			$this->handler->exec(self::CHARSET_SQL);

		} catch (\PDOException $e) {

			throw new PairException('Error setting utf8mb4 charset and collation', ErrorCodes::DB_QUERY_FAILED, $e);

		}

	}

	/**
	 * Set the table description in the object cache.
	 *
	 * @param	string	$tableName	Name of table to describe.
	 * @param	array	$tableDesc	Table description.
	 */
	public function setTableDescription(string $tableName, $tableDesc): void {

		// Repeated hydration must not append duplicate column objects for every record.
		if (!$tableDesc or ($this->definitions[$tableName]['declared'] ?? null) === $tableDesc) {
			return;
		}

		$columns = [];
		foreach ($tableDesc as $name => $properties) {

			$column = new \stdClass();
			$column->Field = $name;
			$column->Type = $properties[0];
			$column->Null = $properties[1];
			$column->Key = $properties[2];
			$column->Default = $properties[3];
			$column->Extra = $properties[4];

			$columns[] = $column;

		}

		$this->definitions[$tableName]['describe'] = $columns;
		$this->definitions[$tableName]['declared'] = $tableDesc;

	}

	/**
	 * Executes an atomic callback, using a savepoint inside an existing transaction.
	 * The callback must not issue DDL or manage the surrounding transaction.
	 */
	public static function transaction(callable $callback): mixed {

		$self = static::getInstance();
		$self->openConnection();
		$ownsTransaction = !$self->handler->inTransaction();
		$savepoint = 'pair_' . bin2hex(random_bytes(12));
		if ($ownsTransaction) {
			$self->handler->beginTransaction();
		} else {
			static::run('SAVEPOINT ' . $savepoint);
		}
		try {
			$result = $callback();
			if ($ownsTransaction) {
				$self->handler->commit();
			} else {
				static::run('RELEASE SAVEPOINT ' . $savepoint);
			}
			return $result;
		} catch (\Throwable $error) {
			self::rollbackAfterFailure($self->handler, $ownsTransaction ? null : $savepoint);
			throw $error;
		}

	}

	/** Roll back only the scope owned by the failed callback. */
	private static function rollbackAfterFailure(\PDO $handler, ?string $savepoint): void {

		// The driver may already have rolled back the entire transaction.
		if (!$handler->inTransaction()) {
			return;
		}

		if (is_null($savepoint)) {
			$handler->rollBack();
		} else {
			static::run('ROLLBACK TO SAVEPOINT ' . $savepoint);
			static::run('RELEASE SAVEPOINT ' . $savepoint);
		}

	}

	/**
	 * Starts a transaction.
	 */
	public static function start(): void {

		static::run('START TRANSACTION');

	}

	/**
	 * Returns the first column of the first row, or null if the query has no results.
	 *
	 * @param	string	$query	SQL query.
	 * @param	array	$params	List of parameters to bind on the sql query.
	 * @return	string|int|float|null
	 * @throws	PairException
	 */
	public static function value(string $query, array $params = []): string|int|float|null {

		return static::load($query, $params, self::RESULT);

	}

	/**
	 * Check wheter a table exists by its name.
	 *
	 * @param	string	$tableName	Table name.
	 */
	public function tableExists(string $tableName): bool {

		if (array_key_exists($tableName, $this->tableExistsCache)) {
			return $this->tableExistsCache[$tableName];
		}

		if ($this->tableExistsCacheLoaded) {
			$this->tableExistsCache[$tableName] = false;
			return false;
		}

		$this->tableExistsLookupCount++;

		if ($this->tableExistsLookupCount >= self::TABLE_EXISTS_BULK_LOAD_THRESHOLD) {
			$this->loadTableExistsCache();

			if (!array_key_exists($tableName, $this->tableExistsCache)) {
				$this->tableExistsCache[$tableName] = false;
			}

			return $this->tableExistsCache[$tableName];
		}

		return $this->tableExistsCache[$tableName] = $this->loadSingleTableExists($tableName);

	}

	/**
	 * Check one table name without loading the whole schema list.
	 */
	private function loadSingleTableExists(string $tableName): bool {

		return (bool)$this->loadResult('SHOW TABLES LIKE ?', [$tableName]);

	}

	/**
	 * Load all visible table names once so repeated checks avoid one query per table.
	 */
	private function loadTableExistsCache(): void {

		$tableNames = self::load('SHOW TABLES', [], self::RESULT_LIST);
		$this->tableExistsCache = [];

		foreach ((array)$tableNames as $tableName) {
			$this->tableExistsCache[(string)$tableName] = true;
		}

		$this->tableExistsCacheLoaded = true;

	}

	/**
	 * Clear cached schema metadata for a query when it may change table structure.
	 */
	private function clearSchemaMetadataCacheForQuery(string $query): void {

		if (preg_match('/^\s*(?:USE\b|(?:CREATE|DROP)\s+TEMPORARY\s+TABLE\b)/i', $query)) {
			$this->schemaCacheBypassed = true;
			$this->clearSchemaMetadataCache();
		}

		if (self::isSchemaMutationQuery($query)) {
			SchemaCache::invalidate();
			$this->clearSchemaMetadataCache();
		}

	}

	/**
	 * Clear request-local metadata that depends on the current database schema.
	 */
	private function clearSchemaMetadataCache(): void {

		$this->definitions = [];
		$this->tableExistsCache = [];
		$this->tableExistsCacheLoaded = false;
		$this->tableExistsLookupCount = 0;

	}

	/**
	 * Return true when a SQL statement can change database table metadata.
	 */
	private static function isSchemaMutationQuery(string $query): bool {

		return 1 === preg_match('/^\s*(?:(?:CREATE|ALTER|DROP|RENAME)\s+(?:TEMPORARY\s+)?(?:TABLE|DATABASE|INDEX|VIEW)\b|TRUNCATE\s+(?:TABLE\s+)?[`A-Za-z0-9_.]+)/i', $query);

	}

	/**
	 * Update record of given key on the param object. Properly manage null values.
	 *
	 * @param	string	$table	Table name.
	 * @param	\stdClass	$object	Object with properties of new values to update.
	 * @param	\stdClass	$key	Object with keys and values for where clause.
	 * @param	array|null	$encryptables	Optional list of encryptable columns.
	 */
	public function updateObject(string $table, \stdClass &$object, \stdClass $key, ?array $encryptables = []): int {

		$sets		= [];
		$where		= [];
		$columnVal	= [];
		$condVal	= [];

		// set table key and values on where conditions
		foreach (get_object_vars($key) as $column => $value) {

			$where[] = $column . ' = ?';
			$condVal[] = $value;

		}

		// set new row values
		foreach (get_object_vars($object) as $column => $value) {

			// skip virtual generated columns
			if ($this->isVirtualGenerated($table, $column)) {
				continue;
			}

			if (is_null($value)) {
				$sets[] = '`' . $column . '`=NULL';
			} else if (Env::get('AES_CRYPT_KEY') and in_array($column, $encryptables)) {
				$sets[] = '`' . $column . '`=AES_ENCRYPT(' . $this->quote($value) . ',' . $this->quote(Env::get('AES_CRYPT_KEY')) . ')';
			} else {
				$sets[] = '`' . $column . '`=?';
				$columnVal[] = $value;
			}

		}

		// create one list of values to bind
		$values = array_merge($columnVal, $condVal);

		if (count($sets) and count($where)) {

			// build the SQL query
			$query = 'UPDATE `' . $table . '` SET ' . implode(', ', $sets) . ' WHERE ' . implode(' AND ', $where);

			// execute the SQL query
			$res = $this->exec($query, $values);

		} else {

			$res = 0;

		}

		return $res;

	}

}
