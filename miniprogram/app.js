/**
 * 家庭账本 - 小程序入口
 * 启动时用 wx.login 换取 token（mock 模式直接拿模拟 token），
 * 页面通过 app.ensureReady() 等待登录完成后再取数。
 */

const { login } = require('./utils/request')
const config = require('./config/config')

App({
  globalData: {
    user: null,
    family: null,
    // 数据版本号：记一笔 / 删除 / 切换家庭后自增，页面 onShow 时据此决定是否重新取数
    dataVersion: 0,
    config: config
  },

  onLaunch () {
    this.ensureReady().catch(function () {
      // 启动登录失败不阻塞界面，页面请求时会再次触发静默登录
    })
  },

  /** 确保已登录，返回 Promise */
  ensureReady () {
    if (!this._ready) {
      const that = this
      this._ready = login().then(function (data) {
        that.globalData.user = data.user || null
        return data
      }).catch(function (err) {
        that._ready = null
        throw err
      })
    }
    return this._ready
  },

  /** 标记业务数据已变化 */
  markDirty () {
    this.globalData.dataVersion += 1
  },

  /** 重置登录状态（退出登录 / 切换环境后调用） */
  resetLogin () {
    this._ready = null
    this.globalData.user = null
  }
})
