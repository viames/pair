<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\Env;
use Pair\Tests\Support\TestCase;

/**
 * Covers environment defaults and casting without relying on a real application .env file.
 */
class EnvTest extends TestCase {

	/**
	 * Verify framework defaults are loaded when the temporary .env file is absent.
	 */
	public function testLoadFallsBackToDefaultsWhenEnvFileIsMissing(): void {

		Env::load();

		$this->assertSame('Pair Application', Env::get('APP_NAME'));
		$this->assertFalse(Env::get('APP_DEBUG'));
		$this->assertTrue(Env::get('PAIR_AUTH_RATE_LIMIT_ENABLED'));
		$this->assertSame(10, Env::get('PAIR_AUTH_RATE_LIMIT_MAX_ATTEMPTS'));
		$this->assertSame(900, Env::get('PAIR_AUTH_RATE_LIMIT_DECAY_SECONDS'));
		$this->assertSame(900, Env::get('PAIR_MOBILE_ACCESS_TOKEN_LIFETIME'));
		$this->assertSame(2592000, Env::get('PAIR_MOBILE_REFRESH_TOKEN_LIFETIME'));
		$this->assertFalse(Env::get('PAIR_OBSERVABILITY_ENABLED'));
		$this->assertTrue(Env::get('PAIR_OBSERVABILITY_DEBUG_HEADERS'));
		$this->assertSame(1.0, Env::get('PAIR_OBSERVABILITY_TRACE_SAMPLE_RATE'));
		$this->assertSame(1.0, Env::get('PAIR_OBSERVABILITY_ERROR_SAMPLE_RATE'));
		$this->assertSame(100, Env::get('PAIR_OBSERVABILITY_MAX_SPANS'));
		$this->assertSame(50, Env::get('PAIR_OBSERVABILITY_MAX_EVENTS'));
		$this->assertSame(250, Env::get('PAIR_LOGBAR_SLOW_REQUEST_MS'));
		$this->assertSame(20, Env::get('PAIR_LOGBAR_SLOW_QUERY_MS'));
		$this->assertSame(30, Env::get('PAIR_LOGBAR_QUERY_BUDGET'));
		$this->assertSame(3, Env::get('PAIR_LOGBAR_DUPLICATE_QUERY_BUDGET'));
		$this->assertSame(500, Env::get('PAIR_LOGBAR_MAX_EVENTS'));
		$this->assertTrue(Env::get('PAIR_LOGBAR_SHOW_SQL_VALUES'));
		$this->assertSame('', Env::get('SENTRY_DSN'));
		$this->assertSame('', Env::get('SENTRY_ENVIRONMENT'));
		$this->assertSame('', Env::get('SENTRY_RELEASE'));
		$this->assertSame(1.0, Env::get('SENTRY_TRACES_SAMPLE_RATE'));
		$this->assertSame(1.0, Env::get('SENTRY_ERROR_SAMPLE_RATE'));
		$this->assertSame(10, Env::get('SENTRY_TIMEOUT'));
		$this->assertSame(3, Env::get('SENTRY_CONNECT_TIMEOUT'));
		$this->assertSame('', Env::get('OTEL_EXPORTER_OTLP_TRACES_ENDPOINT'));
		$this->assertSame('', Env::get('OTEL_EXPORTER_OTLP_HEADERS'));
		$this->assertSame('', Env::get('OTEL_SERVICE_NAME'));
		$this->assertSame('', Env::get('OTEL_SERVICE_VERSION'));
		$this->assertSame(10, Env::get('OTEL_TIMEOUT'));
		$this->assertSame(3, Env::get('OTEL_CONNECT_TIMEOUT'));
		$this->assertSame('', Env::get('STRIPE_SECRET_KEY'));
		$this->assertSame('', Env::get('STRIPE_WEBHOOK_SECRET'));
		$this->assertSame('', Env::get('STRIPE_API_VERSION'));
		$this->assertSame('', Env::get('OPENAI_API_KEY'));
		$this->assertSame('https://api.openai.com/v1', Env::get('OPENAI_API_BASE_URL'));
		$this->assertSame('gpt-5.4-mini', Env::get('OPENAI_RESPONSES_MODEL'));
		$this->assertSame('text-embedding-3-small', Env::get('OPENAI_EMBEDDINGS_MODEL'));
		$this->assertSame('gpt-realtime-2.1', Env::get('OPENAI_REALTIME_MODEL'));
		$this->assertSame(30, Env::get('OPENAI_TIMEOUT'));
		$this->assertSame(5, Env::get('OPENAI_CONNECT_TIMEOUT'));
		$this->assertFalse(Env::get('OPENAI_STORE_RESPONSES'));
		$this->assertSame('', Env::get('GEMINI_API_KEY'));
		$this->assertSame('https://generativelanguage.googleapis.com/v1beta', Env::get('GEMINI_API_BASE_URL'));
		$this->assertSame('gemini-2.5-flash', Env::get('GEMINI_GENERATION_MODEL'));
		$this->assertSame('gemini-embedding-2', Env::get('GEMINI_EMBEDDINGS_MODEL'));
		$this->assertSame(30, Env::get('GEMINI_TIMEOUT'));
		$this->assertSame(5, Env::get('GEMINI_CONNECT_TIMEOUT'));
		$this->assertSame('', Env::get('CLAUDE_API_KEY'));
		$this->assertSame('https://api.anthropic.com/v1', Env::get('CLAUDE_API_BASE_URL'));
		$this->assertSame('claude-sonnet-4-5', Env::get('CLAUDE_MESSAGES_MODEL'));
		$this->assertSame('2023-06-01', Env::get('CLAUDE_API_VERSION'));
		$this->assertSame(1024, Env::get('CLAUDE_MAX_TOKENS'));
		$this->assertSame(30, Env::get('CLAUDE_TIMEOUT'));
		$this->assertSame(5, Env::get('CLAUDE_CONNECT_TIMEOUT'));
		$this->assertSame('', Env::get('RESEND_API_KEY'));
		$this->assertSame('https://api.resend.com', Env::get('RESEND_API_BASE_URL'));
		$this->assertSame('', Env::get('RESEND_FROM_ADDRESS'));
		$this->assertSame('', Env::get('RESEND_FROM_NAME'));
		$this->assertSame('', Env::get('RESEND_WEBHOOK_SECRET'));
		$this->assertSame(20, Env::get('RESEND_TIMEOUT'));
		$this->assertSame(5, Env::get('RESEND_CONNECT_TIMEOUT'));
		$this->assertSame('', Env::get('CLOUDFLARE_TURNSTILE_SITE_KEY'));
		$this->assertSame('', Env::get('CLOUDFLARE_TURNSTILE_SECRET_KEY'));
		$this->assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', Env::get('CLOUDFLARE_TURNSTILE_VERIFY_URL'));
		$this->assertSame('cf-turnstile-response', Env::get('CLOUDFLARE_TURNSTILE_RESPONSE_FIELD'));
		$this->assertSame(10, Env::get('CLOUDFLARE_TURNSTILE_TIMEOUT'));
		$this->assertSame(3, Env::get('CLOUDFLARE_TURNSTILE_CONNECT_TIMEOUT'));
		$this->assertSame('http://127.0.0.1:7700', Env::get('MEILISEARCH_HOST'));
		$this->assertSame('', Env::get('MEILISEARCH_API_KEY'));
		$this->assertSame('', Env::get('MEILISEARCH_DEFAULT_INDEX'));
		$this->assertSame(10, Env::get('MEILISEARCH_TIMEOUT'));
		$this->assertSame(3, Env::get('MEILISEARCH_CONNECT_TIMEOUT'));
		$this->assertSame(20, Env::get('MEILISEARCH_SEARCH_LIMIT'));
		$this->assertSame('', Env::get('SUPABASE_URL'));
		$this->assertSame('', Env::get('SUPABASE_ANON_KEY'));
		$this->assertSame('', Env::get('SUPABASE_SERVICE_ROLE_KEY'));
		$this->assertSame(20, Env::get('SUPABASE_TIMEOUT'));
		$this->assertSame(5, Env::get('SUPABASE_CONNECT_TIMEOUT'));
		$this->assertSame(6379, Env::get('REDIS_PORT'));

	}

	/**
	 * Verify scalar values are cast correctly while quoted values remain strings.
	 */
	public function testLoadCastsUnquotedValuesAndPreservesQuotedStrings(): void {

		$this->writeEnvFile(implode("\n", [
			'APP_NAME="Pair Test Application"',
			'APP_DEBUG=true',
			'REDIS_PORT=6380',
			'CUSTOM_FLOAT=1.5',
			'CUSTOM_STRING="001"',
		]));

		Env::load();

		$this->assertSame('Pair Test Application', Env::get('APP_NAME'));
		$this->assertTrue(Env::get('APP_DEBUG'));
		$this->assertSame(6380, Env::get('REDIS_PORT'));
		$this->assertSame(1.5, Env::get('CUSTOM_FLOAT'));
		$this->assertSame('001', Env::get('CUSTOM_STRING'));

	}

	/** Preserve the original value syntax for credentials, flags and empty settings. */
	public function testAssignmentSyntax(): void {

		$this->writeEnvFile(implode("\n", [
			'  # APP_DEBUG = true',
			'APP_DEBUG = fAlSe ',
			'PAIR_API_RATE_LIMIT_ENABLED = TRUE',
			"FLAG = 'true'",
			'EMPTY = ',
			'VALUE = a=b=c',
			'QUOTED = " a=b "',
			'INCOMPLETE = "',
			'EXPONENT = 2e3',
			'   # SKIP = 1',
			'UNSET',
		]));
		Env::load();

		$this->assertFalse(Env::get('APP_DEBUG'));
		$this->assertTrue(Env::get('PAIR_API_RATE_LIMIT_ENABLED'));
		$this->assertSame('true', Env::get('FLAG'));
		$this->assertSame('', Env::get('EMPTY'));
		$this->assertSame('a=b=c', Env::get('VALUE'));
		$this->assertSame(' a=b ', Env::get('QUOTED'));
		$this->assertSame('"', Env::get('INCOMPLETE'));
		$this->assertSame(2000, Env::get('EXPONENT'));
		$this->assertNull(Env::get('# SKIP'));
		$this->assertNull(Env::get('UNSET'));

	}

	/**
	 * Verify repeated loads reuse cached values until a forced reload is requested.
	 */
	public function testLoadCachesParsedValuesUntilForced(): void {

		$this->writeEnvFile('APP_NAME=Initial Application');

		Env::load();

		$this->writeEnvFile('APP_NAME=Changed Application');

		Env::load();

		$this->assertSame('Initial Application', Env::get('APP_NAME'));

		Env::load(true);

		$this->assertSame('Changed Application', Env::get('APP_NAME'));

	}

	/**
	 * Verify explicit cache clearing allows the next load to re-read the .env file.
	 */
	public function testClearCacheAllowsReloadAfterEnvFileChanges(): void {

		$this->writeEnvFile('APP_NAME=Cached Application');

		Env::load();

		$this->writeEnvFile('APP_NAME=Reloaded Application');
		Env::clearCache();
		Env::load();

		$this->assertSame('Reloaded Application', Env::get('APP_NAME'));

	}

}
