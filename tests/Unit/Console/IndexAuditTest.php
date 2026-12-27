<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Console;

use Pair\Console\IndexAudit;
use Pair\Tests\Support\TestCase;

/** Exercise index policy without relying on a particular optimizer or database. */
final class IndexAuditTest extends TestCase {

	/** Build ordered key parts in information_schema order. */
	private function key(array $fields, bool $unique = false, string $type = 'BTREE'): array {
		$parts = array_map(static fn(string $column): array => [$column, null, 'A'], $fields);
		return compact('unique', 'type', 'parts') + ['visible' => true];
	}

	/** Only remove the original non-unique lookup if a full, visible unique hash remains. */
	public function testTokenGuards(): void {
		$audit = new IndexAudit();
		$lookup = $this->key(['access_token_hash', 'access_expires_at', 'revoked_at']);
		$unique = $this->key(['access_token_hash'], true);
		$table = ['engine' => 'InnoDB', 'indexes' => [
			'api_tokens_access_lookup_idx' => $lookup,
			'custom_unique' => $unique,
		]];
		$this->assertContains('drop', array_column($audit->findings('api_tokens', $table), 0));

		$prefix = $unique;
		$prefix['parts'][0][1] = 32;
		foreach ([$prefix, ['visible' => false] + $unique, ['unique' => false] + $unique,
			$this->key(['access_token_hash', 'user_id'], true)] as $unsafe) {
			$table['indexes']['custom_unique'] = $unsafe;
			$this->assertNotContains('drop', array_column($audit->findings('api_tokens', $table), 0));
		}

		$table['indexes']['custom_unique'] = $unique;
		$descending = $lookup;
		$descending['parts'][1][2] = 'D';
		foreach ([$descending, ['unique' => true] + $lookup, ['visible' => false] + $lookup,
			$this->key(['access_token_hash', 'revoked_at'])] as $custom) {
			$table['indexes']['api_tokens_access_lookup_idx'] = $custom;
			$this->assertNotContains('drop', array_column($audit->findings('api_tokens', $table), 0));
		}
	}

	/** An equality hash needs every part. A session range needs a BTREE. */
	public function testSessions(): void {
		$audit = new IndexAudit();
		$table = ['engine' => 'MEMORY', 'columns' => ['user_id' => ['int', null], 'start_time' => ['datetime', null]],
			'indexes' => ['legacy' => $this->key(['user_id', 'start_time'], false, 'HASH')]];
		$this->assertSame(['add', 'add'], array_column($audit->findings('sessions', $table), 0));
		$table['indexes']['owner'] = $this->key(['user_id'], false, 'HASH');
		$table['indexes']['range'] = $this->key(['start_time'], false, 'HASH');
		$this->assertSame(['pair_sessions_start'], array_column($audit->findings('sessions', $table), 1));
		$table['indexes']['range'] = $this->key(['start_time', 'user_id']);
		$this->assertSame([], $audit->findings('sessions', $table));
	}

	/** Exact OAuth comparisons require a usable prefix, independent of any FULLTEXT key. */
	public function testOAuth(): void {
		$audit = new IndexAudit();
		$table = ['engine' => 'InnoDB', 'columns' => ['token' => ['text', 65535]], 'indexes' => [
			'ft' => $this->key(['token'], false, 'FULLTEXT'),
			'latest' => $this->key(['client_id', 'updated_at', 'id'])
		]];
		$this->assertSame(['add'], array_column($audit->findings('oauth2_tokens', $table), 0));
		$table['indexes']['custom'] = $this->key(['token']);
		$table['indexes']['custom']['parts'][0][1] = 64;
		$this->assertSame([], $audit->findings('oauth2_tokens', $table));
		$table['indexes']['custom']['visible'] = false;
		$this->assertSame(['review'], array_column($audit->findings('oauth2_tokens', $table), 0));
		unset($table['indexes']['custom']);
		$table['indexes']['PAIR_OAUTH_TOKEN'] = $this->key(['client_id']);
		$this->assertSame(['review'], array_column($audit->findings('oauth2_tokens', $table), 0));
	}

	/** Custom workloads can test declared BTREE prefixes without generating DDL. */
	public function testApplicationKeys(): void {
		$audit = new IndexAudit();
		$key = $this->key(['user_id', 'id', 'cents']);
		$table = ['columns' => array_fill_keys(['user_id', 'id', 'cents'], ['int', null]),
			'indexes' => ['ordered' => $key, 'duplicate' => $key]];
		$this->assertSame([], $audit->findings('orders', $table, ['user_id', 'id']));
		$this->assertSame('review', $audit->findings('orders', $table, ['id', 'user_id'])[0][0]);
		$this->assertSame(['duplicate'], array_column($audit->findings('orders', $table), 1));
		$this->expectException(\InvalidArgumentException::class);
		$audit->findings('orders', $table, ['absent']);
	}

}
