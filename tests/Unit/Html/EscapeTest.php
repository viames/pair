<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Html;

use Pair\Html\Escape;
use Pair\Html\PageAssets;
use PHPUnit\Framework\TestCase;

/** Keep the template and embedded JSON contexts distinct. */
final class EscapeTest extends TestCase {

	/** Raw text includes quotes, existing entities, zero values and malformed bytes. */
	public function testHtml(): void {
		$this->assertSame('&lt;a&gt;&quot;&#039;&amp;amp;è', Escape::html('<a>"\'&amp;è'));
		$this->assertSame('0', Escape::html(0));
		$this->assertSame('', Escape::html(null));
		$this->assertSame("x\u{fffd}", Escape::html("x\xff"));
	}

	/** A closing tag in a JSON key or value must not terminate the enclosing script. */
	public function testScript(): void {
		$values = ['</ScRiPt>' => ['<b>"Città" & \'test\'</b>', "\u{2028}", null, 0, true]];
		$json = Escape::json($values);
		$this->assertStringNotContainsString('<', $json);
		$this->assertStringNotContainsString('&', $json);
		$this->assertSame($values, json_decode($json, true, flags: JSON_THROW_ON_ERROR));
		$script = PageAssets::scripts($values, [], [], null);
		$this->assertSame(1, substr_count(strtolower($script), '</script>'));
		$this->assertStringContainsString('window.PairToastConfig = ' . $json . ';', $script);
	}

	/** Broken JSON data cannot silently produce an empty JavaScript expression. */
	public function testJsonFailure(): void {
		$this->expectException(\JsonException::class);
		Escape::json(["\xff"]);
	}

}
