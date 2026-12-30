const { request, toastError } = require('../../utils/request')
const { decorateVote, resolveCanCreate, canCreateFromMe } = require('../../utils/vote')

const PAGE_SIZE = 20

function emptyStateOf (tab, canCreate) {
  if (tab === 'closed') {
    return {
      emptyText: '还没有已结束的投票',
      emptyHint: '进行中的投票结束后会出现在这里',
      emptyActionText: ''
    }
  }
  if (tab === 'all') {
    return {
      emptyText: '还没有家庭投票',
      emptyHint: canCreate ? '发起一次投票，听听家人的意见' : '家庭里发起投票后会显示在这里',
      emptyActionText: canCreate ? '发起投票' : ''
    }
  }
  return {
    emptyText: '还没有进行中的投票',
    emptyHint: canCreate ? '遇到分歧？发起一次投票吧' : '家庭里发起投票后会显示在这里',
    emptyActionText: canCreate ? '发起投票' : ''
  }
}

Page({
  data: {
    tab: 'open',
    tabs: [
      { key: 'open', label: '进行中' },
      { key: 'closed', label: '已结束' },
      { key: 'all', label: '全部' }
    ],
    list: [],
    page: 0,
    total: 0,
    loading: true,
    loadingMore: false,
    hasMore: false,
    canCreate: false,
    emptyText: '',
    emptyHint: '',
    emptyActionText: ''
  },

  onLoad () {
    const app = getApp()
    this._version = app && app.globalData ? app.globalData.dataVersion : 0
    this._seq = 0
    this.loadList(true)
  },

  onShow () {
    const app = getApp()
    const version = app && app.globalData ? app.globalData.dataVersion : 0
    if (this._version !== version) {
      this._version = version
      this.loadList(true)
    }
  },

  onPullDownRefresh () {
    this.loadList(true, true)
  },

  onReachBottom () {
    if (this.data.hasMore && !this.data.loading && !this.data.loadingMore) {
      this.loadList(false)
    }
  },

  loadList (reset, fromPull) {
    if (!reset && (this.data.loading || this.data.loadingMore || !this.data.hasMore)) return
    const page = reset ? 1 : this.data.page + 1
    const seq = ++this._seq
    if (reset) {
      this.setData({ loading: true, loadingMore: false })
    } else {
      this.setData({ loadingMore: true })
    }

    const params = { page: page, page_size: PAGE_SIZE }
    if (this.data.tab !== 'all') params.status = this.data.tab

    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return request('/votes', { data: params }) })
      .then((res) => {
        if (seq !== this._seq) return null
        const rawList = res && Array.isArray(res.list) ? res.list : []
        const resolved = resolveCanCreate(res)
        if (resolved !== null) return { res: res, rawList: rawList, canCreate: resolved }
        // 空列表时列表对象里没有 can_create，回退 /me 的角色判断
        return request('/me')
          .then(function (me) { return canCreateFromMe(me) })
          .catch(function () { return false })
          .then(function (allowed) {
            return { res: res, rawList: rawList, canCreate: allowed }
          })
      })
      .then((result) => {
        if (!result || seq !== this._seq) return
        if (fromPull && wx.stopPullDownRefresh) wx.stopPullDownRefresh()
        const res = result.res
        const rawList = result.rawList
        const canCreate = result.canCreate
        const items = rawList.map(function (v) { return decorateVote(v, false) })
        const list = reset ? items : this.data.list.concat(items)
        const pagination = (res && res.pagination) || {}
        const total = pagination.total != null
          ? Math.max(0, Number(pagination.total) || 0)
          : list.length
        const pageSize = Number(pagination.page_size) || PAGE_SIZE
        const hasMore = items.length > 0 && page * pageSize < total
        this.setData(Object.assign({
          list: list,
          page: page,
          total: total,
          hasMore: hasMore,
          canCreate: canCreate,
          loading: false,
          loadingMore: false
        }, list.length ? { emptyText: '', emptyHint: '', emptyActionText: '' } : emptyStateOf(this.data.tab, canCreate)))
      })
      .catch((err) => {
        if (seq !== this._seq) return
        if (fromPull && wx.stopPullDownRefresh) wx.stopPullDownRefresh()
        const patch = { loading: false, loadingMore: false, hasMore: false, canCreate: false }
        if (reset) {
          patch.list = []
          patch.page = 0
          patch.total = 0
          Object.assign(patch, emptyStateOf(this.data.tab, false))
        }
        this.setData(patch)
        // mock 关闭或网络异常时保留页面与空态，不白屏
        toastError(err)
      })
  },

  onTabTap (e) {
    const key = e.currentTarget.dataset.key
    if (!key || key === this.data.tab) return
    this.setData(Object.assign({
      tab: key,
      list: [],
      page: 0,
      total: 0,
      hasMore: false,
      loading: true,
      loadingMore: false
    }, emptyStateOf(key, this.data.canCreate)))
    this.loadList(true)
  },

  onCardTap (e) {
    const id = e.currentTarget.dataset.id
    if (!id) return
    wx.navigateTo({ url: '/pages/votes/detail?id=' + id })
  },

  goCreate () {
    if (!this.data.canCreate) {
      wx.showToast({ title: '仅家庭管理员可发起投票', icon: 'none' })
      return
    }
    wx.navigateTo({ url: '/pages/votes/create' })
  },

  onEmptyAction () {
    if (this.data.emptyActionText) this.goCreate()
  }
})
