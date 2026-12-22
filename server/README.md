# 家族记账系统（Family Finance）

微信小程序 + Laravel 11 API 后端 MVP（方案文档 M1–M3：认证与家庭、账本、预算与报表）。采用模块化目录 `app/Modules`，统一 `/api/v1` 前缀与统一响应结构，金额一律使用整数分，时间输出 ISO8601（`+08:00`）。

## 环境要求

- PHP **8.5**（`composer.json` 为 `"php": "^8.5"`，`config.platform.php` 为 `"8.5"`）
- Composer 2.x
- MySQL **5.7.8+**（最低 5.7.x；`JSON` 列要求 5.7.8+）或 **MySQL 8.x**；本地也可用 SQLite 跑测试
- 微信小程序 AppID / AppSecret（本地可留空，未配置时登录接口返回明确业务错误）

> 注意：Laravel 11 官方声明支持 PHP >= 8.2；本项目按要求固定 PHP 8.5，首次 `composer install` 如遇依赖对 8.5 的兼容限制，请以实际安装报错为准评估，不要自行降级 PHP 约束。

### MySQL 版本兼容性

- 兼容范围：MySQL 5.7.8+ 与 8.x。**推荐使用 MySQL 8.0 或 8.4 LTS**；MySQL 5.7 已于 2023-10-21 EOL，仅建议遗留环境过渡使用。
- 字符集固定为 `utf8mb4` + `utf8mb4_unicode_ci`（见 `config/database.php`），不使用 MySQL 8.0 的 0900 系列默认排序规则（5.7 不支持）。
- 迁移与查询未使用 5.7 不支持的语法（CHECK 约束、表达式默认值、函数索引、不可见列、`RENAME COLUMN`、窗口函数、CTE、`JSON_TABLE`、`FOR SHARE`、`SKIP LOCKED`、`NOWAIT` 等）；`GROUP BY` 查询兼容 `ONLY_FULL_GROUP_BY`。
- 5.7 需使用 InnoDB `DYNAMIC` 行格式并开启 `innodb_large_prefix`（5.7.7+ 默认开启），所有 utf8mb4 索引均在 3072 字节限制内。
- 5.7 与 8.x 在默认排序规则、`TIMESTAMP` 隐式默认行为和默认认证插件上存在差异；5.7 环境建议在 `my.cnf` 显式设置 `utf8mb4_unicode_ci`、`explicit_defaults_for_timestamp = 1` 与 `default-time-zone = '+08:00'`（8.0+ 的 `explicit_defaults_for_timestamp` 默认已为 ON，时区仍需按部署环境确认）。

## 本地启动

```bash
# 1. 安装依赖（生成 vendor/ 并执行 package:discover）
composer install

# 2. 创建环境配置并填写数据库 / 微信凭据（微信可留空）
cp .env.example .env
# 同时填写初始管理员凭证（不写入代码）：
# ADMIN_NAME=平台管理员
# ADMIN_EMAIL=ops@example.com
# ADMIN_PASSWORD=<至少 8 位的强密码>

# 3. 生成应用密钥
php artisan key:generate

# 4. 执行迁移（创建全部业务表，不含种子数据）
php artisan migrate

# 5. 创建初始运营端管理员（凭证来自 .env；也可用 --name / --email / --password 覆盖）
php artisan admin:create

# 6. 启动本地开发服务
php artisan serve
```

启动后访问：

- 成员端：`http://127.0.0.1:8000/portal`
- 运营端：`http://127.0.0.1:8000/admin`
- API：`http://127.0.0.1:8000/api/v1/*`（保持不变）

健康检查：

```bash
curl http://127.0.0.1:8000/api/v1/health
# {"code":0,"message":"ok","data":{"status":"ok"}}
```

运行测试：

```bash
php artisan test
```

> 验证说明：本次改动的验证环境为 Debian 13 沙箱，仅有 PHP 8.4.29（未安装 PHP 8.5），使用 `composer install --ignore-platform-req=php` 安装依赖，并在 SQLite 内存库上执行了 Feature 测试：新增 `PortalWebTest` / `AdminWebTest` 共 25 个用例全部通过；PHP 8.5 运行时与 MySQL 5.7 实库未在本环境验证。原有 `ReviewFixesTest` 第 125 行对“将单笔退款从 3000 分改为 8000 分”的断言为 422，但按当前校验口径（累计退款排除当前编辑流水，8000 ≤ 原支出 10000）应允许，该用例为既有失败项，本次未改动既有业务逻辑与既有测试。

## Web 端（Blade 服务端渲染）

两个 Web 端均使用 Blade 服务端渲染与 `public/css/app.css` 静态样式（白底 + 单一墨绿主色，响应式，无 Node 构建），复用现有 Service（`FamilyService`、`LedgerService`、`TransactionService`、`BudgetService`、`ReportService`）与 Policy（`FamilyPolicy`、`TransactionPolicy`），不重复业务逻辑。

- 成员端 `/portal`：`web` session guard（复用 `users` 表，邮箱 + 密码注册/登录/退出，`password` 字段哈希存储）。
- 运营端 `/admin`：独立 `admins` 表 + `admin` session guard，账目只读，不提供任何账目写操作；可维护系统公告（`/admin/announcements`），写操作记录审计日志（`admin_id`）。
- 两套守卫完全隔离：成员端路由使用 `auth:web`，运营端路由使用 `auth:admin`；未登录分别跳转 `/portal/login` 与 `/admin/login`。
- 安全：全部表单带 CSRF；登录/注册限流（成员登录与运营登录各 5 次/分钟/IP+邮箱，注册 10 次/分钟/IP）；密码使用 Laravel `hashed` cast 哈希；权限沿用成员身份 + Policy 双层校验；Web 异常统一渲染中文错误页/提示，不暴露堆栈与内部路径。
- 金额：页面以“元”录入与展示（如 `12.50`），通过 `App\Support\Money` 精确转换为整数分后进入既有 Service；数据库与 API 仍全部使用整数分。

### 成员端路由（前缀 `/portal`，名称前缀 `portal.`）

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/login` | 游客 | 登录页 |
| POST | `/login` | 游客 | 邮箱 + 密码登录（限流） |
| GET | `/register` | 游客 | 注册页 |
| POST | `/register` | 游客 | 注册并登录（邮箱唯一，密码 ≥ 8 位） |
| POST | `/logout` | 登录用户 | 退出登录 |
| GET | `/` | 登录用户 | 无家庭时显示“创建家庭/凭邀请码加入”；有家庭则跳转到家庭看板 |
| POST | `/families` | 登录用户 | 创建家庭 |
| POST | `/families/join` | 登录用户 | 凭邀请码加入家庭 |
| GET | `/profile` | 登录用户 | 个人资料页 |
| PUT | `/profile` | 登录用户 | 修改姓名与邮箱 |
| PUT | `/password` | 登录用户 | 校验当前密码后修改密码 |
| GET | `/families/{family}` | 家庭成员 | 看板：本月收入/支出/结余、预算使用、账户余额、最近流水、最新 3 条公告 |
| GET | `/announcements` | 登录用户 | 系统公告列表（全员公告 + 所属家庭公告） |
| GET | `/announcements/{announcement}` | 登录用户 | 公告详情（仅已发布且对所属家庭可见） |
| GET | `/families/{family}/transactions` | 家庭成员 | 流水列表与筛选（周期/类型/分类/账户/成员/备注） |
| GET | `/families/{family}/transactions/create` | admin/bookkeeper | 新增流水表单 |
| POST | `/families/{family}/transactions` | admin/bookkeeper | 创建流水 |
| GET | `/families/{family}/transactions/{transaction}/edit` | admin 或本人 bookkeeper | 编辑流水表单 |
| PUT | `/families/{family}/transactions/{transaction}` | admin 或本人 bookkeeper | 更新流水 |
| DELETE | `/families/{family}/transactions/{transaction}` | admin 或本人 bookkeeper | 删除流水（软删除） |
| GET | `/families/{family}/accounts` | 家庭成员 | 账户列表 |
| POST / PUT / DELETE | `/families/{family}/accounts[/{account}]` | admin | 新增/编辑/删除账户（含归档） |
| GET | `/families/{family}/categories` | 家庭成员 | 分类列表 |
| POST / PUT / DELETE | `/families/{family}/categories[/{category}]` | admin | 新增/编辑/删除分类（含归档） |
| GET | `/families/{family}/budgets` | 家庭成员 | 预算页（总预算/分类预算/执行情况/复制） |
| PUT | `/families/{family}/budgets` | admin | 保存预算 |
| POST | `/families/{family}/budgets/copy` | admin | 复制预算 |
| GET | `/families/{family}/reports/monthly` | 家庭成员 | 月度报表（收入/支出/结余、按分类、按成员） |
| GET | `/families/{family}/reports/budget-vs-actual` | 家庭成员 | 预算 vs 实际 |
| GET | `/families/{family}/members` | 家庭成员 | 成员列表（管理员可见邀请码与操作） |
| POST | `/families/{family}/invites` | admin | 生成邀请码 |
| PATCH | `/families/{family}/members/{userId}` | admin | 修改成员角色 |
| DELETE | `/families/{family}/members/{userId}` | admin | 移除成员 |
| POST | `/families/{family}/transfer` | 创建者 | 转让创建者身份 |

### 运营端路由（前缀 `/admin`，名称前缀 `admin.`，账目只读）

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/login` | 游客 | 运营端登录页 |
| POST | `/login` | 游客 | 邮箱 + 密码登录（限流） |
| POST | `/logout` | 管理员 | 退出登录 |
| GET | `/` | 管理员 | 看板统计：用户数、家庭数、流水数、本月收入/支出/结余 |
| GET | `/families` | 管理员 | 家庭列表，`q` 搜索家庭名称/创建者姓名/邮箱 |
| GET | `/families/{family}` | 管理员 | 家庭详情（成员、账户、统计、最近流水） |
| GET | `/users` | 管理员 | 用户列表，`q` 搜索姓名/邮箱/手机号 |
| GET | `/users/{user}` | 管理员 | 用户详情（所属家庭与角色、流水统计、最近流水） |
| GET | `/announcements` | 管理员 | 系统公告列表，筛选 `status`、`scope`、`family_id`、`q` |
| GET | `/announcements/create` | 管理员 | 新建公告表单 |
| POST | `/announcements` | 管理员 | 创建公告（默认草稿） |
| GET | `/announcements/{announcement}/edit` | 管理员 | 编辑公告表单 |
| PUT | `/announcements/{announcement}` | 管理员 | 更新公告标题/内容/可见范围 |
| POST | `/announcements/{announcement}/publish` | 管理员 | 发布公告并写入 `published_at` |
| POST | `/announcements/{announcement}/unpublish` | 管理员 | 下架公告并置回 `draft` |
| DELETE | `/announcements/{announcement}` | 管理员 | 删除公告 |
| GET | `/audit-logs` | 管理员 | 审计日志列表，筛选 `family_id`、`user_id`、`action`、`date_from`、`date_to`（含运营端公告操作） |

### 初始管理员

- 提供 Artisan 命令 `php artisan admin:create`：默认读取 `.env` 的 `ADMIN_NAME`、`ADMIN_EMAIL`、`ADMIN_PASSWORD`（密码至少 8 位），也支持 `--name=`、`--email=`、`--password=` 临时覆盖；相同邮箱会更新名称与密码（便于重置）。
- 代码、种子与 `.env.example` 中均不写死密码；`admins` 表由迁移 `2026_01_02_000002_create_admins_table.php` 创建，`users.email` 唯一列与 `users.password` 由 `2026_01_02_000001_add_email_to_users_table.php` 按需补齐。

## 统一约定

### 响应格式

```json
{"code": 0, "message": "ok", "data": {}}
```

### 错误码

| code | 含义 | 典型 HTTP 状态 |
| --- | --- | --- |
| 0 | 成功 | 200 / 201 |
| 10001 | 参数校验失败 | 422 |
| 10003 | 未登录 / 登录失效 | 401 |
| 20001 | 资源不存在 | 404 |
| 30001 | 无权限（非家庭成员 / 角色不足） | 403 |
| 40001 | 业务规则冲突（最后一名管理员、删除被引用、邀请码失效、未配置微信等） | 400 / 409 / 501 |
| 50000 | 服务器内部错误 | 500 |

> `405 Method Not Allowed` 返回 HTTP 405，业务码沿用 `40001`（与现有客户端兼容）。

### 金额与时间

- 所有金额字段均为**整数分**（`*_cents`），不使用浮点数。
- 时间字段输出 ISO8601 带时区偏移（`+08:00`），应用时区默认 `Asia/Shanghai`。
- 请求中的 `occurred_at` 可传 ISO8601 或 `Y-m-d H:i:s`。

### 鉴权与角色

- 使用 Laravel Sanctum（`auth:sanctum`），登录后携带 `Authorization: Bearer <token>`。
- 双层校验：**FormRequest::authorize()** 校验登录用户是否为该家庭成员；**Policy**（`FamilyPolicy` / `TransactionPolicy`）校验角色与资源归属。控制器在策略校验前再次调用 `FamilyAccess::memberOrFail()`，确保所有家庭维度接口先校验成员身份。
- 角色权限：

| 能力 | admin | bookkeeper | member |
| --- | --- | --- | --- |
| 查看家庭/成员/账户/分类/流水/预算/报表 | ✅ | ✅ | ✅ |
| 创建/修改/删除账户、分类 | ✅ | ❌ | ❌ |
| 创建流水 | ✅ | ✅ | ❌ |
| 修改/删除流水 | ✅（他人记录写 audit_log） | 仅本人创建的记录 | ❌ |
| 对账、预算设置/复制、邀请、成员管理、转让/解散 | ✅（转让/解散仅创建者） | ❌ | ❌ |
| 上传附件 | ✅ | ✅ | ❌ |

### 关键业务规则

- **管理员保护**：家庭至少保留一名管理员，最后一名管理员不可降级/移除；创建者不可被移除，不可退出，仅创建者可转让/解散家庭；创建者必须保留管理员角色，转让时自动将新创建者提升为管理员。
- **成员加入**：邀请码一次性使用、有有效期（默认 7 天）；重复使用/过期/已是成员返回 40001。
- **账户余额** = `initial_balance_cents` + 流水汇总：
  - 收入：`+amount_cents`
  - 支出：`-amount_cents`
  - 转账：转出账户 `-amount_cents`，转入账户 `+amount_cents`
  - 退款：`+amount_cents`（负支出）
  - 对账调整（adjustment）：按带符号差额 `amount_cents` 增减
- **记账校验**：`amount_cents > 0`；账户/分类必须属于当前家庭；分类类型匹配（支出/退款→expense，收入→income）；转账必须提供不同的转入账户且不能带分类；退款必须带 `related_transaction_id` 且原流水为同家庭支出流水（未传分类时自动继承原支出分类）；`adjustment` 只能由对账接口生成。
- **分类规则**：父分类必须同家庭且未归档；同家庭同类型同层级（同一 `parent_id`）分类名称不可重复。
- **幂等**：`POST /families/{family}/transactions` 支持 `Idempotency-Key` 请求头（≤128 字符）。相同用户 + 相同 key + 相同参数（`occurred_at` 规范化、省略 `member_id` 按当前用户补齐）返回当前流水（HTTP 200）；参数不一致返回 409/40001。过期记录可用 `php artisan idempotency:prune --days=7` 清理。
- **对账**：仅管理员；`occurred_at` 不得晚于当前时间（未来时间返回 422/10001）；按 `occurred_at` 时点计算账户应有余额，差额 `actual - computed` 非 0 时生成 `type=adjustment` 流水（金额带符号）；差额为 0 返回 409/40001。
- **预算口径**：总预算与分类预算独立计算；转账与对账调整不计；退款按负支出冲减原支出分类（通过 `related_transaction_id` 归属原支出分类），`used_cents = max(0, 支出 - 退款)`（跨月退款不产生负用量）。`usage = used_cents / amount_cents`（预算为 0 时为 null），`exceeded = used_cents > amount_cents`。
- **预算设置/复制**：同一请求内重复的 `total` 或同一分类预算项返回 422/10001；归档分类、非支出分类不可设置预算。复制预算时源周期无预算返回 409/40001；目标周期已有预算时默认返回 409/40001，仅当传入 `overwrite=true` 时以源周期整体覆盖目标周期（含移除目标周期多余预算项）。
- **报表口径**：月度收入 = income 合计；月度支出 = expense - refund；结余 = 收入 - 支出；转账与调整不计入收支；`by_category` 与 `by_member` 输出净额，退款按原支出的分类与成员归属统计（原支出缺失时才回退到退款自身字段）。
- **删除保护**：账户/分类被流水（含软删除流水）或预算/子分类引用时返回 409/40001 并提示改为归档；`budgets.category_id` 为可空外键（总预算存 `NULL`，接口仍返回 `0` 兼容旧客户端），分类删除受数据库外键限制。
- **流水更新/搜索**：`PATCH` 无实际字段或附件变化时不写入、不刷新 `updated_at`、不写审计；关键词搜索会转义 `%`、`_`、`!` 通配符。
- **附件**：上传文件名会清理控制字符并截断到 255 字符；流水解绑附件或删除流水时，若文件已无任何流水引用，则同时删除 `files` 记录与磁盘物理文件（多流水共享文件在最后一个引用解除后清理）；家庭解散时清理全部文件。
- **审计**：管理员修改/删除他人流水、转让家庭、对账、创建邀请、成员加入/角色变更/移除/退出、预算设置/复制、家庭解散时写入 `audit_logs`（含变更前后快照、IP）；可通过 `TRUSTED_PROXIES` 配置可信反向代理以记录真实客户端 IP。

## 接口清单（前缀 `/api/v1`）

### 认证与用户

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/health` | 健康检查，返回 `{"status":"ok"}` |
| POST | `/auth/login` | 微信小程序登录 `{code}`：调用 `jscode2session`，新用户自动建 `user + user_identity(wechat_mp)`，返回 Sanctum token、用户信息与 families；未配置 `WECHAT_APPID/WECHAT_SECRET` 返回 400/40001 |
| GET | `/me` | 当前用户信息与所属家庭列表 |
| POST | `/auth/phone/bind` | 手机号绑定占位，固定返回 HTTP 501 / 40001（短信服务未接入） |

### 家庭与成员

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/families` | 登录用户 | 我加入的家庭（含角色） |
| POST | `/families` | 登录用户 | 创建家庭 `{name}`，创建者自动成为 admin |
| POST | `/families/join` | 登录用户 | 凭邀请码加入 `{invite_code}` |
| POST | `/families/{family}/invites` | admin | 生成邀请码 `{role, expires_in_days?}` |
| GET | `/families/{family}/members` | 成员 | 成员列表 |
| PATCH/PUT | `/families/{family}/members/{userId}` | admin | 修改成员角色 `{role}` |
| DELETE | `/families/{family}/members/{userId}` | admin | 移除成员（创建者不可移除） |
| DELETE | `/families/{family}/members/me` | 成员 | 主动退出家庭（创建者不可退出） |
| POST | `/families/{family}/transfer` | 创建者 | 转让创建者身份 `{user_id}` |
| DELETE | `/families/{family}` | 创建者 | 解散家庭（级联清理家庭数据） |

### 账户与分类（嵌套在家庭下）

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/families/{family}/accounts` | 成员 | 账户列表，返回按流水计算的 `current_balance_cents`；可选 `archived=0/1` |
| POST | `/families/{family}/accounts` | admin | 创建账户 `{name, type, initial_balance_cents?, archived?, sort?}` |
| GET | `/families/{family}/accounts/{account}` | 成员 | 账户详情（含当前余额） |
| PATCH/PUT | `/families/{family}/accounts/{account}` | admin | 修改账户（含归档） |
| DELETE | `/families/{family}/accounts/{account}` | admin | 删除账户；被流水引用返回 409 并提示归档 |
| GET | `/families/{family}/categories` | 成员 | 分类列表；可选 `type=expense/income`、`include_archived=1` |
| POST | `/families/{family}/categories` | admin | 创建分类 `{type, name, parent_id?, icon?, sort?, archived?}` |
| GET | `/families/{family}/categories/{category}` | 成员 | 分类详情 |
| PATCH/PUT | `/families/{family}/categories/{category}` | admin | 修改分类（父分类归档、同层级重名返回 422） |
| DELETE | `/families/{family}/categories/{category}` | admin | 删除分类；被流水/预算/子分类引用返回 409 并提示归档 |

### 流水与对账

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/families/{family}/transactions` | 成员 | 筛选 `period=YYYY-MM`、`type`、`category_id`、`account_id`、`member_id`、`keyword`，分页 `page`、`per_page`（默认 20，最大 100） |
| POST | `/families/{family}/transactions` | admin/bookkeeper | 创建流水（支持 `Idempotency-Key`），可带 `attachment_ids` |
| GET | `/families/{family}/transactions/{transaction}` | 成员 | 流水详情（含附件） |
| PATCH/PUT | `/families/{family}/transactions/{transaction}` | admin 或本人 bookkeeper | 修改流水；管理员改他人记录写 audit_log；交易类型不可修改 |
| DELETE | `/families/{family}/transactions/{transaction}` | admin 或本人 bookkeeper | 软删除；管理员删他人记录写 audit_log |
| POST | `/families/{family}/reconciliations` | admin | 对账 `{account_id, actual_balance_cents, occurred_at, note?}`，`occurred_at` 不得晚于当前时间，生成 adjustment 流水 |

流水创建字段：`type`（expense/income/transfer/refund）、`amount_cents`、`account_id`、`to_account_id`（transfer 必填）、`category_id`、`member_id`（默认当前用户）、`occurred_at`、`note`、`related_transaction_id`（refund 必填）、`attachment_ids`。

### 预算、报表与上传

| 方法 | 路径 | 权限 | 说明 |
| --- | --- | --- | --- |
| GET | `/budgets?family_id=&period=YYYY-MM` | 成员 | 预算列表，返回 `amount_cents / used_cents / remaining_cents / usage / exceeded` |
| PUT | `/budgets` | admin | 设置预算 `{family_id, period, items:[{scope:'total'\|'category', category_id?, amount_cents}]}`（按 `family_id+period+scope+category_id` upsert） |
| POST | `/budgets/copy` | admin | 复制预算 `{family_id, from_period, to_period, overwrite?}`；源周期为空或目标已有预算且 `overwrite!=true` 返回 409 |
| GET | `/reports/monthly?family_id=&period=YYYY-MM` | 成员 | 收入/支出/结余、`by_category`、`by_member` |
| GET | `/reports/budget-vs-actual?family_id=&period=YYYY-MM` | 成员 | 逐条预算对比：`amount_cents / actual_cents / usage / exceeded` |
| POST | `/uploads` | admin/bookkeeper | multipart 上传（`family_id` + `file`），图片（jpg/jpeg/png/gif/webp）或 PDF，单文件 ≤10MB，返回 `{file_id, url, mime, size, original_name}` |

> 说明：预算/报表/上传接口使用 `family_id` 参数定位家庭（与需求中的 `/budgets`、`/reports/*`、`/uploads` 路径一致），同样在 FormRequest 与 Policy 中校验家庭成员身份。

## 上传与存储（local → OSS）

- 默认使用 `FILESYSTEM_DISK=local`（根目录 `storage/app/private`），文件记录 `files` 表保存 `disk`、`path`、`mime`、`size`、`original_name`，URL 通过 `Storage::disk($file->disk)->url($file->path)` 生成。
- 以后切换 OSS：在 `config/filesystems.php` 增加 `oss` 磁盘（需引入对应适配器依赖），设置环境变量 `FILESYSTEM_DISK=oss` 与相关凭据，并在磁盘配置中设置 `url`（或 CDN 域名）。历史文件仍按各自 `files.disk` 读取，无需迁移数据；本地开发如需直接访问 URL，可配置 `APP_URL` 或改用 `public` 磁盘。
- 上传接口目前只做类型/大小校验与落盘，未做图片内容安全检测与病毒扫描。

## 数据表

`users`（改造：name/avatar/phone 唯一可空/password 可空；新增 `email` 唯一可空，用于 Web 成员端登录）、`admins`（运营端独立管理员表）、`personal_access_tokens`、`families`、`user_identities`、`family_members`、`family_invites`、`accounts`、`categories`、`transactions`（软删除）、`files`、`transaction_attachment`、`budgets`、`audit_logs`、`idempotency_keys`。所有业务表均带 `family_id`，并建立外键与常用查询索引（详见 `database/migrations`）。

## 模块目录说明

| 模块 | 命名空间 | 职责 |
| --- | --- | --- |
| Auth | `App\Modules\Auth` | 微信登录、用户身份（`user_identity`）、Sanctum token |
| Family | `App\Modules\Family` | 家庭、成员、邀请、角色与转让、审计日志 |
| Ledger | `App\Modules\Ledger` | 账户、分类、流水、对账、附件上传、幂等 |
| Budget | `App\Modules\Budget` | 预算设置、复制与执行汇总 |
| Report | `App\Modules\Report` | 月度报表、预算执行对比 |
| Notification | `App\Modules\Notification` | 系统公告模型、可见性 Service 与 API 控制器（订阅消息推送尚未实现） |
| Portal | `App\Modules\Portal` | Web 家庭成员端控制器与表单请求（复用既有 Service/Policy） |
| Admin | `App\Modules\Admin` | Web 平台运营端控制器（统计/家庭/用户/审计只读 + 系统公告管理）、登录与统计（`AdminStatsService`） |

共享基础类位于 `app/Support`（统一响应 `ApiResponse`、业务异常 `BusinessException`、时间工具 `DateHelper`、模型基类 `BaseModel`、家庭成员校验 `FamilyAccess`、金额换算 `Money`、中文标签 `Labels`），FormRequest 基类位于 `app/Http/Requests/ApiRequest.php`。运营端模型 `App\Models\Admin`，初始管理员命令 `App\Console\Commands\CreateAdminCommand`。

## 测试

`tests/Feature` 包含：

- `HealthTest`：健康检查响应
- `AuthTest`：未配置微信登录错误、未认证 401、手机绑定 501、`/me`
- `FamilyInviteRoleTest`：创建家庭/邀请/加入、member 只读、最后一名管理员与创建者保护、转让、退出、过期邀请
- `TransactionPermissionTest`：member 只读、bookkeeper 仅改删本人流水、管理员改他人流水写 audit_log、校验规则、幂等键
- `BudgetSummaryTest`：账户余额计算、预算汇总（总预算/分类预算、转账不计、退款冲减）、复制预算、月度报表、预算对比、对账调整
- `PortalWebTest`：成员端注册/登录/退出/限流、邮箱唯一与密码哈希、创建家庭与邀请码加入、角色只读/记账员权限边界、`/portal` 与 `/admin` 守卫隔离、个人资料与改密、各页面渲染、预算保存与复制
- `AdminWebTest`：运营端登录/错误密码与成员凭证拒绝/退出/限流、守卫隔离、看板与家庭/用户搜索详情、审计日志筛选、只读（写方法返回 405）、`admin:create` 从配置读取凭证与缺凭证失败
- `ReviewFixesTest`：P0/P1 修复回归（分类类型引用、退款保护、对账调整保护、幂等隔离、上传鉴权、session_key 加密、解散保留审计与文件清理等）
- `P2FixesTest`：P2 修复回归（退款原支出归属、预算复制覆盖语义、分类归档/重名、LIKE 转义、附件元数据与回收、无变更更新、幂等指纹、对账未来时间、预算外键、审计覆盖）
- `AnnouncementTest`：后台公告 CRUD/发布/下架/筛选/审计、门户可见范围与看板最新 3 条、API 鉴权与家庭隔离、`scopePublished` 口径

测试使用 SQLite 内存库（见 `phpunit.xml`）与 `RefreshDatabase`。

## 未完成项 / 边界

- 微信登录需要真实 `WECHAT_APPID/WECHAT_SECRET` 才能联调；当前环境未做真实微信接口测试。
- 手机号绑定（`POST /auth/phone/bind`）固定返回 501，未接入短信服务与 `phone` 绑定逻辑。
- `Notification` 模块已实现系统公告（后台维护、门户/API/小程序展示），订阅消息推送尚未实现。
- 上传未接入内容安全检测与病毒扫描；从未绑定流水且长期未使用的孤儿上传文件暂无定时清理任务。
- 邀请列表/撤销接口、报表导出、多币种、定期转账/自动记账等未在本次范围内。
- Web 端未实现找回密码/邮箱验证、成员主动退出、家庭解散、附件上传与对账界面（仍使用现有 API 完成），以满足本次最小范围；运营端账目只读，仅可维护系统公告。
- 本环境仅有 PHP 8.4.29，未验证 PHP 8.5 与 MySQL 5.7 实库；上线前请在目标环境执行 `composer install`、`php artisan migrate`、`php artisan admin:create` 与 `php artisan test`。
- 数据库迁移直接修改初始迁移文件，适用于新建库；已有数据库需按变更补充增量迁移。
