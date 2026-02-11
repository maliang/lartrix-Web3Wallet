<?php

namespace Modules\Web3Wallet\Services\Chains\Evm;

use Modules\Web3Wallet\Services\Chains\Core\Crypto\Keccak;
use Modules\Web3Wallet\Services\Chains\Core\Crypto\Secp256k1Signer;
use Modules\Web3Wallet\Services\Chains\Core\Encoding\RlpEncoder;

class EvmTransaction
{
    private ?int $nonce = null;
    private ?string $gasPrice = null;
    private ?string $gasLimit = null;
    private ?string $to = null;
    private string $value = '0';
    private string $data = '';
    private int $chainId;

    private ?string $maxFeePerGas = null;
    private ?string $maxPriorityFeePerGas = null;

    public function __construct(int $chainId)
    {
        $this->chainId = $chainId;
    }

    public function setNonce(int $nonce): self
    {
        $this->nonce = $nonce;
        return $this;
    }

    public function setGasPrice(string $gasPrice): self
    {
        $this->gasPrice = $gasPrice;
        return $this;
    }

    public function setGasLimit(string $gasLimit): self
    {
        $this->gasLimit = $gasLimit;
        return $this;
    }

    public function setTo(?string $to): self
    {
        $this->to = $to;
        return $this;
    }

    public function setValue(string $value): self
    {
        $this->value = $value;
        return $this;
    }

    public function setData(string $data): self
    {
        $this->data = $data;
        return $this;
    }

    public function setMaxFeePerGas(string $maxFeePerGas): self
    {
        $this->maxFeePerGas = $maxFeePerGas;
        return $this;
    }

    public function setMaxPriorityFeePerGas(string $maxPriorityFeePerGas): self
    {
        $this->maxPriorityFeePerGas = $maxPriorityFeePerGas;
        return $this;
    }

    /**
     * 签名交易
     */
    public function sign(Secp256k1Signer $signer): string
    {
        if ($this->maxFeePerGas !== null) {
            return $this->signEip1559($signer);
        }
        return $this->signLegacy($signer);
    }

    /**
     * Legacy 交易签名
     */
    private function signLegacy(Secp256k1Signer $signer): string
    {
        $raw = [
            $this->nonce,
            $this->hexToGmp($this->gasPrice),
            $this->hexToGmp($this->gasLimit),
            $this->to ? hex2bin(ltrim($this->to, '0x')) : '',
            $this->hexToGmp($this->value),
            $this->data ? hex2bin(ltrim($this->data, '0x')) : '',
            $this->chainId,
            0,
            0,
        ];

        $encoded = RlpEncoder::encode($raw);
        $hash = Keccak::hash256($encoded);

        $signature = $signer->signHash($hash);
        $r = substr($signature, 2, 64);
        $s = substr($signature, 66, 64);
        $v = hexdec(substr($signature, 130, 2));

        // EIP-155
        $v = $v - 27 + ($this->chainId * 2 + 35);

        $signed = [
            $this->nonce,
            $this->hexToGmp($this->gasPrice),
            $this->hexToGmp($this->gasLimit),
            $this->to ? hex2bin(ltrim($this->to, '0x')) : '',
            $this->hexToGmp($this->value),
            $this->data ? hex2bin(ltrim($this->data, '0x')) : '',
            $v,
            gmp_init($r, 16),
            gmp_init($s, 16),
        ];

        return '0x' . bin2hex(RlpEncoder::encode($signed));
    }

    /**
     * EIP-1559 交易签名
     */
    private function signEip1559(Secp256k1Signer $signer): string
    {
        $raw = [
            $this->chainId,
            $this->nonce,
            $this->hexToGmp($this->maxPriorityFeePerGas),
            $this->hexToGmp($this->maxFeePerGas),
            $this->hexToGmp($this->gasLimit),
            $this->to ? hex2bin(ltrim($this->to, '0x')) : '',
            $this->hexToGmp($this->value),
            $this->data ? hex2bin(ltrim($this->data, '0x')) : '',
            [], // accessList
        ];

        $encoded = "\x02" . RlpEncoder::encode($raw);
        $hash = Keccak::hash256($encoded);

        $signature = $signer->signHash($hash);
        $r = substr($signature, 2, 64);
        $s = substr($signature, 66, 64);
        $v = hexdec(substr($signature, 130, 2)) - 27;

        $signed = [
            $this->chainId,
            $this->nonce,
            $this->hexToGmp($this->maxPriorityFeePerGas),
            $this->hexToGmp($this->maxFeePerGas),
            $this->hexToGmp($this->gasLimit),
            $this->to ? hex2bin(ltrim($this->to, '0x')) : '',
            $this->hexToGmp($this->value),
            $this->data ? hex2bin(ltrim($this->data, '0x')) : '',
            [], // accessList
            $v,
            gmp_init($r, 16),
            gmp_init($s, 16),
        ];

        return '0x02' . bin2hex(RlpEncoder::encode($signed));
    }

    /**
     * 十六进制转 GMP
     */
    private function hexToGmp(?string $hex): \GMP|int
    {
        if ($hex === null || $hex === '' || $hex === '0' || $hex === '0x0') {
            return 0;
        }
        
        $hex = ltrim($hex, '0x');
        if ($hex === '') {
            return 0;
        }
        
        return gmp_init($hex, 16);
    }
}
