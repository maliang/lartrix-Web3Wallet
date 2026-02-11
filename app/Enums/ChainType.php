<?php

namespace Modules\Web3Wallet\Enums;

enum ChainType: string
{
    case EVM = 'evm';
    case TRON = 'tron';
    case SOLANA = 'solana';

    public function label(): string
    {
        return match ($this) {
            self::EVM => 'EVM 兼容链',
            self::TRON => 'TRON',
            self::SOLANA => 'Solana',
        };
    }
}
