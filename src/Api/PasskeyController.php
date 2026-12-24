<?php

namespace Pair\Api;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Http\JsonResponse;
use Pair\Http\ResponseInterface;
use Pair\Models\User;
use Pair\Models\UserPasskey;
use Pair\Orm\Database;
use Pair\Services\PasskeyAuth;

/**
 * API controller base class with ready-to-use Passkey endpoints.
 *
 * Endpoints:
 * - POST /api/passkey/login/options
 * - POST /api/passkey/login/verify
 * - POST /api/passkey/register/options        (requires sid)
 * - POST /api/passkey/register/verify         (requires sid)
 * - GET  /api/passkey/list                    (requires sid)
 * - DELETE /api/passkey/revoke/{id}           (requires sid)
 *
 * Applications can extend this class directly:
 * class ApiController extends \Pair\Api\PasskeyController {}
 */
abstract class PasskeyController extends CrudController {

	/**
	 * Cached PasskeyAuth service.
	 */
	private ?PasskeyAuth $passkeyAuth = null;

	/**
	 * Handle all passkey endpoints by URL params and bubble explicit responses when available.
	 */
	public function passkeyAction(): mixed {

		$resource = strtolower((string)$this->router->getParam(0));
		$operation = strtolower((string)$this->router->getParam(1));
		$method = strtoupper($this->request->method());

		if ('login' == $resource and 'options' == $operation and 'POST' == $method) {
			return $this->passkeyLoginOptions();
		}

		if ('login' == $resource and 'verify' == $operation and 'POST' == $method) {
			return $this->passkeyLoginVerify();
		}

		if ('register' == $resource and 'options' == $operation and 'POST' == $method) {
			return $this->passkeyRegisterOptions();
		}

		if ('register' == $resource and 'verify' == $operation and 'POST' == $method) {
			return $this->passkeyRegisterVerify();
		}

		if ('list' == $resource and 'GET' == $method) {
			return $this->passkeyList();
		}

		if ('revoke' == $resource and 'DELETE' == $method) {
			return $this->passkeyRevoke();
		}

		return $this->errorResponse('NOT_FOUND', [
			'action' => 'passkey',
			'resource' => $resource,
			'operation' => $operation
		]);

	}

	/**
	 * Returns optional JSON body for POST requests or an explicit API error response.
	 *
	 * Empty JSON body is converted to an empty array.
	 *
	 * @return array<string,mixed>|ApiErrorResponse
	 */
	private function optionalJsonPostOrResponse(): array|ApiErrorResponse {

		if ('POST' !== $this->request->method()) {
			return $this->errorResponse('METHOD_NOT_ALLOWED', ['expected' => 'POST', 'actual' => $this->request->method()]);
		}

		if (!$this->request->isJson()) {
			return $this->errorResponse('UNSUPPORTED_MEDIA_TYPE', ['expected' => 'application/json']);
		}

		$body = $this->request->json();

		// Request::json() also returns null for malformed or scalar input.
		if (is_null($body) and '' === $this->request->rawBody()) {
			return [];
		}

		if (!is_array($body)) {
			return $this->errorResponse('INVALID_OBJECT', ['field' => 'body']);
		}

		return $body;

	}

	/**
	 * Returns optional JSON body for POST requests through the legacy terminate-on-error bridge.
	 *
	 * Empty JSON body is converted to an empty array.
	 *
	 * @return array<string,mixed>
	 */
	private function optionalJsonPost(): array {

		$result = $this->optionalJsonPostOrResponse();

		// Preserve the legacy helper contract for callers that still expect immediate output.
		if ($result instanceof ApiErrorResponse) {
			$result->send();
			exit();
		}

		return $result;

	}

	/**
	 * Resolve an user by login identifier (username or email by config).
	 */
	private function getUserByLoginIdentifier(string $identifier): ?User {

		$identifier = trim($identifier);

		if ('' === $identifier) {
			return null;
		}

		$field = Env::get('PAIR_AUTH_BY_EMAIL') ? 'email' : 'username';
		$userClass = Application::getInstance()->userClass;
		$tableName = defined($userClass . '::TABLE_NAME') ? $userClass::TABLE_NAME : 'users';
		$query = 'SELECT * FROM `' . $tableName . '` WHERE `' . $field . '` = ? LIMIT 1';

		$user = $userClass::getObjectByQuery($query, [$identifier]);

		return is_a($user, 'Pair\Models\User') ? $user : null;

	}

	/**
	 * Returns normalized timezone or UTC fallback.
	 */
	private function normalizeTimezone(?string $timezone): string {

		$timezone = trim((string)$timezone);

		if ('' !== $timezone and in_array($timezone, \DateTimeZone::listIdentifiers())) {
			return $timezone;
		}

		return 'UTC';

	}

	/**
	 * Returns the passkey service instance.
	 */
	private function passkey(): PasskeyAuth {

		if (!$this->passkeyAuth) {
			$this->passkeyAuth = new PasskeyAuth();
		}

		return $this->passkeyAuth;

	}

	/**
	 * Endpoint: GET /api/passkey/list.
	 * Returns an explicit JSON response containing the authenticated user's active passkeys.
	 */
	private function passkeyList(): ResponseInterface {

		$user = $this->requireAuthOrResponse();

		// Bubble the auth guard as an explicit response on the migrated v4 passkey path.
		if ($user instanceof ApiErrorResponse) {
			return $user;
		}

		$data = [];

		$query =
			'SELECT *
			FROM `user_passkeys`
			WHERE `user_id` = ?
			AND `revoked_at` IS NULL
			ORDER BY `created_at` DESC';

		$rows = Database::load($query, [$user->id], Database::OBJECT_LIST);

		foreach ($rows as $row) {
			$transports = [];

			if (isset($row->transports) and is_string($row->transports) and '' !== trim($row->transports)) {
				$decoded = json_decode($row->transports, true);
				if (is_array($decoded)) {
					$transports = array_values($decoded);
				}
			}

			$data[] = [
				'id' => intval($row->id ?? 0),
				'label' => $row->label ?? null,
				'credentialId' => $row->credential_id ?? null,
				'createdAt' => $row->created_at ?? null,
				'lastUsedAt' => $row->last_used_at ?? null,
				'transports' => $transports
			];
		}

		return ApiResponse::jsonResponse($data);

	}

	/**
	 * Endpoint: POST /api/passkey/login/options.
	 * Returns an explicit JSON response containing the WebAuthn publicKey options payload.
	 */
	private function passkeyLoginOptions(): ResponseInterface {

		$body = $this->optionalJsonPostOrResponse();

		if ($body instanceof ApiErrorResponse) {
			return $body;
		}

		$identifier = trim((string)($body['username'] ?? ''));
		$user = $identifier ? $this->getUserByLoginIdentifier($identifier) : null;

		$options = $this->passkey()->beginAuthentication($user);

		return ApiResponse::jsonResponse(['publicKey' => $options]);

	}

	/**
	 * Endpoint: POST /api/passkey/login/verify.
	 * Returns an explicit JSON response when the passkey assertion is verified successfully.
	 */
	private function passkeyLoginVerify(): ResponseInterface {

		$body = $this->optionalJsonPostOrResponse();

		if ($body instanceof ApiErrorResponse) {
			return $body;
		}

		$credential = (isset($body['credential']) and is_array($body['credential'])) ? $body['credential'] : null;

		if (!$credential) {
			return $this->errorResponse('BAD_REQUEST', ['detail' => ApiResponse::localizedMessage('API_DETAIL_MISSING_PASSKEY_CREDENTIAL_PAYLOAD')]);
		}

		$identifier = trim((string)($body['username'] ?? ''));
		$user = $identifier ? $this->getUserByLoginIdentifier($identifier) : null;
		$timezone = $this->normalizeTimezone($body['timezone'] ?? null);
		$result = $this->passkey()->completeAuthentication($credential, $timezone, $user);

		if ($result->error) {
			return $this->errorResponse('AUTH_INVALID_CREDENTIALS');
		}

		$destinationUrl = null;
		$rawPage = trim((string)$this->getPersistentState('lastRequestedUrl'));
		$page = Application::sanitizeInternalRedirectUrl($rawPage);

		if ('' !== $rawPage) {
			// discard tampered external redirect cookies before returning a JSON navigation target.
			$this->unsetPersistentState('lastRequestedUrl');
		}

		if (!is_null($page)) {
			$destinationUrl = $page;
		}

		if (!$destinationUrl) {
			$userClass = Application::getInstance()->userClass;
			$loggedUser = new $userClass((int)$result->userId);
			$landing = $loggedUser->landing();

			if (is_object($landing) and isset($landing->module)) {
				$destinationUrl = (string)$landing->module . '/' . (string)($landing->action ?? 'default');
			}
		}

		if (!$destinationUrl) {
			$destinationUrl = 'user/profile';
		}

		return ApiResponse::jsonResponse([
			'message' => ApiResponse::localizedMessage('API_MESSAGE_AUTHENTICATED'),
			'userId' => $result->userId,
			'sessionId' => $result->sessionId,
			'redirectUrl' => $destinationUrl
		]);

	}

	/**
	 * Endpoint: POST /api/passkey/register/options.
	 * Returns an explicit JSON response containing the WebAuthn publicKey options payload.
	 */
	private function passkeyRegisterOptions(): ResponseInterface {

		$user = $this->requireAuthOrResponse();

		// Bubble the auth guard as an explicit response on the migrated v4 passkey path.
		if ($user instanceof ApiErrorResponse) {
			return $user;
		}

		$body = $this->optionalJsonPostOrResponse();

		if ($body instanceof ApiErrorResponse) {
			return $body;
		}

		$displayName = trim((string)($body['displayName'] ?? ''));

		$options = $this->passkey()->beginRegistration($user, ('' === $displayName ? null : $displayName));

		return ApiResponse::jsonResponse(['publicKey' => $options]);

	}

	/**
	 * Endpoint: POST /api/passkey/register/verify.
	 * Returns an explicit JSON response when the passkey registration succeeds.
	 */
	private function passkeyRegisterVerify(): ResponseInterface {

		$user = $this->requireAuthOrResponse();

		// Bubble the auth guard as an explicit response on the migrated v4 passkey path.
		if ($user instanceof ApiErrorResponse) {
			return $user;
		}

		$body = $this->optionalJsonPostOrResponse();

		if ($body instanceof ApiErrorResponse) {
			return $body;
		}

		$credential = (isset($body['credential']) and is_array($body['credential'])) ? $body['credential'] : null;

		if (!$credential) {
			return $this->errorResponse('BAD_REQUEST', ['detail' => ApiResponse::localizedMessage('API_DETAIL_MISSING_PASSKEY_CREDENTIAL_PAYLOAD')]);
		}

		$label = trim((string)($body['label'] ?? ''));
		$passkey = $this->passkey()->registerCredential($user, $credential, ('' === $label ? null : $label));

		return ApiResponse::jsonResponse([
			'message' => ApiResponse::localizedMessage('API_MESSAGE_PASSKEY_REGISTERED'),
			'passkey' => [
				'id' => $passkey->id,
				'label' => $passkey->label,
				'credentialId' => $passkey->credentialId,
				'createdAt' => $passkey->createdAt?->format('Y-m-d H:i:s')
			]
		], 201);

	}

	/**
	 * Endpoint: DELETE /api/passkey/revoke/{id}.
	 * Returns an explicit JSON response with HTTP 204 when the passkey is revoked successfully.
	 */
	private function passkeyRevoke(): ResponseInterface {

		$user = $this->requireAuthOrResponse();

		// Bubble the auth guard as an explicit response on the migrated v4 passkey path.
		if ($user instanceof ApiErrorResponse) {
			return $user;
		}

		$passkeyId = intval((string)$this->router->getParam(1));

		if ($passkeyId < 1) {
			return $this->errorResponse('BAD_REQUEST', ['detail' => ApiResponse::localizedMessage('API_DETAIL_INVALID_PASSKEY_ID')]);
		}

		$passkey = new UserPasskey($passkeyId);

		if (!$passkey->isLoaded() or $passkey->userId !== $user->id) {
			return $this->errorResponse('NOT_FOUND', ['detail' => ApiResponse::localizedMessage('API_DETAIL_PASSKEY_NOT_FOUND')]);
		}

		if (!$passkey->isRevoked() and !$passkey->revoke()) {
			return $this->errorResponse('INTERNAL_SERVER_ERROR', ['detail' => ApiResponse::localizedMessage('API_DETAIL_UNABLE_TO_REVOKE_PASSKEY')]);
		}

		return ApiResponse::jsonResponse(null, 204);

	}

}
