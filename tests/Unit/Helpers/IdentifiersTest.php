<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Helpers\Base64Url;
use Pair\Helpers\Uuid;
use Pair\Html\FormValidationPreset;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Exercise identifier helpers without a database or application bootstrap. */
final class IdentifiersTest extends TestCase {

	/** All generated IDs must have the v4 version nibble and the required variant bits. */
	public function testUuid(): void {
		$id = Uuid::v4();
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id);
		$this->assertTrue(FormValidationPreset::isValidUuid($id));
	}

	/** Verify fixed byte vectors covering both alphabet substitutions and padding lengths. */
	public function testBase64Url(): void {
		foreach (['' => '', 'f' => 'Zg', 'fo' => 'Zm8', 'foo' => 'Zm9v', "\xfb\xff" => '-_8', "\0" => 'AA'] as $bytes => $encoded) {
			$this->assertSame($encoded, Base64Url::encode($bytes));
			$this->assertSame($bytes, Base64Url::decode($encoded));
		}
		$binary = implode('', array_map('chr', range(0, 255)));
		$this->assertSame($binary, Base64Url::decode(Base64Url::encode($binary)));
	}

	/** Include padding, whitespace, the standard alphabet and noncanonical last bits. */
	public static function malformed(): array {
		return [['Zg='], ['Zg=='], ["Zg\n"], ["\tZg"], ['+/8'], ['A'], ['Zh'], ['Zm9'], ['Z?g']];
	}

	/** A rejected value must remain distinct from the valid empty byte string. */
	#[DataProvider('malformed')]
	public function testMalformed(string $value): void {
		$this->expectException(\InvalidArgumentException::class);
		Base64Url::decode($value);
	}

}
