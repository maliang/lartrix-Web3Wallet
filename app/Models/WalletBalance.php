<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletBalance extends Model
{
    protected $table = 'w3_wallet_balances';

    protected $fillable = [
        'wallet_id',
        'chain_id',
        'token_id',
        'balance',
        'balance_usd',
        'synced_at',
    ];

    protected $casts = [
        'wallet_id' => 'integer',
        'chain_id' => 'integer',
        'token_id' => 'integer',
        'balance_usd' => 'decimal:10',
        'synced_at' => 'datetime',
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

    public function getFormattedBalance(): string
    {
        $decimals = $this->token ? $this->token->decimals : $this->chain->decimals;
        $value = bcdiv($this->balance, bcpow('10', (string)$decimals, 0), $decimals);
        return rtrim(rtrim($value, '0'), '.');
    }

    public function getSymbol(): string
    {
        return $this->token ? $this->token->symbol : $this->chain->symbol;
    }
}
