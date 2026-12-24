<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Html;

use Pair\Html\IziToast;
use Pair\Tests\Support\TestCase;

/** Type validation and the icon lookup must agree. */
final class IziToastTest extends TestCase {

	/** Unknown types fall back to info, and explicit icons keep priority. */
	public function testToastTypes(): void {

		foreach ([null, 'missing', 'info'] as $type) {
			$script = (new IziToast('title', 'message', $type))->render();
			$this->assertStringContainsString('iziToast.info(', $script);
			$this->assertStringContainsString('icon: "fa fa-info-circle"', $script);
		}

		$progress = new IziToast('title', 'message', 'progress');
		$this->assertStringContainsString('icon: "fa fa-spinner fa-spin"', $progress->render());
		$this->assertStringContainsString('icon: "custom"', $progress->icon('custom')->render());

	}

}
