<?php

namespace Pair\Models;

use Pair\Core\Application;
use Pair\Core\AuthAttemptLimiter;
use Pair\Core\Env;
use Pair\Core\Router;
use Pair\Helpers\Base64Url;
use Pair\Helpers\Translator;
use Pair\Helpers\Utilities;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;
use Pair\Models\Audit;
use Pair\Models\Locale;
use Pair\Models\Rule;
use Pair\Models\Session;
use Pair\Models\UserRemember;

/**
 * Base ActiveRecord model for application users. Handles authentication, access control (ACL),
 * sessions, time zone handling and "remember me" functionality. Can be extended to add custom
 * properties and behaviour.
 *
 * @property-read int|null $id
 * @property-write int|numeric-string $id
 * @property-read int|null $groupId
 * @property-write int|numeric-string $groupId
 * @property-read int|null $localeId
 * @property-write int|numeric-string $localeId
 * @property-read string|null $username
 * @property-write string $username
 * @property-read string|null $hash
 * @property-write string $hash
 * @property-read string|null $name
 * @property-write string $name
 * @property-read string|null $surname
 * @property-write string $surname
 * @property string|null $email
 * @property-read bool|null $super
 * @property-write bool|0|1|'0'|'1' $super
 * @property-read bool|null $enabled
 * @property-write bool|0|1|'0'|'1' $enabled
 * @property-read \DateTime|null $lastLogin
 * @property-write \DateTime|string|int|null $lastLogin
 * @property-read int $faults
 * @property-write int|numeric-string $faults
 * @property string|null $pwReset
 * @property-read string $fullName Available when the user has an ID.
 * @property-read string|null $groupName Group name when the identified user has a matching group.
 */
class User extends ActiveRecord {

	/**
	 * User unique identifier.
	 */
	protected int $id;

	/**
	 * ID of the group this user belongs to.
	 */
	protected int $groupId;

	/**
	 * ID of the locale associated with this user.
	 */
	protected int $localeId;

	/**
	 * Username for local authentication
	 */
	protected string $username;

	/**
	 * Password hash.
	 */
	protected string $hash;

	/**
	 * User name.
	 */
	protected string $name;

	/**
	 * User surname.
	 */
	protected string $surname;

	/**
	 * Property that binds db field email.
	 */
	protected ?string $email = null;

	/**
	 * If true, this user is super user.
	 */
	protected bool $super;

	/**
	 * Flag for user enabled.
	 */
	protected bool $enabled;

	/**
	 * Last login’s date, properly converted when inserted into db.
	 */
	protected ?\DateTime $lastLogin = null;

	/**
	 * Amount of wrong login.
	 */
	protected int $faults = 0;

	/**
	 * Token to start password reset.
	 */
	protected ?string $pwReset = null;

	/**
	 * Request-local permission decisions keyed by normalized module/action.
	 *
	 * @var	array<string, bool>
	 */
	private array $accessCache = [];

	/**
	 * Request-local ACL lookup map grouped by module.
	 *
	 * @var	array<string, array{wildcard: bool, default: bool, actions: array<string, bool>}>|null
	 */
	private ?array $aclAccessMap = null;

	/**
	 * Name of related db table.
	 */
	const TABLE_NAME = 'users';

	/**
	 * Name of primary key db field.
	 */
	const TABLE_KEY = 'id';

	/**
	 * Properties that are stored in the shared cache.
	 */
	const SHARED_CACHE_PROPERTIES = ['groupId', 'localeId'];

	/**
	 * Argon2id memory cost in KiB for newly generated password hashes.
	 */
	private const ARGON2ID_MEMORY_COST = 19456;

	/**
	 * Argon2id iteration cost for newly generated password hashes.
	 */
	private const ARGON2ID_TIME_COST = 2;

	/**
	 * Argon2id parallelism for newly generated password hashes.
	 */
	private const ARGON2ID_THREADS = 1;

	/**
	 * Magic getter for virtual and inherited properties.
	 *
	 * Handles a few virtual properties:
	 * - fullName   → "{$name} {$surname}"
	 * - groupName  → related Group name
	 *
	 * For any other property, delegates to the parent ActiveRecord::__get().
	 *
	 * @param  string $name Property name.
	 * @return mixed        Resolved value.
	 */
	public function __get(string $name): mixed {

		if (isset($this->id) and in_array($name, ['fullName', 'groupName'])) {

			switch ($name) {

				case 'fullName':
					return $this->name . ' ' . $this->surname;

				case 'groupName':
					return $this->getGroup()->name;

			}

		}

		return parent::__get($name);

	}

	/**
	 * Initializes field bindings for automatic type casting.
	 *
	 * Marks selected properties as boolean, integer or DateTime so they
	 * are converted correctly when loading from or saving to the database.
	 */
	protected function _init(): void {

		$this->bindAsBoolean('super', 'enabled');

		$this->bindAsDatetime('lastLogin');

		$this->bindAsInteger('id', 'groupId', 'localeId', 'faults');

	}

	/**
	 * Adds +1 to faults counter property.
	 */
	private function addFault() {

		$this->faults++;
		$this->update('faults');

	}

	/**
	 * Track the user creation in Audit table just after record saving.
	 */
	protected function afterCreate() {

		Audit::userCreated($this);

	}

	/**
	 * Hook called after login().
	 */
	protected function afterLogin() {}

	/**
	 * Hook called after a failed login attempt.
	 */
	protected function afterLoginFailed() {}

	/**
	 * Hook called after logout().
	 */
	protected function afterLogout() {}

	/**
	 * Regenerates the session ID if the session is active and headers are not sent.
	 */
	private function regenerateSessionId(): void {

		if (session_status() === PHP_SESSION_ACTIVE and !headers_sent()) {
			session_regenerate_id(true);
		}

	}

	/**
	 * Hook called after remember-me token creation.
	 */
	protected function afterRememberMeCreate() {}

	/**
	 * Hook called after remember-me login.
	 */
	protected function afterRememberMeLogin() {}

	/**
	 * Hook called after remember-me token renewal.
	 */
	protected function afterRememberMeRenew() {}

	/**
	 * Hook called after remember-me token revocation.
	 */
	protected function afterRememberMeUnset() {}

	/**
	 * Hook called before remember-me token creation.
	 */
	protected function beforeRememberMeCreate() {}

	/**
	 * Hook called before remember-me login.
	 */
	protected function beforeRememberMeLogin() {}

	/**
	 * Hook called before remember-me token renewal.
	 */
	protected function beforeRememberMeRenew() {}

	/**
	 * Hook called before remember-me token revocation.
	 */
	protected function beforeRememberMeUnset() {}

	/**
	 * Returns the HTML code for the user avatar (initials with colored background).
	 *
	 * @param string $classPrefix Optional CSS class prefix for the avatar element (default: "user").
	 * @return string HTML code for the user avatar.
	 */
	public function avatar(string $classPrefix = 'user'): string {

		// verify name and surname
		if (!isset($this->name) or !isset($this->surname) or $this->name === '' or $this->surname === '') {
			return '';
		}

		// initials of the name
		$initials = strtoupper(substr($this->name, 0, 1) . substr($this->surname, 0, 1));

		// color based on user id (to keep consistency across sessions)
		$identifier = isset($this->id) ? (string)$this->id : '';

		$template = null;

		try {
			$app = Application::getInstance();
			if ($app->template and is_a($app->template, Template::class)) {
				$template = $app->template;
			}
		} catch (\Throwable $e) {}

		if (!$template) {
			$template = Template::getDefault();
		}

		$bgColor = $template
			? $template->colorByIdentifier($identifier)
			: Template::defaultPaletteColor(0);

		// white or black text based on background color brightness
		$textColor = Utilities::isDarkColor($bgColor) ? '#FFF' : '#000';

		return '<span class="' . $classPrefix . '-avatar" style="background-color:' . $bgColor . ';color:' . $textColor . '">' . $initials . '</span>';

	}

	/**
	 * Cleans up related records before deleting the user. Deletes all sessions and error logs
	 * associated with this user and, when the user is deletable, writes an audit log entry.
	 */
	protected function beforeDelete(): void {

		// deletes user sessions
		Database::run('DELETE FROM `sessions` WHERE `user_id` = ?', [$this->id]);

		// deletes log events of this user
		Database::run('DELETE FROM `log_events` WHERE `user_id` = ?', [$this->id]);

		if ($this->isDeletable()) {
			Audit::userDeleted($this);
		}

	}

	/**
	 * Hook called before login().
	 */
	protected function beforeLogin() {}

	/**
	 * Hook called before logout().
	 */
	protected function beforeLogout() {}

	/**
	 * Checks whether this user has permission to access a module/action.
	 *
	 * Super users can access everything. The ACL is loaded once from the
	 * database and cached. The $module parameter can be either:
	 * - "module"           (with $action provided separately), or
	 * - "module/action"    (in which case $action can be omitted).
	 *
	 * @param string      $module Module name, or "module/action".
	 * @param string|null $action Optional action name.
	 * @return bool               True if access is allowed, false otherwise.
	 */
	public function canAccess(string $module, ?string $action = null): bool {

		// patch for public folder content
		if ('public' == $module) {
			return true;
		}

		// super users bypass ACL
		if ($this->__get('super')) {
			return true;
		}

		// reveal module/action type
		if ((is_null($action) or '' === $action) and false !== strpos($module, '/')) {
			list($module,$action) = explode('/', $module);
		}

		$accessCacheKey = $module . "\0" . (string)$action;

		if (array_key_exists($accessCacheKey, $this->accessCache)) {
			return $this->accessCache[$accessCacheKey];
		}

		// check if it’s a custom route
		$router = Router::getInstance();
		$url = '/' . $module . ($action ? '/' . $action : '');
		$res = $router->getModuleActionFromCustomUrl($url);

		// in case, overwrite module and action
		if (is_a($res, '\stdClass')) {
			$module = $res->module;
			$action = $res->action;
		}

		$accessCacheKey = $module . "\0" . (string)$action;

		if (array_key_exists($accessCacheKey, $this->accessCache)) {
			return $this->accessCache[$accessCacheKey];
		}

		// user module is for login and personal profile
		if ('user'==$module) {
			return $this->accessCache[$accessCacheKey] = true;
		}

		$aclMap = $this->getAclAccessMap();
		$moduleRules = $aclMap[$module] ?? null;

		if (!$moduleRules) {
			return $this->accessCache[$accessCacheKey] = false;
		}

		if ($moduleRules['wildcard']) {
			return $this->accessCache[$accessCacheKey] = true;
		}

		$actionIsEmpty = (is_null($action) or $action === '');

		if ($actionIsEmpty and $moduleRules['default']) {
			return $this->accessCache[$accessCacheKey] = true;
		}

		return $this->accessCache[$accessCacheKey] = (!$actionIsEmpty and isset($moduleRules['actions'][(string)$action]));

	}

	/**
	 * Checks if password matches hash for local auth.
	 *
	 * @param	string	$password	Plain text password.
	 * @param	string	$hash	Crypted hash.
	 */
	public static function checkPassword(string $password, string $hash): bool {

		$info = password_get_info($hash);

		if (!empty($info['algo'])) {
			return password_verify($password, $hash);
		}

		return ($hash == crypt($password, $hash));

	}

	/**
	 * Create a remember-me object, store it into DB and set the browser’s cookie.
	 *
	 * @param	string	$timezone	IANA time zone identifier.
	 */
	public function createRememberMe(string $timezone): bool {

		// hook for tasks to be executed before remember-me token creation
		$this->beforeRememberMeCreate();

		$dateTimeZone = User::getValidTimeZone($timezone);
		$rememberMe = null;

		try {
			$rememberMe = self::getSecureRandomString(32);
		} catch (\Throwable $e) {
			return false;
		}

		// set a random string
		$ur = new UserRemember();
		$ur->userId = $this->id;
		$ur->rememberMe = self::getRememberMeTokenHash($rememberMe);
		$ur->createdAt = new \DateTime('now', $dateTimeZone);

		if (!$ur->store()) {
			return false;
		}

		// Keep other remember-me tokens so browser/device sessions do not compete with each other.
		try {
			$content = self::buildRememberMeCookiePayload($dateTimeZone->getName(), $rememberMe);
		} catch (\Throwable $e) {
			Database::run('DELETE FROM `user_remembers` WHERE `user_id` = ? AND `remember_me` = ?', [$this->id, $ur->rememberMe]);
			return false;
		}

		// expire in 30 days 2592000
		$expires = time() + 2592000;

		// set cookie and return the result
		$result = setcookie(self::getRememberMeCookieName(), $content, Application::getCookieParams($expires));

		// hook for tasks to be executed after remember-me token creation
		$this->afterRememberMeCreate();

		return $result;

	}

	/**
	 * Starts a new session and persists it to the database.
	 *
	 * Creates a Session record, updates the user's last login info and,
	 * when impersonating, stores the former user ID as well.
	 *
	 * @param string   $timezone     IANA time zone identifier.
	 * @param int|null $formerUserId Optional ID of the user before impersonation.
	 */
	private function createSession(string $timezone, ?int $formerUserId = null): void {

		// prevent session fixation on auth flows
		$this->regenerateSessionId();

		// gets a valid DateTimeZone object
		$dateTimeZone = User::getValidTimeZone($timezone);

		// gets offset by timezone name
		$offset = (new \DateTime('now', $dateTimeZone))->getOffset() / 3600;

		$session = new Session();

		$session->id				= session_id();
		$session->userId			= $this->id;
		$session->startTime			= new \DateTime();
		$session->timezoneOffset	= $offset;
		$session->timezoneName		= $timezone;
		$session->formerUserId		= $formerUserId;

		$session->create();

		// deletes all other sessions for this user
		if (Env::get('PAIR_SINGLE_SESSION')) {
			Database::run('DELETE FROM `sessions` WHERE `user_id` = ? AND `id` != ?', [$this->id, session_id()]);
		}

		// updates last user login
		$this->lastLogin = new \DateTime();
		$this->update('lastLogin');

	}

	/**
	 * Return the current Application connected User object or its child, null otherwise.
	 */
	public static function current(): ?static {

		$user = Application::getInstance()->currentUser;
		return $user instanceof static ? $user : null;

	}

	/**
	 * Does the login action and returns an object with error, message, userId and sessionId
	 * properties.
	 *
	 * @param	string		$username	Username.
	 * @param	string		$password	Plain text password.
	 * @param	string		$timezone	IANA time zone identifier.
	 * @return	\stdClass				Object with error, message, userId and sessionId properties.
	 */
	public static function doLogin(string $username, string $password, string $timezone): \stdClass {

		$ret = new \stdClass();

		$ret->error		= false;
		$ret->message	= null;
		$ret->userId	= null;
		$ret->sessionId	= null;

		$genericMessage = Translator::do('AUTHENTICATION_FAILED');

		// track ip address and user_agent for audit
		$ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
		$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$attemptLimiter = AuthAttemptLimiter::login();
		$attempt = $attemptLimiter->attempt('login', $username, $ipAddress);

		// Fail closed with the generic message so rate limits do not reveal account existence.
		if (!$attempt->allowed) {
			Audit::loginFailed($username, $ipAddress, $userAgent);

			$ret->error = true;
			$ret->message = $genericMessage;

			return $ret;
		}

		$query = 'SELECT * FROM `users` WHERE `' . (Env::get('PAIR_AUTH_BY_EMAIL') ? 'email' : 'username') . '` = ?';

		// load user row
		$row = Database::load($query, [$username], Database::OBJECT);

		if (is_object($row)) {

			// load this user
			$user = new static($row);

			// over 9 faults
			if ($user->faults > 9) {

				$ret->error = true;
				$ret->message = $genericMessage;
				$user->addFault();

				Audit::loginFailed($username, $ipAddress, $userAgent);

				// hook for tasks to be executed after failed login
				$user->afterLoginFailed();

			// user disabled
			} else if ('0' == $user->enabled) {

				$ret->error = true;
				$ret->message = $genericMessage;
				$user->addFault();

				Audit::loginFailed($username, $ipAddress, $userAgent);

				// hook for tasks to be executed after failed login
				$user->afterLoginFailed();

			// user password doesn’t match
			} else if (!User::checkPassword($password, $user->hash)) {

				$ret->error = true;
				$ret->message = $genericMessage;
				$user->addFault();

				Audit::loginFailed($username, $ipAddress, $userAgent);

				// hook for tasks to be executed after failed login
				$user->afterLoginFailed();

			// login ok
			} else {

				// Upgrade legacy password hashes after the password has already been verified.
				$user->rehashPasswordIfNeeded($password);

				// hook for tasks to be executed before login
				$user->beforeLogin();

				// creates session for this user
				$user->createSession($timezone);
				$ret->userId = $user->id;
				$ret->sessionId = session_id();
				$user->resetFaults();
				$attemptLimiter->clear('login', $username, $ipAddress);

				// clear any password-reset
				if (!is_null($user->pwReset)) {
					$user->pwReset = null;
					$user->store();
				}

				// hook for tasks to be executed after login
				$user->afterLogin();

				$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

				Audit::loginSuccessful($user, $ipAddress, $userAgent);

			}

		// this username doesn’t exist into db
		} else {

			Audit::loginFailed($username, $ipAddress, $userAgent);

			$ret->error = true;
			$ret->message = $genericMessage;

		}

		return $ret;

	}

	/**
	 * Verifies local credentials for token-based API login without creating a PHP session.
	 *
	 * @param	string	$username	Username or email, depending on PAIR_AUTH_BY_EMAIL.
	 * @param	string	$password	Plain text password.
	 * @return	\stdClass			Object with error, message and userId properties.
	 */
	public static function doTokenLogin(string $username, string $password): \stdClass {

		$ret = new \stdClass();

		$ret->error = false;
		$ret->message = null;
		$ret->userId = null;

		$genericMessage = Translator::safeDo('AUTHENTICATION_FAILED');

		// track ip address and user_agent for audit
		$ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
		$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$attemptLimiter = AuthAttemptLimiter::login();
		$attempt = $attemptLimiter->attempt('login', $username, $ipAddress);

		// Fail closed with the generic message so rate limits do not reveal account existence.
		if (!$attempt->allowed) {
			Audit::loginFailed($username, $ipAddress, $userAgent);

			$ret->error = true;
			$ret->message = $genericMessage;

			return $ret;
		}

		$query = 'SELECT * FROM `users` WHERE `' . (Env::get('PAIR_AUTH_BY_EMAIL') ? 'email' : 'username') . '` = ?';
		$row = Database::load($query, [$username], Database::OBJECT);

		if (!is_object($row)) {
			Audit::loginFailed($username, $ipAddress, $userAgent);

			$ret->error = true;
			$ret->message = $genericMessage;

			return $ret;
		}

		$user = new static($row);

		if ($user->faults > 9 or '0' == $user->enabled or !User::checkPassword($password, $user->hash)) {
			$ret->error = true;
			$ret->message = $genericMessage;
			$user->addFault();

			Audit::loginFailed($username, $ipAddress, $userAgent);
			$user->afterLoginFailed();

			return $ret;
		}

		// Upgrade legacy password hashes without creating a PHP web session for token login.
		$user->rehashPasswordIfNeeded($password);

		$user->beforeLogin();
		$ret->userId = $user->id;
		$user->resetFaults();
		$attemptLimiter->clear('login', $username, $ipAddress);

		if (!is_null($user->pwReset)) {
			$user->pwReset = null;
		}

		$user->lastLogin = new \DateTime();
		$user->update(['lastLogin', 'pwReset']);
		$user->afterLogin();
		Audit::loginSuccessful($user, $ipAddress, $userAgent);

		return $ret;

	}

	/**
	 * Complete token login for a user already verified by an external factor.
	 *
	 * This runs the normal login lifecycle and audit without creating a PHP web session.
	 *
	 * @param	int	$userId	Verified user ID.
	 * @return	\stdClass	Object with error, message and userId properties.
	 */
	public static function doTokenLoginById(int $userId): \stdClass {

		$ret = new \stdClass();
		$ret->error = false;
		$ret->message = null;
		$ret->userId = null;

		$genericMessage = Translator::safeDo('AUTHENTICATION_FAILED');
		$user = new static($userId);
		$ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
		$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

		if (!$user->isLoaded() or $user->faults > 9 or '0' == $user->enabled) {
			$ret->error = true;
			$ret->message = $genericMessage;

			if ($user->isLoaded()) {
				$user->addFault();
				Audit::loginFailed($user->username, $ipAddress, $userAgent);
				$user->afterLoginFailed();
			} else {
				Audit::loginFailed('uid:' . $userId, $ipAddress, $userAgent);
			}

			return $ret;
		}

		$user->beforeLogin();
		$ret->userId = $user->id;
		$user->resetFaults();

		if (!is_null($user->pwReset)) {
			$user->pwReset = null;
		}

		$user->lastLogin = new \DateTime();
		$user->update(['lastLogin', 'pwReset']);
		$user->afterLogin();
		Audit::loginSuccessful($user, $ipAddress, $userAgent);

		return $ret;

	}

	/**
	 * Logs in a user already validated by an external authentication factor
	 * (for example Passkey/WebAuthn) and returns an object with error, message,
	 * userId and sessionId properties.
	 *
	 * @param	int		$userId		User ID.
	 * @param	string	$timezone	IANA time zone identifier.
	 * @return	\stdClass			Object with error, message, userId and sessionId properties.
	 */
	public static function doLoginById(int $userId, string $timezone): \stdClass {

		$ret = new \stdClass();

		$ret->error		= false;
		$ret->message	= null;
		$ret->userId	= null;
		$ret->sessionId	= null;

		$genericMessage = Translator::do('AUTHENTICATION_FAILED');
		$user = new static($userId);

		// track ip address and user_agent for audit
		$ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
		$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

		if (!$user->isLoaded()) {

			Audit::loginFailed('uid:' . $userId, $ipAddress, $userAgent);

			$ret->error = true;
			$ret->message = $genericMessage;

			return $ret;

		}

		// over 9 faults
		if ($user->faults > 9) {

			$ret->error = true;
			$ret->message = $genericMessage;
			$user->addFault();

			Audit::loginFailed($user->username, $ipAddress, $userAgent);

			// hook for tasks to be executed after failed login
			$user->afterLoginFailed();

			return $ret;

		}

		// user disabled
		if ('0' == $user->enabled) {

			$ret->error = true;
			$ret->message = $genericMessage;
			$user->addFault();

			Audit::loginFailed($user->username, $ipAddress, $userAgent);

			// hook for tasks to be executed after failed login
			$user->afterLoginFailed();

			return $ret;

		}

		// hook for tasks to be executed before login
		$user->beforeLogin();

		// creates session for this user
		$user->createSession($timezone);
		$ret->userId = $user->id;
		$ret->sessionId = session_id();
		$user->resetFaults();

		// clear any password-reset
		if (!is_null($user->pwReset)) {
			$user->pwReset = null;
			$user->store();
		}

		// hook for tasks to be executed after login
		$user->afterLogin();

		Audit::loginSuccessful($user, $ipAddress, $userAgent);

		return $ret;

	}

	/**
	 * Does the logout action and returns true if session is found and deleted.
	 *
	 * @param	string	$sid	Session ID to close.
	 */
	public static function doLogout(string $sid): bool {

		// get User object by Session
		$session = new Session($sid);
		$user = $session->getUser();

		if (is_null($user)) {
			return false;
		}

		// hook for tasks to be executed before logout
		$user->beforeLogout();

		// record the logout
		Audit::logout($user);

		// delete session
		$res = Database::run('DELETE FROM `sessions` WHERE `id` = ?', [$sid]);

		// unset all persistent states
		$app = Application::getInstance();
		$app->unsetAllPersistentStates();

		// unset RememberMe
		$user->unsetRememberMe();

		// reset the user in Application object
		$app->currentUser = null;

		// Clear the native PHP session cookie after the database session has been revoked.
		Session::destroy();

		// hook for tasks to be executed after logout
		$user->afterLogout();

		return (bool)$res;

	}

	/**
	 * Returns the user's full name as "name surname".
	 */
	public function fullName(): string {

		return $this->name . ' ' . $this->surname;

	}

	/**
	 * Return an indexed ACL map so repeated menu checks avoid scanning all rules.
	 *
	 * @return	array<string, array{wildcard: bool, default: bool, actions: array<string, bool>}>
	 */
	private function getAclAccessMap(): array {

		if (!is_null($this->aclAccessMap)) {
			return $this->aclAccessMap;
		}

		$this->aclAccessMap = [];

		$query =
			'SELECT m.`name` AS `module_name`, r.`action`
			FROM `rules` AS r
			INNER JOIN `acl` AS a ON a.`rule_id` = r.`id`
			INNER JOIN `modules` AS m ON r.`module_id` = m.`id`
			WHERE a.`group_id` = ? AND r.`super_only` = 0';

		foreach (Database::load($query, [$this->__get('groupId')]) as $rule) {

			$module = (string)$rule->module_name;

			if (!isset($this->aclAccessMap[$module])) {
				$this->aclAccessMap[$module] = [
					'wildcard' => false,
					'default' => false,
					'actions' => [],
				];
			}

			$action = $rule->action;

			if (is_null($action) or $action === '') {
				$this->aclAccessMap[$module]['wildcard'] = true;
			} else if ('default' === $action) {
				$this->aclAccessMap[$module]['default'] = true;
			} else {
				$this->aclAccessMap[$module]['actions'][(string)$action] = true;
			}

		}

		return $this->aclAccessMap;

	}

	/**
	 * Returns the mapping between object properties and database fields.
	 *
	 * @return array<string,string> [propertyName => db_field_name]
	 */
	protected static function getBinds(): array {

		return [
			'id'		=> 'id',
			'groupId'	=> 'group_id',
			'localeId'	=> 'locale_id',
			'username'	=> 'username',
			'hash'		=> 'hash',
			'name'		=> 'name',
			'surname'	=> 'surname',
			'email'		=> 'email',
			'super'		=> 'super',
			'enabled'	=> 'enabled',
			'lastLogin'	=> 'last_login',
			'faults'	=> 'faults',
			'pwReset'	=> 'pw_reset'
		];

	}

	/**
	 * Returns the user matching the given password reset token, if any.
	 *
	 * @param  string $pwReset Password reset token value.
	 * @return User|null       Matching user or null if not found.
	 */
	public static function getByPwReset(string $pwReset): ?User {

		$query = 'SELECT * FROM `users` WHERE `pw_reset` IS NOT NULL AND `pw_reset` = ?';

		return static::getObjectByQuery($query, [$pwReset]);

	}

	/**
	 * Returns a DateTimeZone instance for this user.
	 *
	 * If the user has no stored time zone, falls back to BASE_TIMEZONE.
	 */
	public function getDateTimeZone(): \DateTimeZone {

		$session = Session::current();

		return new \DateTimeZone($session->timezoneName ?? BASE_TIMEZONE);

	}

	/**
	 * Returns the Group this user belongs to.
	 */
	public function getGroup(): Group {

		return new Group($this->__get('groupId'));

	}

	/**
	 * Creates and returns a password hash using the configured algorithm policy.
	 *
	 * @param	string	$password	The user password.
	 * @return	string	Hashed password.
	 */
	public static function getHashedPasswordWithSalt(string $password): string {

		$algorithm = self::passwordHashAlgorithm();
		return password_hash($password, $algorithm, self::passwordHashOptions($algorithm));

	}

	/**
	 * Resolves the configured algorithm while preserving the default strongest-local policy.
	 */
	private static function passwordHashAlgorithm(): string {

		$algorithm = strtolower(trim((string)Env::get('PAIR_PASSWORD_HASH_ALGORITHM')));

		if ('bcrypt' === $algorithm) {
			return PASSWORD_BCRYPT;
		}

		if (!in_array($algorithm, ['auto', 'argon2id'], true)) {
			throw new \InvalidArgumentException('Invalid PAIR_PASSWORD_HASH_ALGORITHM.');
		}

		if ('argon2id' === $algorithm and !defined('PASSWORD_ARGON2ID')) {
			throw new \RuntimeException('Argon2id is unavailable in this PHP runtime.');
		}

		return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;

	}

	/**
	 * Returns the options used by the current preferred password hash algorithm.
	 */
	private static function passwordHashOptions(string|int|null $algorithm = null): array {

		$algorithm = $algorithm ?? self::passwordHashAlgorithm();

		if (defined('PASSWORD_ARGON2ID') and PASSWORD_ARGON2ID === $algorithm) {
			return [
				'memory_cost' => self::ARGON2ID_MEMORY_COST,
				'time_cost' => self::ARGON2ID_TIME_COST,
				'threads' => self::ARGON2ID_THREADS,
			];
		}

		return ['cost' => 12];

	}

	/**
	 * Returns true when a stored hash should be upgraded to the current preferred algorithm.
	 */
	private static function passwordNeedsRehash(string $hash): bool {

		$algorithm = self::passwordHashAlgorithm();

		return password_needs_rehash($hash, $algorithm, self::passwordHashOptions($algorithm));

	}

	/**
	 * Upgrades a verified password hash in place when the stored algorithm is outdated.
	 */
	private function rehashPasswordIfNeeded(string $password): void {

		// Shared legacy databases can opt out of all password writes during login.
		if (!Env::get('PAIR_PASSWORD_REHASH_ON_LOGIN')) {
			return;
		}

		if (!isset($this->hash) or !self::passwordNeedsRehash((string)$this->hash)) {
			return;
		}

		$this->hash = static::getHashedPasswordWithSalt($password);
		$this->update('hash');

	}

	/**
	 * Returns a cryptographically secure random string using the allowed charset.
	 *
	 * @param int $length Desired string length.
	 */
	private static function getSecureRandomString(int $length): string {

		$chars = Utilities::RANDOM_STRING_CHARS;
		$maxIndex = strlen($chars) - 1;
		$value = '';

		for ($i = 0; $i < $length; $i++) {
			$value .= $chars[random_int(0, $maxIndex)];
		}

		return $value;

	}

	/**
	 * Builds the remember-me cookie payload in v2 format.
	 *
	 * @param string $timezone   IANA time zone identifier.
	 * @param string $rememberMe Plain remember-me token.
	 */
	private static function buildRememberMeCookiePayload(string $timezone, string $rememberMe): string {

		$payload = json_encode([
			'timezone' => $timezone,
			'rememberMe' => $rememberMe
		], JSON_UNESCAPED_SLASHES);

		if (!is_string($payload)) {
			throw new \RuntimeException('Unable to encode remember-me cookie payload');
		}

		// use base64url to avoid reserved cookie chars
		$encoded = Base64Url::encode($payload);

		return 'v2.' . $encoded;

	}

	/**
	 * Returns a deterministic hash for remember-me token storage in database.
	 */
	public static function getRememberMeTokenHash(string $rememberMe): string {

		return substr(hash('sha256', $rememberMe), 0, 32);

	}

	/**
	 * Return the language code of this user. Cached.
	 */
	public function getLanguageCode(): ?string {

		if (!$this->issetCache('lang')) {

			$query =
				'SELECT l.`code`
				FROM `languages` AS l
				INNER JOIN `locales` AS lc ON l.`id` = lc.`language_id`
				INNER JOIN `users` AS u ON u.`locale_id` = lc.`id`
				WHERE u.`id` = ?';

			$this->setCache('lang', Database::load($query, [$this->id], Database::RESULT));

		}

		return $this->getCache('lang');

	}

	/**
	 * Returns the Locale object for this user, if set, otherwise the default Locale.
	 */
	public function getLocale(): Locale {

		if ($this->isLocaleSet()) {
			return new Locale($this->localeId);
		} else {
			return Locale::getDefault();
		}

	}

	/**
	 * Utility to parse and return remember-me cookie content {timezone, rememberMe}.
	 */
	private static function getRememberMeCookie(): ?\stdClass {

		$cookieName = self::getRememberMeCookieName();
		$content = null;

		// first try remember-me cookie payload v2
		if (isset($_COOKIE[$cookieName]) and is_string($_COOKIE[$cookieName])) {
			$content = self::parseRememberMeCookiePayload($_COOKIE[$cookieName]);
		}

		// fallback for legacy cookie payload {timezone, rememberMe}
		if (!is_array($content)) {
			$app = Application::getInstance();
			$content = $app->getPersistentState('RememberMe');
		}

		$regex = '#^[' . Utilities::RANDOM_STRING_CHARS . ']{32}$#';

		// check if content exists and RememberMe length
		if (is_array($content) and isset($content[0]) and isset($content[1]) and preg_match($regex, (string)$content[1])) {
			$obj = new \stdClass();
			$obj->timezone = ($content[0] and in_array($content[0], \DateTimeZone::listIdentifiers()))
				? $content[0] : 'UTC';
			$obj->rememberMe = (string)$content[1];
			return $obj;
		}

		return null;

	}

	/**
	 * Parses remember-me cookie payload in v2 format.
	 *
	 * @param string $content Raw cookie value.
	 * @return array<int,string>|null [timezone, rememberMe] on success.
	 */
	private static function parseRememberMeCookiePayload(string $content): ?array {

		if (!str_starts_with($content, 'v2.')) {
			return null;
		}

		$encoded = substr($content, 3);

		if ('' === $encoded) {
			return null;
		}

		$paddingLen = strlen($encoded) % 4;

		if ($paddingLen > 0) {
			$encoded .= str_repeat('=', 4 - $paddingLen);
		}

		$json = base64_decode(strtr($encoded, '-_', '+/'), true);

		if (false === $json) {
			return null;
		}

		$data = json_decode($json, true);

		if (!is_array($data) or !isset($data['timezone']) or !isset($data['rememberMe'])) {
			return null;
		}

		return [(string)$data['timezone'], (string)$data['rememberMe']];

	}

	/**
	 * Build and return the cookie name.
	 */
	private static function getRememberMeCookieName(): string {

		return Application::getCookiePrefix() . 'RememberMe';

	}

	/**
	 * Validates a time zone identifier and returns a DateTimeZone instance.
	 *
	 * If the given identifier is not in the list of valid time zones,
	 * falls back to the system default time zone.
	 *
	 * @param  string $timezone IANA time zone identifier.
	 * @return \DateTimeZone
	 */
	public static function getValidTimeZone(string $timezone): \DateTimeZone {

		// checks if time zone name is valid
		if (!in_array($timezone, \DateTimeZone::listIdentifiers())) {
			$timezone = date_default_timezone_get();
		}

		return new \DateTimeZone($timezone);

	}

	/**
	 * Starts impersonating another user.
	 *
	 * Creates a new session for $newUser, storing the current user as the "former" user so
	 * that impersonation can be stopped later.
	 *
	 * @param User $newUser User to impersonate.
	 */
	public function impersonate(User $newUser): void {

		$session = Session::current();
		$session->formerUserId = $this->id;
		$session->userId = $newUser->id;
		$session->store();

		Audit::impersonate($newUser);

	}

	/**
	 * Stops impersonation and restores the former user session.
	 *
	 * @throws \Exception If no active session or no former user is found.
	 */
	public function impersonateStop(): void {

		$session = Session::current();
		if (is_null($session)) {
			throw new \Exception('No active session found.');
		}

		$impersonatedUser = $session->getUser();
		$formerUser = $session->getFormerUser();

		if (!$formerUser) {
			throw new \Exception('No former user to stop impersonation.');
		}

		Database::run('UPDATE `sessions` SET `user_id` = `former_user_id`, `former_user_id` = NULL WHERE `id` = ?', [session_id()]);

		Audit::impersonateStop($impersonatedUser, $formerUser);

	}

	/**
	 * Returns true if this user, or the former user (when impersonating), is super user.
	 */
	public function isSuper(): bool {

		if ($this->__get('super')) {
			return true;
		}

		// check former user when impersonating
		$session = Session::current();
		if (is_null($session)) {
			return false;
		}

		// get former user
		$formerUser = $session->getFormerUser();
		if ($formerUser?->super) {
			return true;
		}

		return false;

	}

	/**
	 * Checks whether this user can be safely deleted.
	 *
	 * A user is deletable if:
	 * - no inverse foreign-key constraints prevent deletion, and
	 * - it is not the same user as the currently logged-in user.
	 */
	public function isDeletable(): bool {

		$app = Application::getInstance();
		$currentUser = $app->currentUser;

		// Typed properties may be uninitialized in headless or partially-bootstrapped contexts.
		if (isset($this->id) and $currentUser instanceof self and isset($currentUser->id) and $this->id == $currentUser->id) {
			return false;
		}

		return parent::isDeletable();

	}

	/**
	 * Check if the localeId parameter has been set and returns true if so.
	 */
	public function isLocaleSet(): bool {

		return isset($this->localeId) ? (bool)$this->localeId : false;

	}

	/**
	 * Returns the default landing module/action for this user.
	 *
	 * Reads the user's default Rule/Module association and returns an object
	 * with "module" and "action" properties, or null if none is defined.
	 * The result is cached.
	 */
	public function landing(): ?\stdClass {

		if (!$this->issetCache('landing')) {

			$query =
				'SELECT m.`name` AS `module`, r.`action`
				FROM `acl` AS a
				INNER JOIN `rules` AS r ON r.`id` = a.`rule_id`
				INNER JOIN `modules` AS m ON m.`id` = r.`module_id`
				WHERE a.`is_default` = 1
				AND a.`group_id` = ?';

			$this->setCache('landing', Database::load($query, [$this->__get('groupId')], Database::OBJECT));

		}

		return $this->getCache('landing');

	}

	/**
	 * Attempts to auto-login using the "remember me" cookie.
	 *
	 * If a valid remember-me token is found, loads the related user, creates
	 * a new session, renews the remember-me token and sets the Application
	 * current user.
	 *
	 * @return bool True on successful auto-login, false otherwise.
	 */
	public static function loginByRememberMe(): bool {

		// get the cookie content
		$cookieContent = self::getRememberMeCookie();
		$cookieName = self::getRememberMeCookieName();

		// check if cookie exists
		if (is_null($cookieContent)) {
			if (isset($_COOKIE[$cookieName])) {
				setcookie($cookieName, '', Application::getCookieParams(-1));
			}
			return false;
		}

		// try to load user
		$user = UserRemember::getUserByRememberMe($cookieContent->rememberMe);

		// if user exists, return it
		if (is_a($user, 'Pair\Models\User')) {

			// prevent remember-me login for disabled/locked users
			if (!$user->enabled or $user->faults > 9) {
				$user->unsetRememberMe();
				return false;
			}

			// hook for tasks to be executed before remember-me login
			$user->beforeRememberMeLogin();

			$user->createSession($cookieContent->timezone);

			if (!$user->renewRememberMe()) {
				setcookie($cookieName, '', Application::getCookieParams(-1));
				return false;
			}

			$app = Application::getInstance();
			$app->setCurrentUser($user);

			Audit::rememberMeLogin();

			// hook for tasks to be executed after remember-me login
			$user->afterRememberMeLogin();

			return true;

		}

		// remove unknown or stale remember-me cookies
		setcookie($cookieName, '', Application::getCookieParams(-1));

		// login unsucceded
		return false;

	}

	/**
	 * Sets to 0 faults counter property.
	 */
	public function resetFaults(): bool {

		$this->faults = 0;
		return $this->update('faults');

	}

	/**
	 * Redirect user’s browser to his default landing web-page.
	 *
	 * @throws	\Exception	if no landing page is defined for this user group.
	 */
	public function redirectToDefault() {

		$app	 = Application::getInstance();
		$landing = $this->landing();

		if (!is_a($landing, '\stdClass') or !isset($landing->module)) {
			throw new \Exception('No landing page defined for this user group.');
		}

		$app->redirect($landing->module . '/' . $landing->action);

	}

	/**
	 * Renews the remember-me token for this user.
	 *
	 * Rotates the current remember-me token and refreshes the browser cookie with a new expiration date.
	 *
	 * @return bool True if the cookie was updated, false otherwise.
	 */
	public function renewRememberMe(): bool {

		// build the cookie name
		$cookieName = self::getRememberMeCookieName();

		// check if cookie exists
		if (!isset($_COOKIE[$cookieName])) {
			return false;
		}

		$cookieContent = self::getRememberMeCookie();
		if (is_null($cookieContent)) {
			setcookie($cookieName, '', Application::getCookieParams(-1));
			return false;
		}

		$newRememberMe = null;

		try {
			$newRememberMe = self::getSecureRandomString(32);
		} catch (\Throwable $e) {
			return false;
		}

		$newRememberMeHash = self::getRememberMeTokenHash($newRememberMe);
		$currentRememberMeHash = self::getRememberMeTokenHash($cookieContent->rememberMe);

		// hook for tasks to be executed before remember-me token renewal
		$this->beforeRememberMeRenew();

		// rotate remember-me token and keep compatibility with legacy plain-text storage
		$updated = Database::run(
			'UPDATE `user_remembers` SET `remember_me` = ?, `created_at` = NOW() WHERE `user_id` = ? AND (`remember_me` = ? OR `remember_me` = ?)',
			[$newRememberMeHash, $this->id, $currentRememberMeHash, $cookieContent->rememberMe]
		);

		if (!$updated) {
			setcookie($cookieName, '', Application::getCookieParams(-1));
			return false;
		}

		// The renewal only rotates the current token; other remembered devices remain valid.
		try {
			$content = self::buildRememberMeCookiePayload($cookieContent->timezone, $newRememberMe);
		} catch (\Throwable $e) {
			return false;
		}

		// expires in 30 days
		$expires = time() + 2592000;

		// set cookie and return the result
		$result = setcookie($cookieName, $content, Application::getCookieParams($expires));

		// hook for tasks to be executed after remember-me token renewal
		$this->afterRememberMeRenew();

		return $result;

	}

	/**
	 * Applies a password reset for this user. Updates the stored password hash, logs the change, creates
	 * a new session and resets the login fault counter.
	 *
	 * @param  string $newPassword New password to set.
	 * @param  string $timezone    IANA time zone identifier.
	 * @return bool                True on success, false otherwise.
	 */
	public function setNewPassword(string $newPassword, string $timezone): bool {

		$this->pwReset = null;
		$this->hash = static::getHashedPasswordWithSalt($newPassword);

		if (!$this->store()) {
			return false;
		}

		Audit::passwordChanged($this);

		// creates session for this user
		$this->createSession($timezone);
		$this->resetFaults();

		return true;

	}

	/**
	 * Removes the current remember-me token from DB and browser cookie. Used on logout to invalidate the
	 * remember-me association.
	 *
	 * @return bool True if the cookie was removed, false otherwise.
	 */
	public function unsetRememberMe(): bool {

		// build the cookie name
		$cookieContent = self::getRememberMeCookie();
		$cookieName = self::getRememberMeCookieName();

		// check if cookie exists
		if (is_null($cookieContent)) {
			// Without a cookie we cannot identify the current device token, so other devices are left untouched.
			return setcookie($cookieName, '', Application::getCookieParams(-1));
		}

		// hook for tasks to be executed before remember-me token revocation
		$this->beforeRememberMeUnset();

		// delete the current remember-me DB record
		$currentRememberMeHash = self::getRememberMeTokenHash($cookieContent->rememberMe);

		Database::run(
			'DELETE FROM `user_remembers` WHERE `user_id` = ? AND (`remember_me` = ? OR `remember_me` = ?)',
			[$this->id, $currentRememberMeHash, $cookieContent->rememberMe]
		);

		// delete the current remember-me Cookie
		$result = setcookie($cookieName, '', Application::getCookieParams(-1));

		// hook for tasks to be executed after remember-me token revocation
		$this->afterRememberMeUnset();

		return $result;

	}

}
