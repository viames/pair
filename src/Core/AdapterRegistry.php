<?php

declare(strict_types=1);

namespace Pair\Core;

/**
 * Process-local registry for explicitly configured framework adapters.
 */
final class AdapterRegistry {

	/**
	 * Registered adapters keyed by normalized capability name.
	 *
	 * @var	array<string, object>
	 */
	private array $adapters = [];

	/** @var array<string, \Closure(): mixed> Results are validated on first use. */
	private array $factories = [];

	/** @var array<string, true> Detect direct and indirect recursion during construction. */
	private array $resolving = [];

	/**
	 * Remove every adapter from the registry.
	 */
	public function clear(): void {

		$this->adapters = [];
		$this->factories = [];

	}

	/**
	 * Return one adapter or null when it has not been registered.
	 *
	 * @param	string		$name			Capability name.
	 * @param	string|null	$expectedType	Optional class or interface the adapter must implement.
	 */
	public function get(string $name, ?string $expectedType = null): ?object {

		$key = $this->normalizeName($name);
		if (isset($this->factories[$key])) {
			$this->resolve($key);
		}

		$adapter = $this->adapters[$key] ?? null;

		if (!$adapter) {
			return null;
		}

		$this->assertExpectedType($key, $adapter, $expectedType);

		return $adapter;

	}

	/**
	 * Return ready instances without constructing pending adapters.
	 *
	 * @return	array<string, object>
	 */
	public function all(): array {

		return $this->adapters;

	}

	/**
	 * Return whether an adapter has been registered.
	 */
	public function has(string $name): bool {

		$key = $this->normalizeName($name);

		return isset($this->adapters[$key]) or isset($this->factories[$key]);

	}

	/**
	 * Remove one adapter from the registry.
	 */
	public function remove(string $name): void {

		$key = $this->normalizeName($name);
		unset($this->adapters[$key], $this->factories[$key]);

	}

	/**
	 * Return one registered adapter or fail explicitly when missing.
	 *
	 * @param	string		$name			Capability name.
	 * @param	string|null	$expectedType	Optional class or interface the adapter must implement.
	 */
	public function require(string $name, ?string $expectedType = null): object {

		$key = $this->normalizeName($name);
		$adapter = $this->get($key, $expectedType);

		if (!$adapter) {
			throw new \RuntimeException('Pair adapter "' . $key . '" has not been registered.');
		}

		return $adapter;

	}

	/**
	 * Register or replace one adapter for a capability.
	 */
	public function set(string $name, object $adapter): void {

		$key = $this->normalizeName($name);
		unset($this->factories[$key]);
		$this->adapters[$key] = $adapter;

	}

	/**
	 * Register an optional client without loading its dependencies at bootstrap.
	 *
	 * @param callable(): object $factory Called once on first successful resolution.
	 */
	public function setFactory(string $name, callable $factory): void {

		$key = $this->normalizeName($name);
		unset($this->adapters[$key]);
		$this->factories[$key] = \Closure::fromCallable($factory);

	}

	/** Cache only a completed construction. Failed factories can be retried. */
	private function resolve(string $key): void {

		if (isset($this->resolving[$key])) {
			throw new \LogicException('Circular Pair adapter dependency for "' . $key . '".');
		}

		$factory = $this->factories[$key];
		$this->resolving[$key] = true;

		try {
			$adapter = $factory();
			if (!is_object($adapter)) {
				throw new \UnexpectedValueException('Pair adapter factory "' . $key . '" must return an object.');
			}

			// A factory may clear or replace its registration while running.
			if (($this->factories[$key] ?? null) !== $factory) {
				throw new \LogicException('Pair adapter "' . $key . '" changed during construction.');
			}

			$this->set($key, $adapter);
		} finally {
			unset($this->resolving[$key]);
		}

	}

	/**
	 * Fail when an adapter does not implement the expected contract.
	 */
	private function assertExpectedType(string $name, object $adapter, ?string $expectedType): void {

		if (!$expectedType or is_a($adapter, $expectedType)) {
			return;
		}

		throw new \InvalidArgumentException('Pair adapter "' . $name . '" must implement ' . $expectedType . '.');

	}

	/**
	 * Normalize capability names into explicit stable keys.
	 */
	private function normalizeName(string $name): string {

		$key = strtolower(trim($name));

		if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $key)) {
			throw new \InvalidArgumentException('Invalid Pair adapter name: ' . $name);
		}

		return $key;

	}

}
