<?php

declare(strict_types=1);

/** Return the PHP tokens that affect execution, preserving strings, attributes and inline HTML. */
function apiTokens(string $source): array {
	return array_values(array_filter(PhpToken::tokenize($source, TOKEN_PARSE),
		static fn(PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
}

/** Compact the API distribution only and fail closed if any executable token changes. */
function compactSource(string $source, string $name): string {
	$tokens = apiTokens($source);
	$output = '';
	$lineStart = 0;
	$previous = null;
	foreach ($tokens as $token) {
		if ($previous && $previous->pos + strlen($previous->text) < $token->pos) {
			// Wrap at statement or block boundaries. Verify every executable token below.
			if ($previous->is(['}', ';']) and strlen($output) - $lineStart >= 240) {
				$output .= "\n";
				$lineStart = strlen($output);
			} else if ((preg_match('/[\w\x80-\xff]$/D', $previous->text) && preg_match('/^[\w\x80-\xff\\\\]/', $token->text))
				or (str_contains('+-*/.=&|<>?!:%^', substr($previous->text, -1)) && str_contains('+-*/.=&|<>?!:%^', $token->text[0]))) {
				$output .= ' ';
			}
		}
		$output .= $token->text;
		$previous = $token;
	}

	$packed = apiTokens($output);
	if (count($packed) !== count($tokens)) {
		throw new RuntimeException('Token count changed in ' . $name);
	}
	foreach ($tokens as $i => $token) {
		if ($token->id !== $packed[$i]->id or $token->text !== $packed[$i]->text
			or ($token->is(T_LINE) and $token->line !== $packed[$i]->line)) {
			throw new RuntimeException('PHP semantics changed in ' . $name . ' at line ' . $token->line);
		}
	}
	return $output;
}

/** Build the API edition from the same Composer dist as the full framework. */
if (PHP_SAPI !== 'cli' or 4 !== $argc or !preg_match('/^5\.\d+\.\d+(?:-(?:dev|(?:alpha|beta|rc|RC)\.?\d+))?$/D', $argv[3])) {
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
$metadata['support']['source'] = 'https://github.com/viames/pair-api';
$metadata['support']['docs'] = 'https://github.com/viames/pair/blob/v5/UPGRADE_V5.md';
$metadata['version'] = $argv[3];
$metadata['description'] = 'Build blazing-fast PHP APIs with coding agents. Auth, ORM, OpenAPI and CLI included.';
$metadata['conflict']['viames/pair'] = '*';
unset($metadata['conflict']['viames/pair-api'], $metadata['suggest']['stripe/stripe-php'],
	$metadata['require-dev'], $metadata['autoload-dev'], $metadata['scripts'], $metadata['extra'],
	$metadata['archive'], $metadata['keywords']);

// Retain shared runtime classes used by auth, exception handling, ORM and middleware.
$omit = [
	'ClaudeClient', 'GeminiClient', 'OpenAIClient', 'GoogleGeocoder', 'GoogleMapsClient',
	'MeilisearchClient', 'ResendMailer',
	'SocialAuth', 'StripeGateway', 'SupabaseClient'
];
$excluded = array_map(static fn(string $name): string => 'src/Services/' . $name . '.php', $omit);
// Browser forms, the visual debugger and document renderers belong to the full edition.
foreach (['Helpers/ChartJs', 'Helpers/ChartJsDataset', 'Helpers/GoogleMaps', 'Helpers/OpenStreetMap',
	'Html/Form', 'Html/FormControl', 'Html/RecordForm', 'Html/FormValidationPreset',
	'Helpers/LogBarInspector', 'Helpers/LogBarRenderer', 'Helpers/Markdown',
	'Html/BootstrapMenu', 'Html/Breadcrumb', 'Html/Menu', 'Html/MenuEntry'] as $view) {
	$excluded[] = 'src/' . $view . '.php';
}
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
	if (str_starts_with($name, 'src/Html/FormControls/') or str_ends_with($name, '/') or in_array($name, $excluded, true)) {
		continue;
	}
	if (!preg_match('~^(?:src/|migrations/|translations/|bin/pair$|LICENSE$|SECURITY\.md$|README\.md$)~D', $name)) {
		continue;
	}
	$content = $full->getFromIndex($i);
	if ('README.md' === $name) {
		// The full README describes browser assets and the stable web starter.
		$content = str_replace('@VERSION@', $argv[3], <<<'MARKDOWN'
# Pair 5 API preview

Build blazing-fast PHP APIs with coding agents. This package includes the Pair CLI,
middleware, authentication, ORM, migrations and translations.

Install the preview with `composer require viames/pair-api:@VERSION@`.
If the app has no API module, run `vendor/bin/pair make:api api` to create
`modules/api/controller.php`. The generated health action requires authentication.
See the [public GET example](https://github.com/viames/pair/wiki/API#minimal-api-controller).

Use the full `viames/pair` package for forms, the visual LogBar and Markdown.
Run `vendor/bin/pair upgrade:check --json` on a copy before migrating.

See [installation and migration](https://github.com/viames/pair/blob/v5/UPGRADE_V5.md) for requirements, optional
clients, PSR-3 support and differences from the full edition. PHP sources
in this distribution are compacted. Consult the matching framework checkout
for comments, original line numbers and static analysis annotations.

[Documentation](https://github.com/viames/pair/wiki) · [Security](SECURITY.md)
MARKDOWN);
	}
	if (false !== $content and str_starts_with($name, 'src/') and str_ends_with($name, '.php')) {
		$content = compactSource($content, $name);
	}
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
