<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Helpers\Translator;
use Pair\Models\Locale;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Load both language files through the public translator without a database. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TranslationFallbackTest extends TestCase {

	private string $module;
	private string $folder;
	private Translator $translator;

	/** Use unique module files and locale codes with no framework translations. */
	protected function setUp(): void {

		parent::setUp();
		$this->module = 'fallback' . bin2hex(random_bytes(6));
		$this->folder = APPLICATION_PATH . '/modules/' . $this->module . '/translations';
		mkdir($this->folder, 0777, true);
		file_put_contents($this->folder . '/xx-XX.ini', "PAIR_SAMPLE = \"Current\"\nPAIR_ZERO = \"0\"\nPAIR_BLANK = \"\"\n");
		file_put_contents($this->folder . '/yy-YY.ini', "PAIR_SAMPLE = \"Default\"\nPAIR_ZERO = \"Other\"\nPAIR_BLANK = \"Value %s\"\n");
		$current = $this->createStub(Locale::class);
		$current->method('getRepresentation')->willReturn('xx-XX');
		$default = $this->createStub(Locale::class);
		$default->method('getRepresentation')->willReturn('yy-YY');
		$this->translator = (new \ReflectionClass(Translator::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($this->translator, 'defaultLocale', $default);
		$this->setInaccessibleProperty($this->translator, 'currentLocale', $current);
		(new \ReflectionProperty(Translator::class, 'instance'))->setValue(null, $this->translator);
		$this->translator->setModuleName($this->module);

	}

	/** Remove only the two local language files and their private module folder. */
	protected function tearDown(): void {

		unlink($this->folder . '/xx-XX.ini');
		unlink($this->folder . '/yy-YY.ini');
		rmdir($this->folder);
		rmdir(dirname($this->folder));
		parent::tearDown();

	}

	/** An empty translation must let a lower priority translation supply the text. */
	public function testBlank(): void {

		$this->assertSame('Current', Translator::do('PAIR_SAMPLE'));
		$this->assertSame('Value 3', Translator::do('PAIR_BLANK', 3, false));
		$this->assertSame('Custom', Translator::do('PAIR_UNKNOWN', null, false, 'Custom'));

	}

	/** A literal zero is an existing translation, not a missing value. */
	public function testZero(): void {

		$this->assertTrue($this->translator->stringExists('PAIR_ZERO'));
		$this->assertSame('0', Translator::do('PAIR_ZERO', null, false));

	}

	/** Changing modules must invalidate the old module's merged dictionary. */
	public function testModuleSwitch(): void {

		$this->assertSame('Current', Translator::do('PAIR_SAMPLE'));
		$this->translator->setModuleName($this->module . 'other');
		$this->assertFalse($this->translator->stringExists('PAIR_SAMPLE'));
		$this->assertSame('PAIR_SAMPLE', Translator::do('PAIR_SAMPLE', null, false));
		$this->translator->setModuleName($this->module);
		$this->assertSame('Current', Translator::do('PAIR_SAMPLE'));

	}

}
