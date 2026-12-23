const { request, toastError } = require('../../utils/request')
const { money, yuan, monthKey, monthLabel, percentText } = require('../../utils/format')
const { tintClass } = require('../../utils/tint')

Page({
  data: {
    month: '',
    todayMonth: '',
    monthLabel: '',
    hasBudget: false,
    usedText: '0.00',
    totalText: '0.00',
    remainingText: '¥0.00',
    percentText: '0.0%',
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
    this._version = getApp().globalData.dataVersion
    this.setData({ month: month, todayMonth: month, monthLabel: monthLabel(month) })
    this.load()
  },

  onShow () {
    const version = getApp().globalData.dataVersion
    if (this._version !== version) {
      this._version = version
      this.load()
    }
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
        this.setData({
          hasBudget: hasBudget,
          usedText: money(totalUsed),
          totalText: money(totalAmount),
          remainingText: yuan(Math.max(0, totalAmount - totalUsed)),
          percentText: hasBudget ? percentText(totalUsed, totalAmount) : '0.0%',
          barWidth: hasBudget ? Math.min(100, usage) : 0,
          barClass: status === 'over' ? 'progress-bar--over' : status === 'warn' ? 'progress-bar--warn' : '',
          totalStatus: hasBudget ? status : 'normal',
          tip: !hasBudget
            ? ''
            : status === 'over'
              ? '已超支 ' + yuan(totalUsed - totalAmount)
              : '已用 ' + percentText(totalUsed, totalAmount),
          items: items,
          vs: vs.total && Number(vs.total.budget) > 0
            ? {
                budgetText: money(vs.total.budget),
                actualText: money(vs.total.actual),
                diff: vs.total.diff,
                diffText: yuan(vs.total.diff)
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
      title: '修改月预算',
      editable: true,
      placeholderText: '请输入本月总预算',
      content: this.data.hasBudget ? this.data.totalText.replace(/,/g, '') : '',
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
        this._version = getApp().globalData.dataVersion
        wx.showToast({ title: '已更新预算', icon: 'success' })
        this.load()
      })
      .catch((err) => {
        wx.hideLoading()
        toastError(err)
      })
  }
})
