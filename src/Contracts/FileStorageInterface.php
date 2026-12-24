<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Store a local file under a destination key without taking ownership of the source. */
interface FileStorageInterface {

	/** Throw on failure so the caller can decide whether to retry. */
	public function put(string $filePath, string $destination): void;

}
