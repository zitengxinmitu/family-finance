# 家族记账系统（Family Finance）

微信小程序 + Laravel 11 API 后端 MVP（方案文档 M1–M3：认证与家庭、账本、预算与报表），并包含两个 Web 端：家庭成员端 `/portal`（Blade 服务端渲染）与平台运营端 `/admin`（Filament 3，`admin` guard，账目只读、可维护系统公告）。后端采用模块化目录 `app/Modules`，统一 `/api/v1` 前缀与统一响应结构 `{code, message, data}`，金额一律使用整数分，时间输出 ISO8601（`+08:00`）。小程序为原生微信小程序（WXML / WXSS / JS），未引入第三方 UI 库，支持 mock 数据与真实接口切换；门户端不引入 Node 构建，使用白底 + 墨绿主色的响应式样式。支持后台发布系统公告，门户看板/列表与小程序首页/详情页及 API `GET /api/v1/announcements` 查看。

## 目录结构

```
family-finance-repo/
├── server/        # Laravel 11 后端项目根
│   ├── app/       # 模块化业务代码（Modules/{Auth,Family,Ledger,Budget,Report,Notification,Portal}）与 Filament 运营端（Filament、Providers/Filament）
│   ├── config/    # 框架与业务配置（默认无真实凭据）
│   ├── database/  # 迁移、工厂、种子
│   ├── resources/ # Blade 视图（portal / layouts / errors 等；运营端由 Filament 渲染）
│   ├── public/    # 入口与静态样式（css/app.css）
│   ├── routes/    # Web（/portal、/admin）与 /api/v1 路由
│   ├── tests/     # Feature / Unit 测试
│   └── README.md  # 后端详细说明
├── miniprogram/   # 微信小程序前端
│   ├── pages/     # 首页/流水/报表/我的/设置/家庭/成员/账户/分类/预算/公告详情
│   ├── components/# 记一笔弹层、数字键盘、分类宫格、空态
│   ├── config/    # baseUrl 与 useMock 开关
│   ├── mock/      # 本地 mock 数据层
│   └── README.md  # 小程序详细说明
└── docs/          # 方案、接口（OpenAPI）、测试与部署等文档
```

## 后端启动（server/）

环境要求：PHP 8.5、Composer 2.x、MySQL 5.7.8+ 或 8.x（测试可用 SQLite 内存库）。MySQL 5.7 已 EOL，生产推荐 8.0 或 8.4 LTS；统一使用 `utf8mb4` + `utf8mb4_unicode_ci`。

```bash
cd server
composer install
cp .env.example .env        # 填写数据库、微信凭据与初始管理员凭证，微信可留空
php artisan key:generate
php artisan migrate
# 在 .env 中设置 ADMIN_EMAIL / ADMIN_PASSWORD（及可选 ADMIN_NAME），然后创建初始管理员
php artisan admin:create
php artisan serve           # 默认 http://127.0.0.1:8000
```

访问入口：

- 家庭成员端：`http://127.0.0.1:8000/portal`（邮箱 + 密码注册/登录，登录后可创建家庭或凭邀请码加入）
- 平台运营端：`http://127.0.0.1:8000/admin`（Filament 3 + 独立 `admins` 表与 `admin` guard，只读查看统计、家庭、用户与审计日志，并可管理公告；首次启动前执行 `php artisan filament:assets` 发布静态资源）
- 现有 API 与小程序接口保持不变：`/api/v1/*`（新增公告 `GET /api/v1/announcements` 与 `GET /api/v1/announcements/{id}`）

初始管理员凭证只从 `.env`（`ADMIN_NAME`、`ADMIN_EMAIL`、`ADMIN_PASSWORD`，密码至少 8 位）或 `admin:create` 的命令选项读取，代码与仓库中不写死密码；`.env.example` 中 `ADMIN_PASSWORD` 留空。

健康检查：`curl http://127.0.0.1:8000/api/v1/health`，预期返回 `{"code":0,"message":"ok","data":{"status":"ok"}}`。

运行测试：`php artisan test`。

> 当前仓库未包含 `vendor/`，需在本地执行 `composer install`；`.env` 不入库，请勿提交真实密钥。完整路由表、Web 端说明与业务规则见 `server/README.md`。

## 小程序启动（miniprogram/）

1. 使用「微信开发者工具」→ 导入项目，目录选择 `miniprogram/`。
2. 将 `project.config.json` 中的占位 AppID `wx0000000000000000` 替换为自己的小程序 AppID（或导入时选择测试号）。
3. 基础库建议 ≥ 3.0.0，需要 Canvas 2D、`wx.chooseMedia`、`showModal editable` 等能力。
4. 默认 `config/config.js` 中 `useMock: true`，无需后端即可预览完整数据；联调时改为 `false` 并填写 HTTPS 格式的 `baseUrl`（如 `https://api.your-domain.com/api/v1`），同时在微信公众平台配置 request / uploadFile 合法域名。

更多页面说明与接口约定见 `miniprogram/README.md`。
