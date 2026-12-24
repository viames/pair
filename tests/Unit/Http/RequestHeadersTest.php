<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Http;

use Pair\Http\OutputCompression;
use Pair\Http\RequestHeaders;
use PHPUnit\Framework\TestCase;

/** Exercise web-only decisions independently of the CLI bootstrap. */
final class RequestHeadersTest extends TestCase {

	/** Keep the same detection on direct connections and behind supported proxies. */
	public function testSecureRequest(): void {

		foreach ([
			'HTTPS' => 'on',
			'SERVER_PORT' => 443,
			'HTTP_X_FORWARDED_PROTO' => 'http, HTTPS',
			'HTTP_X_FORWARDED_SSL' => '1',
			'REQUEST_SCHEME' => 'https',
			'HTTP_CF_VISITOR' => '{"scheme":"https"}'
		] as $header => $value) {
			$this->assertTrue(RequestHeaders::isSecure([$header => $value]), $header);
		}

		$this->assertFalse(RequestHeaders::isSecure(['HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'http']));
		$this->assertFalse(RequestHeaders::isSecure([]));

	}

	/** Explicit gzip preferences take precedence over a wildcard. */
	public function testCompression(): void {

		$this->assertFalse(OutputCompression::acceptsGzip('*, gzip;q=0'));
		$this->assertFalse(OutputCompression::acceptsGzip('gzip;q=invalid'));
		$this->assertFalse(OutputCompression::acceptsGzip(''));
		$this->assertTrue(OutputCompression::acceptsGzip(', GZIP;level=1;Q=0.1'));
		$this->assertTrue(OutputCompression::atEdge(['HTTP_CF_VISITOR' => '{"scheme":"http"}']));
		$this->assertSame('on', OutputCompression::mode('YES'));
		$this->assertSame('off', OutputCompression::mode('off'));
		$this->assertSame('auto', OutputCompression::mode('unknown'));

	}

}
