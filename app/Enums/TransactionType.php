<?php

namespace Modules\Web3Wallet\Enums;

enum TransactionType: string
{
    case TRANSFER = 'transfer';
    case TOKEN_TRANSFER = 'token_transfer';
    case SWAP = 'swap';
    case CONTRACT_CALL = 'contract_call';
    case APPROVE = 'approve';

    public function label(): string
    {
        return match ($this) {
            self::TRANSFER => '原生币转账',
            self::TOKEN_TRANSFER => '代币转账',
            self::SWAP => 'DEX 兑换',
            self::CONTRACT_CALL => '合约调用',
            self::APPROVE => '授权',
        };
    }
}
