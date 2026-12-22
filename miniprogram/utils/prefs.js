/**
 * 本地偏好：上次选择的账户 / 成员 / 分类，以及最近使用分类
 * 目的：打开「记一笔」后只需输金额 + 点完成即可落账（3 次点击完成记账）
 */

const ACCOUNT_KEY = 'ff_last_account'
const MEMBER_KEY = 'ff_last_member'
const CATEGORY_KEY = 'ff_last_category_'
const RECENT_KEY = 'ff_recent_categories'

function getLastAccount () {
  return wx.getStorageSync(ACCOUNT_KEY) || ''
}

function getLastMember () {
  return wx.getStorageSync(MEMBER_KEY) || ''
}

function getLastCategory (type) {
  return wx.getStorageSync(CATEGORY_KEY + (type || 'expense')) || ''
}

function saveLastChoices (choices) {
  const data = choices || {}
  if (data.accountId) wx.setStorageSync(ACCOUNT_KEY, data.accountId)
  if (data.memberId) wx.setStorageSync(MEMBER_KEY, data.memberId)
  if (data.categoryId && data.type && data.type !== 'transfer') {
    wx.setStorageSync(CATEGORY_KEY + data.type, data.categoryId)
  }
}

function getRecentCategoryIds () {
  const list = wx.getStorageSync(RECENT_KEY)
  return Array.isArray(list) ? list : []
}

function pushRecentCategory (id) {
  if (!id) return
  const list = getRecentCategoryIds().filter(function (item) { return item !== id })
  list.unshift(id)
  wx.setStorageSync(RECENT_KEY, list.slice(0, 8))
}

module.exports = {
  getLastAccount,
  getLastMember,
  getLastCategory,
  saveLastChoices,
  getRecentCategoryIds,
  pushRecentCategory
}
