Component({
  options: {
    styleIsolation: 'apply-shared'
  },

  properties: {
    categories: { type: Array, value: [] },
    value: { type: String, value: '' }
  },

  methods: {
    onTap (e) {
      const id = e.currentTarget.dataset.id
      const category = (this.data.categories || []).filter(function (c) { return c.id === id })[0]
      this.triggerEvent('change', { id: id, category: category })
    }
  }
})
