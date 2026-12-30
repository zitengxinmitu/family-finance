const { request, upload, toastError } = require('../../utils/request')
const prefs = require('../../utils/prefs')
const { dateStr, dayTitle } = require('../../utils/format')


function amountTextOf (tx) {
  if (!tx) return ''
  if (tx.amount_cents != null) {
    const cents = Number(tx.amount_cents)
    if (!isFinite(cents)) return ''
    return String(Number((cents / 100).toFixed(2)))
  }
  if (tx.amount != null) return String(tx.amount)
  return ''
}

function dateOf (tx) {
  if (!tx) return dateStr(new Date())
  if (tx.date) return String(tx.date).slice(0, 10)
  if (tx.occurred_at) return String(tx.occurred_at).slice(0, 10)
  return dateStr(new Date())
}

function normalizeAttachment (item) {
  if (typeof item === 'string') return { url: item, local_path: '', file_id: null }
  const a = item || {}
  return {
    url: a.url || '',
    local_path: a.local_path || '',
    file_id: a.file_id != null ? a.file_id : (a.id != null ? a.id : null)
  }
}


Component({
  options: {
    styleIsolation: 'apply-shared'
  },

  properties: {
    visible: { type: Boolean, value: false },
    // 传入流水对象表示编辑，null 表示新增（type: null 表示接受任意类型）
    transaction: { type: null, value: null }
  },

  data: {
    typeTabs: [
      { key: 'expense', name: '支出' },
      { key: 'income', name: '收入' },
      { key: 'transfer', name: '转账' }
    ],
    type: 'expense',
    amountText: '',
    categoryId: '',
    currentCategory: {},
    categories: [],
    recentCategories: [],
    accountNames: [],
    accountIndex: 0,
    toAccountIndex: 0,
    memberNames: [],
    memberIndex: 0,
    date: '',
    dateLabel: '今天',
    today: '',
    note: '',
    noteOpen: false,
    attachments: [],
    saving: false,
    optionsError: ''
  },

  lifetimes: {
    attached () {
      this._allCategories = []
      this._accounts = []
      this._members = []
      this._familyId = ''
      this._me = null
      this._loaded = false
      this.setData({ today: dateStr(new Date()) })
      this.loadOptions()
    }
  },

  observers: {
    visible: function (visible) {
      if (visible) this.initSheet()
    }
  },

  methods: {
    noop () {},

    /** 复用首页 loadMeta 的账户 / 分类 / 成员缓存，避免重复请求 */
    loadOptions () {
      if (this._loading || this._loaded) return Promise.resolve()
      this._loading = true
      this.setData({ optionsError: '' })
      const app = getApp()
      const task = app && app.loadMeta
        ? app.loadMeta()
        : Promise.reject(new Error('家庭数据未就绪'))
      return task
        .then((meta) => {
          const data = meta || {}
          this._familyId = data.familyId || ''
          this._me = data.me || null
          this._allCategories = data.categories || []
          this._accounts = data.accounts || []
          this._members = data.members || []
          this._loaded = true
          this.setData({
            accountNames: this._accounts.map(function (a) { return a.name }),
            memberNames: this._members.map(function (m) { return m.name }),
            optionsError: ''
          })
          if (this.data.visible) this.initSheet()
        })
        .catch((err) => {
          this._loaded = false
          this.setData({
            optionsError: (err && err.message) || '加载账户/分类失败'
          })
        })
        .then(() => {
          this._loading = false
        })
    },

    retryOptions () {
      this._loaded = false
      this.loadOptions()
    },

    categoriesOf (type) {
      if (type === 'transfer') return []
      return (this._allCategories || []).filter(function (c) { return c.type === type })
    },

    indexById (list, id) {
      if (!id) return -1
      for (let i = 0; i < list.length; i++) {
        if (list[i].id === id) return i
      }
      return -1
    },

    /** 每次打开弹层：优先回填上次选择，编辑时回填流水本身 */
    initSheet () {
      if (!this._loaded) {
        this.loadOptions()
        return
      }
      const tx = this.data.transaction || null
      const type = tx ? tx.type : 'expense'
      const categories = this.categoriesOf(type)

      let categoryId = tx ? tx.category_id : prefs.getLastCategory(type)
      const recentIds = prefs.getRecentCategoryIds()
      if (!categoryId && recentIds.length) {
        const hit = categories.filter(function (c) { return c.id === recentIds[0] })[0]
        if (hit) categoryId = hit.id
      }
      if (categoryId && this.indexById(categories, categoryId) < 0) categoryId = ''
      if (!categoryId && categories.length) categoryId = categories[0].id

      const accountId = (tx && tx.account_id) || prefs.getLastAccount()
      let accountIndex = this.indexById(this._accounts, accountId)
      if (accountIndex < 0) accountIndex = 0

      // 新记一笔默认成员优先选当前用户本人，其次沿用上次选择
      const selfId = this._me && this._me.id != null ? this._me.id : ''
      let selfIndex = this.indexById(this._members, selfId)
      if (selfIndex < 0 && this._me && this._me.name) {
        for (let i = 0; i < this._members.length; i++) {
          if (this._members[i].name === this._me.name) {
            selfIndex = i
            break
          }
        }
      }
      const fallbackMemberId = selfIndex >= 0
        ? this._members[selfIndex].id
        : prefs.getLastMember()
      const memberId = (tx && tx.member_id) || fallbackMemberId
      let memberIndex = this.indexById(this._members, memberId)
      if (memberIndex < 0) memberIndex = 0

      let toAccountIndex = this.indexById(this._accounts, tx && tx.to_account_id)
      if (toAccountIndex < 0) toAccountIndex = accountIndex === 0 ? 1 : 0

      const date = dateOf(tx)
      const attachments = ((tx && tx.attachments) || []).map(normalizeAttachment)

      this.setData({
        type: type,
        amountText: amountTextOf(tx),
        categories: categories,
        categoryId: categoryId,
        currentCategory: categories.filter(function (c) { return c.id === categoryId })[0] || {},
        recentCategories: this.buildRecent(recentIds, categories),
        accountIndex: accountIndex,
        toAccountIndex: toAccountIndex,
        memberIndex: memberIndex,
        date: date,
        dateLabel: dayTitle(date),
        note: (tx && tx.note) || '',
        noteOpen: !!(tx && (tx.note || (tx.attachments && tx.attachments.length))),
        attachments: attachments,
        today: dateStr(new Date()),
        saving: false
      })
    },

    buildRecent (ids, categories) {
      const ordered = []
      ids.forEach(function (id) {
        const hit = categories.filter(function (c) { return c.id === id })[0]
        if (hit) ordered.push(hit)
      })
      return ordered.slice(0, 5)
    },

    onTypeChange (e) {
      const type = e.currentTarget.dataset.type
      if (type === this.data.type) return
      const categories = this.categoriesOf(type)
      let categoryId = prefs.getLastCategory(type)
      if (categoryId && this.indexById(categories, categoryId) < 0) categoryId = ''
      if (!categoryId && categories.length) categoryId = categories[0].id
      this.setData({
        type: type,
        categories: categories,
        categoryId: categoryId,
        currentCategory: categories.filter(function (c) { return c.id === categoryId })[0] || {},
        recentCategories: this.buildRecent(prefs.getRecentCategoryIds(), categories)
      })
    },

    onCategoryChange (e) {
      this.setData({
        categoryId: e.detail.id,
        currentCategory: e.detail.category || {}
      })
    },

    onRecentTap (e) {
      const id = e.currentTarget.dataset.id
      this.setData({
        categoryId: id,
        currentCategory: this.data.categories.filter(function (c) { return c.id === id })[0] || {}
      })
    },

    onAccountChange (e) {
      this.setData({ accountIndex: Number(e.detail.value) })
    },

    onToAccountChange (e) {
      this.setData({ toAccountIndex: Number(e.detail.value) })
    },

    onMemberChange (e) {
      this.setData({ memberIndex: Number(e.detail.value) })
    },

    onDateChange (e) {
      const date = e.detail.value
      this.setData({ date: date, dateLabel: dayTitle(date) })
    },

    onKeyboardInput (e) {
      this.setData({ amountText: e.detail.value })
    },

    toggleNote () {
      this.setData({ noteOpen: !this.data.noteOpen })
    },

    onNoteInput (e) {
      this.setData({ note: e.detail.value })
    },

    chooseAttachment () {
      if (this._loading) {
        wx.showToast({ title: '数据加载中，请稍候', icon: 'none' })
        return
      }
      if (!this._familyId) {
        wx.showToast({ title: '家庭信息未就绪', icon: 'none' })
        return
      }
      const remain = 3 - this.data.attachments.length
      wx.chooseMedia({
        count: remain,
        mediaType: ['image'],
        sizeType: ['compressed'],
        success: (res) => {
          const files = (res.tempFiles || []).map(function (f) { return f.tempFilePath })
          if (!files.length) return
          wx.showLoading({ title: '上传中', mask: true })
          const familyId = this._familyId
          const tasks = files.map(function (path) {
            return upload(path, { family_id: familyId })
          })
          Promise.all(tasks)
            .then((results) => {
              const added = results.map(function (r) {
                const fileId = r && r.file_id != null ? r.file_id : (r && r.id != null ? r.id : null)
                return {
                  url: (r && r.url) || '',
                  local_path: (r && r.local_path) || '',
                  file_id: fileId
                }
              })
              this.setData({ attachments: this.data.attachments.concat(added) })
            })
            .catch(function (err) {
              toastError(err)
            })
            .then(function () {
              wx.hideLoading()
            })
        }
      })
    },

    removeAttachment (e) {
      const index = Number(e.currentTarget.dataset.index)
      const list = this.data.attachments.slice()
      list.splice(index, 1)
      this.setData({ attachments: list })
    },

    onSubmit () {
      if (this.data.saving) return
      const amount = Number(this.data.amountText)
      const amountCents = Math.round(amount * 100)
      if (!amount || amount <= 0 || !isFinite(amountCents) || amountCents <= 0) {
        wx.showToast({ title: '请输入金额', icon: 'none' })
        return
      }
      if (!this._familyId) {
        wx.showToast({ title: '家庭信息未就绪', icon: 'none' })
        return
      }
      const account = this._accounts[this.data.accountIndex]
      const toAccount = this._accounts[this.data.toAccountIndex]
      const member = this._members[this.data.memberIndex]
      const editing = this.data.transaction || null
      const payload = {
        type: this.data.type,
        amount_cents: amountCents,
        account_id: account ? account.id : null,
        occurred_at: this.data.date,
        note: (this.data.note || '').trim(),
        attachment_ids: this.data.attachments
          .map(function (a) { return a.file_id })
          .filter(function (id) { return id != null })
      }
      if (editing && editing.occurred_at && String(editing.occurred_at).slice(0, 10) === this.data.date) {
        payload.occurred_at = editing.occurred_at
      }
      if (this.data.type === 'transfer') {
        payload.to_account_id = toAccount ? toAccount.id : null
      } else {
        payload.category_id = this.data.categoryId
        payload.member_id = member ? member.id : null
      }
      if (!payload.account_id) {
        wx.showToast({ title: '请选择账户', icon: 'none' })
        return
      }
      if (this.data.type === 'transfer' && !payload.to_account_id) {
        wx.showToast({ title: '请选择转入账户', icon: 'none' })
        return
      }
      if (this.data.type === 'transfer' && payload.to_account_id === payload.account_id) {
        wx.showToast({ title: '转入转出账户不能相同', icon: 'none' })
        return
      }
      if (this.data.type !== 'transfer' && !payload.category_id) {
        wx.showToast({ title: '请选择分类', icon: 'none' })
        return
      }

      const basePath = '/families/' + this._familyId + '/transactions'
      const path = editing ? basePath + '/' + editing.id : basePath
      this.setData({ saving: true })
      request(path, { method: editing ? 'PUT' : 'POST', data: payload })
        .then((res) => {
          prefs.saveLastChoices({
            accountId: payload.account_id,
            memberId: payload.member_id,
            categoryId: payload.category_id,
            type: payload.type
          })
          prefs.pushRecentCategory(payload.category_id)
          getApp().markDirty()
          const saved = res && res.transaction ? res.transaction : res
          this.triggerEvent('saved', { transaction: saved, editing: !!editing })
          this.triggerEvent('close')
          this.setData({ saving: false })
        })
        .catch(function (err) {
          toastError(err)
        })
        .then(() => {
          if (this.data.saving) this.setData({ saving: false })
        })
    },

    onClose () {
      this.triggerEvent('close')
    }
  }
})
