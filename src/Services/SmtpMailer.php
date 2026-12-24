<?php

namespace Pair\Services;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\Mailer;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Class specialized in sending emails in HTML format with PHPMailer or Amazon Simple Email Service (SES).
 * It extends the base Mailer class, adding SMTP-specific configuration and functionality.
 * Requires the PHPMailer library: composer require phpmailer/phpmailer
 */
class SmtpMailer extends Mailer {

	/**
	 * Signals that the framework invokes beforeTransportSend at the delivery boundary.
	 */
	public const TRANSPORT_START_HOOK = true;

	/**
	 * The SMTP authentication flag.
	 */
	protected bool $smtpAuth = true;

	/**
	 * The SMTP host.
	 */
	protected ?string $smtpHost = null;

	/**
	 * The SMTP port.
	 */
	protected ?int $smtpPort = null;

	/**
	 * The SMTP secure protocol (null|ssl|tls)
	 */
	protected ?string $smtpSecure = null;

	/**
	 * The SMTP username.
	 */
	protected ?string $smtpUsername = null;

	/**
	 * The SMTP password.
	 */
	protected ?string $smtpPassword = null;

	/**
	 * The SMTP debug level.
	 */
	protected ?int $smtpDebug = 0;

	/**
	 * Check if the required configuration is set. Throw an exception if not.
	 */
	public function checkConfig(): void {

		$this->checkBaseConfig();

		if (!$this->smtpHost) {
			throw new PairException('Missing SMTP Host (smtpHost) in configuration', ErrorCodes::MISSING_CONFIGURATION);
		}

		if (!$this->smtpPort) {
			throw new PairException('Missing SMTP Port (smtpPort) in configuration', ErrorCodes::MISSING_CONFIGURATION);
		}

		if ($this->smtpAuth) {

			if (!$this->smtpUsername) {
				throw new PairException('Missing SMTP Username (smtpUsername) in configuration', ErrorCodes::MISSING_CONFIGURATION);
			}

			if (!$this->smtpPassword) {
				throw new PairException('Missing SMTP Password (smtpPassword) in configuration', ErrorCodes::MISSING_CONFIGURATION);
			}

		}

	}

	/**
	 * Run immediately before PHPMailer starts the transport operation.
	 *
	 * Subclasses may override this lifecycle hook to observe the delivery boundary.
	 */
	protected function beforeTransportSend(): void {}

	/**
	 * Create the PHPMailer instance used for a delivery attempt.
	 *
	 * Subclasses may override this factory to provide a specialized transport client.
	 */
	protected function createPhpMailer(): PHPMailer {

		if (!class_exists(PHPMailer::class)) {
			throw new PairException('SMTP delivery requires phpmailer/phpmailer.', ErrorCodes::MISSING_CONFIGURATION);
		}

		return new PHPMailer();

	}

	/**
	 * Configure a PhpMailer object preconfigured with charset, auth type, etc.
	 * If the Development option is active, the recipient becomes the list of super users in
	 * the options.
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

		$phpMailer = $this->createPhpMailer();
		
		// smtp settings
		$phpMailer->isSMTP();
		$phpMailer->CharSet		= $this->charSet;
		$phpMailer->SMTPAuth	= $this->smtpAuth;
		$phpMailer->Host		= $this->smtpHost;
		$phpMailer->Port		= $this->smtpPort;
		$phpMailer->SMTPSecure	= $this->smtpSecure;
		$phpMailer->Username	= $this->smtpUsername;
		$phpMailer->Password	= $this->smtpPassword;
		$phpMailer->SMTPDebug	= $this->smtpDebug;
		
		// set sender data
		$phpMailer->setFrom($this->fromAddress, $this->fromName);		
		
		// recipients and carbon copy are replaced in development and staging environment
		$realRecipients = $this->convertRecipients($recipients);
		foreach ($realRecipients as $r) {
			$phpMailer->addAddress($r->email, $r->name);
		}
		
		$realCcs = $this->convertCarbonCopy($ccs);
		foreach ($realCcs as $cc) {
			$phpMailer->addCC($cc->email, $cc->name);
		}

		// email subject and body by form
		$phpMailer->Subject = $subject;

		// set the email body content
		$phpMailer->msgHTML(static::getBody($text, $title, $text));

		// real file attachments
		foreach ($attachments as $att) {
			$phpMailer->addAttachment($att->filePath, $att->name);
		}

		// prepare the full message before crossing the transport boundary.
		try {
			if (!$phpMailer->preSend()) {
				$message = trim($phpMailer->ErrorInfo) ?: 'Unable to prepare the e-mail message';
				throw new \RuntimeException($message);
			}

			// postSend is the first PHPMailer call that can hand the message to SMTP.
			$this->beforeTransportSend();
			if (!$phpMailer->postSend()) {
				$message = trim($phpMailer->ErrorInfo) ?: 'Unable to send the e-mail message';
				throw new \RuntimeException($message);
			}
		} catch (PairException $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new PairException($e->getMessage(), ErrorCodes::EMAIL_SEND_ERROR, $e);
		}

	}

	/**
	 * Set the configuration of the email sender.
	 * 
	 * @param	array	$config	Associative array with configuration options (fromAddress, fromName, smtpHost, smtpPort, smtpSecure, smtpUsername, smtpPassword, smtpAuth, smtpDebug).
	 */
	public function setConfig(array $config): void {

		$this->setBaseConfig($config);

		$stringOptions = [
			'smtpHost',
			'smtpSecure',
			'smtpUsername',
			'smtpPassword',
		];

		foreach ($stringOptions as $option) {
			if (isset($config[$option])) {
				$this->$option = $config[$option];
			}
		}

		// int options
		$this->smtpPort	 = (isset($config['smtpPort'])) ? (int)$config['smtpPort'] : null;
		$this->smtpDebug = (isset($config['smtpDebug'])) ? (int)$config['smtpDebug'] : 0;

		// bool options with default true
		$this->smtpAuth	 = (isset($config['smtpAuth']) and false === $config['smtpAuth']) ? false : true;

	}

}
