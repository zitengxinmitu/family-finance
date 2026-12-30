const { request } = require('../../utils/request')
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
const { listOf } = require('../../utils/family')
const { reportYuan, normalizeTransaction } = require('../../utils/ledger')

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
    loadError: '',
    sheetVisible: false,
    editingTransaction: null
  },

  onLoad () {
    const month = monthKey(new Date())
    this._version = -1
    this._familyId = ''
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

  /** 首页加载账户 / 分类 / 成员，与 record-sheet 初始化共用同一份缓存 */
  loadMeta () {
    const app = getApp()
    return app.loadMeta ? app.loadMeta() : Promise.resolve(null)
  },

  load (fromPullDown) {
    const app = getApp()
    const month = this.data.month || monthKey(new Date())
    this.setData({ monthLabel: monthLabel(month) })
    if (!fromPullDown) this.setData({ loading: true, loadError: '' })
    else this.setData({ loadError: '' })

    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(() => this.loadMeta())
      .then((meta) => {
        const familyId = meta && meta.familyId ? meta.familyId : ''
        if (!familyId) throw new Error('未找到当前家庭')
        this._familyId = familyId
        return Promise.all([
          request('/reports/monthly', { data: { family_id: familyId, period: month } }),
          request('/budgets', { data: { family_id: familyId, period: month } }),
          request('/families/' + familyId + '/transactions', {
            data: { period: month, page: 1, per_page: 5 }
          }),
          request('/announcements', { data: { family_id: familyId } })
        ]).then(function (res) {
          return { meta: meta, res: res }
        })
      })
      .then((payload) => {
        const meta = payload.meta || {}
        const me = meta.me || {}
        const res = payload.res || []
        const report = res[0] || {}
        const budget = res[1] || {}
        const txPage = res[2] || {}
        const announcements = listOf(res[3])

        const budgetItems = budget.items || []
        const totalItem = budgetItems.filter(function (item) { return item.scope === 'total' })[0] || null
        const totalAmount = totalItem ? Number(totalItem.amount_cents || 0) / 100 : 0
        const totalUsed = totalItem ? Number(totalItem.used_cents || 0) / 100 : 0
        const hasBudget = totalAmount > 0
        const usage = hasBudget ? (totalUsed / totalAmount) * 100 : 0
        const status = hasBudget && totalUsed > totalAmount
          ? 'over'
          : (usage >= 80 ? 'warn' : 'normal')

        const items = budgetItems
          .filter(function (item) { return item.scope === 'category' })
          .map(function (item) {
            const amount = Number(item.amount_cents || 0) / 100
            const used = Number(item.used_cents || 0) / 100
            const pct = amount > 0 ? (used / amount) * 100 : 0
            const name = item.category_name || '未分类'
            const itemStatus = item.exceeded || (amount > 0 && used > amount)
              ? 'over'
              : (pct >= 80 ? 'warn' : 'normal')
            return Object.assign({}, item, {
              category_id: item.category_id,
              category_name: name,
              category_icon: String(name).slice(0, 1),
              category_missing: !item.category_id,
              usedText: money(used),
              amountText: money(amount),
              percentText: amount > 0 ? percentText(used, amount) : '0.0%',
              barWidth: Math.min(100, pct),
              status: itemStatus,
              tintClass: tintClass(item.category_id || name, !item.category_id)
            })
          })

        const recent = (txPage.items || []).map(function (raw) {
          const t = normalizeTransaction(raw)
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
        const unread = announcements.filter(function (item) {
          const read = item.is_read !== undefined ? item.is_read : item.read
          return !read
        })
        const notice = unread.length
          ? {
              id: unread[0].id,
              title: htmlToText(unread[0].title, true) || '公告',
              createdAt: unread[0].published_at || unread[0].created_at || ''
            }
          : null

        const family = meta.family || {}
        const userName = (me && me.name) || ''
        const balance = reportYuan(report, 'balance')

        this.setData({
          familyName: family.name || '我的家庭',
          userInitial: userName ? String(userName).slice(0, 1) : '我',
          userColor: '#0E7490',
          balance: balance,
          balanceText: yuan(balance),
          incomeText: money(reportYuan(report, 'income')),
          expenseText: money(reportYuan(report, 'expense')),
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
          loading: false,
          loadError: ''
        })
      })
      .catch((err) => {
        this.setData({
          loading: false,
          loadError: (err && err.message) || '加载失败，请重试'
        })
      })
      .then(function () {
        wx.stopPullDownRefresh()
      })
  },

  retry () {
    this.load()
  },

  openRecord () {
    this.setData({ editingTransaction: null, sheetVisible: true })
  },

  closeRecord () {
    this.setData({ sheetVisible: false })
  },

  onSaved (e) {
    const tx = e && e.detail && e.detail.transaction
    const savedRaw = tx ? (tx.occurred_at || tx.date || '') : ''
    const savedMonth = savedRaw ? String(savedRaw).slice(0, 7) : ''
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
    let url = '/pages/announcement/detail?id=' + notice.id
    if (this._familyId) url += '&family_id=' + this._familyId
    wx.navigateTo({ url: url })
  },

  goAnnouncements () {
    wx.navigateTo({ url: '/pages/announcements/index' })
  }
})
