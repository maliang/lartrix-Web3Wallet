<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class TransferRequest
{
    public function __construct(
        public string $privateKey,
        public string $toAddress,
        public string $amount,
        public ?string $memo = null,
        public ?string $gasPrice = null,
        public ?string $gasLimit = null,
        public ?string $maxFeePerGas = null,
        public ?string $maxPriorityFeePerGas = null,
        public ?int $nonce = null,
    ) {}
}
