/**
 * 家庭投票（A/B 对战）展示工具
 * 口径：
 * - ends_at 已过时按 closed 处理（与后端保持一致）
 * - 百分比统一复用 format.percentText（1 位小数或 <1%）
 * - A 用主色 #0E7490，B 用主色最浅阶（取自 tint.js）
 */

const { percent, percentText } = require('./format')
const { TINT_COLORS } = require('./tint')

const COLOR_A = TINT_COLORS[4]
const COLOR_B = TINT_COLORS[7]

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

function decorateSide (key, option, total, color, myChoice, detail) {
  const opt = option || {}
  const rawLabel = String(opt.label == null ? '' : opt.label).trim()
  const label = rawLabel
    ? (detail ? rawLabel : truncate(rawLabel, 24))
    : ('选项 ' + key.toUpperCase())
  const count = Math.max(0, Number(opt.count) || 0)
  return {
    key: key,
    label: label,
    count: count,
    percentText: percentText(count, total),
    barWidth: total > 0 ? Math.min(100, percent(count, total)) : 0,
    color: color,
    active: myChoice === key
  }
}

/**
 * 把接口单条投票转成页面展示数据
 * @param {object} raw 接口 vote 对象
 * @param {boolean} detail 是否详情（含 voters / can_close）
 */
function decorateVote (raw, detail) {
  const vote = raw || {}
  const optA = vote.option_a || {}
  const optB = vote.option_b || {}
  const countA = Math.max(0, Number(optA.count) || 0)
  const countB = Math.max(0, Number(optB.count) || 0)
  const total = countA + countB
  const status = effectiveStatus(vote)
  const open = status === 'open'
  const myChoice = vote.my_choice === 'a' || vote.my_choice === 'b' ? vote.my_choice : null
  const optionA = decorateSide('a', optA, total, COLOR_A, myChoice, detail)
  const optionB = decorateSide('b', optB, total, COLOR_B, myChoice, detail)
  optionA.borderColor = optionA.active ? optionA.color : '#FFFFFF'
  optionB.borderColor = optionB.active ? optionB.color : '#FFFFFF'
  const creator = vote.created_by || {}
  const rawQuestion = String(vote.question == null ? '' : vote.question).trim()
  const question = detail ? rawQuestion : truncate(rawQuestion, 48)
  const createdAt = formatDateTime(vote.created_at)
  const endsAt = formatDateTime(vote.ends_at)

  let deadlineText = '不设截止'
  if (!open) deadlineText = '已结束'
  else if (endsAt) deadlineText = '截止 ' + endsAt.slice(5)

  const chosen = myChoice === 'a' ? optionA : myChoice === 'b' ? optionB : null
  const myChoiceText = chosen
    ? '我选了 ' + chosen.key.toUpperCase() + ' · ' + chosen.label
    : '未投票'

  const result = {
    id: vote.id || '',
    question: question || '未命名投票',
    description: String(vote.description == null ? '' : vote.description).trim(),
    optionA: optionA,
    optionB: optionB,
    total: total,
    myChoice: myChoice,
    myChoiceText: myChoiceText,
    status: status,
    statusText: open ? '进行中' : '已结束',
    open: open,
    creatorId: creator.id || '',
    creatorName: creator.name || '未知成员',
    endsAt: endsAt,
    deadlineText: deadlineText,
    createdAt: createdAt,
    createdText: createdAt || '—'
  }

  if (detail) {
    const voters = vote.voters || {}
    function mapVoters (list) {
      const arr = Array.isArray(list) ? list : []
      return arr.map(function (item) {
        const v = item || {}
        return {
          member_id: v.member_id || '',
          name: v.name || '未知成员'
        }
      })
    }
    result.votersA = mapVoters(voters.a)
    result.votersB = mapVoters(voters.b)
    result.canClose = open && !!vote.can_close
  }

  return result
}

module.exports = {
  COLOR_A,
  COLOR_B,
  parseTime,
  isExpired,
  effectiveStatus,
  truncate,
  formatDateTime,
  decorateVote
}
