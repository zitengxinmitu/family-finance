const { request, toastError } = require('../../utils/request')
const { normalizeVote } = require('../../utils/votes')

Page({
  data: {
    id: '',
    vote: null,
    loading: true,
    voting: false,
    closing: false
  },

  onLoad (options) {
    const id = (options && options.id) || ''
    this._loaded = false
    this._version = -1
    this.setData({ id: id })
    this.load()
  },

  onShow () {
    if (!this._loaded) return
    const version = getApp().globalData.dataVersion
    if (this._version !== version) {
      this._version = version
      this.load(true)
    }
  },

  onPullDownRefresh () {
    this.load(true)
  },

  load (silent) {
    const id = this.data.id
    if (!id) {
      this.setData({ loading: false })
      return
    }
    if (!silent) this.setData({ loading: true })
    request('/votes/' + id)
      .then((res) => {
        const raw = (res && (res.vote || res)) || {}
        if (!raw || !raw.id) {
          this.setData({ vote: null, loading: false })
          return
        }
        this._loaded = true
        this._version = getApp().globalData.dataVersion
        this.setData({
          vote: normalizeVote(raw),
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
      .then(function () {
        wx.stopPullDownRefresh()
      })
  },

  onVoteOption (e) {
    const key = e.currentTarget.dataset.key
    const vote = this.data.vote
    if (!vote || this.data.voting) return
    if (!vote.canVote) {
      wx.showToast({
        title: vote.statusKey === 'ended' ? '投票已结束' : '投票已过期',
        icon: 'none'
      })
      return
    }
    if (vote.myVote === key) {
      wx.showToast({ title: '你已投过该选项，可改投另一项', icon: 'none' })
      return
    }
    const changing = !!vote.myVote
    this.setData({ voting: true })
    request('/votes/' + vote.id + '/vote', {
      method: 'POST',
      data: { option: key }
    })
      .then((res) => {
        const raw = (res && (res.vote || res)) || {}
        const updated = normalizeVote(raw)
        getApp().markDirty()
        this._version = getApp().globalData.dataVersion
        this.setData({
          vote: updated || vote,
          voting: false
        })
        wx.showToast({
          title: (changing ? '已改投 ' : '已投 ') + key.toUpperCase(),
          icon: 'success'
        })
      })
      .catch((err) => {
        this.setData({ voting: false })
        toastError(err)
      })
  },

  onCloseVote () {
    const vote = this.data.vote
    if (!vote || !vote.canClose || this.data.closing) return
    wx.showModal({
      title: '结束投票？',
      content: '结束后成员不能再投票或改票，结果会锁定。',
      confirmText: '结束',
      confirmColor: '#0E7490',
      success: (res) => {
        if (!res.confirm) return
        this.setData({ closing: true })
        request('/votes/' + vote.id + '/close', { method: 'POST' })
          .then((r) => {
            const raw = (r && (r.vote || r)) || {}
            const updated = normalizeVote(raw)
            getApp().markDirty()
            this._version = getApp().globalData.dataVersion
            this.setData({
              vote: updated || vote,
              closing: false
            })
            wx.showToast({ title: '投票已结束', icon: 'success' })
          })
          .catch((err) => {
            this.setData({ closing: false })
            toastError(err)
          })
      }
    })
  }
})
