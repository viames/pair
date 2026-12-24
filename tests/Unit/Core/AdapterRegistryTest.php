<?php

declare(strict_types=1);

namespace Pair\Tests\Unit\Core;

use Pair\Core\AdapterRegistry;
use Pair\Tests\Support\TestCase;

/**
 * Covers the explicit runtime adapter registry.
 */
class AdapterRegistryTest extends TestCase {

	/**
	 * Verify adapters can be registered, resolved, and removed by capability key.
	 */
	public function testRegisterResolveAndRemoveAdapter(): void {

		$registry = new AdapterRegistry();
		$adapter = new \ArrayObject(['ready' => true]);

		$registry->set('payments.gateway', $adapter);

		$this->assertTrue($registry->has('payments.gateway'));
		$this->assertSame($adapter, $registry->get('payments.gateway'));
		$this->assertSame($adapter, $registry->require('payments.gateway', \ArrayObject::class));

		$registry->remove('payments.gateway');

		$this->assertFalse($registry->has('payments.gateway'));
		$this->assertNull($registry->get('payments.gateway'));

	}

	/** Discovery is side-effect free. The first lookup constructs a shared instance. */
	public function testFactory(): void {

		$registry = new AdapterRegistry();
		$calls = 0;
		$registry->setFactory(' Payments ', static function () use (&$calls): object {
			$calls++;
			return new \ArrayObject();
		});

		$this->assertTrue($registry->has('payments'));
		$this->assertSame([], $registry->all());
		$this->assertSame(0, $calls);
		$adapter = $registry->require('PAYMENTS', \ArrayAccess::class);
		$this->assertSame($adapter, $registry->get('payments'));
		$this->assertSame(['payments' => $adapter], $registry->all());
		$this->assertSame(1, $calls);

		$this->expectException(\InvalidArgumentException::class);
		$registry->get('payments', \stdClass::class);

	}

	/** Replacing, removing and clearing pending factories must never call them. */
	public function testReplacement(): void {

		$registry = new AdapterRegistry();
		$unused = static fn() => throw new \LogicException('Unused provider loaded');
		$registry->setFactory('ai', $unused);
		$registry->set('ai', $unused);
		$this->assertSame($unused, $registry->get('ai'));

		$registry->setFactory('ai', static fn() => new \stdClass());
		$this->assertInstanceOf(\stdClass::class, $registry->get('ai'));
		$registry->setFactory('mail', $unused);
		$registry->remove('MAIL');
		$this->assertFalse($registry->has('mail'));
		$registry->setFactory('mail', $unused);
		$registry->clear();
		$this->assertNull($registry->get('mail'));
		$this->assertSame([], $registry->all());

	}

	/** An unavailable SDK or an invalid factory must not poison future attempts. */
	public function testFactoryRetry(): void {

		$registry = new AdapterRegistry();
		$attempts = 0;
		$registry->setFactory('storage', static function () use (&$attempts) {
			return match (++$attempts) {
				1 => throw new \RuntimeException('SDK missing'),
				2 => null,
				default => new \stdClass()
			};
		});

		try {
			$registry->get('storage');
			$this->fail('The provider error must reach its caller.');
		} catch (\RuntimeException $error) {
			$this->assertSame('SDK missing', $error->getMessage());
		}

		try {
			$registry->require('storage');
			$this->fail('A factory must return an object.');
		} catch (\UnexpectedValueException $error) {
			$this->assertStringContainsString('storage', $error->getMessage());
		}

		$this->assertSame([], $registry->all());
		$this->assertInstanceOf(\stdClass::class, $registry->require('storage'));
		$this->assertSame(3, $attempts);

	}

	/** Detect indirect cycles and allow the same keys to resolve once corrected. */
	public function testCycle(): void {

		$registry = new AdapterRegistry();
		$registry->setFactory('a', static fn() => $registry->require('b'));
		$registry->setFactory('b', static fn() => $registry->require('a'));

		try {
			$registry->require('a');
			$this->fail('A cycle must stop before recursion.');
		} catch (\LogicException $error) {
			$this->assertStringContainsString('Circular', $error->getMessage());
		}

		$registry->set('b', $fixed = new \stdClass());
		$this->assertSame($fixed, $registry->require('a'));

	}

	/** A removed registration cannot be restored by an in-flight factory. */
	public function testFactoryRemoval(): void {

		$registry = new AdapterRegistry();
		$registry->setFactory('ai', static function () use ($registry): object {
			$registry->remove('ai');
			return new \stdClass();
		});

		try {
			$registry->require('ai');
			$this->fail('The removed adapter must stay unavailable.');
		} catch (\LogicException $error) {
			$this->assertFalse($registry->has('ai'));
		}

	}

	/**
	 * Verify missing adapters fail explicitly when required.
	 */
	public function testRequireFailsWhenAdapterIsMissing(): void {

		$registry = new AdapterRegistry();

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Pair adapter "ai" has not been registered.');

		$registry->require('ai');

	}

	/**
	 * Verify type expectations protect consumers from wrong adapters.
	 */
	public function testExpectedTypeIsEnforced(): void {

		$registry = new AdapterRegistry();
		$registry->set('mailer', new \stdClass());

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Pair adapter "mailer" must implement ArrayAccess.');

		$registry->get('mailer', \ArrayAccess::class);

	}

	/**
	 * Verify adapter keys must be explicit and stable.
	 */
	public function testInvalidAdapterNameIsRejected(): void {

		$registry = new AdapterRegistry();

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid Pair adapter name');

		$registry->set('not valid', new \stdClass());

	}

}
