const { request, toastError } = require('../../utils/request')
const { optionColor, badgeOf, resolveCanCreate, canCreateFromMe } = require('../../utils/vote')

const QUESTION_MAX = 30
const OPTION_MAX = 15
const DESC_MAX = 200
const MIN_OPTIONS = 2
const MAX_OPTIONS = 10

function pad2 (n) {
  return n < 10 ? '0' + n : '' + n
}

function stamp (d) {
  return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()) +
    ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()) + ':' + pad2(d.getSeconds())
}

/** 截止时间：今天 23:59:59 / 3 天后 / 7 天后 / 不设 */
function buildEndsAt (key) {
  const now = new Date()
  if (key === 'today') {
    return stamp(new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59, 59))
  }
  if (key === '3d' || key === '7d') {
    const days = key === '3d' ? 3 : 7
    return stamp(new Date(now.getTime() + days * 24 * 3600 * 1000))
  }
  return ''
}

function deadlineHint (key) {
  const endsAt = buildEndsAt(key)
  if (!endsAt) return '不设截止时间，由发起人手动结束'
  if (key === 'today') return '今天 23:59 截止'
  return (key === '3d' ? '3 天后' : '7 天后') + '截止（' + endsAt.slice(5, 16) + '）'
}

function toast (title) {
  wx.showToast({ title: title, icon: 'none' })
}

function letterOf (index) {
  return badgeOf(index)
}

function makeOption (value, index, total, key) {
  const text = String(value == null ? '' : value)
  return {
    key: key,
    value: text,
    count: text.length,
    badge: badgeOf(index),
    color: optionColor(index, total)
  }
}

function refreshMeta (options) {
  const total = options.length
  return options.map(function (item, index) {
    return Object.assign({}, item, {
      badge: badgeOf(index),
      color: optionColor(index, total),
      count: String(item.value || '').length
    })
  })
}

Page({
  data: {
    question: '',
    description: '',
    options: [
      { key: 'opt_1', value: '', count: 0, badge: 'A', color: optionColor(0, 2) },
      { key: 'opt_2', value: '', count: 0, badge: 'B', color: optionColor(1, 2) }
    ],
    questionCount: 0,
    descriptionCount: 0,
    questionMax: QUESTION_MAX,
    optionMax: OPTION_MAX,
    descMax: DESC_MAX,
    minOptions: MIN_OPTIONS,
    maxOptions: MAX_OPTIONS,
    deadline: '3d',
    deadlineHint: '',
    deadlines: [
      { key: 'today', label: '今天' },
      { key: '3d', label: '3 天' },
      { key: '7d', label: '7 天' },
      { key: 'none', label: '不设' }
    ],
    canCreate: false,
    permissionChecked: false,
    submitting: false
  },

  onLoad () {
    this._submitting = false
    this._blocked = false
    this._optSeq = 2
    this.setData({ deadlineHint: deadlineHint('3d') })
    this.checkPermission()
  },

  checkPermission () {
    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    return ready
      .then(function () { return request('/votes', { data: { status: 'open', page: 1, page_size: 1 } }) })
      .then((res) => {
        const resolved = resolveCanCreate(res)
        if (resolved !== null) return resolved
        return request('/me').then(canCreateFromMe)
      })
      .then((allowed) => {
        this.setData({ canCreate: !!allowed, permissionChecked: true })
        if (!allowed) this.blockCreate('仅家庭管理员可发起投票')
      })
      .catch(() => {
        this.setData({ canCreate: false, permissionChecked: true })
        this.blockCreate('无法校验发起权限，请稍后重试')
      })
  },

  blockCreate (title) {
    if (this._blocked) return
    this._blocked = true
    this._submitting = false
    this.setData({ submitting: false })
    toast(title || '仅家庭管理员可发起投票')
    this.backToList()
  },

  onQuestionInput (e) {
    const value = String(e.detail.value || '')
    this.setData({ question: value, questionCount: value.length })
  },

  onDescriptionInput (e) {
    const value = String(e.detail.value || '')
    this.setData({ description: value, descriptionCount: value.length })
  },

  onOptionInput (e) {
    const index = Number(e.currentTarget && e.currentTarget.dataset ? e.currentTarget.dataset.index : -1)
    const value = String(e.detail.value || '')
    const options = (this.data.options || []).map(function (item, i) {
      if (i !== index) return item
      return Object.assign({}, item, { value: value, count: value.length })
    })
    this.setData({ options: options })
  },

  addOption () {
    const current = this.data.options || []
    if (current.length >= MAX_OPTIONS) {
      toast('最多添加 10 个选项')
      return
    }
    this._optSeq = (this._optSeq || current.length) + 1
    const next = current.concat([makeOption('', current.length, current.length + 1, 'opt_' + this._optSeq)])
    this.setData({ options: refreshMeta(next) })
  },

  removeOption (e) {
    const index = Number(e.currentTarget && e.currentTarget.dataset ? e.currentTarget.dataset.index : -1)
    const current = this.data.options || []
    if (current.length <= MIN_OPTIONS) {
      toast('至少保留 2 个选项')
      return
    }
    if (index < 0 || index >= current.length) return
    const next = current.slice(0, index).concat(current.slice(index + 1))
    this.setData({ options: refreshMeta(next) })
  },

  onDeadlineTap (e) {
    const key = e.currentTarget.dataset.key
    if (!key) return
    this.setData({ deadline: key, deadlineHint: deadlineHint(key) })
  },

  validate () {
    const question = String(this.data.question || '').trim()
    const description = String(this.data.description || '').trim()
    const rawOptions = Array.isArray(this.data.options) ? this.data.options : []
    if (!question) return { error: '请填写投票问题' }
    if (question.length > QUESTION_MAX) return { error: '问题不能超过 30 个字' }
    if (rawOptions.length < MIN_OPTIONS) return { error: '请至少填写 2 个选项' }
    if (rawOptions.length > MAX_OPTIONS) return { error: '最多添加 10 个选项' }
    const options = rawOptions.map(function (item) {
      return String(item && item.value != null ? item.value : '').trim()
    })
    const seen = {}
    for (let i = 0; i < options.length; i++) {
      const letter = letterOf(i)
      const label = options[i]
      if (!label) return { error: '请填写选项 ' + letter }
      if (label.length > OPTION_MAX) return { error: '选项 ' + letter + ' 不能超过 15 个字' }
      const key = label.toLowerCase()
      if (seen[key]) return { error: '选项不能相同' }
      seen[key] = true
    }
    const payload = {
      question: question,
      options: options
    }
    if (description) payload.description = description
    const endsAt = buildEndsAt(this.data.deadline)
    if (endsAt) payload.ends_at = endsAt
    return { payload: payload }
  },

  submit () {
    if (this._submitting) return
    if (this._blocked || (this.data.permissionChecked && !this.data.canCreate)) {
      this.blockCreate('仅家庭管理员可发起投票')
      return
    }
    if (!this.data.permissionChecked) {
      toast('正在校验发起权限，请稍候')
      return
    }
    const result = this.validate()
    if (result.error) {
      toast(result.error)
      return
    }
    this._submitting = true
    this.setData({ submitting: true })
    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return request('/votes', { method: 'POST', data: result.payload }) })
      .then(() => {
        if (app && app.markDirty) app.markDirty()
        this._submitting = false
        this.setData({ submitting: false })
        wx.showToast({ title: '已发起投票', icon: 'success' })
        setTimeout(() => {
          this.backToList()
        }, 500)
      })
      .catch((err) => {
        this._submitting = false
        this.setData({ submitting: false })
        toastError(err)
      })
  },

  backToList () {
    const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : []
    if (pages.length > 1) wx.navigateBack()
    else wx.redirectTo({ url: '/pages/votes/index' })
  }
})
