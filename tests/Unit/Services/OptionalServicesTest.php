<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Services;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Services\GoogleGeocoder;
use Pair\Services\GoogleMapsClient;
use Pair\Services\Report;
use Pair\Services\StripeGateway;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Exercise optional integrations without network traffic or real credentials. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OptionalServicesTest extends TestCase {

	/** Keep logging isolated in this process. */
	protected function setUp(): void {

		parent::setUp();
		$_ENV['PAIR_LOGGER_DISABLED'] = true;

	}

	/** Refuse to run a missing-dependency test against an installed provider. */
	private function requireAbsent(string $class): void {

		if (class_exists($class)) {
			$this->markTestSkipped('This test requires a checkout without ' . $class);
		}

	}

	/** Place IDs remain supported by Geocoding after removal of the server-side Places client. */
	public function testPlaceId(): void {
		$client = $this->createMock(GoogleMapsClient::class);
		$client->expects($this->once())->method('geocodingGet')
			->with('/maps/api/geocode/json', ['language' => 'it', 'place_id' => 'sample'])
			->willReturn(['status' => 'OK', 'results' => [['formatted_address' => 'Roma']]]);
		$result = (new GoogleGeocoder($client))->geocodePlaceId(' sample ', ['language' => 'it']);
		$this->assertSame(['formatted_address' => 'Roma'], $result);
		$this->assertFalse(method_exists($client, 'placesGet'));
		$this->assertFalse(method_exists($client, 'placesPost'));
	}

	/** A certificate must be a readable regular file before any request starts. */
	public function testCertificateDirectory(): void {

		$telegram = $this->getMockBuilder(\Pair\Services\TelegramBotClient::class)
			->onlyMethods(['call'])->getMock();
		$telegram->expects($this->never())->method('call');
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::TELEGRAM_FAILURE);
		$telegram->setWebhook('https://example.test/hook', ['certificate' => TEMP_PATH]);

	}

	/** An injected client does not guarantee that the static webhook verifier exists. */
	public function testWebhook(): void {

		$this->requireAbsent(\Stripe\Webhook::class);
		$gateway = new StripeGateway(new \stdClass(), 'local-test');
		$this->expectException(PairException::class);
		$this->expectExceptionMessage('stripe/stripe-php');
		$gateway->constructWebhookEvent('{}', 'test');

	}

	/** Native CSV export remains usable without the Excel dependency. */
	public function testExport(): void {

		$this->requireAbsent(\PhpOffice\PhpSpreadsheet\Spreadsheet::class);
		$report = new class extends Report {
			/** Populate an in-memory report. */
			public function __construct() {
				parent::__construct();
				$this->addColumn('Name');
				$this->addRow(['Anna']);
			}
		};
		$csv = TEMP_PATH . 'optional-' . bin2hex(random_bytes(6)) . '.csv';
		try {
			$this->assertTrue($report->save($csv));
			$this->assertSame("Name\r\nAnna\r\n", file_get_contents($csv));
			$this->expectException(PairException::class);
			$this->expectExceptionCode(ErrorCodes::MISSING_CONFIGURATION);
			$this->expectExceptionMessage('phpoffice/phpspreadsheet');
			$report->save($csv . '.xlsx');
		} finally {
			if (is_file($csv)) {
				unlink($csv);
			}
		}

	}

	/** A delimiter override must leave the default quoting and line endings intact. */
	public function testCsvOptions(): void {
		$report = new class extends Report {
			/** Include the delimiter in a field to exercise CSV quoting. */
			public function __construct() {
				parent::__construct();
				$this->addColumn('Name');
				$this->addColumn('Value');
				$this->addRow(['One;two', 2]);
			}
		};
		$csv = TEMP_PATH . 'format-' . bin2hex(random_bytes(6)) . '.csv';
		try {
			$this->assertSame($report, $report->setBuilder('CSV')->setDownloadFormat('CSV')->setCsvOptions(delimiter: ';'));
			$this->assertTrue($report->save($csv));
			$this->assertSame("Name;Value\r\n\"One;two\";2\r\n", file_get_contents($csv));
		} finally {
			if (is_file($csv)) {
				unlink($csv);
			}
		}
	}

	/** A guest export with no default locale must leave the spreadsheet locale alone. */
	public function testGuestExport(): void {

		(new \ReflectionProperty(\Pair\Models\Locale::class, 'defaultLocaleLoaded'))->setValue(null, true);
		$app = (new \ReflectionClass(\Pair\Core\Application::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(\Pair\Core\Application::class, 'instance'))->setValue(null, $app);
		if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
			// A report without columns uses only the sheet and document metadata.
			$sheet = new class {
				/** Return a stand-in for the first sheet. */
				public function setActiveSheetIndex(int $index): self {
					return $this;
				}

				/** Fluent metadata setters are irrelevant for an empty export. */
				public function __call(string $method, array $args): self {
					return $this;
				}

				/** A locale must never be configured from a missing language. */
				public static function setLocale(string $locale): bool {
					throw new \LogicException('Unexpected locale');
				}
			};
			class_alias($sheet::class, \PhpOffice\PhpSpreadsheet\Spreadsheet::class);
			class_alias($sheet::class, \PhpOffice\PhpSpreadsheet\Settings::class);
		}

		$report = new class extends Report {};
		$this->assertInstanceOf(\PhpOffice\PhpSpreadsheet\Spreadsheet::class, $report->getSpreadsheet());

	}

	/** Direct spreadsheet creation must provide the same diagnostic as save(). */
	public function testSpreadsheet(): void {

		$this->requireAbsent(\PhpOffice\PhpSpreadsheet\Spreadsheet::class);
		$report = new class extends Report {};
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::MISSING_CONFIGURATION);
		$this->expectExceptionMessage('phpoffice/phpspreadsheet');
		$report->getSpreadsheet();

	}

}
