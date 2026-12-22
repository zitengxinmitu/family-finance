Component({
  options: {
    styleIsolation: 'apply-shared'
  },

  properties: {
    text: { type: String, value: '暂无数据' },
    hint: { type: String, value: '' },
    mark: { type: String, value: '—' },
    actionText: { type: String, value: '' }
  },

  methods: {
    onAction () {
      this.triggerEvent('action')
    }
  }
})
