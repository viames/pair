<?php

declare(strict_types=1);

use Composer\Autoload\ClassLoader;

// Scan signatures only for packages absent from the project's Composer loaders.
$contracts = [
	Aws\S3\S3Client::class => 'aws',
	GuzzleHttp\Client::class => 'guzzle',
	Http\Discovery\Psr18ClientDiscovery::class => 'discovery',
	Minishlink\WebPush\WebPush::class => 'web-push',
	PHPMailer\PHPMailer\PHPMailer::class => 'phpmailer',
	PhpOffice\PhpSpreadsheet\Spreadsheet::class => 'spreadsheet',
	Stripe\Event::class => 'stripe',
];

// findFile() remembers misses. Keep those lookups out of Composer's live caches.
foreach (ClassLoader::getRegisteredLoaders() as $loader) {
	$probe = clone $loader;
	$probe->setApcuPrefix(null);
	foreach ($contracts as $symbol => $name) {
		if (false !== $probe->findFile($symbol)) {
			unset($contracts[$symbol]);
		}
	}
}

$files = [];
foreach ($contracts as $name) {
	$files[] = __DIR__ . '/sdk/' . $name . '.stub';
}

return ['parameters' => ['scanFiles' => $files]];
