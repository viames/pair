<?php

declare(strict_types=1);

namespace Pair\Core;

/** Emulate a web request only in the router test subprocess. */
function php_sapi_name(): string {
	return 'cli-server';
}

namespace Pair\Helpers;

/** Use the same SAPI for the request inspector. */
function php_sapi_name(): string {
	return \Pair\Core\php_sapi_name();
}
