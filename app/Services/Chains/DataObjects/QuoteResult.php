<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class QuoteResult
{
    public function __construct(
        public string $amountIn,
        public string $amountOut,
        public string $price,
        public string $priceImpact,
        public array $route,
        public ?string $fee = null,
        public array $extra = [],
    ) {}
}
