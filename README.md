# Web3Wallet 模块

## 模块简介

Web3Wallet 是 Web3 钱包管理模块，支持多链钱包创建、代币管理和交易。作为 Core 层模块（priority=10），为 Web3 相关业务提供统一的钱包管理能力。

### 核心特性

- **多链支持**：支持以太坊、BSC、Polygon 等多条区块链
- **钱包管理**：创建、导入、导出钱包
- **代币管理**：查询和管理多种代币余额
- **交易记录**：记录所有链上交易
- **授权管理**：管理代币授权（Approval）
- **用户关联**：钱包可关联用户（可选）

## 使用示例

### 创建钱包

```php
use Modules\Web3Wallet\Services\WalletService;

$walletService = app(WalletService::class);

// 创建新钱包
$wallet = $walletService->createWallet([
    'user_id' => $userId, // 可选
    'type' => 'user',
    'name' => '我的钱包',
]);

// 导入钱包（通过私钥）
$wallet = $walletService->importWallet([
    'user_id' => $userId,
    'private_key' => $privateKey,
    'name' => '导入的钱包',
]);

// 导入钱包（通过助记词）
$wallet = $walletService->importWalletFromMnemonic([
    'user_id' => $userId,
    'mnemonic' => $mnemonic,
    'name' => '导入的钱包',
]);
```

### 查询余额

```php
// 查询钱包在指定链上的余额
$balance = $wallet->getBalanceOnChain($chainId, $tokenId);

// 查询所有余额
$balances = $wallet->balances()->with(['chain', 'token'])->get();
```

### 发送交易

```php
// 发送原生代币（ETH/BNB等）
$transaction = $walletService->sendNativeToken($wallet, [
    'chain_id' => $chainId,
    'to' => $toAddress,
    'amount' => '1000000000000000000', // 1 ETH (wei)
]);

// 发送 ERC20 代币
$transaction = $walletService->sendToken($wallet, [
    'chain_id' => $chainId,
    'token_id' => $tokenId,
    'to' => $toAddress,
    'amount' => '1000000000000000000', // 1 Token
]);
```

### 授权管理

```php
use Modules\Web3Wallet\Models\Approval;

// 查询授权记录
$approvals = Approval::where('wallet_id', $walletId)
    ->where('chain_id', $chainId)
    ->with(['token', 'spender'])
    ->get();

// 撤销授权
$walletService->revokeApproval($wallet, $approvalId);
```

## 数据模型

### Wallet（钱包）

- `user_id`：用户ID（可选，可为 null）
- `type`：类型（platform=平台钱包，user=用户钱包）
- `name`：钱包名称
- `address`：钱包地址
- `encrypted_private_key`：加密的私钥
- `encrypted_mnemonic`：加密的助记词
- `derivation_path`：派生路径
- `is_imported`：是否导入的钱包
- `is_active`：是否激活
- `metadata`：元数据（JSON）

### WalletBalance（钱包余额）

- `wallet_id`：钱包ID
- `chain_id`：链ID
- `token_id`：代币ID（null=原生代币）
- `balance`：余额（字符串，支持大数）
- `last_updated_at`：最后更新时间

### Transaction（交易记录）

- `wallet_id`：钱包ID
- `chain_id`：链ID
- `tx_hash`：交易哈希
- `from`：发送地址
- `to`：接收地址
- `value`：金额
- `token_id`：代币ID（null=原生代币）
- `status`：状态（pending/success/failed）
- `block_number`：区块号
- `gas_used`：Gas 消耗

### Chain（区块链）

- `name`：链名称（Ethereum/BSC/Polygon）
- `chain_id`：链ID
- `rpc_url`：RPC 节点地址
- `explorer_url`：区块浏览器地址
- `native_token_symbol`：原生代币符号（ETH/BNB/MATIC）

### Token（代币）

- `chain_id`：所属链ID
- `address`：代币合约地址
- `symbol`：代币符号
- `name`：代币名称
- `decimals`：精度
- `logo`：Logo URL

## API 列表

```
POST   /api/web3/wallets                创建钱包
GET    /api/web3/wallets                钱包列表
GET    /api/web3/wallets/{id}           钱包详情
POST   /api/web3/wallets/import         导入钱包
GET    /api/web3/wallets/{id}/balances  查询余额
POST   /api/web3/wallets/{id}/send      发送交易
GET    /api/web3/transactions           交易记录
GET    /api/web3/chains                 支持的链列表
GET    /api/web3/tokens                 代币列表
```

## 配置

配置文件位于 `config/web3wallet.php`：

```php
return [
    // 用户模型配置（可选）
    'user_model' => \Modules\Member\Models\Member::class,
    'user_foreign_key' => 'user_id',
    
    // 加密密钥（用于加密私钥和助记词）
    'encryption_key' => env('WEB3_ENCRYPTION_KEY'),
    
    // 默认派生路径
    'derivation_path' => "m/44'/60'/0'/0/0",
];
```

## 依赖关系

### 被依赖
- **Web3Monitor**：监控钱包地址
- **其他 Web3 业务模块**

### 依赖
- **Member**：用户关联（可选）

## 安全注意事项

1. **私钥安全**：私钥和助记词必须加密存储，使用强加密算法
2. **权限控制**：用户只能访问自己的钱包
3. **交易签名**：交易签名在服务端完成，不暴露私钥
4. **Gas 限制**：设置合理的 Gas Limit，防止交易失败
5. **金额验证**：发送交易前验证余额是否充足

## 许可证

本模块遵循项目整体许可证。
