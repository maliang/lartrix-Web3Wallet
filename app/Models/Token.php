<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Token extends Model
{
    protected $table = 'w3_tokens';

    protected $fillable = [
        'chain_id',
        'contract_address',
        'symbol',
        'name',
        'decimals',
        'icon',
        'price_usd',
        'is_native',
        'is_active',
        'sort',
    ];

    protected $casts = [
        'chain_id' => 'integer',
        'decimals' => 'integer',
        'price_usd' => 'decimal:10',
        'is_native' => 'boolean',
        'is_active' => 'boolean',
        'sort' => 'integer',
    ];

    public function chain(): BelongsTo
    {
        return $this->belongsTo(Chain::class, 'chain_id');
    }

    public function walletBalances(): HasMany
    {
        return $this->hasMany(WalletBalance::class, 'token_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'token_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeNative($query)
    {
        return $query->where('is_native', true);
    }

    public function scopeOnChain($query, int $chainId)
    {
        return $query->where('chain_id', $chainId);
    }

    public function formatAmount(string $amount): string
    {
        $value = bcdiv($amount, bcpow('10', (string)$this->decimals, 0), $this->decimals);
        return rtrim(rtrim($value, '0'), '.');
    }

    public function toMinUnit(string $amount): string
    {
        return bcmul($amount, bcpow('10', (string)$this->decimals, 0), 0);
    }
}
