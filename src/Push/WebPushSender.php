<?php

namespace Pair\Push;

use Http\Discovery\Psr18ClientDiscovery;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

use Pair\Models\PushSubscription;
use Psr\Log\LoggerInterface;

/**
 * Sends Web Push notifications using the VAPID authentication and Minishlink library.
 * Requires "minishlink/web-push" package.
 */
class WebPushSender {

	private VapidConfig $config;

	private ?LoggerInterface $logger;

	private int $ttl = 3600;

	/**
	 * Constructor.
	 *
	 * @param VapidConfig|null $config The VAPID configuration. If null, a default configuration is used.
	 * @param LoggerInterface|null $logger Preserves the severity of Web Push diagnostics when provided.
	 * @throws \RuntimeException If the WebPush library is not installed.
	 */
	public function __construct(?VapidConfig $config = null, ?LoggerInterface $logger = null) {

		// check whether WebPush package is available
		if (!class_exists(WebPush::class)) {
			throw new \RuntimeException('WebPush library is not installed.');
		}

		$this->config = $config ?? new VapidConfig();
		$this->logger = $logger;

	}

	/**
	 * Prefer the current public API. Older clients queue the notification and
	 * return reports from flush(). Report methods also vary across releases.
	 */
	private function deliver(WebPush $client, Subscription $subscription, Notification $notification): ?object {

		$payload = json_encode($notification->toPayload());
		$options = ['TTL' => $this->ttl];

		if (in_array('sendOneNotification', get_class_methods($client), true)) {
			return $client->sendOneNotification($subscription, $payload, $options);
		}

		if (method_exists($client, 'sendNotification')) {
			$client->sendNotification($subscription, $payload, $options);
			return self::firstReport($client->flush());
		}

		return null;

	}

	/** Only a nonempty array carries a report in the legacy queue protocol. */
	private static function firstReport(mixed $reports): ?object {

		if (!is_array($reports) or !$reports) {
			return null;
		}

		$first = reset($reports);
		return is_object($first) ? $first : null;

	}

	/**
	 * Sends a notification to a single subscription. This method does not handle subscription deletion.
	 *
	 * @param Notification $notification The notification to send.
	 * @param PushSubscription $subscription The subscription data.
	 * @return DeliveryResult The result of the delivery.
	 */
	public function send(Notification $notification, PushSubscription $subscription): DeliveryResult {

		$endpoint = (string)$subscription->endpoint;
		$result = new DeliveryResult($endpoint);

		try {

			$authConfig = [
				'VAPID' => [
					'subject' => $this->config->subject(),
					'publicKey' => $this->config->publicKey(),
					'privateKey' => $this->config->privateKey(),
				]
			];

			$host = strtolower((string)parse_url($endpoint, PHP_URL_HOST));
			$isWindows = PushEndpoint::isWindowsHost($host);
			$contentEncoding = $isWindows || $host === 'web.push.apple.com' ? 'aes128gcm' : 'aesgcm';

			// WNS takes an encrypted Web Push payload as a raw notification.
			if ($isWindows) {
				$client = new WindowsPushClient(Psr18ClientDiscovery::find());
				$webPush = $this->logger === null
					? new WebPush($authConfig, client: $client)
					: new WebPush($authConfig, client: $client, logger: $this->logger);
			} else {
				$webPush = $this->logger === null
					? new WebPush($authConfig)
					: new WebPush($authConfig, logger: $this->logger);
			}

			$sub = Subscription::create([
				'endpoint' => $subscription->endpoint,
				'publicKey' => $subscription->p256dh,
				'authToken' => $subscription->auth,
				'contentEncoding' => $contentEncoding,
			]);

			$report = $this->deliver($webPush, $sub, $notification);

			// analyze report
			if ($report and method_exists($report, 'isSuccess') and $report->isSuccess()) {
				$result->success = true;
				return $result;
			}

			// extract status code and error message
			if ($report and method_exists($report, 'getResponse')) {
				$response = $report->getResponse();
				if ($response and method_exists($response, 'getStatusCode')) {
					$result->statusCode = (int)$response->getStatusCode();
				}
			}

			// extract error message
			if ($report and method_exists($report, 'getReason')) {
				$result->error = $report->getReason();
			} else if (!$report) {
				$result->error = 'Push report not available.';
			}

			// mark subscriptions that are no longer reusable so the dispatcher can revoke them
			if ($this->shouldRevokeSubscription($result)) {
				$result->shouldDeleteSubscription = true;
			}

		} catch (\Throwable $e) {

			$result->error = $e->getMessage();

		}

		return $result;

	}

	/**
	 * Determines whether a failed delivery means the subscription is no longer reusable.
	 *
	 * @param DeliveryResult $result The delivery result to inspect.
	 * @return bool True when the subscription must be revoked.
	 */
	private function shouldRevokeSubscription(DeliveryResult $result): bool {

		// 404 and 410 mean the push service no longer accepts this endpoint.
		if (in_array($result->statusCode, [404, 410], true)) {
			return true;
		}

		// Apple returns a 400 with VapidPkHashMismatch when the subscription was created
		// with a different VAPID key pair and cannot be reused anymore.
		if ((int)$result->statusCode === 400 and is_string($result->error)) {
			return str_contains($result->error, 'VapidPkHashMismatch');
		}

		return false;

	}

}
