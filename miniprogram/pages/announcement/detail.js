const { request, toastError } = require('../../utils/request')

Page({
  data: {
    id: '',
    item: null,
    paragraphs: [],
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
        this.setData({
          item: item,
          paragraphs: String(item.content || '').split('\n').filter(function (line) { return line.trim() }),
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
