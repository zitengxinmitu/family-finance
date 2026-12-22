/**
 * 全局配置
 * baseUrl 必须是 HTTPS，并在微信公众平台「开发 - 开发设置 - 服务器域名」中配置为 request/uploadFile 合法域名。
 * useMock = true 时所有接口走本地 mock 数据层（mock/index.js），无需后端即可预览。
 * 运行期可在「我的 - 设置」里临时切换数据源，无需改代码。
 */
const config = {
  // 后端 API 前缀，接口统一 /api/v1
  baseUrl: 'https://api.example.com/api/v1',
  // 是否使用本地 mock 数据
  useMock: true,
  // mock 模拟网络延迟（毫秒），便于观察 loading 态
  mockDelay: 260,
  // 请求超时（毫秒）
  timeout: 15000,
  // 产品名，仅用于展示
  appName: '家庭账本'
}

module.exports = config
