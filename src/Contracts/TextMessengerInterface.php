<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Send one text message to a destination understood by the chosen transport. */
interface TextMessengerInterface {

	/** @return array<string, mixed> Provider response to the send request. */
	public function sendText(string $to, string $body, array $options = []): array;

}
