<?php

declare(strict_types=1);

namespace Pair\Services;

use Pair\Contracts\TextMessengerInterface;
use Pair\Helpers\Mailer;

/**
 * Built-in clients for the original Logger configuration methods.
 * Custom transports bypass this factory entirely.
 *
 * @internal
 */
final class LogTransports {

	/** Select only the mail transport explicitly configured by the application. */
	public static function mailer(string $type, array $config): Mailer {

		return match ($type) {
			'smtp' => new SmtpMailer($config),
			'ses' => new AmazonSes($config),
			'sendmail' => new Sendmail($config),
			default => throw new \InvalidArgumentException('Unknown transport type: ' . $type)
		};

	}

	/** Build the Telegram sender only when a log entry meets the delivery threshold. */
	public static function telegram(string $token): TextMessengerInterface {

		return new TelegramBotClient($token);

	}

}
