/**
 * 家庭投票（A/B 对战）视图模型归一化
 * 兼容后端可能返回的不同字段别名，页面只消费归一化后的数据。
 */

const { percentText } = require('./format')

function pad2 (n) {
  return n < 10 ? '0' + n : '' + n
}

function parseTime (value) {
  if (value == null || value === '') return null
  if (value instanceof Date) {
    const t = value.getTime()
    return isNaN(t) ? null : t
  }
  if (typeof value === 'number') return isFinite(value) ? value : null
  const str = String(value).trim()
  if (!str) return null
  let ts = new Date(str.replace(' ', 'T')).getTime()
  if (isNaN(ts)) {
    // 兜底处理 YYYY-MM-DD HH:mm 在部分环境下的解析差异
    const m = str.match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/)
    if (m) {
      ts = new Date(
        Number(m[1]), Number(m[2]) - 1, Number(m[3]),
        Number(m[4] || 0), Number(m[5] || 0), Number(m[6] || 0)
      ).getTime()
    }
  }
  return isNaN(ts) ? null : ts
}

function formatDateTime (value) {
  const ts = parseTime(value)
  if (ts == null) return ''
  const d = new Date(ts)
  return (d.getMonth() + 1) + '月' + d.getDate() + '日 ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes())
}

function formatDeadline (value) {
  const ts = parseTime(value)
  if (ts == null) return '不设截止'
  return formatDateTime(value) + ' 截止'
}

function normalizedStatus (raw) {
  const value = String((raw && raw.status) || '').toLowerCase()
  if (['ended', 'closed', 'finished', 'complete', 'completed'].indexOf(value) >= 0) return 'ended'
  if (value === 'expired') return 'expired'
  const deadlineTs = parseTime(raw && (raw.deadline || raw.ends_at || raw.end_at || raw.expire_at))
  if (deadlineTs != null && deadlineTs <= Date.now()) return 'expired'
  return 'active'
}

function optionText (raw, key) {
  const upper = key.toUpperCase()
  const direct = raw['option_' + key] != null
    ? raw['option_' + key]
    : raw['option' + upper] != null
      ? raw['option' + upper]
      : raw[key + '_text'] != null
        ? raw[key + '_text']
        : raw[key] != null && typeof raw[key] === 'string'
          ? raw[key]
          : ''
  if (direct) return String(direct)
  const options = raw.options
  if (Array.isArray(options)) {
    const matched = options.filter(function (item) {
      if (!item) return false
      const k = String(item.key || item.side || item.value || item.id || '').toLowerCase()
      return k === key || k === 'option_' + key || k === upper
    })[0]
    const fallback = matched || options[key === 'a' ? 0 : 1]
    if (fallback) {
      const text = fallback.text != null
        ? fallback.text
        : fallback.label != null
          ? fallback.label
          : fallback.name != null
            ? fallback.name
            : fallback.title != null
              ? fallback.title
              : fallback.content
      if (text != null) return String(text)
    }
  }
  return key === 'a' ? '选项 A' : '选项 B'
}

function optionCount (raw, key) {
  const upper = key.toUpperCase()
  const candidates = [
    raw['votes_' + key],
    raw['count_' + key],
    raw[key + '_votes'],
    raw.counts && raw.counts[key],
    raw.votes && raw.votes[key],
    raw.option_counts && raw.option_counts[key]
  ]
  for (let i = 0; i < candidates.length; i++) {
    if (candidates[i] != null && !isNaN(Number(candidates[i]))) return Math.max(0, Number(candidates[i]))
  }
  const options = raw.options
  if (Array.isArray(options)) {
    const matched = options.filter(function (item) {
      if (!item) return false
      const k = String(item.key || item.side || item.value || item.id || '').toLowerCase()
      return k === key || k === 'option_' + key || k === upper
    })[0]
    const fallback = matched || options[key === 'a' ? 0 : 1]
    if (fallback) {
      const count = fallback.votes != null ? fallback.votes : fallback.count
      if (count != null && !isNaN(Number(count))) return Math.max(0, Number(count))
    }
  }
  return 0
}

function normalizeMyVote (raw) {
  const direct = raw.my_vote != null
    ? raw.my_vote
    : raw.my_choice != null
      ? raw.my_choice
      : raw.my_option != null
        ? raw.my_option
        : raw.voted_option != null
          ? raw.voted_option
          : raw.vote != null
            ? raw.vote
            : ''
  const value = String(direct || '').toLowerCase()
  if (value === 'a' || value === 'option_a' || value === '1') return 'a'
  if (value === 'b' || value === 'option_b' || value === '2') return 'b'
  const options = raw.options
  if (Array.isArray(options)) {
    const picked = options.filter(function (item) {
      return item && (item.voted || item.selected || item.checked)
    })[0]
    if (picked) {
      const k = String(picked.key || picked.side || picked.id || '').toLowerCase()
      if (k === 'a' || k === 'option_a') return 'a'
      if (k === 'b' || k === 'option_b') return 'b'
    }
  }
  return ''
}

function normalizeVote (raw, options) {
  const source = raw || {}
  const opts = options || {}
  const statusKey = normalizedStatus(source)
  const votesA = optionCount(source, 'a')
  const votesB = optionCount(source, 'b')
  const counted = votesA + votesB
  const providedTotal = source.total_votes != null
    ? Number(source.total_votes)
    : source.total != null
      ? Number(source.total)
      : NaN
  const total = counted > 0
    ? counted
    : (isFinite(providedTotal) ? Math.max(0, providedTotal) : 0)
  const percentA = total > 0 ? (votesA / total) * 100 : 0
  const percentB = total > 0 ? (votesB / total) * 100 : 0
  const myVote = normalizeMyVote(source)
  const isCreator = !!(source.is_creator || source.is_owner || source.can_close)
  const canClose = statusKey === 'active' && isCreator
  const leader = total > 0 ? (votesA > votesB ? 'a' : votesB > votesA ? 'b' : 'tie') : ''
  const statusText = statusKey === 'active' ? '进行中' : statusKey === 'ended' ? '已结束' : '已过期'
  const deadline = source.deadline || source.ends_at || source.end_at || source.expire_at || ''

  return {
    id: source.id || source.vote_id || '',
    title: String(source.title || source.name || '未命名投票'),
    description: String(source.description || source.desc || ''),
    optionA: {
      key: 'a',
      label: 'A',
      text: optionText(source, 'a'),
      votes: votesA,
      percent: Math.round(percentA * 10) / 10,
      percentText: percentText(votesA, total),
      barWidth: total > 0 ? Math.round(percentA) : 0
    },
    optionB: {
      key: 'b',
      label: 'B',
      text: optionText(source, 'b'),
      votes: votesB,
      percent: Math.round(percentB * 10) / 10,
      percentText: percentText(votesB, total),
      barWidth: total > 0 ? Math.round(percentB) : 0
    },
    totalVotes: total,
    myVote: myVote,
    statusKey: statusKey,
    statusText: statusText,
    canVote: statusKey === 'active' && !opts.readonly,
    canClose: canClose,
    isCreator: isCreator,
    isTie: total > 0 && votesA === votesB,
    leader: leader,
    deadline: deadline,
    deadlineText: formatDeadline(deadline),
    createdText: formatDateTime(source.created_at || source.createdAt),
    creatorName: String(source.creator_name || source.created_by_name || source.creator || '家庭成员'),
    raw: source
  }
}

module.exports = {
  normalizeVote,
  normalizedStatus,
  parseTime,
  formatDateTime,
  formatDeadline
}
