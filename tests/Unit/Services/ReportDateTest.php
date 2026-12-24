<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Services;

use Pair\Services\Report;
use Pair\Tests\Support\TestCase;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** CSV and Excel must agree on the built-in report date formats. */
final class ReportDateTest extends TestCase {

	/** The Date keyword takes precedence over PHP's case-insensitive date() function. */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testSheetDate(): void {

		if (class_exists(Spreadsheet::class)) {
			$cell = (new Spreadsheet())->getActiveSheet()->getCell('A1');
		} else {
			$cell = new class {
				public mixed $value = null;

				/** Keep the written value without loading an Excel writer. */
				public function setValue(mixed $value): void {
					$this->value = $value;
				}

				/** Expose the same observable result as a spreadsheet cell. */
				public function getValue(): mixed {
					return $this->value;
				}
			};
			class_alias($cell::class, Cell::class);
		}
		$report = new class extends Report {};
		$format = new \ReflectionMethod($report, 'formatCell');
		$format->invokeArgs($report, [&$cell, new \DateTime('2026-03-17'), 'Date']);
		$this->assertSame('17/03/2026', $cell->getValue());
		$format->invokeArgs($report, [&$cell, 'abc', 'strtoupper']);
		$this->assertSame('ABC', $cell->getValue());

	}

	/** Immutable date objects must not silently produce empty CSV columns. */
	public function testImmutableCells(): void {

		$report = new class extends Report {
			/** Prepare both formats against the same source value. */
			public function __construct() {
				parent::__construct();
				$this->addColumn('Day', 'Date')->addColumn('Instant', 'DateTime');
				$date = new \DateTimeImmutable('2026-03-17 16:45:12 UTC');
				$this->addRow([$date, $date]);
			}
		};

		$file = TEMP_PATH . 'dates-' . bin2hex(random_bytes(6)) . '.csv';
		try {
			$this->assertTrue($report->save($file));
			$this->assertStringContainsString('17/03/2026', file_get_contents($file));
			$this->assertStringContainsString('17/03/2026 16:45:12', file_get_contents($file));
		} finally {
			if (is_file($file)) {
				unlink($file);
			}
		}

	}

}
