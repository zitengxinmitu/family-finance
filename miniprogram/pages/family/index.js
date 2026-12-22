const { request, toastError } = require('../../utils/request')

Page({
  data: {
    families: [],
    currentId: '',
    loading: true
  },

  onShow () {
    this.load()
  },

  load () {
    request('/families')
      .then((res) => {
        const colors = ['#0E7490', '#6172F3', '#F79009', '#12B76A']
        const list = (res.list || []).map(function (item, index) {
          return Object.assign({}, item, {
            initial: String(item.name || '家').slice(0, 1),
            color: colors[index % colors.length]
          })
        })
        this.setData({
          families: list,
          currentId: res.current_family_id || '',
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  },

  onSwitch (e) {
    const id = e.currentTarget.dataset.id
    if (!id || id === this.data.currentId) return
    wx.showLoading({ title: '切换中', mask: true })
    request('/families/' + id + '/switch', { method: 'POST' })
      .then(() => {
        wx.hideLoading()
        this.setData({ currentId: id })
        getApp().markDirty()
        wx.showToast({ title: '已切换家庭', icon: 'success' })
        setTimeout(function () {
          wx.navigateBack()
        }, 500)
      })
      .catch((err) => {
        wx.hideLoading()
        toastError(err)
      })
  }
})
