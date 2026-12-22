const { formatAmountInput } = require('../../utils/format')

Component({
  options: {
    styleIsolation: 'apply-shared'
  },

  properties: {
    visible: { type: Boolean, value: false },
    value: { type: String, value: '' },
    disabled: { type: Boolean, value: false },
    confirmText: { type: String, value: '完成' },
    maxLength: { type: Number, value: 9 }
  },

  data: {
    keys: [
      { key: '1', label: '1' },
      { key: '2', label: '2' },
      { key: '3', label: '3' },
      { key: '4', label: '4' },
      { key: '5', label: '5' },
      { key: '6', label: '6' },
      { key: '7', label: '7' },
      { key: '8', label: '8' },
      { key: '9', label: '9' },
      { key: '.', label: '.' },
      { key: '0', label: '0' },
      { key: 'del', label: '⌫' }
    ]
  },

  methods: {
    onKey (e) {
      if (this.data.disabled) return
      const key = e.currentTarget.dataset.key
      let value = this.data.value || ''
      if (key === 'del') {
        value = value.slice(0, Math.max(0, value.length - 1))
      } else if (key === '.') {
        if (value.indexOf('.') >= 0) return
        value = value === '' ? '0.' : value + '.'
      } else {
        if (value === '0') value = ''
        value = formatAmountInput(value + key)
        if (value.replace('.', '').replace(/^0+/, '').length > this.data.maxLength) return
      }
      this.triggerEvent('input', { value: value })
    },

    onConfirm () {
      if (this.data.disabled) return
      this.triggerEvent('confirm', { value: this.data.value })
    }
  }
})
