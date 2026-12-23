const { request, toastError } = require('../../utils/request')
const {
  money,
  yuan,
  monthKey,
  monthLabel,
  flowDayTitle,
  signedMoney
} = require('../../utils/format')
const { tintClass } = require('../../utils/tint')

const ACTION_WIDTH = 264 // 左滑展开宽度（rpx）

function timeValue (t) {
  const raw = t.occurred_at || t.created_at || ''
  if (!raw) return 0
  const ts = new Date(String(raw).replace(' ', 'T')).getTime()
  return isNaN(ts) ? 0 : ts
}

Page({
  data: {
    month: '',
    todayMonth: '',
    monthLabel: '',
    balance: 0,
    incomeText: '0.00',
    expenseText: '0.00',
    balanceText: '¥0.00',
    keywordInput: '',
    keyword: '',
    groups: [],
    loading: true,
    loadingMore: false,
    hasMore: false,
    total: 0,
    page: 0,
    dragging: false,
    filterActive: false,
    filterVisible: false,
    filterCount: 0,
    activeChips: [],
    emptyText: '这个月还没有流水',
    emptyHint: '点击右下角按钮记一笔',
    emptyActionText: '',
    emptyActionType: '',
    emptyMark: '＋',
    categories: [],
    accounts: [],
    members: [],
    filter: {
      month: '',
      monthLabel: '',
      category_id: '',
      account_id: '',
      member_id: ''
    },
    applied: {
      category_id: '',
      account_id: '',
      member_id: ''
    },
    sheetVisible: false,
    editingTransaction: null
  },

  onLoad () {
    const month = monthKey(new Date())
    this._flat = []
    this._openIndex = ''
    this._touch = null
    this._ratio = 750 / (wx.getWindowInfo ? wx.getWindowInfo().windowWidth : 375)
    this._version = -1
    this.setData({
      month: month,
      todayMonth: month,
      monthLabel: monthLabel(month),
      filter: {
        month: month,
        monthLabel: monthLabel(month),
        category_id: '',
        account_id: '',
        member_id: ''
      }
    })
    this.loadMeta()
    this.loadSummary()
    this.loadList(true)
  },

  onShow () {
    const app = getApp()
    if (this._version >= 0 && this._version !== app.globalData.dataVersion) {
      this._version = app.globalData.dataVersion
      this.loadSummary()
      this.loadList(true)
    }
    this._version = app.globalData.dataVersion
  },

  onReachBottom () {
    if (this.data.hasMore && !this.data.loading && !this.data.loadingMore) {
      this.loadList(false)
    }
  },

  /** 账户 / 分类 / 成员，用于筛选抽屉 */
  loadMeta () {
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return request('/me') })
      .then(function (me) {
        const familyId = (me && me.family && me.family.id) || ''
        return Promise.all([
          request('/categories'),
          request('/accounts'),
          familyId ? request('/families/' + familyId + '/members') : Promise.resolve({ list: [] })
        ])
      })
      .then((res) => {
        this.setData({
          categories: res[0].list || [],
          accounts: res[1].list || [],
          members: res[2].list || []
        })
        this.refreshChips()
      })
      .catch(function () {
        // 筛选项拉取失败不阻塞列表
      })
  },

  loadSummary () {
    request('/reports/monthly', { data: { month: this.data.month } })
      .then((report) => {
        const balance = Number(report.balance) || 0
        this.setData({
          balance: balance,
          incomeText: money(report.income),
          expenseText: money(report.expense),
          balanceText: yuan(balance)
        })
      })
      .catch(function () {})
  },

  /** 拉取流水列表（分组展示） */
  loadList (reset) {
    if (this.data.loadingMore) return
    const page = reset ? 1 : this.data.page + 1
    const params = {
      month: this.data.month,
      page: page,
      page_size: 30,
      keyword: this.data.keyword,
      category_id: this.data.applied.category_id,
      account_id: this.data.applied.account_id,
      member_id: this.data.applied.member_id
    }
    if (reset) this.setData({ loading: true })
    else this.setData({ loadingMore: true })

    request('/transactions', { data: params })
      .then((res) => {
        const items = (res.list || []).map(function (t) {
          const isTransfer = t.type === 'transfer'
          return Object.assign({}, t, {
            x: 0,
            amountText: signedMoney(t.amount, t.type),
            metaText: isTransfer
              ? t.account_name + ' → ' + t.to_account_name
              : t.member_name + ' · ' + t.account_name,
            tintClass: isTransfer || t.category_missing
              ? 'tint-muted'
              : tintClass(t.category_id || t.category_name)
          })
        })
        this._flat = reset ? items : this._flat.concat(items)
        this._openIndex = ''
        const groups = this.groupList(this._flat)
        const empty = this.buildEmptyState(this._flat.length)
        this.setData(Object.assign({
          groups: groups,
          page: page,
          hasMore: !!res.has_more,
          total: res.total || this._flat.length,
          loading: false,
          loadingMore: false
        }, empty))
      })
      .catch((err) => {
        this.setData({ loading: false, loadingMore: false })
        toastError(err)
      })
  },

  buildEmptyState (count) {
    if (count > 0) {
      return {
        emptyText: '',
        emptyHint: '',
        emptyActionText: '',
        emptyActionType: '',
        emptyMark: ''
      }
    }
    const active = this.computeFilterActive(this.data.applied, this.data.keyword)
    if (active) {
      return {
        emptyText: '没有找到符合条件的流水',
        emptyHint: '换个关键词或清除筛选试试',
        emptyActionText: '清除筛选',
        emptyActionType: 'clear',
        emptyMark: '⌕'
      }
    }
    return {
      emptyText: '这个月还没有流水',
      emptyHint: '点击右下角按钮记一笔',
      emptyActionText: '',
      emptyActionType: '',
      emptyMark: '＋'
    }
  },

  groupList (list) {
    const map = {}
    const order = []
    list.forEach(function (t) {
      if (!map[t.date]) {
        map[t.date] = []
        order.push(t.date)
      }
      map[t.date].push(t)
    })
    return order.map(function (date) {
      // 同日多笔按时间倒序，时间相同保持接口顺序
      const items = map[date].slice().sort(function (a, b) {
        return timeValue(b) - timeValue(a)
      })
      let expense = 0
      let income = 0
      items.forEach(function (t) {
        if (t.type === 'expense') expense += Number(t.amount)
        if (t.type === 'income') income += Number(t.amount)
      })
      return {
        date: date,
        title: flowDayTitle(date),
        summary: '支出 ¥' + money(expense) + ' · 收入 ¥' + money(income),
        expenseText: money(expense),
        incomeText: money(income),
        list: items
      }
    })
  },

  /* ---------- 搜索 ---------- */
  onSearchInput (e) {
    const value = e.detail.value
    this.setData({ keywordInput: value })
    if (this._searchTimer) clearTimeout(this._searchTimer)
    this._searchTimer = setTimeout(() => {
      this.applyKeyword(value)
    }, 320)
  },

  onSearchConfirm (e) {
    this.applyKeyword(e.detail.value)
  },

  applyKeyword (value) {
    const keyword = (value || '').trim()
    if (keyword === this.data.keyword) return
    const filterActive = this.computeFilterActive(this.data.applied, keyword)
    const chips = this.buildActiveChips(this.data.applied, keyword)
    this.setData({
      keyword: keyword,
      filterActive: filterActive,
      activeChips: chips,
      filterCount: chips.length
    })
    this.loadList(true)
  },

  clearSearch () {
    const chips = this.buildActiveChips(this.data.applied, '')
    this.setData({
      keywordInput: '',
      keyword: '',
      filterActive: this.computeFilterActive(this.data.applied, ''),
      activeChips: chips,
      filterCount: chips.length
    })
    this.loadList(true)
  },

  /* ---------- 月份 ---------- */
  onMonthChange (e) {
    const month = e.detail.value
    this.setData({
      month: month,
      monthLabel: monthLabel(month),
      'filter.month': month,
      'filter.monthLabel': monthLabel(month)
    })
    this.loadSummary()
    this.loadList(true)
  },

  /* ---------- 筛选抽屉 ---------- */
  openFilter () {
    const applied = this.data.applied
    this.setData({
      filterVisible: true,
      filter: {
        month: this.data.month,
        monthLabel: this.data.monthLabel,
        category_id: applied.category_id,
        account_id: applied.account_id,
        member_id: applied.member_id
      }
    })
  },

  closeFilter () {
    this.setData({ filterVisible: false })
  },

  noop () {},

  onFilterMonth (e) {
    const month = e.detail.value
    this.setData({
      'filter.month': month,
      'filter.monthLabel': monthLabel(month)
    })
  },

  onFilterCategory (e) {
    this.setData({ 'filter.category_id': e.currentTarget.dataset.id || '' })
  },

  onFilterAccount (e) {
    this.setData({ 'filter.account_id': e.currentTarget.dataset.id || '' })
  },

  onFilterMember (e) {
    this.setData({ 'filter.member_id': e.currentTarget.dataset.id || '' })
  },

  applyFilter () {
    const filter = this.data.filter
    const applied = {
      category_id: filter.category_id,
      account_id: filter.account_id,
      member_id: filter.member_id
    }
    const filterActive = this.computeFilterActive(applied, this.data.keyword)
    const chips = this.buildActiveChips(applied, this.data.keyword)
    this.setData({
      filterVisible: false,
      month: filter.month,
      monthLabel: monthLabel(filter.month),
      applied: applied,
      filterActive: filterActive,
      activeChips: chips,
      filterCount: chips.length
    })
    this.loadSummary()
    this.loadList(true)
  },

  resetFilter () {
    const month = monthKey(new Date())
    this.setData({
      month: month,
      monthLabel: monthLabel(month),
      keyword: '',
      keywordInput: '',
      filterVisible: false,
      filterActive: false,
      activeChips: [],
      filterCount: 0,
      filter: {
        month: month,
        monthLabel: monthLabel(month),
        category_id: '',
        account_id: '',
        member_id: ''
      },
      applied: {
        category_id: '',
        account_id: '',
        member_id: ''
      }
    })
    this.loadSummary()
    this.loadList(true)
  },

  /** 只清除筛选条件与关键词，保留当前月份 */
  clearConditions () {
    const applied = {
      category_id: '',
      account_id: '',
      member_id: ''
    }
    this.setData({
      keyword: '',
      keywordInput: '',
      applied: applied,
      filter: Object.assign({}, this.data.filter, applied),
      filterActive: false,
      activeChips: [],
      filterCount: 0
    })
    this.loadList(true)
  },

  onEmptyAction () {
    if (this.data.emptyActionType === 'clear') {
      this.clearConditions()
    } else if (this.data.emptyActionType === 'record') {
      this.openRecord()
    }
  },

  removeActiveChip (e) {
    const key = e.currentTarget.dataset.key
    let applied = Object.assign({}, this.data.applied)
    let keyword = this.data.keyword
    const next = {}
    if (key === 'keyword') {
      keyword = ''
      next.keywordInput = ''
    } else if (key) {
      applied[key] = ''
      next['filter.' + key] = ''
    } else {
      return
    }
    const filterActive = this.computeFilterActive(applied, keyword)
    const chips = this.buildActiveChips(applied, keyword)
    this.setData(Object.assign(next, {
      applied: applied,
      keyword: keyword,
      filterActive: filterActive,
      activeChips: chips,
      filterCount: chips.length
    }))
    this.loadList(true)
  },

  buildActiveChips (applied, keyword) {
    const filters = applied || this.data.applied || {}
    const kw = keyword == null ? this.data.keyword : keyword
    const chips = []
    function labelOf (list, id) {
      const hit = (list || []).filter(function (item) { return item.id === id })[0]
      return hit ? hit.name : '已选'
    }
    if (filters.category_id) {
      chips.push({
        key: 'category_id',
        label: '分类：' + labelOf(this.data.categories, filters.category_id)
      })
    }
    if (filters.account_id) {
      chips.push({
        key: 'account_id',
        label: '账户：' + labelOf(this.data.accounts, filters.account_id)
      })
    }
    if (filters.member_id) {
      chips.push({
        key: 'member_id',
        label: '成员：' + labelOf(this.data.members, filters.member_id)
      })
    }
    if (kw) {
      chips.push({
        key: 'keyword',
        label: '关键词：' + kw
      })
    }
    return chips
  },

  refreshChips () {
    const chips = this.buildActiveChips(this.data.applied, this.data.keyword)
    this.setData({
      activeChips: chips,
      filterCount: chips.length
    })
  },

  computeFilterActive (applied, keyword) {
    const filter = applied || this.data.applied || {}
    const kw = keyword == null ? this.data.keyword : keyword
    return !!(filter.category_id || filter.account_id || filter.member_id || kw)
  },

  /* ---------- 左滑 ---------- */
  onTouchStart (e) {
    const dataset = e.currentTarget.dataset
    const g = Number(dataset.g)
    const i = Number(dataset.i)
    const touch = e.touches[0]
    const current = this.data.groups[g].list[i]
    this._touch = {
      g: g,
      i: i,
      startX: touch.clientX,
      startY: touch.clientY,
      base: current.x || 0,
      locked: false,
      vertical: false
    }
    // 关闭其他已展开的行
    if (this._openIndex && this._openIndex !== g + '-' + i) {
      const parts = this._openIndex.split('-')
      this.setData({ ['groups[' + parts[0] + '].list[' + parts[1] + '].x']: 0 })
      this._openIndex = ''
    }
    this.setData({ dragging: true })
  },

  onTouchMove (e) {
    const t = this._touch
    if (!t) return
    const touch = e.touches[0]
    const dx = touch.clientX - t.startX
    const dy = touch.clientY - t.startY
    if (!t.locked) {
      if (Math.abs(dx) < 6 && Math.abs(dy) < 6) return
      if (Math.abs(dy) > Math.abs(dx)) {
        t.vertical = true
        this.setData({ dragging: false })
        return
      }
      t.locked = true
    }
    if (t.vertical) return
    let x = t.base + dx * this._ratio
    x = Math.max(-ACTION_WIDTH, Math.min(0, x))
    this.setData({ ['groups[' + t.g + '].list[' + t.i + '].x']: Math.round(x) })
  },

  onTouchEnd () {
    const t = this._touch
    if (!t || t.vertical) {
      this._touch = null
      this.setData({ dragging: false })
      return
    }
    const item = this.data.groups[t.g].list[t.i]
    const x = item.x || 0
    const target = x < -ACTION_WIDTH / 2 ? -ACTION_WIDTH : 0
    this.setData({
      ['groups[' + t.g + '].list[' + t.i + '].x']: target,
      dragging: false
    })
    this._openIndex = target === 0 ? '' : t.g + '-' + t.i
    this._touch = null
  },

  onRowTap (e) {
    const dataset = e.currentTarget.dataset
    const g = Number(dataset.g)
    const i = Number(dataset.i)
    const item = this.data.groups[g].list[i]
    if (item.x && item.x !== 0) {
      this.setData({ ['groups[' + g + '].list[' + i + '].x']: 0 })
      this._openIndex = ''
    }
  },

  /* ---------- 编辑 / 删除 ---------- */
  onEdit (e) {
    const dataset = e.currentTarget.dataset
    const item = this.data.groups[Number(dataset.g)].list[Number(dataset.i)]
    this.setData({
      ['groups[' + dataset.g + '].list[' + dataset.i + '].x']: 0,
      editingTransaction: item,
      sheetVisible: true
    })
    this._openIndex = ''
  },

  onDelete (e) {
    const dataset = e.currentTarget.dataset
    const item = this.data.groups[Number(dataset.g)].list[Number(dataset.i)]
    wx.showModal({
      title: '删除这笔流水？',
      content: item.category_name + ' ¥' + money(item.amount) + '，删除后不可恢复',
      confirmText: '删除',
      confirmColor: '#F04438',
      success: (res) => {
        if (!res.confirm) {
          this.setData({ ['groups[' + dataset.g + '].list[' + dataset.i + '].x']: 0 })
          this._openIndex = ''
          return
        }
        request('/transactions/' + item.id, { method: 'DELETE' })
          .then(() => {
            getApp().markDirty()
            wx.showToast({ title: '已删除', icon: 'success' })
            this.loadSummary()
            this.loadList(true)
          })
          .catch(toastError)
      }
    })
  },

  /* ---------- 记一笔 ---------- */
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
      wx.showToast({ title: '已保存', icon: 'success' })
    }
    this._version = getApp().globalData.dataVersion
    this.loadSummary()
    this.loadList(true)
  }
})
