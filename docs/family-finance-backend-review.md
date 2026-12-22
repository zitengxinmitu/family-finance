# 家族记账系统后端 MVP 代码审查报告

## 审查说明

- 审查对象：共享路径解压后的 `family-finance` 后端代码包（131 个文件，约 6340 行 PHP）。
- 审查方式：**纯静态代码审查**。当前环境无 PHP / Composer，未执行 `composer install`、`php artisan migrate`、`php artisan test`，因此下文不会声称测试已通过。
- 约束遵守：未修改任何代码，未执行任何 Git 操作。
- 总体结论：模块划分、统一响应、Sanctum 鉴权、FormRequest + Policy 双层校验框架基本完整，主要嵌套资源控制器也做了 `ensureXInFamily` 归属校验；但存在若干会影响数据一致性、幂等语义、退款/预算口径和错误提示的高优先级问题，建议在联调前修复。

---

## 问题清单（按严重程度排序）

### P0 严重（数据一致性 / 核心业务规则 / 安全）

#### P0-1 分类类型可在被流水/预算引用时被修改，且已有父分类的类型不一致未被拦截

- **文件/位置**
  - `app/Modules/Ledger/Http/Requests/UpdateCategoryRequest.php:53-90`
  - `app/Modules/Ledger/Http/Controllers/CategoryController.php:80-91`
- **问题**
  - `UpdateCategoryRequest::after()` 仅在“存在子分类”时禁止修改 `type`，没有检查该分类是否已被流水（含软删除）或预算引用。
  - 当分类原本有 `parent_id` 且本次请求未传 `parent_id` 时，修改 `type` 后不会校验其现有父分类类型是否仍匹配。
- **影响**
  - 支出分类可被改为收入分类，但历史支出流水仍指向它，破坏“流水类型与分类类型匹配”的不变量；后续报表 `by_category`、预算校验（只允许支出分类设预算）和前端展示都会出现口径错乱。
  - 子分类与父分类类型不一致会产生脏数据，且 `UpdateCategoryRequest` 的父子类型约束被绕过。
- **修复建议**
  - 修改 `type` 前检查：存在任何流水（`Transaction::withTrashed()->where('category_id', ...)->exists()`）或预算引用时返回 409/40001。
  - 修改 `type` 时同时校验现有 `parent_id` 对应父分类的 `type` 等于新类型；若已有子分类仍禁止修改。
  - 在 `CategoryController::update` 中把“类型变更”与引用检查放进同一事务/锁，避免与记账并发。

#### P0-2 删除原支出流水后，关联退款既无法再编辑，又会导致报表出现负支出

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:153-173`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php:168-178`
  - `app/Modules/Ledger/Http/Requests/StoreTransactionRequest.php:143-153`
- **问题**
  - `TransactionService::delete()` 直接软删除流水，没有检查该支出是否被退款流水引用（`related_transaction_id`）。
  - 退款编辑校验使用 `Transaction::query()->find($relatedId)`（默认排除软删除）；原支出被软删除后，退款再次编辑会报“关联流水不存在”。
  - 报表/预算统计只按 `type` 统计，不校验关联原支出是否仍有效，因此支出被删后，退款仍会冲减当月支出。
- **影响**
  - 月度报表、预算已用金额可能出现负数或口径错误。
  - 已存在的退款流水变成“不可编辑”的孤儿数据；审计与对账难以解释。
- **修复建议**
  - 删除支出前检查是否存在未删除的退款引用，存在则返回 409/40001 并提示先处理退款。
  - 或明确业务规则：删除原支出时级联软删除/解除退款关联，并在同一事务中完成。
  - 校验退款关联时明确是否允许软删除原流水；建议使用 `withTrashed()` 查询并给出明确业务提示，而不是让请求校验直接失败。

#### P0-3 Idempotency-Key 存在并发竞态，且唯一键跨家庭共享

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:38-55, 79-87`
  - `database/migrations/2026_01_01_000014_create_idempotency_keys_table.php:20`
- **问题**
  - 幂等检查在 `DB::transaction()` 之外执行，且没有 `lockForUpdate()` 或先占位机制。
  - 两个并发请求携带相同 `user_id + key` 时都可能查不到记录，随后都创建交易；第二个请求在 `IdempotencyKey::create()` 触发唯一约束异常，事务回滚并返回 500，而不是重放首次结果或返回 409。
  - 唯一索引为 `unique(['user_id', 'key'])`，不包含 `family_id`；同一用户在不同家庭复用同一 key 会因 hash 含 `family_id` 而得到 409，语义上不够清晰。
  - 幂等记录无过期/清理策略，表会无限增长。
- **影响**
  - 并发重试场景下接口返回 500，客户端无法区分“失败”与“已成功”，可能导致重复操作或错误重试。
  - 幂等键实际是用户全局作用域，与“家庭内幂等”直觉不一致。
- **修复建议**
  - 推荐在事务开始处先尝试插入幂等占位行（`unique` 兜底），捕获唯一冲突后查询已有记录并比较 hash；或对 `user_id + key` 加锁查询。
  - 唯一索引建议改为 `unique(['family_id', 'user_id', 'key'])`（或明确文档为全局键并统一处理跨家庭冲突）。
  - 增加 `created_at` 索引与定期清理任务，或设置幂等记录 TTL。
  - 重放路径返回 200 时保持当前 `replayed` 语义，并确保并发冲突也走同一分支。

#### P0-4 退款可任选其他支出分类，导致预算/报表分类口径错配

- **文件/位置**
  - `app/Modules/Ledger/Http/Requests/StoreTransactionRequest.php:128-141`
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php:153-166`
  - `app/Modules/Budget/Services/BudgetService.php:27-29`
  - `app/Modules/Report/Services/ReportService.php:51-70`
- **问题**
  - 退款只校验 `related_transaction_id` 是支出，未校验传入的 `category_id` 必须等于原支出分类；用户可给退款指定另一个支出分类。
  - `BudgetService::usedCents()` 按退款自身的 `category_id` 扣减分类预算，而不是按原支出分类；报表 `by_category` 也按退款自身分类汇总。
  - 另外未校验退款金额不超过原支出金额，也未校验同一原支出的累计退款金额。
- **影响**
  - 退款会冲减错误的分类预算和报表分类，造成“A 分类消费、B 分类被退款冲减”的口径错误。
  - 退款金额可超过原支出，报表和预算可能出现异常负值。
- **修复建议**
  - 创建/更新退款时强制 `category_id` 为原支出分类（未传时继承；传了则必须一致），或在服务层忽略入参统一继承。
  - 明确并实现退款上限规则：单笔退款 ≤ 原支出金额，累计退款 ≤ 原支出金额；超限返回 409/40001。
  - 预算和报表如按“原支出分类”统计，应通过 `related_transaction_id` 关联原支出取分类，避免依赖退款自身冗余字段。

#### P0-5 对账生成的 adjustment 可被普通流水接口修改/删除，绕过业务与审计约束

- **文件/位置**
  - `app/Modules/Ledger/Http/Requests/UpdateTransactionRequest.php:30, 107-111`
  - `app/Modules/Ledger/Services/TransactionService.php:95-173`
  - `app/Modules/Ledger/Http/Controllers/TransactionController.php:115-142`
- **问题**
  - `UpdateTransactionRequest` 仅在请求显式传入 `type` 且与当前类型不同时拒绝；对当前 `type = adjustment` 的流水，如果请求不传 `type`，校验直接通过。
  - `TransactionService::update()` / `delete()` 未限制 `adjustment` 类型，管理员可通过 `PATCH/DELETE /transactions/{id}` 修改金额、账户甚至删除对账调整流水。
  - 删除自己创建的 adjustment 时 `created_by == actor`，不会写 `transaction.delete` 审计日志（只有对账时写过一条 `ledger.reconcile`）。
- **影响**
  - 违背“adjustment 只能由对账接口生成/管理”的业务规则；对账结果可被静默篡改，审计链不完整。
  - 账户余额与对账记录可能不一致。
- **修复建议**
  - 在 `UpdateTransactionRequest::after()` / `TransactionService::update()` / `delete()` 中明确禁止修改或删除 `type = adjustment`（返回 409/40001），或仅允许通过专门的对账调整/冲正接口处理。
  - 若必须允许删除，应强制写审计日志并记录对账关联信息。

#### P0-6 更新账户时 `initial_balance_cents = null` 通过校验后触发数据库非空约束 500

- **文件/位置**
  - `app/Modules/Ledger/Http/Requests/UpdateAccountRequest.php:21`
  - `app/Modules/Ledger/Http/Controllers/AccountController.php:73-83`
  - `database/migrations/2026_01_01_000007_create_accounts_table.php:16`
- **问题**
  - `UpdateAccountRequest` 允许 `initial_balance_cents` 为 `nullable`；`AccountController::update()` 直接把 `$request->validated()` 传给 `fill()`。
  - 数据库列 `initial_balance_cents` 是 `NOT NULL`；传入 `null` 会在 `save()` 时触发数据库错误并返回 500。
- **影响**
  - 客户端按全量表单提交 `initial_balance_cents: null` 时接口 500；错误信息不友好，且没有业务校验提示。
- **修复建议**
  - 将 `UpdateAccountRequest` 的规则改为 `['sometimes', 'required', 'integer']`，或在控制器中把 `null` 归一化为 0 / 跳过该字段。
  - 补充该场景的 Feature 测试。

#### P0-7 微信 `session_key` 明文持久化，且登录接口无频控

- **文件/位置**
  - `app/Modules/Auth/Services/AuthService.php:72-73, 89`
  - `app/Modules/Auth/Models/UserIdentity.php:17`
  - `routes/api.php:27`
- **问题**
  - 微信登录返回的 `session_key` 直接写入 `user_identities.credential`（明文），没有加密 cast。
  - `/api/v1/auth/login` 是公开接口，未配置 `throttle` 中间件；每次请求都会调用微信 `jscode2session`。
- **影响**
  - 数据库泄露即可获得用户微信会话密钥，存在解密敏感数据风险。
  - 公开登录接口可被刷取，消耗微信接口配额或造成资源滥用。
- **修复建议**
  - 使用 Laravel `encrypted` cast 或 `Crypt::encryptString()` 存储 `session_key`；如业务不需要长期保存，登录后不落库或仅保存短期缓存。
  - 为 `/auth/login` 增加基于 IP / code 的限流（如 `throttle:10,1`），并考虑对微信接口调用做超时/重试/降级。
  - 生产环境确保 `APP_DEBUG=false`、HTTPS 传输，避免密钥进入日志或代理 URL 记录。

---

### P1 高（权限、错误处理、并发与数据完整性）

#### P1-1 缺少 `family_id` 时返回 403 而非 422；角色校验在参数校验之后执行

- **文件/位置**
  - `app/Http/Requests/ApiRequest.php:14-42`
  - `app/Modules/Budget/Http/Requests/BudgetIndexRequest.php:9-20`
  - `app/Modules/Report/Http/Requests/MonthlyReportRequest.php:9-20`
  - `app/Modules/Ledger/Http/Requests/UploadRequest.php:9-18`
  - `app/Modules/Family/Http/Requests/CreateInviteRequest.php:11-14` 等
- **问题**
  - `ApiRequest::resolveFamily()` 在 `authorize()` 阶段解析 `family_id`；缺少或空 `family_id` 时返回 `null`，`isFamilyMember()` 返回 `false`，框架直接返回 403/30001，而不是参数校验 422/10001。
  - 另外，多个 FormRequest 的 `authorize()` 只校验“是否家庭成员”，角色（admin/bookkeeper）在控制器 `Gate::authorize()` 才校验；因此只读成员提交非法参数时会先得到 422，而不是 403。
- **影响**
  - 错误码与 README 约定不一致，前端难以区分“参数缺失”与“无权限”。
  - 权限判定与参数校验顺序不一致，可能被用于探测接口校验规则（非数据泄露，但不符合双层校验直觉）。
- **修复建议**
  - `authorize()` 中对缺少 `family_id` 的情况返回 `true` 让验证规则给出 422；或把“家庭解析”放到 `prepareForValidation()` / 控制器中，并统一错误码。
  - 若要求角色优先，可在 `authorize()` 中直接调用对应 Policy 能力（例如 `FamilyAccess::isAdmin`），再保留控制器 Gate 兜底；至少明确并统一 403/422 顺序。

#### P1-2 中文错误提示不完整：Gate 拒绝返回英文，且缺少 `lang/zh_CN` 翻译

- **文件/位置**
  - `bootstrap/app.php:57-63`
  - `config/app.php:15`
  - `.env.example:8`
- **问题**
  - `AuthorizationException` 处理逻辑为 `$e->getMessage() !== '' ? $e->getMessage() : '无权限执行此操作'`；Laravel `Gate::authorize()` 抛出的默认消息是英文 `This action is unauthorized.`，因此实际返回英文。
  - 项目没有 `lang/zh_CN/validation.php`，`.env.example` 虽设置 `APP_LOCALE=zh_CN`，但大量未自定义消息的验证规则（`exists`、`integer`、`prohibited`、`date`、`max` 等）仍返回英文默认消息。
  - 部分自定义 `messages()` 覆盖不完整，例如 `ReconciliationRequest`、`UpdateTransactionRequest` 的若干规则。
- **影响**
  - 违反“报错转为中文可读提示”的要求；小程序端直接展示 `message` 时会出现英文。
- **修复建议**
  - `AuthorizationException` 分支优先返回固定中文提示（可保留自定义 `BusinessException` 的中文消息），不要透传框架默认英文。
  - 增加 `lang/zh_CN/validation.php` 与必要字段中文属性名，或为所有 FormRequest 补全 `messages()`。
  - 统一 404/405 等框架异常的 code 与文案映射。

#### P1-3 管理员数量保护/转让家庭存在并发竞态，且可转让给自己

- **文件/位置**
  - `app/Modules/Family/Services/FamilyService.php:185-223, 225-249, 251-279, 281-328`
- **问题**
  - `updateMemberRole`、`removeMember`、`leaveFamily` 先查 `adminCount()` 再修改，未使用事务 + 行锁；两个管理员并发互相降级/移除时，可能同时通过“至少一名管理员”检查，最终出现 0 个管理员。
  - `transferOwnership` 的目标成员查询在事务外，家庭/成员更新无锁；并发转让可能产生覆盖；且未拒绝 `targetUserId == actor->id`（自己转让给自己）。
- **影响**
  - 家庭可能失去管理员，后续无人能管理成员/预算/对账。
  - 并发转让产生不一致的 owner/role 与重复审计记录。
- **修复建议**
  - 对家庭维度的管理员变更使用 `DB::transaction` + `Family`/`FamilyMember` 行锁（或 `lockForUpdate` 查询成员列表后再统计）。
  - `transferOwnership` 在事务内重新查询并锁定目标成员与家庭；拒绝转让给自己；记录完整 before/after。
  - 考虑用唯一/计数约束或应用层串行化保证“至少一名管理员”。

#### P1-4 预算 upsert/copy 无事务，`updateOrCreate` 并发可能触发唯一约束；分类删除与预算创建存在孤儿窗口

- **文件/位置**
  - `app/Modules/Budget/Services/BudgetService.php:93-137`
  - `app/Modules/Ledger/Http/Controllers/CategoryController.php:126-139`
  - `database/migrations/2026_01_01_000012_create_budgets_table.php:16, 20`
- **问题**
  - `BudgetService::upsert()` 与 `copy()` 循环执行 `updateOrCreate()`，没有包在事务中；部分成功后会留下半套预算。
  - `updateOrCreate()` 在并发下可能同时走插入分支，触发 `unique(family_id, period, scope, category_id)` 异常返回 500。
  - `budgets.category_id` 是 `unsignedBigInteger`，没有外键约束；`CategoryController::destroy()` 的预算引用检查与预算创建之间没有锁，可能删除分类后仍留下引用该分类的预算。
- **影响**
  - 预算数据部分更新、并发报错或出现孤儿分类预算，影响预算/报表展示。
- **修复建议**
  - `upsert()` / `copy()` 使用 `DB::transaction()`，并对写入项按唯一键排序/加锁，或使用数据库 upsert（`insertOrIgnore` + `update`）降低竞态。
  - 为 `budgets.category_id` 设计合理外键/约束（total scope 可用 NULL 而不是 0，或加检查约束/触发器），并在删除分类时在事务内检查并锁定预算。
  - 补并发与部分失败测试。

#### P1-5 对账无账户锁/并发保护，且未校验归档账户与未来时间

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:175-232`
  - `app/Modules/Ledger/Http/Requests/ReconciliationRequest.php:19-28`
- **问题**
  - `reconcile()` 先计算 `computed`，再在事务中创建 adjustment；计算阶段未锁定账户/流水，两个并发对账请求可能都基于旧余额生成调整（串行时第二个会因 diff=0 返回 409，但并发不能保证）。
  - 未拒绝已归档账户对账；未限制 `occurred_at` 为未来时间；`actual_balance_cents` 无业务范围校验。
  - `accountBalance()` 对当前余额查询包含所有未来 `occurred_at` 的流水；用未来时间对账会立即影响当前余额。
- **影响**
  - 并发对账可能重复生成调整流水；归档账户仍可被对账修改余额；未来时间对账语义不清晰。
- **修复建议**
  - 对账事务内锁定账户行（`lockForUpdate`）并在锁内重新计算 `computed`。
  - 增加 `account.archived` 校验、`occurred_at <= now()` 校验（若业务需要允许补录过去时间则明确文档）。
  - 明确未来流水是否计入当前余额，并补充测试。

#### P1-6 审计日志与流水更新/删除不在同一事务，且解散家庭会删除审计日志

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:95-173`
  - `app/Modules/Family/Services/FamilyService.php:330-353`
  - `app/Modules/Family/Services/FamilyService.php:349`
- **问题**
  - `TransactionService::update()` 的流水保存、附件同步、审计日志写入没有事务包裹；审计写入失败时流水已修改但无审计记录。
  - `delete()` 同样先软删除再写审计日志，非原子。
  - `dissolve()` 显式删除 `audit_logs`（`AuditLog::delete()`），家庭解散后审计记录全部丢失；同时删除 `files` 表记录但不清理物理文件。
- **影响**
  - 审计链可能不完整；家庭解散后无法追溯历史操作；存储中残留孤儿文件占用空间。
- **修复建议**
  - 将流水更新/删除与审计日志写入放在同一 `DB::transaction()` 中。
  - 明确家庭解散后审计日志的留存策略（建议保留或归档，而不是物理删除；若因外键必须删除，先归档到独立表/日志）。
  - 删除文件记录前/后异步清理磁盘文件，或增加孤儿文件清理任务。

#### P1-7 更新退款关联原支出时不会重新继承分类；服务层部分查询未按家庭限定

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:113-124`
  - `app/Modules/Ledger/Services/TransactionService.php:122`
- **问题**
  - 退款更新时只有在 `category_id === null` 才从关联支出继承分类；如果用户修改 `related_transaction_id` 但未传 `category_id`，会保留旧分类，与新原支出分类不一致。
  - 服务层 `Transaction::query()->find($transaction->related_transaction_id)` 未显式加 `family_id` 条件（控制器/FormRequest 已校验，但服务层作为独立入口缺少纵深防御）。
- **影响**
  - 退款关联更换后分类口径错误；若未来有内部调用绕过 FormRequest，存在跨家庭关联风险。
- **修复建议**
  - 更新退款时若 `related_transaction_id` 发生变化且未显式传 `category_id`，重新继承新原支出分类；若显式传分类则校验与原支出一致。
  - 所有服务层查询按 `family_id` 限定，保持纵深防御。

#### P1-8 邀请码加入未做 trim/大小写归一化，用户输入小写或空格会失败

- **文件/位置**
  - `app/Modules/Family/Services/FamilyService.php:125-131`
  - `app/Modules/Family/Http/Requests/JoinFamilyRequest.php:14-19`
- **问题**
  - 生成邀请码使用 `Str::upper(Str::random(8))`，但加入时直接用原样 `where('code', $code)`，未 `trim` / `strtoupper`。
- **影响**
  - 用户复制邀请码时带入空格或输入小写，接口返回“邀请码无效”，体验差。
- **修复建议**
  - 在 `JoinFamilyRequest::prepareForValidation()` 或 `joinFamily()` 中对 `invite_code` 做 `trim` + `strtoupper`。
  - 补充对应测试。

#### P1-9 首次微信登录并发注册可能触发唯一约束 500

- **文件/位置**
  - `app/Modules/Auth/Services/AuthService.php:61-93`
  - `database/migrations/2026_01_01_000004_create_user_identities_table.php:20`
- **问题**
  - 首次登录时先 `lockForUpdate()` 查 `user_identities`（不存在时锁不住不存在的行），再创建 `User` 和 `UserIdentity`；两个并发首次登录可能同时走创建分支，第二个触发 `unique(provider, openid)` 异常并返回 500（事务回滚不会留下脏 User，但用户看到失败）。
- **影响**
  - 并发首次登录失败率上升，客户端可能重复请求。
- **修复建议**
  - 捕获唯一约束异常后重新查询 identity 并复用已创建用户；或先插入 identity/使用 `insertOrIgnore` 占位再补全。
  - 补充并发测试（MySQL 环境）。

#### P1-10 附件 URL 与本地私有磁盘行为需要确认；上传存在孤儿文件风险

- **文件/位置**
  - `app/Modules/Ledger/Services/LedgerService.php:132-140`
  - `config/filesystems.php:9-14`
  - `app/Modules/Ledger/Http/Controllers/UploadController.php:27-43`
- **问题**
  - `presentFile()` 直接返回 `Storage::disk($file->disk)->url($file->path)`；默认 `local` 磁盘根目录是 `storage/app/private`，配置了 `'serve' => true` 但没有 `'url'`。Laravel 11 下该 URL 是否可直接访问、是否需要签名、是否暴露无鉴权文件下载，需要实际运行确认。
  - `UploadController` 先 `store()` 落盘再 `File::create()`；若 DB 写入失败，磁盘留下孤儿文件。
  - 没有独立的受权下载接口；附件访问依赖存储 URL 的可见性。
- **影响**
  - 可能出现附件链接 404、或本地文件被公开访问（隐私风险）；数据库失败时残留文件。
- **修复建议**
  - 明确附件访问方案：受权下载控制器（校验家庭成员身份后返回临时 URL/流）或私有磁盘临时签名 URL；不要直接暴露可猜测/永久 URL。
  - 将落盘与建记录纳入失败回滚/清理逻辑，或增加异步清理。
  - 补充上传/下载 Feature 测试。

#### P1-11 账户余额与预算对比存在 N+1 / 全量内存计算

- **文件/位置**
  - `app/Modules/Ledger/Http/Controllers/AccountController.php:36-38`
  - `app/Modules/Ledger/Services/LedgerService.php:19-65, 67-81`
  - `app/Modules/Report/Services/ReportService.php:107-135`
- **问题**
  - `AccountController::index()` 对每个账户调用 `presentAccount()`，每次执行一次 `accountBalance()` 查询并把该账户全部流水加载到 PHP 循环汇总；账户多、流水多时明显慢。
  - `ReportService::budgetVsActual()` 对每条预算调用 `BudgetService::usedCents()`，每条预算一次查询。
- **影响**
  - 数据量增长后接口响应变慢、内存占用高，容易拖垮 MySQL。
- **修复建议**
  - 用 SQL 聚合一次计算所有账户余额（按 `account_id`/`to_account_id` 与 type 分组合计），避免 N+1 和 PHP 全量循环。
  - `budgetVsActual` 一次性按分类/类型聚合当前周期支出与退款，再在内存中匹配预算。

#### P1-12 迁移与索引：缺少软删除/转入账户相关索引，`budgets.category_id` 无外键，`occurred_at` 使用 TIMESTAMP

- **文件/位置**
  - `database/migrations/2026_01_01_000009_create_transactions_table.php:20, 28-32`
  - `database/migrations/2026_01_01_000012_create_budgets_table.php:16`
  - `config/database.php:22-40`
- **问题**
  - `transactions` 查询普遍带 `deleted_at IS NULL`，现有索引 `(family_id, occurred_at)`、`(family_id, type)` 等未包含 `deleted_at`；按账户查余额使用 `account_id OR to_account_id`，SQLite 下无 `to_account_id` 索引，MySQL 依赖外键自动索引，执行计划需验证。
  - `budgets.category_id` 无外键（total 用 0），存在孤儿引用风险（见 P1-4）。
  - `transactions.occurred_at` 是 MySQL `TIMESTAMP`（1970–2038 范围且受会话时区影响）；`config/database.php` 未设置 `timezone`，应用时区为 `Asia/Shanghai`，若 MySQL 会话时区不是 `+08:00`，`TIMESTAMP` 与 PHP 写入/比较存在时区偏移风险。
- **影响**
  - 大数据量下报表/余额查询变慢；跨时区部署或 2038 年后日期可能异常；预算可能引用已删除分类。
- **修复建议**
  - 根据实际查询补索引：`(family_id, deleted_at, occurred_at)`、`(family_id, to_account_id)`（SQLite/MySQL 均显式建索引）、`(family_id, deleted_at, type, occurred_at)` 等；用 `EXPLAIN` 验证。
  - 为 `budgets.category_id` 设计可空外键或应用层事务约束。
  - `occurred_at` 建议改为 `DATETIME` 或明确设置 MySQL 连接 `timezone => '+08:00'`，并统一所有时间读写。

#### P1-13 中文校验消息缺失 + 缺少限流/CORS 等基础防护

- **文件/位置**
  - `config/app.php:15`、`.env.example:8`
  - `routes/api.php:16-82`
  - 仓库无 `config/cors.php`、无 `lang/` 目录
- **问题**
  - 缺少 `lang/zh_CN/validation.php`，默认英文验证消息（见 P1-2）。
  - API 路由未配置 `throttle`；登录、上传等接口可被高频调用。
  - 若后续有 H5/管理后台浏览器端调用，缺少 `config/cors.php` 会导致跨域失败。
- **影响**
  - 用户体验与安全基线不足；多端接入时需返工。
- **修复建议**
  - 补齐中文语言包与限流配置；按接口风险设置 throttle（登录、上传、写接口）。
  - 若需要浏览器端接入，补充 CORS 白名单配置；小程序端可暂不开启宽泛 CORS。

---

### P2 中（边界行为、可维护性、测试覆盖）

#### P2-1 预算/报表对退款与成员归属的业务口径需确认并固化

- **文件/位置**
  - `app/Modules/Report/Services/ReportService.php:39-101`
  - `app/Modules/Budget/Services/BudgetService.php:18-40`
- **问题**
  - `by_member` 中退款按退款流水自身的 `member_id` 扣减支出；若 A 成员消费、B 成员退款，B 的支出会变成负数，而 A 的支出不变。
  - `by_category` 的 key 由 `categoryType + categoryId` 拼接；若分类类型被修改（见 P0-1）或历史数据异常，可能出现同 id 不同 key/展示类型不一致。
  - 预算 `used_cents` 允许为负（退款大于当月支出），`usage` 为负、`remaining` 大于预算；需确认是否符合产品口径。
- **影响**
  - 成员贡献报表可能不符合预期；异常数据下分类统计不稳定。
- **修复建议**
  - 明确退款按“原支出成员/分类”还是“退款操作成员/分类”统计，并在文档与测试中固化；建议按原支出归属统计更符合业务直觉。
  - 对 `used_cents < 0` 是否截断为 0 给出产品结论。

#### P2-2 预算复制/upsert 的边界行为

- **文件/位置**
  - `app/Modules/Budget/Services/BudgetService.php:93-137`
  - `app/Modules/Budget/Http/Requests/UpdateBudgetRequest.php:42-75`
- **问题**
  - `copy()` 源周期无预算时返回空列表 200，而不是明确 404/409 提示。
  - `copy()` 会静默覆盖目标周期已有预算金额。
  - `upsert()` 未校验同一请求内重复的 `scope/category_id` 项（后者覆盖前者）；未校验分类是否已归档。
- **影响**
  - 前端可能误以为复制成功/覆盖了人工设置的预算；请求内重复项行为不透明。
- **修复建议**
  - 明确并校验源周期无数据时的响应；文档化覆盖语义（或提供 merge/overwrite 参数）。
  - 请求校验中去重/拒绝重复项；按业务决定是否允许归档分类设置预算。

#### P2-3 分类父级归档与重名未校验

- **文件/位置**
  - `app/Modules/Ledger/Http/Requests/StoreCategoryRequest.php:38-66`
  - `app/Modules/Ledger/Http/Requests/UpdateCategoryRequest.php:66-105`
- **问题**
  - 创建/更新分类时只校验父分类存在、类型一致、非自身/非循环，未校验父分类是否已归档；同家庭同类型分类名称可重复。
- **影响**
  - 可能把新分类挂到归档父分类下，前端分类树展示混乱；重名导致用户难以区分。
- **修复建议**
  - 按产品规则校验父分类归档状态；如需唯一名称，增加 `family_id + type + parent_id + name` 唯一约束（注意与历史数据兼容）。

#### P2-4 `TransactionService::update()` 无实际变更也会保存并刷新 `updated_at`

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:95-151`
- **问题**
  - 即使请求未修改任何字段，仍设置 `updated_by` 并 `save()`，导致 `updated_at` 变化；同时审计 before/after 相同。
- **影响**
  - 无意义更新污染审计与排序时间。
- **修复建议**
  - 仅在属性有变化（`isDirty()`）时保存并写审计；无变化直接返回当前流水。

#### P2-5 幂等指纹与记录生命周期的细节

- **文件/位置**
  - `app/Modules/Ledger/Services/TransactionService.php:271-293`
  - `database/migrations/2026_01_01_000014_create_idempotency_keys_table.php:11-21`
- **问题**
  - 指纹直接使用原始 `occurred_at` 字符串（`2026-12-05T09:00:00+08:00` 与 `2026-12-05 09:00:00` 语义相同但 hash 不同，重放会 409）。
  - 省略 `member_id` 与显式传当前用户 id 的请求 hash 不同。
  - 幂等记录永久保留；存储的 `response` 是创建时快照，流水后续被修改/附件变化后重放仍返回旧数据。
- **影响**
  - 合法重试可能被误判为参数不一致；表无限增长；重放数据可能过期。
- **修复建议**
  - 指纹使用规范化后的业务字段（如统一时间格式、统一默认 member_id）。
  - 明确幂等记录 TTL；如需返回最新状态，可在重放时按 `transaction_id` 重新查询并校验仍存在。

#### P2-6 `TransactionController::index` 关键词查询未转义 LIKE 通配符

- **文件/位置**
  - `app/Modules/Ledger/Http/Controllers/TransactionController.php:58-60`
- **问题**
  - `where('note', 'like', '%'.$keyword.'%')` 未转义 `%`、`_`、`\`。
- **影响**
  - 用户输入 `%` 会匹配全部流水，搜索行为与预期不符；极端长模式可能影响性能。
- **修复建议**
  - 对 `%`、`_`、`\` 进行转义，或使用全文/前缀索引方案；同时明确是否区分大小写。

#### P2-7 上传文件元数据与清理细节

- **文件/位置**
  - `app/Modules/Ledger/Http/Controllers/UploadController.php:35-43`
  - `database/migrations/2026_01_01_000010_create_files_table.php:17-19`
- **问题**
  - `original_name` 为 `string(255)`，超长文件名可能触发数据库错误；未对原始文件名做长度截断/控制字符清理。
  - 未做图片内容安全检测（README 已说明）；文件与流水解绑后不回收物理文件。
- **影响**
  - 异常文件名导致 500；恶意文件/残留文件占用存储。
- **修复建议**
  - 入库前对 `original_name` 做 `mb_substr` 截断与清理；补充文件生命周期回收任务；按需要接入内容安全/病毒扫描。

#### P2-8 审计覆盖范围与代理 IP

- **文件/位置**
  - `app/Modules/Family/Services/FamilyService.php:106-123, 185-279`
  - `app/Modules/Family/Services/AuditLogService.php:25`
- **问题**
  - 邀请创建、成员角色修改、移除成员、退出家庭未写审计日志（README 只要求部分操作，但安全审计通常应覆盖成员变更）。
  - `request()->ip()` 依赖可信代理配置；未配置 TrustProxies 时反向代理后记录的是代理 IP。
- **影响**
  - 成员权限变更不可追溯；审计 IP 不准确。
- **修复建议**
  - 按合规需求补充成员/邀请/预算等敏感操作审计；配置可信代理或在网关层透传真实 IP。

#### P2-9 路由与响应细节不一致

- **文件/位置**
  - `bootstrap/app.php:69-71`
  - `routes/api.php:16-82`
  - `README.md:58-66`
- **问题**
  - `MethodNotAllowedHttpException` 使用 `CODE_CONFLICT`（40001）返回 405，错误码语义与 README 不一致。
  - `bindPhone` 返回 501 + 40001（README 已说明，可接受但需前端明确处理）。
  - 健康检查直接 `response()->json` 未走 `ApiResponse`，虽格式一致但后续统一改动易漏。
- **影响**
  - 客户端错误码映射可能出现歧义。
- **修复建议**
  - 为 405 定义独立错误码或在 README 明确；统一健康检查走 `ApiResponse::success`。

#### P2-10 测试覆盖与测试环境局限

- **文件/位置**
  - `tests/Feature/*.php`
  - `phpunit.xml`
- **问题**
  - 现有 Feature 测试覆盖了主流程（登录错误、家庭邀请/角色、流水权限/幂等、预算/报表/对账），但缺少：
    - 跨家庭嵌套资源越权（`/families/{A}/accounts/{B账户}`、分类、流水、对账）；
    - 幂等冲突 409、并发同 key、幂等键跨家庭；
    - 分类类型变更引用检查、删除被退款引用支出、退款金额上限/分类一致性；
    - 账户 `initial_balance_cents=null` 更新；
    - 预算 upsert 并发/部分失败、分类删除与预算竞态；
    - 对账 diff=0、并发对账、归档账户、未来时间；
    - 上传接口与附件 URL 访问；
    - 软删除流水对余额/报表/预算的排除；
    - 中文错误消息与 403/422 顺序。
  - 测试使用 SQLite 内存库，无法覆盖 MySQL 的 `enum`、外键 `RESTRICT/CASCADE` 顺序、`TIMESTAMP` 时区、`lockForUpdate` 行锁、`LIKE` 排序规则等差异。
- **影响**
  - 上述 P0/P1 问题无法被现有测试发现；MySQL 生产行为与测试不一致。
- **修复建议**
  - 补充上述 Feature 测试；增加 MySQL 集成测试/CI job 验证迁移、外键、锁和时区行为。

---

### P3 低（建议优化）

#### P3-1 `TransactionService::update()` 中 `related_transaction_id` 查询未限定家庭

- **文件/位置**：`app/Modules/Ledger/Services/TransactionService.php:122`
- **问题**：服务层直接 `Transaction::query()->find()`，未加 `family_id`。
- **影响**：当前控制器/请求已校验，但服务层缺少纵深防御。
- **修复建议**：改为按 `family_id` 与 `id` 查询。

#### P3-2 `FamilyService::transferOwnership()` 未拒绝转让给自己

- **文件/位置**：`app/Modules/Family/Services/FamilyService.php:281-291`
- **问题**：`targetUserId == actor->id` 时仍会写一条 `from == to` 的审计日志。
- **影响**：产生无意义审计记录；语义不清晰。
- **修复建议**：直接返回当前家庭信息或返回 40001 提示“不能转让给自己”。

#### P3-3 时间解析与序列化边界

- **文件/位置**：`app/Support/DateHelper.php:21-37`
- **问题**：`Carbon::parse()` 对非法/极端日期依赖异常；`monthRange` 假定 `period` 已通过正则校验（服务层单独调用时未校验）。
- **影响**：服务层被内部直接调用时可能抛出未转换异常；极端日期受 MySQL `TIMESTAMP` 范围限制。
- **修复建议**：服务层入口增加 `period` 格式校验或统一 DTO；迁移为 `DATETIME`（见 P1-12）。

#### P3-4 `ApiRequest::resolveFamily()` 重复查询与数组入参边界

- **文件/位置**：`app/Http/Requests/ApiRequest.php:14-42`
- **问题**：`authorize()`、`rules()`、`after()`、控制器可能多次调用 `resolveFamily()` 导致重复查询；若 `family_id` 传数组，`(int)` 转换会产生异常/警告。
- **影响**：请求内多次 DB 查询；畸形入参可能产生非预期错误。
- **修复建议**：在请求实例内缓存解析结果；先校验 `family_id` 为标量整型再转换。

#### P3-5 幂等键/附件等未做数据清理任务

- **文件/位置**：`database/migrations/2026_01_01_000014_create_idempotency_keys_table.php`
- **问题**：`idempotency_keys`、未引用 `files` 无清理任务/索引支持。
- **影响**：长期运行后表/磁盘膨胀。
- **修复建议**：增加定时清理命令与索引（`created_at`、`family_id`）。

---

## 无法静态确认的事项

1. **运行环境与测试结果**：当前环境无 PHP/Composer，无法执行 `composer install`、`php artisan migrate`、`php artisan test`；README 也明确说明生成环境未实测。现有 Feature 测试在静态上看起来与实现基本一致，但**未验证是否全部通过**。
2. **Laravel 11 + PHP 8.5 实际兼容性**：`composer.json` 固定 `php: ^8.5` 与 `platform.php: 8.5`，但 Laravel 11 官方支持矩阵通常以 PHP 8.2–8.4 为主；需实际执行 `composer install` 验证依赖解析（Laravel 11.x、Sanctum 4、Carbon、Symfony、PHPUnit 11 等）及 PHP 8.5 弃用告警是否会导致测试/CI 失败。
3. **PHP 8.5 弃用项**：`config/database.php:38,58` 使用 `PDO::MYSQL_ATTR_SSL_CA`；在较新 PHP 版本中 PDO 驱动专属常量存在弃用趋势，需在 PHP 8.5 下确认是否产生 deprecation，以及是否需要改用 `Pdo\Mysql::ATTR_SSL_CA` 或 `env` 条件配置。
4. **`Storage::disk('local')->url()` 行为**：`config/filesystems.php` 的 `local` 磁盘配置了 `'serve' => true` 但无 `url`，Laravel 11 实际生成的 URL 是否需要签名、是否可公开访问、是否会在生产暴露私有附件，需要运行验证。
5. **MySQL 与 SQLite 行为差异**：`lockForUpdate` 在 SQLite 无效；`families` 级联删除与 `transactions.account_id` 的 `restrictOnDelete` 组合、`transactions.related_transaction_id` 自引用删除、`enum` 约束、`TIMESTAMP` 时区/范围、`LIKE` 排序规则等只能在 MySQL 8/MariaDB 实际迁移与并发测试中确认。
6. **MySQL 连接时区**：`config/database.php` 未设置 `timezone`；生产 MySQL 服务器/会话时区未知，`occurred_at` 使用 `TIMESTAMP` 时是否与 PHP `Asia/Shanghai` 一致需实测。
7. **微信登录真实联调**：`jscode2session` 实际返回（`errcode`、`errmsg`、`unionid`、`session_key` 轮换/过期）、微信接口限流与超时表现未测试；当前测试仅覆盖未配置凭据分支。
8. **Gate/Policy 与验证规则的实际运行时细节**：`Gate::authorize('viewAny', [Transaction::class, $family])` 的参数裁剪依赖 Laravel 版本行为（文档模式，但需运行确认）；`prohibited` 对 `null`/空字符串的行为、`FormRequest::after()` 执行顺序、`AuthorizationException` 实际英文消息均需运行时确认。
9. **上传环境限制**：PHP `upload_max_filesize`、`post_max_size`、Nginx `client_max_body_size` 与 `max:10240` 的配合；文件存储磁盘（本地/OSS）在生产的实际配置与 URL 可访问性。
10. **业务规则未在文档中完全定义**：
    - 退款是否允许超过原支出/多次累计超过原支出；
    - 退款在 `by_member` 中归属原支出成员还是退款操作成员；
    - `used_cents < 0` 时预算 `usage`/`remaining` 是否截断；
    - 预算复制是否允许覆盖目标周期、源周期为空时的期望响应；
    - 家庭解散后审计日志是否必须保留；
    - 删除被退款引用的支出、修改/删除 adjustment 的产品预期；
    - 邀请码是否应大小写不敏感。
11. **附件访问控制**：是否需要受权下载接口、临时签名 URL、以及本地磁盘 `serve` 路由的中间件/签名策略，需结合部署环境确认。
12. **并发与幂等生产行为**：幂等键并发、首次微信注册并发、管理员数量保护、对账并发、邀请码并发加入等仅在单线程 SQLite 测试中无法验证，需在 MySQL + 并发压测下确认。

---

## 建议修复顺序

1. 先修 P0-1 ~ P0-7（分类类型、退款引用/分类/上限、幂等竞态、adjustment 保护、账户更新 500、session_key 与登录限流）。
2. 再处理 P1-1 ~ P1-6（错误码/中文提示、管理员与对账并发、预算事务/外键、审计原子性、附件访问）。
3. 最后补 P1-7 ~ P1-13 与 P2/P3 的索引、N+1、测试覆盖和边界行为，并在 MySQL 8 环境执行完整 `php artisan migrate`、`php artisan test` 与并发验证。
