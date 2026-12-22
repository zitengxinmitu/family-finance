const { request, toastError } = require('../../utils/request')
const { money, monthKey, monthLabel, shortMonth } = require('../../utils/format')

const COLORS = {
  income: '#12B76A',
  expense: '#0E7490',
  grid: '#EEF0F2',
  axis: '#C4C9D0'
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
    balanceText: '0.00',
    byCategory: [],
    trend: [],
    members: [],
    categoryConclusion: '',
    trendConclusion: '',
    memberConclusion: '',
    loading: true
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
    if (!fromPullDown) this.setData({ loading: true })
    request('/reports/monthly', { data: { month: this.data.month } })
      .then((report) => {
        const byCategory = (report.by_category || []).map(function (item) {
          return Object.assign({}, item, { amountText: money(item.amount) })
        })
        const trend = (report.trend || []).map(function (item) {
          return Object.assign({}, item, { label: shortMonth(item.month) })
        })
        const maxMember = (report.by_member || []).reduce(function (acc, item) {
          return Math.max(acc, item.amount || 0)
        }, 0)
        const members = (report.by_member || []).map(function (item) {
          return Object.assign({}, item, {
            amountText: money(item.amount),
            barWidth: maxMember ? Math.max(2, Math.round((item.amount / maxMember) * 100)) : 0
          })
        })

        this.setData({
          count: report.count || 0,
          incomeText: money(report.income),
          expenseText: money(report.expense),
          balance: report.balance || 0,
          balanceText: money(report.balance),
          byCategory: byCategory,
          trend: trend,
          members: members,
          categoryConclusion: this.buildCategoryConclusion(byCategory, report.expense),
          trendConclusion: this.buildTrendConclusion(trend),
          memberConclusion: this.buildMemberConclusion(members),
          loading: false
        }, () => {
          this.drawRing()
          this.drawTrend()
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

  /* ---------- 结论文案 ---------- */
  buildCategoryConclusion (list, expense) {
    if (!list.length || !expense) return ''
    const top = list[0]
    const second = list[1]
    let text = top.name + '花得最多，占本月支出的 ' + top.percent + '%（¥' + money(top.amount) + '）'
    if (second) text += '，其次是' + second.name + ' ' + second.percent + '%'
    return text + '。'
  },

  buildTrendConclusion (trend) {
    if (!trend.length) return ''
    const total = trend.reduce(function (acc, item) { return acc + item.expense }, 0)
    const avg = total / trend.length
    const current = trend[trend.length - 1].expense
    const prev = trend[trend.length - 2] ? trend[trend.length - 2].expense : 0
    if (!prev) {
      return current
        ? '本月支出 ¥' + money(current) + '，后续可对比每月变化。'
        : '近 6 个月还没有支出记录。'
    }
    const delta = Math.round(((current - prev) / prev) * 100)
    const direction = delta >= 0 ? '增加' : '减少'
    return '近 6 个月月均支出 ¥' + money(avg) + '，本月比上月' + direction + ' ' + Math.abs(delta) + '%。'
  },

  buildMemberConclusion (members) {
    if (!members.length) return ''
    const top = members[0]
    if (!top.amount) return '本月还没有成员支出记录。'
    return top.name + '支出最高，占家庭支出的 ' + top.percent + '%。'
  },

  /* ---------- 环形图 ---------- */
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
        items.forEach(function (item) {
          const angle = (Number(item.amount) / total) * Math.PI * 2
          const from = start + gap / 2
          const to = start + angle - gap / 2
          if (to > from) {
            ctx.beginPath()
            ctx.arc(cx, cy, radius, from, to)
            ctx.strokeStyle = item.color || COLORS.expense
            ctx.lineWidth = lineWidth
            ctx.lineCap = 'round'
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
