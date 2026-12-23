/**
 * 本地 mock 数据层
 * 与真实接口保持同样的路径与返回结构，页面代码无需区分数据来源。
 * 数据保存在 Storage（ff_mock_db_v1），重启小程序后新增/删除的流水仍会保留。
 */

const { buildDb, defaultAnnouncements } = require('./data')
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
