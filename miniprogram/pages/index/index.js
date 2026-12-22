const { request, toastError } = require('../../utils/request')
const { money, monthKey, monthLabel, parseDate, signedMoney } = require('../../utils/format')

Page({
  data: {
    familyName: '我的家庭',
    monthLabel: '',
    userInitial: '我',
    userColor: '#0E7490',
    balance: 0,
    balanceText: '0.00',
    incomeText: '0.00',
    expenseText: '0.00',
    budgetLoaded: false,
    budgetPercent: 0,
    budgetUsedText: '0.00',
    budgetTotalText: '0.00',
    budgetBarWidth: 0,
    budgetStatus: 'normal',
    budgetTip: '',
    categoryBudgets: [],
    recent: [],
    announcements: [],
    loading: true,
    sheetVisible: false,
    editingTransaction: null
  },

  onLoad () {
    this._version = -1
  },

  onShow () {
    const app = getApp()
    if (this._version !== app.globalData.dataVersion) {
      this._version = app.globalData.dataVersion
      this.load()
    }
  },

  onPullDownRefresh () {
    this.load(true)
  },

  load (fromPullDown) {
    const app = getApp()
    const month = monthKey(new Date())
    this.setData({ monthLabel: monthLabel(month) })
    if (!fromPullDown) this.setData({ loading: true })

    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () {
        return Promise.all([
          request('/reports/monthly', { data: { month: month } }),
          request('/budgets', { data: { month: month } }),
          request('/transactions', { data: { month: month, page: 1, page_size: 5 } }),
          request('/me')
        ])
      })
      .then((res) => {
        const report = res[0] || {}
        const budget = res[1] || {}
        const txPage = res[2] || {}
        const me = res[3] || {}

        const total = budget.total || {}
        const items = (budget.items || []).map(function (item) {
          return Object.assign({}, item, {
            usedText: money(item.used),
            amountText: money(item.amount),
            barWidth: Math.min(100, item.percent || 0)
          })
        })

        const recent = (txPage.list || []).map(function (t) {
          const d = parseDate(t.date)
          return Object.assign({}, t, {
            amountText: signedMoney(t.amount, t.type),
            dateShort: (d.getMonth() + 1) + '/' + d.getDate()
          })
        })

        const family = (me && me.family) || {}
        const user = (me && me.user) || {}
        const over = total.status === 'over'
        const familyId = (family && family.id) ||
          (me && me.families && me.families[0] && me.families[0].id) || ''
        const announcementsTask = request('/announcements', { data: { family_id: familyId } })
          .catch(function () { return { list: [] } })

        return announcementsTask.then((annRes) => {
          const rawList = Array.isArray(annRes) ? annRes : ((annRes && annRes.list) || [])
          const announcements = rawList.slice(0, 3).map(function (item) {
            return Object.assign({}, item, {
              dateText: String(item.published_at || item.created_at || '').slice(0, 10)
            })
          })

          this.setData({
            familyName: family.name || '我的家庭',
            userInitial: user.initial || '我',
            userColor: user.color || '#0E7490',
            balance: report.balance || 0,
            balanceText: money(report.balance),
            incomeText: money(report.income),
            expenseText: money(report.expense),
            budgetLoaded: true,
            budgetPercent: total.percent || 0,
            budgetUsedText: money(total.used),
            budgetTotalText: money(total.amount),
            budgetBarWidth: Math.min(100, total.percent || 0),
            budgetStatus: total.status || 'normal',
            budgetTip: over
              ? '已超支 ¥' + money(Math.abs(total.remaining || 0))
              : '还剩 ¥' + money(total.remaining || 0) + ' 可用',
            categoryBudgets: items,
            recent: recent,
            announcements: announcements,
            loading: false
          })
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
      .then(function () {
        wx.stopPullDownRefresh()
      })
  },

  openRecord () {
    this.setData({ editingTransaction: null, sheetVisible: true })
  },

  closeRecord () {
    this.setData({ sheetVisible: false })
  },

  onSaved () {
    this.setData({ sheetVisible: false })
    wx.showToast({ title: '已记账', icon: 'success' })
    this._version = getApp().globalData.dataVersion
    this.load(true)
  },

  goTransactions () {
    wx.switchTab({ url: '/pages/transactions/index' })
  },

  goBudgets () {
    wx.navigateTo({ url: '/pages/budgets/index' })
  },

  goAnnouncement (e) {
    const id = e.currentTarget.dataset.id
    if (!id) return
    wx.navigateTo({ url: '/pages/announcement/detail?id=' + encodeURIComponent(id) })
  },

  goFamily () {
    wx.navigateTo({ url: '/pages/family/index' })
  },

  goProfile () {
    wx.switchTab({ url: '/pages/profile/index' })
  }
})
