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
	}

}
