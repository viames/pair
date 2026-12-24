<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\Translator;
use Pair\Html\FormControls;
use Pair\Orm\ActiveRecord;
use Pair\Tests\Support\OrmClient;
use Pair\Tests\Support\OrmTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Isolate the translator singleton used by schema diagnostics and optional select labels. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RecordSchemaTest extends OrmTestCase {

	/** Supply only the UI label and let schema errors use their normal English fallback. */
	protected function setUp(): void {

		parent::setUp();
		$translator = (new \ReflectionClass(Translator::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($translator, 'strings', ['SELECT_NULL_VALUE' => 'Choose']);
		(new \ReflectionProperty(Translator::class, 'instance'))->setValue(null, $translator);

	}

	/** Convert the same column metadata used by real ActiveRecord models. */
	private function apiColumns(): array {

		$this->db->setTableDescription('orm_schema', [
			'id' => ['int', 'NO', 'PRI', null, ''],
			'code' => ['varchar(12)', 'NO', '', '0', ''],
			'started' => ['datetime(6)', 'YES', '', null, ''],
			'alarm' => ['time(3)', 'NO', '', null, ''],
			'enabled' => ['tinyint(1)', 'NO', '', '0', ''],
			'verified' => ['bit(1)', 'NO', '', "b'0'", ''],
			'active' => ['bit(1)', 'NO', '', "b'1'", ''],
			'flags' => ["set('one','two')", 'NO', '', '', ''],
			'tags' => ["set('one','two')", 'YES', '', 'one,two', ''],
			'status' => ["enum('A,B','User''s choice','Done (ok)')", 'YES', '', 'A,B', '']
		]);
		$model = new class extends ActiveRecord {
			public const TABLE_NAME = 'orm_schema';
			public const TABLE_KEY = 'id';
			protected int $id;
			protected string $code;
			protected ?string $started;
			protected string $alarm;
			protected bool $enabled;
			protected bool $verified;
			protected bool $active;
			protected string $flags;
			protected ?string $tags;
			protected ?string $status;
		};

		return (new \Pair\Api\OpenApi\SchemaGenerator())->generate($model::class)['properties'];

	}

	/** SQL time precision is not a maximum length for a timestamp string. */
	public function testTemporalPrecision(): void {

		$properties = $this->apiColumns();
		$this->assertSame(12, $properties['code']['maxLength']);
		$this->assertArrayNotHasKey('maxLength', $properties['started']);
		$this->assertArrayNotHasKey('maxLength', $properties['alarm']);

	}

	/** SQL choices keep embedded commas, parentheses and escaped quotes. */
	public function testSchemaChoices(): void {

		$properties = $this->apiColumns();
		$this->assertSame(['A,B', "User's choice", 'Done (ok)', null], $properties['status']['enum']);
		$this->assertSame(['one', 'two'], $properties['tags']['items']['enum']);
		$this->assertSame(['array', 'null'], $properties['tags']['type']);

	}

	/** The OpenAPI default must be representable by its declared type. */
	public function testSchemaDefaults(): void {

		$properties = $this->apiColumns();
		$this->assertSame('0', $properties['code']['default']);
		$this->assertFalse($properties['enabled']['default']);
		$this->assertSame(['one', 'two'], $properties['tags']['default']);

	}

	/** SQL bit literals and an empty SET must keep their actual meaning. */
	public function testLiteralDefaults(): void {

		$properties = $this->apiColumns();
		$this->assertFalse($properties['verified']['default']);
		$this->assertTrue($properties['active']['default']);
		$this->assertSame([], $properties['flags']['default']);

	}

	/** New database columns must identify the missing camelCase model property. */
	public function testMissingProperty(): void {

		$this->db->setTableDescription('orm_clients', ['billing_code' => ['varchar(8)', 'YES', '', null, '']]);
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::PROPERTY_NOT_FOUND);
		$this->expectExceptionMessage('Missing property “billingCode” in class ' . OrmClient::class . ' for DB column “billing_code”');
		new OrmClient();

	}

	/** The inverse mismatch must identify the expected snake_case column. */
	public function testMissingColumn(): void {

		$record = new class extends ActiveRecord {
			public const TABLE_NAME = OrmClient::TABLE_NAME;
			public const TABLE_KEY = 'id';
			protected int $id;
			protected string $fullName;
			protected ?string $billingCode = null;
		};

		$this->assertNull($record::isEmptiable('billing_code'));
		$this->expectException(PairException::class);
		$this->expectExceptionCode(ErrorCodes::PROPERTY_NOT_FOUND);
		$this->expectExceptionMessage('Missing DB column “billing_code” in table “orm_clients”');
		$record->__get('billingCode');

	}

	/** Uncast string properties store the textual MySQL ENUM and SET representations. */
	public function testChoiceColumns(): void {

		$this->db->setTableDescription('orm_choices', [
			'id' => ['int', 'NO', 'PRI', null, ''],
			'state' => ["enum('draft','live')", 'NO', '', null, ''],
			'tags' => ["set('one','two')", 'NO', '', null, '']
		]);
		$record = new class extends ActiveRecord {
			public const TABLE_NAME = 'orm_choices';
			public const TABLE_KEY = 'id';
			protected int $id = 1;
			protected string $state = 'live';
			protected string $tags = 'one,two';
		};

		$form = $record->getForm();
		$this->assertStringContainsString('value="live" selected="selected"', $form->control('state')->render());
		$this->assertSame(2, substr_count($form->control('tags')->render(), 'selected="selected"'));
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST = ['tags' => ['two', 'one']];
		$request = $_REQUEST;
		try {
			$_REQUEST = $_POST;
			$record->populateByRequest('tags');
		} finally {
			$_REQUEST = $request;
		}
		$this->assertSame('two,one', $record->tags);

	}

	/** SQL types drive the controls when no explicit cast is registered. */
	public function testOptionalControls(): void {

		$this->db->setTableDescription('orm_articles', [
			'id' => ['int', 'NO', 'PRI', null, ''],
			'state' => ["enum('draft','live')", 'YES', '', null, ''],
			'body' => ['longtext', 'NO', '', null, '']
		]);

		$record = new class extends ActiveRecord {
			public const TABLE_NAME = 'orm_articles';
			public const TABLE_KEY = 'id';
			protected int $id = 1;
			protected ?string $state = null;
			protected string $body = 'Content';
		};

		$form = $record->getForm();
		$this->assertInstanceOf(FormControls\Select::class, $form->control('state'));
		$this->assertFalse($form->control('state')->required);
		$this->assertStringContainsString('Choose', $form->control('state')->render());
		$this->assertInstanceOf(FormControls\Textarea::class, $form->control('body'));
		$this->assertTrue($form->control('body')->required);
		$this->assertStringContainsString('>Content</textarea>', $form->control('body')->render());

	}

}
