# 家族记账系统（Family Finance）

微信小程序 + Laravel 11 API 后端 MVP（方案文档 M1–M3：认证与家庭、账本、预算与报表）。后端采用模块化目录 `app/Modules`，统一 `/api/v1` 前缀与统一响应结构 `{code, message, data}`，金额一律使用整数分，时间输出 ISO8601（`+08:00`）。小程序为原生微信小程序（WXML / WXSS / JS），未引入第三方 UI 库，支持 mock 数据与真实接口切换。

## 目录结构

```
family-finance-repo/
├── server/        # Laravel 11 后端项目根
│   ├── app/       # 模块化业务代码（Modules/{Auth,Family,Ledger,Budget,Report,Notification}）
│   ├── config/    # 框架与业务配置（默认无真实凭据）
│   ├── database/  # 迁移、工厂、种子
│   ├── routes/    # Web 与 /api/v1 路由
│   ├── tests/     # Feature / Unit 测试
│   └── README.md  # 后端详细说明
├── miniprogram/   # 微信小程序前端
│   ├── pages/     # 首页/流水/报表/我的/设置/家庭/成员/账户/分类/预算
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
cp .env.example .env        # 填写数据库与微信凭据，微信可留空
php artisan key:generate
php artisan migrate
php artisan serve           # 默认 http://127.0.0.1:8000
```

健康检查：`curl http://127.0.0.1:8000/api/v1/health`，预期返回 `{"code":0,"message":"ok","data":{"status":"ok"}}`。

运行测试：`php artisan test`。

> 当前仓库未包含 `vendor/`，需在本地执行 `composer install`；`.env` 不入库，请勿提交真实密钥。更多接口与业务规则见 `server/README.md`。

## 小程序启动（miniprogram/）

1. 使用「微信开发者工具」→ 导入项目，目录选择 `miniprogram/`。
2. 将 `project.config.json` 中的占位 AppID `wx0000000000000000` 替换为自己的小程序 AppID（或导入时选择测试号）。
3. 基础库建议 ≥ 3.0.0，需要 Canvas 2D、`wx.chooseMedia`、`showModal editable` 等能力。
4. 默认 `config/config.js` 中 `useMock: true`，无需后端即可预览完整数据；联调时改为 `false` 并填写 HTTPS 格式的 `baseUrl`（如 `https://api.your-domain.com/api/v1`），同时在微信公众平台配置 request / uploadFile 合法域名。

更多页面说明与接口约定见 `miniprogram/README.md`。
