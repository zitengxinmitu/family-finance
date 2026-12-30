const { request, toastError } = require('../../utils/request')
const { money } = require('../../utils/format')
const { tintClass } = require('../../utils/tint')
const { currentFamily, listOf } = require('../../utils/family')

const TYPE_LABEL = {
  cash: '现金',
  bank: '银行卡',
  alipay: '支付宝',
  wechat: '微信',
  investment: '理财',
  other: '其他',
  wallet: '电子钱包',
  credit: '信用卡'
}

const TYPE_ICON = {
  cash: '现',
  bank: '卡',
  alipay: '支',
  wechat: '微',
  investment: '理',
  other: '账',
  wallet: '钱',
  credit: '信'
}

function balanceYuan (account) {
  if (account.current_balance_cents != null) return Number(account.current_balance_cents) / 100
  if (account.balance != null) return Number(account.balance)
  return 0
}

Page({
  data: {
    accounts: [],
    totalText: '0.00',
    loading: true
  },

  onShow () {
    this.load()
  },

  load () {
    const app = getApp()
    const ready = app.ensureReady ? app.ensureReady() : Promise.resolve()
    ready
      .then(function () { return request('/me') })
      .then(function (me) {
        const family = currentFamily(me)
        if (!family || family.id == null) return []
        return request('/families/' + family.id + '/accounts')
      })
      .then((res) => {
        let total = 0
        const accounts = listOf(res).map(function (a) {
          const balance = balanceYuan(a)
          total += balance
          return Object.assign({}, a, {
            typeLabel: TYPE_LABEL[a.type] || '账户',
            balanceText: money(balance),
            icon: a.icon || TYPE_ICON[a.type] || String(a.name || '账').slice(0, 1),
            tintClass: tintClass(a.id || a.name)
          })
        })
        this.setData({
          accounts: accounts,
          totalText: money(total),
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  }
})
