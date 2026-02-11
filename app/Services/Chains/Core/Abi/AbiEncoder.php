<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Abi;

use InvalidArgumentException;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;

class AbiEncoder
{
    /**
     * 编码函数调用
     */
    public static function encodeFunctionCall(string $name, array $types, array $values): string
    {
        $selector = self::getFunctionSelector($name, $types);
        $params = self::encodeParameters($types, $values);
        return $selector . $params;
    }

    /**
     * 获取函数选择器（4字节）
     */
    public static function getFunctionSelector(string $name, array $types): string
    {
        $signature = $name . '(' . implode(',', $types) . ')';
        return substr(Keccak::hash256($signature), 0, 8);
    }

    /**
     * 编码参数
     */
    public static function encodeParameters(array $types, array $values): string
    {
        if (count($types) !== count($values)) {
            throw new InvalidArgumentException('Types and values count mismatch');
        }

        if (empty($types)) {
            return '';
        }

        $heads = [];
        $tails = [];
        $headSize = count($types) * 32;

        foreach ($types as $i => $type) {
            if (self::isDynamic($type)) {
                $heads[] = null;
                $tails[] = self::encodeValue($type, $values[$i]);
            } else {
                $heads[] = self::encodeValue($type, $values[$i]);
                $tails[] = '';
            }
        }

        $tailOffset = $headSize;
        $encoded = '';

        foreach ($heads as $i => $head) {
            if ($head === null) {
                $encoded .= str_pad(dechex($tailOffset), 64, '0', STR_PAD_LEFT);
                $tailOffset += strlen($tails[$i]) / 2;
            } else {
                $encoded .= $head;
            }
        }

        foreach ($tails as $tail) {
            $encoded .= $tail;
        }

        return $encoded;
    }

    /**
     * 编码单个值
     */
    public static function encodeValue(string $type, mixed $value): string
    {
        // uint<M>
        if (preg_match('/^uint(\d*)$/', $type, $matches)) {
            return self::encodeUint($value);
        }

        // int<M>
        if (preg_match('/^int(\d*)$/', $type, $matches)) {
            $bits = $matches[1] ? (int)$matches[1] : 256;
            return self::encodeInt($value, $bits);
        }

        // address
        if ($type === 'address') {
            return self::encodeAddress($value);
        }

        // bool
        if ($type === 'bool') {
            return self::encodeBool($value);
        }

        // bytes<M>
        if (preg_match('/^bytes(\d+)$/', $type, $matches)) {
            return self::encodeFixedBytes($value, (int)$matches[1]);
        }

        // bytes
        if ($type === 'bytes') {
            return self::encodeDynamicBytes($value);
        }

        // string
        if ($type === 'string') {
            return self::encodeString($value);
        }

        // <type>[]
        if (str_ends_with($type, '[]')) {
            $baseType = substr($type, 0, -2);
            return self::encodeDynamicArray($baseType, $value);
        }

        // tuple
        if (str_starts_with($type, '(') && str_ends_with($type, ')')) {
            return self::encodeTuple($type, $value);
        }

        throw new InvalidArgumentException("Unsupported type: {$type}");
    }

    private static function encodeUint(mixed $value): string
    {
        if (is_string($value) && str_starts_with($value, '0x')) {
            $hex = substr($value, 2);
        } else {
            $hex = gmp_strval(gmp_init((string)$value, 10), 16);
        }
        return str_pad($hex, 64, '0', STR_PAD_LEFT);
    }

    private static function encodeInt(mixed $value, int $bits): string
    {
        $num = gmp_init((string)$value, 10);
        if (gmp_sign($num) < 0) {
            $max = gmp_pow(2, $bits);
            $num = gmp_add($max, $num);
        }
        return str_pad(gmp_strval($num, 16), 64, '0', STR_PAD_LEFT);
    }

    private static function encodeAddress(string $value): string
    {
        $address = strtolower(ltrim($value, '0x'));
        return str_pad($address, 64, '0', STR_PAD_LEFT);
    }

    private static function encodeBool(mixed $value): string
    {
        return str_pad($value ? '1' : '0', 64, '0', STR_PAD_LEFT);
    }

    private static function encodeFixedBytes(string $value, int $length): string
    {
        $hex = str_starts_with($value, '0x') ? substr($value, 2) : bin2hex($value);
        return str_pad($hex, 64, '0', STR_PAD_RIGHT);
    }

    private static function encodeDynamicBytes(string $value): string
    {
        $hex = str_starts_with($value, '0x') ? substr($value, 2) : bin2hex($value);
        $length = strlen($hex) / 2;
        $paddedLength = (int)ceil(strlen($hex) / 64) * 64;
        if ($paddedLength === 0) {
            $paddedLength = 64;
        }
        return self::encodeUint($length) . str_pad($hex, $paddedLength, '0', STR_PAD_RIGHT);
    }

    private static function encodeString(string $value): string
    {
        return self::encodeDynamicBytes($value);
    }

    private static function encodeDynamicArray(string $baseType, array $values): string
    {
        $encoded = self::encodeUint(count($values));
        foreach ($values as $value) {
            $encoded .= self::encodeValue($baseType, $value);
        }
        return $encoded;
    }

    private static function encodeTuple(string $type, array $values): string
    {
        // 解析 tuple 类型
        $inner = substr($type, 1, -1);
        $types = self::parseTupleTypes($inner);
        return self::encodeParameters($types, $values);
    }

    private static function parseTupleTypes(string $inner): array
    {
        $types = [];
        $depth = 0;
        $current = '';

        for ($i = 0; $i < strlen($inner); $i++) {
            $char = $inner[$i];
            if ($char === '(') {
                $depth++;
                $current .= $char;
            } elseif ($char === ')') {
                $depth--;
                $current .= $char;
            } elseif ($char === ',' && $depth === 0) {
                $types[] = trim($current);
                $current = '';
            } else {
                $current .= $char;
            }
        }

        if ($current !== '') {
            $types[] = trim($current);
        }

        return $types;
    }

    private static function isDynamic(string $type): bool
    {
        return $type === 'bytes' 
            || $type === 'string' 
            || str_ends_with($type, '[]');
    }
}
