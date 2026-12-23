const { request, toastError } = require('../../utils/request')
const { tintClass } = require('../../utils/tint')

const DESC = {
  owner: '创建者，拥有全部权限',
  admin: '管理员，可管理成员与账本',
  member: '成员，可记账与查看报表'
}

Page({
  data: {
    members: [],
    familyName: '',
    loading: true
  },

  onShow () {
    this.load()
  },

  load () {
    request('/me')
      .then(function (me) {
        const familyId = (me && me.family && me.family.id) || ''
        return Promise.all([
          Promise.resolve(me),
          familyId ? request('/families/' + familyId + '/members') : Promise.resolve({ list: [] })
        ])
      })
      .then((res) => {
        const me = res[0] || {}
        const members = (res[1].list || []).map(function (m) {
          return Object.assign({}, m, {
            desc: DESC[m.role] || '家庭记账成员',
            tintClass: tintClass(m.id || m.name)
          })
        })
        this.setData({
          members: members,
          familyName: (me.family && me.family.name) || '',
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  }
})
