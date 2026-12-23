const { request, toastError } = require('../../utils/request')
const { money } = require('../../utils/format')
const { tintClass } = require('../../utils/tint')

const TYPE_LABEL = {
  wallet: '电子钱包',
  bank: '银行卡',
  cash: '现金',
  credit: '信用卡'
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
    request('/accounts')
      .then((res) => {
        let total = 0
        const accounts = (res.list || []).map(function (a) {
          total += Number(a.balance || 0)
          return Object.assign({}, a, {
            typeLabel: TYPE_LABEL[a.type] || '账户',
            balanceText: money(a.balance),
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
