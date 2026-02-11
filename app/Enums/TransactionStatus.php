<?php

namespace Modules\Web3Wallet\Enums;

enum TransactionStatus: string
{
    case PENDING = 'pending';
    case SUBMITTED = 'submitted';
    case CONFIRMING = 'confirming';
    case CONFIRMED = 'confirmed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => '待处理',
            self::SUBMITTED => '已提交',
            self::CONFIRMING => '确认中',
            self::CONFIRMED => '已确认',
            self::FAILED => '失败',
            self::CANCELLED => '已取消',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::SUBMITTED => 'info',
            self::CONFIRMING => 'info',
            self::CONFIRMED => 'success',
            self::FAILED => 'error',
            self::CANCELLED => 'default',
        };
    }
}
