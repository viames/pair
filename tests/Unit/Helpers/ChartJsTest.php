<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Helpers;

use Pair\Core\Application;
use Pair\Helpers\ChartJs;
use Pair\Models\Locale;
use Pair\Models\Session;
use Pair\Models\User;
use Pair\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** Exercise the serialized chart configuration without loading a browser. */
final class ChartJsTest extends TestCase {

	/** A per-side adjustment must work after setting uniform padding. */
	public function testPaddingOverride(): void {

		$chart = (new ChartJs('line'))->padding(8)->padding(['right' => 0])->padding(['top' => 4]);
		$padding = json_decode($chart->renderConfig(), true)['options']['layout']['padding'];
		$this->assertEquals(['top' => 4, 'right' => 0, 'bottom' => 8, 'left' => 8], $padding);
		$this->assertSame(2, json_decode($chart->padding(2)->renderConfig(), true)['options']['layout']['padding']);

	}

	/** Reversed endpoints must still yield chronological labels for the half-open interval. */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testReversedLabels(): void {

		$locale = $this->createStub(Locale::class);
		$locale->method('getRepresentation')->willReturn('en_US');
		$user = $this->createStub(User::class);
		$user->method('getLocale')->willReturn($locale);

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($app, 'currentUser', $user);
		(new \ReflectionProperty(Application::class, 'instance'))->setValue(null, $app);
		session_id('pair-chart');
		$session = (new \ReflectionClass(Session::class))->newInstanceWithoutConstructor();
		$this->setInaccessibleProperty($session, 'timezoneName', 'UTC');
		(new \ReflectionProperty(Session::class, 'currentSessionId'))->setValue(null, session_id());
		(new \ReflectionProperty(Session::class, 'currentSession'))->setValue(null, $session);

		$first = new \DateTimeImmutable('2026-03-01 UTC');
		$last = new \DateTimeImmutable('2026-03-04 UTC');
		$chart = new ChartJs('line');
		foreach ([[$last, $first], [$first, $last]] as [$start, $end]) {
			$chart->rangeLabels($start, $end, 'day', 'yyyy-MM-dd');
			$this->assertSame(['2026-03-01', '2026-03-02', '2026-03-03'], json_decode($chart->renderConfig(), true)['data']['labels']);
		}

	}

}
