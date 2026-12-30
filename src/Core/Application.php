<?php

namespace Pair\Core;

use Pair\Api\ApiErrorResponse;
use Pair\Api\ApiResponse;
use Pair\Api\RateLimiter;
use Pair\Api\Request;
use Pair\Exceptions\AppException;
use Pair\Exceptions\CriticalException;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\LogBar;
use Pair\Helpers\Options;
use Pair\Helpers\Translator;
use Pair\Helpers\Utilities;
use Pair\Html\IziToast;
use Pair\Html\PageAssets;
use Pair\Html\SweetAlert;
use Pair\Html\SweetToast;
use Pair\Html\TemplateRenderer;
use Pair\Html\UiTheme;
use Pair\Html\Widget;
use Pair\Models\ApiToken;
use Pair\Models\Audit;
use Pair\Models\OAuth2Token;
use Pair\Models\Session;
use Pair\Models\Template;
use Pair\Models\User;
use Pair\Http\AuthorizationHeader;
use Pair\Http\OutputCompression;
use Pair\Http\RequestHeaders;
use Pair\Http\ResponseInterface;
use Pair\Web\PageResponse;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/**
 * Singleton application core, globally available for caching, queuing messages
 * and rendering views/templates.
 *
 * @property array $activeRecordCache
 * @property User|null $currentUser
 * @property Session|null $session
 * @property class-string $userClass
 * @property string $pageTitle
 * @property string $pageHeading
 * @property string $pageContent
 * @property string|null $menuLabel
 * @property string|null $menuUrl
 * @property Template|null $template
 * @property bool $headless
 * @property LogBar|null $logBar
 * @property-read string $langCode Current locale representation.
 */
class Application {

	/**
	 * Singleton property.
	 */
	static protected ?self $instance;

	/**
	 * Multi-array cache as list of class-names with list of ActiveRecord’s objects.
	 */
	private array $activeRecordCache = [];

	/**
	 * List of API modules.
	 */
	private array $apiModules = ['api'];

	/** Request shared only during API controller construction. */
	private ?Request $apiRequest = null;

	/**
	 * Runtime adapter registry, created lazily for tests and lightweight bootstraps.
	 */
	private ?AdapterRegistry $adapterRegistry = null;

	/**
	 * List of modules [name => [actions]] that can run with no authentication required.
	 */
	private array $guestModules = ['oauth2' => []];

	/**
	 * Short-lived state variables persisted in browser cookies to survive redirects or a single subsequent request.
	 */
	private array $persistentState = [];

	/**
	 * List of temporary variables.
	 */
	private array $state = [];

	/**
	 * Web page title, in plain text.
	 */
	private string $pageTitle = '';

	/**
	 * The page heading text.
	 */
	private string $pageHeading = '';

	/**
	 * HTML content of web page.
	 */
	private string $pageContent = '';

	/**
	 * The label of the current selected menu item.
	 */
	private ?string $menuLabel = null;

	/**
	 * The url of the current selected menu item.
	 */
	private ?string $menuUrl = null;

	/**
	 * Contains a list of plain text script to add.
	 */
	private array $scriptContent = [];

	/**
	 * Contains all external script files to load.
	 */
	private array $scriptFiles = [];

	/**
	 * Contains all CSS files to load.
	 */
	private array $cssFiles = [];

	/**
	 * Contains Manifest files to load.
	 */
	private array $manifestFiles = [];

	/**
	 * Toast notifications, to be shown on page load.
	 * @var array<IziToast|SweetToast>
	 */
	private array $toasts = [];

	/**
	 * Modal alert to be shown on page load.
	 */
	private ?SweetAlert $modal = null;

	/**
	 * Currently connected user.
	 */
	private ?User $currentUser = null;

	/**
	 * Configured toast driver name.
	 */
	private string $toastDriver = 'izitoast';

	/**
	 * Configured toast position shared by server-side and client-side helpers.
	 * When null, the active driver default is used.
	 */
	private ?string $toastPosition = null;

	/**
	 * Current session object.
	 */
	private ?Session $session = null;

	/**
	 * Contents variables for layouts.
	 */
	private array $vars = [];

	/**
	 * Template’s object.
	 */
	private ?Template $template = null;

	/**
	 * Template-style’s file name (without extension).
	 */
	private string $style = 'default';

	/**
	 * Contains the page scripts to be loaded at the end of the page.
	 */
	protected string $pageScripts = '';

	/**
	 * Contains the LogBar rendered output for the current request, or null if LogBar is disabled.
	 */
	protected ?LogBar $logBar = null;

	/**
	 * Tracks whether the current explicit response still needs template wrapping.
	 */
	private bool $shouldWrapResponseInTemplate = true;

	/**
	 * Class for application user object.
	 */
	private string $userClass = 'Pair\Models\User';

	/**
	 * Headless mode flag to avoid any output.
	 */
	private bool $headless = false;

	/**
	 * List of reserved cookie names and related allowed classes.
	 */
	const RESERVED_COOKIE_NAMES = [
		'Modal' => 'Pair\Html\SweetAlert',
		'ToastNotifications' => [
			'Pair\Html\IziToast',
			'Pair\Html\SweetToast'
		]
	];

	/** Supply the dispatch request or an independent request outside dispatch. */
	public function apiRequest(): Request {

		return $this->apiRequest ?? new Request();

	}

	/**
	 * Start the built-in application from trusted, typed deployment settings instead of a file.
	 * @param array<array-key,mixed> $settings
	 */
	public static function fromConfig(#[\SensitiveParameter] array $settings): self {

		if (self::class !== static::class or isset(self::$instance) or \defined('APPLICATION_PATH')) {
			throw new \LogicException('Supply configuration once, before application startup.');
		}

		if (empty($settings['APP_ENV']) or !\is_string($settings['APP_ENV'])) {
			throw new \InvalidArgumentException('A deployment configuration requires APP_ENV.');
		}

		// Validate the whole map before changing any setting. In particular, "false" is truthy in PHP.
		foreach ($settings as $key => $value) {
			if (!\is_string($key) or '' === $key or !\is_scalar($value)
				or (\in_array($key, ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'], true) and !\is_string($value))
				or (\is_bool(Env::DEFAULTS[$key] ?? null) and !\is_bool($value))) {
				throw new \InvalidArgumentException('Invalid configuration key or value type.');
			}
		}

		return self::$instance = new self($settings);

	}

	/**
	 * Use the same bootstrap and security headers for both configuration sources.
	 * @param array<string,scalar>|null $settings
	 */
	private function __construct(#[\SensitiveParameter] ?array $settings = null) {

		// override error settings on server
		ini_set('error_reporting',	E_ALL);
		ini_set('display_errors',	true);

		// prevent loop error for recursive __construct
		if (defined('APPLICATION_PATH')) {
			return;
		}

		// Resolve the application root from its Composer installation in a single pass.
		define('APPLICATION_PATH', \dirname(__DIR__, 5));

		if (null !== $settings) {
			Env::configure($settings);
		} else {
			// Only the file-based bootstrap can enter the installer.
			if (!Env::fileExists() and file_exists(APPLICATION_PATH . '/installer/start.php')) {
				include APPLICATION_PATH . '/installer/start.php';
				die();
			}
			Env::load();
		}

		$this->defineConstants();
		self::sendSecurityHeaders();

		if (null === $settings and !Env::fileExists()) {
			CriticalException::terminate('Configuration file not found, check .env file', ErrorCodes::LOADING_ENV_FILE);
		}

		// custom error handlers
		Logger::registerHandlers();

		// routing initialization
		$router = Router::getInstance();
		$router->parseRoutes();

		// Legacy raw routes own their output and must skip template bootstrapping.
		if ($router->raw) {
			$this->headless();
		}

		// Leave unopened connections lazy. Database initializes the charset on first use.
		if (Env::get('DB_UTF8') and class_exists(Database::class, false) and Database::getInstance()->isConnected()) {
			Database::getInstance()->setUtf8unicode();
		}

		// raw calls will jump templates inclusion, so turn-out output buffer
		if (!$this->headless) {

			// default page title, maybe overwritten
			$this->pageTitle(Env::get('APP_NAME'));

			// Origin compression starts only when Pair can negotiate it without a CDN already owning compression.
			if (self::shouldUseGzipOutputBuffer()) {
				ob_start('ob_gzhandler');
			} else {
				ob_start();
			}

			// Avoid building cookie names when no persistent notifications can exist.
			if (!empty($_COOKIE)) {
				$this->retrievePersistentNotifications();
			}

			return;

		}

	}

	/**
	 * Magic getter.
	 *
	 * First tries to return a variable assigned to the template. If not found, falls
	 * back to selected Application properties. Returns null if the requested name does
	 * not match any of them.
	 *
	 * @param	string	$name	Requested property name.
	 * @return	mixed	The resolved value or null if not found.
	 */
	public function __get(string $name): mixed {

		switch ($name) {

			// useful in html tag to set language code
			case 'langCode':

				$translator = Translator::getInstance();
				$value = $translator->getCurrentLocale()->getRepresentation();
				break;

			default:

				$allowedProperties = [
					'activeRecordCache',
					'currentUser',
					'session',
					'userClass',
					'pageTitle',
					'pageHeading',
					'pageContent',
					'menuLabel',
					'menuUrl',
					'template',
					'messages',
					'headless',
					'logBar'
				];

				// search into variable assigned to the template as first
				if (array_key_exists($name, $this->vars)) {

					$value = $this->vars[$name];

				// then search in properties
				} else if (property_exists($this, $name) and in_array($name, $allowedProperties)) {

					$value = $this->$name;

				// then return null
				} else {

					$logger = Logger::getInstance();
					$context = [
						'name' => $name,
						'class' => get_called_class()
					];
					$logger->error('Property “{name}” doesn’t exist for this object of class {class}', $context);
					$value = null;

				}
				break;

		}

		return $value;

	}

	/**
	 * Magic method to set an object property value.
	 *
	 * @param	string	$name	Property’s name.
	 * @param	mixed	$value	Property’s value.
	 */
	public function __set(string $name, mixed $value): void {

		if (property_exists($this, $name)) {

			// object properties
			$this->$name = $value;

		} else {

			// layout’s variables
			$this->vars[$name] = $value;

		}

	}

	/**
	 * Add script content that will be loaded at the end of the page.
	 *
	 * @param	string	$script	Javascript content.
	 */
	public function addScript(string $script): void {

		$this->scriptContent[] = $script;

	}

	/**
	 * Defines core global constants derived from the current environment. This includes:
	 * - PAIR_FOLDER: Pair framework folder path relative to APPLICATION_PATH
	 * - TEMP_PATH:   path to the temporary folder
	 * - URL_PATH:    base URL path of the application
	 * - BASE_HREF:   absolute base URL, or null when not running under HTTP
	 */
	private function defineConstants(): void {

		// Keep the framework path relative to the application root.
		if (!defined('PAIR_FOLDER')) {
			define('PAIR_FOLDER', \substr(\dirname(__DIR__), \strlen(APPLICATION_PATH) + 1));
		}

		// path to temporary folder
		if (!defined('TEMP_PATH')) {
			define('TEMP_PATH', APPLICATION_PATH . '/temp/');
		}

		// force php server date to UTC
		if (Env::get('UTC_DATE')) {
			ini_set('date.timezone', 'UTC');
			if (!defined('BASE_TIMEZONE')) {
				define('BASE_TIMEZONE', 'UTC');
			}
		} else if (!defined('BASE_TIMEZONE')) {
			define('BASE_TIMEZONE', date_default_timezone_get());
		}

		// base URL is null
		if (static::isCli()) {
			$baseHref = $urlPath = null;
		// define full URL to web page index with trailing slash or null
		} else {
			$protocol = self::isSecureRequest() ? "https://" : "http://";
			$urlPath = substr($_SERVER['SCRIPT_NAME'], 0, -strlen('/public/index.php'));
			$baseHref = isset($_SERVER['HTTP_HOST']) ? $protocol . $_SERVER['HTTP_HOST'] . $urlPath . '/' : null;
		}

		if (!defined('URL_PATH')) {
			define('URL_PATH', $urlPath);
		}

		if (!defined('BASE_HREF')) {
			define('BASE_HREF', $baseHref);
		}

	}

	/**
	 * Check the temporary folder and, if it does not exist or is inaccessible, create it.
	 */
	public static function fixTemporaryFolder(): bool {

		if (!file_exists(TEMP_PATH) or !is_dir(TEMP_PATH) or !is_writable(TEMP_PATH)) {

			// remove any file named as wanted temporary folder
			if (file_exists(TEMP_PATH) and !unlink(TEMP_PATH)) {
				trigger_error('File ' . TEMP_PATH . ' exists and can’t be removed');
				return false;
			}

			// create the folder
			$old = umask(0);
			if (!mkdir(TEMP_PATH, 0777, true)) {
				trigger_error('Directory creation on ' . TEMP_PATH . ' failed');
				return false;
			}
			umask($old);

			// sets full permissions
			if (!chmod(TEMP_PATH, 0777)) {
				trigger_error('Set permissions on directory ' . TEMP_PATH . ' failed');
				return false;
			}

		}

		return true;

	}

	/**
	 * Return an ActiveRecord object cached or null if not found.
	 *
	 * @param	string	$class	Name of the ActiveObject class.
	 * @param	int|string	$id	Unique identifier of the class.
	 */
	final public function getActiveRecordCache(string $class, int|string $id): ?ActiveRecord {

		return (isset($this->activeRecordCache[$class][$id])
			? $this->activeRecordCache[$class][$id]
			: null);

	}

	/**
	 * Returns the plain-text messages of the current modal and all queued toasts. This
	 * is useful for logging, debugging or tests that need access to the human-readable
	 * notification messages.
	 *
	 * @return string[]
	 */
	final public function getAllNotificationsMessages(): array {

		$messages = [];

		if ($this->modal) {
			$messages[] = $this->modal->getText();
		}

		foreach ($this->toasts as $toast) {
			$messages[] = $toast->getText();
		}

		return $messages;

	}

	/**
	 * Returns the normalized toast driver name.
	 */
	public function getToastDriver(): string {

		return $this->toastDriver;

	}

	/**
	 * Returns the normalized toast position alias or null when the driver default is used.
	 */
	public function getToastPosition(): ?string {

		return $this->toastPosition;

	}

	/**
	 * Builds the full cookie name for a given state name using the application prefix.
	 *
	 * @param	string	$stateName	State variable name.
	 * @return	string	Fully qualified cookie name.
	 */
	private function getCookieName(string $stateName): string {

		return static::getCookiePrefix() . ucfirst($stateName);

	}

	/**
	 * Returns true when the current HTTP request is effectively served over HTTPS.
	 *
	 * Supports common reverse-proxy headers so secure cookies and generated URLs
	 * stay coherent even when TLS is terminated upstream.
	 */
	private static function isSecureRequest(): bool {

		return !static::isCli() && RequestHeaders::isSecure($_SERVER ?? []);

	}

	/**
	 * Return a list of common parameters for cookies with custom expiration time.
	 */
	public static function getCookieParams(int $expires): array {

		return [
			'expires' => $expires,
			'path' => '/',
			'samesite' => 'Lax',
			'secure' => self::isSecureRequest(),
			'httponly' => true
		];

	}

	/**
	 * Return security headers that are safe for legacy Pair applications.
	 *
	 * The policy intentionally avoids script-src because existing applications can still
	 * rely on inline scripts and legacy third-party assets.
	 *
	 * @return array<string,string>
	 */
	private static function securityHeaders(): array {

		return [
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options' => 'SAMEORIGIN',
			'Referrer-Policy' => 'strict-origin-when-cross-origin',
			'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; object-src 'none'",
			'Permissions-Policy' => 'geolocation=(), camera=()',
		];

	}

	/**
	 * Send baseline browser hardening headers before application output starts.
	 */
	private static function sendSecurityHeaders(): void {

		if (static::isCli() or headers_sent()) {
			return;
		}

		foreach (self::securityHeaders() as $name => $value) {
			header($name . ': ' . $value, true);
		}

	}

	/**
	 * Return a safe same-origin redirect URL or null when the value is external.
	 */
	public static function sanitizeInternalRedirectUrl(?string $url): ?string {

		$url = trim((string)$url);

		if ('' === $url) {
			return null;
		}

		if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
			return null;
		}

		if (str_contains($url, '\\') or str_starts_with($url, '//')) {
			return null;
		}

		if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:/', $url)) {
			return null;
		}

		return $url;

	}

	/**
	 * Configure the native PHP session cookie before a session is started.
	 */
	public static function configureNativeSessionCookie(): void {

		if (PHP_SESSION_NONE !== session_status() or headers_sent()) {
			return;
		}

		$sessionName = static::getSessionCookieName();

		if (session_name() !== $sessionName) {
			session_name($sessionName);
		}

		$params = static::getSessionCookieParams(0);

		// session_set_cookie_params expects lifetime, while setcookie expects expires.
		session_set_cookie_params([
			'lifetime' => 0,
			'path' => $params['path'],
			'secure' => $params['secure'],
			'httponly' => $params['httponly'],
			'samesite' => $params['samesite']
		]);

	}

	/**
	 * Return the app-specific native PHP session cookie name.
	 */
	public static function getSessionCookieName(): string {

		$prefix = preg_replace('/[^A-Za-z0-9]/', '', static::getCookiePrefix());

		if (!$prefix) {
			$prefix = 'Pair';
		}

		if (ctype_digit($prefix[0])) {
			$prefix = 'Pair' . $prefix;
		}

		return $prefix . 'Session';

	}

	/**
	 * Return cookie parameters used by the native PHP session cookie.
	 */
	public static function getSessionCookieParams(int $expires): array {

		return [
			'expires' => $expires,
			'path' => self::getSessionCookiePath(),
			'samesite' => 'Lax',
			'secure' => self::isSecureRequest(),
			'httponly' => true
		];

	}

	/**
	 * Return the request path that should receive the native session cookie.
	 */
	private static function getSessionCookiePath(): string {

		$path = defined('URL_PATH') ? (string)URL_PATH : '';
		$path = '/' . trim($path, '/');

		return '/' === $path ? '/' : $path;

	}

	/**
	 * Returns true when a persistent state is expected to be mutated directly by the UI.
	 *
	 * Filter selects rely on client-side cookie updates when the user changes or clears
	 * the control, so their cookies must stay readable and writable from JavaScript.
	 */
	private static function isClientMutablePersistentState(string $stateName): bool {

		return str_ends_with($stateName, 'Filter');

	}

	/**
	 * Returns cookie parameters for a specific persistent state.
	 *
	 * UI-managed filters intentionally use non-HttpOnly cookies so shared Select2 helpers
	 * can clear or replace them without requiring a dedicated controller round-trip.
	 */
	private function getPersistentStateCookieParams(string $stateName, int $expires): array {

		$params = self::getCookieParams($expires);

		if (self::isClientMutablePersistentState($stateName)) {
			$params['httponly'] = false;
			$params['samesite'] = 'Strict';
		}

		return $params;

	}

	/**
	 * Return a cookie prefix based on product name, like ProductName.
	 */
	public static function getCookiePrefix(): string {

		return str_replace(' ', '', ucwords(str_replace('_', ' ', Env::get('APP_NAME'))));

	}

	/**
	 * Return 'development', 'staging' or 'production' (default).
	 */
	public static function getEnvironment(): string {

		if (in_array(Env::get('APP_ENV'), ['development','staging'])) {
			return Env::get('APP_ENV');
		}

		return 'production';

	}

	/**
	 * Returns true when the HTTP response can safely use `ob_gzhandler`.
	 */
	private static function shouldUseGzipOutputBuffer(): bool {

		if (static::isCli() || headers_sent()) {
			return false;
		}

		if (empty($_SERVER['HTTP_ACCEPT_ENCODING']) || !extension_loaded('zlib') || self::isZlibOutputCompressionEnabled()) {
			return false;
		}

		if (!self::acceptsGzipEncoding()) {
			return false;
		}

		$mode = self::originGzipMode();

		if ('off' === $mode) {
			return false;
		}

		return 'on' === $mode || !self::isEdgeCompressedRequest();

	}

	/**
	 * Checks whether the client accepts gzip while honoring exact tokens, wildcards and HTTP quality values.
	 */
	private static function acceptsGzipEncoding(?string $acceptEncoding = null): bool {

		return OutputCompression::acceptsGzip($acceptEncoding ?? (string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''));

	}

	/**
	 * Returns the configured origin gzip mode for Pair.
	 */
	private static function originGzipMode(): string {

		return OutputCompression::mode(Env::get('PAIR_ORIGIN_GZIP'));

	}

	/**
	 * Detects requests that are already candidates for compression at the CDN edge in front of the origin.
	 */
	private static function isEdgeCompressedRequest(): bool {

		return OutputCompression::atEdge($_SERVER ?? []);

	}

	/**
	 * Checks whether PHP already manages output compression through zlib configuration.
	 */
	private static function isZlibOutputCompressionEnabled(): bool {

		$value = strtolower(trim((string)ini_get('zlib.output_compression')));

		return '' !== $value && !in_array($value, ['0', 'off', 'false', 'no'], true);

	}

	/**
	 * Create singleton Application object and return it.
	 */
	public static function getInstance(): Application {

		// Resolve the application class only on the first request for the singleton.
		if (!isset(static::$instance)) {
			$class = static::class;
			static::$instance = new $class();
		}
		return static::$instance;

	}

	/**
	 * Returns javascript code for displaying a modal alert.
	 */
	private function getModalScript(): string {

		return $this->modal ? $this->modal->render() : '';

	}

	/**
	 * Retrieves a persistent state value from cookies. The cookie name is derived
	 * from the given state name and the application cookie prefix. Values are
	 * unserialized with a whitelist of allowed classes for security. Invalid or
	 * tampered cookie values are discarded and removed.
	 *
	 * @param	string	$stateName	Name of the state variable.
	 * @return	mixed	The stored value, or null if not found.
	 */
	public function getPersistentState(string $stateName): mixed {

		// get the full prefixed key
		$cookieName = $this->getCookieName($stateName);

		if (array_key_exists($stateName, $this->persistentState)) {

			return $this->persistentState[$stateName];

		} else if (array_key_exists($cookieName, $_COOKIE)) {

			// for security reasons, unserialize only allowed classes
			$allowedClasses = [];

			if (array_key_exists($stateName, static::RESERVED_COOKIE_NAMES)) {
				$allowed = static::RESERVED_COOKIE_NAMES[$stateName];
				$allowedClasses = is_array($allowed) ? $allowed : [$allowed];
			}

			// Preserve serialized false while discarding malformed state on supported PHP versions.
			try {
				$value = @unserialize($_COOKIE[$cookieName], ['allowed_classes' => $allowedClasses]);
				if (false !== $value or 'b:0;' === $_COOKIE[$cookieName]) {
					return $value;
				}
			} catch (\Throwable $e) {
				// A permitted class may throw during restoration.
			}

			$this->unsetPersistentState($stateName);

		}

		return null;

	}

	/**
	 * Returns the requested session state variable.
	 *
	 * @param	string	$name	State name.
	 */
	final public function getState(string $name): mixed {

		if (array_key_exists($name, $this->state)) {
			return $this->state[$name];
		} else {
			return null;
		}

	}

	/**
	 * If current selected template is not valid, replace it with the default one.
	 */
	private function getTemplate(): Template {

		if (!$this->template or !$this->template->areKeysPopulated()) {
			$this->template = Template::getDefault();
		}

		if (!$this->template) {
			throw new CriticalException(Translator::do('NO_VALID_TEMPLATE'), ErrorCodes::NO_VALID_TEMPLATE);
		}

		return $this->template;

	}

	/**
	 * Return the session time zone, the application default, or UTC before full bootstrap.
	 *
	 * @return	\DateTimeZone	The time zone object.
	 */
	public static final function getTimeZone(): \DateTimeZone {

		$app = Application::getInstance();

		if ($app->session and $app->session->timezoneName) {
			// assert valid timezone name
			try {
				return new \DateTimeZone((string)$app->session->timezoneName);
			} catch (\Exception $e) {
				// fall back to BASE_TIMEZONE
			}
		}

		return new \DateTimeZone(defined('BASE_TIMEZONE') ? BASE_TIMEZONE : 'UTC');

	}

	/**
	 * Returns javascript code for displaying toast notifications.
	 */
	private function getToastsScript(): string {

		$script = '';

		foreach ($this->toasts as $toast) {
			$script .= $toast->render();
		}

		return $script;

	}

	/**
	 * Returns true when the provided value is a supported toast notification object.
	 */
	private function isToastNotification(mixed $notification): bool {

		return is_a($notification, IziToast::class) or is_a($notification, SweetToast::class);

	}

	/**
	 * Returns layout variables assigned to the template.
	 */
	public function getVars(): array {

		return $this->vars;

	}

	/**
	 * Add the name of a module to the list of guest modules, for which authorization is not required.
	 * The optional allowedActions array can contain the list of actions that are allowed without
	 * authentication, otherwise all actions are allowed.
	 *
	 * @param	string	$moduleName	Module or modules name.
	 * @param	array	$allowedActions	Optional list of allowed actions.
	 */
	public function guestModule(string $moduleName, array $allowedActions = []): void {

		$this->guestModules[$moduleName] = $allowedActions;

	}

	/**
	 * Handle API login, logout and custom requests.
	 *
	 * @param	string	$name	Configured API module selected by the router.
	 */
	private function handleApiRequest(string $name): void {

		$router = Router::getInstance();
		$controllerFile = $this->getModuleControllerFile($name);

		// A configured API route owns the response even when its controller is missing.
		if ('' === \trim($name) or !$controllerFile) {
			$this->sendApiError('NOT_FOUND', ApiResponse::localizedMessage('API_PATH_NOT_FOUND'), 404);
		}

		if (LogBar::isRuntimeAvailable()) {
			$this->logBar = LogBar::getInstance();
			$this->logBar->disable();
		}

		// require controller file
		require $controllerFile;

		$request = new Request();

		// Parse once. A supplied bearer takes precedence over every session identifier.
		$bearerToken = AuthorizationHeader::legacyBearer($request->header('Authorization'));
		$sid = null !== $bearerToken ? null : (\trim((string)(Router::get('sid') ?? '')) ?: $request->sessionIdentifier());

		// Resolve a custom controller class from the module manifest when one is declared.
		$ctlName = $this->getModuleControllerClass($name, $name . 'Controller');

		if (!\class_exists($ctlName)) {
			print ApiResponse::localizedMessage('API_CONTROLLER_CLASS_INCORRECT');
			exit();
		}

		// API controllers always own their response body.
		$this->headless(true);

		// Share the dispatch request during the controller boot hook.
		$this->apiRequest = $request;
		try {
			$apiCtl = new $ctlName();
		} finally {
			$this->apiRequest = null;
		}

		// Use a single route identity for public policy, authentication and dispatch.
		$routeAction = $router->getAction();
		$action = $routeAction ? $routeAction . 'Action' : 'defaultAction';

		// Evaluate the public hook once, with the same precedence as the authentication chain.
		$public = (null === $bearerToken
			and !\in_array($routeAction, ['auth', 'signup'], true)
			and $apiCtl instanceof \Pair\Api\ApiController
			and (('whatsappWebhook' == $routeAction and \method_exists($apiCtl, $action))
				or $apiCtl->allowsUnauthenticatedAction((string)$routeAction, $action)));

		// A bearer is validated independently of the web session store, even with a sid.
		if (null === $bearerToken and (!$public or $sid)) {
			$sessionTime = max(1, (int)Options::get('session_time'));
			Session::cleanIfDue($sessionTime);
		}

		// check for Oauth2 Bearer token via http header
		if (null !== $bearerToken) {

			// Account operations, writes and application-specific hooks retain eager hydration.
			$deferProfile = (self::class === static::class and 'GET' === $request->method()
				and !\in_array($routeAction, ['auth', 'signup'], true));
			// Only the controller can opt an action into the public fields of this exact login snapshot.
			$withProfile = ($deferProfile and $apiCtl instanceof \Pair\Api\ApiController
				and \in_array($routeAction, $apiCtl::BEARER_PROFILE_ACTIONS, true));
			[$apiToken, $user] = ApiToken::resolveBearer($bearerToken, $this->userClass, $deferProfile, $withProfile);

			if ($apiToken) {

				if (!$user or !(bool)$user->enabled or (int)$user->faults > 9) {
					ApiToken::revokeAccess($apiToken);
					OAuth2Token::unauthorized(ApiResponse::localizedMessage('AUTHENTICATION_FAILED'));
				}

				// Defer only the built-in locale policy. Custom user classes keep their hooks.
				if (self::class === static::class and User::class === $this->userClass) {
					$this->currentUser = $user;
					Translator::deferLocale((int)$user->localeId);
				} else {
					$this->setCurrentUser($user);
				}
				$apiCtl->setApiToken($apiToken);

			} else if (!OAuth2Token::isValid($bearerToken)) {
				$this->guardInvalidBearerRateLimit($request);
				OAuth2Token::unauthorized(ApiResponse::localizedMessage('AUTHENTICATION_FAILED'));
			}

			// verify that the bearer token is valid
			$apiCtl->setBearerToken($bearerToken);

		} else if ('auth' == $routeAction) {

			$param = $router->getParam('operation') ?: $router->getParam(0);

			if ('login' == $param or 'register' == $param) {

				// Mobile auth is bearer-based and must not create PHP session cookies.

			} else if ('passkey' == $param and \in_array((string)$router->getParam(1), ['options', 'verify'], true)) {

				// Native passkey login uses an opaque cookie-free challenge flow.

			} else if ('logout' == $param) {

				// destroy the current session
				Session::destroy();

			} else if ('refresh' == $param) {

				// Mobile refresh uses refresh tokens and must not create PHP session cookies.

			} else if (\in_array((string)$param, ['me', 'passkeys'], true)) {

				$this->sendApiError(
					'AUTH_TOKEN_MISSING',
					ApiResponse::localizedMessage('AUTH_TOKEN_MISSING'),
					401
				);

			} else {

				$this->sendApiError('BAD_REQUEST', ApiResponse::localizedMessage('API_PATH_NOT_FOUND'), 400, [
					'path' => $router->getUrl()
				]);

			}

		// signup
		} else if ('signup' == $routeAction) {

			// continue with apiCtl action

		} else if ($public) {

			// Public actions and signed webhooks still run the middleware pipeline.

		// passkey login ceremony can start without sid, challenge is stored in PHP session
		} else if ('passkey' == $routeAction and !$sid) {

			// ensure a session exists for challenge storage
			if (PHP_SESSION_ACTIVE !== session_status()) {
				self::startNativeSession();
			}

		// all the other requests with sid
		} else if ($sid) {

			// get passed session
			$session = new Session($sid);

			// check if sid is valid
			if (!$session->isLoaded()) {
				$this->sendApiError('SESSION_NOT_FOUND', ApiResponse::localizedMessage('SESSION_NOT_FOUND'));
			}

			// reject and remove expired API sessions before extending timeout
			if ($session->isExpired($sessionTime)) {
				Audit::sessionExpired($session);
				$session->delete();
				$this->sendApiError('AUTH_SESSION_EXPIRED', ApiResponse::localizedMessage('AUTH_SESSION_EXPIRED'), 401);
			}

			// if session exists, extend session timeout
			$session->extendTimeout();

			// create User object for API
			$userClass = $this->userClass;
			$user = new $userClass($session->userId);
			$this->setCurrentUser($user);

			// set session and start controller
			$apiCtl->setSession($session);

		// unauthorized request
		} else {

			OAuth2Token::unauthorized(ApiResponse::localizedMessage('API_AUTHENTICATION_FAILED_WITH_APP', (string)Env::get('APP_NAME')));

		}

		try {

			// Only tracing needs the extra callback and attributes. Both paths run the same middleware.
			$response = Observability::isEnabled()
				? Observability::trace('api.controller', fn() => $this->invokeApi($apiCtl, $action), [
					'module' => $name, 'action' => \str_replace('Action', '', $action)
				])
				: $this->invokeApi($apiCtl, $action);

			if ($response instanceof ResponseInterface) {
				$response->send();
				exit();
			}

		} catch (\Throwable $e) {
			// Keep production API errors localized and avoid exposing technical exception text to clients.
			$message = 'production' == self::getEnvironment()
				? ApiResponse::localizedMessage('INTERNAL_SERVER_ERROR')
				: $e->getMessage();

			$this->sendApiError('INTERNAL_SERVER_ERROR', $message, 500);
		}

		exit();

	}

	/** Keep the final action inside the controller's middleware, including custom overrides. */
	private function invokeApi(object $controller, string $action): mixed {

		if ($controller instanceof \Pair\Api\ApiController) {
			return $controller->runMiddleware(fn() => $controller->$action());
		}
		return $controller->$action();

	}

	/**
	 * Return a module controller file path when it exists.
	 *
	 * @param	string	$module	Module name.
	 */
	private function getModuleControllerFile(string $module): ?string {

		return ModuleControllerResolver::file($module);

	}

	/**
	 * Return the controller class declared by a module manifest or the conventional fallback.
	 *
	 * @param	string	$module			Module name.
	 * @param	string	$defaultClass	Conventional controller class.
	 */
	private function getModuleControllerClass(string $module, string $defaultClass): string {

		return ModuleControllerResolver::className($module, $defaultClass);

	}

	/**
	 * Send a standardized API error response and finish the current API request.
	 *
	 * @param	array<string, mixed>	$extra	Additional payload fields merged into the response body.
	 */
	private function sendApiError(string $errorCode, string $errorMessage, int $httpCode = 400, array $extra = []): void {

		$response = new ApiErrorResponse($errorCode, $errorMessage, $httpCode, $extra);
		$response->send();
		exit();

	}

	/**
	 * Apply API rate limiting to invalid bearer-token attempts before returning 401.
	 */
	private function guardInvalidBearerRateLimit(Request $request): void {

		if (!Env::get('PAIR_API_RATE_LIMIT_ENABLED')) {
			return;
		}

		$maxAttempts = max(1, intval(Env::get('PAIR_API_RATE_LIMIT_MAX_ATTEMPTS') ?? 60));
		$decaySeconds = max(1, intval(Env::get('PAIR_API_RATE_LIMIT_DECAY_SECONDS') ?? 60));
		$limiter = new RateLimiter($maxAttempts, $decaySeconds);

		// Key invalid bearer attempts by client address so random-token floods cannot bypass the limiter.
		$key = 'api:invalid_bearer:' . hash('sha256', $request->ip());
		$result = $limiter->attempt($key);
		$result->applyHeaders();

		if (!$result->allowed) {
			$this->sendApiError('TOO_MANY_REQUESTS', ApiResponse::localizedMessage('TOO_MANY_REQUESTS'), 429, [
				'retryAfter'	=> $result->retryAfter,
				'resetAt'		=> $result->resetAt,
			]);
		}

	}

	/**
	 * Handles unauthenticated access according to the current context. If running headless,
	 * returns a JSON error with HTTP 401. Otherwise, optionally stores the last requested
	 * URL and redirects to the login page, unless the request targets a guest module/action.
	 */
	private function handleUnauthenticated(): void {

		// check RememberMe cookie
		if (User::loginByRememberMe()) {
			return;
		}

		$router = Router::getInstance();

		// sends js message about session expired
		if ($this->headless) {

			$this->sendApiError('AUTH_SESSION_EXPIRED', ApiResponse::localizedMessage('AUTH_SESSION_EXPIRED'), 401);

		}

		// check if the request is for user module/action
		$userRequest = ('user' == $router->module and in_array($router->action, ['login','reset','confirm','passwordReset','sendResetEmail','newPassword','setNewPassword']));

		// check if the request is for guest module/action
		$guestRequest = (in_array($router->module, array_keys($this->guestModules)) and in_array($router->action, $this->guestModules[$router->module]));

		if (!$userRequest and !$guestRequest and $this->requestExpectsDataResponse()) {
			$this->sendUnauthenticatedDataResponse();
		}

		// avoid to return POST requests
		if (isset($_SERVER['REQUEST_METHOD']) and 'POST' !== $_SERVER['REQUEST_METHOD']) {
			$this->setPersistentState('lastRequestedUrl', $router->getUrl());
		}

		// redirect to login page if action is not login or password reset or guest module
		if (!$userRequest and !$guestRequest) {
			$this->redirect('user/login');
		}

	}

	/**
	 * Returns the application login URL exposed to clients that must re-authenticate.
	 */
	private function loginUrl(): string {

		return (defined('BASE_HREF') and BASE_HREF) ? BASE_HREF . 'login' : 'user/login';

	}

	/**
	 * Detects data requests while preserving navigation metadata and legacy HTML preferences.
	 */
	private function requestExpectsDataResponse(): bool {

		return RequestHeaders::expectsData($_SERVER ?? []);

	}

	/**
	 * Sends the standard unauthenticated JSON payload for expired browser sessions.
	 */
	private function sendUnauthenticatedDataResponse(): void {

		header('X-Pair-Auth-Expired: 1', true);
		header('Cache-Control: no-store', true);

		$this->sendApiError('AUTH_SESSION_EXPIRED', ApiResponse::localizedMessage('AUTH_SESSION_EXPIRED'), 401, [
			'loginUrl' => $this->loginUrl(),
			'redirectUrl' => $this->loginUrl()
		]);

	}

	/**
	 * Enable or disable headless mode, avoiding to render any output. Chainable.
	 */
	public function headless(bool $on = true): static {

		$this->headless = $on;
    	return $this;

	}

	/**
	 * Start the native PHP session after applying Pair's cookie settings.
	 */
	private static function startNativeSession(): void {

		if (PHP_SESSION_ACTIVE === session_status()) {
			return;
		}

		static::configureNativeSessionCookie();
		session_start();

	}

	/**
	 * Start the session and set the User class (Pair/Models/User or a custom one that inherites
	 * from Pair/Models/User). Must use only for command-line and web application access.
	 */
	private function initializeSession(): void {

		// get required singleton instances
		$router = Router::getInstance();

		// Start or resume the app-scoped native PHP session.
		self::startNativeSession();

		// get existing previous session through the request-local cache
		$this->session = Session::current();

		// session time length in minutes
		$sessionTime = max(1, (int)Options::get('session_time'));

		// clean all old sessions
		Session::cleanIfDue($sessionTime);

		// can be customized before Application is initialized
		$userClass = $this->userClass;

		// sets an empty user object
		$this->setCurrentUser(new $userClass());

		// handle session not loaded
		if (!$this->session or !$this->session->isLoaded()) {
			$this->handleUnauthenticated();
			$this->initializeLandingPage();
			return;
		}

		// handle expired session
		if ($this->session->isExpired($sessionTime)) {
			Audit::sessionExpired($this->session);
			$this->session->delete();
			$this->handleUnauthenticated();
			$this->initializeLandingPage();
			return;
		}

		// if session exists, extend session timeout
		$this->session->extendTimeout();

		// create User object
		$user = new $userClass($this->session->userId);
		$this->setCurrentUser($user);

		// add log about user session
		$logger = Logger::getInstance();

		// set landing page if not module/action specified
		$this->initializeLandingPage();

		// access control
		if ('user'==$router->module and 'login'==$router->action) {
			$landing = $user->landing();
			$this->redirect($landing->module . '/' . $landing->action);
		}

		// Append the action only when it is actually defined.
		$resource = $router->module . ($router->action ? '/' . $router->action : '');

		// access denied
		if (!$this->currentUser->canAccess((string)$router->module, $router->action)) {

			$this->toastError(Translator::do('ERROR'), Translator::do('YOU_CANNOT_ACCESS_RESOURCE', $resource));
			$this->redirect($this->accessDeniedRedirectUrl($user, $resource, $this->session));

			}

	}

	/**
	 * Resolve LogBar visibility once user and option visibility are known.
	 */
	private function resolveLogBarVisibility(): void {

		LogBar::resolveRequestVisibility();

	}

	/**
	 * Returns the recovery URL for an access denied event without ending an active impersonation.
	 *
	 * When the user's landing page differs from the denied resource, the landing page is used as
	 * the primary fallback. When the landing page matches and the session is impersonated, the
	 * fallback goes to the user profile instead of `user/logout`, which would stop impersonation.
	 */
	public function accessDeniedRedirectUrl(User $user, string $resource, ?Session $session = null): string {

		$landing = $user->landing();
		$landingUrl = is_a($landing, '\stdClass')
			? $this->resourceUrl((string)($landing->module ?? ''), $landing->action ?? null)
			: '';

		if ('' !== $landingUrl and $resource !== $landingUrl) {
			return $landingUrl;
		}

		$activeSession = $session ?? Session::current();

		if ($activeSession?->getFormerUser()) {
			return 'user/profile';
		}

		return 'user/logout';

	}

	/**
	 * Normalizes module and action into a router-style resource URL.
	 */
	private function resourceUrl(string $module, ?string $action = null): string {

		return $module . ($action ? '/' . $action : '');

	}

	/**
	 * If no module/action is specified in the router, set them according to the current user, if any.
	 */
	private function initializeLandingPage(): void {

		$router = Router::getInstance();

		// Anonymous users are represented by an unloaded model and must never trigger ACL-backed landing queries.
		if (!$this->currentUser instanceof User or !$this->currentUser->isLoaded() or $router->module) {
			return;
		}

		$landing = $this->currentUser->landing();
		if ($landing instanceof \stdClass) {
			$router->module = $landing->module;
			$router->action = $landing->action;
		}

	}

	/**
	 * Return true if Pair was invoked by CLI.
	 */
	final public static function isCli(): bool {

		return (php_sapi_name() === 'cli');

	}

	/**
	 * Checks whether a persistent state exists in cookies.
	 *
	 * @param	string	$stateName	Name of the state variable.
	 * @return	bool	True if the value is present, false otherwise.
	 */
	public function issetPersistentState(string $stateName): bool {

		$cookieName = $this->getCookieName($stateName);

		return (array_key_exists($stateName, $this->persistentState) or isset($_COOKIE[$cookieName]));

	}

	/**
	 * Returns true if state has been previously set, null value included.
	 *
	 * @param	string	$name	Name of the state variable.
	 */
	final public function issetState(string $name): bool {

		return (array_key_exists($name, $this->state));

	}

	/**
	 * Useful to collect CSS file list and render tags into page head.
	 *
	 * @param	string	$href	Path to stylesheet, absolute or relative with no trailing slash.
	 */
	public function loadCss(string $href): void {

		if (in_array($href, $this->cssFiles, true)) {
			return;
		}

		$this->cssFiles[] = $href;

	}

	/**
	 * Collect Manifest files and includes into the page head.
	 *
	 * @param	string	$href	Path to manifest file, absolute or relative with no trailing slash.
	 */
	public function loadManifest(string $href): void {

		$this->manifestFiles[] = $href;

	}

	/**
	 * Loads the default Pair PWA scripts into the page.
	 *
	 * @param	string	$assetsPath	Path to the assets folder (default /assets).
	 * @param	bool	$includePairUi	Whether to include PairUI.js.
	 * @param	bool	$includePairPush	Whether to include PairPush.js.
	 * @param	bool	$includePairPasskey	Whether to include PairPasskey.js.
	 */
	public function loadPwaScripts(string $assetsPath = '/assets', bool $includePairUi = false, bool $includePairPush = false, bool $includePairPasskey = false): void {

		$assetsPath = '/' . trim($assetsPath, '/');

		if ('/' == $assetsPath) {
			$assetsPath = '';
		}

		$this->addPairClientMessagesScript();

		if ($includePairUi) {
			$this->loadScript($assetsPath . '/PairUI.js', true);
		}

		$this->loadScript($assetsPath . '/PairPWA.js', true);
		$this->loadScript($assetsPath . '/PairRouter.js', true);
		$this->loadSkeletonAssets($assetsPath);
		$this->loadScript($assetsPath . '/PairDevice.js', true);

		if ($includePairPush) {
			$this->loadScript($assetsPath . '/PairPush.js', true);
		}

		if ($includePairPasskey) {
			$this->loadScript($assetsPath . '/PairPasskey.js', true);
		}

	}

	/**
	 * Registers the Pair skeleton stylesheet and deferred script once for this asset path.
	 */
	public function loadSkeletonAssets(string $assetsPath = '/assets'): void {

		$assetsPath = rtrim($assetsPath, '/');
		$this->loadCss($assetsPath . '/pair-skeleton.css');

		$scriptUrl = $assetsPath . '/PairSkeleton.js';
		foreach ($this->scriptFiles as $script) {
			if ($script->src === $scriptUrl) {
				return;
			}
		}

		$this->loadScript($scriptUrl, true);

	}

	/**
	 * Expose translated client-side Pair helper messages for static asset fallbacks.
	 */
	private function addPairClientMessagesScript(): void {

		$keys = [
			'CAMERA_UNSUPPORTED',
			'GEOLOCATION_UNSUPPORTED',
			'PASSKEY_CREDENTIAL_MISSING',
			'PASSKEY_INVALID_ID',
			'PASSKEY_MISSING_CREDENTIAL_PAYLOAD',
			'PASSKEY_REQUEST_FAILED',
			'PASSKEY_UNSUPPORTED_BROWSER_CONTEXT',
			'PASSKEY_UNSUPPORTED_BUFFER_TYPE',
			'REFRESH_URL_REQUIRED',
			'SERVICE_WORKER_UNSUPPORTED',
			'UNEXPECTED_ERROR',
			'VAPID_PUBLIC_KEY_REQUIRED',
			'VIDEO_ELEMENT_REQUIRED',
			'WEB_BLUETOOTH_UNSUPPORTED',
			'WEB_PUSH_UNSUPPORTED',
		];

		$messages = [];

		foreach ($keys as $key) {
			$messages[$key] = ApiResponse::localizedMessage($key);
		}

		$this->addScript('window.PairMessages = Object.assign(window.PairMessages || {}, ' . json_encode($messages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');');

	}

	/**
	 * Registers an external script file to be loaded, with optional attributes.
	 *
	 * @param	string	$src	Path to script, absolute or relative with no trailing slash.
	 * @param	bool	$defer	Defer attribute (default false).
	 * @param	bool	$async	Async attribute (default false).
	 * @param	array	$attribs	Optional attribute list (type, integrity, crossorigin, charset).
	 */
	public function loadScript(string $src, bool $defer = false, bool $async = false, array $attribs = []): void {

		$this->scriptFiles[] = PageAssets::scriptFile($src, $defer, $async, $attribs);

	}

	/**
	 * Stores toast notifications for retrieval on next web page load.
	 */
	public function makeToastNotificationsPersistent(): void {

		$this->setPersistentState('ToastNotifications', $this->toasts);

	}

	/**
	 * Adds a modal alert to be shown on the next page load. Chainable.
	 */
	public function modal(string $title, string $text, ?string $icon = null): SweetAlert {

		$this->modal = new SweetAlert($title, $text, $icon);

		return $this->modal;

	}

	/**
	 * Sets the label of the current selected menu item.
	 */
	public function menuUrl(string $url): void {

		$this->menuUrl = $url;

	}

	/**
	 * Sets the label of the current selected menu item.
	 */
	public function pageHeading(string $heading): void {

		$this->pageHeading = $heading;

	}

	/**
	 * Sets the web page title (displayed in the browser tab).
	 *
	 * @param	string	$title	Title text.
	 */
	public function pageTitle(string $title): void {

		$this->pageTitle = $title;

	}

	/**
	 * Return the runtime adapter registry.
	 */
	public function adapters(): AdapterRegistry {

		if (!$this->adapterRegistry) {
			$this->adapterRegistry = new AdapterRegistry();
		}

		return $this->adapterRegistry;

	}

	/**
	 * Return one registered adapter from the runtime registry.
	 *
	 * @param	string		$name			Capability name.
	 * @param	string|null	$expectedType	Optional class or interface the adapter must implement.
	 */
	public function adapter(string $name, ?string $expectedType = null): ?object {

		return $this->adapters()->get($name, $expectedType);

	}

	/**
	 * Return whether an adapter has been registered for a capability.
	 */
	public function hasAdapter(string $name): bool {

		return $this->adapters()->has($name);

	}

	/**
	 * Register a runtime extension explicitly.
	 */
	public function registerRuntimeExtension(RuntimeExtensionInterface $extension): static {

		$extension->register($this);

		return $this;

	}

	/**
	 * Register or replace one adapter for a capability.
	 */
	public function setAdapter(string $name, object $adapter): static {

		$this->adapters()->set($name, $adapter);

		if (AdapterKeys::OBSERVABILITY === $name and $adapter instanceof ObservabilityAdapter) {
			Observability::setAdapter($adapter);
		}

		return $this;

	}

	/**
	 * Select the UI framework used by Pair HTML helpers for the current runtime.
	 *
	 * Native HTML is the default. Bootstrap and registered renderers can be selected explicitly.
	 *
	 * @param	string	$framework	UI framework identifier.
	 * @throws	\InvalidArgumentException	If the framework is not supported.
	 */
	public function uiFramework(string $framework): static {

		UiTheme::setCurrent($framework);

		return $this;

	}

	/**
	 * Queues a persistent alert modal to be shown on the next page load.
	 *
	 * @param string $title   Modal title.
	 * @param string $text    Modal message.
	 * @param string|null $icon Optional modal icon (info, success, error, warning or question).
	 */
	public function persistentModal(string $title, string $text, ?string $icon = null): void {

		$modal = new SweetAlert($title, $text, $icon);

		$this->setPersistentState('Modal', $modal);

	}

	/**
	 * Print a widget by name.
	 *
	 * @param	string	$name	Name of the widget to render.
	 */
	public function printWidget(string $name): void {

		$widget = new Widget($name);
		print $widget->render();

	}

	/**
	 * Stores an ActiveRecord object into the Application-wide cache. The cache is
	 * keyed by ActiveRecord class name and primary key. Composite primary keys are
	 * not supported.
	 *
	 * @param	string			$class	ActiveRecord class name.
	 * @param	ActiveRecord	$object	ActiveRecord instance to cache.
	 */
	final public function putActiveRecordCache(string $class, ActiveRecord $object): void {

		// can’t manage composite key
		if (1 == count((array)$object->keyProperties) ) {

			$this->activeRecordCache[$class][(string)$object->getId()] = $object;

			$class = get_class($object);
			$className = basename(str_replace('\\', '/', $class));
			$logger = Logger::getInstance();
			$logger->debug('Cached ' . $className . ' object with id=' . (string)$object->getId());

		}

	}

	/**
	 * Redirects the client to the given URL. If a relative URL is provided, the
	 * application base URL is automatically prepended (unless $externalUrl is true).
	 * Before redirecting, any queued toast notifications and modal are stored in
	 * cookies so they can be retrieved on the next request.
	 *
	 * @param	string|null	$url			Target URL. If null, redirects to the current module with its default action.
	 * @param	bool        $externalUrl	If true, the URL is treated as absolute and the base URL is not added.
	 */
	public function redirect(?string $url = null, bool $externalUrl = false): void {

		if (is_null($url)) {
			$router = Router::getInstance();
			$url = $router->module;
		}

		// stores modal and toast notifications for next retrievement
		$this->setPersistentState('Modal', $this->modal);
		$this->makeToastNotificationsPersistent();

		if (!$url) return;

		// external redirect
		if ($externalUrl) {

			header('Location: ' . $url);

		// redirect to internal path
		} else {

			$router = Router::getInstance();
			$page  = $router->getPage();

			if ($page > 1) {

				// removes a possible leading slash
				if ('/'==$url[0]) {
					$url = substr($url,1);
				}

				// if url contains just module, create a fake action placeholder
				if (false == strpos($url, '/')) {
					$url .= '/';
				}

				header('Location: ' . BASE_HREF . $url . '/page-' . $page);

			} else {

				header('Location: ' . BASE_HREF . $url);

			}

		}

		die();

	}

	/**
	 * Redirects the current user to their default landing page. If no user is logged in,
	 * redirects to the login page instead.
	 */
	public function redirectToUserDefault(): void {

		if ($this->currentUser) {
			$this->currentUser->redirectToDefault();
		} else {
			$this->redirect('user/login');
		}

	}

	/**
	 * Restores persistent modal and toast notifications from cookies. Valid SweetAlert and
	 * IziToast instances are re-queued and removed from the persistent state so they are shown
	 * only once.
	 */
	private function retrievePersistentNotifications(): void {

		$persistentModal = $this->getPersistentState('Modal');

		// retrieve cookie modal and puts in queue
		if (is_a($persistentModal, 'Pair\Html\SweetAlert')) {
			$this->unsetPersistentState('Modal');
			$this->modal = $persistentModal;
		}

		$persistentToasts = $this->getPersistentState('ToastNotifications');

		// retrieve all cookie toasts and puts in queue
		if (is_array($persistentToasts)) {
			$this->unsetPersistentState('ToastNotifications');
			foreach ($persistentToasts as $toast) {
				if ($this->isToastNotification($toast)) {
					$this->toasts[]= $toast;
				}
			}
		}

	}

	/**
	 * Run the application.
	 *
	 * This method is the main entry point of the application. It initializes the session,
	 * handles API requests if applicable, and runs the MVC pattern to render the page.
	 */
	final public function run(): void {

		// Skip callback allocation on the ordinary path, keeping the complete lifecycle in the trace.
		if (Observability::isEnabled()) {
			Observability::trace('app.run', $this->dispatchRequest(...));
		} else {
			$this->dispatchRequest();
		}

	}

	/** Run both stages in the same order with and without tracing. */
	private function dispatchRequest(): void {

		$this->initializeController();
		$this->renderTemplate();

	}

	/**
	 * Initialize controller and run its action.
	 *
	 * This method initializes the session (if needed) and runs the MVC controller
	 * flow without rendering the template, allowing template rendering to be invoked separately.
	 */
	final public function initializeController(): void {

		$router = Router::getInstance();
		$module = $router->module;

		// Use the matched module for both the controller file and its manifest.
		if (null !== $module and \in_array($module, $this->apiModules, true)) {
			$this->handleApiRequest($module);
			return;
		}

		if (!static::isCli()) {
			$this->initializeSession();
			$this->resolveLogBarVisibility();
		}

		$this->runController();

	}

	/**
	 * Render the selected template with the captured page content.
	 */
	final public function renderTemplate(): void {

		$router = Router::getInstance();
		if (in_array($router->module, $this->apiModules, true) or $this->headless) {
			return;
		}

		if (!$this->shouldWrapResponseInTemplate) {
			$this->pageContent = ob_get_clean();
			print $this->pageContent;
			return;
		}

		$template = $this->template;
		if (!$template || !$template->areKeysPopulated()) {
			$template = $this->getTemplate();
		}

		// populate the placeholder for the content
		if (in_array($this->style, ['404','500'])) {
			ob_clean();
		} else {
			$this->pageContent = ob_get_clean();
		}

		$styleFile = $template->getStyleFile($this->style);

		// Register LogBar controls before TemplateRenderer expands the scripts placeholder.
		if ($this->logBar) {
			$this->logBar->registerAssets();
		}

		// parse the template
		TemplateRenderer::parse($styleFile);

	}

	/**
	 * Dispatch controller actions and return 404 for missing methods.
	 *
	 * @throws	AppException	If an application-level error occurs.
	 */
	private function runController(): void {

		$router	= Router::getInstance();
		$this->shouldWrapResponseInTemplate = true;

		// make sure to have a template set
		$this->getTemplate();

		$controllerFile = $this->getModuleControllerFile((string)$router->module);

		// check controller file existence
		if (!$controllerFile or '404' == $router->url) {

			$this->modal(Translator::do('ERROR'), Translator::do('RESOURCE_NOT_FOUND', $router->url));
			$this->style = '404';
			$this->pageTitle(ApiResponse::localizedMessage('HTTP_404_ERROR'));
			http_response_code(404);

		} else {

			require $controllerFile;

			// Resolve the controller class after loading the conventional module controller file.
			$controllerName = $this->getModuleControllerClass((string)$router->module, ucfirst($router->module) . 'Controller');

			// set the action
			$action = $router->action ? $router->action . 'Action' : 'defaultAction';

			// set log of ajax call
			if ($router->ajax) {

				$params = [];
				foreach ($router->vars as $key=>$value) {
					$params[] = $key . '=' . Utilities::varToText($value);
				}
				$logger = Logger::getInstance();
				$logger->debug(date('Y-m-d H:i:s') . ' AJAX call on ' . $router->module . '/' . $router->action . ' with params ' . implode(', ', $params));

			// log controller method call
			} else {

				$logger = Logger::getInstance();
				$logger->debug('Called controller method ' . $controllerName . '->' . $action . '()');

			}

			if (!class_exists($controllerName)) {
				throw new CriticalException('Controller ' . $controllerName . ' not found', ErrorCodes::CONTROLLER_NOT_FOUND);
			}

			// Reject unknown actions before constructing the controller.
			if (!method_exists($controllerName, $action)) {
				$this->modal(Translator::safeDo('ERROR', null, 'Error'), Translator::safeDo('RESOURCE_NOT_FOUND', $router->url, 'Resource not found: %s'));
				$this->style = '404';
				$this->pageTitle(ApiResponse::localizedMessage('HTTP_404_ERROR'));
				http_response_code(404);
				return;
			}

			try {
				$controller = new $controllerName();
			} catch (\Throwable $e) {
				throw new CriticalException('Error instantiating controller ' . $controllerName . ': '
					. $e->getMessage(), ErrorCodes::CONTROLLER_INIT_FAILED, $e);
			}

			try {
				// Trace the action before sending its explicit response.
				$response = Observability::trace('web.controller', function () use ($controller, $action): mixed {
					return $controller->$action();
				}, [
					'module' => (string)$router->module,
					'action' => str_replace('Action', '', $action),
				]);
			} catch (\Throwable $e) {
				PairException::frontEnd($e);
				$this->logBar = LogBar::isRuntimeAvailable() ? LogBar::getInstance() : null;
				return;
			}

			if ($response instanceof ResponseInterface) {
				// Non-page responses already own the full body and must bypass template wrapping.
				$this->shouldWrapResponseInTemplate = $response instanceof PageResponse;
				$response->send();
				$this->logBar = LogBar::isRuntimeAvailable() ? LogBar::getInstance() : null;
				return;
			}

			// A headless action can write directly to the response stream.
			if (!$this->headless) {
				throw new CriticalException(
					'Controller ' . $controllerName . ' must return a Pair\Http\ResponseInterface',
					ErrorCodes::CONTROLLER_CONFIG_ERROR
				);
			}

		}

	}

	/**
	 * Replace the default API module list. Each module uses its own controller.
	 *
	 * @param	string[]|string	$modules	One or more module names.
	 */
	public function setApiModules(array|string $modules): void {

		$this->apiModules = (array)$modules;

	}

	/**
	 * Sets current user, default template and translation locale.
	 *
	 * @param	User	$user	User object or inherited class object.
	 */
	public function setCurrentUser(User $user): void {

		$this->currentUser = $user;

		// sets user language
		$tran = Translator::getInstance();
		$tran->setLocale($user->getLocale());

	}

	/**
	 * Stores a persistent state value in a cookie for later retrieval. Existing
	 * values with the same state name are overwritten. Cookies are set with a
	 * lifetime of 30 days. Failed writes preserve the last accepted value.
	 *
	 * @param	string		$stateName	Name of the state variable.
	 * @param	mixed		$value		Value to store (any serializable type).
	 * @throws	\Exception				If setting the cookie fails.
	 */
	public function setPersistentState(string $stateName, mixed $value): void {

		// cookie lifetime is 30 days
		$params = $this->getPersistentStateCookieParams($stateName, time() + 2592000);
		$cookieName = $this->getCookieName($stateName);

		if (!setcookie($cookieName, serialize($value), $params)) {
			throw new \Exception('Error setting persistent state cookie ' . $cookieName, ErrorCodes::COOKIE_ERROR);
		}

		// Publish only accepted writes to readers in the current request.
		$this->persistentState[$stateName] = $value;

	}

	/**
	 * Sets an in-memory state variable for the current request.
	 *
	 * @param	string	$name	Name of the state variable.
	 * @param	mixed	$value	Value of any type as is, like strings, custom objects etc.
	 */
	public function setState(string $name, mixed $value): void {

		$this->state[$name] = $value;

	}

	/**
	 * Updates the toast driver used by helper methods and exposed to client-side code.
	 *
	 * Supported values are izitoast and sweetalert, with a few common aliases accepted.
	 */
	public function setToastDriver(string $driver): void {

		$this->toastDriver = $this->normalizeToastDriver($driver);

	}

	/**
	 * Updates the default toast position used by helper methods and exposed to client-side code.
	 *
	 * Supported values are Pair aliases such as topRight and bottomLeft, plus
	 * SweetAlert2 aliases such as top-end and bottom-start.
	 */
	public function setToastPosition(string $position): void {

		$this->toastPosition = $this->normalizeToastPosition($position);

	}

	/**
	 * Allow to set a custom User class that inherits from Pair\Models\User.
	 */
	public function setUserClass(string $class): void {

		$this->userClass = $class;

	}

	/**
	 * Returns the page scripts to be included before the closing body tag.
	 */
	final public function scripts(): string {

		$toastConfig = [
			'driver' => $this->toastDriver
		];

		if (null !== $this->toastPosition) {
			$toastConfig['position'] = $this->toastPosition;
		}

		$notifications = ($this->modal or count($this->toasts))
			? $this->getModalScript() . $this->getToastsScript()
			: null;

		return PageAssets::scripts($toastConfig, $this->scriptFiles, $this->scriptContent, $notifications);

	}

	/**
	 * Returns the page stylesheets and manifest links to be included in the page head.
	 */
	final public function styles(): string {

		return PageAssets::styles($this->cssFiles, $this->manifestFiles);

	}

	/**
	 * Appends a toast notification message to queue.
	 *
	 * @param	string	$title	Toast title (bold).
	 * @param	string	$message	Error message.
	 * @param	string|null	$type	Type of the toast (info|success|warning|error|question|progress), default info.
	 */
	public function toast(string $title, string $message = '', ?string $type = null): IziToast|SweetToast {

		$toast = 'sweetalert' === $this->toastDriver
			? new SweetToast($title, $message, $type)
			: new IziToast($title, $message, $type);

		if (null !== $this->toastPosition) {
			$toast->position($this->toastPosition);
		}

		$this->toasts[] = $toast;
		return $toast;

	}

	/**
	 * Proxy function to append an error toast notification to queue.
	 *
	 * @param	string	$title	Toast title (bold).
	 * @param	string	$message	Error message.
	 */
	public function toastError(string $title, string $message = ''): IziToast|SweetToast {

		return $this->toast($title, $message, 'error');

	}

	/**
	 * Proxy function to append an error toast notification to queue and redirect.
	 *
	 * @param	string	$title	Toast title (bold).
	 * @param	string	$message	Error message.
	 * @param	string|null	$url	Redirect URL, optional.
	 */
	public function toastErrorRedirect(string $title, string $message = '', ?string $url = null): void {

		$this->toast($title, $message, 'error');
		$this->makeToastNotificationsPersistent();
		$this->redirect($url);

	}

	/**
	 * Proxy function to append a toast notification to queue and redirect.
	 *
	 * @param	string	$title	Toast title (bold).
	 * @param	string	$message	Message.
	 * @param	string|null	$url	Redirect URL, optional.
	 */
	public function toastRedirect(string $title, string $message = '', ?string $url = null): void {

		$this->toast($title, $message, 'success');
		$this->makeToastNotificationsPersistent();
		$this->redirect($url);

	}

	/**
	 * Returns the normalized internal toast driver identifier.
	 */
	private function normalizeToastDriver(string $driver): string {

		$normalized = strtolower(trim($driver));

		return match ($normalized) {
			'sweetalert', 'sweetalert2', 'swal' => 'sweetalert',
			default => 'izitoast'
		};

	}

	/**
	 * Returns the normalized internal toast position alias.
	 */
	private function normalizeToastPosition(string $position): string {

		$normalized = strtolower(trim($position));
		$normalized = str_replace(['_', ' '], '-', $normalized);

		return match ($normalized) {
			'topright', 'top-right', 'topend', 'top-end' => 'topRight',
			'topleft', 'top-left', 'topstart', 'top-start' => 'topLeft',
			'topcenter', 'top-center', 'top' => 'topCenter',
			'bottomright', 'bottom-right', 'bottomend', 'bottom-end' => 'bottomRight',
			'bottomleft', 'bottom-left', 'bottomstart', 'bottom-start' => 'bottomLeft',
			'bottomcenter', 'bottom-center', 'bottom' => 'bottomCenter',
			'center' => 'center',
			default => 'topRight'
		};

	}

	/**
	 * Removes all state variables from cookies.
	 */
	public function unsetAllPersistentStates(): void {

		$prefix = static::getCookiePrefix();

		foreach (array_keys($_COOKIE) as $name) {
			if (0 == strpos($name, $prefix)) {
				$this->unsetPersistentState($name);
			}
		}

	}

	/**
	 * Removes a state variable from cookie.
	 */
	public function unsetPersistentState(string $stateName): void {

		$cookieName = $this->getCookieName($stateName);

		unset($this->persistentState[$stateName]);

		if (isset($_COOKIE[$cookieName])) {
			setcookie($cookieName, '', $this->getPersistentStateCookieParams($stateName, -1));
			unset($_COOKIE[$cookieName]);
		}

	}

	/**
	 * Deletes a session state variable.
	 *
	 * @param	string	$name	Name of the state variable.
	 */
	public function unsetState(string $name): void {

		unset($this->state[$name]);

	}

	/**
	 * Assigns variables to the template placeholder list.
	 *
	 * @param	string|array	$name	Name or array of name/value pairs.
	 * @param	mixed			$value	Value when $name is a string.
	 */
	public function var(string|array $name, mixed $value = null): void {

		if (is_array($name)) {
			foreach ($name as $key => $val) {
				$this->vars[$key] = $val;
			}
			return;
		}

		$this->vars[$name] = $value;

	}

}
