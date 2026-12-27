<?php

declare(strict_types=1);

namespace Pair\Core;

use Psr\Log\LoggerInterface;

// Keep class discovery safe in applications that do not install psr/log.
if (interface_exists(LoggerInterface::class)) {

	/** @internal The normal Pair singleton with an optional PSR-3 type declaration. */
	final class PsrLogger extends Logger implements LoggerInterface {}

}
