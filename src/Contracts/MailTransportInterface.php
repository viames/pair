<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Deliver application mail without requiring a specific mailer implementation. */
interface MailTransportInterface {

	/** Validate the transport configuration before delivery. */
	public function checkConfig(): void;

	/**
	 * Preserve the untyped return of the original Mailer extension point.
	 * Recipients and copies use Pair addresses. Attachments carry filePath and name.
	 */
	public function send(array $recipients, string $subject, string $title, string $text, array $attachments = [], array $ccs = []);

}
