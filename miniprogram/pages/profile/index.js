const { request, toastError, useMock } = require('../../utils/request')
const { yuan, monthKey } = require('../../utils/format')
const { familiesOf, currentFamily, familyRoleLabel, listOf } = require('../../utils/family')
const config = require('../../config/config')

Page({
  data: {
    user: {},
    family: {},
    familyCount: 0,
    memberCount: 0,
    accountCount: 0,
    categoryCount: 0,
    voteOpenCount: 0,
    budgetText: '未设置',
    dataSource: '仅本机保存',
    appName: config.appName
  },

  onLoad () {
    this._version = getApp().globalData.dataVersion
    this.load()
  },

  onShow () {
    // 从设置页返回时刷新保存方式；数据版本变化（记一笔 / 切换家庭）时重新取数
    this.setData({ dataSource: useMock() ? '仅本机保存' : '云端同步' })
    const version = getApp().globalData.dataVersion
    if (this._version !== version) {
      this._version = version
      this.load()
    }
  },

  load () {
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    const month = monthKey(new Date())
    ready
      .then(function () { return request('/me') })
      .then(function (me) {
        const family = currentFamily(me)
        const familyId = family && family.id != null ? family.id : ''
        return Promise.all([
          Promise.resolve(me),
          familyId ? request('/families/' + familyId + '/accounts').catch(function () { return [] }) : Promise.resolve([]),
          familyId ? request('/budgets', { data: { family_id: familyId, period: month } }).catch(function () { return { items: [] } }) : Promise.resolve({ items: [] }),
          familyId ? request('/families/' + familyId + '/members').catch(function () { return [] }) : Promise.resolve([]),
          familyId ? request('/families/' + familyId + '/categories').catch(function () { return [] }) : Promise.resolve([]),
          request('/votes', { data: { status: 'open', page: 1, page_size: 1 } }).catch(function () { return null })
        ])
      })
      .then((res) => {
        const me = res[0] || {}
        const families = familiesOf(me)
        const rawFamily = currentFamily(me) || {}
        const family = Object.assign({}, rawFamily, { role_label: familyRoleLabel(rawFamily, me) })
        const members = listOf(res[3])
        const budget = res[2] || {}
        const accounts = listOf(res[1])
        const categories = listOf(res[4])
        const votes = res[5] || {}
        const voteTotal = votes.pagination && votes.pagination.total != null
          ? Number(votes.pagination.total) || 0
          : 0
        const totalItem = (budget.items || []).filter(function (item) { return item.scope === 'total' })[0]
        const totalAmount = totalItem ? Number(totalItem.amount_cents || 0) / 100 : 0
        const name = me.name || '微信用户'
        this.setData({
          user: {
            id: me.id,
            name: name,
            nickname: name,
            initial: String(name).slice(0, 1),
            avatar: me.avatar || '',
            phone: me.phone || ''
          },
          family: family,
          familyCount: families.length,
          memberCount: members.length,
          accountCount: accounts.length,
          categoryCount: categories.length,
          voteOpenCount: voteTotal,
          budgetText: totalAmount > 0 ? '本月 ' + yuan(totalAmount) : '未设置',
          dataSource: useMock() ? '仅本机保存' : '云端同步'
        })
      })
      .catch(toastError)
  },

  goFamily () {
    wx.navigateTo({ url: '/pages/family/index' })
  },

  goMembers () {
    wx.navigateTo({ url: '/pages/members/index' })
  },

  goAccounts () {
    wx.navigateTo({ url: '/pages/accounts/index' })
  },

  goCategories () {
    wx.navigateTo({ url: '/pages/categories/index' })
  },

  goBudgets () {
    wx.navigateTo({ url: '/pages/budgets/index' })
  },

  goVotes () {
    wx.navigateTo({ url: '/pages/votes/index' })
  },

  goExport () {
    const content = useMock()
      ? '数据导出与备份需要后端提供导出接口，当前版本暂未开放。你的账本目前仅保存在本机，请勿随意清理小程序缓存。'
      : '数据导出与备份需要后端提供导出接口，当前版本暂未开放。你的账本已与云端同步，无需手动备份。'
    wx.showModal({
      title: '数据导出与备份',
      content: content,
      showCancel: false,
      confirmText: '知道了'
    })
  },

  goSettings () {
    wx.navigateTo({ url: '/pages/settings/index' })
  }
})
