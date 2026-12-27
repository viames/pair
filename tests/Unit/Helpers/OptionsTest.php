<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Helpers\Options;
use Pair\Orm\Database;
use Pair\Tests\Support\TestCase;

/** Exercise request-local option snapshots against a deterministic PDO result. */
final class OptionsTest extends TestCase {

	/** Bootstrap reads only the lifetime until a full refresh supersedes the cached value. */
	public function testLifetime(): void {
		$single = $this->createStub(\PDOStatement::class);
		$single->method('fetch')->willReturn((object)['type' => 'int', 'value' => '30']);
		$all = $this->createStub(\PDOStatement::class);
		$all->method('fetchAll')->willReturn([(object)['name' => 'session_time', 'type' => 'int', 'value' => '60']]);
		$pdo = $this->createMock(\PDO::class);
		$pdo->expects($this->exactly(2))->method('prepare')->willReturn($single, $all);
		$this->setInaccessibleProperty(Database::getInstance(), 'handler', $pdo);

		$this->assertSame(30, Options::get('session_time'));
		$this->assertSame(30, Options::get('session_time'));
		Options::getInstance()->refresh();
		$this->assertSame(60, Options::get('session_time'));
	}

	/** Repeated reads reuse a snapshot, but explicit refresh replaces it. */
	public function testRefresh(): void {
		$statement = $this->createStub(\PDOStatement::class);
		$statement->method('fetchAll')->willReturn(
			[(object)['name' => 'limit', 'value' => '12', 'type' => 'int']],
			[(object)['name' => 'limit', 'value' => '18', 'type' => 'int']]
		);
		$pdo = $this->createMock(\PDO::class);
		$pdo->expects($this->exactly(2))->method('prepare')->willReturn($statement);
		$this->setInaccessibleProperty(Database::getInstance(), 'handler', $pdo);

		$this->assertSame(12, Options::get('limit'));
		$this->assertSame(12, Options::get('limit'));
		Options::getInstance()->refresh();
		$this->assertSame(18, Options::get('limit'));
	}

	/** Release the request-local test doubles. */
	protected function tearDown(): void {
		foreach ([Database::class, Options::class] as $class) {
			(new \ReflectionProperty($class, 'instance'))->setValue(null, null);
		}
		parent::tearDown();
	}
}
