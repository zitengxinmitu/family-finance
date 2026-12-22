# 家庭账本 · 微信小程序前端 MVP

原生微信小程序（WXML / WXSS / JS）实现，**未引入任何第三方 UI 库**，图表用原生 Canvas 2D 绘制。
后端未就绪时可通过内置 mock 数据层完整体验所有页面，后端就绪后改一个开关即可切到真实接口。

---

## 1. 用微信开发者工具打开

1. 打开「微信开发者工具」→ 导入项目 → 目录选择本文件夹 `family-finance-miniprogram`。
2. AppID：`project.config.json` 中为占位值 `wx0000000000000000`，请替换成自己的小程序 AppID（或在导入时选择「测试号」）。
3. 基础库建议 ≥ 3.0.0（`project.config.json` 中已填 3.5.5），需要 Canvas 2D、`wx.chooseMedia`、`showModal editable` 等能力。
4. 编译后默认进入「首页」Tab。mock 模式下无需后端、无需配置域名即可看到完整数据。

> `appid`、`baseUrl`、`AppSecret` 均在配置文件中集中管理，代码里没有硬编码任何 AppID / Secret / token。

## 2. 配置合法请求域名

真实接口要求 HTTPS，并在微信公众平台配置合法域名：

1. 登录 [微信公众平台](https://mp.weixin.qq.com) → 开发 → 开发管理 → 开发设置 → 服务器域名。
2. `request 合法域名`：填写接口域名，例如 `https://api.your-domain.com`（不能带路径、不能带端口、必须 HTTPS 且已备案）。
3. `uploadFile 合法域名`：上传票据附件需要单独配置同一个域名。
4. 本地联调可在开发者工具「详情 → 本地设置 → 勾选『不校验合法域名、web-view（业务域名）、TLS 版本以及 HTTPS 证书』」，该选项仅开发工具生效，真机必须配置正式域名。

## 3. 切换 mock / 真实接口

两个位置，任选其一：

**方式一：改配置（推荐，代码即约定）**

```js
// config/config.js
module.exports = {
  baseUrl: 'https://api.example.com/api/v1', // 换成自己的后端地址（HTTPS）
  useMock: true,                              // true = 本地 mock；false = 真实接口
  mockDelay: 260,                             // mock 模拟网络延迟
  timeout: 15000
}
```

**方式二：运行期切换（联调时更方便）**

「我的 → 设置」里打开/关闭「使用本地 Mock 数据」开关，开关记录在 Storage（`ff_use_mock`），关闭后立即走 `baseUrl`。
该页还可以复制接口地址、重新登录、重置 mock 演示数据。

mock 数据保存在 Storage（`ff_mock_db_v1`），新增/编辑/删除流水、修改预算都会保留，可随时在设置页重置。

## 4. 接口约定

- 统一前缀：`baseUrl` + `/api/v1`（`config.baseUrl` 已包含 `/api/v1`）
- 鉴权：`Authorization: Bearer <token>`
- 登录：`wx.login` 拿 `code` → `POST /auth/login {code}` → 返回 `{ token, user }`，token 只写入 Storage
- 失效处理：任意接口返回 401 时自动 `wx.login` 静默重登并重试一次，业务页面无感知
- 响应结构兼容 `{code, message, data}` 包装与裸对象两种形式

| 方法 | 路径 | 用途 |
| --- | --- | --- |
| POST | `/auth/login` | 用 code 换 token |
| GET | `/me` | 当前用户 + 当前家庭 |
| GET | `/families` | 家庭列表（含 `current_family_id`） |
| POST | `/families/{id}/switch` | 切换当前家庭（mock 提供） |
| GET | `/families/{id}/members` | 家庭成员 |
| GET | `/accounts` | 账户列表 |
| GET | `/categories?type=expense\|income` | 分类 |
| GET | `/transactions?month&category_id&account_id&member_id&keyword&page&page_size` | 流水分页（返回 `{list,page,page_size,total,has_more}`） |
| POST | `/transactions` | 新增流水 |
| PUT | `/transactions/{id}` | 编辑流水 |
| DELETE | `/transactions/{id}` | 删除流水 |
| GET | `/budgets?month` | 预算（总预算 + 分类预算的已用/占比） |
| PUT | `/budgets` | 保存总预算 / 分类预算（mock 提供） |
| GET | `/reports/monthly?month` | 月度报表（收支、分类占比、成员对比、近 6 个月趋势） |
| GET | `/reports/budget-vs-actual?month` | 预算 vs 实际 |
| GET | `/announcements?family_id` | 当前家庭可见的已发布公告列表（返回 `{list}`，真实接口为数组） |
| GET | `/announcements/{id}?family_id` | 公告详情（仅已发布且对当前家庭可见） |
| POST | `/uploads` | 附件上传（`wx.uploadFile`，字段名 `file`，返回 `{url}`） |

流水字段：`type(expense/income/transfer)`、`amount`、`category_id`、`account_id`、`to_account_id`（转账）、`member_id`、`date(YYYY-MM-DD)`、`note`、`attachments[]`。
前端还会读取后端补充的展示字段（`category_name/category_color/category_icon/member_name/account_name/to_account_name`），缺失时有兜底文案。

## 5. 页面清单

| 页面 | 路径 | 说明 |
| --- | --- | --- |
| 首页 | `pages/index/index` | 本月结余大数字、收支两栏、总预算进度条、最新公告卡片、分类预算卡片、最近 5 笔流水、右下角悬浮「记一笔」 |
| 记一笔 | `components/record-sheet` | 半屏弹层 + 自定义数字键盘；支出/收入/转账切换；分类宫格 + 最近使用；账户/成员默认上次选择；备注与附件可折叠（`wx.chooseMedia` + `wx.uploadFile`） |
| 流水 | `pages/transactions/index` | 按日分组、日期吸顶、左滑编辑/删除、筛选抽屉（月份/分类/账户/成员）、搜索备注、分页加载 |
| 报表 | `pages/report/index` | 分类占比环形图（Canvas）、近 6 个月趋势（Canvas 双柱）、成员支出对比、每块图表下一句结论文案 |
| 我的 | `pages/profile/index` | 用户/家庭信息 + 家庭、成员、账户、分类、预算、设置入口 |
| 设置 | `pages/settings/index` | mock/真实接口切换、接口地址、登录状态与重新登录、重置 mock 数据 |
| 家庭 | `pages/family/index` | 家庭列表与切换当前家庭 |
| 成员 | `pages/members/index` | 头像堆叠 + 角色标签（创建者/管理员/成员） |
| 账户 | `pages/accounts/index` | 账户总余额与账户明细 |
| 分类 | `pages/categories/index` | 支出/收入分类切换查看 |
| 预算 | `pages/budgets/index` | 月度总预算与分类预算进度，点击金额修改，附预算 vs 实际 |
| 公告详情 | `pages/announcement/detail` | 查看公告标题、可见范围、发布时间与正文；首页「最新公告」卡片点击进入 |

原生 tabBar 四项：首页、流水、报表、我的（图标在 `assets/tabbar/`，未选中 #8A9099、选中 #0E7490）。

## 6. 记一笔：3 次点击完成

1. 点右下角「记一笔」→ 弹层打开；
2. 在自定义键盘上输入金额（账户、成员、分类已回填上次选择）；
3. 点键盘右侧「完成」→ 保存并刷新列表。

分类默认值来自最近使用（Storage `ff_recent_categories`），账户/成员来自 `ff_last_account`、`ff_last_member`。
如需改分类、账户、成员、日期、备注或附件，再额外点击即可；转账类型需要选择「转入账户」。

## 7. 视觉规范

| 用途 | 色值 |
| --- | --- |
| 页面背景 | `#F7F8FA` |
| 卡片 | `#FFFFFF` |
| 主色 | `#0E7490` |
| 主文字 | `#1F2329` |
| 次要文字 | `#8A9099` |
| 分割线 | `#EEF0F2` |
| 收入 | `#12B76A` |
| 超支 | `#F04438` |

卡片圆角 24rpx、主按钮圆角 16rpx、动效统一 200ms（`app.wxss` 中定义了 `--primary` 等变量与通用卡片/按钮/进度条样式）。

## 8. 目录结构

```
family-finance-miniprogram/
├── app.js / app.json / app.wxss      # 入口、页面与 tabBar 配置、全局主题
├── project.config.json               # 开发者工具配置（appid 为占位值）
├── sitemap.json
├── config/config.js                  # baseUrl + useMock 开关
├── utils/
│   ├── request.js                    # 请求封装、Bearer、401 静默重登、uploadFile
│   ├── format.js                      # 金额/日期/月份格式化
│   └── prefs.js                       # 上次选择与最近使用分类
├── mock/
│   ├── index.js                       # mock 路由（与真实接口同路径）
│   └── data.js                        # 演示数据（近 6 个月流水）
├── components/
│   ├── record-sheet/                  # 记一笔半屏弹层
│   ├── number-keyboard/               # 自定义数字键盘
│   ├── category-grid/                 # 分类宫格
│   └── empty-state/                   # 空态
├── assets/tabbar/                     # tabBar 图标（PNG）
└── pages/                             # 首页/流水/报表/我的/设置/家庭/成员/账户/分类/预算/公告详情
```

## 9. 如何验证

1. mock 模式编译：首页应出现本月结余、收支、总预算进度、分类预算、最近 5 笔流水。
2. 点「记一笔」→ 输金额 → 完成：首页与流水页数据同步更新（数据版本号 `dataVersion` 驱动刷新）。
3. 流水页：左滑任一流水出现「编辑 / 删除」；筛选抽屉选择分类/账户/成员后点「查看结果」；搜索框输入备注关键字过滤。
4. 报表页：切换月份后环形图、趋势图重绘，结论文案随之变化。
5. 我的 → 设置：关闭「使用本地 Mock 数据」后，请求会打到 `config.baseUrl`，可用来对接后端联调。
