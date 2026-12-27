<?php

declare(strict_types=1);

// Only the socket-only, disposable server created by application.py is eligible.
$socket = $argv[1] ?? '';
if ('bench.sock' !== basename($socket) or !is_file(dirname($socket) . '/bench.pid')) {
	throw new RuntimeException('Run this fixture through application.py.');
}
$db = new PDO('mysql:unix_socket=' . $socket . ';charset=utf8mb4', 'root', '', [
	PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true
]);
$db->exec("SET time_zone = '+00:00'");
$db->exec('SET timestamp = 1798351200');
$db->exec('SET autocommit = 1');
$schemas = ['baseline', 'candidate'];

// Match the Pair token and passkey lookups. Keep the application filters and sort orders fixed.
$reads = [
	'feed' => 'SELECT id,cents,created_at FROM orders WHERE tenant_id=? AND status=? ORDER BY created_at DESC LIMIT 20',
	'history' => 'SELECT b.id,p.id,p.cents FROM buyers b LEFT JOIN payments p ON p.buyer_id=b.id AND p.state=?
		WHERE b.id=? ORDER BY p.cents DESC LIMIT 20',
	'log' => 'SELECT id,created_at FROM log_events WHERE event_name=? ORDER BY created_at DESC LIMIT 20',
	'passkeys' => 'SELECT * FROM user_passkeys WHERE user_id=? AND revoked_at IS NULL ORDER BY created_at DESC',
	'bearer' => 'SELECT u.*, t.id AS bearer_id, t.user_id AS bearer_owner FROM api_tokens t LEFT JOIN users u ON u.id=t.user_id
		WHERE t.access_token_hash=? AND t.access_expires_at>? AND t.revoked_at IS NULL LIMIT 1'
];

/** Vary parameters within cohorts, preserving exactly the same sequence on both sides. */
function requests(int $i): array {
	return [
		'feed.common' => [1, 1], 'feed.rare' => [1, 3], 'feed.small' => [2 + $i % 100, 2],
		'history.large' => [1, 1], 'history.small' => [1, 2 + ($i * 73) % 20000],
		'log.common' => ['request'], 'log.rare' => ['event' . ($i % 100)],
		'passkeys.active' => [1 + ($i * 37) % 10000],
		'bearer.valid' => [hash('sha256', 'a' . (1 + ($i * 79) % 16000)), '2026-12-27 06:00:00'],
		'bearer.revoked' => [hash('sha256', 'a' . (16001 + $i % 4000)), '2026-12-27 06:00:00']
	];
}

/** Measure reads on the selected database from an observer connection with no default schema. */
function counters(PDO $observer, string $schema): array {
	$query = $observer->prepare("SELECT COALESCE(SUM(COUNT_STAR),0),COALESCE(SUM(SUM_ROWS_EXAMINED),0)
		FROM performance_schema.events_statements_summary_by_digest
		WHERE SCHEMA_NAME=? AND DIGEST_TEXT LIKE 'SELECT % FROM %'");
	$query->execute([$schema]);
	return $query->fetch(PDO::FETCH_NUM);
}

/** Warm the workload for discovery or alternate both schemas and check every result. */
function reads(PDO $db, string $socket, array $queries, array $schemas, bool $discover, bool $covering): array {
	$observer = new PDO('mysql:unix_socket=' . $socket, 'root', '');
	$result = [];
	foreach (requests(0) as $case => $sample) {
		if ($covering and !str_starts_with($case, 'feed.')) {
			continue;
		}
		$sql = $queries[explode('.', $case)[0]];
		foreach ($schemas as $schema) {
			$db->exec("USE $schema");
			$plan = $db->prepare('EXPLAIN FORMAT=TRADITIONAL ' . $sql);
			$plan->execute($sample);
			foreach ($plan->fetchAll(PDO::FETCH_ASSOC) as $row) {
				$result['plans'][$case][$schema][] = [$row['table'], $row['type'], $row['key'], $row['rows'], $row['Extra']];
			}
		}
		// Twelve paired blocks of ten operations after warmup. The input generator is outside the clock.
		for ($round = 0; $round <= ($discover ? 0 : 12); $round++) {
			$expected = [];
			foreach ($round % 2 ? array_reverse($schemas) : $schemas as $schema) {
				$db->exec("USE $schema");
				$statement = $db->prepare($sql);
				[$calls, $examined] = counters($observer, $schema);
				for ($i = 0; $i < 10; $i++) {
					$params = requests($round * 10 + $i)[$case];
					$start = hrtime(true);
					$statement->execute($params);
					$rows = $statement->fetchAll(PDO::FETCH_NUM);
					$elapsed = (hrtime(true) - $start) / 1000;
					$expected[$i] ??= $rows;
					if ($rows !== $expected[$i] or ('bearer.revoked' === $case) !== empty($rows)) {
						throw new RuntimeException('Read mismatch for ' . $case);
					}
					if ($round) {
						$result['us'][$case][$schema][] = $elapsed;
					}
				}
				[$after, $scanned] = counters($observer, $schema);
				if ($after - $calls !== 10) {
					throw new RuntimeException('Unexpected digest count for ' . $case);
				}
				if ($round) {
					$result['examined'][$case][$schema][] = ($scanned - $examined) / 10;
				}
			}
		}
	}
	return $result;
}

/** Commit one statement per sample. Change indexed and unindexed values on the same fresh rows. */
function writes(PDO $db, array $schemas, int $size, bool $covering): array {
	$cases = [
		'orders' => [
			"INSERT INTO orders SELECT id+?,1,1,NOW()+INTERVAL id SECOND,id*100,REPEAT('a',72) FROM buyers WHERE id<=100",
			'status=2', "note=REPEAT('b',72)"
		],
		'payments' => [
			"INSERT INTO payments SELECT id+?,id,1,id*100,REPEAT('a',72) FROM buyers WHERE id<=100",
			'state=2', "note=REPEAT('b',72)"
		],
		'log_events' => [
			"INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at)
				SELECT id+?,'request',id,'/orders',REPEAT('a',96),'',NOW()+INTERVAL id SECOND FROM buyers WHERE id<=100",
			"event_name='payment'", "description=REPEAT('b',96)"
		],
		'user_passkeys' => [
			"INSERT INTO user_passkeys (id,user_id,credential_id,public_key,created_at,updated_at)
				SELECT id+?,id,CONCAT('new',id),REPEAT('k',80),NOW(),NOW() FROM buyers WHERE id<=100",
			'revoked_at=NOW()', 'sign_count=sign_count+1'
		]
	];
	$us = [];
	if ($covering) {
		$cases = ['orders' => $cases['orders']];
	}
	$single = 1 === $size;
	for ($round = 0; $round <= ($single ? 200 : 32); $round++) {
		$base = ($single ? 300000 : 200000) + $size * $round;
		foreach ($cases as $table => [$insert, $indexed, $payload]) {
			// Single-row calls use application-style inserts and point lookups, batches use ranges.
			$filter = $single ? 'id=?' : 'id BETWEEN ? AND ?';
			if ($single) {
				$insert = match ($table) {
					'orders' => "INSERT INTO orders VALUES (?,1,1,NOW(),100,REPEAT('a',72))",
					'payments' => "INSERT INTO payments VALUES (?,1,1,100,REPEAT('a',72))",
					'log_events' => "INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at)
						VALUES (?,'request',1,'/orders',REPEAT('a',96),'',NOW())",
					'user_passkeys' => "INSERT INTO user_passkeys (id,user_id,credential_id,public_key,created_at,updated_at)
						VALUES (?,1,'temporary',REPEAT('k',80),NOW(),NOW())"
				};
			}
			$operations = [
				'insert' => $insert,
				'updateKey' => "UPDATE $table SET $indexed WHERE $filter",
				'updateOther' => "UPDATE $table SET $payload WHERE $filter"
			];
			if ($covering) {
				// Only the covering index also stores the projected order total.
				$operations['updateAmount'] = "UPDATE orders SET cents=cents+1 WHERE $filter";
			}
			$operations['delete'] = "DELETE FROM $table WHERE $filter";
			foreach ($round % 2 ? array_reverse($schemas) : $schemas as $schema) {
				$db->exec("USE $schema");
				foreach ($operations as $operation => $sql) {
					$statement = $db->prepare($sql);
					$params = ($single or 'insert' === $operation) ? [$base] : [$base + 1, $base + $size];
					$start = hrtime(true);
					$statement->execute($params);
					$elapsed = (hrtime(true) - $start) / 1000;
					if ($size !== $statement->rowCount()) {
						throw new RuntimeException("Expected $size changes in $table for $operation");
					}
					if ($round) {
						$us["$table.$operation"][$schema][] = $elapsed;
					}
				}
			}
		}
	}
	return $us;
}

/** Four processes run disjoint writes against shared indexes, with autocommit on each change. */
function traffic(PDO $db, array $queries, string $schema, string $mix, int $worker, int $round): array {
	$db->exec("USE $schema");
	$queries['change'] = 'UPDATE orders SET status=4 WHERE id=?';
	$queries['append'] = "INSERT INTO log_events (id,event_name,user_id,path,description,referer,created_at)
		VALUES (?,'order.saved',?,'/orders',REPEAT('a',96),'',NOW())";
	$statements = array_map($db->prepare(...), $queries);
	$cycle = 'browse' === $mix
		? ['bearer.valid' => 6, 'feed.common' => 3, 'feed.small' => 2, 'feed.rare' => 1,
			'history.small' => 3, 'history.large' => 1, 'passkeys.active' => 1, 'log.rare' => 1, 'change' => 1, 'append' => 1]
		: ['bearer.valid' => 1, 'feed.common' => 1, 'history.small' => 1, 'log.common' => 1, 'change' => 4, 'append' => 12];
	$operations = [];
	$offset = ('browse' === $mix ? 0 : 50000) + 10000 * $worker + $round * 1000;
	foreach (range(0, 24) as $block) {
		foreach ($cycle as $case => $count) {
			for ($i = 0; $i < $count; $i++) {
				$id = $offset + count($operations) + 1;
				$params = match ($case) {
					'change' => [$id],
					'append' => [500000 + $id, 1 + $id % 10000],
					default => requests($id)[$case]
				};
				$operations[] = [$statements[explode('.', $case)[0]], $params, str_contains($case, '.')];
			}
		}
	}

	// All connections and schedules must be ready before starting the timer.
	echo "ready\n";
	flush();
	if ("go\n" !== fgets(STDIN)) {
		throw new RuntimeException('Worker barrier failed.');
	}
	$times = [];
	$start = hrtime(true);
	foreach ($operations as [$statement, $params, $read]) {
		$begin = hrtime(true);
		$statement->execute($params);
		if ($read) {
			$statement->fetchAll(PDO::FETCH_NUM);
		} else if (1 !== $statement->rowCount()) {
			throw new RuntimeException('Concurrent write mismatch.');
		}
		$times[$read ? 'read' : 'write'][] = (hrtime(true) - $begin) / 1000;
	}
	return ['start' => $start, 'end' => hrtime(true), 'us' => $times];
}

$mode = $argv[2] ?? '';
if ('mixed' === $mode and in_array($argv[3], $schemas, true)) {
	$report = traffic($db, $reads, $argv[3], $argv[4], (int)$argv[5], (int)$argv[6]);
} else if (in_array($mode, ['discover', 'measure', 'covering'], true)) {
	$covering = 'covering' === $mode;
	$report = reads($db, $socket, $reads, $schemas, 'discover' === $mode, $covering);
	$report['php'] = PHP_VERSION;
	if ('discover' !== $mode) {
		$report['writes'] = writes($db, $schemas, 100, $covering);
		$report['single'] = writes($db, $schemas, 1, $covering);
	}
} else {
	throw new RuntimeException('Unknown benchmark mode.');
}
echo json_encode($report, JSON_THROW_ON_ERROR), PHP_EOL;
