<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Services;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Services\OneSignalNotification;
use Pair\Services\Report;
use Pair\Services\StripeGateway;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Exercise optional integrations without network traffic or real credentials. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OptionalServicesTest extends TestCase {

	/** Keep logging and provider credentials isolated in this process. */
	protected function setUp(): void {

		parent::setUp();
		$_ENV['PAIR_LOGGER_DISABLED'] = true;
		$_ENV['ONE_SIGNAL_APP_ID'] = 'example-app';
		$_ENV['ONE_SIGNAL_REST_API_KEY'] = 'example-key';

	}

	/** Refuse to run a missing-dependency test against an installed provider. */
	private function requireAbsent(string $class): void {

		if (class_exists($class)) {
			$this->markTestSkipped('This test requires a checkout without ' . $class);
		}

	}

	/** All notification entry points preserve their failure contract without Guzzle. */
	public function testSend(): void {

		$this->requireAbsent(\GuzzleHttp\Client::class);
		$this->assertNull(OneSignalNotification::send(['user'], 'Title', 'Body'));
		$this->assertNull(OneSignalNotification::sendToSegment('Users', 'Title', 'Body'));

	}

	/** Cancellation reports failure without attempting to instantiate a missing class. */
	public function testCancel(): void {

		$this->requireAbsent(\GuzzleHttp\Client::class);
		$this->assertFalse(OneSignalNotification::cancel('notification'));

	}

	/** Only JSON objects satisfy the declared response contract. */
	public function testResponseShape(): void {

		$this->requireAbsent(\GuzzleHttp\Client::class);
		$client = new class {
			public static string $payload = '[]';

			/** Return a local response without contacting any provider. */
			public function post(string $url, array $parameters): self {
				return $this;
			}

			/** Supply the current fixture body. */
			public function getBody(): string {
				return self::$payload;
			}
		};
		class_alias($client::class, \GuzzleHttp\Client::class);
		$this->assertNull(OneSignalNotification::send(['user'], 'Title', 'Body'));
		$client::$payload = '{"id":"123"}';
		$this->assertSame('123', OneSignalNotification::send(['user'], 'Title', 'Body')?->id);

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
