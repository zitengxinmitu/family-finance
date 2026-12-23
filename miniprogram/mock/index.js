/**
 * 本地 mock 数据层
 * 与真实接口保持同样的路径与返回结构，页面代码无需区分数据来源。
 * 数据保存在 Storage（ff_mock_db_v1），重启小程序后新增/删除的流水仍会保留。
 */

const { buildDb, defaultAnnouncements, defaultVotes } = require('./data')
const { monthKey, shiftMonth } = require('../utils/format')

const DB_KEY = 'ff_mock_db_v1'
let db = null

function save () {
  try {
    wx.setStorageSync(DB_KEY, db)
  } catch (e) {
    // Storage 写满时忽略，前端仍可用内存数据
  }
}

function getDb () {
  if (db) return db
  const cached = wx.getStorageSync(DB_KEY)
  if (cached && cached.version === 1 && cached.transactions) {
    if (!Array.isArray(cached.announcements)) {
      cached.announcements = defaultAnnouncements(cached.current_family_id)
    }
    if (cached.budgets) {
      const migrated = {}
      Object.keys(cached.budgets).forEach(function (key) {
        migrated[key.indexOf(':') >= 0 ? key : 'fam_home:' + key] = cached.budgets[key]
      })
      cached.budgets = migrated
    }
    if (!Array.isArray(cached.votes)) {
      const voteData = defaultVotes()
      cached.votes = voteData.votes
      cached.vote_records = voteData.vote_records
    } else if (!Array.isArray(cached.vote_records)) {
      cached.vote_records = []
    }
    db = cached
  } else {
    db = buildDb()
    save()
  }
  return db
}

function resetDb () {
  db = buildDb()
  save()
  return db
}

function currentFamily () {
  const data = getDb()
  return data.families.filter(function (f) { return f.id === data.current_family_id })[0] || data.families[0]
}

function familyTransactions () {
  const data = getDb()
  return data.transactions.filter(function (t) { return t.family_id === data.current_family_id })
}

function sum (list, type) {
  return list.reduce(function (acc, t) {
    return t.type === type ? acc + Number(t.amount) : acc
  }, 0)
}

function round2 (n) {
  return Math.round(n * 100) / 100
}

function categoryMap () {
  const map = {}
  getDb().categories.forEach(function (c) { map[c.id] = c })
  return map
}

function memberMap () {
  const data = getDb()
  const map = {}
  ;(data.members[data.current_family_id] || []).forEach(function (m) { map[m.id] = m })
  return map
}

function accountMap () {
  const map = {}
  getDb().accounts.forEach(function (a) { map[a.id] = a })
  return map
}

/** 给流水补充展示字段 */
function decorate (t) {
  const cat = categoryMap()[t.category_id] || {}
  const member = memberMap()[t.member_id] || {}
  const account = accountMap()[t.account_id] || {}
  const toAccount = accountMap()[t.to_account_id] || {}
  const isTransfer = t.type === 'transfer'
  const missingCategory = !isTransfer && !cat.id
  return Object.assign({}, t, {
    category_name: cat.name || (isTransfer ? '转账' : '未分类'),
    category_icon: cat.icon || (isTransfer ? '转' : '类'),
    category_color: cat.color || '#8A9099',
    category_missing: missingCategory,
    member_name: member.name || '未知成员',
    member_color: member.color || '#8A9099',
    member_initial: member.initial || '?',
    account_name: account.name || '',
    to_account_name: toAccount.name || ''
  })
}

function monthTransactions (month) {
  return familyTransactions().filter(function (t) {
    return String(t.date).slice(0, 7) === month
  })
}

function budgetOf (month) {
  const data = getDb()
  const key = data.current_family_id + ':' + month
  if (!data.budgets[key]) {
    // 未设置预算的月份 / 新家庭返回空预算，由页面展示「未设置」空态
    data.budgets[key] = { total: 0, items: [] }
    save()
  }
  return data.budgets[key]
}

/** 某月各分类实际支出 */
function usedByCategory (month) {
  const used = {}
  monthTransactions(month).forEach(function (t) {
    if (t.type !== 'expense') return
    used[t.category_id] = round2((used[t.category_id] || 0) + Number(t.amount))
  })
  return used
}

function buildBudgetPayload (month) {
  const budget = budgetOf(month)
  const used = usedByCategory(month)
  const cats = categoryMap()
  const totalUsed = round2(Object.keys(used).reduce(function (acc, id) { return acc + used[id] }, 0))
  const totalAmount = round2(Number(budget.total) || 0)
  const totalPercent = totalAmount ? Math.round((totalUsed / totalAmount) * 1000) / 10 : 0
  const items = (budget.items || []).map(function (item) {
    const cat = cats[item.category_id] || {}
    const realUsed = used[item.category_id] || 0
    const amount = round2(Number(item.amount) || 0)
    const percent = amount ? Math.round((realUsed / amount) * 1000) / 10 : 0
    return {
      category_id: item.category_id,
      category_name: cat.name || '未分类',
      category_icon: cat.icon || '类',
      category_missing: !cat.id,
      color: cat.color || '#8A9099',
      amount: amount,
      used: realUsed,
      percent: percent,
      status: amount > 0 && realUsed > amount ? 'over' : percent >= 80 ? 'warn' : 'normal'
    }
  })
  return {
    month: month,
    total: {
      amount: totalAmount,
      used: totalUsed,
      percent: totalPercent,
      remaining: totalAmount > 0 ? round2(totalAmount - totalUsed) : 0,
      status: totalAmount > 0 && totalUsed > totalAmount ? 'over' : totalPercent >= 80 ? 'warn' : 'normal'
    },
    items: items
  }
}

function buildMonthlyReport (month) {
  const list = monthTransactions(month)
  const income = round2(sum(list, 'income'))
  const expense = round2(sum(list, 'expense'))
  const cats = categoryMap()
  const catTotals = {}
  list.forEach(function (t) {
    if (t.type !== 'expense') return
    catTotals[t.category_id] = round2((catTotals[t.category_id] || 0) + Number(t.amount))
  })
  const byCategory = Object.keys(catTotals)
    .map(function (id) {
      const cat = cats[id] || {}
      return {
        category_id: id,
        name: cat.name || '未分类',
        icon: cat.icon || '类',
        category_missing: !cat.id,
        color: cat.color || '#8A9099',
        amount: catTotals[id],
        percent: expense ? Math.round((catTotals[id] / expense) * 1000) / 10 : 0
      }
    })
    .sort(function (a, b) { return b.amount - a.amount })

  const members = getDb().members[getDb().current_family_id] || []
  const memberTotals = {}
  list.forEach(function (t) {
    if (t.type !== 'expense') return
    memberTotals[t.member_id] = round2((memberTotals[t.member_id] || 0) + Number(t.amount))
  })
  const byMember = members
    .map(function (m) {
      const amount = memberTotals[m.id] || 0
      return {
        member_id: m.id,
        name: m.name,
        initial: m.initial,
        color: m.color,
        amount: amount,
        percent: expense ? Math.round((amount / expense) * 1000) / 10 : 0
      }
    })
    .sort(function (a, b) { return b.amount - a.amount })

  const trend = []
  for (let i = 5; i >= 0; i--) {
    const mk = shiftMonth(month, -i)
    const monthList = monthTransactions(mk)
    trend.push({
      month: mk,
      income: round2(sum(monthList, 'income')),
      expense: round2(sum(monthList, 'expense'))
    })
  }

  const prev = shiftMonth(month, -1)
  const prevList = monthTransactions(prev)
  const prevExpense = round2(sum(prevList, 'expense'))

  return {
    month: month,
    income: income,
    expense: expense,
    balance: round2(income - expense),
    count: list.length,
    prev_expense: prevExpense,
    expense_delta: prevExpense ? Math.round(((expense - prevExpense) / prevExpense) * 100) : 0,
    by_category: byCategory,
    by_member: byMember,
    trend: trend
  }
}

function buildBudgetVsActual (month) {
  const payload = buildBudgetPayload(month)
  const actual = payload.total.used
  const budget = payload.total.amount
  return {
    month: month,
    total: {
      budget: budget,
      actual: actual,
      diff: round2(budget - actual),
      percent: budget ? Math.round((actual / budget) * 100) : 0
    },
    items: payload.items
  }
}

function paginate (list, page, pageSize) {
  const start = (page - 1) * pageSize
  const slice = list.slice(start, start + pageSize)
  return {
    list: slice,
    page: page,
    page_size: pageSize,
    total: list.length,
    has_more: start + slice.length < list.length
  }
}

function nextId (prefix) {
  return prefix + '_' + Date.now().toString(36) + Math.floor(Math.random() * 1000)
}

function nowStamp () {
  const d = new Date()
  function p (n) { return n < 10 ? '0' + n : n }
  return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds())
}

function validatePayload (payload) {
  const amount = Number(payload.amount)
  if (!amount || amount <= 0) return '请输入有效金额'
  if (amount > 9999999) return '金额过大'
  if (!payload.account_id) return '请选择账户'
  if (payload.type === 'transfer') {
    if (!payload.to_account_id) return '请选择转入账户'
    if (payload.to_account_id === payload.account_id) return '转入转出账户不能相同'
  } else if (!payload.category_id) {
    return '请选择分类'
  }
  return ''
}

/* ---------- 家庭投票（A/B 对战） ---------- */

function currentMember () {
  const data = getDb()
  const list = data.members[data.current_family_id] || []
  const user = data.user || {}
  const matched = list.filter(function (m) {
    return m.name === user.nickname || m.id === user.id
  })[0]
  return matched || list[0] || { id: user.id || 'u_1', name: user.nickname || '我' }
}

function parseVoteTime (value) {
  if (value == null || value === '') return null
  const ts = new Date(String(value).trim().replace(' ', 'T')).getTime()
  if (!isNaN(ts)) return ts
  const m = String(value).match(/^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(?:[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/)
  if (!m) return null
  const parsed = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4] || 0), Number(m[5] || 0), Number(m[6] || 0)).getTime()
  return isNaN(parsed) ? null : parsed
}

function voteStatusOf (vote) {
  const raw = String(vote.status || 'active').toLowerCase()
  if (['ended', 'closed', 'finished', 'complete', 'completed'].indexOf(raw) >= 0) return 'ended'
  if (raw === 'expired') return 'expired'
  const deadlineTs = parseVoteTime(vote.deadline)
  if (deadlineTs != null && deadlineTs <= Date.now()) return 'expired'
  return 'active'
}

function voteRecordsOf (vote) {
  return (getDb().vote_records || []).filter(function (record) {
    return record.vote_id === vote.id && (!record.family_id || record.family_id === vote.family_id)
  })
}

function decorateVote (vote) {
  if (!vote) return null
  const records = voteRecordsOf(vote)
  const me = currentMember()
  const votesA = records.filter(function (r) { return r.option === 'a' }).length
  const votesB = records.filter(function (r) { return r.option === 'b' }).length
  const total = votesA + votesB
  const percentA = total ? Math.round((votesA / total) * 1000) / 10 : 0
  const percentB = total ? Math.round((votesB / total) * 1000) / 10 : 0
  const mine = records.filter(function (r) { return r.member_id === me.id })[0]
  const myVote = mine ? mine.option : ''
  const status = voteStatusOf(vote)
  const isCreator = vote.creator_id === me.id
  const deadline = vote.deadline || ''
  const optionA = vote.option_a != null ? vote.option_a : (vote.optionA || '')
  const optionB = vote.option_b != null ? vote.option_b : (vote.optionB || '')
  return Object.assign({}, vote, {
    option_a: optionA,
    option_b: optionB,
    deadline: deadline,
    ends_at: deadline,
    status: status,
    status_text: status === 'active' ? '进行中' : status === 'ended' ? '已结束' : '已过期',
    options: [
      { key: 'a', label: 'A', text: optionA, votes: votesA, count: votesA, percent: percentA },
      { key: 'b', label: 'B', text: optionB, votes: votesB, count: votesB, percent: percentB }
    ],
    votes_a: votesA,
    votes_b: votesB,
    counts: { a: votesA, b: votesB },
    total_votes: total,
    total: total,
    percent_a: percentA,
    percent_b: percentB,
    my_vote: myVote,
    my_choice: myVote,
    is_creator: isCreator,
    can_close: status === 'active' && isCreator,
    is_tie: total > 0 && votesA === votesB
  })
}

function voteOptionText (payload, key) {
  const upper = key.toUpperCase()
  const direct = payload['option_' + key] != null
    ? payload['option_' + key]
    : payload['option' + upper] != null
      ? payload['option' + upper]
      : payload[key]
  if (direct != null) return String(direct).trim()
  if (Array.isArray(payload.options)) {
    const item = payload.options[key === 'a' ? 0 : 1]
    if (item == null) return ''
    if (typeof item === 'string') return item.trim()
    const text = item.text != null ? item.text : item.label != null ? item.label : item.name != null ? item.name : ''
    return String(text).trim()
  }
  return ''
}

function normalizeVoteDeadline (value) {
  if (value == null || value === '') return ''
  const ts = parseVoteTime(value)
  if (ts == null) throw new Error('截止时间格式不正确')
  const d = new Date(ts)
  function p (n) { return n < 10 ? '0' + n : '' + n }
  return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes())
}

function normalize (payload) {
  const data = getDb()
  return {
    id: payload.id || nextId('tx'),
    family_id: data.current_family_id,
    type: payload.type || 'expense',
    amount: round2(Number(payload.amount)),
    category_id: payload.type === 'transfer' ? '' : payload.category_id,
    account_id: payload.account_id,
    to_account_id: payload.type === 'transfer' ? payload.to_account_id : '',
    member_id: payload.member_id || '',
    date: payload.date || monthKey(new Date()) + '-01',
    note: payload.note || '',
    attachments: payload.attachments || [],
    created_at: nowStamp()
  }
}

const routes = [
  {
    method: 'POST',
    pattern: /^\/auth\/login$/,
    handler: function () {
      return { token: 'mock-token-' + Date.now(), user: getDb().user }
    }
  },
  {
    method: 'GET',
    pattern: /^\/me$/,
    handler: function () {
      const data = getDb()
      return { user: data.user, family: currentFamily() }
    }
  },
  {
    method: 'GET',
    pattern: /^\/families$/,
    handler: function () {
      return { list: getDb().families, current_family_id: getDb().current_family_id }
    }
  },
  {
    method: 'POST',
    pattern: /^\/families\/([^/]+)\/switch$/,
    handler: function (m) {
      const data = getDb()
      const target = data.families.filter(function (f) { return f.id === m[1] })[0]
      if (!target) throw new Error('家庭不存在')
      data.current_family_id = target.id
      save()
      return { family: target }
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/members$/,
    handler: function (m) {
      return { list: getDb().members[m[1]] || [] }
    }
  },
  {
    method: 'GET',
    pattern: /^\/accounts$/,
    handler: function () {
      const data = getDb()
      return {
        list: (data.accounts || []).filter(function (a) {
          return !a.family_id || a.family_id === data.current_family_id
        })
      }
    }
  },
  {
    method: 'GET',
    pattern: /^\/categories$/,
    handler: function (m, query) {
      const list = getDb().categories.filter(function (c) {
        return !query.type || c.type === query.type
      })
      return { list: list }
    }
  },
  {
    method: 'GET',
    pattern: /^\/transactions$/,
    handler: function (m, query) {
      const month = query.month || monthKey(new Date())
      let list = monthTransactions(month)
      if (query.type && query.type !== 'all') {
        list = list.filter(function (t) { return t.type === query.type })
      }
      if (query.category_id) list = list.filter(function (t) { return t.category_id === query.category_id })
      if (query.account_id) list = list.filter(function (t) { return t.account_id === query.account_id })
      if (query.member_id) list = list.filter(function (t) { return t.member_id === query.member_id })
      if (query.keyword) {
        const kw = String(query.keyword).trim()
        list = list.filter(function (t) { return String(t.note || '').indexOf(kw) >= 0 })
      }
      list = list.slice().sort(function (a, b) {
        if (a.date === b.date) {
          const ta = a.occurred_at || a.created_at || ''
          const tb = b.occurred_at || b.created_at || ''
          if (ta === tb) return 0
          return ta < tb ? 1 : -1
        }
        return a.date < b.date ? 1 : -1
      })
      const page = Number(query.page || 1)
      const pageSize = Number(query.page_size || 30)
      if (query.limit || query.page_size === 'all') {
        const all = list.map(decorate)
        return { list: all, page: 1, page_size: all.length, total: all.length, has_more: false }
      }
      const paged = paginate(list, page, pageSize)
      paged.list = paged.list.map(decorate)
      return paged
    }
  },
  {
    method: 'GET',
    pattern: /^\/transactions\/([^/]+)$/,
    handler: function (m) {
      const found = getDb().transactions.filter(function (t) { return t.id === m[1] })[0]
      if (!found) throw new Error('流水不存在')
      return { transaction: decorate(found) }
    }
  },
  {
    method: 'POST',
    pattern: /^\/transactions$/,
    handler: function (m, query, body) {
      const error = validatePayload(body)
      if (error) throw new Error(error)
      const item = normalize(body)
      getDb().transactions.unshift(item)
      save()
      return { transaction: decorate(item) }
    }
  },
  {
    method: 'PUT',
    pattern: /^\/transactions\/([^/]+)$/,
    handler: function (m, query, body) {
      const data = getDb()
      const index = data.transactions.findIndex(function (t) { return t.id === m[1] })
      if (index < 0) throw new Error('流水不存在')
      const error = validatePayload(body)
      if (error) throw new Error(error)
      const item = normalize(Object.assign({}, data.transactions[index], body, { id: m[1] }))
      data.transactions[index] = item
      save()
      return { transaction: decorate(item) }
    }
  },
  {
    method: 'DELETE',
    pattern: /^\/transactions\/([^/]+)$/,
    handler: function (m) {
      const data = getDb()
      const index = data.transactions.findIndex(function (t) { return t.id === m[1] })
      if (index < 0) throw new Error('流水不存在')
      data.transactions.splice(index, 1)
      save()
      return { deleted: true }
    }
  },
  {
    method: 'GET',
    pattern: /^\/budgets$/,
    handler: function (m, query) {
      return buildBudgetPayload(query.month || monthKey(new Date()))
    }
  },
  {
    method: 'PUT',
    pattern: /^\/budgets$/,
    handler: function (m, query, body) {
      const month = body.month || monthKey(new Date())
      const data = getDb()
      const budget = budgetOf(month)
      if (body.total != null) budget.total = round2(Number(body.total))
      if (body.items) budget.items = body.items.map(function (i) {
        return { category_id: i.category_id, amount: round2(Number(i.amount)) }
      })
      data.budgets[data.current_family_id + ':' + month] = budget
      save()
      return buildBudgetPayload(month)
    }
  },
  {
    method: 'GET',
    pattern: /^\/reports\/monthly$/,
    handler: function (m, query) {
      return buildMonthlyReport(query.month || monthKey(new Date()))
    }
  },
  {
    method: 'GET',
    pattern: /^\/reports\/budget-vs-actual$/,
    handler: function (m, query) {
      return buildBudgetVsActual(query.month || monthKey(new Date()))
    }
  },
  {
    method: 'POST',
    pattern: /^\/uploads$/,
    handler: function () {
      return { url: 'https://mock.local/uploads/' + Date.now() + '.jpg' }
    }
  },
  {
    method: 'GET',
    pattern: /^\/announcements$/,
    handler: function () {
      const data = getDb()
      const list = (data.announcements || []).filter(function (item) {
        return !item.family_id || item.family_id === data.current_family_id
      })
      return { list: list }
    }
  },
  {
    method: 'GET',
    pattern: /^\/announcements\/([^/]+)$/,
    handler: function (m) {
      const found = (getDb().announcements || []).filter(function (item) { return item.id === m[1] })[0]
      if (!found) throw new Error('公告不存在')
      return { announcement: found }
    }
  },
  {
    method: 'POST',
    pattern: /^\/announcements\/([^/]+)\/read$/,
    handler: function (m) {
      const data = getDb()
      const found = (data.announcements || []).filter(function (item) { return item.id === m[1] })[0]
      if (!found) throw new Error('公告不存在')
      found.read = true
      save()
      return { announcement: found }
    }
  },
  {
    method: 'GET',
    pattern: /^\/votes$/,
    handler: function (m, query) {
      const data = getDb()
      let list = (data.votes || [])
        .filter(function (vote) { return vote.family_id === data.current_family_id })
        .map(decorateVote)
      const status = String(query.status || '').toLowerCase()
      if (status === 'active') {
        list = list.filter(function (vote) { return vote.status === 'active' })
      } else if (status === 'ended' || status === 'expired') {
        list = list.filter(function (vote) { return vote.status === status })
      } else if (status === 'closed' || status === 'finished' || status === 'done') {
        list = list.filter(function (vote) { return vote.status !== 'active' })
      }
      list.sort(function (a, b) {
        return (parseVoteTime(b.created_at) || 0) - (parseVoteTime(a.created_at) || 0)
      })
      const page = Math.max(1, Number(query.page) || 1)
      const pageSize = Math.max(1, Number(query.page_size) || 20)
      const start = (page - 1) * pageSize
      const slice = list.slice(start, start + pageSize)
      return {
        list: slice,
        page: page,
        page_size: pageSize,
        total: list.length,
        has_more: start + slice.length < list.length
      }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes$/,
    handler: function (m, body) {
      const data = getDb()
      const title = String(body.title || '').trim()
      if (!title) throw new Error('请填写投票标题')
      if (title.length > 50) throw new Error('标题最多 50 个字')
      const optionA = voteOptionText(body, 'a')
      const optionB = voteOptionText(body, 'b')
      if (!optionA) throw new Error('请填写选项 A')
      if (!optionB) throw new Error('请填写选项 B')
      if (optionA.length > 30) throw new Error('选项 A 最多 30 个字')
      if (optionB.length > 30) throw new Error('选项 B 最多 30 个字')
      if (optionA === optionB) throw new Error('选项 A 和选项 B 不能相同')
      const rawDeadline = body.deadline != null
        ? body.deadline
        : body.ends_at != null
          ? body.ends_at
          : body.end_at
      const deadline = normalizeVoteDeadline(rawDeadline)
      if (deadline && parseVoteTime(deadline) <= Date.now()) {
        throw new Error('截止时间需晚于当前时间')
      }
      const me = currentMember()
      const vote = {
        id: nextId('vote'),
        family_id: data.current_family_id,
        title: title,
        description: String(body.description != null ? body.description : (body.desc || '')).trim(),
        option_a: optionA,
        option_b: optionB,
        deadline: deadline,
        status: 'active',
        creator_id: me.id,
        creator_name: me.name,
        created_at: nowStamp(),
        ended_at: ''
      }
      data.votes.unshift(vote)
      save()
      return { vote: decorateVote(vote) }
    }
  },
  {
    method: 'GET',
    pattern: /^\/votes\/([^/]+)$/,
    handler: function (m) {
      const data = getDb()
      const found = (data.votes || []).filter(function (vote) {
        return vote.id === m[1] && vote.family_id === data.current_family_id
      })[0]
      if (!found) throw new Error('投票不存在')
      return { vote: decorateVote(found) }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes\/([^/]+)\/vote$/,
    handler: function (m, body) {
      const data = getDb()
      const vote = (data.votes || []).filter(function (v) {
        return v.id === m[1] && v.family_id === data.current_family_id
      })[0]
      if (!vote) throw new Error('投票不存在')
      const status = voteStatusOf(vote)
      if (status === 'ended') throw new Error('投票已结束')
      if (status === 'expired') throw new Error('投票已过期')
      const rawOption = body.option != null
        ? body.option
        : body.choice != null
          ? body.choice
          : body.option_key != null
            ? body.option_key
            : body.side != null
              ? body.side
              : body.option_id
      let option = String(rawOption || '').toLowerCase()
      if (option === 'a' || option === 'option_a' || option === '1') option = 'a'
      else if (option === 'b' || option === 'option_b' || option === '2') option = 'b'
      else throw new Error('请选择投票选项')
      const me = currentMember()
      if (!Array.isArray(data.vote_records)) data.vote_records = []
      const existing = data.vote_records.filter(function (record) {
        return record.vote_id === vote.id && record.member_id === me.id
      })[0]
      const now = nowStamp()
      let changed = false
      if (existing) {
        if (existing.option !== option) {
          existing.option = option
          existing.updated_at = now
          changed = true
        }
      } else {
        data.vote_records.push({
          id: nextId('vr'),
          vote_id: vote.id,
          family_id: vote.family_id,
          member_id: me.id,
          option: option,
          created_at: now,
          updated_at: now
        })
        changed = true
      }
      if (changed) save()
      return { vote: decorateVote(vote), changed: changed }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes\/([^/]+)\/(?:close|finish|end)$/,
    handler: function (m) {
      const data = getDb()
      const vote = (data.votes || []).filter(function (v) {
        return v.id === m[1] && v.family_id === data.current_family_id
      })[0]
      if (!vote) throw new Error('投票不存在')
      const status = voteStatusOf(vote)
      if (status === 'ended') throw new Error('投票已结束')
      if (status === 'expired') throw new Error('投票已过期')
      const me = currentMember()
      if (vote.creator_id !== me.id) throw new Error('只有发起人可以结束投票')
      vote.status = 'ended'
      vote.ended_at = nowStamp()
      save()
      return { vote: decorateVote(vote) }
    }
  }
]

function request (options) {
  const method = (options.method || 'GET').toUpperCase()
  const path = options.url
  const query = options.data || {}
  const delay = options.delay == null ? 260 : options.delay
  return new Promise(function (resolve, reject) {
    setTimeout(function () {
      const route = routes.filter(function (r) {
        return r.method === method && r.pattern.test(path)
      })[0]
      if (!route) {
        reject({ code: 404, message: '接口不存在: ' + method + ' ' + path })
        return
      }
      try {
        const matched = path.match(route.pattern)
        const result = route.handler(matched, query, query)
        resolve(result)
      } catch (e) {
        reject({ code: 422, message: e.message || '请求失败' })
      }
    }, delay)
  })
}

module.exports = {
  request,
  reset: resetDb,
  db: getDb
}
