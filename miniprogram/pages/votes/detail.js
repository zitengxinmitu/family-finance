const { request, toastError } = require('../../utils/request')
const { decorateVote } = require('../../utils/vote')

Page({
  data: {
    id: '',
    vote: null,
    loading: true,
    errorText: '',
    balloting: false,
    closing: false
  },

  onLoad (options) {
    const id = (options && options.id) || ''
    const app = getApp()
    this._version = app && app.globalData ? app.globalData.dataVersion : 0
    this._balloting = false
    this._closing = false
    this.setData({ id: id })
    if (!id) {
      this.setData({ loading: false, errorText: '投票不存在' })
      return
    }
    this.load()
  },

  onShow () {
    if (!this.data.id) return
    const app = getApp()
    const version = app && app.globalData ? app.globalData.dataVersion : 0
    if (this._version !== version) {
      this._version = version
      this.load(false)
    }
  },

  load (showLoading) {
    if (!this.data.id) return
    if (showLoading !== false) this.setData({ loading: true, errorText: '' })
    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(() => request('/votes/' + this.data.id))
      .then((res) => {
        const raw = res && res.vote ? res.vote : null
        if (!raw) {
          this.setData({ loading: false, vote: null, errorText: '投票不存在或已删除' })
          return
        }
        this.applyVote(raw)
      })
      .catch((err) => {
        this.setData({ loading: false })
        if (!this.data.vote) {
          this.setData({ errorText: '投票加载失败，请稍后重试' })
        }
        toastError(err)
      })
  },

  applyVote (raw) {
    this.setData({
      vote: decorateVote(raw, true),
      loading: false,
      errorText: ''
    })
  },

  syncVersion () {
    const app = getApp()
    if (app && app.markDirty) app.markDirty()
    if (app && app.globalData) this._version = app.globalData.dataVersion
  },

  tapOption (e) {
    const optionId = e.currentTarget.dataset.optionId
    if (optionId == null || optionId === '') return
    const vote = this.data.vote
    if (!vote) return
    if (vote.status !== 'open') {
      wx.showToast({ title: '投票已结束', icon: 'none' })
      return
    }
    const target = (vote.options || []).filter(function (opt) {
      return String(opt.id) === String(optionId)
    })[0]
    if (!target) return
    if (target.active) return
    if (this._balloting) return
    const changed = vote.myOptionId != null && vote.myOptionId !== ''
    this._balloting = true
    this.setData({ balloting: true })

    request('/votes/' + this.data.id + '/ballot', { method: 'POST', data: { option_id: target.id } })
      .then((res) => {
        this._balloting = false
        this.setData({ balloting: false })
        this.syncVersion()
        const next = res && res.vote ? res.vote : null
        if (next) this.applyVote(next)
        else this.load(false)
        wx.showToast({
          title: changed ? '已改票为 ' + target.badge : '已投票给 ' + target.badge,
          icon: 'none'
        })
      })
      .catch((err) => {
        this._balloting = false
        this.setData({ balloting: false })
        toastError(err)
      })
  },

  closeVote () {
    const vote = this.data.vote
    if (!vote || !vote.canClose) return
    if (this._closing) return
    wx.showModal({
      title: '结束投票？',
      content: '结束后所有成员将无法继续投票，当前结果会保留展示。',
      confirmText: '结束投票',
      confirmColor: '#0E7490',
      success: (res) => {
        if (!res.confirm) return
        this.doClose()
      }
    })
  },

  doClose () {
    if (this._closing) return
    this._closing = true
    this.setData({ closing: true })
    request('/votes/' + this.data.id + '/close', { method: 'POST' })
      .then((res) => {
        this._closing = false
        this.setData({ closing: false })
        this.syncVersion()
        const next = res && res.vote ? res.vote : null
        if (next) this.applyVote(next)
        else this.load(false)
        wx.showToast({ title: '投票已结束', icon: 'none' })
      })
      .catch((err) => {
        this._closing = false
        this.setData({ closing: false })
        toastError(err)
      })
  }
})
