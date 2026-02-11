<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Bip;

use Elliptic\EC;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;

class HdWallet
{
    private const HARDENED_OFFSET = 0x80000000;

    private string $privateKey;
    private string $chainCode;
    private EC $ec;

    // 常用派生路径
    public const PATH_ETH = "m/44'/60'/0'/0/0";
    public const PATH_BSC = "m/44'/60'/0'/0/0";
    public const PATH_TRON = "m/44'/195'/0'/0/0";
    public const PATH_SOLANA = "m/44'/501'/0'/0'";

    public function __construct(string $privateKey, string $chainCode)
    {
        $this->privateKey = $privateKey;
        $this->chainCode = $chainCode;
        $this->ec = new EC('secp256k1');
    }

    /**
     * 从种子创建
     */
    public static function fromSeed(string $seed): self
    {
        $hmac = hash_hmac('sha512', $seed, 'Bitcoin seed', true);
        $privateKey = substr($hmac, 0, 32);
        $chainCode = substr($hmac, 32, 32);

        return new self(bin2hex($privateKey), bin2hex($chainCode));
    }

    /**
     * 从助记词创建
     */
    public static function fromMnemonic(string $mnemonic, string $passphrase = ''): self
    {
        $seed = Mnemonic::mnemonicToSeed($mnemonic, $passphrase);
        return self::fromSeed($seed);
    }

    /**
     * 派生子钱包
     */
    public function derive(string $path): self
    {
        $segments = explode('/', $path);
        $wallet = $this;

        foreach ($segments as $segment) {
            if ($segment === 'm' || $segment === '') {
                continue;
            }

            $hardened = str_ends_with($segment, "'");
            $index = (int)rtrim($segment, "'");

            if ($hardened) {
                $index += self::HARDENED_OFFSET;
            }

            $wallet = $wallet->deriveChild($index);
        }

        return $wallet;
    }

    /**
     * 派生子密钥
     */
    public function deriveChild(int $index): self
    {
        $isHardened = $index >= self::HARDENED_OFFSET;

        if ($isHardened) {
            $data = "\x00" . hex2bin($this->privateKey) . pack('N', $index);
        } else {
            $keyPair = $this->ec->keyFromPrivate($this->privateKey, 'hex');
            $publicKey = hex2bin($keyPair->getPublic(true, 'hex'));
            $data = $publicKey . pack('N', $index);
        }

        $hmac = hash_hmac('sha512', $data, hex2bin($this->chainCode), true);
        $il = substr($hmac, 0, 32);
        $ir = substr($hmac, 32, 32);

        $ilNum = gmp_init(bin2hex($il), 16);
        $privateKeyNum = gmp_init($this->privateKey, 16);
        $n = gmp_init('FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16);

        $childKey = gmp_mod(gmp_add($ilNum, $privateKeyNum), $n);
        $childKeyHex = str_pad(gmp_strval($childKey, 16), 64, '0', STR_PAD_LEFT);

        return new self($childKeyHex, bin2hex($ir));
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
     * 获取公钥
     */
    public function getPublicKey(): string
    {
        $keyPair = $this->ec->keyFromPrivate($this->privateKey, 'hex');
        return $keyPair->getPublic(false, 'hex');
    }

    /**
     * 获取压缩公钥
     */
    public function getPublicKeyCompressed(): string
    {
        $keyPair = $this->ec->keyFromPrivate($this->privateKey, 'hex');
        return $keyPair->getPublic(true, 'hex');
    }

    /**
     * 获取 EVM 地址
     */
    public function getAddress(): string
    {
        $publicKey = $this->getPublicKey();
        $publicKeyWithoutPrefix = substr($publicKey, 2);
        $hash = Keccak::hash256(hex2bin($publicKeyWithoutPrefix));
        return '0x' . substr($hash, -40);
    }

    /**
     * 获取签名器
     */
    public function getSigner(): Secp256k1Signer
    {
        return new Secp256k1Signer($this->privateKey);
    }
}
