<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Tests\Support\TestCase;

/** Keep the incompatible removals confined to the Pair 5 release line. */
final class LegacyMvcTest extends TestCase {

	/** Removed bridges should remain absent from installed code. */
	public function testRemovedBridges(): void {
		foreach ([\Pair\Core\Controller::class, \Pair\Core\View::class, \Pair\Core\LegacyMvc::class] as $class) {
			$this->assertFalse(class_exists($class));
		}
		foreach (['pairJsonError', 'pairJsonMessage', 'pairJsonSuccess', 'pairJsonData'] as $method) {
			$this->assertFalse(method_exists(\Pair\Helpers\Utilities::class, $method));
		}
		$this->assertFalse(method_exists(\Pair\Web\Controller::class, 'pairJsonDataResponse'));
		$this->assertFalse(method_exists(\Pair\Models\OAuth2Client::class, 'sendLegacyAccessTokenResponse'));
		$this->assertFalse(method_exists(\Pair\Api\PasskeyController::class, 'optionalJsonPost'));
	}

	/** Keep each supported replacement callable while retiring old entry points in both editions. */
	public function testLegacyHelpers(): void {
		$this->assertFalse(defined(\Pair\Html\UiTheme::class . '::BULMA'));
		$changes = [
			\Pair\Helpers\LogBar::class => [
				['getErrorCount', 'getWarningCount', 'getQueryCount'], ['event', 'query', 'render', 'renderForAjax']
			],
			\Pair\Helpers\Utilities::class => [
				['arrayToPositive', 'getDatesFromRange', 'getDateTimeFromRfc', 'isUserAgentMobile', 'jsonSuccess', 'printXmlData'],
				['arrayToInt', 'jsonResponse', 'jsonError']
			],
			\Pair\Html\SweetToast::class => [
				['displayMode', 'overlay'], ['position', 'timeout', 'render']
			],
			\Pair\Html\UiTheme::class => [
				['isBulma'], ['isNative', 'isBootstrap', 'registerRenderer']
			],
			\Pair\Orm\Collection::class => [
				['chunkWhile', 'unlessEmpty', 'unlessNotEmpty', 'skip', 'take', 'dump', 'dd'],
				['chunk', 'whenNotEmpty', 'whenEmpty', 'slice', 'all', 'forPage']
			],
			\Pair\Orm\Query::class => [
				['skip', 'take'], ['offset', 'limit', 'forPage']
			],
			\Pair\Services\Report::class => [
				['setOutputFormat', 'setCsvDelimiter'], ['setDownloadFormat', 'setCsvOptions', 'setBuilder']
			],
			\Pair\Services\TelegramBotClient::class => [
				['message', 'photo', 'chatId'], ['sendMessage', 'sendPhoto', 'getUpdates', 'link', 'username']
			]
		];
		foreach ($changes as $class => [$removed, $retained]) {
			foreach ($removed as $method) {
				$this->assertFalse(method_exists($class, $method), $class . '::' . $method);
			}
			foreach ($retained as $method) {
				$this->assertTrue((new \ReflectionMethod($class, $method))->isPublic(), $class . '::' . $method);
			}
		}
	}

}
