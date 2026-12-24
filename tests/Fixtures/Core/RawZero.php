<?php

declare(strict_types=1);

namespace Pair\Api;

/** Supply a single JSON zero only in the isolated request subprocess. */
function file_get_contents(string $path): string|false {
	return 'php://input' === $path ? '0' : \file_get_contents($path);
}
