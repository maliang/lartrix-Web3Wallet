<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Bip;

use InvalidArgumentException;

class Mnemonic
{
    private const PBKDF2_ITERATIONS = 2048;

    /**
     * 生成助记词
     */
    public static function generate(int $strength = 128): string
    {
        if ($strength % 32 !== 0 || $strength < 128 || $strength > 256) {
            throw new InvalidArgumentException('Strength must be 128, 160, 192, 224, or 256');
        }

        $entropy = random_bytes($strength / 8);
        return self::entropyToMnemonic($entropy);
    }

    /**
     * 熵转助记词
     */
    public static function entropyToMnemonic(string $entropy): string
    {
        $entropyBits = self::bytesToBits($entropy);
        $checksumBits = self::calculateChecksum($entropy);
        $bits = $entropyBits . $checksumBits;

        $words = [];
        for ($i = 0; $i < strlen($bits); $i += 11) {
            $index = bindec(substr($bits, $i, 11));
            $words[] = WordList::getWord($index);
        }

        return implode(' ', $words);
    }

    /**
     * 助记词转熵
     */
    public static function mnemonicToEntropy(string $mnemonic): string
    {
        $words = preg_split('/\s+/', trim($mnemonic));
        $wordCount = count($words);

        if (!in_array($wordCount, [12, 15, 18, 21, 24])) {
            throw new InvalidArgumentException('Invalid mnemonic word count: ' . $wordCount);
        }

        $bits = '';
        foreach ($words as $word) {
            $index = WordList::getIndex($word);
            $bits .= str_pad(decbin($index), 11, '0', STR_PAD_LEFT);
        }

        $checksumLength = (int)($wordCount * 11 / 33);
        $entropyBits = substr($bits, 0, -$checksumLength);
        $checksumBits = substr($bits, -$checksumLength);

        $entropy = self::bitsToBytes($entropyBits);
        $expectedChecksum = self::calculateChecksum($entropy);

        if ($checksumBits !== $expectedChecksum) {
            throw new InvalidArgumentException('Invalid mnemonic checksum');
        }

        return $entropy;
    }

    /**
     * 助记词转种子
     */
    public static function mnemonicToSeed(string $mnemonic, string $passphrase = ''): string
    {
        $salt = 'mnemonic' . $passphrase;
        return hash_pbkdf2('sha512', $mnemonic, $salt, self::PBKDF2_ITERATIONS, 64, true);
    }

    /**
     * 验证助记词
     */
    public static function isValid(string $mnemonic): bool
    {
        try {
            self::mnemonicToEntropy($mnemonic);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * 计算校验和
     */
    private static function calculateChecksum(string $entropy): string
    {
        $hash = hash('sha256', $entropy, true);
        $hashBits = self::bytesToBits($hash);
        $checksumLength = strlen($entropy) * 8 / 32;
        return substr($hashBits, 0, (int)$checksumLength);
    }

    /**
     * 字节转位
     */
    private static function bytesToBits(string $bytes): string
    {
        $bits = '';
        for ($i = 0; $i < strlen($bytes); $i++) {
            $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
        }
        return $bits;
    }

    /**
     * 位转字节
     */
    private static function bitsToBytes(string $bits): string
    {
        $bytes = '';
        for ($i = 0; $i < strlen($bits); $i += 8) {
            $bytes .= chr(bindec(substr($bits, $i, 8)));
        }
        return $bytes;
    }
}
