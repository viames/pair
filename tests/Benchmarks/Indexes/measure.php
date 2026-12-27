<?php

declare(strict_types=1);

// Use only the temporary, private socket provisioned by run.py.
$socket = $argv[1] ?? '';
if (!is_file(dirname($socket) . '/bench.pid') or 'bench.sock' !== basename($socket)) {
	throw new RuntimeException('Run this fixture through run.py.');
}
$db = new PDO('mysql:unix_socket=' . $socket . ';charset=utf8mb4', 'root', '');
$db->exec('SET timestamp = 1798351200');
$db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
$db->exec('SET SESSION information_schema_stats_expiry = 0');
$schemas = ['baseline', 'candidate'];
$reads = [
	'bearer' => ['SELECT u.*,t.id AS bearer_id,t.user_id AS bearer_owner FROM api_tokens t LEFT JOIN users u ON u.id=t.user_id WHERE t.access_token_hash=? AND t.access_expires_at>NOW() AND t.revoked_at IS NULL LIMIT 1', hash('sha256','a10427')],
	'refresh' => ['SELECT * FROM api_tokens WHERE refresh_token_hash=? AND refresh_expires_at>NOW() AND revoked_at IS NULL LIMIT 1', hash('sha256','r10427')],
	'email' => ['SELECT * FROM users WHERE email=?', 'u8427@example.test'],
	'username' => ['SELECT * FROM users WHERE username=?', 'user8427'],
	'remember' => ['SELECT u.* FROM users u JOIN user_remembers r ON r.user_id=u.id WHERE r.remember_me=? ORDER BY r.created_at DESC LIMIT 1', hash('sha256','remember8427')],
	'oauth' => ['SELECT t.token,t.client_id FROM oauth2_tokens t JOIN oauth2_clients c ON c.id=t.client_id WHERE t.token=? AND c.enabled=1 AND t.created_at>DATE_SUB(NOW(),INTERVAL 3600 SECOND)', str_repeat(hash('sha256','t427'),8)],
	'oauthLatest' => ['SELECT * FROM oauth2_tokens WHERE client_id=? AND updated_at>DATE_SUB(NOW(),INTERVAL 3600 SECOND) ORDER BY updated_at DESC LIMIT 1', 'app27'],
	'session' => ['SELECT * FROM sessions WHERE id=?', 'sid8427'],
	'sessionUser' => ['SELECT id FROM sessions WHERE user_id=?', 8427],
	'expired' => ['SELECT COUNT(*) FROM sessions WHERE start_time<DATE_SUB(NOW(),INTERVAL 30 MINUTE)', null],
	'landing' => ['SELECT * FROM acl WHERE group_id=? AND is_default=1', 42],
	'permissions' => ['SELECT rule_id FROM acl WHERE group_id=?', 42],
	'credential' => ['SELECT * FROM user_passkeys WHERE credential_id=? AND revoked_at IS NULL LIMIT 1', 'credential8427'],
	'passkeys' => ['SELECT * FROM user_passkeys WHERE user_id=? AND revoked_at IS NULL ORDER BY created_at DESC', 8427],
	'logUser' => ['SELECT COUNT(*) FROM log_events WHERE user_id=?', 8427],
	'logRecent' => ['SELECT id,created_at FROM log_events WHERE event_name=? ORDER BY created_at DESC LIMIT 20', 'event42']
];

// Keep the primary rows untouched. Each write cycle creates and removes its own 100 rows.
$writes = [
	'issue' => "INSERT INTO api_tokens (id,user_id,access_token_hash,refresh_token_hash,access_expires_at,refresh_expires_at,created_at,updated_at)
		SELECT id+100000,id,SHA2(CONCAT('b',id),256),SHA2(CONCAT('s',id),256),NOW()+INTERVAL 1 DAY,NOW()+INTERVAL 1 MONTH,NOW(),NOW() FROM users WHERE id<=100",
	'rotate' => "UPDATE api_tokens SET access_token_hash=SHA2(CONCAT('c',id),256),refresh_token_hash=SHA2(CONCAT('q',id),256),updated_at=NOW() WHERE id>100000",
	'revoke' => 'UPDATE api_tokens SET revoked_at=NOW() WHERE id>100000 AND revoked_at IS NULL',
	'purge' => 'DELETE FROM api_tokens WHERE id>100000',
	'newSessions' => "INSERT INTO sessions (id,user_id,start_time) SELECT CONCAT('temp',id),id,NOW()-INTERVAL 1 DAY FROM users WHERE id<=100",
	'touchSessions' => "UPDATE sessions SET start_time=NOW()-INTERVAL 2 DAY WHERE id IN (" . implode(',', array_map(static fn(int $id): string => "'temp$id'", range(1, 100))) . ")",
	'cleanSessions' => 'DELETE FROM sessions WHERE start_time<DATE_SUB(NOW(),INTERVAL 30 MINUTE)',
	'newUsers' => "INSERT INTO users (id,group_id,locale_id,username,hash,name,surname,email,enabled) SELECT id+10000,1,1,CONCAT('temp',id),'fixture','Test','Name',CONCAT('new',id,'@example.test'),1 FROM users WHERE id<=100",
	'deleteUsers' => 'DELETE FROM users WHERE id>10000',
	'newOauth' => "INSERT INTO oauth2_tokens (id,client_id,token,created_at,updated_at) SELECT id+20000,'app1',REPEAT(SHA2(CONCAT('new',id),256),8),NOW(),NOW() FROM users WHERE id<=100",
	'deleteOauth' => 'DELETE FROM oauth2_tokens WHERE id>20000',
	'newPermissions' => 'INSERT INTO acl (rule_id,group_id,is_default) SELECT id,101,0 FROM users WHERE id<=100',
	'deletePermissions' => 'DELETE FROM acl WHERE group_id=101',
	'newPasskeys' => "INSERT INTO user_passkeys (id,user_id,credential_id,public_key,created_at,updated_at) SELECT id+40000,id,CONCAT('p',id),'fixture',NOW(),NOW() FROM users WHERE id<=100",
	'deletePasskeys' => 'DELETE FROM user_passkeys WHERE id>40000',
	'newLogs' => "INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at) SELECT id+20000,'event42',id,'/test','example','',NOW() FROM users WHERE id<=100",
	'deleteLogs' => 'DELETE FROM log_events WHERE id>20000'
];

$result = ['mysql' => $db->query('SELECT VERSION()')->fetchColumn(), 'php' => PHP_VERSION];
foreach ($schemas as $schema) {
	$db->exec("USE $schema");
	$result['bytes'][$schema] = $db->query('SELECT TABLE_NAME, DATA_LENGTH+INDEX_LENGTH FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
	foreach ($reads as $name => [$sql, $value]) {
		$plan = $db->prepare('EXPLAIN ' . $sql);
		$plan->execute(null === $value ? [] : [$value]);
		foreach ($plan->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$result['plans'][$schema][$name][] = [$row['table'], $row['key'], $row['rows'], $row['Extra']];
		}
	}
}

// Alternate order and compare complete results, including the unordered ACL set.
$expected = [];
foreach (range(0, 10) as $round) {
	foreach ($round % 2 ? array_reverse($schemas) : $schemas as $schema) {
		$db->exec("USE $schema");
		foreach ($reads as $name => [$sql, $value]) {
			$statement = $db->prepare($sql);
			$params = null === $value ? [] : [$value];
			$start = hrtime(true);
			for ($i = 0; $i < 10; $i++) {
				$statement->execute($params);
				$rows = $statement->fetchAll(PDO::FETCH_NUM);
			}
			$elapsed = (hrtime(true) - $start) / 10000;
			if ('permissions' === $name) {
				sort($rows);
			}
			$expected[$name] ??= $rows;
			if (!$rows or $rows !== $expected[$name]) {
				throw new RuntimeException('Unexpected result for ' . $name);
			}
			if ($round) {
				$result['us'][$name][$schema][] = $elapsed;
			}
		}
	}
}
foreach ($schemas as $schema) {
	$db->exec("DELETE FROM $schema.sessions WHERE start_time<NOW()-INTERVAL 30 MINUTE");
}
foreach (range(0, 20) as $round) {
	foreach ($round % 2 ? array_reverse($schemas) : $schemas as $schema) {
		$db->exec("USE $schema");
		foreach ($writes as $name => $sql) {
			$start = hrtime(true);
			$count = $db->exec($sql);
			$elapsed = (hrtime(true) - $start) / 1000;
			if (100 !== $count) {
				throw new RuntimeException('Unexpected rows for ' . $name . ' ' . $count);
			}
			if ($round) {
				$result['us'][$name][$schema][] = $elapsed;
			}
		}
	}
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
