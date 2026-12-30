const { request, toastError } = require('../../utils/request')
const { money, yuan, monthKey, monthLabel, percentText } = require('../../utils/format')
const { tintClass } = require('../../utils/tint')
const { currentFamily } = require('../../utils/family')

function toCents (value) {
  return Math.round(Number(value || 0) * 100)
}

function isAdminRole (family, me) {
  if (!family) return false
  if (me && family.owner_id != null && String(family.owner_id) === String(me.id)) return true
  return family.role === 'admin' || family.role === 'owner'
}

Page({
  data: {
    month: '',
    todayMonth: '',
    monthLabel: '',
    hasBudget: false,
    canEdit: false,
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
    this._totalAmount = 0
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
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return request('/me') })
      .then((me) => {
        const family = currentFamily(me)
        const familyId = family && family.id != null ? family.id : ''
        const canEdit = isAdminRole(family, me)
        if (!familyId) {
          this.setData({ canEdit: false, hasBudget: false, items: [], vs: null, loading: false })
          return null
        }
        return Promise.all([
          request('/budgets', { data: { family_id: familyId, period: month } }),
          request('/reports/budget-vs-actual', { data: { family_id: familyId, period: month } })
        ]).then(function (res) {
          return { familyId: familyId, canEdit: canEdit, res: res }
        })
      })
      .then((payload) => {
        if (!payload) return
        const budget = payload.res[0] || {}
        const vsData = payload.res[1] || {}
        const rawItems = budget.items || []
        const totalItem = rawItems.filter(function (item) { return item.scope === 'total' })[0] || null
        const totalAmount = totalItem ? Number(totalItem.amount_cents || 0) / 100 : 0
        const totalUsed = totalItem ? Number(totalItem.used_cents || 0) / 100 : 0
        const hasBudget = !!totalItem && totalAmount > 0
        const usage = hasBudget ? (totalUsed / totalAmount) * 100 : 0
        const status = hasBudget && totalUsed > totalAmount
          ? 'over'
          : (usage >= 80 ? 'warn' : 'normal')
        this._totalAmount = totalAmount
        this._familyId = payload.familyId
        const items = rawItems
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
              amount: amount,
              used: used,
              usedText: money(used),
              amountText: money(amount),
              percentText: amount > 0 ? percentText(used, amount) : '0.0%',
              barWidth: Math.min(100, pct),
              status: itemStatus,
              tintClass: tintClass(item.category_id || name, !item.category_id)
            })
          })
        const vsItems = vsData.items || []
        const vsTotal = vsItems.filter(function (item) { return item.scope === 'total' })[0] || null
        const vsBudget = vsTotal ? Number(vsTotal.amount_cents || 0) / 100 : 0
        const vsActual = vsTotal
          ? Number(vsTotal.actual_cents != null ? vsTotal.actual_cents : vsTotal.used_cents) / 100
          : 0
        const diff = Math.round((vsBudget - vsActual) * 100) / 100
        this.setData({
          canEdit: payload.canEdit,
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
          vs: vsBudget > 0
            ? {
                budgetText: money(vsBudget),
                actualText: money(vsActual),
                diff: diff,
                diffText: yuan(diff)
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
    if (!this.data.canEdit) {
      wx.showToast({ title: '仅家庭管理员可修改预算', icon: 'none' })
      return
    }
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
        this.saveTotal(value)
      }
    })
  },

  editItem (e) {
    if (!this.data.canEdit) {
      wx.showToast({ title: '仅家庭管理员可修改预算', icon: 'none' })
      return
    }
    const id = e.currentTarget.dataset.id
    const item = this.data.items.filter(function (i) { return String(i.category_id) === String(id) })[0]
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
        this.saveItem(id, value)
      }
    })
  },

  buildItems (override) {
    const items = []
    const total = override && override.total != null ? override.total : this._totalAmount
    if (Number(total) > 0) {
      items.push({ scope: 'total', amount_cents: toCents(total) })
    }
    const categoryAmounts = override && override.categoryId != null ? override.categoryId : null
    this.data.items.forEach(function (item) {
      if (item.category_id == null) return
      const amount = categoryAmounts && String(categoryAmounts.id) === String(item.category_id)
        ? categoryAmounts.amount
        : item.amount
      if (Number(amount) > 0) {
        items.push({
          scope: 'category',
          category_id: item.category_id,
          amount_cents: toCents(amount)
        })
      }
    })
    return items
  },

  saveTotal (value) {
    this.save({
      family_id: this._familyId,
      period: this.data.month,
      items: this.buildItems({ total: value })
    })
  },

  saveItem (categoryId, value) {
    this.save({
      family_id: this._familyId,
      period: this.data.month,
      items: this.buildItems({ categoryId: { id: categoryId, amount: value } })
    })
  },

  save (payload) {
    if (!this.data.canEdit) {
      wx.showToast({ title: '仅家庭管理员可修改预算', icon: 'none' })
      return
    }
    if (!payload || !payload.family_id || !payload.items || !payload.items.length) {
      wx.showToast({ title: '请先设置预算金额', icon: 'none' })
      return
    }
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
        const raw = (err && err.message) || ''
        const hasChinese = /[\u4e00-\u9fa5]/.test(raw)
        const denied = err && (err.code === 403 || err.code === 30001)
        const message = denied && (!hasChinese || raw === '没有权限执行该操作')
          ? '仅家庭管理员可修改预算'
          : (raw || '保存失败，请稍后重试')
        wx.showToast({ title: message, icon: 'none', duration: 2000 })
      })
  }
})
