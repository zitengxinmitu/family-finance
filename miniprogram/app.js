/**
 * 家庭账本 - 小程序入口
 * 启动时用 wx.login 换取 token（mock 模式直接拿模拟 token），
 * 页面通过 app.ensureReady() 等待登录完成后再取数。
 */

const { login, request } = require('./utils/request')
const { currentFamily, listOf } = require('./utils/family')
const { tintClass } = require('./utils/tint')
const config = require('./config/config')

App({
  globalData: {
    user: null,
    family: null,
    // 当前家庭的账户 / 分类 / 成员共用数据，首页 loadMeta 与 record-sheet 复用同一份
    meta: null,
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

  /** 拉取当前家庭 meta（账户 / 分类 / 成员），并发与缓存去重 */
  loadMeta (options) {
    const opts = options || {}
    if (opts.force) this.invalidateMeta()
    if (this.globalData.meta) return Promise.resolve(this.globalData.meta)
    if (this._metaPromise) return this._metaPromise

    const that = this
    const ready = this.ensureReady ? this.ensureReady() : Promise.resolve({})
    this._metaPromise = ready
      .then(function (session) {
        // /me 每次实时取，保证切换家庭后的 current_family_id 与家庭列表最新
        return request('/me').catch(function () {
          const data = session || {}
          const user = data.user || that.globalData.user || {}
          return Object.assign({}, user, {
            families: data.families || user.families || []
          })
        })
      })
      .then(function (me) {
        that.globalData.user = me || that.globalData.user
        const family = currentFamily(me)
        const familyId = family && family.id != null ? family.id : ''
        if (!familyId) {
          return { me: me, family: family, familyId: '', accounts: [], categories: [], members: [] }
        }
        return Promise.all([
          request('/families/' + familyId + '/accounts'),
          request('/families/' + familyId + '/categories'),
          request('/families/' + familyId + '/members')
        ]).then(function (res) {
          return {
            me: me,
            family: family,
            familyId: familyId,
            accounts: listOf(res[0]),
            categories: listOf(res[1]).map(function (c) {
              return Object.assign({}, c, {
                icon: c.icon || String(c.name || '类').slice(0, 1),
                tintClass: tintClass(c.id || c.name)
              })
            }),
            members: listOf(res[2]).map(function (m) {
              return Object.assign({}, m, { id: m.user_id != null ? m.user_id : m.id })
            })
          }
        })
      })
      .then(function (meta) {
        if (meta.familyId) {
          that.globalData.meta = meta
          that.globalData.family = meta.family || null
        }
        that._metaPromise = null
        return meta
      }, function (err) {
        that._metaPromise = null
        throw err
      })
    return this._metaPromise
  },

  /** 切换家庭 / 重置环境后清空 meta 缓存 */
  invalidateMeta () {
    this.globalData.meta = null
    this._metaPromise = null
  },

  /** 标记业务数据已变化 */
  markDirty () {
    this.globalData.dataVersion += 1
  },

  /** 重置登录状态（退出登录 / 切换环境后调用） */
  resetLogin () {
    this._ready = null
    this.globalData.user = null
    this.invalidateMeta()
  }
})
