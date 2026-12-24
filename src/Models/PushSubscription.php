<?php

namespace Pair\Models;

use DateTime;
use Pair\Orm\ActiveRecord;

/**
 * Represents a push notification subscription.
 *
 * @property-read int|null $id
 * @property-write int|numeric-string $id
 * @property-read int|null $userId
 * @property-write int|numeric-string|null $userId
 * @property-read string|null $endpoint
 * @property-write string $endpoint
 * @property-read string|null $p256dh
 * @property-write string $p256dh
 * @property-read string|null $auth
 * @property-write string $auth
 * @property string|null $userAgent
 * @property-read \DateTime|null $revokedAt
 * @property-write \DateTime|string|int|null $revokedAt
 * @property-read \DateTime|null $lastSeenAt
 * @property-write \DateTime|string|int|null $lastSeenAt
 * @property-read \DateTime|null $createdAt
 * @property-write \DateTime|string|int $createdAt
 * @property-read \DateTime|null $updatedAt
 * @property-write \DateTime|string|int $updatedAt
 */
class PushSubscription extends ActiveRecord {

	/**
	 * The table primary key.
	 */
	protected int $id;

	/**
	 * The user ID this subscription belongs to. Can be null for guest users.
	 */
	protected ?int $userId = null;

	/**
	 * The push service URL.
	 */
	protected string $endpoint;

	/**
	 * The “p256dh” key.
	 */
	protected string $p256dh;

	/**
	 * The “auth” key.
	 */
	protected string $auth;

	/**
	 * The user agent string.
	 */
	protected ?string $userAgent = null;

	/**
	 * The date and time when the subscription was revoked.
	 */
	protected ?DateTime $revokedAt = null;

	/**
	 * The date and time when the subscription was last seen.
	 */
	protected ?DateTime $lastSeenAt = null;

	/**
	 * The date and time when the subscription was created.
	 */
	protected DateTime $createdAt;

	/**
	 * The date and time when the subscription was last updated.
	 */
	protected DateTime $updatedAt;

	/**
	 * Name of the related db table.
	 */
	const TABLE_NAME = 'push_subscriptions';

	/**
	 * Name of the primary key db field.
	 */
	const TABLE_KEY = 'id';

	/**
	 * Properties that are stored in the shared cache.
	 */
	const SHARED_CACHE_PROPERTIES = ['userId'];

	/**
	 * Table structure [Field => Type, Null, Key, Default, Extra].
	 */
	const TABLE_DESCRIPTION = [
		'id'				=> ['int unsigned', 'NO', 'PRI', NULL, 'auto_increment'],
		'user_id'			=> ['int unsigned', 'YES', 'MUL', 'NULL', ''],
		'endpoint'			=> ['TEXT', 'NO', '', '', ''],
		'p256dh'			=> ['varchar(255)', 'NO', '', '', ''],
		'auth'				=> ['varchar(255)', 'NO', '', '', ''],
		'user_agent'		=> ['varchar(255)', 'YES', '', 'NULL', ''],
		'revoked_at'		=> ['datetime', 'YES', '', 'NULL', ''],
		'last_seen_at'		=> ['datetime', 'YES', '', 'NULL', ''],
		'created_at'		=> ['datetime', 'NO', '', '', ''],
		'updated_at'		=> ['datetime', 'NO', '', '', '']
	];

	protected function _init(): void {

		$this->bindAsDatetime('revokedAt', 'lastSeenAt', 'createdAt', 'updatedAt');

		$this->bindAsInteger('id', 'userId');

	}

}
