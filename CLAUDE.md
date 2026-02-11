# Web3Wallet 模块 - Claude 开发指令

## 工作流偏好

1. **安全第一**：私钥和助记词必须加密存储
2. **权限检查**：用户只能访问自己的钱包
3. **交易验证**：发送前验证余额和 Gas

## 特定约束

### 必须遵守

1. **私钥加密**：使用 `encrypt()` 加密私钥
2. **权限控制**：检查钱包所有权
3. **余额验证**：发送前检查余额
4. **Gas 限制**：设置合理的 Gas Limit

### 禁止操作

1. 不要明文存储私钥
2. 不要在日志中记录私钥
3. 不要跳过余额检查
4. 不要将私钥返回给前端

## 代码风格

```php
// ✅ 正确
$wallet->encrypted_private_key = encrypt($privateKey);
$userId = $wallet->getUserId();

// ❌ 错误
$wallet->private_key = $privateKey;
$userId = $wallet->user_id;
```

---

**最后更新**：2026-02-09
