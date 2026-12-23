const { request, toastError } = require('../../utils/request')
const { htmlToNodes, htmlToText } = require('../../utils/html')

Page({
  data: {
    id: '',
    item: null,
    titleText: '',
    nodes: [],
    hasContent: false,
    loading: true
  },

  onLoad (options) {
    const id = (options && options.id) || ''
    this.setData({ id: id })
    this.load(id)
  },

  load (id) {
    if (!id) {
      this.setData({ loading: false })
      return
    }
    request('/announcements/' + id)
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
        this.setData({
          item: item,
          titleText: htmlToText(item.title, true) || '公告',
          nodes: nodes,
          hasContent: hasContent,
          loading: false
        })
        if (item && item.id && !item.read) {
          request('/announcements/' + id + '/read', { method: 'POST' })
            .then(function () {
              getApp().markDirty()
            })
            .catch(function () {})
        }
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  }
})
