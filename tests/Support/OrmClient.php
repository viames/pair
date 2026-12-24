<?php

declare(strict_types=1);

namespace Pair\Tests\Support;

use Pair\Orm\ActiveRecord;

/** Derive fullName from the database description instead of defining a custom bind map. */
final class OrmClient extends ActiveRecord {

	public const TABLE_NAME = 'orm_clients';
	public const TABLE_KEY = 'id';

	protected ?int $id = null;
	protected string $fullName = '';

	/** Use numeric identifiers in both queries and exported collections. */
	protected function _init(): void {
		$this->bindAsInteger('id');
	}
}
