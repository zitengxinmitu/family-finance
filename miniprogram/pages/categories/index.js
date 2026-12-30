const { request, toastError } = require('../../utils/request')
const { tintClass } = require('../../utils/tint')
const { currentFamily, listOf } = require('../../utils/family')

Page({
  data: {
    type: 'expense',
    all: [],
    list: [],
    loading: true
  },

  onLoad () {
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
        return request('/families/' + family.id + '/categories')
      })
      .then((res) => {
        const all = listOf(res).map(function (item) {
          return Object.assign({}, item, {
            icon: item.icon || String(item.name || '类').slice(0, 1),
            tintClass: tintClass(item.id || item.name)
          })
        })
        this.setData({ all: all, loading: false })
        this.filterList(this.data.type)
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  },

  filterList (type) {
    const list = this.data.all.filter(function (item) { return item.type === type })
    this.setData({ type: type, list: list })
  },

  onTab (e) {
    this.filterList(e.currentTarget.dataset.type)
  }
})
