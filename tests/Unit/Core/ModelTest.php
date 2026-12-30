<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\Model;
use Pair\Tests\Support\TestCase;

/** Verify the error contract of the MVC model. */
final class ModelTest extends TestCase {

	/** Preserve the last message exactly, including strings that are false in a boolean context. */
	public function testLastError(): void {

		$model = new class extends Model {};
		$this->assertFalse($model->getLastError());

		$messages = ['Invalid filter', '0', ''];
		foreach ($messages as $message) {
			$model->addError($message);
			$this->assertSame($message, $model->getLastError());
		}

		$this->assertSame($messages, $model->getErrors());

	}

	/** Existing subclasses with the original native return type must still load. */
	public function testLegacyOverride(): void {

		$model = new class extends Model {
			/** Return application-specific error details. */
			public function getLastError(): array|bool {
				return ['code' => 42];
			}
		};

		$this->assertSame(['code' => 42], $model->getLastError());

	}

}
