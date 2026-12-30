/**
 * 家庭相关共用解析
 * 后端 /me 返回 { id, name, avatar, phone, current_family_id, families }，
 * 当前家庭优先取 current_family_id 对应项，缺失时回退 families 第一项，
 * 与投票页 canCreateFromMe 及后端默认家庭口径一致。
 */

const ROLE_LABELS = {
  owner: '创建者',
  admin: '管理员',
  bookkeeper: '记账员',
  member: '成员'
}

function familiesOf (me) {
  if (!me || !Array.isArray(me.families)) return []
  return me.families
}

function currentFamily (me) {
  const families = familiesOf(me)
  if (!families.length) return null
  const currentId = me && me.current_family_id
  if (currentId !== undefined && currentId !== null && currentId !== '') {
    const matched = families.filter(function (family) {
      return family && String(family.id) === String(currentId)
    })[0]
    if (matched) return matched
  }
  return families[0] || null
}

/** 角色英文值转中文文案 */
function roleLabel (role) {
  return ROLE_LABELS[role] || ''
}

/** 家庭角色文案：优先后端 role_label，缺失时按 role / owner_id 推导 */
function familyRoleLabel (family, me) {
  if (!family) return '成员'
  if (family.role_label) return family.role_label
  const label = roleLabel(family.role)
  if (label) return label
  if (me && family.owner_id != null && String(family.owner_id) === String(me.id)) return '创建者'
  return '成员'
}

/** 家庭成员数展示文案：缺字段或非数字时兜底 */
function memberCountText (family) {
  if (!family) return '成员数未知'
  const count = family.member_count
  if (count === null || count === undefined || count === '') return '成员数未知'
  const num = Number(count)
  if (!isFinite(num) || num < 0) return '成员数未知'
  return num + ' 位成员'
}

function listOf (res) {
  if (Array.isArray(res)) return res
  if (res && Array.isArray(res.list)) return res.list
  return []
}

module.exports = {
  familiesOf,
  currentFamily,
  roleLabel,
  familyRoleLabel,
  memberCountText,
  listOf
}
