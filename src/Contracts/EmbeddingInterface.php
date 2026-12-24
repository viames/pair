<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Create a single embedding independently of the text generation provider. */
interface EmbeddingInterface {

	/** @return array<int, float|int> Coordinates in the selected model's vector space. */
	public function embedText(string $input, array $options = []): array;

}
