const { request } = require('../../utils/request')
const { friendlyDateTime } = require('../../utils/format')
const { htmlToNodes, htmlToText } = require('../../utils/html')

Page({
  data: {
    id: '',
    item: null,
    titleText: '',
    metaText: '',
    nodes: [],
    hasContent: false,
    loading: true,
    loadError: ''
  },

  onLoad (options) {
    const id = (options && options.id) || ''
    this._familyId = (options && options.family_id) || ''
    this.setData({ id: id })
    this.load(id)
  },

  load (id) {
    if (!id) {
      this.setData({ loading: false, loadError: '公告不存在' })
      return
    }
    this.setData({ loading: true, loadError: '' })
    request('/announcements/' + id, {
      data: this._familyId ? { family_id: this._familyId } : {}
    })
      .then((res) => {
        const item = (res && res.announcement) || res || {}
        const rawContent = item && item.content
        const content = Array.isArray(rawContent)
          ? rawContent.join('')
          : (rawContent == null ? '' : String(rawContent))
        let nodes = []
        let hasContent = false
        try {
          nodes = htmlToNodes(content)
          hasContent = htmlToText(content, false).length > 0
        } catch (e) {
          nodes = []
          hasContent = false
        }
        const metaText = friendlyDateTime(item.published_at || item.created_at || '')
        this.setData({
          item: item,
          titleText: htmlToText(item.title, true) || '公告',
          metaText: metaText,
          nodes: nodes,
          hasContent: hasContent,
          loading: false,
          loadError: ''
        })
        const read = item.is_read === true || item.read === true
        if (item && item.id && !read) {
          request('/announcements/' + id + '/read', { method: 'POST' })
            .then(() => {
              const next = Object.assign({}, this.data.item || item, {
                is_read: true,
                read: true
              })
              this.setData({ item: next })
              this.notifyListRead(id)
              getApp().markDirty()
            })
            .catch(function () {})
        }
      })
      .catch((err) => {
        this.setData({
          loading: false,
          loadError: (err && err.message) || '加载失败，请重试'
        })
      })
  },

  /** 回写公告列表页的已读状态 */
  notifyListRead (id) {
    const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : []
    for (let i = pages.length - 2; i >= 0; i--) {
      const page = pages[i]
      if (page && typeof page.markReadLocally === 'function') {
        page.markReadLocally(id)
      }
    }
  },

  retry () {
    this.load(this.data.id)
  }
})
