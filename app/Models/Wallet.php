<?php

namespace Modules\Web3Wallet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Web3Wallet\Enums\WalletType;

class Wallet extends Model
{
    use SoftDeletes;

    protected $table = 'w3_wallets';

    protected $fillable = [
        'user_id',
        'type',
        'name',
        'address',
        'encrypted_private_key',
        'encrypted_mnemonic',
        'derivation_path',
        'is_imported',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'type' => WalletType::class,
        'user_id' => 'integer',
        'is_imported' => 'boolean',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    protected $hidden = [
        'encrypted_private_key',
        'encrypted_mnemonic',
    ];

    /**
     * 获取关联的用户
     */
    public function user(): ?BelongsTo
    {
        $userModel = config('web3wallet.user_model');

        if (!$userModel || !class_exists($userModel)) {
            return null;
        }

        $foreignKey = config('web3wallet.user_foreign_key', 'user_id');

        return $this->belongsTo($userModel, $foreignKey);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(WalletBalance::class, 'wallet_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'wallet_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class, 'wallet_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePlatform($query)
    {
        return $query->where('type', WalletType::PLATFORM);
    }

    public function scopeUser($query)
    {
        return $query->where('type', WalletType::USER);
    }

    public function scopeForUser($query, int $userId)
    {
        $foreignKey = config('web3wallet.user_foreign_key', 'user_id');
        return $query->where($foreignKey, $userId);
    }

    public function getBalanceOnChain(int $chainId, ?int $tokenId = null): ?WalletBalance
    {
        return $this->balances()
            ->where('chain_id', $chainId)
            ->where('token_id', $tokenId)
            ->first();
    }

    public function getDisplayName(): string
    {
        if ($this->name) {
            return $this->name;
        }
        return substr($this->address, 0, 6) . '...' . substr($this->address, -4);
    }

    /**
     * 获取用户ID（兼容不同外键名）
     */
    public function getUserId(): ?int
    {
        $foreignKey = config('web3wallet.user_foreign_key', 'user_id');
        return $this->{$foreignKey};
    }

    /**
     * 设置用户ID（兼容不同外键名）
     */
    public function setUserId(?int $userId): self
    {
        $foreignKey = config('web3wallet.user_foreign_key', 'user_id');
        $this->{$foreignKey} = $userId;
        return $this;
    }
}
