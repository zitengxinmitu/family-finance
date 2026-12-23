const { request, toastError } = require('../../utils/request')
const { dateStr } = require('../../utils/format')
const { parseTime } = require('../../utils/votes')

function defaultDeadlineDate () {
  const d = new Date()
  d.setDate(d.getDate() + 3)
  return dateStr(d)
}

Page({
  data: {
    form: {
      title: '',
      description: '',
      option_a: '',
      option_b: '',
      deadlineDate: '',
      deadlineTime: '20:00'
    },
    minDate: '',
    errors: {},
    submitting: false
  },

  onLoad () {
    const today = dateStr(new Date())
    this.setData({
      minDate: today,
      'form.deadlineDate': defaultDeadlineDate(),
      'form.deadlineTime': '20:00'
    })
  },

  onInput (e) {
    const field = e.currentTarget.dataset.field
    if (!field) return
    const value = e.detail.value
    const patch = {}
    patch['form.' + field] = value
    if (this.data.errors[field]) patch['errors.' + field] = ''
    if (field === 'option_a' || field === 'option_b') {
      if (this.data.errors.option_a) patch['errors.option_a'] = ''
      if (this.data.errors.option_b) patch['errors.option_b'] = ''
    }
    this.setData(patch)
  },

  onDateChange (e) {
    const value = e.detail.value
    this.setData({
      'form.deadlineDate': value,
      'errors.deadline': ''
    })
  },

  onTimeChange (e) {
    const value = e.detail.value
    this.setData({
      'form.deadlineTime': value,
      'errors.deadline': ''
    })
  },

  validate () {
    const form = this.data.form
    const errors = {}
    const title = String(form.title || '').trim()
    const optionA = String(form.option_a || '').trim()
    const optionB = String(form.option_b || '').trim()
    const description = String(form.description || '').trim()
    const deadlineTime = form.deadlineTime || '23:59'
    const deadline = form.deadlineDate ? form.deadlineDate + ' ' + deadlineTime : ''

    if (!title) errors.title = '请填写投票标题'
    else if (title.length > 50) errors.title = '标题最多 50 个字'

    if (!optionA) errors.option_a = '请填写选项 A'
    else if (optionA.length > 30) errors.option_a = '选项 A 最多 30 个字'

    if (!optionB) errors.option_b = '请填写选项 B'
    else if (optionB.length > 30) errors.option_b = '选项 B 最多 30 个字'

    if (optionA && optionB && optionA === optionB) {
      errors.option_b = '选项 A 和选项 B 不能相同'
    }

    if (!deadline) {
      errors.deadline = '请选择截止时间'
    } else {
      const ts = parseTime(deadline)
      if (ts == null) errors.deadline = '截止时间格式不正确'
      else if (ts <= Date.now()) errors.deadline = '截止时间需晚于当前时间'
    }

    const firstError = errors.title || errors.option_a || errors.option_b || errors.deadline || ''
    return {
      errors: errors,
      firstError: firstError,
      payload: {
        title: title,
        description: description,
        option_a: optionA,
        option_b: optionB,
        deadline: deadline
      }
    }
  },

  onSubmit () {
    if (this.data.submitting) return
    const result = this.validate()
    if (result.firstError) {
      this.setData({ errors: result.errors })
      wx.showToast({ title: result.firstError, icon: 'none' })
      return
    }
    this.setData({ submitting: true, errors: {} })
    request('/votes', { method: 'POST', data: result.payload })
      .then((res) => {
        const vote = (res && (res.vote || res)) || {}
        getApp().markDirty()
        wx.showToast({ title: '已发起投票', icon: 'success' })
        if (vote.id) {
          wx.redirectTo({ url: '/pages/votes/detail?id=' + vote.id })
        } else {
          wx.navigateBack()
        }
      })
      .catch((err) => {
        this.setData({ submitting: false })
        toastError(err)
      })
  }
})
