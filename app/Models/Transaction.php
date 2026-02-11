<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Web3Wallet\Enums\TransactionStatus;
use Modules\Web3Wallet\Enums\TransactionType;

class Transaction extends Model
{
    protected $table = 'w3_transactions';

    protected $fillable = [
        'wallet_id',
        'chain_id',
        'token_id',
        'type',
        'status',
        'tx_hash',
        'from_address',
        'to_address',
        'amount',
        'amount_usd',
        'gas_price',
        'gas_limit',
        'gas_used',
        'fee',
        'fee_usd',
        'nonce',
        'block_number',
        'confirmations',
        'input_data',
        'metadata',
        'error_message',
        'submitted_at',
        'confirmed_at',
    ];

    protected $casts = [
        'type' => TransactionType::class,
        'status' => TransactionStatus::class,
        'wallet_id' => 'integer',
        'chain_id' => 'integer',
        'token_id' => 'integer',
        'gas_limit' => 'integer',
        'gas_used' => 'integer',
        'nonce' => 'integer',
        'block_number' => 'integer',
        'confirmations' => 'integer',
        'amount_usd' => 'decimal:10',
        'fee_usd' => 'decimal:10',
        'metadata' => 'array',
        'submitted_at' => 'datetime',
        'confirmed_at' => 'datetime',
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

    public function swap(): HasOne
    {
        return $this->hasOne(Swap::class, 'transaction_id');
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', [
            TransactionStatus::PENDING,
            TransactionStatus::SUBMITTED,
            TransactionStatus::CONFIRMING,
        ]);
    }

    public function scopeConfirmed($query)
    {
        return $query->where('status', TransactionStatus::CONFIRMED);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', TransactionStatus::FAILED);
    }

    public function scopeForWallet($query, int $walletId)
    {
        return $query->where('wallet_id', $walletId);
    }

    public function scopeOnChain($query, int $chainId)
    {
        return $query->where('chain_id', $chainId);
    }

    public function isPending(): bool
    {
        return in_array($this->status, [
            TransactionStatus::PENDING,
            TransactionStatus::SUBMITTED,
            TransactionStatus::CONFIRMING,
        ]);
    }

    public function isConfirmed(): bool
    {
        return $this->status === TransactionStatus::CONFIRMED;
    }

    public function isFailed(): bool
    {
        return $this->status === TransactionStatus::FAILED;
    }

    public function getFormattedAmount(): string
    {
        $decimals = $this->token ? $this->token->decimals : $this->chain->decimals;
        $value = bcdiv($this->amount, bcpow('10', (string)$decimals, 0), $decimals);
        return rtrim(rtrim($value, '0'), '.');
    }

    public function getSymbol(): string
    {
        return $this->token ? $this->token->symbol : $this->chain->symbol;
    }

    public function getExplorerUrl(): string
    {
        if (!$this->tx_hash || !$this->chain) {
            return '';
        }
        return $this->chain->getExplorerTxUrl($this->tx_hash);
    }
}
