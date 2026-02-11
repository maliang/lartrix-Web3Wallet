<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Web3Wallet\Enums\ChainType;

class Chain extends Model
{
    protected $table = 'w3_chains';

    protected $fillable = [
        'slug',
        'name',
        'type',
        'chain_id',
        'symbol',
        'decimals',
        'rpc_url',
        'rpc_url_backup',
        'explorer_url',
        'explorer_api_url',
        'explorer_api_key',
        'icon',
        'is_testnet',
        'is_active',
        'sort',
    ];

    protected $casts = [
        'type' => ChainType::class,
        'chain_id' => 'integer',
        'decimals' => 'integer',
        'is_testnet' => 'boolean',
        'is_active' => 'boolean',
        'sort' => 'integer',
    ];

    public function tokens(): HasMany
    {
        return $this->hasMany(Token::class, 'chain_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'chain_id');
    }

    public function walletBalances(): HasMany
    {
        return $this->hasMany(WalletBalance::class, 'chain_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeMainnet($query)
    {
        return $query->where('is_testnet', false);
    }

    public function getExplorerTxUrl(string $txHash): string
    {
        if (!$this->explorer_url) {
            return '';
        }
        return rtrim($this->explorer_url, '/') . '/tx/' . $txHash;
    }

    public function getExplorerAddressUrl(string $address): string
    {
        if (!$this->explorer_url) {
            return '';
        }
        return rtrim($this->explorer_url, '/') . '/address/' . $address;
    }
}
