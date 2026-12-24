<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Html;

use Pair\Html\Form;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Validate submitted options using the same structure as the rendered select. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SelectionTest extends TestCase {

	/** Keep the request and its diagnostics isolated from other forms. */
	protected function setUp(): void {

		parent::setUp();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_ENV['PAIR_LOGGER_DISABLED'] = true;

	}

	/** Validate every selection and reject nested arrays, even when one entry is valid. */
	public function testMultiple(): void {

		$field = (new Form())->select('items')->multiple()->arrayName()->required()->options([0 => 'Zero', 1 => 'One']);
		$_POST['items'] = ['0', '1'];
		$this->assertTrue($field->validate());
		$_POST['items'] = ['1', '2'];
		$this->assertFalse($field->validate());
		$_POST['items'] = [['1']];
		$this->assertFalse($field->validate());
		$_POST['items'] = [];
		$this->assertFalse($field->validate());
		unset($_POST['items']);
		$this->assertFalse($field->validate());

	}

	/** Options inside an optgroup are valid submissions, the group itself is not. */
	public function testGrouped(): void {

		$field = (new Form())->select('city')->required()->grouped([
			(object)['group' => 'Italy', 'list' => [(object)['value' => '01', 'text' => 'Rome']]]
		]);
		$_POST['city'] = '01';
		$this->assertTrue($field->validate());
		$_POST['city'] = 'Italy';
		$this->assertFalse($field->validate());

	}

	/** A single select must match the submitted option value as rendered. */
	public function testExactValue(): void {

		$field = (new Form())->select('code')->options(['01' => 'One'])->empty('Choose');
		$_POST['code'] = '1';
		$this->assertFalse($field->validate());
		$_POST['code'] = ['01'];
		$this->assertFalse($field->validate());
		$_POST['code'] = '01';
		$this->assertTrue($field->validate());
		unset($_POST['code']);
		$this->assertTrue($field->validate());

	}

	/** An unselected optional multiple control has no submitted key. */
	public function testOptionalMultiple(): void {

		$field = (new Form())->select('items')->multiple()->arrayName()->options([0 => 'Zero', 1 => 'One']);
		$this->assertTrue($field->validate());
		$_POST['items'] = '0';
		$this->assertTrue($field->validate());

	}

	/** An empty option may come from empty() or be an explicit list entry. */
	public function testEmptyChoice(): void {

		$form = new Form();
		$_POST['items'] = [''];
		$field = $form->select('items[]')->multiple()->empty('None')->options(['a' => 'A']);
		$this->assertTrue($field->validate());
		$this->assertFalse($field->required()->validate());
		$_POST['state'] = '';
		$field = $form->select('state')->options(['' => 'Any', 'live' => 'Published']);
		$this->assertTrue($field->validate());
		$this->assertFalse($field->required()->validate());

	}

	/** Render a quoted option attribute as one value, preserving its original contents. */
	public function testOptionMetadata(): void {

		$source = (object)['id' => 1, 'name' => 'Rome', 'title' => 'A "quoted" & B'];
		$html = (new Form())->select('city')->options([$source], 'id', 'name', ['title'])->render();
		$this->assertStringContainsString('title="A &quot;quoted&quot; &amp; B"', $html);

	}

	/** Empty optional numbers bypass bounds, but supplied text still has to be numeric. */
	public function testOptionalNumber(): void {

		$field = (new Form())->number('quantity')->min(3);
		$this->assertTrue($field->validate());
		$_POST['quantity'] = 'many';
		$this->assertFalse($field->validate());
		$_POST['quantity'] = ['3'];
		$this->assertFalse($field->validate());
		$_POST['quantity'] = '3';
		$this->assertTrue($field->validate());

	}

	/** A zero boundary still constrains a submitted numeric value. */
	public function testZeroBounds(): void {

		$form = new Form();
		$_POST['quantity'] = '-1';
		$_POST['discount'] = '1';
		$this->assertFalse($form->number('quantity')->min(0)->validate());
		$this->assertFalse($form->number('discount')->max(0)->validate());

	}

}
