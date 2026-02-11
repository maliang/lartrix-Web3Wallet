<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class FeeEstimate
{
    public function __construct(
        public string $fee,
        public string $feeFormatted,
        public ?string $gasPrice = null,
        public ?string $gasLimit = null,
        public ?string $maxFeePerGas = null,
        public ?string $maxPriorityFeePerGas = null,
        public array $extra = [],
    ) {}
}
