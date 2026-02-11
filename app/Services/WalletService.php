<?php

namespace Modules\Web3Wallet\Services;

use Illuminate\Support\Facades\Crypt;
use Modules\Web3Wallet\Models\Chain;
use Modules\Web3Wallet\Models\Wallet;
use Modules\Web3Wallet\Enums\WalletType;
use Modules\Web3Wallet\Services\Chains\ChainAdapterFactory;

class WalletService
{
    /**
     * 创建新钱包
     */
    public function create(Chain $chain, array $data = []): Wallet
    {
        $adapter = ChainAdapterFactory::make($chain);
        $walletData = $adapter->generateWallet();

        $wallet = Wallet::create([
            'user_id' => $data['user_id'] ?? null,
            'type' => $data['type'] ?? WalletType::USER,
            'name' => $data['name'] ?? null,
            'address' => $walletData->address,
            'encrypted_private_key' => $this->encryptPrivateKey($walletData->privateKey),
            'encrypted_mnemonic' => $walletData->mnemonic ? $this->encryptPrivateKey($walletData->mnemonic) : null,
            'derivation_path' => $walletData->derivationPath,
            'is_imported' => false,
            'is_active' => true,
            'metadata' => array_merge($data['metadata'] ?? [], [
                'chain_type' => $chain->type->value,
                'created_on_chain' => $chain->slug,
            ]),
        ]);

        return $wallet;
    }

    /**
     * 导入钱包（通过私钥）
     */
    public function importByPrivateKey(Chain $chain, string $privateKey, array $data = []): Wallet
    {
        $adapter = ChainAdapterFactory::make($chain);
        $walletData = $adapter->importFromPrivateKey($privateKey);

        // 检查地址是否已存在
        $existing = Wallet::where('address', $walletData->address)->first();
        if ($existing) {
            throw new \Exception('钱包地址已存在');
        }

        $wallet = Wallet::create([
            'user_id' => $data['user_id'] ?? null,
            'type' => $data['type'] ?? WalletType::USER,
            'name' => $data['name'] ?? null,
            'address' => $walletData->address,
            'encrypted_private_key' => $this->encryptPrivateKey($privateKey),
            'is_imported' => true,
            'is_active' => true,
            'metadata' => array_merge($data['metadata'] ?? [], [
                'chain_type' => $chain->type->value,
                'imported_on_chain' => $chain->slug,
            ]),
        ]);

        return $wallet;
    }

    /**
     * 导入钱包（通过助记词）
     */
    public function importByMnemonic(Chain $chain, string $mnemonic, array $data = []): Wallet
    {
        $adapter = ChainAdapterFactory::make($chain);
        $derivationPath = $data['derivation_path'] ?? null;
        $walletData = $adapter->importFromMnemonic($mnemonic, $derivationPath);

        // 检查地址是否已存在
        $existing = Wallet::where('address', $walletData->address)->first();
        if ($existing) {
            throw new \Exception('钱包地址已存在');
        }

        $wallet = Wallet::create([
            'user_id' => $data['user_id'] ?? null,
            'type' => $data['type'] ?? WalletType::USER,
            'name' => $data['name'] ?? null,
            'address' => $walletData->address,
            'encrypted_private_key' => $this->encryptPrivateKey($walletData->privateKey),
            'encrypted_mnemonic' => $this->encryptPrivateKey($mnemonic),
            'derivation_path' => $walletData->derivationPath,
            'is_imported' => true,
            'is_active' => true,
            'metadata' => array_merge($data['metadata'] ?? [], [
                'chain_type' => $chain->type->value,
                'imported_on_chain' => $chain->slug,
            ]),
        ]);

        return $wallet;
    }

    /**
     * 获取钱包私钥（解密）
     */
    public function getPrivateKey(Wallet $wallet): string
    {
        if (!$wallet->encrypted_private_key) {
            throw new \Exception('钱包没有存储私钥');
        }

        return $this->decryptPrivateKey($wallet->encrypted_private_key);
    }

    /**
     * 获取钱包助记词（解密）
     */
    public function getMnemonic(Wallet $wallet): ?string
    {
        if (!$wallet->encrypted_mnemonic) {
            return null;
        }

        return $this->decryptPrivateKey($wallet->encrypted_mnemonic);
    }

    /**
     * 验证地址格式
     */
    public function isValidAddress(Chain $chain, string $address): bool
    {
        $adapter = ChainAdapterFactory::make($chain);
        return $adapter->isValidAddress($address);
    }

    /**
     * 加密私钥
     */
    protected function encryptPrivateKey(string $privateKey): string
    {
        $encryptionKey = config('web3wallet.encryption_key');

        if (empty($encryptionKey)) {
            return Crypt::encryptString($privateKey);
        }

        $iv = random_bytes(16);
        $encrypted = openssl_encrypt(
            $privateKey,
            'AES-256-CBC',
            hash('sha256', $encryptionKey, true),
            OPENSSL_RAW_DATA,
            $iv
        );

        return base64_encode($iv . $encrypted);
    }

    /**
     * 解密私钥
     */
    protected function decryptPrivateKey(string $encryptedPrivateKey): string
    {
        $encryptionKey = config('web3wallet.encryption_key');

        if (empty($encryptionKey)) {
            return Crypt::decryptString($encryptedPrivateKey);
        }

        $data = base64_decode($encryptedPrivateKey);
        $iv = substr($data, 0, 16);
        $encrypted = substr($data, 16);

        $decrypted = openssl_decrypt(
            $encrypted,
            'AES-256-CBC',
            hash('sha256', $encryptionKey, true),
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($decrypted === false) {
            throw new \Exception('私钥解密失败');
        }

        return $decrypted;
    }

    /**
     * 获取用户的所有钱包
     */
    public function getWalletsForUser(int $userId): \Illuminate\Database\Eloquent\Collection
    {
        return Wallet::forUser($userId)->active()->get();
    }

    /**
     * 获取平台钱包
     */
    public function getPlatformWallets(): \Illuminate\Database\Eloquent\Collection
    {
        return Wallet::platform()->active()->get();
    }

    /**
     * 停用钱包
     */
    public function deactivate(Wallet $wallet): Wallet
    {
        $wallet->update(['is_active' => false]);
        return $wallet;
    }

    /**
     * 启用钱包
     */
    public function activate(Wallet $wallet): Wallet
    {
        $wallet->update(['is_active' => true]);
        return $wallet;
    }

    /**
     * 删除钱包（软删除）
     */
    public function delete(Wallet $wallet): bool
    {
        return $wallet->delete();
    }
}
