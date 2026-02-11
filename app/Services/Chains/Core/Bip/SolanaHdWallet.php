<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Bip;

use Modules\Web3Wallet\Services\Chains\Core\Crypto\Ed25519Signer;

class SolanaHdWallet
{
    private string $seed;

    public const PATH_DEFAULT = "m/44'/501'/0'/0'";

    public function __construct(string $seed)
    {
        $this->seed = $seed;
    }

    /**
     * 从助记词创建
     */
    public static function fromMnemonic(string $mnemonic, string $passphrase = ''): self
    {
        $seed = Mnemonic::mnemonicToSeed($mnemonic, $passphrase);
        return new self(bin2hex($seed));
    }

    /**
     * 派生 Ed25519 签名器
     */
    public function derive(string $path): Ed25519Signer
    {
        $segments = explode('/', $path);
        $key = hex2bin($this->seed);

        foreach ($segments as $segment) {
            if ($segment === 'm' || $segment === '') {
                continue;
            }

            $hardened = str_ends_with($segment, "'");
            $index = (int)rtrim($segment, "'");

            if ($hardened) {
                $index += 0x80000000;
            }

            $key = $this->deriveEd25519($key, $index);
        }

        // 取前 32 字节作为私钥种子
        $privateKeySeed = substr($key, 0, 32);

        // 生成 Ed25519 密钥对
        $keyPair = sodium_crypto_sign_seed_keypair($privateKeySeed);
        $privateKey = sodium_crypto_sign_secretkey($keyPair);

        return new Ed25519Signer(bin2hex($privateKey));
    }

    /**
     * Ed25519 派生
     */
    private function deriveEd25519(string $parentKey, int $index): string
    {
        $indexBytes = pack('N', $index);
        $data = "\x00" . substr($parentKey, 0, 32) . $indexBytes;
        return hash_hmac('sha512', $data, 'ed25519 seed', true);
    }
}
