<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

enum TransactionStatusEnum: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case FAILED = 'failed';
}

readonly class TransactionStatus
{
    public function __construct(
        public TransactionStatusEnum $status,
        public int $confirmations = 0,
        public ?int $blockNumber = null,
        public ?string $fee = null,
        public ?string $error = null,
        public array $extra = [],
    ) {}

    public function isPending(): bool
    {
        return $this->status === TransactionStatusEnum::PENDING;
    }

    public function isConfirmed(): bool
    {
        return $this->status === TransactionStatusEnum::CONFIRMED;
    }

    public function isFailed(): bool
    {
        return $this->status === TransactionStatusEnum::FAILED;
    }
}
