<?php

declare(strict_types=1);

namespace Pair\Tests\Analysis;

use GuzzleHttp\Exception\GuzzleException;
use Http\Discovery\Psr18ClientDiscovery;
use Minishlink\WebPush\Subscription;
use Pair\Services\AmazonS3;
use Pair\Services\Report;
use Pair\Services\StripeGateway;
use PHPMailer\PHPMailer\PHPMailer;

use function PHPStan\Testing\assertType;

/** Check the adapter boundary without executing the SDKs or opening a connection. */
function optionalServices(
	AmazonS3 $s3,
	Report $report,
	StripeGateway $gateway,
	PHPMailer $mailer,
	GuzzleException $error
): void {

	assertType('Aws\S3\S3Client', $s3->rawClient());
	assertType('PhpOffice\PhpSpreadsheet\Cell\Cell', $report->getSpreadsheet()->setActiveSheetIndex(0)->getCell([1, 1]));
	assertType('Stripe\Event', $gateway->constructWebhookEvent('{}', 'example'));
	assertType('bool', $mailer->preSend());
	assertType('string', $error->getMessage());
	assertType('Psr\Http\Client\ClientInterface', Psr18ClientDiscovery::find());
	assertType('Minishlink\WebPush\Subscription', Subscription::create(['endpoint' => 'https://example.test/']));

}
