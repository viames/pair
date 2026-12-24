<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Helpers\Markdown;
use Pair\Tests\Support\TestCase;

/** Exercise the state transitions between paragraphs and lists. */
final class MarkdownTest extends TestCase {

	/** Neither a zero paragraph nor a pending list may disappear on a block change. */
	public function testBlockTransitions(): void {

		$this->assertSame(
			"<p>0</p>\n<ul>\n<li>first</li>\n</ul>\n<ol>\n<li>second</li>\n</ol>\n<p>end</p>",
			Markdown::toHtml("0\n- first\n1. second\n\nend")
		);
		$this->assertSame("<ul>\n<li>last</li>\n</ul>", Markdown::toHtml('- last'));

	}

}
