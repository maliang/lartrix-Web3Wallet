<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class SwapRequest
{
    public function __construct(
        public string $privateKey,
        public string $tokenIn,
        public string $tokenOut,
        public string $amountIn,
        public string $amountOutMin,
        public ?int $slippageBps = null,
        public ?int $deadline = null,
        public ?string $recipient = null,
        public array $options = [],
    ) {}
}
