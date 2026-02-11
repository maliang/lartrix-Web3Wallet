<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class TransactionData
{
    public function __construct(
        public string $hash,
        public string $from,
        public string $to,
        public string $value,
        public ?int $blockNumber = null,
        public ?int $timestamp = null,
        public ?string $gasUsed = null,
        public ?string $gasPrice = null,
        public ?string $input = null,
        public ?int $nonce = null,
        public array $raw = [],
    ) {}
}
