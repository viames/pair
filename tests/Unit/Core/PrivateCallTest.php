<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Api\Idempotency;
use Pair\Api\Request;
use Pair\Cache\CacheStore;
use Pair\Core\Application;
use Pair\Helpers\ChartJs;
use Pair\Helpers\PwaConfig;
use Pair\Helpers\PwaManifest;
use Pair\Models\Template;
use Pair\Orm\ActiveRecord;
use Pair\Packages\InstallablePackage;
use Pair\Tests\Support\OrmClient;
use Pair\Tests\Support\OrmTestCase;

/** Private methods in application subclasses must not intercept framework internals. */
final class PrivateCallTest extends OrmTestCase {

	/** Late binding still selects the model table, key and declared properties. */
	public function testModel(): void {
		$model = new class(1) extends ActiveRecord {
			public const TABLE_NAME = OrmClient::TABLE_NAME;
			public const TABLE_KEY = 'id';
			protected ?int $id = null;
			protected string $fullName = '';

			/** Unrelated model helper. */
			private static function hasCompoundKey(): void {}
		};

		$this->assertSame(1, $model->getId());
		$this->assertSame('Anna', $model->fullName);
		$this->assertSame('Carla', $model::getLast()->fullName);
	}

	/** A child method cannot replace the framework cookie decision. */
	public function testCookies(): void {
		$this->assertSame(Application::getCookieParams(1), CookieFixture::getCookieParams(1));
		$this->assertSame(Application::getSessionCookieParams(1), CookieFixture::getSessionCookieParams(1));
	}

	/** A subclass may provide its own palette constant independently of private method names. */
	public function testPalette(): void {
		$this->assertSame('#123456', PaletteFixture::defaultPaletteColor());
		$this->assertSame(['#123456', '#123456'], PaletteFixture::defaultPaletteColors(2));
	}

	/** A chart without a current template falls back to the framework palette. */
	public function testChart(): void {
		$this->assertSame(Template::defaultPaletteColor(), ChartFixture::color());
		$this->assertSame(Template::defaultPaletteColors(2), ChartFixture::colors(2));
	}

	/** Normalization is independent of private helpers on custom manifest generators. */
	public function testManifest(): void {
		$manifest = new class extends PwaManifest {
			/** Local text helper. */
			private static function normalizeText(): void {}
		};
		$this->assertSame('App', $manifest::toArray(['name' => ' App '])['name']);
	}

	/** Cache entries are normalized and deduplicated inside the framework. */
	public function testPrecache(): void {
		$config = new class extends PwaConfig {
			/** Local cache helper. */
			private static function normalizePrecacheList(): void {}
		};
		$this->assertSame(['/a'], $config::normalize(['precache' => [' /a ', '/a']])['precache']);
	}

	/** Read a package manifest without installing anything. */
	public function testPackage(): void {
		$package = new class extends InstallablePackage {
			/** Local XML helper. */
			private static function loadManifestXml(): void {}
		};
		$file = tempnam(sys_get_temp_dir(), 'pair-manifest-');
		try {
			file_put_contents($file, '<root><package><name>Test</name></package></root>');
			$this->assertSame('Test', (string)$package::readManifestFile($file)->package->name);
		} finally {
			unlink($file);
		}
	}

	/** A separate cache helper cannot prevent the configured store from receiving deletes. */
	public function testIdempotency(): void {
		$handler = new class extends Idempotency {
			/** Local storage helper. */
			private static function store(): void {}
		};
		$store = $this->createMock(CacheStore::class);
		$store->expects($this->once())->method('delete')->willReturn(true);
		$handler::setStore($store);
		$_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'example';
		$this->assertTrue($handler::clearProcessing(new Request(), 'orders'));
	}
}

/** An application with an independent request helper. */
final class CookieFixture extends Application {
	/** Local request helper. */
	private static function isSecureRequest(): void {}
}

/** A custom template with one palette entry. */
final class PaletteFixture extends Template {
	public const DEFAULT_PALETTE = ['#123456'];

	/** Local palette helper. */
	private static function pickPaletteColor(): void {}
}

/** A custom chart with an independent template resolver. */
final class ChartFixture extends ChartJs {
	/** Local template helper. */
	private static function resolveTemplate(): void {}
}
