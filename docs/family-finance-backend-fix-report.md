# 家族财务系统后端 MVP 修复报告

## 修复说明

- 修复对象：共享路径解压后的 `family-finance` 后端代码（在原始代码上修改）。
- 修复范围：审查报告中的全部 P0（7 项）与 P1（13 项）问题，并补充对应 Feature 测试。
- 约束遵守：未修改既有接口路径、请求字段与响应结构；未执行任何 Git 操作；未写入真实密钥。
- 验证情况：当前环境**无 PHP / Composer**，未执行 `composer install`、`php artisan migrate`、`php artisan test`，因此**未实测**。仅完成静态检查（文件括号/花括号平衡扫描、权限方法/引用/残留字符串核对）。
- 输出包：`/workspace/family-finance-backend-fixed.zip`（不含 vendor），已复制到共享路径 `/trae/shared/agv2_a7762546ec4bea897792dc7f6722f0043e980309/family-finance/family-finance-backend-fixed.zip`。

---

## P0 修复状态

### P0-1 分类类型变更引用校验与父级一致性 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Http/Requests/UpdateCategoryRequest.php`
  - `app/Modules/Ledger/Http/Controllers/CategoryController.php`
  - `app/Modules/Ledger/Services/TransactionService.php`（交易写入时锁定分类）
  - `app/Modules/Budget/Services/BudgetService.php`（预算 upsert 时在锁内复核分类为支出分类）
- **修复内容**
  - 修改 `type` 前校验：存在子分类、存在流水（含软删除）、存在预算时均拒绝并返回 422/10001。
  - 修改 `type` 时校验已有父分类类型与新类型一致；保留父分类循环检测。
  - `CategoryController::update/destroy` 使用事务 + 家庭/分类行锁，降低与预算创建、流水创建的并发竞态。
- **未解决/注意**
  - 分类类型变更与“新建流水”之间仍有跨请求校验窗口，已通过行锁缩小；若要求绝对串行需在数据库层加约束或统一锁顺序。

### P0-2 删除被退款引用支出与退款编辑校验 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php`
  - `app/Modules/Ledger/Http/Requests/StoreTransactionRequest.php`
- **修复内容**
  - `TransactionService::delete()` 禁止删除存在有效关联退款的支出流水（409/40001）。
  - 退款创建/更新校验使用 `withTrashed()` 查询原支出，并明确区分“不存在”与“原支出已删除”的中文提示。
  - 退款编辑不再因原支出被软删除而直接报“不存在”。
- **未解决/注意**
  - 历史已存在“支出已软删除 + 退款仍有效”的脏数据未自动修复，需要数据清洗脚本或人工处理。

### P0-3 Idempotency-Key 并发竞态与作用域 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
  - `database/migrations/2026_01_01_000014_create_idempotency_keys_table.php`
  - `routes/console.php`
- **修复内容**
  - 幂等逻辑移入 `DB::transaction()`：先锁查询已有记录，不存在时创建占位记录（`response = null`）并依赖唯一约束兜底；捕获 `UniqueConstraintViolationException` 后查询已有记录并按 hash 重放或返回 409。
  - 幂等键唯一索引改为 `unique(['family_id', 'user_id', 'key'])`，查询同步按家庭 + 用户 + key 限定。
  - 新增 `created_at` 索引与 `php artisan idempotency:prune --days=7` 清理命令。
- **未解决/注意**
  - 清理命令未加入调度器，需在部署环境配置 cron / `schedule` 定时执行。
  - 迁移文件为直接修改初始迁移，适用于新建库；已有数据库需另行补充迁移脚本。

### P0-4 退款分类一致性与退款金额上限 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Http/Requests/StoreTransactionRequest.php`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php`
  - `app/Modules/Ledger/Services/TransactionService.php`
- **修复内容**
  - 退款传入 `category_id` 时必须与原支出分类一致；未传时由服务层强制继承原支出分类。
  - 校验单笔退款不超过原支出金额、累计退款（排除当前编辑流水）不超过原支出金额；同时校验修改原支出金额时不得小于已退款金额。
  - 服务层在事务内锁定原支出后再次校验退款金额与类型，作为并发兜底。
- **未解决/注意**
  - 历史超退/分类不一致数据未自动修正。

### P0-5 adjustment 修改/删除保护 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
- **修复内容**
  - `update()` / `delete()` 明确禁止操作 `type = adjustment` 流水，返回 409/40001。
  - 流水更新/删除仍保留原有权限 Policy 与审计逻辑。
- **未解决/注意**
  - 无（对账调整只能通过对账接口产生；若后续需要冲正，应新增专门接口）。

### P0-6 更新账户 `initial_balance_cents = null` 500 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Http/Requests/UpdateAccountRequest.php`
- **修复内容**
  - 规则改为 `['sometimes', 'required', 'integer']`，传入 `null` 返回 422/10001 而非数据库 500。
- **未解决/注意**
  - 无。

### P0-7 微信 session_key 明文与登录限流 — 已修复

- **改动文件**
  - `app/Modules/Auth/Models/UserIdentity.php`
  - `app/Modules/Auth/Services/AuthService.php`
  - `routes/api.php`
- **修复内容**
  - `UserIdentity` 增加 `'credential' => 'encrypted'` cast，新写入的 `session_key` 加密存储。
  - `/api/v1/auth/login` 增加 `throttle:10,1`；认证分组增加 `throttle:60,1`；上传接口额外 `throttle:30,1`。
  - 首次登录并发唯一约束冲突时捕获异常并复用已创建身份（见 P1-9）。
- **未解决/注意**
  - 已有数据库若存有明文 `credential`，切换 encrypted cast 后读取会解密失败；本项目为 MVP 新库，若已有数据需先迁移/重加密。

---

## P1 修复状态

### P1-1 缺失 family_id 返回 403、角色校验顺序 — 已修复

- **改动文件**
  - `app/Http/Requests/ApiRequest.php`
  - `app/Modules/Family/Http/Requests/CreateInviteRequest.php`
  - `app/Modules/Family/Http/Requests/UpdateMemberRequest.php`
  - `app/Modules/Family/Http/Requests/TransferFamilyRequest.php`
  - `app/Modules/Ledger/Http/Requests/StoreAccountRequest.php`
  - `app/Modules/Ledger/Http/Requests/UpdateAccountRequest.php`
  - `app/Modules/Ledger/Http/Requests/StoreCategoryRequest.php`
  - `app/Modules/Ledger/Http/Requests/UpdateCategoryRequest.php`
  - `app/Modules/Ledger/Http/Requests/StoreTransactionRequest.php`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php`
  - `app/Modules/Ledger/Http/Requests/ReconciliationRequest.php`
  - `app/Modules/Ledger/Http/Requests/UploadRequest.php`
  - `app/Modules/Budget/Http/Requests/UpdateBudgetRequest.php`
  - `app/Modules/Budget/Http/Requests/CopyBudgetRequest.php`
- **修复内容**
  - `ApiRequest` 增加家庭解析缓存与 `isFamilyAdmin/isFamilyOwner/canWriteFamily`；`family_id` 缺失/非数字时不再在 `authorize()` 直接判 403，交由验证规则返回 422。
  - 管理类/写类 FormRequest 的 `authorize()` 提前做角色校验；控制器 Gate 保留为兜底。
- **未解决/注意**
  - 无；只读成员提交非法参数现在优先返回 403，符合权限优先顺序。

### P1-2 中文错误提示 — 已修复

- **改动文件**
  - `bootstrap/app.php`
  - `config/app.php`
  - `lang/zh_CN/validation.php`（新增）
- **修复内容**
  - `AuthorizationException` 固定返回中文 `无权限执行此操作`。
  - 新增中文验证语言包；默认 `locale` 改为 `zh_CN`（仍可通过 `APP_LOCALE` 覆盖）。
- **未解决/注意**
  - 无；个别 FormRequest 自定义 messages 仍按原逻辑优先。

### P1-3 管理员保护/转让家庭并发与转让给自己 — 已修复

- **改动文件**
  - `app/Modules/Family/Services/FamilyService.php`
- **修复内容**
  - `updateMemberRole`、`removeMember`、`leaveFamily`、`transferOwnership` 全部包入 `DB::transaction()` 并锁定家庭行与目标成员行，串行化管理员数量判断与角色变更。
  - `transferOwnership` 拒绝转让给自己（409/40001），事务内重新查询目标成员并记录审计。
- **未解决/注意**
  - 无。

### P1-4 预算事务/并发与分类删除竞态 — 已修复（数据库外键保留为应用层约束）

- **改动文件**
  - `app/Modules/Budget/Services/BudgetService.php`
  - `app/Modules/Ledger/Http/Controllers/CategoryController.php`
  - `app/Modules/Ledger/Http/Controllers/AccountController.php`
- **修复内容**
  - `upsert()`、`copy()` 使用事务并锁定家庭行；upsert 对请求内重复 `scope + category_id` 去重（后者覆盖前者），并在锁内复核分类为支出分类。
  - `CategoryController::destroy()`、`AccountController::destroy()` 使用事务 + 家庭/资源行锁，与预算/流水写入串行化，减少“检查后被引用”竞态。
- **未解决/注意**
  - `budgets.category_id` 仍为 `unsignedBigInteger`（total scope 使用 `0` 哨兵），无法直接加外键；改为应用层事务 + 行锁 + 复核。若后续允许改表结构，建议改为 nullable + 生成列唯一约束并加外键。

### P1-5 对账锁、归档账户与未来时间 — 部分修复（未来时间保留）

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
- **修复内容**
  - `reconcile()` 整体包入事务，对账户行 `lockForUpdate()`，在锁内计算差额并创建 adjustment + 审计日志。
  - 已归档账户对账返回 409/40001。
- **未解决/注意**
  - **未拒绝未来 `occurred_at`**：现有 Feature 测试 `BudgetSummaryTest` 固定使用 `2026-12-31T23:59:59+08:00`（相对当前环境日期 2026-12-21 为未来时间），且 README/接口契约未禁止未来时间。为避免破坏既有契约与测试，本次未新增“未来时间拒绝”规则；如产品确认需要，可后续单独变更并同步调整测试与文档。

### P1-6 审计原子性、解散保留审计与物理文件清理 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
  - `app/Modules/Family/Services/FamilyService.php`
  - `database/migrations/2026_01_01_000013_create_audit_logs_table.php`
- **修复内容**
  - 流水更新/删除与审计日志写入纳入同一事务。
  - 家庭解散不再删除 `audit_logs`；`audit_logs.family_id` 移除外键约束以保留解散后的审计记录及 `family_id`。
  - 家庭解散在事务提交后清理 `files` 对应磁盘物理文件（异常仅上报日志，不影响已提交事务）。
- **未解决/注意**
  - 迁移文件为直接修改初始迁移，已有数据库需补充迁移；审计记录保留后 `audit_logs.family_id` 不再有外键约束，需由应用层保证写入合法。

### P1-7 退款更新分类继承与服务层家庭限定 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/TransactionService.php`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php`
- **修复内容**
  - 更新退款时始终从（锁定的）关联原支出继承分类；修改 `related_transaction_id` 且未传分类时会自动切换为新原支出分类。
  - 服务层查询关联流水时显式加 `family_id` 限定。
- **未解决/注意**
  - 无。

### P1-8 邀请码归一化 — 已修复

- **改动文件**
  - `app/Modules/Family/Http/Requests/JoinFamilyRequest.php`
  - `app/Modules/Family/Services/FamilyService.php`
- **修复内容**
  - 加入请求 `prepareForValidation()` 对 `invite_code` 做 `trim + strtoupper`；服务层 `joinFamily()` 再次归一化兜底。
- **未解决/注意**
  - 无。

### P1-9 首次微信登录并发注册 — 已修复

- **改动文件**
  - `app/Modules/Auth/Services/AuthService.php`
- **修复内容**
  - 捕获 `UniqueConstraintViolationException`，重新查询已创建的 `UserIdentity` 并更新 `unionid/session_key` 后复用用户。
- **未解决/注意**
  - 无；真实微信接口未联调（见未实测说明）。

### P1-10 附件 URL/私有磁盘与上传孤儿文件 — 已修复（URL 改为受权下载接口）

- **改动文件**
  - `app/Modules/Ledger/Services/LedgerService.php`
  - `app/Modules/Ledger/Http/Controllers/UploadController.php`
  - `routes/api.php`
- **修复内容**
  - 新增 `GET /api/v1/families/{family}/files/{file}` 受权下载接口（Sanctum + 家庭成员校验 + 文件归属校验），以流式响应返回文件。
  - `presentFile()['url']` 改为指向该受权接口（字段名与类型不变，但客户端需携带 Bearer token 访问）。
  - 上传落盘后若 `File::create()` 失败，会删除已落盘文件，避免孤儿文件。
- **未解决/注意**
  - 附件 `url` 语义从“存储直链”变为“需鉴权的 API 地址”，前端/小程序需携带 `Authorization` 头访问；如前端依赖公开直链需同步适配。
  - 本地磁盘 `serve` 配置本身未移除，生产仍建议使用私有磁盘/临时签名 URL 方案。

### P1-11 账户余额与预算对比 N+1 — 已修复

- **改动文件**
  - `app/Modules/Ledger/Services/LedgerService.php`
  - `app/Modules/Ledger/Http/Controllers/AccountController.php`
  - `app/Modules/Budget/Services/BudgetService.php`
  - `app/Modules/Report/Services/ReportService.php`
- **修复内容**
  - 新增 `LedgerService::accountBalances()`，使用 SQL 分组聚合一次计算多个账户流水净变动；账户列表不再逐账户全量加载流水。
  - 新增 `BudgetService::usageForPeriod()`，一次分组聚合计算周期总/分类已用金额；预算列表、预算对比报表不再逐条预算查询。
- **未解决/注意**
  - 无；需在 MySQL 大数据量下用 `EXPLAIN` 验证索引命中。

### P1-12 迁移索引、时区与 TIMESTAMP — 已修复（预算分类外键见 P1-4）

- **改动文件**
  - `database/migrations/2026_01_01_000009_create_transactions_table.php`
  - `database/migrations/2026_01_01_000013_create_audit_logs_table.php`
  - `database/migrations/2026_01_01_000014_create_idempotency_keys_table.php`
  - `config/database.php`
  - `.env.example`
- **修复内容**
  - `transactions.occurred_at` 从 `timestamp` 改为 `dateTime`，规避 2038 范围与 MySQL TIMESTAMP 会话时区转换。
  - 新增 `(family_id, deleted_at, occurred_at)`、`(family_id, to_account_id)` 索引；`idempotency_keys` 增加 `created_at` 索引。
  - MySQL/MariaDB 连接增加 `timezone`（默认 `+08:00`，可用 `DB_TIMEZONE` 覆盖）；SSL CA 常量兼容 PHP 8.4+ 的 `Pdo\Mysql::ATTR_SSL_CA`。
- **未解决/注意**
  - 迁移文件为直接修改初始迁移，已有数据库需补充迁移；MySQL 实际执行计划与索引效果未实测。
  - `budgets.category_id` 外键问题见 P1-4。

### P1-13 限流、CORS 与中文语言包 — 已修复

- **改动文件**
  - `routes/api.php`
  - `config/cors.php`（新增）
  - `lang/zh_CN/validation.php`（新增）
  - `config/app.php`
- **修复内容**
  - 登录 `throttle:10,1`、认证接口组 `throttle:60,1`、上传 `throttle:30,1`。
  - 新增 CORS 配置（默认 `*`，可通过 `CORS_ALLOWED_ORIGINS` 限制白名单）。
  - 中文语言包与默认 locale 见 P1-2。
- **未解决/注意**
  - 生产环境建议通过 `CORS_ALLOWED_ORIGINS` 收敛白名单，不使用 `*`；限流阈值可按实际流量调整。

---

## 新增/修改的测试

- 新增 `tests/Feature/ReviewFixesTest.php`，覆盖：
  - 分类被流水/预算引用时禁止修改类型；
  - 删除有退款的支出被拒绝、退款分类/金额上限校验；
  - 退款更新关联原支出后重新继承分类；
  - adjustment 不可经普通流水接口修改/删除；
  - 账户更新 `initial_balance_cents = null` 返回 422；
  - 缺少 `family_id` 返回 422 而非 403、非成员仍 403；
  - 邀请码 trim/大小写不敏感加入；
  - 转让给自己被拒绝；
  - 归档账户对账被拒绝；
  - 上传后成员可受权下载、其他家庭 403；
  - 微信登录 `session_key` 加密落库；
  - 幂等键按家庭隔离、同家庭参数冲突返回 409；
  - 家庭解散保留审计日志并清理上传物理文件。
- 既有测试文件未修改。

---

## 仍未解决 / 需后续确认事项

1. **未实测**：当前环境无 PHP/Composer，未运行迁移、测试与并发验证；所有修复仅完成静态检查。需在 PHP 8.5 + MySQL 8 环境执行 `composer install`、`php artisan migrate`、`php artisan test`。
2. **P1-5 未来对账时间**：为兼容既有测试与契约，未拒绝未来 `occurred_at`；需产品确认是否新增限制。
3. **P1-4 预算分类数据库外键**：因 total scope 使用 `category_id = 0` 哨兵，未加外键；已用事务 + 家庭行锁 + 服务层复核兜底，建议后续评估表结构调整。
4. **迁移策略**：本次直接修改了初始迁移文件（`transactions.occurred_at`、索引、`audit_logs.family_id`、`idempotency_keys` 唯一键），仅适用于新建库；已有环境需单独编写增量迁移。
5. **历史脏数据**：已存在的“支出已软删除但退款仍有效”“退款超退/分类不一致”“明文 session_key”未自动清洗，需要数据修复脚本。
6. **P1-10 附件 URL 语义变化**：`url` 字段现指向受权 API 下载地址，客户端需携带 Bearer token；如前端已按公开直链使用需同步调整。
7. **运维配置**：`idempotency:prune` 未加入调度器；CORS 生产白名单、限流阈值、`APP_DEBUG=false`、HTTPS、MySQL `DB_TIMEZONE` 需按部署环境配置。
8. **PHP 8.5 / Laravel 11 兼容性**：依赖安装解析、PHP 8.5 弃用告警、PHPUnit 在 8.5 下行为仍未实测。
9. **真实微信登录**：`jscode2session` 真实联调、session_key 轮换/过期策略未验证。
