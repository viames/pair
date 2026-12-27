<?php

declare(strict_types=1);

namespace Pair\Console;

/**
 * Compare visible MySQL keys with the access paths used by Pair models.
 * @internal
 */
final class IndexAudit {

	/** Only these fixed identifiers may appear in generated migrations. */
	private const ADD = [
		'users' => [
			'pair_users_email' => ['email', 'Email sign-in'],
		],
		'sessions' => [
			'pair_sessions_user' => ['user_id', 'Remove sessions by owner'],
			'pair_sessions_start' => ['start_time', 'Expire sessions by time range'],
		],
		'oauth2_tokens' => [
			'pair_oauth_token' => ['token(32)', 'Exact OAuth2 token lookup'],
			'pair_oauth_client_time' => ['client_id,updated_at', 'Newest token per client'],
		],
		'acl' => [
			'pair_acl_default' => ['group_id,is_default,rule_id', 'Group grants and default rule'],
		],
	];

	/** Existing protections and useful lookup paths to report without changing constraints. */
	private const EXPECT = [
		'api_tokens' => ['user_id', 'user_id,device_hash,revoked_at'],
		'user_remembers' => ['remember_me', 'created_at'],
		'user_passkeys' => ['user_id,revoked_at'],
		'users' => ['username', 'pw_reset'],
		'rules' => ['module_id,action'],
		'log_events' => ['user_id', 'created_at', 'event_name'],
	];

	/** Read column types and ordered index parts without reading application rows. */
	public function inspect(\PDO $db, ?string $table, bool $workload = false): array {
		$filter = null === $table ? '' : ' AND c.TABLE_NAME = ?';
		$params = null === $table ? [] : [$table];
		// Read sizing inputs with the existing metadata query only when ranking workload keys.
		$sizing = $workload ? ', t.TABLE_ROWS, @@innodb_page_size, c.CHARACTER_OCTET_LENGTH, c.IS_NULLABLE,
			c.NUMERIC_PRECISION, c.NUMERIC_SCALE, c.DATETIME_PRECISION, c.EXTRA' : '';
		$query = $db->prepare("SELECT c.TABLE_NAME, c.COLUMN_NAME, c.DATA_TYPE, c.CHARACTER_MAXIMUM_LENGTH, t.ENGINE, t.INDEX_LENGTH$sizing
			FROM information_schema.COLUMNS c JOIN information_schema.TABLES t
			ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
			WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'$filter
			ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION");
		$query->execute($params);
		$tables = [];
		while ($row = $query->fetch(\PDO::FETCH_NUM)) {
			[$name, $field, $type, $length, $engine, $bytes] = $row;
			$tables[$name]['indexBytes'] = $bytes;
			$tables[$name]['engine'] = $engine;
			$tables[$name]['columns'][$field] = [$type, $length];
			if ($workload) {
				$tables[$name]['rows'] = $row[6];
				$tables[$name]['pageSize'] = $row[7];
				$tables[$name]['columns'][$field] = [$type, $length, ...array_slice($row, 8, 5)];
				// These columns may change even if they are absent from an explicit SET list.
				if (preg_match('/on update|(?:VIRTUAL|STORED) GENERATED/i', $row[13])) {
					$tables[$name]['implicit'][$field] = true;
				}
			}
			$tables[$name]['indexes'] ??= [];
		}

		$query = $db->prepare("SELECT TABLE_NAME, INDEX_NAME, INDEX_TYPE, NON_UNIQUE, IS_VISIBLE, COLUMN_NAME, SUB_PART, COLLATION
			FROM information_schema.STATISTICS c WHERE TABLE_SCHEMA=DATABASE()$filter
			ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");
		$query->execute($params);
		while ($row = $query->fetch(\PDO::FETCH_NUM)) {
			[$name, $key, $type, $multiple, $visible, $field, $prefix, $order] = $row;
			if (!isset($tables[$name])) {
				continue;
			}
			$tables[$name]['indexes'][$key] ??= [
				'type' => $type, 'unique' => !$multiple, 'visible' => 'YES' === $visible
			];
			$tables[$name]['indexes'][$key]['parts'][] = [$field, $prefix, $order];
		}
		return $tables;
	}

	/** Check the leftmost ordered columns. HASH requires all parts and cannot serve ranges. */
	private function covers(array $indexes, array $fields, bool $hash = false, int $prefix = 0): bool {
		foreach ($indexes as $index) {
			$parts = $index['parts'];
			if (!$index['visible'] or ('BTREE' !== $index['type']
				and !($hash and 'HASH' === $index['type'] and count($parts) === count($fields)))) {
				continue;
			}
			foreach ($fields as $position => $field) {
				if (($parts[$position][0] ?? null) !== $field) {
					continue 2;
				}
				$length = $parts[$position][1];
				if (null !== $length and (!$prefix or $length < $prefix)) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}

	/** Require a visible, single-column unique key with the complete original field. */
	private function unique(array $indexes, string $field): bool {
		foreach ($indexes as $index) {
			if ($index['visible'] and $index['unique'] and 'BTREE' === $index['type']
				and 1 === count($index['parts']) and [$field, null] === array_slice($index['parts'][0], 0, 2)) {
				return true;
			}
		}
		return false;
	}

	/** Only offer removal of an unchanged, non-unique Pair lookup with its unique key intact. */
	private function tokens(array $indexes): array {
		$items = [];
		foreach (['access', 'refresh'] as $kind) {
			$field = $kind . '_token_hash';
			$name = 'api_tokens_' . $kind . '_lookup_idx';
			if (!$this->unique($indexes, $field)) {
				$items[] = ['review', $field, 'Verify full unique key before pruning'];
				continue;
			}
			$index = $indexes[$name] ?? null;
			if (!$index) {
				continue;
			}
			$expires = $kind . '_expires_at';
			if (!$index['visible'] or $index['unique'] or 'BTREE' !== $index['type']
				or [[$field, null, 'A'], [$expires, null, 'A'], ['revoked_at', null, 'A']] !== $index['parts']) {
				$items[] = ['review', $name, 'Custom index definition'];
				continue;
			}
			$items[] = ['drop', $name, 'Unique hash already selects one row', "$field,$expires,revoked_at"];
		}
		return $items;
	}

	/** Avoid guessing index lengths or syntax on application-specific schemas. */
	private function compatible(array $columns, string $spec): bool {
		$bytes = 0;
		foreach (explode(',', $spec) as $field) {
			if ('token(32)' === $field) {
				[$type, $length] = $columns['token'] ?? [null, 0];
				return in_array($type, ['varchar', 'char', 'text'], true) and $length >= 32;
			}
			[$type, $length] = $columns[$field] ?? [null, 0];
			if (!in_array($type, ['char', 'varchar', 'int', 'bigint', 'tinyint', 'smallint', 'datetime', 'timestamp'], true)) {
				return false;
			}
			$bytes += $length ? 4 * $length : 8;
		}
		return $bytes <= 767;
	}

	/** Report schema-specific opportunities and optional application access paths. */
	public function findings(string $table, array $data, array $fields = []): array {
		$indexes = $data['indexes'];
		if ($fields) {
			if (array_diff($fields, array_keys($data['columns']))) {
				throw new \InvalidArgumentException('Unknown column.');
			}
			return $this->covers($indexes, $fields) ? [] : [['review', implode(',', $fields), 'No matching BTREE prefix']];
		}

		if ((isset(self::ADD[$table]) or 'api_tokens' === $table)
			and !in_array($data['engine'], ['InnoDB', 'MEMORY'], true)) {
			return [['review', '-', 'Custom table engine']];
		}
		$items = 'api_tokens' === $table ? $this->tokens($indexes) : [];
		if (!$indexes) {
			$items[] = ['review', '-', 'No indexes found'];
		}
		if ('user_passkeys' === $table and !$this->unique($indexes, 'credential_id')) {
			$items[] = ['review', 'credential_id', 'Verify credential uniqueness'];
		}
		foreach (self::EXPECT[$table] ?? [] as $spec) {
			if (!$this->covers($indexes, explode(',', $spec))) {
				$items[] = ['review', $spec, 'Check lookup coverage'];
			}
		}
		foreach (self::ADD[$table] ?? [] as $name => [$spec, $reason]) {
			$prefix = 'token(32)' === $spec ? 32 : 0;
			$keys = $prefix ? ['token'] : explode(',', $spec);
			if ($this->covers($indexes, $keys, 'user_id' === $spec, $prefix)) {
				continue;
			}
			// A hidden key may be part of an ongoing rollout. Do not silently duplicate it.
			$all = array_map(static fn(array $i): array => ['visible' => true] + $i, $indexes);
			if (isset(array_change_key_case($indexes)[$name]) or !$this->compatible($data['columns'], $spec)
				or $this->covers($all, $keys, 'user_id' === $spec, $prefix)) {
				$items[] = ['review', $name, 'Check columns, hidden keys or conflicting name'];
				continue;
			}
			$items[] = ['add', $name, $reason, $spec];
		}

		// Exact duplicates only. A shorter key may still serve a different workload.
		$seen = [];
		foreach ($indexes as $key => $index) {
			if (!$index['visible'] or $index['unique'] or 'BTREE' !== $index['type']
				or in_array(null, array_column($index['parts'], 0), true)) {
				continue;
			}
			$other = array_search($index['parts'], $seen, true);
			if (false !== $other) {
				$items[] = ['review', (string)$key, 'Same index parts as ' . $other];
			}
			$seen[$key] = $index['parts'];
		}
		return $items;
	}

}
