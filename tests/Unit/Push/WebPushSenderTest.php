<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Push;

use Pair\Models\PushSubscription;
use Pair\Push\DeliveryResult;
use Pair\Push\Notification;
use Pair\Push\WebPushSender;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Exercise both Web Push protocols through the public sender without a network client. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebPushSenderTest extends TestCase {

	/** Alias isolated fixtures before Composer can load an installed SDK. */
	private function send(string $client): DeliveryResult {

		class_alias($client, \Minishlink\WebPush\WebPush::class);
		class_alias(SubscriptionFixture::class, \Minishlink\WebPush\Subscription::class);
		$_ENV['PUSH_VAPID_PUBLIC'] = 'public-test';
		$_ENV['PUSH_VAPID_PRIVATE'] = 'private-test';
		$_ENV['PUSH_VAPID_SUBJECT'] = 'mailto:test@example.test';

		$target = $this->createStub(PushSubscription::class);
		$target->method('__get')->willReturnMap([
			['endpoint', 'https://web.push.apple.com/id'],
			['p256dh', 'test'],
			['auth', 'auth']
		]);

		return (new WebPushSender())->send(new Notification('Test', 'Hello'), $target);

	}

	/** The single-send API wins when an SDK exposes both methods. */
	public function testModern(): void {

		$result = $this->send(SingleSender::class);
		$this->assertTrue($result->success, (string)$result->error);
		$this->assertFalse($result->shouldDeleteSubscription);

	}

	/** Queued delivery reads the first report and preserves revocation signals. */
	public function testLegacy(): void {

		$result = $this->send(QueuedSender::class);
		$this->assertFalse($result->success);
		$this->assertSame(410, $result->statusCode, (string)$result->error);
		$this->assertSame('Gone', $result->error);
		$this->assertTrue($result->shouldDeleteSubscription);

	}

	/** A missing report is a delivery failure, not a reason to delete the subscription. */
	public function testEmpty(): void {

		$result = $this->send(EmptySender::class);
		$this->assertFalse($result->success);
		$this->assertSame('Push report not available.', $result->error);
		$this->assertFalse($result->shouldDeleteSubscription);

	}

}

final class SubscriptionFixture {

	public string $contentEncoding;

	/** Capture the encoding chosen by the sender. */
	public static function create(array $options): self {

		$subscription = new self();
		$subscription->contentEncoding = $options['contentEncoding'];
		return $subscription;

	}

}

class QueuedSender {

	/** Capture the enqueue operation without transmitting a payload. */
	public function sendNotification(object $subscription, string $payload, array $options): void {

		if ('aes128gcm' !== $subscription->contentEncoding or 3600 !== $options['TTL'] or 'Hello' !== json_decode($payload)->body) {
			throw new \LogicException('Unexpected subscription, TTL or notification.');
		}

	}

	/** Older reports need not implement isSuccess(). */
	public function flush(): array|bool {

		return [new class {

			/** Return a minimal response object. */
			public function getResponse(): self {
				return $this;
			}

			/** This subscription is no longer valid. */
			public function getStatusCode(): int {
				return 410;
			}

			/** Preserve the provider message. */
			public function getReason(): string {
				return 'Gone';
			}

		}];

	}

}

final class SingleSender extends QueuedSender {

	/** Provide a successful immediate report while inheriting a failing queue. */
	public function sendOneNotification(object $subscription, string $payload, array $options): object {

		parent::sendNotification($subscription, $payload, $options);
		return new class {

			/** An accepted notification needs no HTTP error details. */
			public function isSuccess(): bool {
				return true;
			}

		};

	}

}

final class EmptySender extends QueuedSender {

	/** Simulate a queue which produced no report. */
	public function flush(): bool {
		return false;
	}

}
