<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Encoding;

use InvalidArgumentException;

class Base58
{
    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    private const BASE = 58;

    /**
     * Base58 编码
     */
    public static function encode(string $data): string
    {
        if ($data === '') {
            return '';
        }

        $bytes = array_values(unpack('C*', $data));
        $leadingZeros = 0;

        foreach ($bytes as $byte) {
            if ($byte === 0) {
                $leadingZeros++;
            } else {
                break;
            }
        }

        $num = gmp_init(bin2hex($data), 16);
        $encoded = '';

        while (gmp_cmp($num, 0) > 0) {
            [$num, $remainder] = gmp_div_qr($num, self::BASE);
            $encoded = self::ALPHABET[gmp_intval($remainder)] . $encoded;
        }

        return str_repeat('1', $leadingZeros) . $encoded;
    }

    /**
     * Base58 解码
     */
    public static function decode(string $data): string
    {
        if ($data === '') {
            return '';
        }

        $leadingOnes = 0;
        for ($i = 0; $i < strlen($data); $i++) {
            if ($data[$i] === '1') {
                $leadingOnes++;
            } else {
                break;
            }
        }

        $num = gmp_init(0);
        for ($i = 0; $i < strlen($data); $i++) {
            $pos = strpos(self::ALPHABET, $data[$i]);
            if ($pos === false) {
                throw new InvalidArgumentException("Invalid Base58 character: {$data[$i]}");
            }
            $num = gmp_add(gmp_mul($num, self::BASE), $pos);
        }

        $hex = gmp_strval($num, 16);
        if (strlen($hex) % 2 !== 0) {
            $hex = '0' . $hex;
        }

        $decoded = $hex === '0' ? '' : hex2bin($hex);

        return str_repeat("\x00", $leadingOnes) . $decoded;
    }

    /**
     * Base58Check 编码（带校验和）
     */
    public static function encodeCheck(string $data): string
    {
        $checksum = substr(hash('sha256', hash('sha256', $data, true), true), 0, 4);
        return self::encode($data . $checksum);
    }

    /**
     * Base58Check 解码（带校验和验证）
     */
    public static function decodeCheck(string $data): string
    {
        $decoded = self::decode($data);
        
        if (strlen($decoded) < 4) {
            throw new InvalidArgumentException('Invalid Base58Check data: too short');
        }
        
        $payload = substr($decoded, 0, -4);
        $checksum = substr($decoded, -4);

        $expectedChecksum = substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4);

        if ($checksum !== $expectedChecksum) {
            throw new InvalidArgumentException('Invalid Base58Check checksum');
        }

        return $payload;
    }
}
