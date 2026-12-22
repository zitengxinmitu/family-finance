const req = require('../../utils/request')
const mock = require('../../mock/index')
const config = require('../../config/config')

const VERSION = '1.0.0'

Page({
  data: {
    useMock: true,
    baseUrl: '',
    tokenExists: false,
    appName: config.appName,
    version: VERSION
  },

  onShow () {
    this.refresh()
  },

  refresh () {
    this.setData({
      useMock: req.useMock(),
      baseUrl: config.baseUrl,
      tokenExists: !!req.getToken()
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
      title: value ? '已切换为 Mock 数据' : '已切换为线上接口',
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
      title: '重置 Mock 数据',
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
