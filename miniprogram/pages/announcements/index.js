const { request, toastError } = require('../../utils/request')
const { friendlyDateTime } = require('../../utils/format')
const { htmlToText } = require('../../utils/html')
const { currentFamily } = require('../../utils/family')

const PAGE_SIZE = 20

/** 兼容数组与分页对象两种返回结构；数组一次加载完 */
function normalizeList (res, page) {
  if (Array.isArray(res)) {
    return { items: res, total: res.length, hasMore: false }
  }
  const items = res && Array.isArray(res.list)
    ? res.list
    : (res && Array.isArray(res.items) ? res.items : [])
  const pagination = (res && res.pagination) || {}
  const pageSize = Number(pagination.page_size || (res && res.page_size)) || PAGE_SIZE
  const total = pagination.total != null
    ? Math.max(0, Number(pagination.total) || 0)
    : (res && res.total != null ? Math.max(0, Number(res.total) || 0) : items.length)
  const hasMore = res && res.has_more != null
    ? !!res.has_more
    : (items.length > 0 && page * pageSize < total)
  return { items: items, total: total, hasMore: hasMore }
}

function dateOnly (value) {
  const text = friendlyDateTime(value)
  if (!text) return ''
  return String(text).split(' ')[0]
}

function decorate (item, index) {
  const raw = item || {}
  const read = raw.is_read === true || raw.read === true
  const summary = htmlToText(raw.content, true)
  return {
    id: raw.id,
    key: raw.id != null ? String(raw.id) : 'ann_' + index,
    title: htmlToText(raw.title, true) || '公告',
    dateText: dateOnly(raw.published_at || raw.created_at || ''),
    summary: summary.length > 60 ? summary.slice(0, 60) + '…' : summary,
    is_read: read,
    readText: read ? '已读' : '未读'
  }
}

Page({
  data: {
    list: [],
    page: 0,
    total: 0,
    hasMore: false,
    loading: true,
    loadingMore: false,
    loadError: ''
  },

  onLoad () {
    this._seq = 0
    this._familyId = ''
    this._version = getApp().globalData ? getApp().globalData.dataVersion : 0
    this.load(true)
  },

  onPullDownRefresh () {
    this.load(true, true)
  },

  onReachBottom () {
    if (this.data.hasMore && !this.data.loading && !this.data.loadingMore) {
      this.load(false)
    }
  },

  load (reset, fromPull) {
    if (!reset && (this.data.loading || this.data.loadingMore || !this.data.hasMore)) return
    const page = reset ? 1 : this.data.page + 1
    const seq = ++this._seq
    if (reset) {
      this.setData({ loading: true, loadingMore: false, loadError: '' })
    } else {
      this.setData({ loadingMore: true })
    }

    const app = getApp()
    const ready = app && app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(() => {
        if (!reset && this._familyId) return this._familyId
        return request('/me').then((me) => {
          const family = currentFamily(me)
          const familyId = family && family.id != null ? family.id : ''
          this._familyId = familyId
          return familyId
        })
      })
      .then((familyId) => {
        if (!familyId) return { items: [], total: 0, hasMore: false }
        return request('/announcements', {
          data: { family_id: familyId, page: page, page_size: PAGE_SIZE }
        }).then(function (res) {
          return normalizeList(res, page)
        })
      })
      .then((result) => {
        if (seq !== this._seq) return
        if (fromPull && wx.stopPullDownRefresh) wx.stopPullDownRefresh()
        const items = (result.items || []).map(decorate)
        const list = reset ? items : this.data.list.concat(items)
        if (app && app.globalData) this._version = app.globalData.dataVersion
        this.setData({
          list: list,
          page: page,
          total: result.total != null ? result.total : list.length,
          hasMore: !!result.hasMore,
          loading: false,
          loadingMore: false,
          loadError: ''
        })
      })
      .catch((err) => {
        if (seq !== this._seq) return
        if (fromPull && wx.stopPullDownRefresh) wx.stopPullDownRefresh()
        this.setData({
          loading: false,
          loadingMore: false,
          hasMore: false,
          loadError: (err && err.message) || '加载失败，请重试'
        })
        toastError(err)
      })
  },

  retry () {
    this.load(true)
  },

  openDetail (e) {
    const id = e.currentTarget.dataset.id
    if (id === undefined || id === null || id === '') return
    let url = '/pages/announcement/detail?id=' + id
    if (this._familyId) url += '&family_id=' + this._familyId
    wx.navigateTo({ url: url })
  },

  /** 详情页调用已读接口成功后回写当前列表状态 */
  markReadLocally (id) {
    const list = (this.data.list || []).map(function (item) {
      if (String(item.id) !== String(id)) return item
      return Object.assign({}, item, { is_read: true, readText: '已读' })
    })
    const app = getApp()
    if (app && app.globalData) this._version = app.globalData.dataVersion
    this.setData({ list: list })
  }
})
