<?php

declare(strict_types=1);

namespace Pair\Core;

/** Accept the first write and reject later ones in the isolated cookie test. */
function setcookie(string $name, string $value, array $options): bool {

	static $writes = 0;
	return 1 === ++$writes;

}
