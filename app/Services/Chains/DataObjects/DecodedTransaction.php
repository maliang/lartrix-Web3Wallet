<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class DecodedTransaction
{
    public function __construct(
        public string $hash,
        public ?DecodedInput $input,
        public array $events,
        public TransactionData $transaction,
    ) {}
}
