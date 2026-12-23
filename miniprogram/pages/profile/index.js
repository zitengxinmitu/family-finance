const { request, toastError, useMock } = require('../../utils/request')
const { yuan, monthKey } = require('../../utils/format')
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
    canCreate: false,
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
        const familyId = (me && me.family && me.family.id) || ''
        return Promise.all([
          Promise.resolve(me),
          request('/accounts'),
          request('/budgets', { data: { month: month } }),
          familyId ? request('/families/' + familyId + '/members') : Promise.resolve({ list: [] }),
          request('/families').catch(function () { return { list: [] } }),
          request('/categories').catch(function () { return { list: [] } }),
          request('/votes', { data: { status: 'open', page: 1, page_size: 1 } }).catch(function () { return null })
        ])
      })
      .then((res) => {
        const me = res[0] || {}
        const members = (res[3] && res[3].list) || []
        const budget = res[2] || {}
        const families = (res[4] && res[4].list) || []
        const categories = (res[5] && res[5].list) || []
        const votes = res[6] || {}
        const voteTotal = votes.pagination && votes.pagination.total != null
          ? Number(votes.pagination.total) || 0
          : 0
        const canCreate = votes.can_create === true
        const totalAmount = (budget.total && Number(budget.total.amount)) || 0
        const family = me.family || {}
        this.setData({
          user: me.user || {},
          family: family,
          familyCount: families.length || (family.id ? 1 : 0),
          memberCount: members.length,
          accountCount: (res[1] && res[1].list ? res[1].list.length : 0),
          categoryCount: categories.length,
          voteOpenCount: voteTotal,
          canCreate: canCreate,
          budgetText: totalAmount > 0 ? '本月 ' + yuan(totalAmount) : '未设置',
          dataSource: useMock() ? '仅本机保存' : '云端同步'
        })
      })
      .catch((err) => {
        this.setData({ canCreate: false })
        toastError(err)
      })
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

  goCreateVote () {
    if (!this.data.canCreate) {
      wx.showToast({ title: '仅家庭管理员可发起投票', icon: 'none' })
      return
    }
    wx.navigateTo({ url: '/pages/votes/create' })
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
