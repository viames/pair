<?php

namespace Pair\Models;

use Pair\Core\Application;
use Pair\Models\User;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/**
 * @property-read int|null $userId
 * @property-write int|numeric-string $userId
 * @property-read string|null $rememberMe
 * @property-write string $rememberMe
 * @property-read \DateTime|null $createdAt
 * @property-write \DateTime|string|int $createdAt
 */
class UserRemember extends ActiveRecord {

	/**
	 * This property maps “user_id” column.
	 */
	protected int $userId;

	/**
	 * This property maps “remember_me column.
	 */
	protected string $rememberMe;

	/**
	 * This property maps “created_at” column.
	 */
	protected \DateTime $createdAt;

	/**
	 * Name of related db table.
	 * @var string
	 */
	const TABLE_NAME = 'user_remembers';

	/**
	 * Name of primary key db field.
	 * @var array
	 */
	const TABLE_KEY = ['user_id', 'remember_me'];

	/**
	 * Properties that are stored in the shared cache.
	 */
	const SHARED_CACHE_PROPERTIES = ['userId'];

	/**
	 * Method called by constructor just after having populated the object.
	 */
	protected function _init(): void {

		$this->bindAsDatetime('createdAt');

		$this->bindAsInteger('userId');

	}

	/**
	 * Return an user that matches remember_me string if created less than 1 month ago. Null if not found.
	 *
	 * @param	string	$rememberMe	RememberMe value.
	 */
	public static function getUserByRememberMe(string $rememberMe): ?User {

		// delete older remember-me DB records
		Database::run('DELETE FROM `user_remembers` WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 1 MONTH)');

		$rememberMeHash = User::getRememberMeTokenHash($rememberMe);

		$query =
			'SELECT u.*
			FROM `users` AS u
			INNER JOIN `user_remembers` AS ur ON u.`id` = ur.`user_id`
			WHERE (ur.`remember_me` = ? OR ur.`remember_me` = ?)
			ORDER BY ur.`created_at` DESC
			LIMIT 1';

		$userClass = Application::getInstance()->userClass;

		return $userClass::getObjectByQuery($query, [$rememberMeHash, $rememberMe]);

	}

}
