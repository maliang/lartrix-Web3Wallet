<?php

namespace Modules\Web3Wallet\Services\Chains\DataObjects;

readonly class DecodedInput
{
    public function __construct(
        public string $method,
        public array $params,
        public string $selector,
    ) {}
}
