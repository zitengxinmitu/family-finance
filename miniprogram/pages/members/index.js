const { request, toastError } = require('../../utils/request')
const { tintClass } = require('../../utils/tint')
const { currentFamily, listOf } = require('../../utils/family')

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
        const family = currentFamily(me) || {}
        const familyId = family.id != null ? family.id : ''
        return Promise.all([
          Promise.resolve({ family: family }),
          familyId ? request('/families/' + familyId + '/members') : Promise.resolve([])
        ])
      })
      .then((res) => {
        const family = (res[0] && res[0].family) || {}
        const members = listOf(res[1]).map(function (m) {
          const role = m.role || 'member'
          return Object.assign({}, m, {
            id: m.user_id != null ? m.user_id : m.id,
            initial: String(m.name || '?').slice(0, 1),
            role: role,
            role_label: m.is_owner
              ? '创建者'
              : role === 'admin'
                ? '管理员'
                : role === 'bookkeeper'
                  ? '记账员'
                  : '成员',
            desc: DESC[role] || '家庭记账成员',
            tintClass: tintClass(m.user_id || m.name)
          })
        })
        this.setData({
          members: members,
          familyName: family.name || '',
          loading: false
        })
      })
      .catch((err) => {
        this.setData({ loading: false })
        toastError(err)
      })
  }
})
