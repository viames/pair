<?php

declare(strict_types=1);

use Pair\Core\AdapterKeys;
use Pair\Core\AdapterRegistry;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Services\AmazonS3;
use Pair\Services\AmazonSes;
use Pair\Services\CloudflareTurnstile;
use Pair\Services\GoogleRecaptcha;
use Pair\Services\HumanChallenge;
use Pair\Services\SmtpMailer;
use Pair\Services\StripeGateway;

/** Check the installed archive with only Pair and its mandatory runtime dependencies. */
require $argv[1] . '/autoload.php';
define('APPLICATION_PATH', getcwd());
$_ENV = ['PAIR_LOGGER_DISABLED' => true];

/** Fail explicitly even when PHP assertions are compiled out. */
function checkService(bool $condition, string $reason): void {

	if (!$condition) {
		throw new RuntimeException($reason);
	}

}

$registry = new AdapterRegistry();
$registry->setFactory(AdapterKeys::PAYMENTS, static fn() => new StripeGateway());
$registry->setFactory(AdapterKeys::STORAGE, static fn() => new AmazonS3('', '', '', ''));
checkService($registry->has(AdapterKeys::PAYMENTS) and $registry->has(AdapterKeys::STORAGE), 'Missing factory.');
checkService([] === $registry->all(), 'An unused factory ran during registration.');
checkService(!class_exists(AmazonS3::class, false) and !class_exists(StripeGateway::class, false), 'Unused provider loaded.');

foreach ([AdapterKeys::PAYMENTS => 'stripe/stripe-php', AdapterKeys::STORAGE => 'aws/aws-sdk-php'] as $key => $package) {
	try {
		$registry->require($key);
	} catch (RuntimeException|PairException $error) {
		checkService(str_contains($error->getMessage(), $package), 'Expected a diagnostic for ' . $package);
		checkService($registry->has($key) and [] === $registry->all(), 'Failed client was cached or discarded.');
		continue;
	}
	throw new RuntimeException('Unexpected SDK available for ' . $key);
}

$disabled = new HumanChallenge(false);
checkService(!$disabled->enabled(), 'Disabled challenge is active.');
checkService(!class_exists(CloudflareTurnstile::class, false) and !class_exists(GoogleRecaptcha::class, false), 'Disabled challenge loaded clients.');
$challenge = new HumanChallenge('captcha');
checkService($challenge->provider() === 'recaptcha' and !class_exists(CloudflareTurnstile::class, false), 'Unexpected challenge provider.');

// Never exercise delivery with an actual transport library installed.
checkService(!class_exists(\PHPMailer\PHPMailer\PHPMailer::class) and !class_exists(\SimpleEmailService::class), 'Expected a minimal installation.');
$sender = ['fromAddress' => 'pair@example.test', 'fromName' => 'Pair'];
$mailers = [
	'phpmailer/phpmailer' => new SmtpMailer($sender + ['smtpHost' => 'smtp.test', 'smtpPort' => 25, 'smtpAuth' => false]),
	'daniel-zahariev/php-aws-ses' => new AmazonSes($sender + ['sesAccessKeyId' => 'key', 'sesSecretAccessKey' => 'secret', 'sesRegion' => 'region'])
];

foreach ($mailers as $package => $mailer) {
	try {
		$mailer->send([], 'Test', 'Test', 'Test');
		throw new RuntimeException('Missing dependency was ignored.');
	} catch (PairException $error) {
		checkService(ErrorCodes::MISSING_CONFIGURATION === $error->getCode() and str_contains($error->getMessage(), $package), 'Expected a diagnostic for ' . $package);
	}
}
