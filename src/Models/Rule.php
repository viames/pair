<?php

namespace Pair\Models;

use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/**
 * @property-read int|null $id
 * @property-write int|numeric-string $id
 * @property string|null $action
 * @property-read bool|null $superOnly
 * @property-write bool|0|1|'0'|'1' $superOnly
 * @property-read int|null $moduleId
 * @property-write int $moduleId
 */
class Rule extends ActiveRecord {

	/**
	 * Table primary key.
	 */
	protected int $id;

	/**
	 * Optional value to set permission on just one action. If null, it means all actions.
	 */
	protected ?string $action = null;

	/**
	 * Flag to set access granted on super users only.
	 */
	protected bool $superOnly;

	/**
	 * Module ID.
	 */
	protected int $moduleId;

	/**
	 * Name of related db table.
	 */
	const TABLE_NAME = 'rules';

	/**
	 * Name of primary key db field.
	 */
	const TABLE_KEY = 'id';

	/**
	 * Table structure [Field => Type, Null, Key, Default, Extra].
	 */
	const TABLE_DESCRIPTION = [
		'id'			=> ['int unsigned', 'NO', 'PRI', NULL, 'auto_increment'],
		'action'		=> ['varchar(30)', 'YES', '', NULL, ''],
		'super_only'	=> ['tinyint(1)', 'NO', '', '0', ''],
		'module_id'		=> ['int unsigned', 'NO', 'MUL', NULL, '']
	];

	/**
	 * Set for converts from string to Datetime, integer or boolean object in two ways.
	 */
	protected function _init(): void {

		$this->bindAsInteger('id');

		$this->bindAsBoolean('superOnly');

	}

	/**
	 * Returns array with matching object property name on related db fields.
	 *
	 * @return array
	 */
	protected static function getBinds(): array {

		$varFields = [
			'id'		=> 'id',
			'action'	=> 'action',
			'superOnly'	=> 'super_only',
			'moduleId'	=> 'module_id'
		];

		return $varFields;

	}

	/**
	 * Deletes all Acl of this Rule.
	 */
	protected function beforeDelete(): void {

		$acls = Acl::getAllObjects(['ruleId' => $this->id]);
		foreach ($acls as $acl) {
			$acl->delete();
		}

	}

	/**
	 * Returns the db-record of the current Rule object, NULL otherwise.
	 *
	 * @param	int	$module_id	Module ID.
	 * @param	string	$action	Action name.
	 * @param	bool	$superOnly	Optional flag to get super-only rules.
	 */
	public static function getRuleModuleName(int $module_id, string $action, bool $superOnly = false): ?\stdClass {

		$query =
			'SELECT m.`name` AS `moduleName`, r.`action` AS `ruleAction`, r.`super_only`
			FROM `rules` AS r
			INNER JOIN `modules` AS m ON m.`id` = r.`module_id`
			WHERE m.`id` = ? AND r.`action` = ? AND r.`super_only` = ?';

		return Database::load($query, [$module_id, $action, $superOnly], Database::OBJECT);

	}

}