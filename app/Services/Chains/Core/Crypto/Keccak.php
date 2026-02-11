<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Crypto;

use kornrunner\Keccak as KeccakLib;

class Keccak
{
    /**
     * Keccak 哈希
     */
    public static function hash(string $data, int $bits = 256): string
    {
        return KeccakLib::hash($data, $bits);
    }

    /**
     * Keccak256 哈希
     */
    public static function hash256(string $data): string
    {
        return self::hash($data, 256);
    }

    /**
     * Keccak256 哈希（返回二进制）
     */
    public static function hash256Bin(string $data): string
    {
        return hex2bin(self::hash256($data));
    }
}
