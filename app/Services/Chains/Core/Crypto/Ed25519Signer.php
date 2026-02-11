<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Crypto;

use Modules\Web3Wallet\Services\Chains\Contracts\SignerInterface;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\Base58;

class Ed25519Signer implements SignerInterface
{
    private string $privateKey;
    private string $publicKey;

    public function __construct(string $privateKey)
    {
        $keyBytes = $this->normalizePrivateKey($privateKey);

        if (strlen($keyBytes) === 64) {
            // 完整的 64 字节密钥（包含公钥）
            $this->privateKey = $keyBytes;
            $this->publicKey = substr($keyBytes, 32);
        } elseif (strlen($keyBytes) === 32) {
            // 32 字节种子，需要生成完整密钥对
            $keyPair = sodium_crypto_sign_seed_keypair($keyBytes);
            $this->privateKey = sodium_crypto_sign_secretkey($keyPair);
            $this->publicKey = sodium_crypto_sign_publickey($keyPair);
        } else {
            throw new \InvalidArgumentException('Invalid private key length: ' . strlen($keyBytes));
        }
    }

    /**
     * 标准化私钥格式
     */
    private function normalizePrivateKey(string $privateKey): string
    {
        // 支持 hex 格式
        if (ctype_xdigit($privateKey) && strlen($privateKey) >= 64) {
            return hex2bin($privateKey);
        }

        // 支持 Base58 格式
        if (strlen($privateKey) >= 43 && strlen($privateKey) <= 88) {
            try {
                return Base58::decode($privateKey);
            } catch (\Exception $e) {
                // 不是 Base58，继续
            }
        }

        // 支持 JSON 数组格式 [1,2,3,...]
        if (str_starts_with($privateKey, '[')) {
            $bytes = json_decode($privateKey, true);
            if (is_array($bytes)) {
                return pack('C*', ...$bytes);
            }
        }

        return $privateKey;
    }

    /**
     * 生成新的签名器
     */
    public static function generate(): self
    {
        $keyPair = sodium_crypto_sign_keypair();
        $privateKey = sodium_crypto_sign_secretkey($keyPair);
        return new self(bin2hex($privateKey));
    }

    /**
     * 从种子生成
     */
    public static function fromSeed(string $seed): self
    {
        if (strlen($seed) !== 32) {
            $seed = hash('sha256', $seed, true);
        }
        $keyPair = sodium_crypto_sign_seed_keypair($seed);
        $privateKey = sodium_crypto_sign_secretkey($keyPair);
        return new self(bin2hex($privateKey));
    }

    /**
     * 签名消息
     */
    public function sign(string $message): string
    {
        $signature = sodium_crypto_sign_detached($message, $this->privateKey);
        return bin2hex($signature);
    }

    /**
     * 签名交易（由 Solana 适配器实现）
     */
    public function signTransaction(array $transaction): string
    {
        throw new \RuntimeException('Use Solana-specific transaction signing');
    }

    /**
     * 获取地址（Base58 编码的公钥）
     */
    public function getAddress(): string
    {
        return Base58::encode($this->publicKey);
    }

    /**
     * 获取公钥（hex）
     */
    public function getPublicKey(): string
    {
        return bin2hex($this->publicKey);
    }

    /**
     * 获取公钥（Base58）
     */
    public function getPublicKeyBase58(): string
    {
        return Base58::encode($this->publicKey);
    }

    /**
     * 获取公钥（原始字节）
     */
    public function getPublicKeyBytes(): string
    {
        return $this->publicKey;
    }

    /**
     * 获取私钥（hex）
     */
    public function getPrivateKey(): string
    {
        return bin2hex($this->privateKey);
    }

    /**
     * 获取私钥（Base58）
     */
    public function getPrivateKeyBase58(): string
    {
        return Base58::encode($this->privateKey);
    }

    /**
     * 获取私钥（原始字节）
     */
    public function getPrivateKeyBytes(): string
    {
        return $this->privateKey;
    }

    /**
     * 验证签名
     */
    public function verify(string $message, string $signature): bool
    {
        $sigBytes = hex2bin($signature);
        return sodium_crypto_sign_verify_detached($sigBytes, $message, $this->publicKey);
    }
}
