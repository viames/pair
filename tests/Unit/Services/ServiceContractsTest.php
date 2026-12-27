<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Services;

use Pair\Contracts\CheckoutInterface;
use Pair\Contracts\EmbeddingInterface;
use Pair\Contracts\FileStorageInterface;
use Pair\Contracts\MailTransportInterface;
use Pair\Contracts\TextGeneratorInterface;
use Pair\Contracts\TextMessengerInterface;
use Pair\Core\AdapterKeys;
use Pair\Core\Application;
use Pair\Core\RuntimeExtensionInterface;
use Pair\Services\AmazonS3;
use Pair\Services\AmazonSes;
use Pair\Services\ClaudeClient;
use Pair\Services\GeminiClient;
use Pair\Services\OpenAIClient;
use Pair\Services\ResendMailer;
use Pair\Services\Sendmail;
use Pair\Services\SmtpMailer;
use Pair\Services\StripeGateway;
use Pair\Services\TelegramBotClient;
use Pair\Services\WhatsAppCloudClient;
use Pair\Tests\Support\TestCase;

/** Exercise the shared operations without a network or provider credentials. */
class ServiceContractsTest extends TestCase {

	/** Check all supported combinations without constructing any SDK. */
	public function testImplementations(): void {

		$contracts = [
			CheckoutInterface::class => [StripeGateway::class],
			EmbeddingInterface::class => [GeminiClient::class, OpenAIClient::class],
			FileStorageInterface::class => [AmazonS3::class],
			MailTransportInterface::class => [AmazonSes::class, ResendMailer::class, Sendmail::class, SmtpMailer::class],
			TextGeneratorInterface::class => [ClaudeClient::class, GeminiClient::class, OpenAIClient::class],
			TextMessengerInterface::class => [TelegramBotClient::class, WhatsAppCloudClient::class]
		];

		foreach ($contracts as $contract => $classes) {
			foreach ($classes as $class) {
				$this->assertTrue(is_a($class, $contract, true), $class . ' must implement ' . $contract);
			}
		}

	}

	/** An extension can serve one contract while the other capabilities stay dormant. */
	public function testRuntimeExtension(): void {

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->registerRuntimeExtension(new class implements RuntimeExtensionInterface {

			/** Register two independently resolved operations. */
			public function register(Application $app): void {

				$app->adapters()->setFactory(AdapterKeys::EMBEDDINGS, static fn() => throw new \LogicException('Unexpected embedding request'));
				$app->adapters()->setFactory(AdapterKeys::AI, static fn() => new class implements TextGeneratorInterface {

					/** Return a predictable local answer. */
					public function createTextResponse(string $input, array $options = []): string {

						return $options['prefix'] . $input;

					}

				});

			}

		});

		$this->assertTrue($app->hasAdapter(AdapterKeys::EMBEDDINGS));
		$this->assertSame([], $app->adapters()->all());
		$text = $app->adapter(AdapterKeys::AI, TextGeneratorInterface::class);
		$this->assertSame('Local test', $text->createTextResponse('test', ['prefix' => 'Local ']));
		$this->assertSame([AdapterKeys::AI => $text], $app->adapters()->all());
		$this->assertSame($text, $app->adapters()->require(AdapterKeys::AI));

	}

	/** The common operation uses Telegram's existing validation and payload rules. */
	public function testTelegramText(): void {

		$sender = $this->getMockBuilder(TelegramBotClient::class)
			->disableOriginalConstructor()
			->onlyMethods(['call'])
			->getMock();

		$sender->expects($this->once())->method('call')
			->with('sendMessage', ['disable_notification' => true, 'chat_id' => -12, 'text' => 'Hello'])
			->willReturn(['message_id' => 3]);

		$result = $sender->sendText(to: '-12', body: 'Hello', options: ['disable_notification' => true, 'chat_id' => 7]);
		$this->assertSame(['message_id' => 3], $result);

	}

	/** Resolve a public chat link from the known ID without polling the update backlog. */
	public function testTelegramLink(): void {
		$sender = $this->getMockBuilder(TelegramBotClient::class)
			->disableOriginalConstructor()->onlyMethods(['call'])->getMock();
		$sender->expects($this->once())->method('call')
			->with('getChat', ['chat_id' => -12], 'GET')
			->willReturn(['username' => 'example_channel']);
		$this->assertSame('https://t.me/example_channel', $sender->link(-12));
	}

	/** Photo delivery keeps the caption and target ID when using the public sendPhoto method. */
	public function testTelegramPhoto(): void {
		$sender = $this->getMockBuilder(TelegramBotClient::class)
			->disableOriginalConstructor()->onlyMethods(['call'])->getMock();
		$sender->expects($this->once())->method('call')
			->with('sendPhoto', ['chat_id' => -12, 'photo' => 'sample-file-id', 'caption' => 'Chart'])
			->willReturn(['message_id' => 4]);
		$this->assertSame(['message_id' => 4], $sender->sendPhoto(-12, 'sample-file-id', 'Chart'));
	}

}
