<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Html\IziToast;
use Pair\Html\SweetToast;
use Pair\Tests\Support\TestCase;

/**
 * Covers script rendering for Pair application pages.
 */
class ApplicationScriptsTest extends TestCase {

	/**
	 * Verify Pair no longer injects Insight Hub client scripts from the core runtime.
	 */
	public function testScriptsIgnoreLegacyInsightHubConfiguration(): void {

		$this->writeEnvFile(implode("\n", [
			'INSIGHT_HUB_API_KEY=test-key',
			'INSIGHT_HUB_PERFORMANCE=true',
		]));
		Env::load();

		$reflection = new \ReflectionClass(Application::class);
		$app = $reflection->newInstanceWithoutConstructor();

		$scripts = $app->scripts();

		$this->assertStringContainsString('window.PairToastConfig', $scripts);
		$this->assertStringNotContainsString('bugsnag-js', $scripts);
		$this->assertStringNotContainsString('BugsnagPerformance', $scripts);
		$this->assertStringNotContainsString('test-key', $scripts);

	}

	/** Preserve attribute filtering, asset order and inline output across repeated renders. */
	public function testAssetOrder(): void {

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->setToastDriver('swal');
		$app->setToastPosition('bottom-start');
		$app->loadScript('first.js?v=1&x=2', true, true, [
			'type' => 'text/javascript', 'charset' => 'utf-8', 'integrity' => 'hash', 'crossorigin' => 'anonymous'
		]);
		$app->loadScript('second.js', attribs: ['type' => 'unsupported', 'charset' => ' ']);
		$app->addScript('one();');
		$app->addScript('two();');

		$scripts = <<<'HTML'
<script>window.PairToastConfig = {"driver":"sweetalert","position":"bottomLeft"};</script>
<script src="first.js?v=1&amp;x=2" defer async type="text/javascript" integrity="hash" crossorigin="anonymous" charset="utf-8"></script>
<script src="second.js"></script>
<script defer>
one();
two();
</script>
HTML;
		$this->assertSame($scripts, $app->scripts());
		$this->assertSame($scripts, $app->scripts());

		$app->loadManifest('app.webmanifest');
		$app->loadCss('base.css');
		$app->loadCss('base.css');
		$app->loadCss('extra.css');
		$this->assertSame('<link rel="stylesheet" href="base.css">' . "\n"
			. '<link rel="stylesheet" href="extra.css">' . "\n"
			. '<link rel="manifest" href="app.webmanifest">' . "\n", $app->styles());

	}

	/** Both drivers render common options and iziToast keeps its own display controls. */
	public function testToastDrivers(): void {

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->setToastDriver('sweetalert');
		$toast = $app->toast('Saved', 'Ready', 'success');
		$this->assertInstanceOf(SweetToast::class, $toast);
		$script = $toast->position('bottomLeft')->timeout(1200)->render();
		$this->assertStringContainsString('Swal.fire(', $script);
		$this->assertStringContainsString('position: "bottom-start"', $script);
		$this->assertStringContainsString('timer: 1200', $script);

		$app->setToastDriver('izitoast');
		$toast = $app->toast('Saved', 'Ready', 'success');
		$this->assertInstanceOf(IziToast::class, $toast);
		$script = $toast->displayMode(2)->overlay(true)->render();
		$this->assertStringContainsString('displayMode: 2', $script);
		$this->assertStringContainsString('overlay: true', $script);

	}

	/** Page notifications follow inline scripts and share a single DOM-ready listener. */
	public function testNotifications(): void {

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->addScript('boot();');
		$first = $app->toast('First', 'Saved', 'success');
		$second = $app->toast('Second', 'Ready', 'info');
		$modal = $app->modal('Notice', 'Review', 'info');
		$expected = "boot();\ndocument.addEventListener('DOMContentLoaded', function() {\n"
			. $modal->render() . $first->render() . $second->render() . "});\n</script>";
		$this->assertStringEndsWith($expected, $app->scripts());

	}

	/** Verify two areas can register the same assets without duplicate output. */
	public function testSkeletonAssetsAreDeferredAndDeduplicated(): void {

		$app = new \ReflectionClass(Application::class)->newInstanceWithoutConstructor();
		$app->loadSkeletonAssets('/portal/assets/');
		$app->loadSkeletonAssets('/portal/assets');

		$this->assertSame(1, substr_count($app->scripts(), '/portal/assets/PairSkeleton.js" defer'));
		$this->assertSame(1, substr_count($app->styles(), '/portal/assets/pair-skeleton.css'));

	}

}
