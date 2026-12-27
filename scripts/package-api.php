<?php

declare(strict_types=1);

/** Build the API edition from the same Composer dist as the full framework. */
if (PHP_SAPI !== 'cli' or 4 !== $argc or !preg_match('/^5\.\d+\.\d+(?:-(?:dev|alpha\d+|beta\d+|RC\d+))?$/D', $argv[3])) {
	fwrite(STDERR, "Usage: php scripts/package-api.php FULL.zip API.zip 5.0.0-dev\n");
	exit(1);
}

$full = new ZipArchive();
if (true !== $full->open($argv[1], ZipArchive::RDONLY)) {
	throw new RuntimeException('Cannot open full distribution.');
}
$metadata = json_decode($full->getFromName('composer.json'), true, flags: JSON_THROW_ON_ERROR);
if ('viames/pair' !== $metadata['name'] or !isset($metadata['extra']['branch-alias']['dev-v5'])
	or ($metadata['version'] ?? $argv[3]) !== $argv[3]) {
	throw new RuntimeException('Expected the matching full Pair 5 archive.');
}

$metadata['name'] = 'viames/pair-api';
$metadata['version'] = $argv[3];
$metadata['description'] = 'Pair API edition for PHP services.';
$metadata['conflict']['viames/pair'] = '*';
unset($metadata['conflict']['viames/pair-api'], $metadata['suggest']['stripe/stripe-php'],
	$metadata['require-dev'], $metadata['autoload-dev'], $metadata['scripts'], $metadata['extra'],
	$metadata['archive'], $metadata['keywords']);

// Retain shared runtime classes used by auth, exception handling, ORM and middleware.
$omit = [
	'ClaudeClient', 'GeminiClient', 'OpenAIClient', 'GoogleGeocoder', 'GoogleMapsClient',
	'GooglePlacesService', 'MeilisearchClient', 'OneSignalNotification', 'ResendMailer',
	'SocialAuth', 'StripeGateway', 'SupabaseClient'
];
$excluded = array_map(static fn(string $name): string => 'src/Services/' . $name . '.php', $omit);
$api = new ZipArchive();
if (true !== $api->open($argv[2], ZipArchive::CREATE | ZipArchive::EXCL)) {
	throw new RuntimeException('Choose a new writable output path.');
}
$manifest = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (!$api->addFromString('composer.json', $manifest)
	or !$api->setExternalAttributesName('composer.json', ZipArchive::OPSYS_UNIX, 0100644 << 16)) {
	throw new RuntimeException('Cannot write the API manifest.');
}

for ($i = 0; $i < $full->numFiles; $i++) {
	$name = $full->getNameIndex($i);
	if (str_contains($name, '\\') or in_array('..', explode('/', $name), true)) {
		throw new RuntimeException('Unexpected archive path.');
	}
	if (str_ends_with($name, '/') or in_array($name, $excluded, true)) {
		continue;
	}
	if (!preg_match('~^(?:src/|migrations/|translations/|bin/pair$|LICENSE$|SECURITY\.md$|UPGRADE_V5\.md$|README\.md$)~D', $name)) {
		continue;
	}
	$content = $full->getFromIndex($i);
	if (false === $content or !$api->addFromString($name, $content)) {
		throw new RuntimeException('Cannot copy ' . $name);
	}
	// ZipArchive otherwise creates files writable by other users on Unix.
	$mode = 'bin/pair' === $name ? 0100755 : 0100644;
	if (!$api->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, $mode << 16)) {
		throw new RuntimeException('Cannot set permissions for ' . $name);
	}
}
$full->close();
if (!$api->close()) {
	throw new RuntimeException('Failed to write API archive.');
}
