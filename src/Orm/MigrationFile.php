<?php

declare(strict_types=1);

namespace Pair\Orm;

/** Split a trusted MySQL migration into ordered statements without opening a connection. */
final class MigrationFile {

	/**
	 * Read one local file selected by the application's migration runner.
	 *
	 * @return list<\stdClass&object{description: string, sql: string}>
	 */
	public static function read(string $path): array {

		$file = realpath($path);
		$sql = (false !== $file and is_file($file)) ? @file_get_contents($file) : false;
		if (false === $sql) {
			throw new \RuntimeException('Cannot read the migration file.');
		}

		return self::parse($sql);

	}

	/**
	 * Collect leading line comments as descriptions and strip only statement terminators.
	 * Reject an incomplete file before handing any statements to the caller.
	 *
	 * @return list<\stdClass&object{description: string, sql: string}>
	 */
	public static function parse(string $sql): array {

		$statements = $description = [];
		$cursor = str_starts_with($sql, "\xEF\xBB\xBF") ? 3 : 0;
		$start = $lastStop = null;
		$delimiter = ';';
		$pattern = self::pattern($delimiter);
		$create = $routine = $ending = false;
		$depth = 0;

		while (preg_match($pattern, $sql, $match, PREG_OFFSET_CAPTURE, $cursor)) {
			[$token, $at] = $match[0];
			$previous = $cursor;
			$cursor = $at + strlen($token);

			if ('--' === $token or '#' === $token) {
				$length = strcspn($sql, "\r\n", $cursor);
				// A comment after a terminator on the same line belongs to the previous statement.
				$trailing = (!is_null($lastStop) and strcspn($sql, "\r\n", $lastStop, $at - $lastStop) === $at - $lastStop);
				if (is_null($start) and !$trailing) {
					$description[] = trim(substr($sql, $cursor, $length));
					$lastStop = null;
				}
				$cursor += $length;
				continue;
			}

			if ('/*' === $token) {
				$end = strpos($sql, '*/', $cursor);
				if (false === $end) {
					throw new \UnexpectedValueException('Unclosed migration comment.');
				}
				// Keep executable MySQL comments and optimizer hints in the SQL.
				if ('!' === $sql[$cursor] or '+' === $sql[$cursor]) {
					$start ??= $at;
				}
				$cursor = $end + 2;
				continue;
			}

			$word = strtoupper($token);
			// A new directive on its own line can expose a missing terminator. An inline alias cannot.
			if ('DELIMITER' === $word and (is_null($start)
				or preg_match('/\G\h*\R\s*DELIMITER\h+[[:punct:]]+\h*(?:\R|\z)/i', $sql, $match, 0, $previous))) {
				if (!is_null($start)) {
					throw new \UnexpectedValueException('Delimiter changed inside a migration statement.');
				}
				$length = strcspn($sql, "\r\n", $cursor);
				$delimiter = trim(substr($sql, $cursor, $length));
				$pattern = self::pattern($delimiter);
				$cursor += $length;
				continue;
			}

			// With the default delimiter, keep semicolons inside BEGIN and CASE blocks.
			// END IF, END LOOP and similar suffixes do not close a BEGIN block.
			if ($ending) {
				$ending = false;
				if (in_array($word, ['IF', 'LOOP', 'WHILE', 'REPEAT'], true)) {
					continue;
				}
				$depth--;
				if ('CASE' === $word) {
					continue;
				}
			}
			if ($token === $delimiter) {
				if (0 === $depth and !is_null($start)) {
					$statements[] = (object)[
						'description' => trim(implode(' ', $description)),
						'sql' => rtrim(substr($sql, $start, $at - $start))
					];
					$start = null;
					$create = $routine = false;
					$description = [];
					$lastStop = $cursor;
				}
				continue;
			}

			if (is_null($start)) {
				$start = $at;
				$create = (';' === $delimiter and 'CREATE' === $word);
			}
			if (in_array($token, ["'", '"', '`'], true)) {
				$cursor = self::quotedEnd($sql, $cursor, $token);
			} else if ($create and !$routine) {
				// Look past DEFINER clauses and comments without inspecting quoted identifiers.
				$routine = in_array($word, ['TRIGGER', 'PROCEDURE', 'FUNCTION', 'EVENT'], true);
			} else if ($routine) {
				if ('BEGIN' === $word or ('CASE' === $word and $depth > 0)) {
					$depth++;
				}
				$ending = ('END' === $word and $depth > 0);
			}
		}

		if (!is_null($start)) {
			throw new \UnexpectedValueException('Incomplete migration statement ' . (count($statements) + 1) . '.');
		}

		return $statements;

	}

	/** Match punctuation delimiters before ordinary SQL tokens. */
	private static function pattern(string $delimiter): string {

		if (!preg_match('~^[!$%&+/:;=?@^|-]{1,16}$~D', $delimiter) or '--' === $delimiter) {
			throw new \UnexpectedValueException('Unsupported migration delimiter.');
		}

		return '~' . preg_quote($delimiter, '~') . '|--(?=\s|\z)|/\*|[A-Za-z0-9_]+|\S~';

	}

	/** Skip a quoted string or identifier, respecting doubled quotes and MySQL string escapes. */
	private static function quotedEnd(string $sql, int $cursor, string $quote): int {

		$stops = '`' === $quote ? $quote : $quote . '\\';
		while ($cursor < strlen($sql)) {
			$cursor += strcspn($sql, $stops, $cursor);
			if (!isset($sql[$cursor])) {
				break;
			}
			if ($quote === $sql[$cursor] and ($sql[$cursor + 1] ?? '') !== $quote) {
				return $cursor + 1;
			}
			$cursor += 2;
		}

		throw new \UnexpectedValueException('Unclosed migration quote.');

	}

}
