<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends Model
{
    protected $table = 'w3_approvals';

    protected $fillable = [
        'wallet_id',
        'chain_id',
        'token_id',
        'spender_address',
        'spender_name',
        'allowance',
        'is_unlimited',
        'tx_hash',
    ];

    protected $casts = [
        'wallet_id' => 'integer',
        'chain_id' => 'integer',
        'token_id' => 'integer',
        'is_unlimited' => 'boolean',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id');
    }

    public function chain(): BelongsTo
    {
        return $this->belongsTo(Chain::class, 'chain_id');
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(Token::class, 'token_id');
    }

    public function scopeForWallet($query, int $walletId)
    {
        return $query->where('wallet_id', $walletId);
    }

    public function scopeOnChain($query, int $chainId)
    {
        return $query->where('chain_id', $chainId);
    }

    public function scopeUnlimited($query)
    {
        return $query->where('is_unlimited', true);
    }

    public function getFormattedAllowance(): string
    {
        if ($this->is_unlimited) {
            return '无限';
        }
        if (!$this->token) {
            return $this->allowance;
        }
        return $this->token->formatAmount($this->allowance);
    }
}
