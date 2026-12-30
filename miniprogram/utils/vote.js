/**
 * 家庭投票展示工具（2–10 个自定义选项）
 * 口径：
 * - ends_at 已过时按 closed 处理（与后端保持一致）
 * - 百分比统一复用 format.percentText（1 位小数或 <1%）
 * - 2 个选项沿用对战条配色：A 主色 #0E7490，B 主色浅阶 #1F9AB7
 * - 3 个及以上选项使用主色深浅阶区分进度条
 */

const { percent, percentText } = require('./format')
const { TINT_COLORS } = require('./tint')

const COLOR_A = TINT_COLORS[4]
const COLOR_B = TINT_COLORS[7]
const LIST_COLORS = [TINT_COLORS[4], TINT_COLORS[5], TINT_COLORS[6], TINT_COLORS[7]]

function pad2 (n) {
  return n < 10 ? '0' + n : '' + n
}

function parseTime (value) {
  if (!value) return 0
  const raw = String(value).trim()
  if (!raw) return 0
  const ts = new Date(raw.replace(' ', 'T')).getTime()
  if (!isNaN(ts)) return ts
  const fallback = new Date(raw).getTime()
  return isNaN(fallback) ? 0 : fallback
}

function formatDateTime (value) {
  const ts = parseTime(value)
  if (!ts) return ''
  const d = new Date(ts)
  return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()) +
    ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes())
}

function isExpired (endsAt) {
  const ts = parseTime(endsAt)
  return ts > 0 && ts <= Date.now()
}

function effectiveStatus (vote) {
  if (!vote) return 'closed'
  if (vote.status === 'closed') return 'closed'
  return isExpired(vote.ends_at) ? 'closed' : 'open'
}

function truncate (text, max) {
  const str = String(text == null ? '' : text)
  const limit = Number(max) || 0
  if (!limit || str.length <= limit) return str
  return str.slice(0, limit) + '…'
}

function badgeOf (index) {
  const i = Number(index) || 0
  if (i < 26) return String.fromCharCode(65 + i)
  return String(i + 1)
}

function optionColor (index, optionCount) {
  const i = Number(index) || 0
  const count = Number(optionCount) || 0
  if (count === 2) return i === 0 ? COLOR_A : COLOR_B
  return LIST_COLORS[i % LIST_COLORS.length]
}

function mapVoters (list) {
  const arr = Array.isArray(list) ? list : []
  return arr.map(function (item) {
    const v = item || {}
    return {
      member_id: v.member_id != null ? v.member_id : (v.id != null ? v.id : ''),
      name: v.name || '未知成员'
    }
  })
}

function decorateOption (raw, index, total, optionCount, myOptionId, detail) {
  const opt = raw || {}
  const badge = badgeOf(index)
  const rawLabel = String(opt.label == null ? '' : opt.label).trim()
  const label = rawLabel
    ? (detail ? rawLabel : truncate(rawLabel, 24))
    : ('选项 ' + badge)
  const count = Math.max(0, Number(opt.count) || 0)
  const id = opt.id != null ? opt.id : ''
  const active = myOptionId != null && myOptionId !== '' && id !== '' && String(id) === String(myOptionId)
  const color = optionColor(index, optionCount)
  const item = {
    id: id,
    label: label,
    count: count,
    percentText: percentText(count, total),
    barWidth: total > 0 ? Math.min(100, percent(count, total)) : 0,
    color: color,
    badge: badge,
    active: active,
    borderColor: active ? color : '#FFFFFF'
  }
  if (detail) item.voters = mapVoters(opt.voters)
  return item
}

/**
 * 把接口单条投票转成页面展示数据
 * @param {object} raw 接口 vote 对象
 * @param {boolean} detail 是否详情（含 voters / can_close）
 */
function decorateVote (raw, detail) {
  const vote = raw || {}
  const rawOptions = Array.isArray(vote.options) ? vote.options : []
  const optionCount = rawOptions.length
  let total = 0
  rawOptions.forEach(function (opt) {
    total += Math.max(0, Number(opt && opt.count) || 0)
  })
  if (!optionCount && vote.total != null) total = Math.max(0, Number(vote.total) || 0)
  const myOptionId = vote.my_option_id == null || vote.my_option_id === '' ? null : vote.my_option_id
  const status = effectiveStatus(vote)
  const open = status === 'open'
  const options = rawOptions.map(function (opt, index) {
    return decorateOption(opt, index, total, optionCount, myOptionId, detail)
  })
  const activeOption = options.filter(function (opt) { return opt.active })[0] || null
  const creator = vote.created_by || {}
  const rawQuestion = String(vote.question == null ? '' : vote.question).trim()
  const question = detail ? rawQuestion : truncate(rawQuestion, 48)
  const createdAt = formatDateTime(vote.created_at)
  const endsAt = formatDateTime(vote.ends_at)

  let deadlineText = '不设截止'
  if (!open) deadlineText = '已结束'
  else if (endsAt) deadlineText = '截止 ' + endsAt.slice(5)

  const myChoiceText = activeOption
    ? '我选了 ' + activeOption.badge + ' · ' + activeOption.label
    : '未投票'

  const result = {
    id: vote.id != null ? vote.id : '',
    question: question || '未命名投票',
    description: String(vote.description == null ? '' : vote.description).trim(),
    options: options,
    optionCount: optionCount,
    isVersus: optionCount === 2,
    isList: optionCount !== 2,
    total: total,
    myOptionId: myOptionId,
    myChoiceText: myChoiceText,
    status: status,
    statusText: open ? '进行中' : '已结束',
    open: open,
    canCreate: vote.can_create === true,
    creatorId: creator.id != null ? creator.id : '',
    creatorName: creator.name || '未知成员',
    endsAt: endsAt,
    deadlineText: deadlineText,
    createdAt: createdAt,
    createdText: createdAt || '—'
  }

  if (detail) {
    result.canClose = open && vote.can_close === true
  }

  return result
}

/** 从列表接口响应中解析 can_create；无法判断时返回 null */
function resolveCanCreate (res) {
  if (res && typeof res.can_create === 'boolean') return res.can_create
  const list = res && Array.isArray(res.list) ? res.list : []
  if (list.length) return list[0] && list[0].can_create === true
  return null
}

/** 从 /me 返回中解析当前家庭角色是否可发起投票 */
function canCreateFromMe (me) {
  if (!me) return false
  const currentFamily = require('./family').currentFamily
  const family = me.family || currentFamily(me)
  if (!family) return false
  return family.role === 'owner' || family.role === 'admin'
}

module.exports = {
  COLOR_A,
  COLOR_B,
  parseTime,
  isExpired,
  effectiveStatus,
  truncate,
  formatDateTime,
  badgeOf,
  optionColor,
  decorateVote,
  resolveCanCreate,
  canCreateFromMe
}
