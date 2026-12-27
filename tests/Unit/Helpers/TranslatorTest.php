<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Helpers\Translator;
use Pair\Tests\Support\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * Covers translation placeholder formatting contracts.
 */
class TranslatorTest extends TestCase {

	/**
	 * Select the bearer locale on first use and update any previously obtained translator.
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
	public function testBearerLocale(): void {

		define('URL_PATH', '/');
		Translator::deferLocale(52);
		$this->assertFalse((new \ReflectionProperty(Translator::class, 'instance'))->isInitialized());

		$db = (new \ReflectionClass(\Pair\Tests\Support\FakeCrudDatabase::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(\Pair\Orm\Database::class, 'instance'))->setValue(null, $db);
		$db->useSqliteMemoryDatabase([
			'CREATE TABLE locales (id INTEGER PRIMARY KEY, language_id INTEGER, country_id INTEGER, official_language INTEGER, default_country INTEGER, app_default INTEGER)',
			'CREATE TABLE languages (id INTEGER PRIMARY KEY, code TEXT, native_name TEXT, english_name TEXT)',
			'CREATE TABLE countries (id INTEGER PRIMARY KEY, code TEXT, native_name TEXT, english_name TEXT)',
			"INSERT INTO languages VALUES (1, 'it', 'Italiano', 'Italian'), (2, 'en', 'English', 'English')",
			"INSERT INTO countries VALUES (1, 'IT', 'Italia', 'Italy'), (2, 'GB', 'United Kingdom', 'United Kingdom')",
			'INSERT INTO locales VALUES (51, 1, 1, 1, 1, 1), (52, 2, 2, 1, 1, 0)'
		]);

		$translator = Translator::getInstance();
		$this->assertSame('en-GB', $translator->getCurrentLocale()->getRepresentation());
		Translator::deferLocale(51);
		$this->assertSame('it-IT', $translator->getCurrentLocale()->getRepresentation());
		Translator::deferLocale(0);
		$this->assertSame(51, $translator->getCurrentLocale()->id);

	}

	/**
	 * Verify the public translator accepts numeric placeholder values without accepting booleans.
	 */
	public function testDoSignatureAcceptsNumericPlaceholderVariables(): void {

		$parameter = (new ReflectionMethod(Translator::class, 'do'))->getParameters()[1];
		$type = $parameter->getType();

		$this->assertInstanceOf(ReflectionUnionType::class, $type);

		$typeNames = array_map(
			static fn(ReflectionNamedType $namedType): string => $namedType->getName(),
			$type->getTypes()
		);

		$this->assertContains('int', $typeNames);
		$this->assertContains('float', $typeNames);
		$this->assertNotContains('bool', $typeNames);

	}

	/**
	 * Verify safe fallback formatting handles integer placeholder values.
	 */
	public function testSafeDoFormatsIntegerPlaceholderVariables(): void {

		$this->assertSame(
			'ActiveRecord class errors: 3',
			Translator::safeDo('TEST_INTEGER_PLACEHOLDER', 3, 'ActiveRecord class errors: %s')
		);

	}

	/**
	 * Verify safe fallback formatting handles float placeholder values.
	 */
	public function testSafeDoFormatsFloatPlaceholderVariables(): void {

		$this->assertSame('Score: 2.5', Translator::safeDo('TEST_FLOAT_PLACEHOLDER', 2.5, 'Score: %s'));

	}

}
