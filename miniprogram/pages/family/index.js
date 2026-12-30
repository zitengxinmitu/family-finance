const { request, toastError } = require('../../utils/request')
const { tintClass } = require('../../utils/tint')
const {
  currentFamily,
  familyRoleLabel,
  memberCountText,
  listOf
} = require('../../utils/family')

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
    Promise.all([request('/me'), request('/families')])
      .then((res) => {
        const me = res[0] || {}
        const current = currentFamily(me) || {}
        const currentId = current.id != null ? String(current.id) : ''
        const list = listOf(res[1]).map(function (item) {
          const created = item.created_at ? String(item.created_at).slice(0, 10) : ''
          return Object.assign({}, item, {
            initial: String(item.name || '家').slice(0, 1),
            role_label: familyRoleLabel(item, me),
            metaText: memberCountText(item) + (created ? ' · 创建于 ' + created : ''),
            isCurrent: currentId !== '' && String(item.id) === currentId,
            tintClass: tintClass(item.id || item.name)
          })
        })
        this.setData({
          families: list,
          currentId: currentId,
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
    if (id === undefined || id === null || id === '') return
    if (String(id) === String(this.data.currentId)) return
    wx.showLoading({ title: '切换中', mask: true })
    request('/families/' + id + '/switch', { method: 'POST' })
      .then(() => {
        wx.hideLoading()
        const app = getApp()
        // 清空当前家庭的账户 / 分类 / 成员缓存
        if (app.invalidateMeta) app.invalidateMeta()
        if (app.globalData) app.globalData.family = null
        if (app.markDirty) app.markDirty()
        this.setData({ currentId: String(id) })
        wx.showToast({ title: '已切换家庭', icon: 'success' })
        this.load()
      })
      .catch((err) => {
        wx.hideLoading()
        toastError(err)
      })
  }
})
