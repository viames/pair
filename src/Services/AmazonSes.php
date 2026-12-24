<?php

namespace Pair\Services;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\Mailer;

use SimpleEmailService;
use SimpleEmailServiceMessage;

/**
 * Class specialized in sending emails in HTML format with PHPMailer or Amazon Simple Email Service (SES).
 * Extends the Mailer base class.
 * Requires the daniel-zahariev/php-aws-ses package: composer require daniel-zahariev/php-aws-ses
 */
class AmazonSes extends Mailer {

	/**
	 * The Amazon SES access key ID.
	 */
	protected ?string $sesAccessKeyId = null;

	/**
	 * The Amazon SES secret access key.
	 */
	protected ?string $sesSecretAccessKey = null;

	/**
	 * The Amazon SES region.
	 */
	protected ?string $sesRegion = null;

	/**
	 * Check if the required configuration is set. Throw an exception if not.
	 */
	public function checkConfig(): void {

		$this->checkBaseConfig();

		if (!$this->sesAccessKeyId) {
			throw new PairException('Missing Amazon SES Access Key ID (sesAccessKeyId) in configuration', ErrorCodes::MISSING_CONFIGURATION);
		}

		if (!$this->sesSecretAccessKey) {
			throw new PairException('Missing Amazon SES Secret Access Key (sesSecretAccessKey) in configuration', ErrorCodes::MISSING_CONFIGURATION);
		}

		if (!$this->sesRegion) {
			throw new PairException('Missing Amazon SES Region (sesRegion) in configuration', ErrorCodes::MISSING_CONFIGURATION);
		}

	}

	/**
	 * Configure a SimpleEmailServiceMessage object. If is development environment, the recipient becomes the list
	 * of super users specified in the options.
	 *
	 * @param	array<string|array{email: string, name?: string}|object>	$recipients	Recipients as addresses or records with email and name fields.
	 * @param	string	$subject	Email subject.
	 * @param	string	$title	Content title.
	 * @param	string	$text	Content text.
	 * @param	object[]	$attachments	Optional attachment objects with filePath and name fields.
	 * @param	array<string|array{email: string, name?: string}|object>	$ccs	Carbon copy recipients as addresses or records with email and name fields.
	 * 
	 * @throws	PairException
	 */
	public function send(array $recipients, string $subject, string $title, string $text, array $attachments = [], array $ccs = []): void {

		// throw an exception if the required configuration is not set
		$this->checkConfig();

		if (!class_exists(SimpleEmailService::class) or !class_exists(SimpleEmailServiceMessage::class)) {
			throw new PairException('Amazon SES delivery requires daniel-zahariev/php-aws-ses.', ErrorCodes::MISSING_CONFIGURATION);
		}

		$ses = new SimpleEmailService($this->sesAccessKeyId, $this->sesSecretAccessKey, $this->sesRegion);
		
		$message = new SimpleEmailServiceMessage();
		
		// set sender data
		$message->setFrom($this->fromAddress, $this->fromName);
		
		// recipients and carbon copy are replaced in development and staging environment
		$realRecipients = $this->convertRecipients($recipients);
		$message->addTo($realRecipients);
		
		$realCcs = $this->convertCarbonCopy($ccs);
		if (count($realCcs)) {
			$message->addCC($ccs);
		}

		$message->setSubject($subject);

		// set the email body content
		$message->setMessageFromString($text, $this->getBody($text, $title, $text));

		// add each attachment
		foreach ($attachments as $att) {
			$message->addAttachmentFromFile($att->name, $att->filePath);
		}

		if (false === $ses->sendEmail($message)) {
			throw new PairException('Error sending email with Amazon SES');
		}

	}

	/**
	 * Set the configuration of the email sender.
	 * 
	 * @param	array	$config	Associative array with configuration options (fromAddress, fromName, sesAccessKeyId, sesSecretAccessKey, sesRegion).
	 */
	public function setConfig(array $config): void {

		$this->setBaseConfig($config);

		$stringOptions = [
			'sesAccessKeyId',
			'sesSecretAccessKey',
			'sesRegion'
		];

		foreach ($stringOptions as $option) {
			if (isset($config[$option])) {
				$this->$option = $config[$option];
			}
		}

	}

}