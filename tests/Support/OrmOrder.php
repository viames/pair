<?php

declare(strict_types=1);

namespace Pair\Tests\Support;

use Pair\Orm\ActiveRecord;

/** A record with nullable references, typed columns and a generated value. */
final class OrmOrder extends ActiveRecord {

	public const TABLE_NAME = 'orm_orders';
	public const TABLE_KEY = 'id';

	protected ?int $id = null;
	protected ?int $clientId = null;
	protected string $title = '';
	protected bool $paid = false;
	protected ?float $amount = null;
	protected array $labels = [];
	protected mixed $details = null;
	protected ?\DateTime $placedAt = null;
	protected ?int $titleSize = null;

	/** Exercise the same casts on database reads and user assignments. */
	protected function _init(): void {
		$this->bindAsInteger('id', 'clientId', 'titleSize');
		$this->bindAsBoolean('paid');
		$this->bindAsFloat('amount');
		$this->bindAsCsv('labels');
		$this->bindAsJson('details');
		$this->bindAsDatetime('placedAt');
	}

	/** Expose the change list that the framework makes available to model hooks. */
	public function changes(): array {
		return $this->getUpdatedProperties();
	}
}
