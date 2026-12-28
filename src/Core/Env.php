<?php

namespace Pair\Core;

/**
 * Manages environment variables from .env file and default values.
 */
class Env {

	/**
	 * Env file path.
	 */
	const FILE = APPLICATION_PATH . '/.env';

	/**
	 * Default values for environment variables.
	 */
	const DEFAULTS = [
		'APP_NAME' => 'Pair Application',
		'APP_VERSION' => '1.0',
		'APP_ENV' => 'production',
		'APP_DEBUG' => false,
		'DB_UTF8' => true,
		'OAUTH2_TOKEN_LIFETIME' => 3600,
		'PAIR_SINGLE_SESSION' => true,
		'PAIR_SESSION_CLEANUP_INTERVAL' => 60,
		'PAIR_AUDIT_ALL' => true,
		'PAIR_AUTH_BY_EMAIL' => true,
		'PAIR_PASSWORD_HASH_ALGORITHM' => 'auto',
		'PAIR_PASSWORD_REHASH_ON_LOGIN' => true,
		'PAIR_AUTH_RATE_LIMIT_ENABLED' => true,
		'PAIR_AUTH_RATE_LIMIT_MAX_ATTEMPTS' => 10,
		'PAIR_AUTH_RATE_LIMIT_DECAY_SECONDS' => 900,
		'PAIR_API_RATE_LIMIT_ENABLED' => true,
		'PAIR_API_RATE_LIMIT_MAX_ATTEMPTS' => 60,
		'PAIR_API_RATE_LIMIT_DECAY_SECONDS' => 60,
		'PAIR_API_RATE_LIMIT_REDIS_PREFIX' => 'pair:rate_limit:',
		'PAIR_MOBILE_ACCESS_TOKEN_LIFETIME' => 900,
		'PAIR_MOBILE_REFRESH_TOKEN_LIFETIME' => 2592000,
		'PAIR_TRUSTED_PROXIES' => '',
		'PAIR_SOCIAL_AUTH_PROVIDERS' => '',
		'PAIR_SOCIAL_AUTH_TIMEOUT' => 15,
		'PAIR_SOCIAL_AUTH_CONNECT_TIMEOUT' => 5,
		'GOOGLE_MAPS_TIMEOUT' => 15,
		'GOOGLE_MAPS_CONNECT_TIMEOUT' => 5,
		'WHATSAPP_CLOUD_API_VERSION' => 'v23.0',
		'WHATSAPP_CLOUD_API_BASE_URL' => 'https://graph.facebook.com',
		'WHATSAPP_CLOUD_TIMEOUT' => 20,
		'WHATSAPP_CLOUD_CONNECT_TIMEOUT' => 5,
		'REDIS_HOST' => '',
		'REDIS_PORT' => 6379,
		'REDIS_PASSWORD' => '',
		'REDIS_DB' => 0,
		'REDIS_TIMEOUT' => 1,
		'PAIR_CACHE_DRIVER' => 'file',
		'PAIR_SCHEMA_CACHE_VERSION' => '',
		'PAIR_CACHE_PATH' => '',
		'PAIR_CACHE_PREFIX' => 'pair',
		'PAIR_CACHE_REDIS_PREFIX' => 'pair:cache:',
		'PAIR_ORIGIN_GZIP' => 'auto',
		'PAIR_OBSERVABILITY_ENABLED' => false,
		'PAIR_OBSERVABILITY_DEBUG_HEADERS' => true,
		'PAIR_OBSERVABILITY_TRACE_SAMPLE_RATE' => 1.0,
		'PAIR_OBSERVABILITY_ERROR_SAMPLE_RATE' => 1.0,
		'PAIR_OBSERVABILITY_MAX_SPANS' => 100,
		'PAIR_OBSERVABILITY_MAX_EVENTS' => 50,
		'PAIR_LOGBAR_SLOW_REQUEST_MS' => 250,
		'PAIR_LOGBAR_SLOW_QUERY_MS' => 20,
		'PAIR_LOGBAR_QUERY_BUDGET' => 30,
		'PAIR_LOGBAR_DUPLICATE_QUERY_BUDGET' => 3,
		'PAIR_LOGBAR_MAX_EVENTS' => 500,
		'PAIR_LOGBAR_SHOW_SQL_VALUES' => true,
		'PAIR_LOGBAR_CSS_PATH' => '',
		'PAIR_LOGBAR_JS_PATH' => '',
		'SENTRY_DSN' => '',
		'SENTRY_ENVIRONMENT' => '',
		'SENTRY_RELEASE' => '',
		'SENTRY_TRACES_SAMPLE_RATE' => 1.0,
		'SENTRY_ERROR_SAMPLE_RATE' => 1.0,
		'SENTRY_TIMEOUT' => 10,
		'SENTRY_CONNECT_TIMEOUT' => 3,
		'OTEL_EXPORTER_OTLP_TRACES_ENDPOINT' => '',
		'OTEL_EXPORTER_OTLP_HEADERS' => '',
		'OTEL_SERVICE_NAME' => '',
		'OTEL_SERVICE_VERSION' => '',
		'OTEL_TIMEOUT' => 10,
		'OTEL_CONNECT_TIMEOUT' => 3,
		'STRIPE_SECRET_KEY' => '',
		'STRIPE_WEBHOOK_SECRET' => '',
		'STRIPE_API_VERSION' => '',
		'OPENAI_API_KEY' => '',
		'OPENAI_API_BASE_URL' => 'https://api.openai.com/v1',
		'OPENAI_RESPONSES_MODEL' => 'gpt-5.4-mini',
		'OPENAI_EMBEDDINGS_MODEL' => 'text-embedding-3-small',
		'OPENAI_REALTIME_MODEL' => 'gpt-realtime-2.1',
		'OPENAI_TIMEOUT' => 30,
		'OPENAI_CONNECT_TIMEOUT' => 5,
		'OPENAI_STORE_RESPONSES' => false,
		'GEMINI_API_KEY' => '',
		'GEMINI_API_BASE_URL' => 'https://generativelanguage.googleapis.com/v1beta',
		'GEMINI_GENERATION_MODEL' => 'gemini-2.5-flash',
		'GEMINI_EMBEDDINGS_MODEL' => 'gemini-embedding-2',
		'GEMINI_TIMEOUT' => 30,
		'GEMINI_CONNECT_TIMEOUT' => 5,
		'CLAUDE_API_KEY' => '',
		'CLAUDE_API_BASE_URL' => 'https://api.anthropic.com/v1',
		'CLAUDE_MESSAGES_MODEL' => 'claude-sonnet-4-5',
		'CLAUDE_API_VERSION' => '2023-06-01',
		'CLAUDE_MAX_TOKENS' => 1024,
		'CLAUDE_TIMEOUT' => 30,
		'CLAUDE_CONNECT_TIMEOUT' => 5,
		'RESEND_API_KEY' => '',
		'RESEND_API_BASE_URL' => 'https://api.resend.com',
		'RESEND_FROM_ADDRESS' => '',
		'RESEND_FROM_NAME' => '',
		'RESEND_WEBHOOK_SECRET' => '',
		'RESEND_TIMEOUT' => 20,
		'RESEND_CONNECT_TIMEOUT' => 5,
		'CLOUDFLARE_TURNSTILE_SITE_KEY' => '',
		'CLOUDFLARE_TURNSTILE_SECRET_KEY' => '',
		'CLOUDFLARE_TURNSTILE_VERIFY_URL' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		'CLOUDFLARE_TURNSTILE_RESPONSE_FIELD' => 'cf-turnstile-response',
		'CLOUDFLARE_TURNSTILE_TIMEOUT' => 10,
		'CLOUDFLARE_TURNSTILE_CONNECT_TIMEOUT' => 3,
		'PAIR_HUMAN_CHALLENGE_PROVIDER' => 'auto',
		'GOOGLE_RECAPTCHA_SITE_KEY' => '',
		'GOOGLE_RECAPTCHA_SECRET_KEY' => '',
		'GOOGLE_RECAPTCHA_VERIFY_URL' => 'https://www.google.com/recaptcha/api/siteverify',
		'GOOGLE_RECAPTCHA_RESPONSE_FIELD' => 'g-recaptcha-response',
		'GOOGLE_RECAPTCHA_TIMEOUT' => 10,
		'GOOGLE_RECAPTCHA_CONNECT_TIMEOUT' => 3,
		'MEILISEARCH_HOST' => 'http://127.0.0.1:7700',
		'MEILISEARCH_API_KEY' => '',
		'MEILISEARCH_DEFAULT_INDEX' => '',
		'MEILISEARCH_TIMEOUT' => 10,
		'MEILISEARCH_CONNECT_TIMEOUT' => 3,
		'MEILISEARCH_SEARCH_LIMIT' => 20,
		'SUPABASE_URL' => '',
		'SUPABASE_ANON_KEY' => '',
		'SUPABASE_SERVICE_ROLE_KEY' => '',
		'SUPABASE_TIMEOUT' => 20,
		'SUPABASE_CONNECT_TIMEOUT' => 5,
		'UTC_DATE' => true
	];

	/**
	 * Tracks whether environment values have already been loaded for this process.
	 */
	private static bool $loaded = false;

	/** @var array<string,scalar>|null Request-local, retained for explicit reloads only. */
	private static ?array $settings = null;

	/**
	 * Accept a complete deployment configuration before the first load. Never derive it from request headers.
	 * @internal Called by Application::fromConfig() after resolving APPLICATION_PATH.
	 * @param array<string,scalar> $settings
	 */
	public static function configure(#[\SensitiveParameter] array $settings): void {

		if (self::$loaded or null !== self::$settings) {
			throw new \LogicException('The application configuration is already loaded.');
		}
		self::$settings = $settings;
		self::load();

	}

	/**
	 * Returns true if the .env file exists.
	 */
	public static function fileExists(): bool {

		return FilesystemMetadata::fileExists(self::FILE);

	}

	/**
	 * Invalidate the current load without switching configuration sources.
	 */
	public static function clearCache(): void {

		self::$loaded = false;
		if (null === self::$settings) {
			FilesystemMetadata::clear(self::FILE);
		}

	}

	/**
	 * Returns the value of the specified key from the environment variables.
	 *
	 * @param	string	$key	The key to search for. Default value or null if not found.
	 */
	public static function get(string $key): mixed {

		return $_ENV[$key] ?? self::DEFAULTS[$key] ?? null;

	}

	/**
	 * Load values from file to the environment variables. String values are trimmed.
	 * Boolean values are converted to PHP true or false. Integer values are converted to PHP
	 * integer. Float values are converted to PHP float.
	 *
	 * @param	bool	$force	When true, clear process-local cache before loading.
	 */
	public static function load(bool $force = false): void {

		if ($force) {
			self::clearCache();
		}

		if (self::$loaded) {
			return;
		}

		// A forced reload must not import a stale .env into a configured application.
		if (null !== self::$settings) {
			$_ENV = self::$settings + $_ENV;
			self::$loaded = true;
			return;
		}

		if (!self::fileExists()) {

			// Load all defaults as fallback.
			foreach (self::DEFAULTS as $key => $value) {
				$_ENV[$key] = $value;
			}

			self::$loaded = true;

			return;

		}

		$lines = \file(self::FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

		foreach ($lines as $line) {

			// Find the first separator once. Values can contain additional equals signs.
			$separator = \strpos($line, '=');
			if (false === $separator) {
				continue;
			}

			$key = \trim(\substr($line, 0, $separator));
			if (\str_starts_with($key, '#')) {
				continue;
			}

			// Explicit quotes always mean a string, including empty and numeric values.
			$value = \trim(\substr($line, $separator + 1));
			$length = \strlen($value);
			if ($length >= 2 and ('"' === $value[0] or "'" === $value[0]) and $value[0] === $value[-1]) {
				$value = \substr($value, 1, -1);
			} else if (4 === $length and 0 === \strcasecmp('true', $value)) {
				$value = true;
			} else if (5 === $length and 0 === \strcasecmp('false', $value)) {
				$value = false;
			} else if (\is_numeric($value)) {
				$value = (int)$value == $value ? (int)$value : (float)$value;
			}

			$_ENV[$key] = $value;

		}

		self::$loaded = true;

	}

}
