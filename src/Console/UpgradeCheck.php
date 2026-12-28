<?php

declare(strict_types=1);

namespace Pair\Console;

use PhpToken;

/** Read-only Pair 4 migration hints. Never load PHP or configuration from the target. */
final class UpgradeCheck {

	private const CLASSES = [
		'Core\Controller' => 'Extend Pair\Web\Controller and return explicit responses.',
		'Core\View' => 'Move data to a page state and render a layout.',
		'Exceptions\AjaxException' => 'Use Pair\Exceptions\ApiException and update catches.',
		'Html\UiRenderers\BulmaUiRenderer' => 'Select native HTML or Bootstrap.',
		'Helpers\PwaManifest' => 'Own the manifest in the app.',
		'Helpers\PwaConfig' => 'Own service worker settings in the app.',
		'Services\OneSignalNotification' => 'Migrate notification delivery and review subscriptions.',
		'Services\GooglePlacesService' => 'Move Places calls to your integration.'
	];

	private const METHODS = [
		'pairJsonError pairJsonMessage pairJsonSuccess pairJsonData pairJsonDataResponse' => 'Return a dataResponse, problemResponse or JsonResponse. Verify the client envelope.',
		'sendLegacyAccessTokenResponse' => 'Return accessTokenResponse after authentication.',
		'isLegacyValid' => 'Review isValid or validateBearer and test revoked clients.',
		'displayMode overlay' => 'Check SweetToast calls. Keep these options on IziToast only.',
		'chatId message photo' => 'For TelegramBotClient use sendMessage or sendPhoto with the chat ID.',
		'isBulma' => 'Choose a supported UiTheme renderer.',
		'placesGet placesPost' => 'Move Places calls to your integration.',
		'chunkWhile unlessEmpty unlessNotEmpty' => 'Check Collection chunk, whenNotEmpty and whenEmpty semantics.',
		'skip take' => 'Check receivers. Use Query offset/limit or Collection slice.',
		'dd dump' => 'Inspect Collection all() locally.',
		'getErrorCount getWarningCount getQueryCount' => 'Track custom metrics outside LogBar.',
		'setCsvDelimiter setOutputFormat' => 'Check Report setCsvOptions or setDownloadFormat.',
		'arrayToPositive getDatesFromRange getDateTimeFromRfc isUserAgentMobile jsonSuccess printXmlData' => 'Review retired Utilities helpers in UPGRADE_V5.md.'
	];

	/** Inspect a project tree in deterministic order. Distinguish findings from incomplete scans. */
	public function run(array $args, string $cwd): int {

		$json = false;
		$target = $cwd;
		foreach ($args as $arg) {
			if ('--help' === $arg or '-h' === $arg) {
				print "pair upgrade:check [--path=APP] [--json]\nRead-only PHP scan. Exit 0 clean, 1 review, 2 incomplete.\n";
				return 0;
			} else if ('--json' === $arg) {
				$json = true;
			} else if (str_starts_with($arg, '--path=') and strlen($arg) > 7) {
				$path = substr($arg, 7);
				$target = str_starts_with($path, '/') ? $path : $cwd . '/' . $path;
			} else {
				fwrite(STDERR, "Unknown option. See upgrade:check --help.\n");
				return 2;
			}
		}

		if (!class_exists(PhpToken::class)) {
			fwrite(STDERR, "upgrade:check requires the PHP tokenizer extension.\n");
			return 2;
		}
		$root = realpath($target);
		$files = 0;
		$issues = $errors = [];
		$methods = [];
		foreach (self::METHODS as $list => $hint) {
			foreach (explode(' ', $list) as $method) {
				$methods[strtolower($method)] = $hint;
			}
		}
		if (false === $root or !is_dir($root) or dirname($root) === $root or is_link($target)) {
			$errors[] = 'Choose an application directory.';
		} else {
			$pending = [''];
			while ($pending) {
				$directory = array_pop($pending);
				$entries = @scandir($root . '/' . $directory);
				if (false === $entries) {
					$errors[] = 'Cannot read ' . $directory;
					continue;
				}
				foreach ($entries as $entry) {
					$file = $directory . $entry;
					$path = $root . '/' . $file;
					if ('.' === $entry[0] or is_link($path)) {
						continue;
					}
					if (is_dir($path)) {
						if (!in_array($entry, ['vendor', 'node_modules', 'cache', 'temp', 'storage', 'uploads'], true)) {
							$pending[] = $file . '/';
						}
						continue;
					}
					if (!is_file($path) or !preg_match('/\.(?:php|phtml|inc)$/iD', $entry)) {
						continue;
					}
					$source = @file_get_contents($path, false, null, 0, 2097153);
					if (false === $source or strlen($source) > 2097152) {
						$errors[] = 'Unreadable or larger than 2 MiB: ' . $file;
						continue;
					}
					try {
						$this->inspect($source, $file, $methods, $issues);
						$files++;
					} catch (\ParseError $error) {
						$errors[] = 'Parse error in ' . $file . ':' . $error->getLine();
					}
				}
			}
			if (!$files) {
				$errors[] = 'No readable PHP files.';
			}
		}

		if ($json) {
			print json_encode(compact('files', 'issues', 'errors'), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
		} else {
			foreach ($issues as $row) {
				printf("%s:%d [%s] %s — %s\n", $row['file'], $row['line'], $row['kind'], $row['symbol'], $row['hint']);
			}
			foreach ($errors as $error) {
				print $error . PHP_EOL;
			}
			printf("%d files, %d checks to review. Verify dynamic calls and configuration separately.\n", $files, count($issues));
		}
		return $errors ? 2 : (count($issues) ? 1 : 0);

	}

	/** Flag removed qualified names and possible calls, without printing application text. */
	private function inspect(string $source, string $file, array $methods, array &$issues): void {

		$group = '';
		$previous = $before = null;
		$classes = array_change_key_case(self::CLASSES);
		foreach (PhpToken::tokenize($source, TOKEN_PARSE) as $token) {
			if ($token->isIgnorable()) {
				continue;
			}
			$symbol = ltrim($token->text, '\\');
			$hint = null;
			$kind = 'class';
			if ($token->is('{') and $previous?->is(T_NS_SEPARATOR)) {
				$group = ltrim($before->text, '\\') . '\\';
			} else if ($token->is('}')) {
				$group = '';
			} else if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) {
				if ('BULMA' === $symbol and $previous?->is(T_DOUBLE_COLON)) {
					$hint = 'Check UiTheme::BULMA and choose a supported renderer.';
					$kind = 'possible-constant';
				}
				$symbol = $group . $symbol;
				if (str_starts_with(strtolower($symbol), 'pair\\')) {
					$hint = $classes[strtolower(substr($symbol, 5))] ?? null;
				}
			} else if ($token->is('(') and $previous?->is(T_STRING)
				and $before?->is([T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
				// A method name alone cannot establish the receiver type.
				$kind = 'possible-call';
				$symbol = $previous->text;
				$hint = $methods[strtolower($symbol)] ?? null;
			}
			if ($hint) {
				$line = 'possible-call' === $kind ? $previous->line : $token->line;
				$issues[] = compact('file', 'line', 'kind', 'symbol', 'hint');
			}
			$before = $previous;
			$previous = $token;
		}

	}

}
