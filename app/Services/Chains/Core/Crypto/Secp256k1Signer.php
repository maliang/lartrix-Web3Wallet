<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Crypto;

use Elliptic\EC;
use Modules\Web3Wallet\Services\Chains\Contracts\SignerInterface;

class Secp256k1Signer implements SignerInterface
{
    private EC $ec;
    private \Elliptic\EC\KeyPair $keyPair;
    private string $privateKey;

    public function __construct(string $privateKey)
    {
        $this->ec = new EC('secp256k1');
        $this->privateKey = ltrim($privateKey, '0x');
        $this->keyPair = $this->ec->keyFromPrivate($this->privateKey, 'hex');
    }

    /**
     * 生成新的签名器
     */
    public static function generate(): self
    {
        $ec = new EC('secp256k1');
        $keyPair = $ec->genKeyPair();
        return new self($keyPair->getPrivate('hex'));
    }

    /**
     * 签名消息
     */
    public function sign(string $message): string
    {
        $hash = Keccak::hash256($message);
        return $this->signHash($hash);
    }

    /**
     * 签名哈希
     */
    public function signHash(string $hash): string
    {
        $signature = $this->keyPair->sign($hash, ['canonical' => true]);

        $r = str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT);
        $s = str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT);
        $v = dechex($signature->recoveryParam + 27);

        return '0x' . $r . $s . $v;
    }

    /**
     * 签名交易（由具体链适配器实现）
     */
    public function signTransaction(array $transaction): string
    {
        throw new \RuntimeException('Use chain-specific transaction signing');
    }

    /**
     * 获取地址
     */
    public function getAddress(): string
    {
        $publicKey = $this->getPublicKey();
        // 移除 04 前缀（非压缩公钥标识）
        $publicKeyWithoutPrefix = substr($publicKey, 2);
        $hash = Keccak::hash256(hex2bin($publicKeyWithoutPrefix));
        return '0x' . substr($hash, -40);
    }

    /**
     * 获取公钥
     */
    public function getPublicKey(): string
    {
        return $this->keyPair->getPublic(false, 'hex');
    }

    /**
     * 获取压缩公钥
     */
    public function getPublicKeyCompressed(): string
    {
        return $this->keyPair->getPublic(true, 'hex');
    }

    /**
     * 获取私钥
     */
    public function getPrivateKey(): string
    {
        return '0x' . $this->privateKey;
    }

    /**
     * 获取私钥（无前缀）
     */
    public function getPrivateKeyRaw(): string
    {
        return $this->privateKey;
    }

    /**
     * 获取恢复参数
     */
    public function getRecoveryParam(string $hash, string $signature): int
    {
        $r = substr($signature, 2, 64);
        $s = substr($signature, 66, 64);

        for ($v = 0; $v < 4; $v++) {
            try {
                $recovered = $this->ec->recoverPubKey($hash, [
                    'r' => $r,
                    's' => $s,
                ], $v);

                if ($recovered->encode('hex') === $this->getPublicKey()) {
                    return $v;
                }
            } catch (\Exception $e) {
                continue;
            }
        }

        throw new \RuntimeException('Could not determine recovery parameter');
    }

    /**
     * 验证签名
     */
    public function verify(string $message, string $signature): bool
    {
        $hash = Keccak::hash256($message);
        $r = substr($signature, 2, 64);
        $s = substr($signature, 66, 64);

        return $this->keyPair->verify($hash, ['r' => $r, 's' => $s]);
    }
}
