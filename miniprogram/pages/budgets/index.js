const { request, toastError } = require('../../utils/request')
const { money, monthKey, monthLabel } = require('../../utils/format')

Page({
  data: {
    month: '',
    todayMonth: '',
    monthLabel: '',
    usedText: '0.00',
    totalText: '0.00',
    remainingText: '0.00',
    barWidth: 0,
    barClass: '',
    totalStatus: 'normal',
    tip: '',
    items: [],
    vs: null,
    loading: true
  },

  onLoad () {
    const month = monthKey(new Date())
    this.setData({ month: month, todayMonth: month, monthLabel: monthLabel(month) })
    this.load()
  },

  onMonthChange (e) {
    const month = e.detail.value
    this.setData({ month: month, monthLabel: monthLabel(month) })
    this.load()
  },

  load () {
    const month = this.data.month
    Promise.all([
      request('/budgets', { data: { month: month } }),
      request('/reports/budget-vs-actual', { data: { month: month } })
    ])
      .then((res) => {
        const budget = res[0] || {}
        const vs = res[1] || {}
        const total = budget.total || {}
        const items = (budget.items || []).map(function (item) {
          return Object.assign({}, item, {
            usedText: money(item.used),
            amountText: money(item.amount),
            barWidth: Math.min(100, item.percent || 0)
          })
        })
        const status = total.status || 'normal'
        this.setData({
          usedText: money(total.used),
          totalText: money(total.amount),
          remainingText: money(total.remaining),
          barWidth: Math.min(100, total.percent || 0),
          barClass: status === 'over' ? 'progress-bar--over' : status === 'warn' ? 'progress-bar--warn' : '',
          totalStatus: status,
          tip: status === 'over'
            ? '已超支 ¥' + money(Math.abs(total.remaining || 0))
            : '已用 ' + (total.percent || 0) + '%，继续加油',
          items: items,
          vs: vs.total
            ? {
                budgetText: money(vs.total.budget),
                actualText: money(vs.total.actual),
                diff: vs.total.diff,
                diffText: (vs.total.diff < 0 ? '-¥' : '¥') + money(Math.abs(vs.total.diff))
              }
            : null,
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  },

  editTotal () {
    wx.showModal({
      title: '修改总预算',
      editable: true,
      placeholderText: '请输入本月总预算',
      content: this.data.totalText.replace(/,/g, ''),
      success: (res) => {
        if (!res.confirm) return
        const value = Number(String(res.content || '').replace(/[^\d.]/g, ''))
        if (!value || value <= 0) {
          wx.showToast({ title: '请输入有效金额', icon: 'none' })
          return
        }
        this.save({ month: this.data.month, total: value })
      }
    })
  },

  editItem (e) {
    const id = e.currentTarget.dataset.id
    const item = this.data.items.filter(function (i) { return i.category_id === id })[0]
    if (!item) return
    wx.showModal({
      title: '修改「' + item.category_name + '」预算',
      editable: true,
      placeholderText: '请输入分类预算',
      content: String(item.amount),
      success: (res) => {
        if (!res.confirm) return
        const value = Number(String(res.content || '').replace(/[^\d.]/g, ''))
        if (!value || value <= 0) {
          wx.showToast({ title: '请输入有效金额', icon: 'none' })
          return
        }
        const items = this.data.items.map(function (i) {
          return {
            category_id: i.category_id,
            amount: i.category_id === id ? value : i.amount
          }
        })
        this.save({ month: this.data.month, items: items })
      }
    })
  },

  save (payload) {
    wx.showLoading({ title: '保存中', mask: true })
    request('/budgets', { method: 'PUT', data: payload })
      .then(() => {
        wx.hideLoading()
        getApp().markDirty()
        wx.showToast({ title: '已更新预算', icon: 'success' })
        this.load()
      })
      .catch((err) => {
        wx.hideLoading()
        toastError(err)
      })
  }
})
