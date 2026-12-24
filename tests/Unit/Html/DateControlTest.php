<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Html;

use Pair\Core\Application;
use Pair\Html\Form;
use Pair\Html\FormControls;
use Pair\Models\User;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Exercise the real form controls with isolated application and time zone settings. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DateControlTest extends TestCase {

	/** Select native controls without loading translations or a database. */
	protected function setUp(): void {

		parent::setUp();
		$_COOKIE['InputTypesDate'] = '1';
		$_COOKIE['InputTypesDatetime'] = '1';

	}

	/** The same UTC instant falls in the next day and month in Rome. */
	public static function controls(): array {

		return [
			'date' => ['date', '2026-04-01', '2026-03-31'],
			'datetime' => ['datetime', '2026-04-01T00:15:42', '2026-03-31T22:15:42'],
			'month' => ['month', '2026-04', '2026-03']
		];

	}

	/** Convert for display only, preserving the original object and scalar inputs. */
	#[DataProvider('controls')]
	public function testUserZone(string $type, string $local, string $original): void {

		$user = $this->createStub(User::class);
		$user->method('getDateTimeZone')->willReturn(new \DateTimeZone('Europe/Rome'));
		$this->setInaccessibleProperty(Application::getInstance(), 'currentUser', $user);
		$source = new \DateTime('2026-03-31 22:15:42', new \DateTimeZone('UTC'));
		$control = (new Form())->$type('event');

		$_ENV['UTC_DATE'] = true;
		$this->assertSame($control, $control->value($source));
		$this->assertStringContainsString('value="' . $local . '"', $control->render());
		$this->assertSame('2026-03-31T22:15:42 UTC', $source->format('Y-m-d\TH:i:s e'));
		$this->assertStringContainsString('value="' . $original . '"', $control->value($original)->render());

		$_ENV['UTC_DATE'] = false;
		$this->assertStringContainsString('value="' . $original . '"', $control->value($source)->render());

	}

	/** PHP requires invariant protected property types in custom controls from Pair 4.4.11. */
	#[DataProvider('controls')]
	public function testLegacyBoundDeclarations(string $type, string $local, string $original): void {

		$control = match ($type) {
			'date' => new class('event') extends FormControls\Date {
				protected string|FormControls\Datetime|null $min = null;
				protected string|FormControls\Datetime|null $max = null;
			},
			'datetime' => new class('event') extends FormControls\Datetime {
				protected string|FormControls\Datetime|null $min = null;
				protected string|FormControls\Datetime|null $max = null;
			},
			'month' => new class('event') extends FormControls\Month {
				protected string|FormControls\Datetime|null $min = null;
				protected string|FormControls\Datetime|null $max = null;
			}
		};

		$source = new \DateTime('2026-03-31 22:15:42', new \DateTimeZone('UTC'));
		$control->min = $source;
		$control->max((clone $source)->modify('+2 hours'));
		$this->assertSame($original, $control->min);
		$this->assertSame($local, $control->max);
		$this->assertStringContainsString('min="' . $original . '" max="' . $local . '"', $control->render());

		$control->min = null;
		$control->max = '"><tag>';
		$this->assertStringNotContainsString(' min=', $control->render());
		$this->assertStringContainsString('max="&quot;&gt;&lt;tag&gt;"', $control->render());

	}

	/** Magic assignment must accept the same date bounds as the fluent controls. */
	#[DataProvider('controls')]
	public function testDateBounds(string $type, string $local, string $original): void {

		$source = new \DateTime('2026-03-31 22:15:42', new \DateTimeZone('UTC'));
		$control = (new Form())->$type('event');
		$control->min = $source;
		$control->max = (clone $source)->modify('+2 hours');
		$html = $control->render();

		$this->assertStringContainsString('min="' . $original . '"', $html);
		$this->assertStringContainsString('max="' . $local . '"', $html);

	}

	/** Native time inputs require hours and minutes, including when bounds are assigned directly. */
	public function testTimeBounds(): void {

		$start = new \DateTime('2026-03-31 08:15:00');
		$end = new \DateTime('2026-03-31 16:45:00');
		$control = (new Form())->time('event')->min($start)->max($end);
		$this->assertStringContainsString('min="08:15" max="16:45"', $control->render());
		$control->min = $start;
		$control->max = $end;
		$this->assertStringContainsString('min="08:15" max="16:45"', $control->render());

	}

	/** Time-only fields also support guests, without mutating their date object. */
	public function testGuestTime(): void {

		define('BASE_TIMEZONE', 'Europe/Rome');
		$_ENV['UTC_DATE'] = true;
		$source = new \DateTime('2026-03-31 22:15:42', new \DateTimeZone('UTC'));
		$field = (new Form())->time('event')->value($source);
		$this->assertStringContainsString('value="00:15"', $field->render());
		$this->assertSame('22:15 UTC', $source->format('H:i e'));

	}

	/** A public form without a logged-in user uses the application time zone. */
	public function testGuestZone(): void {

		define('BASE_TIMEZONE', 'America/New_York');
		$_ENV['UTC_DATE'] = true;
		$source = new \DateTime('2026-01-01 02:15:00', new \DateTimeZone('UTC'));
		$form = new Form();

		$this->assertStringContainsString('value="2025-12-31"', $form->date('day')->value($source)->render());
		$this->assertStringContainsString('value="2025-12-31T21:15:00"', $form->datetime('start')->value($source)->render());
		$this->assertStringContainsString('value="2025-12"', $form->month('period')->value($source)->render());

	}

	/** A minimal CLI bootstrap may omit BASE_TIMEZONE. */
	public function testUtcFallback(): void {

		$_ENV['UTC_DATE'] = true;
		$source = new \DateTime('2026-01-01 00:15:00', new \DateTimeZone('Europe/Rome'));
		$control = (new Form())->datetime('start')->datetimeFormat('d/m/Y H:i');

		$this->assertStringContainsString('value="31/12/2025 23:15"', $control->value($source)->render());

	}

}
