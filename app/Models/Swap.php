<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Swap extends Model
{
    protected $table = 'w3_swaps';

    protected $fillable = [
        'transaction_id',
        'wallet_id',
        'chain_id',
        'dex_name',
        'router_address',
        'token_in_id',
        'token_out_id',
        'token_in_address',
        'token_out_address',
        'amount_in',
        'amount_out',
        'amount_out_min',
        'price',
        'slippage',
        'path',
    ];

    protected $casts = [
        'transaction_id' => 'integer',
        'wallet_id' => 'integer',
        'chain_id' => 'integer',
        'token_in_id' => 'integer',
        'token_out_id' => 'integer',
        'price' => 'decimal:18',
        'slippage' => 'decimal:4',
        'path' => 'array',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'wallet_id');
    }

    public function chain(): BelongsTo
    {
        return $this->belongsTo(Chain::class, 'chain_id');
    }

    public function tokenIn(): BelongsTo
    {
        return $this->belongsTo(Token::class, 'token_in_id');
    }

    public function tokenOut(): BelongsTo
    {
        return $this->belongsTo(Token::class, 'token_out_id');
    }

    public function getFormattedAmountIn(): string
    {
        if (!$this->tokenIn) {
            return $this->amount_in;
        }
        return $this->tokenIn->formatAmount($this->amount_in);
    }

    public function getFormattedAmountOut(): string
    {
        if (!$this->tokenOut) {
            return $this->amount_out;
        }
        return $this->tokenOut->formatAmount($this->amount_out);
    }
}
