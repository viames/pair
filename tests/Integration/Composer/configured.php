<?php

declare(strict_types=1);

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Orm\Database;

require $argv[1] . '/autoload.php';

// Neither an HTTP header nor an existing file can replace the deployment's typed settings.
$_SERVER['HTTP_APP_DEBUG'] = 'true';
$_ENV = ['EXISTING' => 'kept'];
foreach ([
	[], ['APP_ENV' => false], ['APP_ENV' => 'production', 'APP_DEBUG' => 'false'],
	['APP_ENV' => 'production', 'PAIR_API_RATE_LIMIT_ENABLED' => 0],
	['APP_ENV' => 'production', 'DB_PASS' => false], ['APP_ENV' => 'production', 'DB_USER' => ['x']],
	['APP_ENV' => 'production', 0 => 'invalid']
] as $input) {
	try {
		Application::fromConfig($input);
		throw new RuntimeException('Invalid settings were accepted.');
	} catch (InvalidArgumentException $error) {
		if (defined('APPLICATION_PATH') or ['EXISTING' => 'kept'] !== $_ENV) {
			throw new RuntimeException('Invalid settings partially initialized the app.');
		}
	}
}

// A stale deploy file must also stay out of an explicit reload.
$file = getcwd() . '/.env';
$stream = fopen($file, 'x');
if (!$stream) {
	throw new RuntimeException('Expected an empty test project.');
}
fwrite($stream, "APP_DEBUG=true\nPAIR_API_RATE_LIMIT_ENABLED=false\nSTALE=1\n");
fclose($stream);
try {
	$app = Application::fromConfig([
		'APP_ENV' => 'production', 'APP_DEBUG' => false, 'DB_PASS' => '001', 'EMPTY' => ''
	]);
	if (Application::getInstance() !== $app or Database::getInstance()->isConnected()) {
		throw new RuntimeException('Unexpected application or database initialization.');
	}
	if (false !== Env::get('APP_DEBUG') or true !== Env::get('PAIR_API_RATE_LIMIT_ENABLED') or Env::get('STALE')) {
		throw new RuntimeException('Unexpected configuration source.');
	}
	$_ENV['APP_DEBUG'] = true;
	Env::load(true);
	if (false !== Env::get('APP_DEBUG') or '001' !== Env::get('DB_PASS') or '' !== Env::get('EMPTY')
		or 'kept' !== Env::get('EXISTING') or Env::get('STALE')) {
		throw new RuntimeException('Forced reload changed the configuration source.');
	}
	try {
		Application::fromConfig(['APP_ENV' => 'development']);
		throw new RuntimeException('Live configuration replaced.');
	} catch (LogicException $error) {
		if ('production' !== Env::get('APP_ENV')) {
			throw new RuntimeException('Failed bootstrap replaced the environment.');
		}
	}
} finally {
	unlink($file);
}
