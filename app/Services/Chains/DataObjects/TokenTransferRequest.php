<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class TokenTransferRequest
{
    public function __construct(
        public string $privateKey,
        public string $toAddress,
        public string $contractAddress,
        public string $amount,
        public int $decimals = 18,
        public ?string $gasPrice = null,
        public ?string $gasLimit = null,
        public ?string $maxFeePerGas = null,
        public ?string $maxPriorityFeePerGas = null,
        public ?int $nonce = null,
    ) {}
}
