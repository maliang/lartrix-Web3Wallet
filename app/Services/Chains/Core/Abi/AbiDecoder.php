<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Abi;

use InvalidArgumentException;

class AbiDecoder
{
    /**
     * 解码参数
     */
    public static function decodeParameters(array $types, string $data): array
    {
        $data = ltrim($data, '0x');
        
        if (empty($data)) {
            return [];
        }

        $offset = 0;
        $results = [];

        foreach ($types as $type) {
            $results[] = self::decodeValue($type, $data, $offset);
        }

        return $results;
    }

    /**
     * 解码函数返回值
     */
    public static function decodeFunctionResult(array $outputTypes, string $data): array
    {
        return self::decodeParameters($outputTypes, $data);
    }

    /**
     * 解码单个值
     */
    public static function decodeValue(string $type, string $data, int &$offset): mixed
    {
        // uint<M>
        if (preg_match('/^uint(\d*)$/', $type)) {
            return self::decodeUint($data, $offset);
        }

        // int<M>
        if (preg_match('/^int(\d*)$/', $type, $matches)) {
            $bits = $matches[1] ? (int)$matches[1] : 256;
            return self::decodeInt($data, $offset, $bits);
        }

        // address
        if ($type === 'address') {
            return self::decodeAddress($data, $offset);
        }

        // bool
        if ($type === 'bool') {
            return self::decodeBool($data, $offset);
        }

        // bytes<M>
        if (preg_match('/^bytes(\d+)$/', $type, $matches)) {
            return self::decodeFixedBytes($data, $offset, (int)$matches[1]);
        }

        // bytes
        if ($type === 'bytes') {
            return self::decodeDynamicBytes($data, $offset);
        }

        // string
        if ($type === 'string') {
            return self::decodeString($data, $offset);
        }

        // <type>[]
        if (str_ends_with($type, '[]')) {
            $baseType = substr($type, 0, -2);
            return self::decodeDynamicArray($baseType, $data, $offset);
        }

        throw new InvalidArgumentException("Unsupported type: {$type}");
    }

    private static function decodeUint(string $data, int &$offset): string
    {
        $hex = substr($data, $offset, 64);
        $offset += 64;
        
        if ($hex === '' || $hex === str_repeat('0', 64)) {
            return '0';
        }
        
        return gmp_strval(gmp_init(ltrim($hex, '0') ?: '0', 16), 10);
    }

    private static function decodeInt(string $data, int &$offset, int $bits): string
    {
        $hex = substr($data, $offset, 64);
        $offset += 64;
        
        $num = gmp_init($hex, 16);

        // 检查符号位
        $signBit = gmp_testbit($num, $bits - 1);
        if ($signBit) {
            $max = gmp_pow(2, $bits);
            $num = gmp_sub($num, $max);
        }

        return gmp_strval($num, 10);
    }

    private static function decodeAddress(string $data, int &$offset): string
    {
        $hex = substr($data, $offset + 24, 40);
        $offset += 64;
        return '0x' . $hex;
    }

    private static function decodeBool(string $data, int &$offset): bool
    {
        $value = self::decodeUint($data, $offset);
        return $value !== '0';
    }

    private static function decodeFixedBytes(string $data, int &$offset, int $length): string
    {
        $hex = substr($data, $offset, $length * 2);
        $offset += 64;
        return '0x' . $hex;
    }

    private static function decodeDynamicBytes(string $data, int &$offset): string
    {
        $dataOffset = (int)hexdec(substr($data, $offset, 64)) * 2;
        $offset += 64;

        $length = (int)hexdec(substr($data, $dataOffset, 64));
        $hex = substr($data, $dataOffset + 64, $length * 2);

        return '0x' . $hex;
    }

    private static function decodeString(string $data, int &$offset): string
    {
        $dataOffset = (int)hexdec(substr($data, $offset, 64)) * 2;
        $offset += 64;

        $length = (int)hexdec(substr($data, $dataOffset, 64));
        $hex = substr($data, $dataOffset + 64, $length * 2);

        return hex2bin($hex);
    }

    private static function decodeDynamicArray(string $baseType, string $data, int &$offset): array
    {
        $dataOffset = (int)hexdec(substr($data, $offset, 64)) * 2;
        $offset += 64;

        $length = (int)hexdec(substr($data, $dataOffset, 64));
        $arrayOffset = $dataOffset + 64;

        $results = [];
        for ($i = 0; $i < $length; $i++) {
            $results[] = self::decodeValue($baseType, $data, $arrayOffset);
        }

        return $results;
    }
}
