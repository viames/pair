<?php

declare(strict_types=1);

namespace Pair\Core;

/**
 * Conventional adapter keys used by Pair core and optional extension packages.
 */
final class AdapterKeys {

	/**
	 * Cache adapter key.
	 */
	public const CACHE = 'cache';

	/**
	 * Mail delivery adapter key.
	 */
	public const MAILER = 'mailer';

	/**
	 * Observability adapter key.
	 */
	public const OBSERVABILITY = 'observability';

	/**
	 * Payment gateway adapter key.
	 */
	public const PAYMENTS = 'payments';

	/**
	 * Notification delivery adapter key.
	 */
	public const NOTIFICATIONS = 'notifications';

	/**
	 * AI client adapter key.
	 */
	public const AI = 'ai';

	/** Text embedding adapter, independent of the text generator. */
	public const EMBEDDINGS = 'ai.embeddings';

	/** File storage adapter for object uploads. */
	public const STORAGE = 'storage';

	/**
	 * UI renderer adapter key.
	 */
	public const UI = 'ui';

	/**
	 * Static constants only.
	 */
	private function __construct() {}

}
