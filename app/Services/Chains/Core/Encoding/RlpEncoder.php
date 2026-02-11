<?php

namespace Modules\Web3Wallet\Services\Chains\Core\Encoding;

class RlpEncoder
{
    /**
     * RLP 编码
     */
    public static function encode(mixed $input): string
    {
        if (is_array($input)) {
            $output = '';
            foreach ($input as $item) {
                $output .= self::encode($item);
            }
            return self::encodeLength(strlen($output), 192) . $output;
        }

        $input = self::toBytes($input);
        $length = strlen($input);

        if ($length === 1 && ord($input[0]) < 128) {
            return $input;
        }

        return self::encodeLength($length, 128) . $input;
    }

    /**
     * 编码长度
     */
    private static function encodeLength(int $length, int $offset): string
    {
        if ($length < 56) {
            return chr($length + $offset);
        }

        $binaryLength = self::toBinary($length);
        return chr(strlen($binaryLength) + $offset + 55) . $binaryLength;
    }

    /**
     * 整数转二进制
     */
    private static function toBinary(int $value): string
    {
        if ($value === 0) {
            return '';
        }

        $binary = '';
        while ($value > 0) {
            $binary = chr($value & 0xff) . $binary;
            $value >>= 8;
        }

        return $binary;
    }

    /**
     * 转换为字节
     */
    private static function toBytes(mixed $input): string
    {
        if (is_string($input)) {
            if (str_starts_with($input, '0x')) {
                $hex = substr($input, 2);
                if ($hex === '' || $hex === '0') {
                    return '';
                }
                if (strlen($hex) % 2 !== 0) {
                    $hex = '0' . $hex;
                }
                return hex2bin($hex);
            }
            return $input;
        }

        if (is_int($input)) {
            if ($input === 0) {
                return '';
            }
            return self::toBinary($input);
        }

        if ($input instanceof \GMP) {
            $hex = gmp_strval($input, 16);
            if ($hex === '0') {
                return '';
            }
            if (strlen($hex) % 2 !== 0) {
                $hex = '0' . $hex;
            }
            return hex2bin($hex);
        }

        return '';
    }

    /**
     * RLP 解码
     */
    public static function decode(string $input): mixed
    {
        $result = self::decodeInternal($input, 0);
        return $result['data'];
    }

    /**
     * 内部解码
     */
    private static function decodeInternal(string $input, int $offset): array
    {
        $firstByte = ord($input[$offset]);

        if ($firstByte < 128) {
            return [
                'data' => $input[$offset],
                'offset' => $offset + 1,
            ];
        }

        if ($firstByte <= 183) {
            $length = $firstByte - 128;
            $data = $length > 0 ? substr($input, $offset + 1, $length) : '';
            return [
                'data' => $data,
                'offset' => $offset + 1 + $length,
            ];
        }

        if ($firstByte <= 191) {
            $lengthOfLength = $firstByte - 183;
            $length = self::bytesToInt(substr($input, $offset + 1, $lengthOfLength));
            $data = substr($input, $offset + 1 + $lengthOfLength, $length);
            return [
                'data' => $data,
                'offset' => $offset + 1 + $lengthOfLength + $length,
            ];
        }

        if ($firstByte <= 247) {
            $length = $firstByte - 192;
            return self::decodeList($input, $offset + 1, $length);
        }

        $lengthOfLength = $firstByte - 247;
        $length = self::bytesToInt(substr($input, $offset + 1, $lengthOfLength));
        return self::decodeList($input, $offset + 1 + $lengthOfLength, $length);
    }

    /**
     * 解码列表
     */
    private static function decodeList(string $input, int $offset, int $length): array
    {
        $data = [];
        $end = $offset + $length;

        while ($offset < $end) {
            $result = self::decodeInternal($input, $offset);
            $data[] = $result['data'];
            $offset = $result['offset'];
        }

        return [
            'data' => $data,
            'offset' => $end,
        ];
    }

    /**
     * 字节转整数
     */
    private static function bytesToInt(string $bytes): int
    {
        $result = 0;
        $length = strlen($bytes);
        for ($i = 0; $i < $length; $i++) {
            $result = ($result << 8) | ord($bytes[$i]);
        }
        return $result;
    }
}
