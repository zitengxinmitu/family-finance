const { request, toastError } = require('../../utils/request')
const { COLOR_A, COLOR_B } = require('../../utils/vote')

const QUESTION_MAX = 30
const OPTION_MAX = 15
const DESC_MAX = 200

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

Page({
  data: {
    question: '',
    description: '',
    optionA: '',
    optionB: '',
    questionCount: 0,
    descriptionCount: 0,
    optionACount: 0,
    optionBCount: 0,
    questionMax: QUESTION_MAX,
    optionMax: OPTION_MAX,
    descMax: DESC_MAX,
    deadline: '3d',
    deadlineHint: '',
    deadlines: [
      { key: 'today', label: '今天' },
      { key: '3d', label: '3 天' },
      { key: '7d', label: '7 天' },
      { key: 'none', label: '不设' }
    ],
    colorA: COLOR_A,
    colorB: COLOR_B,
    canCreate: false,
    permissionChecked: false,
    submitting: false
  },

  onLoad () {
    this._submitting = false
    this._blocked = false
    this.setData({ deadlineHint: deadlineHint('3d') })
    this.checkPermission()
  },

  checkPermission () {
    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    return ready
      .then(function () { return request('/votes', { data: { status: 'open', page: 1, page_size: 1 } }) })
      .then((res) => {
        // can_create 缺失或非 true 时按不可发起处理
        const allowed = !!(res && res.can_create === true)
        this.setData({ canCreate: allowed, permissionChecked: true })
        if (!allowed) this.blockCreate()
      })
      .catch(() => {
        this.setData({ canCreate: false, permissionChecked: true })
        this.blockCreate()
      })
  },

  blockCreate () {
    if (this._blocked) return
    this._blocked = true
    this._submitting = false
    this.setData({ submitting: false })
    wx.showToast({ title: '仅家庭管理员可发起投票', icon: 'none' })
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

  onOptionAInput (e) {
    const value = String(e.detail.value || '')
    this.setData({ optionA: value, optionACount: value.length })
  },

  onOptionBInput (e) {
    const value = String(e.detail.value || '')
    this.setData({ optionB: value, optionBCount: value.length })
  },

  onDeadlineTap (e) {
    const key = e.currentTarget.dataset.key
    if (!key) return
    this.setData({ deadline: key, deadlineHint: deadlineHint(key) })
  },

  validate () {
    const question = String(this.data.question || '').trim()
    const description = String(this.data.description || '').trim()
    const optionA = String(this.data.optionA || '').trim()
    const optionB = String(this.data.optionB || '').trim()
    if (!question) return { error: '请填写投票问题' }
    if (question.length > QUESTION_MAX) return { error: '问题不能超过 30 个字' }
    if (!optionA) return { error: '请填写选项 A' }
    if (!optionB) return { error: '请填写选项 B' }
    if (optionA.length > OPTION_MAX) return { error: '选项 A 不能超过 15 个字' }
    if (optionB.length > OPTION_MAX) return { error: '选项 B 不能超过 15 个字' }
    if (optionA === optionB) return { error: '两个选项不能相同' }
    const payload = {
      question: question,
      option_a: optionA,
      option_b: optionB
    }
    if (description) payload.description = description
    const endsAt = buildEndsAt(this.data.deadline)
    if (endsAt) payload.ends_at = endsAt
    return { payload: payload }
  },

  submit () {
    if (this._submitting) return
    if (this._blocked || (this.data.permissionChecked && !this.data.canCreate)) {
      this.blockCreate()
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
