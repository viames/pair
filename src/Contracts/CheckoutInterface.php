<?php

declare(strict_types=1);

namespace Pair\Contracts;

/** Create a hosted checkout using the selected provider’s line items and options. */
interface CheckoutInterface {

	/** Return the checkout URL. Payment confirmation belongs to the provider workflow. */
	public function createCheckoutSession(array $lineItems, string $successUrl, string $cancelUrl, array $options = []): string;

}
