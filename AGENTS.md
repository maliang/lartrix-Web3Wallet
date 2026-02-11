# Web3Wallet 模块 - AI 代理开发指南

## 模块概述

**模块名称**：Web3Wallet  
**别名**：web3wallet  
**类型**：Core 层模块  
**优先级**：10  
**描述**：Web3 钱包管理模块，支持多链钱包创建、代币管理和交易

### 核心职责

1. **钱包管理**：创建、导入、导出钱包
2. **多链支持**：支持多条区块链
3. **余额查询**：查询原生代币和 ERC20 代币余额
4. **交易管理**：发送交易、查询交易记录
5. **授权管理**：管理代币授权

## 数据模型

### Wallet

```php
- user_id: 用户ID（可选，可为 null）
- type: 类型（platform/user）
- name: 钱包名称
- address: 钱包地址
- encrypted_private_key: 加密的私钥
- encrypted_mnemonic: 加密的助记词
- is_imported: 是否导入
- is_active: 是否激活
```

### WalletBalance

```php
- wallet_id: 钱包ID
- chain_id: 链ID
- token_id: 代币ID（null=原生代币）
- balance: 余额（字符串）
```

## 开发规范

### 1. 私钥安全

```php
// ✅ 正确：加密存储私钥
$wallet->encrypted_private_key = encrypt($privateKey);

// ❌ 错误：明文存储
$wallet->private_key = $privateKey;
```

### 2. 用户关联

```php
// ✅ 正确：使用配置的外键
$userId = $wallet->getUserId();
$wallet->setUserId($userId);

// ❌ 错误：直接访问 user_id
$userId = $wallet->user_id; // 可能不存在
```

## 安全注意事项

1. **私钥加密**：使用强加密算法
2. **权限控制**：用户只能访问自己的钱包
3. **交易验证**：发送前验证余额和 Gas
4. **日志记录**：记录所有敏感操作

## 相关文档

- [README.md](./README.md)
- [CLAUDE.md](./CLAUDE.md)
