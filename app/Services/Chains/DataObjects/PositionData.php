<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class PositionData
{
    public function __construct(
        public string $id,
        public string $tokenA,
        public string $tokenB,
        public string $liquidity,
        public string $amountA,
        public string $amountB,
        public ?int $tickLower = null,
        public ?int $tickUpper = null,
        public ?string $fee = null,
        public array $extra = [],
    ) {}
}
