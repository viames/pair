<?php

declare(strict_types=1);

namespace Pair\Http;

/**
 * Interpret request metadata without bootstrapping a session or consulting globals.
 *
 * @internal
 */
final class RequestHeaders {

	/** Detect HTTPS on the origin or upstream of a reverse proxy. */
	public static function isSecure(array $server): bool {

		$https = strtolower(trim((string)($server['HTTPS'] ?? '')));
		if ($https !== '' and $https !== 'off') {
			return true;
		}

		if ((string)($server['SERVER_PORT'] ?? '') === '443') {
			return true;
		}

		$forwardedProto = strtolower(trim((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')));
		if ($forwardedProto !== '') {
			foreach (explode(',', $forwardedProto) as $proto) {
				if (trim($proto) === 'https') {
					return true;
				}
			}
		}

		$forwardedSsl = strtolower(trim((string)($server['HTTP_X_FORWARDED_SSL'] ?? '')));
		if ($forwardedSsl === 'on' or $forwardedSsl === '1') {
			return true;
		}

		$requestScheme = strtolower(trim((string)($server['REQUEST_SCHEME'] ?? '')));
		if ($requestScheme === 'https') {
			return true;
		}

		$cloudflareVisitor = strtolower(trim((string)($server['HTTP_CF_VISITOR'] ?? '')));
		if ($cloudflareVisitor !== '' and str_contains($cloudflareVisitor, '"scheme":"https"')) {
			return true;
		}

		return false;

	}

	/** Distinguish navigation from requests that need a data response on session expiry. */
	public static function expectsData(array $server): bool {

		$fetchDestination = strtolower(trim((string)($server['HTTP_SEC_FETCH_DEST'] ?? '')));
		$fetchMode = strtolower(trim((string)($server['HTTP_SEC_FETCH_MODE'] ?? '')));

		// Browser navigation metadata takes precedence over inherited AJAX or JSON headers.
		if ('navigate' === $fetchMode or in_array($fetchDestination, ['document', 'iframe', 'frame'], true)) {
			return false;
		}

		$requestedWith = strtolower(trim((string)($server['HTTP_X_REQUESTED_WITH'] ?? '')));

		// Explicit background requests still need a readable 401, including HTML fragments.
		if ('empty' === $fetchDestination or in_array($requestedWith, ['xmlhttprequest', 'pairrouter'], true)) {
			return true;
		}

		$contentType = strtolower(trim((string)($server['CONTENT_TYPE'] ?? '')));

		if (str_contains($contentType, 'application/json')) {
			return true;
		}

		$acceptHeader = strtolower(trim((string)($server['HTTP_ACCEPT'] ?? '')));
		$htmlQuality = 0.0;
		$jsonQuality = 0.0;

		// Legacy browsers or proxies may omit Fetch Metadata and accept both HTML and JSON.
		foreach (explode(',', $acceptHeader) as $range) {
			$parts = array_map('trim', explode(';', $range));
			$mediaType = array_shift($parts);
			$quality = 1.0;

			foreach ($parts as $parameter) {
				if (preg_match('/^q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/D', $parameter, $matches)) {
					$quality = (float)$matches[1];
				}
			}

			if (in_array($mediaType, ['text/html', 'application/xhtml+xml'], true)) {
				$htmlQuality = max($htmlQuality, $quality);
			} else if (in_array($mediaType, ['application/json', 'application/problem+json'], true)) {
				$jsonQuality = max($jsonQuality, $quality);
			}
		}

		return $jsonQuality > $htmlQuality;

	}

}
