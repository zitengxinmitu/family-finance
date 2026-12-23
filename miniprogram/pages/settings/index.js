const req = require('../../utils/request')
const mock = require('../../mock/index')
const config = require('../../config/config')

const VERSION = '1.0.0'

Page({
  data: {
    useMock: true,
    baseUrl: '',
    tokenExists: false,
    mockRole: 'admin',
    appName: config.appName,
    version: VERSION
  },

  onShow () {
    this.refresh()
  },

  refresh () {
    const role = mock.currentRole()
    this.setData({
      useMock: req.useMock(),
      baseUrl: config.baseUrl,
      tokenExists: !!req.getToken(),
      mockRole: role === 'owner' || role === 'admin' ? 'admin' : 'member'
    })
  },

  switchMockRole (e) {
    const role = e.currentTarget.dataset.role
    if (!role || role === this.data.mockRole) return
    mock.setRole(role)
    getApp().markDirty()
    this.refresh()
    wx.showToast({
      title: role === 'admin' ? '已切换为管理员' : '已切换为普通成员',
      icon: 'none'
    })
  },

  onToggleMock (e) {
    const value = e.detail.value
    req.setUseMock(value)
    req.logout()
    getApp().resetLogin()
    getApp().markDirty()
    this.refresh()
    wx.showToast({
      title: value ? '已切换为本机演示数据' : '已切换为线上数据',
      icon: 'none'
    })
    getApp().ensureReady().catch(function () {})
  },

  copyBaseUrl () {
    wx.setClipboardData({ data: config.baseUrl })
  },

  relogin () {
    req.logout()
    getApp().resetLogin()
    wx.showLoading({ title: '登录中', mask: true })
    getApp()
      .ensureReady()
      .then(function () {
        wx.hideLoading()
        wx.showToast({ title: '登录成功', icon: 'success' })
      })
      .catch(function (err) {
        wx.hideLoading()
        wx.showToast({ title: (err && err.message) || '登录失败', icon: 'none' })
      })
      .then(() => {
        this.refresh()
      })
  },

  resetMock () {
    wx.showModal({
      title: '重置演示数据',
      content: '将恢复演示数据，期间新增的流水会丢失。',
      confirmText: '重置',
      success: (res) => {
        if (!res.confirm) return
        mock.reset()
        getApp().markDirty()
        wx.showToast({ title: '已重置', icon: 'success' })
      }
    })
  }
})
