<?php

namespace Pair\Models;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Database;

/**
 * @property-read string|null $id
 * @property-write string $id
 * @property-read int|null $userId
 * @property-write int|numeric-string|null $userId
 * @property-read \DateTime|null $startTime
 * @property-write \DateTime|string|int $startTime
 * @property-read float|null $timezoneOffset
 * @property-write float|numeric-string|null $timezoneOffset
 * @property string|null $timezoneName
 * @property-read int|null $formerUserId
 * @property-write int|numeric-string|null $formerUserId
 */
class Session extends ActiveRecord {

	/**
	 * Property that binds db field id.
	 */
	protected string $id;

	/**
	 * Property that binds db field user_id.
	 */
	protected ?int $userId = null;

	/**
	 * Property that binds db field start_time.
	 */
	protected \DateTime $startTime;

	/**
	 * Property that binds db field timezone_offset.
	 */
	protected ?float $timezoneOffset = null;

	/**
	 * Property that binds db field timezone_name.
	 */
	protected ?string $timezoneName = null;

	/**
	 * Property that binds db field former_user_id.
	 */
	protected ?int $formerUserId = null;

	/**
	 * Cached current session for the active PHP request.
	 */
	private static ?self $currentSession = null;

	/**
	 * Session id used for the cached current session.
	 */
	private static ?string $currentSessionId = null;

	/**
	 * Session cleanup durations already executed during the current PHP request.
	 *
	 * @var	array<int, bool>
	 */
	private static array $cleanedSessionTimes = [];

	/**
	 * Name of related db table.
	 */
	const TABLE_NAME = 'sessions';

	/**
	 * Name of primary key db field.
	 */
	const TABLE_KEY = 'id';

	/**
	 * Table structure [Field => Type, Null, Key, Default, Extra].
	 */
	const TABLE_DESCRIPTION = [
		'id'				=> ['varchar(100)', 'NO', 'PRI', '', ''],
		'user_id'			=> ['int unsigned', 'YES', 'MUL', 'NULL', ''],
		'start_time'		=> ['datetime', 'NO', '', 'NULL', ''],
		'timezone_offset'	=> ['decimal(2,1)', 'YES', '', 'NULL', ''],
		'timezone_name'		=> ['varchar(100)', 'YES', '', 'NULL', ''],
		'former_user_id'	=> ['int unsigned', 'YES', '', 'NULL', '']
	];

	/**
	 * Method called by constructor just after having populated the object.
	 */
	protected function _init(): void {

		$this->bindAsDatetime('startTime');

		$this->bindAsFloat('timezoneOffset');

		$this->bindAsInteger('userId', 'formerUserId');

	}

	/**
	 * Coordinate periodic bulk deletion across workers sharing the application temp directory.
	 * Each presented session is still checked for expiration independently.
	 */
	public static function cleanIfDue(int $sessionTime): void {

		$interval = (int)Env::get('PAIR_SESSION_CLEANUP_INTERVAL');
		if ($interval <= 0 or !defined('TEMP_PATH')) {
			self::cleanOlderThan($sessionTime);
			return;
		}

		if (!is_dir(TEMP_PATH)) {
			@mkdir(TEMP_PATH, 0700, true);
		}
		$file = TEMP_PATH . 'session-cleanup.lock';
		$handle = is_link($file) ? false : @fopen($file, 'c+');
		if (!$handle) {
			// Retain the previous cleanup behavior on read-only deployments.
			self::cleanOlderThan($sessionTime);
			return;
		}

		try {
			if (!flock($handle, LOCK_EX | LOCK_NB, $busy)) {
				if (!$busy) {
					self::cleanOlderThan($sessionTime);
				}
				return;
			}

			// A changed lifetime or a clock rollback invalidates the previous marker.
			[$last, $minutes] = array_pad(explode(' ', (string)fgets($handle, 64)), 2, null);
			$age = time() - (int)$last;
			if ($sessionTime === (int)$minutes and $age >= 0 and $age < $interval) {
				return;
			}

			self::cleanOlderThan($sessionTime);
			// Record only successful cleanup. A failed query must be retryable.
			rewind($handle);
			ftruncate($handle, 0);
			fwrite($handle, time() . ' ' . $sessionTime);
		} finally {
			fclose($handle);
		}

	}

	/**
	 * Deletes expired sessions from database, based on sessionTime param and user’s time zone.
	 *
	 * @param	int	$sessionTime	Session time in minutes.
	 */
	public static function cleanOlderThan(int $sessionTime): void {

		if (isset(self::$cleanedSessionTimes[$sessionTime])) {
			return;
		}

		// converts to current time zone
		$dateTime  = new \DateTime();
		$startTime = $dateTime->format('Y-m-d H:i:s');

		Database::run('DELETE FROM `sessions` WHERE `start_time` < DATE_SUB(?, INTERVAL '. (int)$sessionTime .' MINUTE)', [$startTime]);
		self::$cleanedSessionTimes[$sessionTime] = true;

	}

	/**
	 * Return the current Session object or null if not found.
	 */
	public static function current(): ?self {

		$sessionId = session_id();

		if ('' === $sessionId) {
			return null;
		}

		if (self::$currentSessionId === $sessionId) {
			return self::$currentSession;
		}

		// Cache the ActiveRecord instance because many framework helpers ask for it per request.
		self::$currentSessionId = $sessionId;
		self::$currentSession = Session::find($sessionId);

		return self::$currentSession;

	}

	/**
	 * Destroy the current session and delete the session cookie.
	 */
	public static function destroy(): void {

		Application::configureNativeSessionCookie();
		$sessionName = session_name();

		// Delete the app-scoped native session cookie using the same path and flags used to create it.
		if (isset($_COOKIE[$sessionName])) {
			setcookie($sessionName, '', Application::getSessionCookieParams(time() - 3600));
			unset($_COOKIE[$sessionName]);
		}

		// Destroy the active PHP session data when a session is currently open.
		if (PHP_SESSION_ACTIVE === session_status()) {
			session_destroy();
		}

		self::$currentSession = null;
		self::$currentSessionId = null;

	}

	/**
	 * Extend the session timeout without rewriting an unchanged DATETIME second.
	 */
	public function extendTimeout() {

		$this->extendTimeoutAt(new \DateTime());

	}

	/**
	 * Preserve the current in-memory activity time and persist every new database second.
	 */
	private function extendTimeoutAt(\DateTime $now): void {

		$sameSecond = (isset($this->startTime)
			and $this->startTime->getTimestamp() === $now->getTimestamp()
			and $this->startTime->format('Y-m-d H:i:s') === $now->format('Y-m-d H:i:s'));
		$this->startTime = $now;
		if (!$sameSecond) {
			$this->update('startTime');
		}

	}

    /**
     * Get a value from the session.
     *
     * @param string $key The key of the session value.
     * @return mixed The session value or null if not found.
     */

	 public static function get(string $key): mixed {

        return $_SESSION[$key] ?? null;

    }

	/**
	 * Returns an array with the object property names and corresponding columns in the db.
	 */
	protected static function getBinds(): array {

		$binds = [
			'id'				=> 'id',
			'userId'			=> 'user_id',
			'startTime'			=> 'start_time',
			'timezoneOffset'	=> 'timezone_offset',
			'timezoneName'		=> 'timezone_name',
			'formerUserId'		=> 'former_user_id'
		];

		return $binds;

	}

	/**
	 * Returns the former user associated to the session, if present.
	 */
	public function getFormerUser(): ?User {

		if (!isset($this->formerUserId)) {
			return null;
		}

		if (!$this->issetCache('formerUser')) {
			$userClass = Application::getInstance()->userClass;
			$formerUser = new $userClass($this->formerUserId);
			$this->setCache('formerUser', $formerUser->isLoaded() ? $formerUser : null);
		}

		return $this->getCache('formerUser');

	}

	/**
	 * Return the User object of this Session, if exists. Cached method.
	 */
	public function getUser(): ?User {

		if (!isset($this->userId)) {
			return null;
		}

		if (!$this->issetCache('user')) {
			$userClass = Application::getInstance()->userClass;
			$user = new $userClass($this->userId);
			$this->setCache('user', $user->isLoaded() ? $user : null);
		}

		return $this->getCache('user');

	}

	/**
	 * Check if a value exists in the session.
	 */
	public static function has(string $key): bool {

		return isset($_SESSION[$key]);

	}

	/**
	 * Returns true if the session has a former user.
	 */
	public function hasFormerUser(): bool {

		return !in_array($this->__get('formerUserId'),  [null, '']);

	}

	/**
	 * Checks if a Session object is expired after sessionTime passed as parameter.
	 *
	 * @param	int	$sessionTime	Session time in minutes.
	 */
	public function isExpired(int $sessionTime): bool {

		if (!isset($this->startTime)) {
			return true;
		}

		// creates expiring date subtracting sessionTime interval
		$expire = new \DateTime('now', new \DateTimeZone(BASE_TIMEZONE));
		$expire->sub(new \DateInterval('PT' . (int)$sessionTime . 'M'));

		return ($this->startTime < $expire);

	}

	/**
	 * Set a value into the session.
	 * 
	 * @param	string	$key Key to set.
	 * @param	mixed	$value Value to set.
	 */
	public static function set(string $key, mixed $value): void {

		$_SESSION[$key] = $value;

	}

	/**
	 * Store the former User or children object of this Session object into a cache.
	 *
	 * @param	User	$formerUser User to set.
	 */
	public function setFormerUser(User $formerUser) {

		$this->setCache('formerUser', $formerUser);

	}

	/**
	 * Store the User or children object of this Session object into a cache.
	 *
	 * @param	User	$user User to set.
	 */
	public function setUser(User $user): void {

		$this->setCache('user', $user);

	}

	/**
	 * Unset a value from the session.
	 * 
	 * @param	string	$key Key to unset.
	 */
	public static function unset(string $key): void {

		if (isset($_SESSION[$key])) {
			unset($_SESSION[$key]);
		}

	}

}
