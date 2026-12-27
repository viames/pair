<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Orm;

use Pair\Orm\MigrationFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Split trusted MySQL migration fixtures without executing their contents. */
final class MigrationFileTest extends TestCase {

	/** Preserve statement order and descriptions across comments, CRLF and a UTF-8 BOM. */
	public function testDescriptions(): void {
		$sql = "\xef\xbb\xbf-- First\r\n-- change\r\nSELECT 1; SELECT 2; -- previous\r\n"
			. "# Next change\r\n/* separator ; */ SELECT 3; -- done";
		$items = MigrationFile::parse($sql);
		$this->assertSame(['First change', '', 'Next change'], array_column($items, 'description'));
		$this->assertSame(['SELECT 1', 'SELECT 2', 'SELECT 3'], array_column($items, 'sql'));
		$this->assertSame([], MigrationFile::parse(" -- comments only\n/* comment */"));
	}

	/** Ignore delimiter-like text inside literals, quoted identifiers and inline comments. */
	public function testQuotes(): void {
		$statement = <<<'SQL'
SELECT 'one; two', 'it''s; fine', 'a\';b', "c;d", `a``;b`, 4--1
/* ; */ FROM sample -- ; ignored
WHERE name = '#;'
SQL;
		$items = MigrationFile::parse($statement . "; /*!40101 SET NAMES utf8mb4 */;");
		$this->assertSame([$statement, '/*!40101 SET NAMES utf8mb4 */'], array_column($items, 'sql'));
	}

	/** Preserve nested bodies and distinguish a simple trigger from a compound one. */
	public function testTriggers(): void {
		$trigger = <<<'SQL'
CREATE /* definition */ DEFINER=`demo`@`localhost` TRIGGER update_label BEFORE UPDATE ON items FOR EACH ROW
BEGIN
	IF NEW.active THEN
		BEGIN
			SET NEW.label = CASE WHEN NEW.id = 1 THEN 'END;' ELSE 'other' END;
		END;
	END IF;
END
SQL;
		$simple = "CREATE TRIGGER init_label BEFORE INSERT ON items FOR EACH ROW SET NEW.label = 'start'";
		$items = MigrationFile::parse($trigger . ";\n" . $simple . ";\nSELECT 2;");
		$this->assertSame([$trigger, $simple, 'SELECT 2'], array_column($items, 'sql'));
	}

	/** Switch delimiters without forwarding the client command to a database. */
	public function testDelimiter(): void {
		$sql = <<<'SQL'
-- Create helper
delimiter $$
CREATE PROCEDURE example() BEGIN SELECT '$$'; SELECT 2; END$$
DELIMITER //
SELECT 'https://example.test'//
DELIMITER ;
SELECT 3;
SQL;
		$items = MigrationFile::parse($sql);
		$this->assertSame(['Create helper', '', ''], array_column($items, 'description'));
		$this->assertSame([
			"CREATE PROCEDURE example() BEGIN SELECT '$$'; SELECT 2; END",
			"SELECT 'https://example.test'", 'SELECT 3'
		], array_column($items, 'sql'));
	}

	/** A column or alias named delimiter on the same line is ordinary SQL. */
	public function testDelimiterAlias(): void {
		$items = MigrationFile::parse("SELECT 1 AS delimiter ;\nSELECT delimiter =\n 1 FROM settings;");
		$this->assertSame(["SELECT 1 AS delimiter", "SELECT delimiter =\n 1 FROM settings"], array_column($items, 'sql'));
	}

	/** Cover incomplete tails after an otherwise usable statement. */
	public static function incomplete(): array {
		return [
			['SELECT 2'], ["SELECT 'missing;"], ['SELECT `open;'], ['/* unfinished'],
			['DELIMITER'], ['DELIMITER ; DROP'], ["DELIMITER //\nSELECT 1;"],
			['CREATE PROCEDURE example() BEGIN SELECT 1;'], ["SELECT 2\nDELIMITER ;"]
		];
	}

	/** The caller must receive an exception rather than a partial statement list. */
	#[DataProvider('incomplete')]
	public function testIncomplete(string $tail): void {
		$this->expectException(\UnexpectedValueException::class);
		MigrationFile::parse("SELECT 1;\n" . $tail);
	}

	/** The file entry point reads local bytes and exposes the usual description and sql fields. */
	public function testRead(): void {
		$path = tempnam(sys_get_temp_dir(), 'pair-sql-');
		$this->assertIsString($path);
		try {
			file_put_contents($path, "-- First\nSELECT 1;");
			$items = MigrationFile::read($path);
			$this->assertCount(1, $items);
			$this->assertSame('First', $items[0]->description);
			$this->assertSame('SELECT 1', $items[0]->sql);
		} finally {
			unlink($path);
		}
		$this->expectException(\RuntimeException::class);
		MigrationFile::read($path);
	}

}
