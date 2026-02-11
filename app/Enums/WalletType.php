<?php

namespace Modules\Web3Wallet\Enums;

enum WalletType: string
{
    case PLATFORM = 'platform';
    case USER = 'user';
    case HOT = 'hot';
    case COLD = 'cold';

    public function label(): string
    {
        return match ($this) {
            self::PLATFORM => '平台钱包',
            self::USER => '用户钱包',
            self::HOT => '热钱包',
            self::COLD => '冷钱包',
        };
    }
}
