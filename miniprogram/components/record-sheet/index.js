const { request, upload, toastError } = require('../../utils/request')
const prefs = require('../../utils/prefs')
const { dateStr, dayTitle } = require('../../utils/format')
const { tintClass } = require('../../utils/tint')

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
    saving: false
  },

  lifetimes: {
    attached () {
      this._allCategories = []
      this._accounts = []
      this._members = []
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

    /** 拉取账户 / 分类 / 成员（只在首次和家庭切换后拉取） */
    loadOptions () {
      if (this._loading || this._loaded) return
      this._loading = true
      const app = getApp()
      const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
      ready
        .then(function () { return request('/me') })
        .then((me) => {
          this._familyId = (me && me.family && me.family.id) || ''
          return Promise.all([
            request('/accounts'),
            request('/categories'),
            this._familyId
              ? request('/families/' + this._familyId + '/members')
              : Promise.resolve({ list: [] })
          ])
        })
        .then((res) => {
          this._allCategories = (res[1].list || []).map(function (c) {
            return Object.assign({}, c, { tintClass: tintClass(c.id || c.name) })
          })
          this._accounts = res[0].list || []
          this._members = res[2].list || []
          this._loaded = true
          this.setData({
            accountNames: this._accounts.map(function (a) { return a.name }),
            memberNames: this._members.map(function (m) { return m.name })
          })
          if (this.data.visible) this.initSheet()
        })
        .catch(function (err) {
          toastError(err)
        })
        .then(() => {
          this._loading = false
        })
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

      const memberId = (tx && tx.member_id) || prefs.getLastMember()
      let memberIndex = this.indexById(this._members, memberId)
      if (memberIndex < 0) memberIndex = 0

      let toAccountIndex = this.indexById(this._accounts, tx && tx.to_account_id)
      if (toAccountIndex < 0) toAccountIndex = accountIndex === 0 ? 1 : 0

      const date = (tx && tx.date) || dateStr(new Date())
      const attachments = ((tx && tx.attachments) || []).map(function (url) {
        return { url: url, local_path: '' }
      })

      this.setData({
        type: type,
        amountText: tx ? String(tx.amount) : '',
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
      const remain = 3 - this.data.attachments.length
      wx.chooseMedia({
        count: remain,
        mediaType: ['image'],
        sizeType: ['compressed'],
        success: (res) => {
          const files = (res.tempFiles || []).map(function (f) { return f.tempFilePath })
          if (!files.length) return
          wx.showLoading({ title: '上传中', mask: true })
          const tasks = files.map(function (path) { return upload(path) })
          Promise.all(tasks)
            .then((results) => {
              const added = results.map(function (r) {
                return { url: r.url, local_path: r.local_path || '' }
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
      if (!amount || amount <= 0) {
        wx.showToast({ title: '请输入金额', icon: 'none' })
        return
      }
      const account = this._accounts[this.data.accountIndex]
      const toAccount = this._accounts[this.data.toAccountIndex]
      const member = this._members[this.data.memberIndex]
      const payload = {
        type: this.data.type,
        amount: amount,
        category_id: this.data.type === 'transfer' ? '' : this.data.categoryId,
        account_id: account ? account.id : '',
        to_account_id: this.data.type === 'transfer' ? (toAccount ? toAccount.id : '') : '',
        member_id: this.data.type === 'transfer' ? '' : (member ? member.id : ''),
        date: this.data.date,
        note: (this.data.note || '').trim(),
        attachments: this.data.attachments.map(function (a) { return a.url })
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

      const editing = this.data.transaction
      const path = editing ? '/transactions/' + editing.id : '/transactions'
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
          this.triggerEvent('saved', { transaction: res && res.transaction, editing: !!editing })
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
