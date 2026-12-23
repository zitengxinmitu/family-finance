const { request, toastError } = require('../../utils/request')
const { tintClass } = require('../../utils/tint')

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
    request('/categories')
      .then((res) => {
        const all = (res.list || []).map(function (item) {
          return Object.assign({}, item, {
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
