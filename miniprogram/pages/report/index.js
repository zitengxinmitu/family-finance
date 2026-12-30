const { request } = require('../../utils/request')
const {
  money,
  yuan,
  monthKey,
  monthLabel,
  shortMonth,
  percentText,
  ratioText
} = require('../../utils/format')
const { TINT_COLORS, tintClass, tintColor } = require('../../utils/tint')
const { reportYuan } = require('../../utils/ledger')

const COLORS = {
  income: '#12B76A',
  expense: '#0E7490',
  grid: '#EEF0F2',
  axis: '#C4C9D0',
  muted: '#C4C9D0'
}

function windowInfo () {
  if (wx.getWindowInfo) return wx.getWindowInfo()
  return wx.getSystemInfoSync()
}

Page({
  data: {
    month: '',
    todayMonth: '',
    monthLabel: '',
    count: 0,
    incomeText: '0.00',
    expenseText: '0.00',
    balance: 0,
    balanceText: '¥0.00',
    byCategory: [],
    trend: [],
    members: [],
    accounts: [],
    hasMemberExpense: false,
    categoryConclusion: '',
    trendConclusion: '',
    memberConclusion: '',
    loading: true,
    loadError: '',
    trendPlaceholder: ''
  },

  onLoad () {
    const month = monthKey(new Date())
    this._version = -1
    this.setData({ month: month, todayMonth: month, monthLabel: monthLabel(month) })
    this.load()
  },

  onShow () {
    const app = getApp()
    if (this._version >= 0 && this._version !== app.globalData.dataVersion) {
      this._version = app.globalData.dataVersion
      this.load()
    }
    this._version = app.globalData.dataVersion
  },

  onPullDownRefresh () {
    this.load(true)
  },

  onMonthChange (e) {
    const month = e.detail.value
    this.setData({ month: month, monthLabel: monthLabel(month) })
    this.load()
  },

  load (fromPullDown) {
    if (!fromPullDown) this.setData({ loading: true, loadError: '' })
    else this.setData({ loadError: '' })
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return app.loadMeta ? app.loadMeta() : Promise.resolve(null) })
      .then((meta) => {
        const familyId = meta && meta.familyId ? meta.familyId : ''
        if (!familyId) throw new Error('未找到当前家庭')
        return request('/reports/monthly', {
          data: { family_id: familyId, period: this.data.month }
        })
      })
      .then((report) => {
        const incomeTotal = reportYuan(report, 'income')
        const expenseTotal = reportYuan(report, 'expense')
        const balance = report.balance_cents != null
          ? Number(report.balance_cents) / 100
          : (incomeTotal - expenseTotal)
        const byCategory = (Array.isArray(report.by_category) ? report.by_category : [])
          .filter(function (item) { return item.type !== 'income' })
          .map(function (item) {
            const amount = item.amount_cents != null
              ? Number(item.amount_cents) / 100
              : (Number(item.amount) || 0)
            const name = item.name || item.category_name || '未分类'
            const key = item.category_id || name
            const missing = item.category_missing != null ? item.category_missing : !item.category_id
            return Object.assign({}, item, {
              name: name,
              amount: amount,
              amountText: money(amount),
              percentText: percentText(amount, expenseTotal),
              tintClass: tintClass(key, missing),
              tintColor: missing ? COLORS.muted : tintColor(key)
            })
          })
          .sort(function (a, b) { return Number(b.amount) - Number(a.amount) })

        const rawTrend = Array.isArray(report.trend) ? report.trend : []
        const trend = rawTrend.map(function (item) {
          const period = item.period || item.month || ''
          const income = item.income_cents != null
            ? Number(item.income_cents) / 100
            : (Number(item.income) || 0)
          const expense = item.expense_cents != null
            ? Number(item.expense_cents) / 100
            : (Number(item.expense) || 0)
          return Object.assign({}, item, {
            period: period,
            month: period,
            label: shortMonth(period),
            income: income,
            expense: expense
          })
        }).sort(function (a, b) { return a.period < b.period ? -1 : (a.period > b.period ? 1 : 0) })

        const rawMembers = (Array.isArray(report.by_member) ? report.by_member : []).map(function (item) {
          const income = item.income_cents != null
            ? Number(item.income_cents) / 100
            : (Number(item.income) || 0)
          const expense = item.expense_cents != null
            ? Number(item.expense_cents) / 100
            : (Number(item.amount) || 0)
          const name = item.name || '未知成员'
          return Object.assign({}, item, {
            name: name,
            initial: item.initial || String(name).slice(0, 1),
            income: income,
            expense: expense,
            amount: expense,
            incomeText: money(income),
            expenseText: money(expense)
          })
        }).sort(function (a, b) { return Number(b.amount) - Number(a.amount) })
        const maxMember = rawMembers.reduce(function (acc, item) {
          return Math.max(acc, Number(item.amount) || 0)
        }, 0)
        const members = rawMembers.map(function (item) {
          const amount = Number(item.amount) || 0
          const key = item.member_id || item.name
          return Object.assign({}, item, {
            amount: amount,
            amountText: money(amount),
            percentText: percentText(amount, expenseTotal),
            barWidth: maxMember && amount > 0 ? Math.max(2, Math.round((amount / maxMember) * 100)) : 0,
            tintClass: tintClass(key)
          })
        })
        const hasMemberExpense = expenseTotal > 0 && members.some(function (item) {
          return item.amount > 0
        })

        const rawAccounts = (Array.isArray(report.by_account) ? report.by_account : []).map(function (item) {
          const income = item.income_cents != null
            ? Number(item.income_cents) / 100
            : (Number(item.income) || 0)
          const expense = item.expense_cents != null
            ? Number(item.expense_cents) / 100
            : (Number(item.expense) || 0)
          const name = item.name || '未命名账户'
          return Object.assign({}, item, {
            name: name,
            initial: String(name).slice(0, 1),
            income: income,
            expense: expense,
            amount: expense
          })
        }).sort(function (a, b) {
          return (Number(b.expense) - Number(a.expense)) || (Number(b.income) - Number(a.income))
        })
        const maxAccountExpense = rawAccounts.reduce(function (acc, item) {
          return Math.max(acc, Number(item.expense) || 0)
        }, 0)
        const accounts = rawAccounts.map(function (item) {
          const expense = Number(item.expense) || 0
          const income = Number(item.income) || 0
          const key = item.account_id != null ? item.account_id : item.name
          return Object.assign({}, item, {
            account_key: String(key),
            income: income,
            expense: expense,
            incomeText: money(income),
            expenseText: money(expense),
            percentText: percentText(expense, expenseTotal),
            barWidth: maxAccountExpense && expense > 0
              ? Math.max(2, Math.round((expense / maxAccountExpense) * 100))
              : 0,
            tintClass: tintClass(key)
          })
        })

        this.setData({
          count: report.count != null ? Number(report.count) : 0,
          incomeText: money(incomeTotal),
          expenseText: money(expenseTotal),
          balance: balance,
          balanceText: yuan(balance),
          byCategory: byCategory,
          trend: trend,
          members: members,
          accounts: accounts,
          hasMemberExpense: hasMemberExpense,
          categoryConclusion: this.buildCategoryConclusion(byCategory, expenseTotal),
          trendConclusion: this.buildTrendConclusion(trend),
          memberConclusion: this.buildMemberConclusion(members, hasMemberExpense),
          loading: false,
          loadError: '',
          trendPlaceholder: trend.length ? '' : '趋势数据暂未生成，稍后再看'
        }, () => {
          this.drawRing()
          this.drawTrend()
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

  retryLoad () {
    this.load()
  },

  /* ---------- 结论文案（完整展示，不截断） ---------- */
  buildCategoryConclusion (list, expense) {
    if (!list.length || !expense) return ''
    const top = list[0]
    const second = list[1]
    let text = top.name + '花得最多，占本月支出的 ' + top.percentText + '（¥' + top.amountText + '）'
    if (second) text += '，其次是' + second.name + ' ' + second.percentText
    return text + '。'
  },

  buildTrendConclusion (trend) {
    if (!trend.length) return ''
    const total = trend.reduce(function (acc, item) { return acc + item.expense }, 0)
    if (total <= 0) return '近 6 个月还没有支出记录。'
    const avg = total / trend.length
    const current = trend[trend.length - 1].expense
    const prev = trend[trend.length - 2] ? trend[trend.length - 2].expense : 0
    if (!prev) {
      return current
        ? '本月支出 ¥' + money(current) + '，后续可对比每月变化。'
        : '近 6 个月还没有支出记录。'
    }
    const delta = ((current - prev) / prev) * 100
    const direction = delta >= 0 ? '增加' : '减少'
    return '近 6 个月月均支出 ¥' + money(avg) + '，本月比上月' + direction + ' ' + ratioText(delta) + '。'
  },

  buildMemberConclusion (members, hasExpense) {
    if (!members.length || !hasExpense) return ''
    const top = members[0]
    if (!top.amount) return ''
    return top.name + '支出最高，占家庭支出的 ' + top.percentText + '。'
  },

  showFullAnalysis () {
    const parts = []
    if (this.data.categoryConclusion) parts.push('支出构成：' + this.data.categoryConclusion)
    if (this.data.trendConclusion) parts.push('趋势：' + this.data.trendConclusion)
    if (this.data.memberConclusion) parts.push('成员：' + this.data.memberConclusion)
    wx.showModal({
      title: '本月完整分析',
      content: parts.length ? parts.join('\n\n') : '本月还没有足够的支出数据。',
      showCancel: false,
      confirmText: '知道了'
    })
  },

  /* ---------- 环形图：单一主色深浅阶 ---------- */
  drawRing () {
    const items = this.data.byCategory
    if (!items.length) return
    wx.createSelectorQuery()
      .select('#ring')
      .fields({ node: true, size: true })
      .exec((res) => {
        const info = res && res[0]
        if (!info || !info.node) return
        const canvas = info.node
        const ctx = canvas.getContext('2d')
        const dpr = windowInfo().pixelRatio || 2
        const width = info.width
        const height = info.height
        canvas.width = width * dpr
        canvas.height = height * dpr
        ctx.scale(dpr, dpr)
        ctx.clearRect(0, 0, width, height)

        const cx = width / 2
        const cy = height / 2
        const lineWidth = Math.max(16, width * 0.14)
        const radius = Math.min(width, height) / 2 - lineWidth / 2 - 2

        // 轨道
        ctx.beginPath()
        ctx.arc(cx, cy, radius, 0, Math.PI * 2)
        ctx.strokeStyle = '#F2F3F5'
        ctx.lineWidth = lineWidth
        ctx.stroke()

        const total = items.reduce(function (acc, item) { return acc + Number(item.amount) }, 0)
        if (!total) return
        const gap = items.length > 1 ? 0.04 : 0
        let start = -Math.PI / 2
        items.forEach(function (item, index) {
          const angle = (Number(item.amount) / total) * Math.PI * 2
          const from = start + gap / 2
          const to = start + angle - gap / 2
          if (to > from) {
            ctx.beginPath()
            ctx.arc(cx, cy, radius, from, to)
            ctx.strokeStyle = item.tintColor || TINT_COLORS[index % TINT_COLORS.length]
            ctx.lineWidth = lineWidth
            ctx.lineCap = items.length > 1 ? 'butt' : 'round'
            ctx.stroke()
          }
          start += angle
        })
      })
  },

  /* ---------- 6 个月趋势 ---------- */
  drawTrend () {
    const trend = this.data.trend
    if (!trend.length) return
    wx.createSelectorQuery()
      .select('#trend')
      .fields({ node: true, size: true })
      .exec((res) => {
        const info = res && res[0]
        if (!info || !info.node) return
        const canvas = info.node
        const ctx = canvas.getContext('2d')
        const dpr = windowInfo().pixelRatio || 2
        const width = info.width
        const height = info.height
        canvas.width = width * dpr
        canvas.height = height * dpr
        ctx.scale(dpr, dpr)
        ctx.clearRect(0, 0, width, height)

        const padding = { left: 8, right: 8, top: 14, bottom: 30 }
        const plotW = width - padding.left - padding.right
        const plotH = height - padding.top - padding.bottom
        const max = trend.reduce(function (acc, item) {
          return Math.max(acc, item.income || 0, item.expense || 0)
        }, 0) || 1
        const scaleMax = max * 1.15

        // 网格线
        ctx.strokeStyle = COLORS.grid
        ctx.lineWidth = 1
        for (let i = 0; i <= 3; i++) {
          const y = padding.top + (plotH / 3) * i + 0.5
          ctx.beginPath()
          ctx.moveTo(padding.left, y)
          ctx.lineTo(width - padding.right, y)
          ctx.stroke()
        }

        const groupW = plotW / trend.length
        const barW = Math.min(16, groupW * 0.26)
        const radius = barW / 2

        trend.forEach(function (item, index) {
          const centerX = padding.left + groupW * index + groupW / 2
          const expenseH = Math.max(0, (item.expense / scaleMax) * plotH)
          const incomeH = Math.max(0, (item.income / scaleMax) * plotH)

          // 支出（主色）
          ctx.fillStyle = COLORS.expense
          this.roundRect(ctx, centerX - barW - 2, padding.top + plotH - expenseH, barW, expenseH, radius)
          // 收入（绿色）
          ctx.fillStyle = COLORS.income
          this.roundRect(ctx, centerX + 2, padding.top + plotH - incomeH, barW, incomeH, radius)

          // 月份标签
          ctx.fillStyle = COLORS.axis
          ctx.font = '10px sans-serif'
          ctx.textAlign = 'center'
          ctx.fillText(item.label, centerX, height - 10)
        }, this)
      })
  },

  roundRect (ctx, x, y, w, h, r) {
    if (h <= 0) return
    const radius = Math.min(r, w / 2, h / 2)
    ctx.beginPath()
    ctx.moveTo(x + radius, y)
    ctx.lineTo(x + w - radius, y)
    ctx.arcTo(x + w, y, x + w, y + radius, radius)
    ctx.lineTo(x + w, y + h)
    ctx.lineTo(x, y + h)
    ctx.lineTo(x, y + radius)
    ctx.arcTo(x, y, x + radius, y, radius)
    ctx.closePath()
    ctx.fill()
  }
})
