<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Contracts\MailTransportInterface;
use Pair\Contracts\TextMessengerInterface;
use Pair\Core\Env;
use Pair\Core\Logger;
use Pair\Exceptions\ErrorCodes;
use Pair\Services\AmazonSes;
use Pair\Services\Sendmail;
use Pair\Services\SmtpMailer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Pair\Tests\Support\TestCase;

/**
 * Covers logger behavior that affects request-time instrumentation overhead.
 */
class LoggerTest extends TestCase {

	/** The dev installation includes PSR-3, so consumers may type-hint its standard contract. */
	public function testPsrContract(): void {
		$this->assertInstanceOf(\Psr\Log\LoggerInterface::class, Logger::getInstance());
		$this->assertSame(Logger::getInstance(), Logger::getInstance());
	}

	/**
	 * Prepare runtime state required by LogBar event collection.
	 */
	protected function setUp(): void {

		parent::setUp();

		unset($_ENV['PAIR_LOGGER_DEBUG_ENABLED']);
		unset($_ENV['PAIR_LOGGER_TELEGRAM_BOT_TOKEN']);
		unset($_ENV['TELEGRAM_BOT_TOKEN']);
		Env::clearCache();
		$this->resetLoggerInstance();

	}

	/**
	 * Reset environment state after debug logging tests.
	 */
	protected function tearDown(): void {

		unset($_ENV['PAIR_LOGGER_DEBUG_ENABLED']);
		unset($_ENV['PAIR_LOGGER_TELEGRAM_BOT_TOKEN']);
		unset($_ENV['TELEGRAM_BOT_TOKEN']);
		Env::clearCache();
		$this->resetLoggerInstance();

		parent::tearDown();

	}

	/**
	 * Verify debug logs are disabled by default to avoid high-volume request noise.
	 */
	public function testDebugLoggingIsDisabledByDefault(): void {

		$this->assertFalse($this->debugLoggingEnabled());

	}

	/**
	 * Verify debug logs can still be enabled explicitly when deep instrumentation is needed.
	 */
	public function testDebugLogsCanBeEnabledExplicitly(): void {

		$_ENV['PAIR_LOGGER_DEBUG_ENABLED'] = true;
		Env::clearCache();

		$this->assertTrue($this->debugLoggingEnabled());

	}

	/**
	 * Verify logger Telegram notifications prefer the logger-scoped bot token.
	 */
	public function testLoggerUsesScopedTelegramBotTokenWhenConfigured(): void {

		$_ENV['PAIR_LOGGER_TELEGRAM_BOT_TOKEN'] = 'scoped-token';
		$_ENV['TELEGRAM_BOT_TOKEN'] = 'legacy-token';
		Env::clearCache();

		$this->assertSame('scoped-token', $this->telegramBotToken(Logger::getInstance()));

	}

	/**
	 * Verify existing applications can keep using the legacy generic Telegram bot token.
	 */
	public function testLoggerFallsBackToLegacyTelegramBotToken(): void {

		$_ENV['TELEGRAM_BOT_TOKEN'] = 'legacy-token';
		Env::clearCache();

		$this->assertSame('legacy-token', $this->telegramBotToken(Logger::getInstance()));

	}

	/**
	 * Verify an empty logger-scoped bot token does not block the legacy fallback.
	 */
	public function testLoggerFallsBackWhenScopedTelegramBotTokenIsEmpty(): void {

		$_ENV['PAIR_LOGGER_TELEGRAM_BOT_TOKEN'] = '   ';
		$_ENV['TELEGRAM_BOT_TOKEN'] = 'legacy-token';
		Env::clearCache();

		$this->assertSame('legacy-token', $this->telegramBotToken(Logger::getInstance()));

	}

	/** A mail transport can log a failure without recursively alerting its own recipients. */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testMailDelivery(): void {

		$logger = Logger::getInstance();
		$logger->setEmailRecipients(['ops@example.test', 'invalid', 'ops@example.test']);
		$logger->setEmailThreshold(Logger::ERROR);
		$transport = $this->createMock(MailTransportInterface::class);
		$transport->expects($this->exactly(2))->method('checkConfig');
		$messages = [];
		$transport->expects($this->exactly(2))->method('send')->willReturnCallback(
			static function (array $recipients, string $subject, string $title, string $text) use (&$messages, $logger): void {
				$messages[] = [$recipients, $text];
				if (1 === count($messages)) {
					$logger->error('Transport diagnostic');
					throw new \RuntimeException('Delivery failed');
				}
			}
		);
		$logger->useMailer($transport);
		$logger->warning('Below threshold');

		try {
			$logger->error('First failure');
			$this->fail('The mail error must reach its caller.');
		} catch (\RuntimeException $error) {
			$this->assertSame('Delivery failed', $error->getMessage());
		}

		$logger->error('Second failure');
		$this->assertSame(['ops@example.test'], $messages[0][0]);
		$this->assertStringContainsString('First failure', $messages[0][1]);
		$this->assertStringContainsString('Second failure', $messages[1][1]);

	}

	/** Preserve Telegram filters and isolate delivery failures without a bot token. */
	public function testTelegramDelivery(): void {

		$logger = Logger::getInstance();
		$logger->setTelegramThreshold(Logger::ERROR);
		$logger->setTelegramChatIds([-7, 0, -7, 42]);
		$sender = $this->createMock(TextMessengerInterface::class);
		$sent = [];
		$sender->expects($this->exactly(2))->method('sendText')->willReturnCallback(
			static function (string $to, string $body) use (&$sent): array {
				$sent[] = [$to, $body];
				if ('42' === $to) {
					throw new \RuntimeException('Delivery failed');
				}
				return [];
			}
		);
		$logger->setTelegramSender($sender);
		$logger->warning('Below threshold');
		$logger->error('Telegram failure', ['errorCode' => ErrorCodes::TELEGRAM_FAILURE]);
		$logger->error('Report {id}', ['id' => 12]);
		$logger->setTelegramSender(null);
		$logger->error('No sender');

		$this->assertSame(['-7', '42'], array_column($sent, 0));
		$this->assertStringContainsString('Report 12', $sent[0][1]);
		$this->assertSame($sent[0][1], $sent[1][1]);

	}

	/** Built-in transports replace custom mailers without opening a delivery connection. */
	public function testTransportSelection(): void {

		$logger = Logger::getInstance();
		$logger->useMailer($this->createStub(MailTransportInterface::class));
		$property = new \ReflectionProperty($logger, 'mailer');
		$config = ['fromAddress' => 'from@example.test', 'fromName' => 'Pair'];
		$logger->useTransport('sendmail', $config);
		$this->assertInstanceOf(Sendmail::class, $property->getValue($logger));
		$this->assertNull((new \ReflectionProperty(Logger::class, 'customMailer'))->getValue($logger));
		$logger->useTransport('smtp', $config + ['smtpHost' => 'smtp.test', 'smtpPort' => 25, 'smtpAuth' => false]);
		$this->assertInstanceOf(SmtpMailer::class, $property->getValue($logger));
		$logger->useTransport('ses', $config + ['sesAccessKeyId' => 'id', 'sesSecretAccessKey' => 'key', 'sesRegion' => 'region']);
		$this->assertInstanceOf(AmazonSes::class, $property->getValue($logger));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown transport type: unknown');
		$logger->useTransport('unknown', []);

	}

	/**
	 * Return the private debug logging flag through reflection.
	 */
	private function debugLoggingEnabled(): bool {

		$method = new \ReflectionMethod(Logger::class, 'debugLoggingEnabled');

		return $method->invoke(null);

	}

	/**
	 * Reset the logger singleton so constructor configuration can be tested deterministically.
	 */
	private function resetLoggerInstance(): void {

		$property = new \ReflectionProperty(Logger::class, 'instance');
		$property->setValue(null, null);

	}

	/**
	 * Return the private Telegram bot token value configured on the logger.
	 */
	private function telegramBotToken(Logger $logger): ?string {

		$property = new \ReflectionProperty($logger, 'telegramBotToken');

		return $property->getValue($logger);

	}

}
