/**
 * 本地 mock 数据层
 * 与真实接口保持同样的路径与返回结构，页面代码无需区分数据来源。
 * 数据保存在 Storage（ff_mock_db_v1），重启小程序后新增/删除的流水仍会保留。
 */

const { buildDb, defaultAnnouncements, defaultVotes } = require('./data')
const { monthKey, shiftMonth, dateStr } = require('../utils/format')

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
    if (!Array.isArray(cached.votes)) {
      cached.votes = defaultVotes('fam_home', (cached.members || {}).fam_home || [])
    }
    if (cached.budgets) {
      const migrated = {}
      Object.keys(cached.budgets).forEach(function (key) {
        migrated[key.indexOf(':') >= 0 ? key : 'fam_home:' + key] = cached.budgets[key]
      })
      cached.budgets = migrated
    }
    if (cached.user && !cached.user.name) {
      cached.user.name = cached.user.nickname || ''
      cached.user.avatar = null
    }
    ;(cached.families || []).forEach(function (f) {
      if (!f.updated_at) f.updated_at = f.created_at || ''
    })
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

const ROLE_LABELS = {
  owner: '创建者',
  admin: '管理员',
  bookkeeper: '记账员',
  member: '成员'
}

/** 与后端 /me.families、/families 保持一致的家庭结构 */
function familiesPayload () {
  const data = getDb()
  const currentId = data.current_family_id
  const me = currentMember()
  const list = (data.families || []).map(function (f) {
    const isCurrent = f.id === currentId
    const role = isCurrent && me && me.role ? me.role : f.role
    const members = (data.members || {})[f.id] || []
    const count = f.member_count != null ? Number(f.member_count) : members.length
    return {
      id: f.id,
      name: f.name,
      owner_id: f.owner_id != null ? f.owner_id : (role === 'owner' ? me.id : ''),
      created_at: f.created_at || '',
      updated_at: f.updated_at || f.created_at || '',
      role: role,
      role_label: ROLE_LABELS[role] || f.role_label || '成员',
      member_count: count
    }
  })
  // 当前家庭置前，页面取 families[0] 也一致，保持原有切换家庭效果
  const index = list.findIndex(function (f) { return f.id === currentId })
  if (index > 0) list.unshift(list.splice(index, 1)[0])
  return list
}

function presentMember (m) {
  return {
    user_id: m.user_id != null ? m.user_id : m.id,
    name: m.name,
    avatar: m.avatar || null,
    phone: m.phone || null,
    role: m.role === 'owner' ? 'admin' : m.role,
    joined_at: m.joined_at || '',
    is_owner: m.role === 'owner' || m.is_owner === true
  }
}

function presentAccount (a, familyId) {
  const balanceCents = a.current_balance_cents != null
    ? Number(a.current_balance_cents)
    : Math.round(Number(a.balance || 0) * 100)
  return {
    id: a.id,
    family_id: a.family_id || familyId,
    name: a.name,
    type: a.type,
    initial_balance_cents: a.initial_balance_cents != null ? Number(a.initial_balance_cents) : balanceCents,
    current_balance_cents: balanceCents,
    archived: !!a.archived,
    sort: Number(a.sort) || 0,
    created_at: a.created_at || '',
    updated_at: a.updated_at || ''
  }
}

function presentCategory (c, familyId) {
  return {
    id: c.id,
    family_id: c.family_id || familyId,
    parent_id: c.parent_id != null ? c.parent_id : null,
    type: c.type,
    name: c.name,
    icon: c.icon || null,
    sort: Number(c.sort) || 0,
    archived: !!c.archived,
    created_at: c.created_at || '',
    updated_at: c.updated_at || ''
  }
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

function monthTransactions (month, familyId) {
  const data = getDb()
  const fid = familyId || data.current_family_id
  return (data.transactions || []).filter(function (t) {
    return (t.family_id || data.current_family_id) === fid &&
      String(t.date).slice(0, 7) === month
  })
}

/** 真实接口流水结构：amount_cents / occurred_at / category_name / account_name / member_name */
function presentTransaction (t) {
  const d = decorate(t)
  const occurred = t.occurred_at || (function () {
    const day = t.date || dateStr(new Date())
    const time = String(t.created_at || '').split(' ')[1] || '12:00:00'
    return day + 'T' + time + '+08:00'
  })()
  const attachments = (Array.isArray(t.attachments) ? t.attachments : []).map(function (item) {
    if (typeof item === 'string') {
      return { file_id: null, url: item, mime: '', size: 0, original_name: '' }
    }
    const a = item || {}
    return {
      file_id: a.file_id != null ? a.file_id : (a.id != null ? a.id : null),
      url: a.url || '',
      mime: a.mime || '',
      size: Number(a.size) || 0,
      original_name: a.original_name || ''
    }
  })
  return {
    id: t.id,
    family_id: t.family_id || getDb().current_family_id,
    type: t.type,
    amount_cents: Math.round(Number(t.amount || 0) * 100),
    account_id: t.account_id,
    account_name: d.account_name || null,
    to_account_id: t.to_account_id || null,
    to_account_name: d.to_account_name || null,
    category_id: t.category_id || null,
    category_name: t.type === 'transfer' ? null : (d.category_name || null),
    member_id: t.member_id || null,
    member_name: d.member_name || null,
    occurred_at: occurred,
    note: t.note || '',
    related_transaction_id: null,
    created_by: null,
    updated_by: null,
    attachments: attachments,
    created_at: t.created_at || occurred,
    updated_at: t.updated_at || t.created_at || occurred
  }
}

function normalizeOccurred (value, fallbackDate) {
  if (!value) {
    const day = fallbackDate || dateStr(new Date())
    return day + 'T12:00:00+08:00'
  }
  const text = String(value)
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text + 'T12:00:00+08:00'
  if (text.indexOf('T') >= 0) return /[+-]\d{2}:?\d{2}$/.test(text) || /Z$/.test(text) ? text : text + '+08:00'
  return text.replace(' ', 'T') + '+08:00'
}

function attachmentList (ids) {
  if (!Array.isArray(ids)) return []
  return ids.filter(function (id) { return id != null && id !== '' }).map(function (id) {
    return {
      file_id: id,
      url: 'https://mock.local/uploads/' + id + '.jpg',
      mime: 'image/jpeg',
      size: 0,
      original_name: 'upload.jpg'
    }
  })
}

function validateMockTransaction (item) {
  if (!item.amount || Number(item.amount) <= 0) return '请输入金额'
  if (!item.account_id) return '请选择账户'
  if (item.type === 'transfer') {
    if (!item.to_account_id) return '请选择转入账户'
    if (String(item.to_account_id) === String(item.account_id)) return '转入转出账户不能相同'
  } else if (!item.category_id) {
    return '请选择分类'
  }
  return ''
}

function listFamilyTransactions (familyId, query) {
  const data = getDb()
  const fid = familyId || data.current_family_id
  const period = query.period || query.month || monthKey(new Date())
  let list = (data.transactions || []).filter(function (t) {
    return (t.family_id || data.current_family_id) === fid
  })
  if (period) list = list.filter(function (t) { return String(t.date).slice(0, 7) === period })
  if (query.type && query.type !== 'all') {
    list = list.filter(function (t) { return t.type === query.type })
  }
  if (query.category_id) list = list.filter(function (t) { return String(t.category_id) === String(query.category_id) })
  if (query.account_id) {
    list = list.filter(function (t) {
      return String(t.account_id) === String(query.account_id) || String(t.to_account_id) === String(query.account_id)
    })
  }
  if (query.member_id) list = list.filter(function (t) { return String(t.member_id) === String(query.member_id) })
  if (query.keyword) {
    const kw = String(query.keyword).trim()
    list = list.filter(function (t) { return String(t.note || '').indexOf(kw) >= 0 })
  }
  list = list.slice().sort(function (a, b) {
    const ta = normalizeOccurred(a.occurred_at, a.date)
    const tb = normalizeOccurred(b.occurred_at, b.date)
    if (ta === tb) return String(a.id) < String(b.id) ? 1 : -1
    return ta < tb ? 1 : -1
  })
  const page = Math.max(1, Number(query.page) || 1)
  const pageSize = Math.max(1, Math.min(100, Number(query.per_page || query.page_size) || 20))
  const start = (page - 1) * pageSize
  const items = list.slice(start, start + pageSize).map(presentTransaction)
  return {
    items: items,
    total: list.length,
    current_page: page,
    per_page: pageSize,
    last_page: Math.max(1, Math.ceil(list.length / pageSize))
  }
}

function budgetOf (familyId, period) {
  const data = getDb()
  const fid = familyId || data.current_family_id
  const key = fid + ':' + period
  if (!data.budgets[key]) {
    // 未设置预算的月份 / 新家庭返回空预算，由页面展示「未设置」空态
    data.budgets[key] = { total: 0, items: [] }
    save()
  }
  return data.budgets[key]
}

/** 某月各分类实际支出（元） */
function usedByCategory (period, familyId) {
  const data = getDb()
  const fid = familyId || data.current_family_id
  const used = {}
  ;(data.transactions || []).forEach(function (t) {
    if (t.type !== 'expense') return
    if ((t.family_id || data.current_family_id) !== fid) return
    if (String(t.date).slice(0, 7) !== period) return
    used[t.category_id] = round2((used[t.category_id] || 0) + Number(t.amount))
  })
  return used
}

function presentBudgetItem (familyId, period, base, stamp) {
  const amount = Number(base.amount_cents) || 0
  const used = Number(base.used_cents) || 0
  return {
    id: base.scope === 'total' ? 'b_total_' + period : 'b_' + base.category_id + '_' + period,
    family_id: familyId,
    period: period,
    scope: base.scope,
    category_id: base.scope === 'total' ? 0 : base.category_id,
    category_name: base.category_name,
    amount_cents: amount,
    used_cents: used,
    remaining_cents: amount - used,
    usage: amount > 0 ? Math.round((used / amount) * 10000) / 10000 : null,
    exceeded: used > amount,
    created_at: stamp,
    updated_at: stamp
  }
}

function buildBudgetPayload (familyId, period) {
  const fid = familyId || getDb().current_family_id
  const prd = period || monthKey(new Date())
  const budget = budgetOf(fid, prd)
  const used = usedByCategory(prd, fid)
  const cats = categoryMap()
  const totalUsed = round2(Object.keys(used).reduce(function (acc, id) { return acc + used[id] }, 0))
  const totalAmount = round2(Number(budget.total) || 0)
  const stamp = nowStamp()
  const items = []
  if (totalAmount > 0) {
    items.push(presentBudgetItem(fid, prd, {
      scope: 'total',
      category_id: 0,
      category_name: '总预算',
      amount_cents: Math.round(totalAmount * 100),
      used_cents: Math.round(totalUsed * 100)
    }, stamp))
  }
  ;(budget.items || []).forEach(function (item) {
    const cat = cats[item.category_id] || {}
    const amount = round2(Number(item.amount) || 0)
    if (amount <= 0) return
    const catUsed = used[item.category_id] || 0
    items.push(presentBudgetItem(fid, prd, {
      scope: 'category',
      category_id: item.category_id,
      category_name: cat.name || '未分类',
      amount_cents: Math.round(amount * 100),
      used_cents: Math.round(catUsed * 100)
    }, stamp))
  })
  return { period: prd, items: items }
}

function buildMonthlyReport (familyId, period) {
  const data = getDb()
  const fid = familyId || data.current_family_id
  const prd = period || monthKey(new Date())
  const list = monthTransactions(prd, fid)
  const cats = categoryMap()
  let incomeCents = 0
  let expenseCents = 0
  let count = 0
  const catTotals = {}
  list.forEach(function (t) {
    if (t.type !== 'income' && t.type !== 'expense') return
    count += 1
    const cents = Math.round(Number(t.amount || 0) * 100)
    if (t.type === 'income') {
      incomeCents += cents
    } else {
      expenseCents += cents
    }
    const key = t.type + '_' + (t.category_id || 0)
    if (!catTotals[key]) {
      const cat = cats[t.category_id] || {}
      catTotals[key] = {
        category_id: t.category_id || null,
        name: cat.name || '未分类',
        type: t.type,
        amount_cents: 0
      }
    }
    catTotals[key].amount_cents += cents
  })
  const byCategory = Object.keys(catTotals)
    .map(function (key) { return catTotals[key] })
    .sort(function (a, b) { return b.amount_cents - a.amount_cents })

  const members = (data.members || {})[fid] || []
  const memberTotals = {}
  members.forEach(function (m) {
    memberTotals[m.id] = {
      member_id: m.id,
      name: m.name,
      income_cents: 0,
      expense_cents: 0
    }
  })
  list.forEach(function (t) {
    if (t.type !== 'income' && t.type !== 'expense') return
    const key = t.member_id || ''
    if (!memberTotals[key]) {
      const m = (memberMap()[key]) || {}
      memberTotals[key] = {
        member_id: key || null,
        name: m.name || '未知成员',
        income_cents: 0,
        expense_cents: 0
      }
    }
    const cents = Math.round(Number(t.amount || 0) * 100)
    if (t.type === 'income') memberTotals[key].income_cents += cents
    else memberTotals[key].expense_cents += cents
  })
  const byMember = Object.keys(memberTotals)
    .map(function (key) { return memberTotals[key] })
    .sort(function (a, b) { return b.expense_cents - a.expense_cents })

  const trend = []
  for (let i = 5; i >= 0; i--) {
    const mk = shiftMonth(prd, -i)
    const monthList = monthTransactions(mk, fid)
    let mIncome = 0
    let mExpense = 0
    monthList.forEach(function (t) {
      const cents = Math.round(Number(t.amount || 0) * 100)
      if (t.type === 'income') mIncome += cents
      if (t.type === 'expense') mExpense += cents
    })
    trend.push({
      period: mk,
      income_cents: mIncome,
      expense_cents: mExpense
    })
  }

  const accountTotals = {}
  const allAccounts = accountMap()
  list.forEach(function (t) {
    if (t.type !== 'income' && t.type !== 'expense') return
    const key = t.account_id || ''
    const acc = allAccounts[key] || {}
    if (!accountTotals[key]) {
      accountTotals[key] = {
        account_id: key || null,
        name: acc.name || '未指定账户',
        income_cents: 0,
        expense_cents: 0
      }
    }
    const cents = Math.round(Number(t.amount || 0) * 100)
    if (t.type === 'income') accountTotals[key].income_cents += cents
    else accountTotals[key].expense_cents += cents
  })
  const byAccount = Object.keys(accountTotals)
    .map(function (key) { return accountTotals[key] })
    .sort(function (a, b) { return b.expense_cents - a.expense_cents })

  return {
    period: prd,
    start_at: prd + '-01T00:00:00+08:00',
    end_at: prd + '-28T23:59:59+08:00',
    income_cents: incomeCents,
    expense_cents: expenseCents,
    balance_cents: incomeCents - expenseCents,
    count: count,
    by_category: byCategory,
    by_member: byMember,
    by_account: byAccount,
    trend: trend
  }
}

function buildBudgetVsActual (familyId, period) {
  const payload = buildBudgetPayload(familyId, period)
  return {
    period: payload.period,
    items: payload.items.map(function (item) {
      return Object.assign({}, item, { actual_cents: item.used_cents })
    })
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

function currentMember () {
  const data = getDb()
  const members = data.members[data.current_family_id] || []
  const nickname = data.user && data.user.nickname
  const hit = members.filter(function (m) { return m.name === nickname })[0]
  if (hit) return hit
  if (members.length) return members[0]
  return { id: 'u_1', name: nickname || '我', role: 'member' }
}

function voteIsExpired (vote) {
  if (!vote || !vote.ends_at) return false
  const ts = new Date(String(vote.ends_at).replace(' ', 'T')).getTime()
  return !isNaN(ts) && ts <= Date.now()
}

/** 已结束或已过 ends_at 统一按 closed 处理 */
function voteStatus (vote) {
  if (!vote) return 'closed'
  if (vote.status === 'closed') return 'closed'
  return voteIsExpired(vote) ? 'closed' : 'open'
}

function canCreateVote () {
  const role = currentMember().role
  return role === 'owner' || role === 'admin'
}

function voteOptions (vote) {
  return (vote && Array.isArray(vote.options) ? vote.options : []).map(function (opt) {
    const item = opt || {}
    return {
      id: item.id,
      label: String(item.label == null ? '' : item.label)
    }
  })
}

function voteCounts (vote) {
  const counts = {}
  voteOptions(vote).forEach(function (opt) {
    counts[String(opt.id)] = 0
  })
  const ballots = (vote && vote.ballots) || {}
  Object.keys(ballots).forEach(function (memberId) {
    const optionId = ballots[memberId]
    const key = String(optionId)
    if (Object.prototype.hasOwnProperty.call(counts, key)) counts[key] += 1
  })
  return counts
}

function voteBase (vote) {
  const me = currentMember()
  const counts = voteCounts(vote)
  const ballots = vote.ballots || {}
  const options = voteOptions(vote).map(function (opt) {
    return {
      id: opt.id,
      label: opt.label,
      count: counts[String(opt.id)] || 0
    }
  })
  const total = options.reduce(function (acc, opt) { return acc + opt.count }, 0)
  const myBallot = ballots[me.id]
  const myOptionId = myBallot != null && options.some(function (opt) {
    return String(opt.id) === String(myBallot)
  }) ? myBallot : null
  return {
    id: vote.id,
    question: vote.question,
    description: vote.description || '',
    options: options,
    total: total,
    my_option_id: myOptionId,
    status: voteStatus(vote),
    can_create: canCreateVote(),
    created_by: vote.created_by || { id: '', name: '' },
    ends_at: vote.ends_at || null,
    created_at: vote.created_at || ''
  }
}

function voteDetail (vote) {
  const me = currentMember()
  const members = memberMap()
  const ballots = vote.ballots || {}
  const base = voteBase(vote)
  const options = base.options.map(function (opt) {
    const voters = []
    Object.keys(ballots).forEach(function (memberId) {
      if (String(ballots[memberId]) !== String(opt.id)) return
      const member = members[memberId] || {}
      voters.push({ member_id: memberId, name: member.name || '未知成员' })
    })
    return Object.assign({}, opt, { voters: voters })
  })
  const creatorId = vote.created_by && vote.created_by.id
  const canCloseByRole = me.role === 'owner' || me.role === 'admin'
  return Object.assign(base, {
    options: options,
    can_close: base.status === 'open' && (creatorId === me.id || canCloseByRole)
  })
}

function findVote (id) {
  const data = getDb()
  return (data.votes || []).filter(function (v) {
    return v.id === id && (v.family_id || data.current_family_id) === data.current_family_id
  })[0]
}

const routes = [
  {
    method: 'POST',
    pattern: /^\/auth\/login$/,
    handler: function () {
      const data = getDb()
      return {
        token: 'mock-token-' + Date.now(),
        token_type: 'Bearer',
        user: {
          id: data.user.id,
          name: data.user.name || data.user.nickname,
          avatar: data.user.avatar || null,
          phone: data.user.phone || null
        },
        families: familiesPayload(),
        current_family_id: data.current_family_id
      }
    }
  },
  {
    method: 'GET',
    pattern: /^\/me$/,
    handler: function () {
      const data = getDb()
      return {
        id: data.user.id,
        name: data.user.name || data.user.nickname,
        avatar: data.user.avatar || null,
        phone: data.user.phone || null,
        current_family_id: data.current_family_id,
        families: familiesPayload()
      }
    }
  },
  {
    method: 'GET',
    pattern: /^\/families$/,
    handler: function () {
      return familiesPayload()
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
      const presented = familiesPayload().filter(function (f) { return f.id === target.id })[0] || target
      return { family: presented, current_family_id: target.id }
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/members$/,
    handler: function (m) {
      return (getDb().members[m[1]] || []).map(presentMember)
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/accounts$/,
    handler: function (m) {
      const data = getDb()
      return (data.accounts || [])
        .filter(function (a) { return !a.family_id || a.family_id === m[1] })
        .map(function (a) { return presentAccount(a, m[1]) })
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/categories$/,
    handler: function (m, query) {
      return getDb().categories
        .filter(function (c) {
          return (!c.family_id || c.family_id === m[1]) && (!query.type || c.type === query.type)
        })
        .map(function (c) { return presentCategory(c, m[1]) })
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/transactions$/,
    handler: function (m, query) {
      return listFamilyTransactions(m[1], query)
    }
  },
  {
    method: 'POST',
    pattern: /^\/families\/([^/]+)\/transactions$/,
    handler: function (m, query, body) {
      const data = getDb()
      const familyId = m[1] || data.current_family_id
      const cents = Math.round(Number(body.amount_cents != null
        ? body.amount_cents
        : Number(body.amount || 0) * 100))
      const type = body.type || 'expense'
      const date = body.occurred_at ? String(body.occurred_at).slice(0, 10) : dateStr(new Date())
      const item = {
        id: nextId('tx'),
        family_id: familyId,
        type: type,
        amount: round2(cents / 100),
        category_id: type === 'transfer' ? '' : (body.category_id != null ? body.category_id : ''),
        account_id: body.account_id != null ? body.account_id : '',
        to_account_id: type === 'transfer' ? (body.to_account_id != null ? body.to_account_id : '') : '',
        member_id: body.member_id != null ? body.member_id : '',
        date: date,
        occurred_at: normalizeOccurred(body.occurred_at, date),
        note: body.note || '',
        attachments: attachmentList(body.attachment_ids),
        created_at: nowStamp(),
        updated_at: nowStamp()
      }
      const error = validateMockTransaction(item)
      if (error) throw new Error(error)
      data.transactions.unshift(item)
      save()
      return presentTransaction(item)
    }
  },
  {
    method: 'GET',
    pattern: /^\/families\/([^/]+)\/transactions\/([^/]+)$/,
    handler: function (m) {
      const found = getDb().transactions.filter(function (t) { return String(t.id) === String(m[2]) })[0]
      if (!found) throw new Error('流水不存在')
      return presentTransaction(found)
    }
  },
  {
    method: 'PUT',
    pattern: /^\/families\/([^/]+)\/transactions\/([^/]+)$/,
    handler: function (m, query, body) {
      const data = getDb()
      const index = data.transactions.findIndex(function (t) { return String(t.id) === String(m[2]) })
      if (index < 0) throw new Error('流水不存在')
      const existing = data.transactions[index]
      const updated = Object.assign({}, existing)
      if (body.type != null) updated.type = body.type
      if (body.amount_cents != null) {
        updated.amount = round2(Number(body.amount_cents) / 100)
      }
      if (body.account_id != null) updated.account_id = body.account_id
      if (body.member_id !== undefined) updated.member_id = body.member_id || ''
      if (body.note !== undefined) updated.note = body.note || ''
      if (updated.type === 'transfer') {
        if (body.to_account_id !== undefined) updated.to_account_id = body.to_account_id
        updated.category_id = ''
      } else {
        if (body.category_id !== undefined) updated.category_id = body.category_id
      }
      if (body.occurred_at) {
        updated.date = String(body.occurred_at).slice(0, 10)
        updated.occurred_at = normalizeOccurred(body.occurred_at, updated.date)
      }
      if (Array.isArray(body.attachment_ids)) {
        updated.attachments = attachmentList(body.attachment_ids)
      }
      updated.updated_at = nowStamp()
      const error = validateMockTransaction(updated)
      if (error) throw new Error(error)
      data.transactions[index] = updated
      save()
      return presentTransaction(updated)
    }
  },
  {
    method: 'DELETE',
    pattern: /^\/families\/([^/]+)\/transactions\/([^/]+)$/,
    handler: function (m) {
      const data = getDb()
      const index = data.transactions.findIndex(function (t) { return String(t.id) === String(m[2]) })
      if (index < 0) throw new Error('流水不存在')
      data.transactions.splice(index, 1)
      save()
      return { deleted: true }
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
      return buildBudgetPayload(query.family_id, query.period || query.month)
    }
  },
  {
    method: 'PUT',
    pattern: /^\/budgets$/,
    handler: function (m, query, body) {
      const data = getDb()
      const familyId = body.family_id || data.current_family_id
      const period = body.period || body.month || monthKey(new Date())
      const rawItems = Array.isArray(body.items) ? body.items : null
      if (!rawItems || !rawItems.length) throw new Error('请提供预算项')
      const me = currentMember()
      if (!(me.role === 'owner' || me.role === 'admin')) {
        throw new Error('仅家庭管理员可修改预算')
      }
      let total = 0
      const items = []
      rawItems.forEach(function (it) {
        const scope = it.scope || (it.category_id ? 'category' : 'total')
        const cents = Math.round(Number(it.amount_cents != null ? it.amount_cents : Number(it.amount || 0) * 100))
        if (!isFinite(cents) || cents < 0) throw new Error('预算金额不能为负数')
        if (scope === 'total') {
          total = round2(cents / 100)
          return
        }
        if (scope === 'category') {
          if (it.category_id == null) throw new Error('分类预算必须指定 category_id')
          items.push({ category_id: it.category_id, amount: round2(cents / 100) })
        }
      })
      data.budgets[familyId + ':' + period] = { total: total, items: items }
      save()
      return buildBudgetPayload(familyId, period)
    }
  },
  {
    method: 'GET',
    pattern: /^\/reports\/monthly$/,
    handler: function (m, query) {
      return buildMonthlyReport(query.family_id, query.period || query.month)
    }
  },
  {
    method: 'GET',
    pattern: /^\/reports\/budget-vs-actual$/,
    handler: function (m, query) {
      return buildBudgetVsActual(query.family_id, query.period || query.month)
    }
  },
  {
    method: 'POST',
    pattern: /^\/uploads$/,
    handler: function (m, query, body) {
      if (!body || !body.family_id) throw new Error('缺少 family_id')
      const fileId = 'f_' + Date.now().toString(36) + Math.floor(Math.random() * 1000)
      return {
        file_id: fileId,
        url: 'https://mock.local/uploads/' + fileId + '.jpg',
        mime: 'image/jpeg',
        size: 0,
        original_name: 'upload.jpg'
      }
    }
  },
  {
    method: 'GET',
    pattern: /^\/announcements$/,
    handler: function (m, query) {
      const data = getDb()
      const familyId = query.family_id || data.current_family_id
      const list = (data.announcements || [])
        .filter(function (item) { return !item.family_id || item.family_id === familyId })
        .filter(function (item) { return !item.status || item.status === 'published' })
        .map(function (item) {
          return Object.assign({}, item, {
            is_read: !!(item.is_read || item.read),
            published_at: item.published_at || item.created_at || ''
          })
        })
      return list
    }
  },
  {
    method: 'GET',
    pattern: /^\/announcements\/([^/]+)$/,
    handler: function (m) {
      const found = (getDb().announcements || []).filter(function (item) { return item.id === m[1] })[0]
      if (!found) throw new Error('公告不存在')
      return Object.assign({}, found, {
        is_read: !!(found.is_read || found.read),
        published_at: found.published_at || found.created_at || ''
      })
    }
  },
  {
    method: 'POST',
    pattern: /^\/announcements\/([^/]+)\/read$/,
    handler: function (m) {
      const data = getDb()
      const found = (data.announcements || []).filter(function (item) { return item.id === m[1] })[0]
      if (!found) throw new Error('公告不存在')
      found.is_read = true
      found.read = true
      save()
      return Object.assign({}, found, { is_read: true })
    }
  },
  {
    method: 'GET',
    pattern: /^\/votes$/,
    handler: function (m, query) {
      const data = getDb()
      const status = query.status
      let list = (data.votes || []).filter(function (v) {
        return (v.family_id || data.current_family_id) === data.current_family_id
      })
      if (status === 'open' || status === 'closed') {
        list = list.filter(function (v) { return voteStatus(v) === status })
      }
      list = list.slice().sort(function (a, b) {
        const sa = voteStatus(a) === 'open' ? 0 : 1
        const sb = voteStatus(b) === 'open' ? 0 : 1
        if (sa !== sb) return sa - sb
        const ca = a.created_at || ''
        const cb = b.created_at || ''
        if (ca === cb) return 0
        return ca < cb ? 1 : -1
      })
      const page = Math.max(1, Number(query.page) || 1)
      const pageSize = Math.max(1, Number(query.page_size) || 20)
      const paged = paginate(list, page, pageSize)
      return {
        list: paged.list.map(voteBase),
        pagination: { page: page, page_size: pageSize, total: list.length }
      }
    }
  },
  {
    method: 'GET',
    pattern: /^\/votes\/([^/]+)$/,
    handler: function (m) {
      const found = findVote(m[1])
      if (!found) throw new Error('投票不存在')
      return { vote: voteDetail(found) }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes$/,
    handler: function (m, query, body) {
      if (!canCreateVote()) throw new Error('仅家庭管理员可发起投票')
      const data = getDb()
      const question = String(body.question == null ? '' : body.question).trim()
      const description = String(body.description == null ? '' : body.description).trim()
      const rawOptions = body.options
      if (!Array.isArray(rawOptions)) throw new Error('请至少填写 2 个选项')
      if (rawOptions.length < 2) throw new Error('请至少填写 2 个选项')
      if (rawOptions.length > 10) throw new Error('最多添加 10 个选项')
      const labels = rawOptions.map(function (item) {
        return String(item == null ? '' : item).trim()
      })
      if (!question) throw new Error('请填写投票问题')
      if (question.length > 30) throw new Error('问题不能超过 30 个字')
      const seen = {}
      for (let i = 0; i < labels.length; i++) {
        const letter = String.fromCharCode(65 + i)
        const label = labels[i]
        if (!label) throw new Error('请填写选项 ' + letter)
        if (label.length > 15) throw new Error('选项 ' + letter + ' 不能超过 15 个字')
        const key = label.toLowerCase()
        if (seen[key]) throw new Error('选项不能相同')
        seen[key] = true
      }
      let endsAt = null
      if (body.ends_at) {
        const ts = new Date(String(body.ends_at).replace(' ', 'T')).getTime()
        if (isNaN(ts)) throw new Error('截止时间格式有误')
        endsAt = String(body.ends_at)
      }
      const me = currentMember()
      const vote = {
        id: nextId('v'),
        family_id: data.current_family_id,
        question: question,
        description: description,
        options: labels.map(function (label, index) {
          return { id: 'o' + (index + 1), label: label }
        }),
        ballots: {},
        created_by: { id: me.id, name: me.name },
        ends_at: endsAt,
        created_at: nowStamp(),
        status: 'open'
      }
      if (!Array.isArray(data.votes)) data.votes = []
      data.votes.unshift(vote)
      save()
      return { vote: voteDetail(vote) }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes\/([^/]+)\/ballot$/,
    handler: function (m, query, body) {
      const found = findVote(m[1])
      if (!found) throw new Error('投票不存在')
      if (voteStatus(found) !== 'open') throw new Error('投票已结束')
      const optionId = body.option_id
      const matched = voteOptions(found).filter(function (opt) {
        return optionId != null && String(opt.id) === String(optionId)
      })[0]
      if (!matched) throw new Error('请选择投票选项')
      const me = currentMember()
      if (!found.ballots) found.ballots = {}
      // 一人一票：改票直接覆盖，票数不翻倍
      found.ballots[me.id] = matched.id
      save()
      return { vote: voteDetail(found) }
    }
  },
  {
    method: 'POST',
    pattern: /^\/votes\/([^/]+)\/close$/,
    handler: function (m) {
      const found = findVote(m[1])
      if (!found) throw new Error('投票不存在')
      if (voteStatus(found) !== 'open') throw new Error('投票已结束')
      const me = currentMember()
      const creatorId = found.created_by && found.created_by.id
      const canClose = creatorId === me.id || me.role === 'owner' || me.role === 'admin'
      if (!canClose) throw new Error('只有发起人或管理员可以结束投票')
      found.status = 'closed'
      save()
      return { vote: voteDetail(found) }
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
