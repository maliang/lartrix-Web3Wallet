<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class WalletData
{
    public function __construct(
        public string $address,
        public string $privateKey,
        public ?string $publicKey = null,
        public ?string $mnemonic = null,
        public ?string $derivationPath = null,
    ) {}

    public function toArray(): array
    {
        return [
            'address' => $this->address,
            'private_key' => $this->privateKey,
            'public_key' => $this->publicKey,
            'mnemonic' => $this->mnemonic,
            'derivation_path' => $this->derivationPath,
        ];
    }
}
