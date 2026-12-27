<?php

namespace Pair\Services;

use Pair\Core\Env;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;

/**
 * HTTP client for Google Geocoding requests, including place ID lookups.
 */
class GoogleMapsClient {

	/**
	 * Default connection timeout in seconds.
	 */
	private const DEFAULT_CONNECT_TIMEOUT = 5;

	/**
	 * Default request timeout in seconds.
	 */
	private const DEFAULT_TIMEOUT = 15;

	/**
	 * Base URL for Google Geocoding API requests.
	 */
	private string $geocodingBaseUrl;

	/**
	 * Google Maps Platform server-side API key.
	 */
	private string $apiKey;

	/**
	 * HTTP connect timeout in seconds.
	 */
	private int $connectTimeout;

	/**
	 * HTTP request timeout in seconds.
	 */
	private int $timeout;

	/**
	 * Constructor.
	 *
	 * @param	string|null	$apiKey				Server-side Google Maps API key.
	 * @param	int|null		$timeout			Request timeout in seconds.
	 * @param	int|null		$connectTimeout		Connect timeout in seconds.
	 * @param	string|null	$geocodingBaseUrl	Optional geocoding base URL override.
	 */
	public function __construct(?string $apiKey = null, ?int $timeout = null, ?int $connectTimeout = null, ?string $geocodingBaseUrl = null) {

		$this->apiKey = trim((string)($apiKey ?? Env::get('GOOGLE_MAPS_API_KEY')));
		$this->timeout = max(1, (int)($timeout ?? Env::get('GOOGLE_MAPS_TIMEOUT') ?? self::DEFAULT_TIMEOUT));
		$this->connectTimeout = max(1, (int)($connectTimeout ?? Env::get('GOOGLE_MAPS_CONNECT_TIMEOUT') ?? self::DEFAULT_CONNECT_TIMEOUT));
		$this->geocodingBaseUrl = rtrim((string)($geocodingBaseUrl ?? Env::get('GOOGLE_MAPS_GEOCODING_BASE_URL') ?? 'https://maps.googleapis.com'), '/');

		if ('' === $this->apiKey) {
			throw new PairException('Missing Google Maps API key. Set GOOGLE_MAPS_API_KEY.', ErrorCodes::MISSING_CONFIGURATION);
		}

	}

	/**
	 * Perform a GET request against the Google Geocoding API.
	 *
	 * @param	string	$path	Path relative to the geocoding base URL.
	 * @param	array	$query	Query-string parameters.
	 */
	public function geocodingGet(string $path, array $query = []): array {

		$query['key'] = $this->apiKey;

		$finalUrl = $this->buildUrl($this->geocodingBaseUrl . $path, $query);
		$curl = curl_init($finalUrl);

		if (false === $curl) {
			throw new PairException('Unable to initialize Google Maps HTTP client.', ErrorCodes::GOOGLE_MAPS_ERROR);
		}

		curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, $this->connectTimeout);
		curl_setopt($curl, CURLOPT_HTTPHEADER, ['Accept: application/json']);
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_TIMEOUT, $this->timeout);

		$responseBody = curl_exec($curl);
		$statusCode = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		if (false === $responseBody) {
			$error = curl_error($curl);
			throw new PairException('Google Maps request failed: ' . $error, ErrorCodes::GOOGLE_MAPS_ERROR);
		}

		if ('' === trim($responseBody)) {
			return [];
		}

		$decodedResponse = json_decode($responseBody, true);

		if (!is_array($decodedResponse)) {
			throw new PairException('Google Maps returned an invalid JSON response.', ErrorCodes::GOOGLE_MAPS_ERROR);
		}

		if ($statusCode >= 400) {
			$message = $this->resolveErrorMessage($decodedResponse);
			throw new PairException($message, ErrorCodes::GOOGLE_MAPS_ERROR);
		}

		return $decodedResponse;

	}

	/**
	 * Build the final request URL with query-string parameters.
	 *
	 * @param	string	$url	Absolute URL.
	 * @param	array	$query	Query-string parameters.
	 */
	private function buildUrl(string $url, array $query = []): string {

		if (!count($query)) {
			return $url;
		}

		return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);

	}

	/**
	 * Extract the most useful error message from a Google response payload.
	 *
	 * @param	array	$response	Decoded JSON response.
	 */
	private function resolveErrorMessage(array $response): string {

		if (isset($response['error']['message']) and is_string($response['error']['message']) and '' !== trim($response['error']['message'])) {
			return trim($response['error']['message']);
		}

		if (isset($response['error_message']) and is_string($response['error_message']) and '' !== trim($response['error_message'])) {
			return trim($response['error_message']);
		}

		if (isset($response['status']) and is_string($response['status']) and '' !== trim($response['status'])) {
			return 'Google Maps request failed with status ' . trim($response['status']) . '.';
		}

		return 'Google Maps request failed.';

	}

}
