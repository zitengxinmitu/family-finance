# 家族记账系统（family-finance）部署与上线准备清单

> 文档性质：部署与上线准备方案（Dry-run 级别），**不包含任何生产执行动作**，**不包含任何真实凭据**。
> 技术栈：Laravel 11 + PHP 8.5 + MySQL 5.7.8+ / 8.x（生产推荐 8.0 或 8.4 LTS）+ Nginx（宝塔面板），API 供微信小程序调用。
> 约定：文中 `api.example.com` 为占位域名，`<...>` 为占位参数，实际值由负责人在生产环境填写，不写入本文档、不进入 Git。

---

## 0. 总体前提与关键风险

| 事项 | 现状/前提 | 处理原则 |
| --- | --- | --- |
| 框架与 PHP 版本 | Laravel 11 官方声明支持 PHP 8.2~8.4，PHP 8.5 属更新版本 | 上线前必须做一次全量测试与依赖平台校验（见 §1.6），若发现不兼容，优先**降到 PHP 8.4** 或升级到受支持的新版 Laravel，不为迁就版本改业务代码 |
| 域名 | API 必须使用**已备案**域名 + HTTPS，微信小程序不允许 IP、非 443 端口、自签证书 | 域名备案是硬前置，未备案则小程序真机无法请求 |
| 小程序 | 需要小程序账号（企业/组织主体）+ 小程序备案 + 服务器域名白名单 | 账号与备案周期不可压缩，需最早启动 |
| 生产操作 | 本文所有命令均为待执行方案 | 执行前说明方案与回滚方式，经确认后操作；变更留痕 |

---

## 1. 服务器与环境

### 1.1 服务器规格建议

| 项目 | 建议 | 说明 |
| --- | --- | --- |
| 系统 | CentOS 7.x / AlmaLinux 8+ / Ubuntu 22.04（与宝塔版本匹配） | 与现有 PHP 7.4 站点同一台机器时，系统版本必须先确认能装宝塔 PHP 8.5 |
| CPU/内存 | 2C4G 起，附件走 OSS/COS 后无需大本地盘 | 队列、定时任务与 Web 同机时建议 4G 起 |
| 磁盘 | 系统盘 50G+，`/www` 单独数据盘更佳 | 预留日志与备份空间 |
| 带宽 | 按小程序并发估算，API 以 JSON 为主，3~5M 起 | 附件不占服务器带宽 |
| 面板 | 宝塔 Linux 面板近期版本（PHP 8.5 只在较新面板的软件商店提供） | 面板版本过低时先升级面板，不建议手工编译 PHP |

### 1.2 安装 PHP 8.5（宝塔）

1. 面板 → 软件商店 → 运行环境 → PHP 8.5 → 安装（编译安装，选 MySQLnd、opcache）。
2. 安装完成后确认 CLI 与 FPM 均可用：

```bash
/www/server/php/85/bin/php -v
/www/server/php/85/bin/php -m | sort
ls -l /tmp/php-cgi-85.sock
```

3. 必需扩展清单（缺一即装，宝塔在 PHP 设置 → 安装扩展）：

| 扩展 | 用途 | 必需 |
| --- | --- | --- |
| fileinfo | 上传文件类型识别 | 是 |
| openssl | HTTPS、加密、JWT | 是 |
| pdo_mysql / mysqli | 数据库 | 是 |
| mbstring | 多字节字符串 | 是 |
| tokenizer / ctype / json | 框架与依赖基础 | 是 |
| xml / dom / simplexml | 依赖与导出 | 是 |
| bcmath | 金额计算（财务系统强依赖） | 是 |
| curl | 微信 API、OSS/COS SDK | 是 |
| gd 或 imagick | 图片处理/缩略图 | 是（有图片上传时） |
| zip | Composer、Excel 导出 | 是 |
| intl | 金额/日期本地化 | 建议 |
| exif | 图片方向修正 | 建议 |
| redis | 缓存/队列/会话 | 建议（生产推荐） |
| opcache | 性能 | 是（生产开启） |
| sodium | 现代加密（部分依赖） | 建议 |

4. PHP 配置基线（`/www/server/php/85/etc/php.ini`，通过面板修改）：

```ini
memory_limit = 256M
max_execution_time = 60
post_max_size = 32M
upload_max_filesize = 20M
date.timezone = Asia/Shanghai
expose_php = Off
display_errors = Off
log_errors = On
opcache.enable = 1
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0   ; 生产建议 0，发布后 reload php-fpm
```

5. `disable_functions` 保持宝塔默认即可，**不要**为了跑脚本放开 `exec`、`shell_exec`、`proc_open`。

### 1.3 与现有 PHP 7.4 站点并存的注意事项

| 风险点 | 说明 | 规避方式 |
| --- | --- | --- |
| 版本串用 | 宝塔多版本 PHP 各自独立，站点级选择"PHP 版本"决定 FPM socket | 新站点必须显式选 PHP 8.5，不要依赖"默认版本" |
| CLI 默认版本 | 服务器 `php` 命令可能仍指向 7.4，导致 `composer`、`artisan`、`cron` 用错解释器 | 所有命令显式写 `/www/server/php/85/bin/php`，不在脚本里用裸 `php` |
| Composer 全局包 | 全局 Composer 在 7.4 下安装，切换到 8.5 可能不兼容 | 用 `/www/server/php/85/bin/php /usr/local/bin/composer` 调用；或安装独立 `composer.phar` 到项目目录 |
| 扩展冲突 | 7.4 已装 redis/opcache 等，8.5 需**重新安装**对应版本扩展 | 8.5 单独安装扩展，不复制 7.4 的 .so 文件 |
| 系统库依赖 | 老系统 glibc 过低时 PHP 8.5 编译失败 | 安装前确认面板提示的依赖；必要时先升级系统或换机部署 |
| 资源竞争 | 两套 FPM 池同时运行占用内存 | 调整 `pm.max_children`，按内存预算分配（4G 机器两套合计 ≤ 60%） |
| 配置污染 | 修改 `php.ini` 只改 8.5 目录下的文件 | 改动前备份 `php.ini`，避免影响 7.4 站点 |
| 重启影响 | 重启 php-fpm 只针对 8.5 | 使用 `systemctl restart php-fpm-85`（宝塔服务名以实际为准），不动 7.4 |

### 1.4 MySQL

1. MySQL 版本：最低支持 **MySQL 5.7.8+**（`audit_logs.changes`、`idempotency_keys.response` 使用 `JSON`，需 5.7.8+；5.7 GA 版本为 5.7.9），同时兼容 **MySQL 8.x**。生产推荐 MySQL 8.0 或 8.4 LTS；**MySQL 5.7 已于 2023-10-21 EOL**，仅建议遗留环境过渡使用，应尽快升级到 8.x。
2. 宝塔安装时：若已有 MySQL 5.7 且被 7.4 站点使用，**不要升级原实例**，新装实例使用独立端口（如 3307）或独立实例；若新装 8.x 也建议与老站点隔离，避免影响老业务。
3. 建库建账号（示例，密码用强随机并只存于密码管理器与 `.env`）。统一使用 `utf8mb4` + `utf8mb4_unicode_ci`，**不要使用 MySQL 8.0 的 0900 系列默认排序规则**（5.7 不存在该排序规则）：

```sql
CREATE DATABASE family_finance DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ff_app'@'127.0.0.1' IDENTIFIED BY '<STRONG_PASSWORD>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON family_finance.* TO 'ff_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

4. 关键参数（`my.cnf`）：

```ini
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
default-time-zone = '+08:00'
# 5.7 默认 OFF，8.0+ 默认 ON；5.7 环境需显式设为 1 以统一 TIMESTAMP 默认值行为
explicit_defaults_for_timestamp = 1
sql_mode = STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION
innodb_buffer_pool_size = 1G          # 按内存调整
max_connections = 200
slow_query_log = 1
long_query_time = 1
log_queries_not_using_indexes = 1
slow_query_log_file = /www/server/data/mysql-slow.log
```

   **5.7 / 8.x 兼容说明：**
   - 本项目迁移与查询未使用 5.7 不支持的语法（CHECK 约束、表达式默认值、函数索引、不可见列、`RENAME COLUMN`、窗口函数、CTE、`JSON_TABLE`、`FOR SHARE`、`SKIP LOCKED`、`NOWAIT` 等）；`GROUP BY` 查询均符合 `ONLY_FULL_GROUP_BY`。
   - 5.7 需启用 InnoDB `DYNAMIC` 行格式与 `innodb_large_prefix`（5.7.7+ 默认开启），以支持 3072 字节 utf8mb4 索引前缀上限；本项目全部索引均在 3072 字节内。
   - 5.7 与 8.x 的默认认证插件、默认字符集排序规则（8.0 默认为 0900 系列）和 `TIMESTAMP` 隐式默认行为不同，部署时以上述显式配置与 Laravel 连接配置（`utf8mb4` / `utf8mb4_unicode_ci`）为准。
   - 5.7 不支持 MySQL 8.0 的 0900 系列排序规则，执行建库与账号权限时请使用上述 `utf8mb4_unicode_ci` 语句。

5. 只允许 `127.0.0.1` 访问，**不开放 3306 到公网**（安全组/防火墙双重限制）。

### 1.5 Nginx

- 宝塔安装 Nginx 1.24+，启用 `http_ssl_module`、`http_v2_module`、`gzip`。
- 站点级 `client_max_body_size` 与 PHP `upload_max_filesize` 保持一致（附件走 OSS 后可下调）。
- Laravel 伪静态（站点 → 伪静态）：

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### 1.6 Composer 与依赖校验（重要）

```bash
cd /www/wwwroot/api.example.com
export COMPOSER_ALLOW_SUPERUSER=1
/www/server/php/85/bin/php /usr/local/bin/composer --version
/www/server/php/85/bin/php /usr/local/bin/composer check-platform-reqs
/www/server/php/85/bin/php /usr/local/bin/composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
```

- 若 `check-platform-reqs` 报 `ext-*` 缺失：回 §1.2 补扩展。
- 若依赖在 PHP 8.5 下出现弃用告警/致命错误：**先在一台测试机跑全量测试**，再决定"降 PHP 8.4"或"升级 Laravel"，不在生产直接试。
- 锁定 `composer.lock` 入库，生产只用 `composer install`，禁止 `composer update`。

---

## 2. 站点与 HTTPS

### 2.1 新建 API 子域名站点

1. DNS：添加 `api` A 记录指向服务器公网 IP（与主域名同一主体、已完成备案）。
2. 宝塔 → 网站 → 添加站点：
   - 域名：`api.example.com`（不要带端口，不要用 IP）
   - 根目录：`/www/wwwroot/api.example.com/public`（Laravel 必须指向 `public`）
   - PHP 版本：**8.5**
   - 数据库：不在此创建（已单独建库）
3. 目录权限：运行目录设为 `/public`，禁止目录浏览。
4. Nginx 站点配置补充：

```nginx
server {
    listen 80;
    server_name api.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name api.example.com;
    root /www/wwwroot/api.example.com/public;
    index index.php;

    ssl_certificate     /www/server/panel/vhost/cert/api.example.com/fullchain.pem;
    ssl_certificate_key /www/server/panel/vhost/cert/api.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;
    add_header Strict-Transport-Security "max-age=31536000" always;

    client_max_body_size 32m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/tmp/php-cgi-85.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_read_timeout 60;
    }

    # 禁止访问敏感文件
    location ~ /\.(env|git) { deny all; }
    location ~* /(storage|bootstrap/cache)/.*\.(php|log)$ { deny all; }

    access_log /www/wwwlogs/api.example.com.log;
    error_log  /www/wwwlogs/api.example.com.error.log;
}
```

> 说明：宝塔"强制 HTTPS"开关等价于上面的 80→443 跳转，二者取其一，避免重复配置。

### 2.2 SSL 证书

| 方案 | 适用 | 注意事项 |
| --- | --- | --- |
| Let's Encrypt 免费证书 | 测试期、内部使用 | 90 天有效，必须配置自动续签 + 续签后 reload nginx |
| 商业 DV/OV 证书 | 正式对外 | 有效期 1 年，注意到期提醒 |

- 宝塔申请后开启"自动续签"，并确认计划任务中存在续签任务。
- 证书链必须完整（`fullchain.pem`），否则小程序/安卓端可能报证书错误。
- 校验：

```bash
curl -I https://api.example.com/up
echo | openssl s_client -servername api.example.com -connect api.example.com:443 2>/dev/null | openssl x509 -noout -subject -dates
```

- 域名必须支持 TLS 1.2 及以上，禁用 SSLv3/TLS1.0/1.1，禁用弱加密套件。

### 2.3 CORS 与合法请求域名

**CORS**（`config/cors.php`，仅对 H5/浏览器端有意义；小程序原生请求不带 `Origin`，不依赖 CORS）：

```php
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['https://h5.example.com'],  // 按需，禁止 '*'
    'allowed_headers' => ['*'],
    'supports_credentials' => false,
    'max_age' => 86400,
];
```

**微信小程序服务器域名白名单**（微信公众平台 → 开发 → 开发管理 → 服务器域名）：

| 类型 | 填什么 | 要求 |
| --- | --- | --- |
| request 合法域名 | `https://api.example.com` | HTTPS、443、已备案、无 IP、无路径 |
| uploadFile 合法域名 | 附件直传时填 OSS/COS 域名或 API 域名 | 同上 |
| downloadFile 合法域名 | 附件下载/签名 URL 域名 | 同上 |

- 白名单每月修改次数有限，首次就把 API 域名、附件域名一次配齐。
- 若附件走 OSS/COS：对象存储绑定的自定义域名也必须完成备案（或使用云厂商提供的已备案域名），并把该域名加入 downloadFile 白名单。
- 预发布环境域名若也要联调，需单独加入白名单（或使用"开发版/体验版 + 不校验合法域名"仅限开发工具，真机仍需白名单）。

---

## 3. 备案

### 3.1 域名 ICP 备案

| 步骤 | 内容 | 责任方 | 参考时长 |
| --- | --- | --- | --- |
| 1 | 确认主体（个人/企业）与域名实名信息一致 | 负责人 | 1 天 |
| 2 | 在接入商（阿里云/腾讯云/宝塔合作接入商）提交首次备案或新增网站 | 负责人 | 1 天 |
| 3 | 接入商初审（资料、幕布/视频核验） | 接入商 | 1~2 工作日 |
| 4 | 管局审核 | 通信管理局 | 1~20 工作日（常见 3~10） |
| 5 | 获取备案号，页面底部展示备案号并链接工信部 | 负责人 | 即时 |

- 同一主体下新增 `api` 子域名**不需要单独备案**，属于主域名的网站；但域名本身必须完成备案且接入商为当前服务器所在云。
- 服务器更换接入商/云厂商需办理"接入备案"，否则可能被拦截。
- 备案通过后 30 日内完成**公安联网备案**（部分省份强制）。
- 备案期间不得对外提供未备案域名的 Web 服务（可用 `IP + Host` 仅内网调试，或使用已备案的测试域名）。

### 3.2 小程序备案

| 步骤 | 内容 | 参考时长 |
| --- | --- | --- |
| 1 | 微信公众平台 → 设置 → 基本设置 → 小程序备案 → 填写主体信息、负责人信息、服务内容 | 0.5 天 |
| 2 | 上传材料：主体证件、负责人身份证、承诺书、涉及特殊行业的资质（金融/财务类可能需要说明或资质） | 0.5 天 |
| 3 | 平台初审（可能补正 1~2 次） | 1~5 工作日 |
| 4 | 管局审核 | 1~20 工作日（常见 1~7） |
| 5 | 备案号下发，小程序可提交发布审核 | 即时 |

- **顺序**：域名 ICP 备案 → 小程序备案 → 小程序代码提审发布。小程序备案要求主体与域名备案主体一致。
- 财务类小程序在"服务内容"中如实填写（如"家庭记账、财务数据查看"），避免填写与实际功能不符导致驳回。
- 小程序发布前完成备案是强制要求，未备案无法提交审核/发布。

### 3.3 材料清单（提前准备，避免反复补正）

- [ ] 主体证件：营业执照（企业）或身份证（个人），彩色扫描件，清晰无遮挡
- [ ] 负责人身份证正反面 + 手持/核验照片
- [ ] 负责人手机号、邮箱（需可接收验证码，且与备案信息一致）
- [ ] 域名证书（域名注册商后台下载）
- [ ] 备案承诺书/授权书（按接入商模板签字盖章）
- [ ] 服务器/云资源购买凭证（接入商备案要求）
- [ ] 小程序 AppID、小程序名称、服务类目说明
- [ ] 公安备案所需：网站负责人信息、域名、服务器 IP（备案通过后 30 日内）

> 时间预估：域名备案与小程序备案**可部分并行准备材料**，但审核链路串行，整体预留 **3~4 周** 缓冲，不要把上线日期压在备案下证当天。

---

## 4. 应用部署

### 4.1 代码拉取与目录规划

```bash
# 目录约定（示例）
/www/wwwroot/api.example.com          # 代码根
/www/wwwroot/api.example.com/public   # Web 根
/www/backup/family-finance/           # 备份目录
```

```bash
cd /www/wwwroot
git clone <REPO_URL> api.example.com      # 首次
cd api.example.com
git fetch --tags && git checkout <RELEASE_TAG>   # 生产只部署 tag，不部署分支头
git log -1 --oneline
```

- 生产部署**只认 tag/commit**，不使用 `git pull` 直接拉开发分支。
- `.git` 目录不要暴露在 Web 根（已在 §2.1 Nginx 中 deny）。
- 仓库中不得包含 `.env`、`*-local.php`、上传文件、私钥。

### 4.2 安装依赖

```bash
cd /www/wwwroot/api.example.com
export COMPOSER_ALLOW_SUPERUSER=1
/www/server/php/85/bin/php /usr/local/bin/composer install \
  --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-scripts
/www/server/php/85/bin/php /usr/local/bin/composer dump-autoload --optimize --no-dev
```

- `--no-dev` 必须在生产使用；若依赖存在 `post-autoload-dump` 脚本需要 artisan，可在 `.env` 就绪后单独执行 `php artisan package:discover`。
- 若网络受限，配置国内镜像（`composer config -g repo.packagist composer https://mirrors.aliyun.com/composer/`），镜像仅影响下载来源，不改变锁文件版本。

### 4.3 `.env` 配置项清单（只列键名与说明，值由负责人线下填写）

| 分组 | 键 | 说明/示例占位 |
| --- | --- | --- |
| 应用 | `APP_NAME` | `FamilyFinance` |
| 应用 | `APP_ENV` | `production` |
| 应用 | `APP_KEY` | 由 `key:generate` 生成，**不入库不截图** |
| 应用 | `APP_DEBUG` | `false`（生产必须 false） |
| 应用 | `APP_URL` | `https://api.example.com` |
| 应用 | `APP_TIMEZONE` | `Asia/Shanghai` |
| 应用 | `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `zh_CN` / `en` |
| 日志 | `LOG_CHANNEL` / `LOG_LEVEL` | `daily` / `warning`（排障期临时 `debug`） |
| 日志 | `LOG_DAILY_DAYS` | `14` |
| 数据库 | `DB_CONNECTION` | `mysql` |
| 数据库 | `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3306`（独立实例则改端口） |
| 数据库 | `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | 库名/账号/强密码 |
| 会话 | `SESSION_DRIVER` | `redis` 或 `database` |
| 会话 | `SESSION_LIFETIME` / `SESSION_SECURE_COOKIE` | `120` / `true` |
| 缓存 | `CACHE_STORE` | `redis` |
| 队列 | `QUEUE_CONNECTION` | `redis` |
| 队列 | `QUEUE_FAILED_DRIVER` | `database-uuids` |
| Redis | `REDIS_HOST` / `REDIS_PORT` / `REDIS_PASSWORD` / `REDIS_DB` | `127.0.0.1` / `6379` / 密码 / `0` |
| 邮件 | `MAIL_MAILER` / `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` / `MAIL_FROM_ADDRESS` | 用于告警与通知 |
| 微信 | `WECHAT_MINI_APPID` / `WECHAT_MINI_SECRET` | 小程序后台获取，仅存于 `.env` |
| 微信 | `WECHAT_MINI_ENV_VERSION` | `release` |
| 附件 | `FILESYSTEM_DISK` | `local` → 后期 `oss`/`cos` |
| 附件 | `OSS_ACCESS_KEY_ID` / `OSS_ACCESS_KEY_SECRET` / `OSS_BUCKET` / `OSS_ENDPOINT` / `OSS_DOMAIN` | 占位，按云厂商填写 |
| 附件 | `COS_SECRET_ID` / `COS_SECRET_KEY` / `COS_BUCKET` / `COS_REGION` | 占位 |
| 安全 | `SANCTUM_STATEFUL_DOMAINS` | 按实际前端域名 |
| 安全 | `APP_PREVIOUS_KEYS` | 密钥轮换时使用，非必须 |

- `.env` 权限 `600`，属主 `www`；`.env.example` 入库但不得含真实值。
- 配置项增删必须同步更新 `.env.example` 与本文档，避免上线时漏配。
- 敏感值统一存放于团队密码管理器，禁止通过聊天/工单/截图传递。

### 4.4 初始化命令（首次部署）

```bash
cd /www/wwwroot/api.example.com
# 1) 生成应用密钥（只在首次或轮换时执行；已有库数据时轮换需评估加密字段）
/www/server/php/85/bin/php artisan key:generate --force

# 2) 存储软链
/www/server/php/85/bin/php artisan storage:link

# 3) 数据库迁移（生产必须 --force，执行前先备份，见 §6）
/www/server/php/85/bin/php artisan migrate --force

# 4) 缓存与优化
/www/server/php/85/bin/php artisan config:cache
/www/server/php/85/bin/php artisan route:cache
/www/server/php/85/bin/php artisan view:cache
/www/server/php/85/bin/php artisan event:cache

# 5) 健康检查
curl -s https://api.example.com/up
```

- 迁移策略：**只允许向前迁移**；破坏性变更（删列/改类型）拆成"先加新列→双写/回填→切读→再删旧列"多版本发布。
- `key:generate` 会改变已有加密数据可读性，若库里已有加密字段（如账号、金额备注），**禁止随意重新生成**。
- 生产环境 `APP_DEBUG=false` 时，`config:cache` 后修改 `.env` 必须重新 `config:cache` 才生效。

### 4.5 目录权限

```bash
cd /www/wwwroot/api.example.com
chown -R www:www .
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod -R 775 storage bootstrap/cache
chmod 600 .env
```

- 属主必须是 PHP-FPM 运行用户（宝塔默认 `www`），不要用 `root` 或 `755` 全开。
- `storage`、`bootstrap/cache` 需可写；其余目录**不需要**写权限。

### 4.6 队列

宝塔 → 软件商店 → 进程守护管理器（Supervisor）：

```ini
[program:ff-worker]
process_name=%(program_name)s_%(process_num)02d
command=/www/server/php/85/bin/php /www/wwwroot/api.example.com/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600 --timeout=120
directory=/www/wwwroot/api.example.com
user=www
autostart=true
autorestart=true
numprocs=2
redirect_stderr=true
stdout_logfile=/www/wwwlogs/ff-worker.log
stopwaitsecs=3600
```

- 发布后必须 `queue:restart`，让 worker 加载新代码。
- `failed_jobs` 表需定期检查；失败任务保留策略在 `config/queue.php` 设定。
- 队列任务需幂等（重试不重复扣款/重复写账）。

### 4.7 定时任务

宝塔 → 计划任务 → Shell 脚本，每分钟：

```bash
cd /www/wwwroot/api.example.com && /www/server/php/85/bin/php artisan schedule:run >> /dev/null 2>&1
```

- 首次上线先 `schedule:list` 确认任务清单，避免误跑数据初始化任务。
- 长任务用 `schedule:run` + `withoutOverlapping()`，避免堆积。

---

## 5. 附件存储（本地 → OSS/COS）

### 5.1 切换方案

| 阶段 | 方案 | 说明 |
| --- | --- | --- |
| 上线初期 | `local` disk（`storage/app/private` 或 `public`） | 简单可控，但扩容与备份成本高，仅作过渡 |
| 正式 | `oss`（阿里云）或 `cos`（腾讯云） | 私有读 + 签名 URL，服务器不落附件 |

1. 安装适配器（示例，按选定云厂商二选一）：

```bash
/www/server/php/85/bin/php /usr/local/bin/composer require league/flysystem-aws-s3-v3:^3.0   # S3 兼容
# 或使用云厂商官方 SDK / 社区适配包，具体以选型为准
```

2. `config/filesystems.php` 增加 disk（键名占位，值来自 `.env`）：

```php
'oss' => [
    'driver' => 's3',
    'key' => env('OSS_ACCESS_KEY_ID'),
    'secret' => env('OSS_ACCESS_KEY_SECRET'),
    'region' => env('OSS_REGION'),
    'bucket' => env('OSS_BUCKET'),
    'endpoint' => env('OSS_ENDPOINT'),
    'url' => env('OSS_DOMAIN'),
    'visibility' => 'private',
    'throw' => true,
],
```

3. 切换步骤（零停机）：

| 步骤 | 动作 | 校验 |
| --- | --- | --- |
| 1 | 创建 Bucket：私有读写、同地域、开启版本控制（可选） | 控制台可见 |
| 2 | 配置 RAM 子账号，只授予该 Bucket 的读写权限，**不用主账号 AK** | 最小权限校验 |
| 3 | 部署新 disk 配置，`FILESYSTEM_DISK=oss`，但上传先"双写"或仅新文件走云 | 新上传可读 |
| 4 | 历史文件迁移：`rclone`/`ossutil`/`coscmd` 同步 `storage/app` 到 Bucket，保留相对路径 | 抽检 20 个文件 |
| 5 | 数据表存**相对路径**（不存完整 URL），域名切换无需改库 | 检查字段 |
| 6 | 代码统一走 `Storage::disk()` 门面，禁止硬编码本地路径 | 全局搜索 `storage_path(`/`/storage/` |
| 7 | 旧文件保留 30 天只读，确认无回滚需求后清理 | 备份留存 |

4. 本地 disk 下线前必须确认：导出/打印/对账等后台功能不依赖本地物理路径。

### 5.2 签名 URL

- 附件（账单、凭证、发票、家庭成员的财务截图）一律**私有读**，通过临时签名 URL 访问：

```php
// 有效期按场景设置，建议 5~15 分钟
$url = Storage::disk('oss')->temporaryUrl($path, now()->addMinutes(10));
```

- 小程序侧拿到的必须是短时效 URL；**不要把 AK/SK 或永久 URL 下发到客户端**。
- 若使用 CDN：CDN 回源鉴权 + 私有 Bucket，CDN 侧配置 URL 鉴权（A/B/C 型），并限制 Referer/防盗链。
- 上传建议：小程序直传（STS 临时凭证，有效期 ≤ 30 分钟，限制前缀与大小），或经 API 中转（受 `upload_max_filesize` 与 Nginx `client_max_body_size` 限制）。
- Bucket 需开启：服务端加密（可选）、日志、跨域规则（仅允许业务域名）、防止公共读误配置。

---

## 6. 备份与回滚

### 6.1 备份策略

| 对象 | 方式 | 频率 | 保留 | 存放 |
| --- | --- | --- | --- | --- |
| MySQL | `mysqldump --single-transaction --routines --triggers` | 每日 02:00 | 本地 7 天 + 异地 30 天 | 本地 `/www/backup` + OSS/COS |
| 代码 | Git tag + release 压缩包 | 每次发布 | 保留最近 5 个版本 | 异地对象存储 |
| `.env` | 加密后单独备份（密码管理器） | 变更时 | 长期 | 密码管理器 |
| 附件 | 对象存储版本控制/跨区域复制 | 实时/每日 | 30 天 | 云厂商 |
| 整机 | 云快照 | 每周 | 2 份 | 云平台 |

```bash
# 数据库备份示例（密码从受限配置文件读取，不出现在命令行历史）
mysqldump --defaults-extra-file=/www/backup/.my.cnf \
  --single-transaction --quick --routines --triggers --events \
  family_finance | gzip > /www/backup/family_finance_$(date +%F_%H%M).sql.gz
```

- 备份文件加密（`gpg`/`openssl enc`）后再上传对象存储；Bucket 私有。
- 备份任务失败必须告警（脚本判断退出码 + 文件大小阈值）。
- 备份不得与生产同盘、同账号单点。

### 6.2 恢复演练（上线前必须做一次）

1. 在测试库执行恢复：`gunzip -c xxx.sql.gz | mysql -h127.0.0.1 -u<user> -p <test_db>`。
2. 校验：表数量、关键表行数、最新一笔记录时间、金额汇总与生产一致。
3. 记录恢复耗时（RTO 目标：≤ 30 分钟）与可接受数据丢失窗口（RPO 目标：≤ 24 小时，重要数据建议提高到 1 小时 binlog）。
4. 开启 binlog 并保留 7 天，支持按时间点恢复（PITR）。
5. 演练记录归档，注明执行人、时间、结果、问题。

### 6.3 发布与回滚步骤

**发布（每次）**

```bash
cd /www/wwwroot/api.example.com
/www/server/php/85/bin/php artisan down --retry=60          # 维护模式（可选，短窗口）
git fetch --tags && git checkout <NEW_TAG>
/www/server/php/85/bin/php /usr/local/bin/composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
/www/server/php/85/bin/php artisan migrate --force           # 迁移前已备份
/www/server/php/85/bin/php artisan config:cache
/www/server/php/85/bin/php artisan route:cache
/www/server/php/85/bin/php artisan view:cache
/www/server/php/85/bin/php artisan queue:restart
/www/server/php/85/bin/php artisan up
curl -s https://api.example.com/up
```

**回滚（判定：健康检查失败、核心接口 5xx、小程序无法登录/记账）**

| 场景 | 动作 | 注意 |
| --- | --- | --- |
| 仅代码问题、迁移无破坏性变更 | `git checkout <PREV_TAG>` → `composer install` → `config:cache` → `queue:restart` → `up` | 最快，5 分钟内 |
| 迁移已执行且不可逆 | **不执行 `migrate:rollback`**（可能再次破坏数据）；用备份恢复到新库 → 切 `.env` 指向 | 需评估数据丢失窗口，停写 |
| 配置/缓存问题 | `config:clear` / `cache:clear` → 重新缓存 | 排查 `.env` 是否被覆盖 |
| 附件/存储问题 | `.env` 切回 `FILESYSTEM_DISK=local` | 需保证本地仍保留近期文件 |

- 回滚前置：每次发布前记录当前 tag、备份数据库、记录 `.env` 校验和。
- 回滚后必须复盘并补测试，不允许"回滚即结束"。
- 禁止在未备份的情况下执行 `migrate:fresh`、`db:wipe`。

---

## 7. 监控与日志

### 7.1 应用日志

- `LOG_CHANNEL=daily`，`LOG_LEVEL=warning`；保留 14 天，磁盘告警阈值提前设置。
- 关键业务（登录、记账写入、导出、删除）单独通道记录，含用户 ID、请求 ID，**不记录金额明文以外的敏感信息与凭据**。
- 日志目录 `storage/logs` 不对外可访问（Nginx 已 deny）。
- 错误上报：接入 Sentry/自建日志聚合（可选），至少做到"异常有告警"。

### 7.2 慢查询

```sql
SHOW VARIABLES LIKE 'slow_query_log';
SHOW VARIABLES LIKE 'long_query_time';
-- 分析
pt-query-digest /www/server/data/mysql-slow.log
```

- 阈值 `long_query_time=1`，每周review Top 10 慢 SQL，补充索引。
- 财务汇总类查询避免全表扫描，必要时加汇总表/缓存。

### 7.3 磁盘与资源

```bash
df -h
du -sh /www/wwwlogs /www/backup /www/wwwroot/api.example.com/storage/logs
free -m
```

- 宝塔"监控"开启 CPU/内存/磁盘/负载，阈值告警（磁盘 80%、内存 85%）。
- 日志轮转（logrotate 或宝塔日志切割），避免单文件撑满磁盘。

### 7.4 证书与域名到期

```bash
# 证书剩余天数
echo | openssl s_client -servername api.example.com -connect api.example.com:443 2>/dev/null \
  | openssl x509 -noout -enddate
# 域名到期（whois，或注册商控制台）
whois example.com | grep -i "expiry\|expiration"
```

- 到期提醒：证书 ≤ 30 天、域名 ≤ 60 天必须提醒到负责人（日历 + 宝塔告警双通道）。
- Let's Encrypt 自动续签任务需验证一次"续签后自动 reload nginx 生效"。
- 小程序侧：微信后台"服务器域名"配置变更、AppSecret 重置都会影响调用，变更需登记。

### 7.5 可用性监控

- 外部拨测 `https://api.example.com/up`，1 分钟一次，连续 3 次失败告警。
- 队列积压监控：`queue:monitor` 或定期统计 `jobs` 表行数。
- 告警通道：邮件 + 企业微信/钉钉机器人（webhook 存 `.env` 或配置中心）。

---

## 8. 上线检查清单

> 勾选规则：每项必须由执行人确认并在发布记录中留痕；带 ⚠ 的为阻塞项，未完成不得上线。

### 8.1 环境与依赖

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | PHP 8.5 已安装且 FPM/CLI 均可用 | `php -v` 显示 8.5.x，socket 存在 | 面板版本过低无 8.5 | 宝塔面板版本 |
| ☐ | 必需扩展齐全 | `php -m` 含 fileinfo/openssl/pdo_mysql/mbstring/bcmath/curl/gd/zip/intl/redis/opcache | 缺 bcmath 导致金额计算异常 | §1.2 清单 |
| ☐ | PHP 配置基线生效 | `memory_limit`/`upload_max_filesize`/`date.timezone` 符合 §1.2 | 上传失败、时间错乱 | 无 |
| ☐ | 与 PHP 7.4 站点隔离 | 两站点各自 socket、扩展、FPM 进程独立 | 串版本导致 500 | 现有站点清单 |
| ☐ | Composer 用 8.5 解释器 | `composer --version` 正常运行 | 用 7.4 跑依赖解析失败 | 无 |
| ☐ ⚠ | `composer check-platform-reqs` 通过 | 无缺失扩展、无版本冲突 | Laravel 11 对 8.5 兼容性 | 依赖锁文件 |
| ☐ | MySQL 5.7.8+ / 8.x 兼容版本与独立实例/端口 | 生产推荐 8.0 或 8.4 LTS；5.7 已 EOL，老站点实例不受影响 | 升级原实例影响老业务 | 现有 DB 拓扑 |
| ☐ | 数据库/账号已建，权限最小化 | 仅业务库 DML/DDL，无全局权限 | 权限过大 | DBA 执行 |
| ☐ | MySQL 仅监听 127.0.0.1 | 公网无法连 3306 | 数据泄露 | 安全组 |
| ☐ | 字符集与时区正确 | utf8mb4 + utf8mb4_unicode_ci / +08:00，无 0900 系列排序规则 | 中文乱码、时间偏移 | 无 |
| ☐ | Nginx 已装且支持 http2/ssl | `nginx -V` 含对应模块 | 无法启用 HTTPS | 无 |

### 8.2 站点与 HTTPS

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | `api` 子域名 DNS 已解析 | `dig api.example.com` 指向本机 IP | 解析未生效导致证书签发失败 | 域名管理权限 |
| ☐ ⚠ | 站点根目录指向 `public` | 访问不暴露 `.env`、`storage` | 源码/配置泄露 | 无 |
| ☐ | 站点 PHP 版本为 8.5 | 面板站点设置显示 8.5 | 版本串用 | §1.3 |
| ☐ ⚠ | SSL 证书已部署且链完整 | 浏览器/`openssl` 校验无告警 | 小程序真机请求失败 | 域名备案 |
| ☐ | 强制 HTTPS 跳转生效 | http 301 → https | 混合内容告警 | 证书 |
| ☐ | TLS 1.2+ 且禁用弱套件 | 扫描无 TLS1.0/1.1 | 审核不通过、安全风险 | 无 |
| ☐ | HSTS 已开启（确认后） | 响应头含 `Strict-Transport-Security` | 开启后难回退，需确认 | 证书稳定 |
| ☐ | CORS 白名单为具体域名 | 不含 `*`，仅业务域名 | 任意站点可调 API | 前端域名确定 |
| ☐ ⚠ | 小程序 request 合法域名已配置 | 后台显示 `https://api.example.com` | 真机请求被拦截 | 备案通过 |
| ☐ | uploadFile/downloadFile 域名已配置 | 含附件域名 | 上传/下载失败 | 附件域名备案 |

### 8.3 备案与合规

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ ⚠ | 域名 ICP 备案已通过 | 工信部可查，备案号有效 | 未备案无法上线 | 主体材料 |
| ☐ | 备案接入商与服务器一致 | 接入商为当前云厂商 | 被拦截/注销 | 云账号 |
| ☐ | 网站底部展示备案号并链接工信部 | 页面可见 | 合规检查 | 前台页面 |
| ☐ | 公安联网备案已完成（如需） | 有备案号 | 地方强制要求 | ICP 备案通过 |
| ☐ ⚠ | 小程序备案已通过 | 微信后台显示"已备案" | 无法提交发布审核 | 主体一致 |
| ☐ | 小程序类目/服务内容与实际功能一致 | 审核描述与功能匹配 | 驳回重提，延误上线 | 产品说明 |
| ☐ | 隐私政策与用户协议已就位 | 小程序内可访问，含数据收集说明 | 审核驳回、合规风险 | 法务/负责人 |

### 8.4 应用部署

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | 代码按 tag 部署 | `git describe --tags` 与发布单一致 | 部署到分支头不可复现 | 发布单 |
| ☐ | `composer install --no-dev` 成功 | 无 dev 包，autoload 已优化 | 带上调试包 | 网络/镜像 |
| ☐ | `.env` 已按 §4.3 全量配置 | 键无遗漏、无真实值入库 | 漏配导致运行时报错 | 负责人提供值 |
| ☐ ⚠ | `APP_ENV=production`、`APP_DEBUG=false` | 报错页不暴露堆栈 | 信息泄露 | 无 |
| ☐ | `APP_KEY` 已生成并妥善保存 | 加解密正常 | 数据不可解密 | 首次部署/轮换评估 |
| ☐ | `APP_URL` 为 https 正式域名 | 生成 URL 正确 | 回调/签名地址错误 | 域名 |
| ☐ ⚠ | 迁移已执行且幂等 | `migrate:status` 全部 Ran | 结构不一致 | 备份完成 |
| ☐ | 迁移前已做数据库备份 | 备份文件可读、大小合理 | 无法回滚 | 备份任务 |
| ☐ | `storage:link` 已执行 | `public/storage` 软链存在 | 附件 404 | 无 |
| ☐ | 配置/路由/视图缓存已生成 | `artisan about` 显示 cached | 性能与配置不一致 | 无 |
| ☐ | `storage`、`bootstrap/cache` 权限正确 | 属主 www，775 | 写入失败 500 | 无 |
| ☐ | `.env` 权限 600 | 非 www 不可读 | 凭据泄露 | 无 |
| ☐ | 队列守护进程已启动 | Supervisor 状态 RUNNING，2 进程 | 异步任务不执行 | Redis |
| ☐ | 队列 `failed_jobs` 为空或已处理 | 无堆积失败 | 任务丢失 | 无 |
| ☐ | 发布后 `queue:restart` 已执行 | worker 加载新代码 | 旧代码继续跑 | 无 |
| ☐ | 定时任务已配置并验证 | `schedule:list` 正常，执行日志有输出 | 对账/提醒不触发 | crontab 权限 |
| ☐ | 健康检查 `/up` 返回 200 | curl 校验 | 无法探活 | 无 |
| ☐ | 核心接口冒烟通过 | 登录、记账增删改查、列表、导出 | 上线即故障 | 测试账号 |

### 8.5 附件存储

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | Bucket 已创建且为私有读 | 匿名访问被拒 | 财务附件泄露 | 云账号 |
| ☐ | 使用 RAM 子账号最小权限 | 仅目标 Bucket 读写 | 主账号 AK 泄露风险大 | 云 IAM |
| ☐ | disk 配置已加入 `filesystems.php` | `Storage::disk('oss')->put()` 成功 | 配置错误上传失败 | 无 |
| ☐ | 历史附件已迁移并抽检 | 抽样 20 个文件可下载 | 历史凭证丢失 | 迁移工具 |
| ☐ | 代码统一使用 `Storage` 门面 | 无硬编码本地路径 | 切换后 404 | 代码审查 |
| ☐ | 签名 URL 有效期合理 | 5~15 分钟，过期不可访问 | 链接泄露长期可读 | 无 |
| ☐ | 小程序直传使用 STS 临时凭证 | 凭证 ≤ 30 分钟、限制前缀 | 长期凭证下发客户端 | 云 STS |
| ☐ | Bucket 跨域/防盗链策略已配置 | 仅业务域名可访问 | 盗链与流量损失 | 无 |

### 8.6 备份、回滚与发布

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | 数据库每日备份任务已生效 | 连续 3 天有备份文件 | 故障无恢复点 | 计划任务 |
| ☐ | 备份异地存储且加密 | 对象存储可见、可解密 | 单点丢失 | 云存储 |
| ☐ | binlog 已开启并保留 7 天 | `SHOW BINARY LOGS` 正常 | 无法 PITR | MySQL 配置 |
| ☐ ⚠ | 恢复演练已完成并记录 | 恢复耗时 ≤ 30 分钟，数据校验一致 | 真故障时不会恢复 | 测试库 |
| ☐ | 发布前 tag 与回滚 tag 已记录 | 发布单含新旧 tag | 无法快速回滚 | 发布流程 |
| ☐ | 回滚脚本/步骤已演练 | 代码回滚 5 分钟内完成 | 故障时长不可控 | 无 |
| ☐ | 维护模式与公告方案已确定 | `artisan down/up` 可用 | 发布期用户报错 | 无 |

### 8.7 监控与日志

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | 应用日志通道与级别正确 | `storage/logs` 按日切割 | 排障无日志/磁盘打满 | 无 |
| ☐ | 日志中无凭据/敏感信息 | 抽查无 AK、密码、完整身份证 | 合规风险 | 代码审查 |
| ☐ | 慢查询日志已开启 | `slow_query_log=ON` | 性能问题不可见 | MySQL 配置 |
| ☐ | 磁盘/内存告警阈值已设 | 80%/85% 触发通知 | 磁盘满导致宕机 | 宝塔监控 |
| ☐ | 证书到期提醒已配置 | ≤30 天提醒到人 | 证书过期小程序全挂 | 日历/监控 |
| ☐ | 域名到期提醒已配置 | ≤60 天提醒到人 | 域名过期业务中断 | 注册商 |
| ☐ | 外部拨测 `/up` 已启用 | 1 分钟一次，失败告警 | 故障发现滞后 | 拨测服务 |
| ☐ | 队列积压监控已启用 | 积压阈值告警 | 异步任务延迟 | 监控 |
| ☐ | 告警通道可用 | 测试告警已收到 | 故障无人知晓 | 邮件/机器人 |

### 8.8 上线窗口与依赖确认

| 完成 | 检查项 | 验收标准 | 风险 | 依赖 |
| --- | --- | --- | --- | --- |
| ☐ | 小程序账号可用且管理员可登录 | 能进入开发管理 | 无法配置域名/提审 | 小程序账号 |
| ☐ | 小程序 AppID/AppSecret 已配置 | 服务端可换取 session | 登录失败 | 小程序账号 |
| ☐ | 小程序代码已上传体验版并真机验证 | 真机可登录、记账、看报表 | 模拟器正常真机失败 | 合法域名 |
| ☐ | 上线时间避开备案/审核等待期 | 发布日 ≥ 备案通过日 | 无法发布 | 备案进度 |
| ☐ | 上线窗口与值守人已确定 | 有人值守 ≥ 2 小时 | 故障无人处理 | 团队排期 |
| ☐ | 发布记录模板已准备 | 含 tag、备份、校验、回滚点 | 事后无法追溯 | 无 |
| ☐ | 已知问题与降级方案已确认 | 列明不可用功能及提示 | 用户困惑 | 产品 |

---

## 附录 A：一键核对命令（只读，供执行人自查）

```bash
cd /www/wwwroot/api.example.com

# 版本与扩展
/www/server/php/85/bin/php -v
/www/server/php/85/bin/php -m | grep -E 'fileinfo|openssl|pdo_mysql|mbstring|bcmath|curl|gd|zip|intl|redis|Zend OPcache'

# 框架状态
/www/server/php/85/bin/php artisan --version
/www/server/php/85/bin/php artisan about
/www/server/php/85/bin/php artisan migrate:status

# 站点可达性
curl -sS -o /dev/null -w '%{http_code}\n' https://api.example.com/up
curl -sSI https://api.example.com | grep -iE 'strict-transport|server'

# 证书
echo | openssl s_client -servername api.example.com -connect api.example.com:443 2>/dev/null | openssl x509 -noout -dates

# 权限
ls -ld storage bootstrap/cache public/storage
stat -c '%U:%G %a %n' .env

# 队列与计划任务
/www/server/php/85/bin/php artisan queue:monitor redis:default --max=100
/www/server/php/85/bin/php artisan schedule:list

# 磁盘
df -h /www
```

## 附录 B：待确认信息（上线前由负责人补齐，勿写入仓库）

| 项 | 状态 | 负责人 | 备注 |
| --- | --- | --- | --- |
| 正式域名与备案号 | 待确认 | | 备案通过后回填 |
| 服务器 IP / 云厂商 / 接入商 | 待确认 | | 影响接入备案 |
| 小程序名称 / AppID / 主体 | 待确认 | | 需与备案主体一致 |
| 附件选型（OSS 还是 COS） | 待确认 | | 影响 SDK 与签名实现 |
| 备份保留与 RPO/RTO 目标 | 待确认 | | 默认 7/30 天、24h/30min |
| 告警接收人与通道 | 待确认 | | 邮件 + 企业微信/钉钉 |
| 上线窗口与值守安排 | 待确认 | | 建议工作日上午 |

> 本文档为准备清单，所有命令与配置均为待执行方案。生产操作前须说明变更内容与回滚方式，经确认后执行，并在发布记录中留痕。文档中不含任何真实密码、AK/SK、AppSecret 或证书私钥。
