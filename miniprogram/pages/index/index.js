const { request, toastError } = require('../../utils/request')
const {
  money,
  yuan,
  monthKey,
  monthLabel,
  parseDate,
  signedMoney,
  percentText
} = require('../../utils/format')
const { tintClass } = require('../../utils/tint')
const { htmlToText } = require('../../utils/html')

Page({
  data: {
    familyName: '我的家庭',
    month: '',
    todayMonth: '',
    monthLabel: '',
    userInitial: '我',
    userColor: '#0E7490',
    balance: 0,
    balanceText: '¥0.00',
    incomeText: '0.00',
    expenseText: '0.00',
    hasBudget: false,
    budgetLoaded: false,
    budgetPercent: 0,
    budgetPercentText: '0.0%',
    budgetUsedText: '0.00',
    budgetTotalText: '0.00',
    budgetBarWidth: 0,
    budgetStatus: 'normal',
    budgetTip: '',
    categoryBudgets: [],
    recent: [],
    notice: null,
    loading: true,
    sheetVisible: false,
    editingTransaction: null
  },

  onLoad () {
    const month = monthKey(new Date())
    this._version = -1
    this.setData({
      month: month,
      todayMonth: month,
      monthLabel: monthLabel(month)
    })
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

  onMonthChange (e) {
    const month = e.detail.value
    this.setData({
      month: month,
      monthLabel: monthLabel(month)
    })
    this.load()
  },

  load (fromPullDown) {
    const app = getApp()
    const month = this.data.month || monthKey(new Date())
    this.setData({ monthLabel: monthLabel(month) })
    if (!fromPullDown) this.setData({ loading: true })

    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () {
        return Promise.all([
          request('/reports/monthly', { data: { month: month } }),
          request('/budgets', { data: { month: month } }),
          request('/transactions', { data: { month: month, page: 1, page_size: 5 } }),
          request('/me'),
          request('/announcements').catch(function () { return { list: [] } })
        ])
      })
      .then((res) => {
        const report = res[0] || {}
        const budget = res[1] || {}
        const txPage = res[2] || {}
        const me = res[3] || {}
        const announcements = (res[4] && res[4].list) || []

        const total = budget.total || {}
        const totalAmount = Number(total.amount) || 0
        const totalUsed = Number(total.used) || 0
        const hasBudget = totalAmount > 0
        const usage = hasBudget ? (totalUsed / totalAmount) * 100 : 0
        const status = hasBudget && totalUsed > totalAmount
          ? 'over'
          : (usage >= 80 ? 'warn' : 'normal')

        const items = (budget.items || []).map(function (item) {
          const amount = Number(item.amount) || 0
          const used = Number(item.used) || 0
          const pct = amount > 0 ? (used / amount) * 100 : 0
          const itemStatus = amount > 0 && used > amount
            ? 'over'
            : (pct >= 80 ? 'warn' : 'normal')
          return Object.assign({}, item, {
            usedText: money(used),
            amountText: money(amount),
            percentText: amount > 0 ? percentText(used, amount) : '0.0%',
            barWidth: Math.min(100, pct),
            status: itemStatus,
            tintClass: tintClass(item.category_id || item.category_name, !item.category_id || item.category_missing)
          })
        })

        const recent = (txPage.list || []).map(function (t) {
          const d = parseDate(t.date)
          const isTransfer = t.type === 'transfer'
          return Object.assign({}, t, {
            amountText: signedMoney(t.amount, t.type),
            dateShort: (d.getMonth() + 1) + '/' + d.getDate(),
            tintClass: isTransfer || t.category_missing
              ? 'tint-muted'
              : tintClass(t.category_id || t.category_name)
          })
        })

        // 首页只保留 1 条未读公告，降低占用
        const unread = announcements.filter(function (item) { return !item.read })
        const notice = unread.length
          ? {
              id: unread[0].id,
              title: htmlToText(unread[0].title, true) || '公告',
              createdAt: unread[0].created_at || ''
            }
          : null

        const family = (me && me.family) || {}
        const user = (me && me.user) || {}

        this.setData({
          familyName: family.name || '我的家庭',
          userInitial: user.initial || '我',
          userColor: user.color || '#0E7490',
          balance: Number(report.balance) || 0,
          balanceText: yuan(report.balance),
          incomeText: money(report.income),
          expenseText: money(report.expense),
          hasBudget: hasBudget,
          budgetLoaded: true,
          budgetPercent: Math.round(usage * 10) / 10,
          budgetPercentText: hasBudget ? percentText(totalUsed, totalAmount) : '0.0%',
          budgetUsedText: money(totalUsed),
          budgetTotalText: money(totalAmount),
          budgetBarWidth: hasBudget ? Math.min(100, usage) : 0,
          budgetStatus: hasBudget ? status : 'normal',
          budgetTip: !hasBudget
            ? ''
            : status === 'over'
              ? '已超支 ' + yuan(totalUsed - totalAmount)
              : '还剩 ' + yuan(Math.max(0, totalAmount - totalUsed)) + ' 可用',
          categoryBudgets: items,
          recent: recent,
          notice: notice,
          loading: false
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

  onSaved (e) {
    const tx = e && e.detail && e.detail.transaction
    const savedMonth = tx && tx.date ? String(tx.date).slice(0, 7) : ''
    this.setData({ sheetVisible: false })
    if (savedMonth && savedMonth !== this.data.month) {
      wx.showToast({ title: '已记入 ' + monthLabel(savedMonth), icon: 'none' })
    } else {
      wx.showToast({ title: '已记账', icon: 'success' })
    }
    this._version = getApp().globalData.dataVersion
    this.load(true)
  },

  goTransactions () {
    wx.switchTab({ url: '/pages/transactions/index' })
  },

  goBudgets () {
    wx.navigateTo({ url: '/pages/budgets/index' })
  },

  goFamily () {
    wx.navigateTo({ url: '/pages/family/index' })
  },

  goProfile () {
    wx.switchTab({ url: '/pages/profile/index' })
  },

  goNotice () {
    const notice = this.data.notice
    if (!notice) return
    wx.navigateTo({ url: '/pages/announcement/detail?id=' + notice.id })
  }
})
