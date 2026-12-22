const { request, toastError } = require('../../utils/request')

Page({
  data: {
    loading: true,
    error: '',
    announcement: null
  },

  onLoad (options) {
    this._id = (options && options.id) ? decodeURIComponent(options.id) : ''
    this.load()
  },

  load () {
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    this.setData({ loading: true, error: '', announcement: null })

    ready
      .then(function () { return request('/me') })
      .then((me) => {
        if (!this._id) throw new Error('缺少公告编号')
        const familyId = (me && me.family && me.family.id) ||
          (me && me.families && me.families[0] && me.families[0].id) || ''
        return request('/announcements/' + encodeURIComponent(this._id), { data: { family_id: familyId } })
      })
      .then((res) => {
        const item = (res && res.announcement) || res || null
        if (!item || !item.id) throw new Error('公告不存在或已下架')
        const announcement = Object.assign({}, item, {
          scopeText: item.family_id ? (item.family_name || '家庭公告') : '全员公告',
          dateText: String(item.published_at || item.created_at || '').slice(0, 10)
        })
        this.setData({ loading: false, announcement: announcement })
        wx.setNavigationBarTitle({ title: item.title || '公告详情' })
      })
      .catch((err) => {
        this.setData({
          loading: false,
          error: (err && err.message) || '公告不存在或已下架'
        })
        toastError(err)
      })
  }
})
