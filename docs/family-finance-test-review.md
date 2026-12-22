# 家族记账系统 测试计划 × 后端 MVP 实现 对照审阅

| 项目 | 内容 |
| --- | --- |
| 审阅对象 | 后端 MVP 代码包 `family-finance-backend.zip`（Laravel 11 API，36 条路由） |
| 代码包来源 | `/trae/shared/agv2_a7762546ec4bea897792dc7f6722f0043e980309/family-finance/family-finance-backend.zip` |
| 对照基线 | `/workspace/family-finance-test-plan.md`（v0.1，201 条用例） |
| 审阅日期 | 2026-12-21 |
| 审阅方式 | **纯静态代码审阅**（解压至临时目录 `/tmp/ff-review/family-finance`，逐文件阅读路由、控制器、FormRequest、Policy、Service、迁移、配置与自带测试） |
| 约束遵守 | 未修改任何代码文件；未执行任何 git 操作；未启动服务、未调用接口、未运行测试 |
| 总体结论 | 实现覆盖了主链路的大部分业务能力；**201 条用例中 193 条有对应实现（对齐 116 / 差异 77），7 条因功能缺失无法执行，1 条为性能类阻塞**；全部用例因当前环境缺少 PHP/Composer/MySQL 而**一条也未实际执行**，本文不给出任何「通过/失败」结论 |

## 0. 结论摘要

1. **环境不可执行**：本沙箱无 `php`、`composer`、`mysql`/`mariadb`（仅有 `sqlite3`），代码包不含 `vendor/`、`.env`、数据库文件；`composer.json` 固定 `php: ^8.5`。因此 201 条用例与代码包自带的 19 条 Feature 测试**均未运行**，本报告只陈述静态对照结论。
2. **契约形态与测试计划假设差异较大**：实际为 `/families/{family}/...` 嵌套资源、金额一律整数分 `*_cents`、统一响应 `{code,message,data}`（错误码 10001/10003/20001/30001/40001），登录为 `POST /auth/login`，转账/退款不是独立接口而是流水 `type`。执行前必须按第 2 节改写请求与断言。
3. **7 条用例无对应实现**：`A-05`（登出）、`P-13`/`P-26`/`P-39`/`RP-15`（导出）、`RC-12`（对账历史）、`E-16`（限流）。
4. **高风险差异（疑似缺陷，需运行验证）**：
   - 退款**未校验累计退款不得超过原支出**（`L-45`~`L-47`）；
   - 对账调整（adjustment）**不计入月度报表**（`RC-06`、`RP-09`），与测试计划基线相反，也不同于「计入报表」的常见口径；
   - 跨家庭访问返回 **403**（`FamilyAccess::memberOrFail`），不满足计划「404 隐藏存在性」基线（`P-40`~`P-42`、`RC-05`、`RP-14`、`E-13`）；
   - 最后一名管理员降级、并发对账、并发幂等键、并发预算写入均**无锁/无冲突捕获**，存在并发下 0 管理员、重复 adjustment、500 风险（`A-32`、`RC-10`、`L-54`、`B-20`）；
   - 测试计划未覆盖的新风险：**删除/改小已被退款的支出后，退款记录仍保留**，会产生负支出与负预算（见 5.1 M-08）。
5. **权限基线需产品确认**：实现为「账户/分类管理仅 admin，bookkeeper 不可」（`P-22`、`P-23` 与计划基线冲突），且**允许一人加入多个家庭**（`A-08`、`A-13`、`A-15`）。
6. **建议顺序**：先确认第 5 节待决口径 → 搭好 PHP 8.5 + 依赖环境 → 先跑 `php artisan test` 与第 6 节冒烟 → 再执行 P0 与高风险验证清单。

---

## 1. 审阅范围、方法与限制

### 1.1 已审阅内容

| 类别 | 文件/范围 | 用途 |
| --- | --- | --- |
| 路由 | `routes/api.php`（36 条） | 路径、方法、鉴权分组 |
| 控制器 | `app/Modules/*/Http/Controllers/*.php`（11 个） | 权限调用顺序、响应码、参数来源 |
| 请求校验 | `app/Modules/*/Http/Requests/*.php`（20 个）、`app/Http/Requests/ApiRequest.php` | 字段、类型、范围、跨家庭校验 |
| 策略与家庭校验 | `app/Modules/Family/Policies/FamilyPolicy.php`、`app/Modules/Ledger/Policies/TransactionPolicy.php`、`app/Support/FamilyAccess.php`、`app/Providers/AppServiceProvider.php` | 角色矩阵、资源归属 |
| 业务服务 | `FamilyService`、`TransactionService`、`LedgerService`、`BudgetService`、`ReportService`、`AuthService`、`AuditLogService` | 余额、退款、转账、对账、预算、报表口径 |
| 数据层 | `database/migrations/*.php`（14 个）、`app/Modules/*/Models/*.php` | 唯一约束、软删除、字段类型、索引 |
| 配置 | `config/app.php`、`config/sanctum.php`、`config/filesystems.php`、`config/services.php`、`bootstrap/app.php`、`.env.example`、`phpunit.xml` | 时区、token 过期、磁盘、异常映射 |
| 自带测试 | `tests/Feature/*.php`（19 条）、`tests/Concerns/FamilyTestHelpers.php` | 已有自动化覆盖盘点 |
| 文档 | `README.md`、`app/Modules/*/README.md` | 声明的能力与未完成项（模块 README 仍写「骨架占位」，属文档陈旧） |

### 1.2 方法与限制

- 对照方式：以测试计划 201 条用例为索引，逐条判断「实际接口是否存在、由哪段代码实现、默认行为与用例预期是否一致」，结果见附录。
- **未运行任何代码**：所有结论均来自源码阅读，状态码、字段、计算值属于「按代码推导」，不是实测结果；凡涉及框架底层行为（如 `Storage::disk('local')->url()` 输出、`mimes` 内容判定、并发事务隔离）均标注「待运行验证」。
- 代码包缺少 `vendor/`、`.env`、`database/*.sqlite`，无法直接 `artisan` 或 `phpunit`。
- 解压目录位于 `/tmp/ff-review/family-finance`，不属于 `/workspace` 交付物；本文对代码的引用均为仓库内相对路径与行号（以本次解压版本为准）。
- 小程序端未交付，主链路的页面级验证仍无法开展。

---

## 2. 实现概览：与测试计划契约的总体差异

### 2.1 接口与数据契约

| 维度 | 测试计划假设（v0.1） | 实际实现 | 对用例的影响 |
| --- | --- | --- | --- |
| 资源定位 | `/families/current/...`、`/transactions`、`/budgets` 等扁平路径 | `/families/{family}/accounts`、`/categories`、`/transactions`、`/members`、`/invites`、`/reconciliations`；预算/报表/上传用 `family_id` 参数（`routes/api.php`） | 全部请求路径需重写；`P-01` 等需改接口 |
| 登录 | `POST /auth/wechat/login`，返回 `expires_in`、`is_new` | `POST /auth/login`，返回 `token/token_type/user/families`（`AuthController.php:15-31`），无 `expires_in`、`is_new` | `A-01` 预期需调整 |
| 金额 | 元、2 位小数（`100.00`） | **整数分** `amount_cents` / `*_cents`，校验 `integer`（`StoreTransactionRequest.php:25`） | 所有金额断言 ×100；`L-22` 等需重写 |
| 响应体 | `code/message/request_id`；业务错误码用 HTTP 状态表达 | `{code,message,data}`；业务码 0/10001/10003/20001/30001/40001/50000（`ApiResponse.php:9-15`），**无 `request_id`** | `E-12`、`E-14` 有差异 |
| 错误 HTTP 状态 | 校验类 422、冲突 409、越权 403、跨家庭 404 | 校验 422；冲突 400/409（邀请码无效 400，复用/过期 409）；跨家庭 **403**（`FamilyAccess.php:46`） | 断言需按实际；跨家庭为基线冲突项 |
| 转账 | 独立 `POST /transfers`，生成两条关联记录 | 流水 `type=transfer`，**单行** `account_id + to_account_id`（`TransactionService.php:256`、`LedgerService.php:53-60`） | `L-38` 数据模型预期需改 |
| 退款 | 独立 `POST /transactions/{id}/refund` | 流水 `type=refund` + `related_transaction_id`（`StoreTransactionRequest.php:50-56,143-154`） | `L-45` 路径与字段需改；**无退款上限校验** |
| 对账 | 生成 adjustment + 保存对账记录；`GET .../reconciliations` 查历史 | 仅生成带符号 `type=adjustment` 流水 + `audit_logs`；**无对账记录表、无查询接口**；差额 0 返回 409 | `RC-03`、`RC-08`、`RC-12` 差异/缺失 |
| 导出 | `POST /exports`、`GET /exports/{id}` | **未实现**（README 明示不在范围） | `P-13`、`P-26`、`P-39`、`RP-15` 缺失 |
| 登出 | `POST /auth/logout` | **未实现**；token 无过期（`config/sanctum.php:15`） | `A-05` 缺失、`A-04` 需造数 |
| 时区存储 | DB 存 UTC、接口输出家庭时区 | 应用时区 `Asia/Shanghai`，DB 存本地时间；输出 ISO8601 `+08:00`（`config/app.php`、`DateHelper.php:10-24`） | `E-03` 预期需改 |
| 家庭数量 | 基线「一人一家庭」 | 允许一人加入/创建多个家庭（`FamilyService.php:85-104,125-172`） | `A-08`、`A-13`、`A-15` 冲突 |
| 权限基线 | bookkeeper 可管理账户/分类、可导出 | 账户/分类管理**仅 admin**（`FamilyPolicy.php:51-59`、`AccountController.php:47`、`CategoryController.php:53`）；无导出 | `P-22`、`P-23`、`P-26` 冲突/缺失 |

### 2.2 数据约束与迁移

- 唯一约束：`family_members(family_id,user_id)`、`budgets(family_id,period,scope,category_id)`、`idempotency_keys(user_id,key)`、`family_invites(code)`、`user_identities(provider,openid)`、`users(phone)`（可空唯一）。
- 软删除仅用于 `transactions`（`Transaction.php:14`）；`accounts`、`categories` 为物理删除；`files` 无删除接口。
- `transactions` 外键 `account_id/to_account_id/category_id/member_id/created_by/updated_by` 均为 `restrictOnDelete`，`family_id` 为 `cascadeOnDelete`；家庭解散由 `FamilyService::dissolve` 手工级联。
- 所有业务表带 `family_id`；`transactions` 设 5 个 `(family_id, ...)` 组合索引。

---

## 3. 覆盖情况

### 3.1 用例对照总览

| 模块 | 用例数 | 对齐 | 差异 | 缺失 | 阻塞 | 可覆盖小计（对齐+差异） |
| --- | --- | --- | --- | --- | --- | --- |
| 登录与家庭 AUTH | 32 | 15 | 16 | 1 | 0 | 31（96.9%） |
| 权限与越权 PERM | 45 | 31 | 11 | 3 | 0 | 42（93.3%） |
| 账本 LEDGER | 56 | 34 | 22 | 0 | 0 | 56（100%） |
| 对账 RECON | 13 | 6 | 6 | 1 | 0 | 12（92.3%） |
| 预算 BUDGET | 21 | 12 | 9 | 0 | 0 | 21（100%） |
| 报表 REPORT | 16 | 8 | 6 | 1 | 1 | 14（87.5%） |
| 边界与非功能 EDGE | 18 | 10 | 7 | 1 | 0 | 17（94.4%） |
| **合计** | **201** | **116** | **77** | **7** | **1** | **193（96.0%）** |

> 说明：上表「对齐/差异/缺失」描述的是**静态实现对照结果**，不是执行结果。全部 201 条当前都受环境阻塞，无法判定通过或失败；「差异」中包含约半数为路径、字段、整数分、HTTP 200/204 等契约适配，其余为行为/口径冲突（见第 5 节）。

### 3.2 功能域覆盖结论

| 功能域 | 覆盖用例 | 实现情况 | 静态结论 |
| --- | --- | --- | --- |
| 微信登录与会话 | A-01~A-05 | `AuthService::wechatLogin`：配置检查、`jscode2session`、新用户建 `user+user_identity`、Sanctum token；无登出、无 token 过期 | 部分覆盖，`A-05` 缺失；真实微信链路未验证 |
| 家庭创建/邀请/加入 | A-06~A-15 | 创建家庭（创建者 admin）、生成一次性邀请码（role/有效期）、加入、多家庭允许 | 覆盖；多家庭与计划基线冲突 |
| 成员管理/管理员与创建者保护 | A-16~A-32 | 列表、改角色、移除、退出、转让；最后管理员与创建者保护齐全；并发无锁；改角色/移除无审计 | 覆盖；并发与审计缺口 |
| 权限矩阵与跨家庭隔离 | P-01~P-45 | FormRequest 成员校验 + Controller `memberOrFail` + Policy 双层；跨家庭 403；资源归属不一致时 404 | 覆盖；403 vs 404 基线冲突；bookkeeper 账户/分类权限相反 |
| 账户 | L-01~L-09 | CRUD、归档（PATCH）、余额实时聚合、删除引用保护、无重名校验、物理删除 | 基本覆盖 |
| 分类 | L-10~L-18 | CRUD、父子类型一致、防环、删除引用保护、**无两级上限**、无重名校验 | 基本覆盖；层级缺陷 |
| 流水 | L-19~L-37 | 增删改查（软删）、筛选（period/type/category/account/member/keyword）、分页、校验齐全、无 from/to、无 sort、无 summary | 覆盖主体 |
| 转账 | L-38~L-44 | 单行 transfer 模型、账户不同/归档/金额校验、余额双腿、报表预算排除 | 覆盖 |
| 退款 | L-45~L-51 | refund 关联 expense、继承分类、净额统计；**无累计上限**；原流水无退款状态 | 部分覆盖，口径缺口 |
| 幂等 | L-52~L-56 | `Idempotency-Key` 头，user+key 唯一，重放返回首次结果，参数不一致 409；无 TTL；并发冲突未捕获 | 覆盖主体 |
| 对账 | RC-01~RC-13 | 仅 admin；按 `occurred_at` 算应有余额，非 0 差额生成带符号 adjustment 并写审计；0 差 409；无历史查询/记录表 | 部分覆盖 |
| 预算 | B-01~B-21 | total/category 独立、upsert、唯一约束、复制、净支出（退款冲减、转账/调整/收入不计） | 覆盖主体；80%/100% 告警字段缺失 |
| 报表 | RP-01~RP-16 | 月度（收入/支出/结余/by_category/by_member）、预算对比；**不含 adjustment、无占比、无父级汇总、无独立分类/成员接口、无导出** | 部分覆盖 |
| 导出 | P-13/P-26/P-39/RP-15 | 无 | 未实现 |
| 上传与边界 | E-07~E-11 | MIME 白名单、10MB、随机文件名、family 校验 | 覆盖；URL 可达性/安全待验证 |
| 错误契约与注入 | E-12~E-14、E-17 | 统一错误体、422 字段错误、参数化查询；缺 `request_id` | 基本覆盖 |
| 并发/限流/敏感信息 | E-15~E-18 | 追加式流水、无显式限流、成员列表含 phone | 部分覆盖 |

### 3.3 代码包自带测试盘点（均未运行）

`README.md` 声明测试未实测；实际共 19 条 Feature 测试 + 1 条 Unit 示例：

| 测试文件 | 条数 | 覆盖的主要用例（部分） | 明显空白 |
| --- | --- | --- | --- |
| `tests/Feature/HealthTest.php` | 1 | 健康检查 | — |
| `tests/Feature/AuthTest.php` | 4 | A-01（未配置微信）、A-03、手机绑定 501、`/me` | A-02、A-04、A-05 |
| `tests/Feature/FamilyInviteRoleTest.php` | 5 | A-06、A-09、A-10、A-12（过期/复用）、A-17、A-20、A-22（部分）、A-24~A-26、A-28~A-29 | A-07、A-08、A-11、A-13~A-16、A-18~A-19、A-21、A-23、A-27、A-30~A-32 |
| `tests/Feature/TransactionPermissionTest.php` | 5 | P-16~P-20、P-29~P-31、L-14、L-19、L-21、L-23、L-29（软删）、L-38 校验、L-45（正常退款）、L-52 | 跨家庭 403/404、P-22~P-26、P-40~P-45、退款上限 L-46/47、转账 L-38~L-44、筛选 L-31~L-35、附件 |
| `tests/Feature/BudgetSummaryTest.php` | 4 | L-09、L-19/20/38/41/45/48、B-01~B-03、B-06、B-13~B-15、RC-01、RC-04、RP-01、RP-03（金额）、RP-05（字段）、RP-06 | RC-02/03/06/07/08/10~13、B-04/05/07~12/16~21、RP-04、RP-08~RP-14、上传、并发 |
| `tests/Unit/ExampleTest.php` | 1 | 占位 | — |

---

## 4. 因环境无法执行的用例

### 4.1 总体结论

**当前环境下 201 条用例全部无法执行**，也无法运行代码包自带的 19 条 Feature 测试。原因如下：

| 编号 | 阻塞项 | 证据 | 影响 |
| --- | --- | --- | --- |
| ENV-1 | 无 PHP 运行时 | `php -v` → `php: command not found`；`which php composer` 为空 | 无法启动 Laravel、无法运行 artisan/phpunit |
| ENV-2 | 无 Composer 与依赖 | `composer --version` 不存在；解压包无 `vendor/` | 无法安装 Laravel 11 / Sanctum / PHPUnit |
| ENV-3 | 无 MySQL/MariaDB | `mysql --version` 不存在，`which mysql mariadb` 为空 | 无法验证迁移、唯一约束、并发与 MySQL 行为；仅可用 SQLite 跑单测，但 SQLite 与 MySQL 锁/严格模式不同 |
| ENV-4 | 代码包不完整 | 无 `.env`、无 `database/database.sqlite`、无 `vendor/`、无 `storage` 可写产物；`DatabaseSeeder` 为空 | 需自行建库、迁移、造数 |
| ENV-5 | PHP 版本约束 | `composer.json` 要求 `php: ^8.5`，`config.platform.php=8.5`；README 亦说明生成环境未运行 | 需准备 PHP 8.5 环境，常见 CI 镜像未必具备 |
| ENV-6 | 微信登录外部依赖 | `AuthService.php:23-56` 需真实 `WECHAT_APPID/WECHAT_SECRET` 调 `jscode2session`，未配置直接 400；无测试登录通道/mock | `A-01`、`A-02` 及依赖登录造 token 的链路需测试号或临时测试后门（不建议改生产代码） |
| ENV-7 | 小程序未交付 | 代码包仅后端 API | 主链路页面级/端到端、表单校验、图表、权限隐藏等无法执行 |
| ENV-8 | 缺少并发与时间控制工具 | 环境无压测/并发脚本依赖，亦无法起服务 | 并发用例与性能用例不能验证 |

### 4.2 因功能缺失而无法执行的用例（7 条）

这些用例即便环境就绪也无法通过，需要后端补功能或测试计划裁剪：

| 用例 | 缺失能力 | 实现证据 | 处理建议 |
| --- | --- | --- | --- |
| A-05 | 登出/吊销 token | `routes/api.php` 无 logout；Sanctum token 不过期 | 补 `POST /auth/logout`（删除当前 token），或从 MVP 范围移除并标注 |
| P-13 | admin 导出 | 无 `/exports` | 确认 MVP 是否包含导出；不做则移出本轮 |
| P-26 | bookkeeper 导出 | 同上（且无导出权限端点） | 同上 |
| P-39 | member 导出拒绝 | 同上；无导出接口即无法验证拒绝 | 同上 |
| RP-15 | 导出与报表一致性 | 同上 | 同上 |
| RC-12 | 对账历史查询 | 无 `reconciliations` 表与 GET 接口，只有 adjustment 流水与 `audit_logs` | 明确产品是否需要对账记录列表；需要则新增 |
| E-16 | 登录限流 | `routes/api.php` 与 `bootstrap/app.php` 未配置 throttle / RateLimiter | 补限流或标记不在 MVP |

### 4.3 需特殊造数或并发工具才能执行的用例

| 用例 | 依赖 | 说明 |
| --- | --- | --- |
| A-04 | 过期 token | `config/sanctum.php:15` 为 `expiration => null`，正常登录不会过期；需手工把 `personal_access_tokens.expires_at` 改为过去时间后验证 401，或配置过期时间 |
| A-32 | 并发 | 需两个并发请求互换降级角色；当前实现无锁，建议优先执行以确认是否存在 0 管理员 |
| L-54 | 并发 + 唯一索引 | 并发同 `Idempotency-Key`；当前未捕获唯一键冲突，可能出现 500 |
| RC-10 | 并发 | 并发对账；当前无锁，可能重复生成 adjustment |
| B-20 | 并发 | 并发 PUT 预算；`updateOrCreate` 在唯一键冲突时可能 500 |
| E-15 | 并发 | 并发记账，验证余额聚合与无丢失更新 |
| RP-16 | 性能数据 | 需单家庭 1000 条流水与耗时采集 |
| E-01、E-02、RP-02 | 边界数据 | 无需改服务器时间，直接传 `occurred_at=2026-12-31T23:59:59+08:00` 与 `2027-01-01T00:00:00+08:00` 即可构造 |

> 其余 193 条（对齐 + 差异）在环境就绪、按第 5 节修正预期后即可执行，但当前同样处于「未执行」状态。

---

## 5. 实现与用例不一致处

### 5.1 高风险项（建议先确认口径或登记疑似缺陷）

> 以下均为静态阅读结论，**未实测**；「疑似缺陷」需运行复现后再入库。严重度按测试计划定义预估。

| 编号 | 关联用例 | 现状与代码证据 | 影响/严重度 | 建议动作 |
| --- | --- | --- | --- | --- |
| M-01 | L-45、L-46、L-47 | 退款仅校验 `related_transaction_id` 存在、同家庭且类型为 `expense`（`StoreTransactionRequest.php:143-154`），**未校验累计退款 ≤ 原支出**，原流水也不记录已退金额/退款状态 | 可超额退款，虚增余额、虚减支出与预算，S1/S2 | 提疑似缺陷；补「累计退款上限 + 原流水退款状态」，并新增用例 |
| M-02 | RC-06、RP-09（对比 RC-07、B-16） | 月度报表 `whereIn('type',[income,expense,refund])`（`ReportService.php:21-32`），**adjustment 不计入收入/支出/结余**；预算同样排除（`BudgetService.php:22-25`） | 对账调整仅影响账户余额，不影响报表；与计划基线（计入报表、不计预算）相反，S2（口径） | 产品书面确认；若按计划基线则改 `ReportService` |
| M-03 | P-40~P-42、RC-05、RP-14、E-13 | 非家庭成员一律 403（`FamilyAccess.php:41-50`）；仅当 URL 用自家家庭 + 他家资源 ID 时 404（`AccountController.php:114-119` 等） | 可探测家庭是否存在；与「统一 404」安全基线不一致，S3 | 产品/安全确认；若坚持基线，将家庭维度无权改为 404 |
| M-04 | A-32 | `updateMemberRole` 无事务/行锁，先 `adminCount()` 再写入（`FamilyService.php:185-223`）；两管理员并发互降可同时通过 | 可能出现 0 管理员，S2 | 提疑似缺陷；加事务 + 锁或原子条件更新 |
| M-05 | RC-10 | `reconcile` 先算余额再建 adjustment，无锁、无幂等（`TransactionService.php:175-232`） | 并发对账重复生成 adjustment，S2 | 加账户行锁或事务内重算 |
| M-06 | L-54 | `Idempotency-Key` 先查后插，唯一索引 `(user_id,key)` 冲突未捕获（`TransactionService.php:38-90`、`2026_01_01_000014...:20`） | 并发同 key 可能返回 500，S3 | 捕获唯一键冲突并回放首次结果 |
| M-07 | B-20 | `Budget::updateOrCreate` 并发同键可能抛唯一键异常（`BudgetService.php:93-113`、`2026_01_01_000012...:20`） | 并发写预算可能 500，S3 | 改为 upsert/捕获冲突 |
| M-08 | **计划未覆盖（新发现）** | 删除或改小原支出后，退款流水仍保留；报表/预算按 `expense - refund` 计（`ReportService.php:39-49`、`BudgetService.php:33-37`） | 分类/总支出可为负、预算 used 为负，S2 | 新增用例；产品确认「删除已退款支出」「改小金额低于已退」规则（禁止/级联/冲正） |
| M-09 | RC-03、RC-08 | 差额 0 直接 409，不落任何对账记录（`TransactionService.php:187-189`），也无对账记录表 | 无法留存「已核对一致」证据；与计划 200 预期不一致，S3 | 确认是否需要零差异审计记录 |
| M-10 | B-01、B-09~B-11 | 预算仅返回 `usage`（0-1 比率，4 位小数）与 `exceeded`（`used > amount`，100% 时为 false）（`BudgetService.php:67-68`）；无 80% 提示字段、无 alert_level | 80%/100% 提示只能由小程序前端计算；服务端无法断言「提示」 | 确认提示归属前端还是后端；补充字段或改写用例 |
| M-11 | L-13、P-10 | 分类仅校验父存在与类型一致（`StoreCategoryRequest.php:38-66`），**无层级上限** | 可创建三级及更深分类，S3 | 提疑似缺陷或确认允许 |
| M-12 | A-18、P-12、L-26 | 改角色、移除成员、本人改本人流水均不写审计；仅转让、管理员改/删他人流水、对账写 `audit_logs`（`FamilyService.php:185-249`、`TransactionService.php:137-148`） | 成员权限变更不可追溯；与计划「操作写入审计」不符，S3 | 确认审计范围；建议补权限变更审计 |
| M-13 | A-08、A-13、A-15 | 创建家庭与加入均不校验已有家庭；`familiesOf` 返回数组（`FamilyService.php:25-36,85-104,125-172`） | 与计划「一人一家庭」基线冲突；若产品支持多家庭，需补充「家庭切换/默认家庭」用例 | 产品确认 |
| M-14 | P-22、P-23（对比 P-09、P-10） | 账户/分类管理 Policy 仅 admin（`FamilyPolicy.php:51-59`），bookkeeper 返回 403 | 与计划权限矩阵基线相反 | 产品确认；确认后统一改计划或改 Policy |
| M-15 | E-07、L-36 | `presentFile` 用 `Storage::disk($file->disk)->url($file->path)`（`LedgerService.php:132-141`）；`local` 盘 `root=storage/app/private` 且未配置 `url`（`config/filesystems.php`） | 附件 URL 可能不可访问，或若可访问则缺少鉴权/签名；上传附件越权风险，S2/S3 | 运行验证 URL 形态与访问控制；建议使用临时签名 URL |
| M-16 | A-16、E-18 | 成员列表与 `/me` 返回 `phone`（`FamilyService.php:55-68`） | 计划要求不返回手机号；当前手机号仅绑定接口（501）无法写入，暂为 null，S4 | 确认脱敏要求；若要求严格，移除 phone 或按需脱敏 |
| M-17 | E-12、E-14 | 错误体只有 `code/message/data`（`ApiResponse.php:17-33`），无 `request_id` | 排障与日志关联弱，S3 | 补 `request_id` 或调整用例预期 |
| M-18 | E-03、RP-02、E-01、E-02 | 应用时区 `Asia/Shanghai`，DB `timestamp` 存本地时间；`DateHelper::monthRange` 用应用时区月初/月末（`DateHelper.php:31-37`） | 与计划「DB 存 UTC」基线不同；跨时区客户端依赖偏移解析，暂一致但需固化 | 更新计划基线；验证 MySQL `timestamp` 与 PHP 时区一致性 |
| M-19 | E-16 | 无 throttle / RateLimiter 配置 | 登录与接口无限流，S3（安全） | 补限流或移出 MVP |
| M-20 | A-04 | Sanctum `expiration => null`，token 不过期，无刷新/吊销机制 | 账号安全风险；用例需造数 | 确认 token 生命周期策略 |

### 5.2 行为/规则差异（需改预期、改实现或产品确认）

| 编号 | 用例 | 差异说明 | 建议 |
| --- | --- | --- | --- |
| C-01 | A-07 | 家庭名称上限 100 字符（`StoreFamilyRequest.php:19`），31 字合法 | 改用例为 101 字超限 |
| C-02 | A-11 | 角色由创建邀请时 `role` 决定，`/families/join` 只收 `invite_code`（`JoinFamilyRequest.php`） | 改用例：邀请码指定角色 |
| C-03 | A-12 | 无效码 400、过期/已用 409；均为业务码 40001（`FamilyService.php:133-143`） | 调整状态码断言 |
| C-04 | A-27 | 转让给非成员返回 400/40001（`FamilyService.php:289-291`） | 调整预期为 400 |
| C-05 | L-02、L-18 | 账户、分类均无同名校验 | 确认是否允许同名；不允许则补校验 |
| C-06 | L-07 | 空账户删除为物理删除（`AccountController.php:109`），可同名重建 | 确认是否需要软删；改用例 |
| C-07 | L-25 | 未禁止未来日期，`occurred_at` 可晚于当前 | 确认；若需禁止补校验 |
| C-08 | L-31、L-34 | 仅支持 `period=YYYY-MM`，无 `from/to`；无 `sort` 参数（非法 sort 被忽略） | 改用例为按月筛选；确认排序需求 |
| C-09 | L-37 | 流水列表无 `summary` 汇总字段（仅 items/total/分页，`TransactionController.php:75-81`） | 改用例：汇总查报表接口 |
| C-10 | L-49 | 对已软删原流水退款返回 422「关联流水不存在」 | 调整预期为 422 |
| C-11 | L-51 | 跨家庭 `related_transaction_id` 422；路径用他家庭则 403 | 调整预期 |
| C-12 | L-56 | 幂等键作用域为 `user_id + key` 全局、无 TTL（`2026_01_01_000014...:20`） | 确认是否需要 TTL/按家庭隔离；调整用例 |
| C-13 | RC-11 | 对账 `note` 非必填、max 500（`ReconciliationRequest.php:27`） | 确认是否必填 |
| C-14 | RP-03 | 无占比字段；无 `/reports/categories`，分类数据嵌在 `monthly.by_category`（`ReportService.php:51-70`） | 改由前端计算占比；确认是否单独接口 |
| C-15 | RP-04 | 分类按精确 `category_id` 聚合，**不向父分类汇总** | 确认报表层级口径；需要则补汇总 |
| C-16 | RP-05 | 无 `/reports/members`，嵌在 `monthly.by_member`；字段 `income_cents/expense_cents`（`ReportService.php:72-89`） | 改用例字段与接口 |
| C-17 | RP-07 | 预算对比只返回已设预算项，无预算分类不出现；无占比字段 | 改用例预期 |
| C-18 | B-06 | 复制预算返回 200（非 201） | 调整预期 |
| C-19 | B-08 | 复制到已有月份时静默覆盖（`BudgetService.php:115-137`） | 确认覆盖策略并固化 |
| C-20 | B-18 | 可为归档分类新建/修改预算（`UpdateBudgetRequest.php:42-76` 未检查 `archived`） | 确认是否应拦截 |
| C-21 | B-19 | 预算 `amount_cents=0` 允许，`usage=null`（`UpdateBudgetRequest.php:26`、`BudgetService.php:67`） | 确认 0 的语义 |
| C-22 | E-05 | 金额字段为 `bigInteger`，无最大值校验；远超计划 DECIMAL(12,2) 范围 | 确认是否需要上限校验 |
| C-23 | E-11 | 存储名为 Laravel 随机哈希；`original_name` 直接写入 `varchar(255)`，无长度校验 | 补长度裁剪/校验，避免超长文件名导致 500 |
| C-24 | L-36 | 无附件删除接口；附件通过流水 `attachment_ids` 同步绑定/解绑；跨家庭 `file_id` 返回 422（非 404） | 调整用例与预期 |
| C-25 | P-01、A-06 | 无 `GET /families/current`；`GET /families` 返回数组（含 role），无 `member_count` | 改写请求与断言 |

### 5.3 仅需契约适配的差异（业务行为成立）

| 类别 | 涉及用例 | 适配内容 |
| --- | --- | --- |
| 路径/资源定位 | 大部分 | `/families/{family}/...`；预算/报表/上传传 `family_id`；对账在家庭路径下 |
| 金额单位 | 全部金额用例 | 元→分（如 100.00→10000）；`L-22` 改用整数/小数非法用例 |
| HTTP 状态 | A-22、A-29、P-05、P-18、B-06 | 删除/退出/复制返回 200 + `data:null` 或对象，非 204/201 |
| 响应字段 | A-01、A-16、P-08、RP-06、RC-01 | 无 `expires_in/is_new/member_count/alert_level/percentage`；对账返回 `transaction/computed_balance_cents/diff_cents/actual_balance_cents` |
| 筛选/分页 | L-32、L-33 | `period`、`page`、`per_page`（≤100）；`meta` 字段为顶层 `total/current_page/per_page/last_page` |
| 错误码 | E-12、E-14 | 统一 `{code,message,data}`；422 字段错误在 `data.errors`；无 `request_id` |
| 枚举值 | L-01 | 账户类型 `cash/bank/alipay/wechat/investment/other`（无 `ewallet`） |

> 逐条结论与说明见附录。

---

## 6. 优先执行清单

> 前提：先在具备 PHP 8.5 + Composer + MySQL（或 SQLite 跑单测）的环境完成 `composer install`、`cp .env.example .env`、`php artisan key:generate`、`php artisan migrate`、`php artisan serve`，并准备微信测试号或仅测试环境的登录造 token 方案。以下顺序按「先证明可用、再验证高风险、最后铺全量」排列。

### 6.1 第 0 批：环境与自带测试（不计入 201 条）

| 顺序 | 动作 | 通过标准 |
| --- | --- | --- |
| 0-1 | `composer install`（确认 PHP 8.5 依赖可解） | 生成 `vendor/` 无致命错误 |
| 0-2 | `php artisan migrate`（MySQL 8 与 SQLite 各一次） | 14 张表/索引创建成功，唯一约束生效 |
| 0-3 | `php artisan test` | 19 条 Feature（+1 Unit）结果如实记录；任一失败即作为阻塞缺陷 |
| 0-4 | `GET /api/v1/health` | 200，`{"code":0,"message":"ok","data":{"status":"ok"}}` |

### 6.2 第 1 批：冒烟（实际接口）

| 顺序 | 方法 | 路径 | 关键参数（整数分） | 预期 | 对应 |
| --- | --- | --- | --- | --- | --- |
| S1 | POST | `/api/v1/auth/login` | `{"code":"<wx code>"}`（或测试造 token） | 200，code 0，返回 token、families | A-01 |
| S2 | GET | `/api/v1/me` | Bearer | 200，用户与 families | A-03 |
| S3 | POST | `/api/v1/families` | `{"name":"张家账本"}` | 201，role=admin | A-06 |
| S4 | POST | `/api/v1/families/{fid}/invites` | `{"role":"bookkeeper"}` | 201，返回 code、expires_at | A-09 |
| S5 | POST | `/api/v1/families/join` | `{"invite_code":"..."}`（另一账号） | 200，role=bookkeeper | A-10 |
| S6 | GET | `/api/v1/families/{fid}/members` | — | 200，成员脱敏列表 | A-16 |
| S7 | POST | `/api/v1/families/{fid}/accounts` | `{"name":"现金","type":"cash","initial_balance_cents":100000}` | 201，余额 100000 | L-01 |
| S8 | POST | `/api/v1/families/{fid}/categories` | `{"type":"expense","name":"餐饮"}` | 201 | L-10 |
| S9 | POST | `/api/v1/families/{fid}/transactions` | `{"type":"expense","amount_cents":10000,"account_id":..,"category_id":..,"occurred_at":"2026-12-05T12:00:00+08:00"}` | 201，余额 90000 | L-19 |
| S10 | GET | `/api/v1/families/{fid}/transactions?period=2026-12` | — | 200，items/total/分页 | L-32 |
| S11 | PUT | `/api/v1/budgets` | `{"family_id":fid,"period":"2026-12","items":[{"scope":"total","amount_cents":500000},{"scope":"category","category_id":..,"amount_cents":150000}]}` | 200，items 含 used/usage/exceeded | B-01/B-02 |
| S12 | GET | `/api/v1/reports/monthly?family_id={fid}&period=2026-12` | — | 200，income/expense/balance、by_category、by_member | RP-01 |
| S13 | GET | `/api/v1/reports/budget-vs-actual?family_id={fid}&period=2026-12` | — | 200，items 含 actual_cents | RP-06 |
| S14 | POST | `/api/v1/families/{fid}/reconciliations` | `{"account_id":..,"actual_balance_cents":..,"occurred_at":"2026-12-31T23:59:59+08:00"}` | 201，diff 与 adjustment | RC-01 |

冒烟失败即停，先修通主链路再进入用例执行。

### 6.3 第 2 批：高风险疑似缺陷验证（最先做）

| 顺序 | 验证目标 | 最小验证步骤 | 用例 | 判定 |
| --- | --- | --- | --- | --- |
| H1 | 退款可超额 | 支出 10000 → 退款 10001；再退 20000 | L-46、L-47 | 若成功且余额虚增，提 S1 |
| H2 | 删除已退款支出 | 支出 10000 → 退款 3000 → 删除原支出 → 查报表/预算 | 新增（M-08） | 若出现负支出/负预算，提 S2 |
| H3 | 报表不含 adjustment | 对账产生 +1000 adjustment 后查月度报表 | RC-06、RP-09 | 与产品口径比对 |
| H4 | 跨家庭 403/404 | X1 用 F1 family_id 访问流水/报表/预算 | P-40~P-42、E-13 | 记录实际状态与 message |
| H5 | 并发互降管理员 | 两管理员同时 PATCH 对方为 member | A-32 | 是否产生 0 管理员 |
| H6 | 并发对账 | 同账户并发相同 actual 对账两次 | RC-10 | 是否重复 adjustment |
| H7 | 并发同幂等键 | 两请求同 `Idempotency-Key` | L-54 | 是否 500 |
| H8 | 并发预算写入 | 同时 PUT 同月总预算 | B-20 | 是否 500 或双行 |
| H9 | 三级分类 | 创建父→子→孙 | L-13 | 是否被拦截 |
| H10 | 附件 URL | 上传后访问返回 url；未登录访问 | E-07、L-36 | 可否访问、是否鉴权 |

### 6.4 第 3 批：P0 主链路与权限（按实际契约改写后执行）

| 分组 | 用例（按修改后预期执行） | 说明 |
| --- | --- | --- |
| 认证与家庭 | A-01~A-03、A-06、A-09~A-10、A-17、A-20~A-30 | A-05 缺失跳过；A-04 用造数；A-01/A-02 需微信测试号 |
| 权限矩阵 | P-01~P-04、P-06~P-08、P-14~P-17、P-19~P-21、P-24~P-25、P-27~P-39、P-43~P-45 | P-22/P-23 按产品确认结果调整 |
| 越权与跨家庭 | P-40~P-42、RC-05、RP-14 | 先记录 403 实际行为，再定基线 |
| 账本主链路 | L-09、L-14、L-19~L-21、L-23~L-24、L-27~L-30、L-32~L-33、L-38~L-42、L-44、L-45、L-48、L-52~L-53 | 金额改分；L-38 按单行转账验证 |
| 对账 | RC-01、RC-02、RC-04、RC-07~RC-09、RC-13 | RC-03/06/10 见高风险 |
| 预算 | B-01~B-05、B-11~B-17 | B-09/B-10 待告警口径确认 |
| 报表 | RP-01、RP-02、RP-06、RP-08、RP-10~RP-13 | RP-03~07 待字段/口径确认 |
| 边界 | E-01、E-02、E-04、E-08、E-09、E-12、E-15、E-17 | E-15 需并发工具 |

### 6.5 第 4 批：其余 P1/P2

在第 3 批通过后，执行附录中标注「对齐/差异」的其余 P1、P2 用例；「缺失」用例等待功能补齐或产品裁剪；`RP-16` 待有性能基线与数据后执行。

---

## 7. 建议补充的用例（实现暴露的新边界）

以下场景原 201 条未覆盖，建议在环境可用后补入测试计划：

1. 删除/改小已被退款的支出后，报表与预算是否出现负值；修改退款金额超过原支出。
2. 已存在流水的分类修改 `type`（`UpdateCategoryRequest.php:53-64` 仅在有子分类时禁止），检查历史流水统计与分类类型是否一致。
3. 家庭解散（`DELETE /families/{id}`）级联清理与并发访问；解散后旧 token 访问资源的表现。
4. 多家庭用户（若确认支持）在不同家庭间切换时，`family_id` 参数越权、幂等键跨家庭复用（`requestHash` 含 family_id，同 key 跨家庭会 409）。
5. 对账 `occurred_at` 为过去时点、月末边界、同账户多时点对账后的余额计算。
6. 归档账户/归档分类在 `UpdateTransactionRequest` 中仅改备注/金额时的校验行为（当前只校验被修改的 `account_id/category_id`）。
7. 上传返回 URL 的访问控制、签名有效期、附件与流水的权限解绑。
8. 邀请码角色为 admin 的邀请加入后的权限生效与审计。
9. 同一账号重复登录产生多 token、token 永不失效下的风险。
10. 流水筛选 `account_id` 命中转入腿（`to_account_id`）时的展示口径与合计。

---

## 8. 建议的下一步

1. 产品/后端确认第 5.1、5.2 节中的口径项（建议优先：M-01 退款上限、M-02 调整是否入报表、M-03 跨家庭状态码、M-13 多家庭、M-14 bookkeeper 权限、M-10 预算提示归属、RC-03 零差异记录）。
2. 准备 PHP 8.5 + Composer + MySQL 8 测试环境与微信测试号；先跑通 `php artisan test` 与 6.2 冒烟。
3. 按 6.3 顺序验证 10 项高风险点，再按 6.4 执行 P0。
4. 后端补齐或裁剪缺失功能（登出、导出、对账历史、限流），同步修订测试计划 v0.2 的路径、金额单位、状态码与字段。

---

## 附录：201 条用例逐条对照表

状态定义：**对齐**＝实现已有对应能力，仅需按实际契约（路径/字段/整数分/HTTP 状态）调整请求与断言后即可执行；**差异**＝实现存在但行为、口径、状态码或字段与用例预期不一致，需确认改预期或登记缺陷；**缺失**＝当前后端无对应接口或能力，无法执行；**阻塞**＝依赖运行环境或造数，当前无法执行。全部用例同时受第 4 节环境限制阻塞，本表不再逐行重复。

### A. 登录与家庭（AUTH，32 条）

对齐 15 ｜ 差异 16 ｜ 缺失 1 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| A-01 | 差异 | 登录路径为 POST /auth/login；响应含 token/families，无 expires_in、is_new；需配置微信凭据 |
| A-02 | 差异 | 微信 errcode 返回 400/40001，非 401；需微信接口可达 |
| A-03 | 对齐 | 401 + code 10003 + 统一响应体；响应无 request_id |
| A-04 | 差异 | Sanctum expiration=null，token 默认永不过期；需手工写 expires_at 构造 |
| A-05 | 缺失 | 未实现退出登录/吊销 token 接口 |
| A-06 | 差异 | 201 返回 id/name/owner_id/role；无 member_count、无当前角色字段拆分 |
| A-07 | 差异 | 名称必填、上限 100 字符；31 字属合法长度，不返回 422 |
| A-08 | 差异 | 未限制一人一家庭，可重复 POST /families 创建多个家庭 |
| A-09 | 对齐 | 201，code 8 位、role 必填、默认 7 天、一次性使用；无剩余次数字段 |
| A-10 | 对齐 | 200，data.family + data.role；成员数为 +1 |
| A-11 | 差异 | 角色由生成邀请码时指定，/families/join 仅接收 invite_code，不接收 role |
| A-12 | 差异 | 无效码 400、过期/已用 409，统一 code 40001；非 422 |
| A-13 | 差异 | 邀请码与家庭强绑定；但实现允许一人同时加入多个家庭 |
| A-14 | 对齐 | 已是成员返回 409/40001，邀请码不被消耗 |
| A-15 | 差异 | 未拦截已在他家庭用户加入 F1（多家庭成员身份允许） |
| A-16 | 差异 | 成员列表返回 user_id/name/avatar/phone/role/joined_at/is_owner；含 phone，无 openid |
| A-17 | 对齐 | 非成员 403 + code 30001，不返回成员数据 |
| A-18 | 差异 | 改角色成功；但 updateMemberRole 未写 audit_logs |
| A-19 | 对齐 | 改角色即时生效（每次请求查库鉴权） |
| A-20 | 对齐 | 创建者降级 409/40001；创建者必须保留 admin |
| A-21 | 对齐 | 最后一名管理员降级 409/40001 |
| A-22 | 差异 | 移除成功但 HTTP 200（非 204）；旧 token 随后 403；历史流水保留 |
| A-23 | 对齐 | 最后一名管理员移除 409 |
| A-24 | 对齐 | 移除创建者 409/40001 |
| A-25 | 对齐 | 创建者退出 409/40001 |
| A-26 | 对齐 | 200；目标升 admin、旧创建者保留 admin、写 family.transfer 审计 |
| A-27 | 差异 | 目标非成员返回 400/40001，非 404 |
| A-28 | 对齐 | 非创建者转让 403/30001 |
| A-29 | 差异 | 退出成功但 HTTP 200（非 204）；历史流水与余额保留 |
| A-30 | 对齐 | 退出后访问家庭资源 403 |
| A-31 | 对齐 | 创建者/最后管理员退出 409；额外提供 DELETE /families/{id} 解散家庭 |
| A-32 | 差异 | updateMemberRole 无事务与行锁，并发互相降级存在 0 管理员风险 |

### B. 权限与越权（PERM，45 条）

对齐 31 ｜ 差异 11 ｜ 缺失 3 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| P-01 | 差异 | 无 /families/current；以 GET /families 或 /me 返回家庭与 role |
| P-02 | 对齐 | GET /families/{id}/transactions 与 /reports/monthly?family_id&period |
| P-03 | 对齐 | 201；金额字段为整数分 amount_cents |
| P-04 | 对齐 | PATCH amount_cents；管理员可改他人记录并写审计 |
| P-05 | 差异 | 删除成功返回 200（非 204）；软删除生效 |
| P-06 | 对齐 | 200；写 transaction.update 审计；created_by 不变 |
| P-07 | 对齐 | 200；软删除 + transaction.delete 审计 |
| P-08 | 对齐 | 201；须传 occurred_at、actual_balance_cents；admin only |
| P-09 | 差异 | 无 /archive；归档用 PATCH archived=true；删除空账户 200 |
| P-10 | 差异 | 两级层级未强制（无 level 校验），类型一致性有校验 |
| P-11 | 对齐 | PUT /budgets，body 为 family_id+period+items |
| P-12 | 差异 | 邀请/改角色/移除可用；移除返回 200，改角色无审计 |
| P-13 | 缺失 | 未实现导出接口 |
| P-14 | 对齐 | bookkeeper 可读家庭与成员；写管理 403 |
| P-15 | 对齐 | bookkeeper 可读流水与报表 |
| P-16 | 对齐 | bookkeeper 可新增流水 |
| P-17 | 对齐 | bookkeeper 可改本人 created_by 记录 |
| P-18 | 差异 | 删除成功返回 200（非 204） |
| P-19 | 对齐 | 改他人流水 403/30001 |
| P-20 | 对齐 | 删他人流水 403/30001 |
| P-21 | 对齐 | 对账 403/30001 |
| P-22 | 差异 | 账户管理仅 admin；bookkeeper 返回 403 |
| P-23 | 差异 | 分类管理仅 admin；bookkeeper 返回 403 |
| P-24 | 对齐 | 预算设置 403/30001 |
| P-25 | 对齐 | 邀请、改角色、移除、转让均 403 |
| P-26 | 缺失 | 无导出接口，无法验证 bookkeeper 导出 |
| P-27 | 对齐 | member 可读家庭与成员 |
| P-28 | 对齐 | member 可读流水与报表 |
| P-29 | 对齐 | 新增流水 403 |
| P-30 | 对齐 | member 改本人流水 403（Policy 仅 admin/bookkeeper） |
| P-31 | 对齐 | member 删本人流水 403 |
| P-32 | 对齐 | member 改他人流水 403 |
| P-33 | 对齐 | member 删他人流水 403 |
| P-34 | 对齐 | 对账 403 |
| P-35 | 对齐 | 账户管理 403 |
| P-36 | 对齐 | 分类管理 403 |
| P-37 | 对齐 | 预算设置 403 |
| P-38 | 对齐 | 成员管理 403 |
| P-39 | 缺失 | 无导出接口 |
| P-40 | 差异 | 跨家庭按 /families/F1/... 访问返回 403（非 404），暴露家庭存在性；仅不泄露流水字段 |
| P-41 | 差异 | 跨家庭改删 403；若用自家家庭路径+他家流水 ID 则 404 |
| P-42 | 差异 | 跨家庭对账/预算/报表均 403（非 404） |
| P-43 | 对齐 | 路由家庭优先；created_by/角色取 token 上下文；member_id 允许指派家庭成员 |
| P-44 | 对齐 | 无缓存，降级后下一次请求即 403 |
| P-45 | 对齐 | 移除后旧 token 403；重新加入按新邀请角色 |

### C. 账本（LEDGER，56 条）

对齐 34 ｜ 差异 22 ｜ 缺失 0 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| L-01 | 差异 | 创建 201；金额为整数分；账户类型枚举为 cash/bank/alipay/wechat/investment/other |
| L-02 | 差异 | 空名/超长 422；同家庭重名未拦截 |
| L-03 | 对齐 | PATCH initial_balance_cents 后 current_balance_cents 重算 |
| L-04 | 差异 | 无 /archive；用 PATCH archived=true；账户列表默认含归档（需 archived=0 过滤） |
| L-05 | 对齐 | 归档账户发起流水/转账 422「账户已归档」 |
| L-06 | 对齐 | 归档后历史流水可查、报表仍计入 |
| L-07 | 差异 | 空账户为物理删除（非软删除），删除后同名可重建 |
| L-08 | 对齐 | 存在流水（含软删）引用返回 409，提示归档 |
| L-09 | 对齐 | 余额 = 初始 + 收支/转账/退款/调整；按整数分断言 |
| L-10 | 对齐 | 201；无 level 字段返回 |
| L-11 | 对齐 | 201；parent_id 支持二级 |
| L-12 | 对齐 | 父分类类型不一致 422 |
| L-13 | 差异 | 未限制最多两级，可创建三级分类 |
| L-14 | 对齐 | 分类类型与流水类型不匹配 422 |
| L-15 | 对齐 | 被流水/子分类/预算引用时 409 |
| L-16 | 对齐 | PATCH archived=true；新流水选归档分类 422，历史保留 |
| L-17 | 对齐 | 父分类按家庭查询，跨家庭 422「父分类不存在」 |
| L-18 | 差异 | 分类无同名校验，允许同名 |
| L-19 | 对齐 | 201；created_by=B1；余额与支出同步 |
| L-20 | 对齐 | 201；收入按分类类型校验 |
| L-21 | 对齐 | 金额 0 与负数 422 |
| L-22 | 差异 | 接口仅接受整数分；100.5/100.55/100.555 均 422，需改写用例 |
| L-23 | 对齐 | 缺字段 422，data.errors 字段级错误 |
| L-24 | 对齐 | occurred_at 补记 11 月，归入 11 月报表 |
| L-25 | 差异 | 未禁止未来日期，未来 occurred_at 可创建 |
| L-26 | 差异 | 改金额成功并重算；本人改本人不写审计（仅管理员改他人写） |
| L-27 | 对齐 | 改 account_id 后余额按新账户重算 |
| L-28 | 对齐 | 改 category_id 后分类预算与占比同步 |
| L-29 | 差异 | 软删除生效；表无 deleted_by 字段（仅 updated_by） |
| L-30 | 对齐 | member 可看详情与附件；无 openid；含成员姓名 |
| L-31 | 差异 | 仅支持 period=YYYY-MM，无 from/to 日期区间 |
| L-32 | 对齐 | 支持 account_id/category_id/member_id/type 组合；账户筛选含 to_account_id |
| L-33 | 对齐 | per_page 默认 20、>100 返回 422；meta 含 total/current_page/last_page |
| L-34 | 差异 | 不支持 sort 参数，非法 sort 被忽略而非 422 |
| L-35 | 对齐 | keyword 对 note 做 LIKE 参数化查询 |
| L-36 | 差异 | 可上传并随流水 attachment_ids 绑定；无独立附件删除接口；跨家庭 file_id 422；返回 URL 可访问性待验证 |
| L-37 | 差异 | 列表仅 items/total/分页，无 summary 汇总；汇总需查 /reports/monthly |
| L-38 | 差异 | 转账为单行记录（account_id+to_account_id），非两条关联腿；余额计算正确 |
| L-39 | 对齐 | 转出转入相同 422 |
| L-40 | 对齐 | 金额 0/负数 422 |
| L-41 | 对齐 | 转账不计入报表、预算、分类占比 |
| L-42 | 对齐 | 归档账户参与转账 422 |
| L-43 | 对齐 | 软删转账后两账户余额恢复 |
| L-44 | 对齐 | PATCH amount_cents，两账户差额同步增减 |
| L-45 | 差异 | 退款建单成功并继承分类、净支出/余额正确；原流水无已退金额/退款状态字段 |
| L-46 | 差异 | 未校验退款不得超过原支出剩余可退金额 |
| L-47 | 差异 | 未累计退款上限，无全额退款状态 |
| L-48 | 对齐 | 退款按负支出冲减分类/预算/报表 |
| L-49 | 差异 | 关联已软删原流水返回 422「关联流水不存在」，非 409/404 |
| L-50 | 对齐 | 退款只能关联 expense，不能对退款再退款 422 |
| L-51 | 差异 | 跨家庭引用返回 422；路径用他家家庭则 403 |
| L-52 | 对齐 | 首次 201，重放 200 且同 id，DB 仅 1 条 |
| L-53 | 对齐 | 同 key 不同参数 409/40001 |
| L-54 | 差异 | 有唯一索引但无并发冲突捕获，并发同 key 可能 500 |
| L-55 | 对齐 | 无 Idempotency-Key 时不去重 |
| L-56 | 差异 | 作用域为 user_id+key 全局；无 TTL/过期清理 |

### D. 对账（RECON，13 条）

对齐 6 ｜ 差异 6 ｜ 缺失 1 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| RC-01 | 对齐 | 201；occurred_at 必填；正差生成正数 adjustment 流水并写审计 |
| RC-02 | 对齐 | 负差生成负数 adjustment 流水，余额与支出同步 |
| RC-03 | 差异 | 差额为 0 返回 409/40001，且不保存对账记录 |
| RC-04 | 对齐 | bookkeeper/member 对账 403 |
| RC-05 | 差异 | 跨家庭对账 403（非 404） |
| RC-06 | 差异 | 月度报表 whereIn 仅 income/expense/refund，adjustment 不计入收入/支出/结余 |
| RC-07 | 对齐 | 预算 used 仅统计 expense/refund，adjustment 不计入 |
| RC-08 | 差异 | 重复对账差额 0 返回 409；不重复生成 adjustment 的语义成立 |
| RC-09 | 对齐 | 归档账户未禁止对账 |
| RC-10 | 差异 | 无锁/幂等，并发对账可能重复生成 adjustment |
| RC-11 | 差异 | note 非必填，max:500 |
| RC-12 | 缺失 | 无对账历史查询接口，也无对账记录表（仅 adjustment 流水与 audit_logs） |
| RC-13 | 对齐 | 0.01 差额可生成；actual=0/负数可处理 |

### E. 预算（BUDGET，21 条）

对齐 12 ｜ 差异 9 ｜ 缺失 0 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| B-01 | 差异 | PUT 200 返回 items；无 alert_level；usage 为 0-1 比率，非百分比 |
| B-02 | 对齐 | 分类预算独立返回，used 按分类净支出 |
| B-03 | 对齐 | total 与 category 互不校验、相互独立 |
| B-04 | 对齐 | updateOrCreate upsert，200 且单行 |
| B-05 | 对齐 | DB 唯一(family_id,period,scope,category_id) + upsert |
| B-06 | 差异 | 复制成功但返回 200（非 201）；源数据不变 |
| B-07 | 对齐 | 空源返回 200 + 空 items，不报 500 |
| B-08 | 差异 | 目标月份已有预算时静默覆盖（非 409） |
| B-09 | 差异 | 仅有 usage 比率，无 80% 提示/告警字段 |
| B-10 | 差异 | usage=0.8 时无 warning/alert 字段 |
| B-11 | 差异 | exceeded 判定为 used > amount，100% 时 false；无达标提示 |
| B-12 | 对齐 | 101% 时 exceeded=true，remaining 为负 |
| B-13 | 对齐 | 转账不计入预算已用 |
| B-14 | 对齐 | 收入不计入预算已用 |
| B-15 | 对齐 | 退款冲减分类与总预算 used |
| B-16 | 对齐 | adjustment 不计入预算 |
| B-17 | 对齐 | 按 occurred_at 与 period 月范围归属 |
| B-18 | 差异 | 可为归档分类新建/修改预算，未拦截 |
| B-19 | 差异 | amount_cents=0 允许（usage=null）；负数 422 |
| B-20 | 差异 | 唯一约束存在，但并发 upsert 冲突未捕获可能 500 |
| B-21 | 对齐 | 无预算返回 200 + 空 items |

### F. 报表（REPORT，16 条）

对齐 8 ｜ 差异 6 ｜ 缺失 1 ｜ 阻塞 1

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| RP-01 | 对齐 | income_cents/expense_cents/balance_cents 返回，口径与流水一致 |
| RP-02 | 对齐 | monthRange 按 Asia/Shanghai 月初至月末闭区间 |
| RP-03 | 差异 | 无占比字段；无 /reports/categories，分类数据在 monthly.by_category |
| RP-04 | 差异 | 分类按精确 category_id 聚合，未向父分类汇总 |
| RP-05 | 差异 | 无 /reports/members；monthly.by_member 字段为 income_cents/expense_cents |
| RP-06 | 对齐 | /reports/budget-vs-actual 返回逐条预算与实际 |
| RP-07 | 差异 | 仅返回已设预算项，无预算分类不返回；无占比字段 |
| RP-08 | 对齐 | 支出按 expense-refund 净额 |
| RP-09 | 差异 | adjustment 不计入月度报表（与用例预期相反） |
| RP-10 | 对齐 | 转账不计入收入、支出、分类 |
| RP-11 | 对齐 | 软删除流水被全局作用域排除 |
| RP-12 | 对齐 | 归档账户历史流水仍统计 |
| RP-13 | 对齐 | 空月份返回 0 与空 by_category/by_member |
| RP-14 | 差异 | 跨家庭报表 403（非 404），不返回 F1 数据 |
| RP-15 | 缺失 | 无导出功能 |
| RP-16 | 阻塞 | 需运行环境与造数，当前无法执行 |

### G. 边界与非功能（EDGE，18 条）

对齐 10 ｜ 差异 7 ｜ 缺失 1 ｜ 阻塞 0

| 编号 | 状态 | 静态对照结论与实现差异 |
| --- | --- | --- |
| E-01 | 对齐 | 23:59:59 归当月（需运行验证 endOfMonth 边界） |
| E-02 | 对齐 | 次日 00:00:00 归次月 |
| E-03 | 差异 | DB 存应用时区(Asia/Shanghai)本地时间，非 UTC；输出 ISO8601 +08:00 |
| E-04 | 对齐 | 整数分无浮点尾差；用例需改为分 |
| E-05 | 差异 | bigInteger 无上限校验，超大金额可落库，不返回 422 |
| E-06 | 对齐 | integer 校验拒绝 1e3/1,000；TrimStrings 处理首尾空格 |
| E-07 | 差异 | 上传成功返回 file_id/url/mime/size/original_name；local 私有盘 URL 可达性待验证 |
| E-08 | 对齐 | mimetypes 白名单拒绝 exe/svg/html，422 |
| E-09 | 对齐 | max:10240KB；10MB 通过，10MB+1 返回 422（非 413） |
| E-10 | 对齐 | 按内容 MIME 校验，改扩展名/伪造头应被拒绝 |
| E-11 | 差异 | 存储文件名随机哈希；original_name 无长度校验，超长可能触发 DB 错误 |
| E-12 | 差异 | 错误体统一为 code/message/data，缺 request_id；状态码 401/403/404/409/422 可用 |
| E-13 | 差异 | 资源不存在 404，跨家庭 403，可通过状态差异区分 |
| E-14 | 对齐 | 422 返回 data.errors 全字段；缺 request_id |
| E-15 | 对齐 | 流水追加式写入，余额按聚合计算，无丢失更新；需并发实测 |
| E-16 | 缺失 | 路由未配置 throttle/限流 |
| E-17 | 对齐 | keyword 参数化；page min:1；sort 不支持（忽略而非 422） |
| E-18 | 差异 | 登录/流水响应不返回 session_key/openid；成员列表与 /me 返回 phone 字段 |

