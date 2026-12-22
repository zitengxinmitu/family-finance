const { request, toastError, useMock } = require('../../utils/request')
const { money, monthKey } = require('../../utils/format')
const config = require('../../config/config')

Page({
  data: {
    user: {},
    family: {},
    memberCount: 0,
    accountCount: 0,
    budgetText: '未设置',
    dataSource: '本地 Mock',
    appName: config.appName
  },

  onLoad () {
    this._version = getApp().globalData.dataVersion
    this.load()
  },

  onShow () {
    // 从设置页返回时刷新数据源标识；数据版本变化（记一笔 / 切换家庭）时重新取数
    this.setData({ dataSource: useMock() ? '本地 Mock' : '线上接口' })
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
          familyId ? request('/families/' + familyId + '/members') : Promise.resolve({ list: [] })
        ])
      })
      .then((res) => {
        const me = res[0] || {}
        const members = (res[3] && res[3].list) || []
        const budget = res[2] || {}
        this.setData({
          user: me.user || {},
          family: me.family || {},
          memberCount: members.length,
          accountCount: (res[1] && res[1].list ? res[1].list.length : 0),
          budgetText: budget.total ? '¥' + money(budget.total.amount) : '未设置',
          dataSource: useMock() ? '本地 Mock' : '线上接口'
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

  goSettings () {
    wx.navigateTo({ url: '/pages/settings/index' })
  }
})
