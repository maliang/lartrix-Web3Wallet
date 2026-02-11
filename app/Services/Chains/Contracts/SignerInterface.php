<?php

namespace Modules\Web3Wallet\Services\Chains\Contracts;

interface SignerInterface
{
    /**
     * 签名消息
     */
    public function sign(string $message): string;

    /**
     * 签名交易
     */
    public function signTransaction(array $transaction): string;

    /**
     * 获取地址
     */
    public function getAddress(): string;

    /**
     * 获取公钥
     */
    public function getPublicKey(): string;

    /**
     * 获取私钥
     */
    public function getPrivateKey(): string;
}
