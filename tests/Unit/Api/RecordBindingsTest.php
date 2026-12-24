<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Api;

use Pair\Api\OpenApi\SchemaGenerator;
use Pair\Api\QueryFilter;
use Pair\Api\Request;
use Pair\Tests\Support\OrmClient;
use Pair\Tests\Support\OrmTestCase;

/** Exercise API consumers against the default protected ActiveRecord mapping. */
final class RecordBindingsTest extends OrmTestCase {

	/** Map snake-case columns and leave generated keys out of request schemas. */
	public function testRecordSchemas(): void {
		$generator = new SchemaGenerator();
		$full = $generator->generate(OrmClient::class);
		$this->assertSame(['id', 'fullName'], array_keys($full['properties']));
		$this->assertSame(['fullName'], $full['required']);
		$create = $generator->generateCreateSchema(OrmClient::class);
		$this->assertSame(['fullName'], array_keys($create['properties']));
		$update = $generator->generateUpdateSchema(OrmClient::class);
		$this->assertSame(['fullName'], array_keys($update['properties']));
		$this->assertArrayNotHasKey('required', $update);
	}

	/** Count and list queries must translate the same filter to the same database column. */
	public function testRecordFilters(): void {
		$_GET = ['filter' => ['fullName' => 'Bruno']];
		$filter = new QueryFilter(OrmClient::class, new Request(), ['filterable' => ['fullName']]);
		$query = $filter->apply()['query'];
		$this->assertSame(['Bruno'], $query->getBindings());
		$this->assertStringContainsString('full_name', $query->toSql());
		$this->assertSame(1, $filter->count());
	}
}
