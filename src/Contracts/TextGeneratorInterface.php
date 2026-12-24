<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Generate a plain-text answer from one text prompt. */
interface TextGeneratorInterface {

	/** Provider-specific generation options are forwarded unchanged. */
	public function createTextResponse(string $input, array $options = []): string;

}
