const { request, toastError } = require('../../utils/request')
const { normalizeVote } = require('../../utils/votes')

Page({
  data: {
    tabs: [
      { key: 'active', label: '进行中' },
      { key: 'finished', label: '已结束' },
      { key: 'all', label: '全部' }
    ],
    tab: 'active',
    allVotes: [],
    votes: [],
    loading: true,
    emptyText: '还没有进行中的投票',
    emptyHint: '发起一个 A/B 投票，让家人一起决定',
    emptyMark: '投'
  },

  onLoad () {
    this._version = -1
  },

  onShow () {
    const app = getApp()
    if (this._version !== app.globalData.dataVersion) {
      this._version = app.globalData.dataVersion
      this.load()
    }
  },

  onPullDownRefresh () {
    this.load(true)
  },

  load (fromPull) {
    if (!fromPull) this.setData({ loading: true })
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () {
        return request('/votes', { data: { page: 1, page_size: 100 } })
      })
      .then((res) => {
        const raw = (res && (res.list || res.items)) || []
        const allVotes = raw.map(function (vote) {
          return normalizeVote(vote)
        })
        this.setData({
          allVotes: allVotes,
          loading: false
        })
        this.applyTab(this.data.tab, allVotes)
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
      .then(function () {
        wx.stopPullDownRefresh()
      })
  },

  applyTab (tab, allVotes) {
    const all = allVotes || this.data.allVotes || []
    let votes = all
    let emptyText = '还没有投票'
    let emptyHint = '发起一个 A/B 投票，让家人一起决定'
    if (tab === 'active') {
      votes = all.filter(function (vote) { return vote.statusKey === 'active' })
      emptyText = '还没有进行中的投票'
      emptyHint = '发起一个 A/B 投票，让家人一起决定'
    } else if (tab === 'finished') {
      votes = all.filter(function (vote) { return vote.statusKey !== 'active' })
      emptyText = '还没有已结束的投票'
      emptyHint = '投票结束或过期后会出现在这里'
    }
    this.setData({
      tab: tab,
      votes: votes,
      emptyText: emptyText,
      emptyHint: emptyHint
    })
  },

  onTab (e) {
    const tab = e.currentTarget.dataset.key
    if (!tab || tab === this.data.tab) return
    this.applyTab(tab)
  },

  goDetail (e) {
    const id = e.currentTarget.dataset.id
    if (!id) return
    wx.navigateTo({ url: '/pages/votes/detail?id=' + id })
  },

  goCreate () {
    wx.navigateTo({ url: '/pages/votes/create' })
  }
})
