<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class AddLiquidityRequest
{
    public function __construct(
        public string $privateKey,
        public string $tokenA,
        public string $tokenB,
        public string $amountA,
        public string $amountB,
        public string $amountAMin,
        public string $amountBMin,
        public ?int $deadline = null,
        public ?string $recipient = null,
        public array $options = [],
    ) {}
}
