/**
 * mock 基础数据（演示用，仅用于后端未就绪时预览）
 * 数据按当前日期动态生成最近 6 个月，保证「首页 / 流水 / 报表」都有内容。
 */

const { monthKey, shiftMonth, dateStr } = require('../utils/format')

function seeded (seed) {
  let s = seed
  return function () {
    s = (s * 1103515245 + 12345) % 2147483648
    return s / 2147483648
  }
}

function pick (rand, list) {
  return list[Math.floor(rand() * list.length) % list.length]
}

const CATEGORIES = [
  { id: 'c_meal', name: '餐饮', icon: '餐', color: '#FF8A3D', type: 'expense', min: 15, max: 180 },
  { id: 'c_traffic', name: '交通', icon: '行', color: '#0E7490', type: 'expense', min: 6, max: 120 },
  { id: 'c_shop', name: '购物', icon: '购', color: '#7A5AF8', type: 'expense', min: 30, max: 600 },
  { id: 'c_home', name: '居住', icon: '住', color: '#F79009', type: 'expense', min: 200, max: 2200 },
  { id: 'c_medical', name: '医疗', icon: '医', color: '#12B76A', type: 'expense', min: 30, max: 400 },
  { id: 'c_edu', name: '教育', icon: '学', color: '#2E90FA', type: 'expense', min: 150, max: 1200 },
  { id: 'c_fun', name: '娱乐', icon: '乐', color: '#EE46BC', type: 'expense', min: 30, max: 300 },
  { id: 'c_gift', name: '人情', icon: '礼', color: '#6172F3', type: 'expense', min: 100, max: 800 },
  { id: 'c_other', name: '其他', icon: '他', color: '#8A9099', type: 'expense', min: 10, max: 100 },
  { id: 'c_salary', name: '工资', icon: '薪', color: '#12B76A', type: 'income', min: 12000, max: 16000 },
  { id: 'c_bonus', name: '奖金', icon: '奖', color: '#0E7490', type: 'income', min: 800, max: 4000 },
  { id: 'c_invest', name: '理财', icon: '财', color: '#6172F3', type: 'income', min: 100, max: 900 },
  { id: 'c_redpack', name: '红包', icon: '红', color: '#F79009', type: 'income', min: 100, max: 600 },
  { id: 'c_income_other', name: '其他收入', icon: '收', color: '#8A9099', type: 'income', min: 100, max: 500 }
]

const NOTES = {
  c_meal: ['午饭', '家庭聚餐', '买菜', '外卖', '早餐', '水果零食'],
  c_traffic: ['地铁', '打车', '加油', '停车费', '高铁票'],
  c_shop: ['日用品', '超市采购', '衣服', '家居小物', '数码配件'],
  c_home: ['房租', '物业费', '水电燃气', '宽带续费'],
  c_medical: ['感冒药', '体检', '门诊', '口腔洁牙'],
  c_edu: ['绘本', '兴趣班', '学费', '文具'],
  c_fun: ['电影票', '游乐场', '周末出游', '会员续费'],
  c_gift: ['份子钱', '给爸妈', '生日礼物', '孝心红包'],
  c_other: ['杂项', '快递费', '其他支出'],
  c_salary: ['工资发放'],
  c_bonus: ['季度奖金', '项目奖金'],
  c_invest: ['基金赎回', '利息收入'],
  c_redpack: ['长辈红包', '亲友红包'],
  c_income_other: ['报销款', '二手转让']
}

const ACCOUNTS = [
  { id: 'a_wechat', name: '微信钱包', type: 'wallet', icon: '微', color: '#12B76A', balance: 2860.5 },
  { id: 'a_alipay', name: '支付宝', type: 'wallet', icon: '支', color: '#2E90FA', balance: 5120.0 },
  { id: 'a_bank', name: '招商银行储蓄卡', type: 'bank', icon: '招', color: '#F04438', balance: 42300.0 },
  { id: 'a_cash', name: '家庭现金', type: 'cash', icon: '现', color: '#F79009', balance: 800.0 }
]

const MEMBERS = [
  { id: 'm_dad', name: '陈小满', role: 'owner', role_label: '创建者', color: '#0E7490', initial: '陈' },
  { id: 'm_mom', name: '林小青', role: 'admin', role_label: '管理员', color: '#7A5AF8', initial: '林' },
  { id: 'm_girl', name: '陈一诺', role: 'member', role_label: '成员', color: '#F79009', initial: '诺' },
  { id: 'm_boy', name: '陈一禾', role: 'member', role_label: '成员', color: '#12B76A', initial: '禾' }
]

const BUDGET_ITEMS = [
  { category_id: 'c_meal', amount: 3000 },
  { category_id: 'c_traffic', amount: 800 },
  { category_id: 'c_shop', amount: 2000 },
  { category_id: 'c_home', amount: 4500 },
  { category_id: 'c_edu', amount: 1500 },
  { category_id: 'c_fun', amount: 600 }
]

function pad2 (n) {
  return n < 10 ? '0' + n : '' + n
}

function buildTransactions (familyId, members) {
  const rand = seeded(20261221)
  const list = []
  const now = new Date()
  const today = dateStr(now)
  const current = monthKey(now)
  let seq = 0

  for (let i = 5; i >= 0; i--) {
    const mk = shiftMonth(current, -i)
    const parts = mk.split('-')
    const year = Number(parts[0])
    const month = Number(parts[1])
    const daysInMonth = new Date(year, month, 0).getDate()
    const isCurrent = i === 0
    const maxDay = isCurrent ? now.getDate() : daysInMonth
    const count = isCurrent ? 18 : 14 + Math.floor(rand() * 8)

    // 每月固定一笔工资，便于报表有稳定收入
    if (!isCurrent || now.getDate() >= 10) {
      seq += 1
      list.push({
        id: 'tx_' + seq,
        family_id: familyId,
        type: 'income',
        amount: 14800 + Math.round(rand() * 1200),
        category_id: 'c_salary',
        account_id: 'a_bank',
        member_id: 'm_dad',
        date: year + '-' + (month < 10 ? '0' + month : month) + '-' + (isCurrent ? '10' : '10'),
        note: '工资发放',
        attachments: [],
        created_at: year + '-' + (month < 10 ? '0' + month : month) + '-10 09:20:00'
      })
    }

    for (let k = 0; k < count; k++) {
      const cat = pick(rand, CATEGORIES.filter(function (c) { return c.type === 'expense' }))
      const day = Math.max(1, Math.min(maxDay, Math.floor(rand() * maxDay) + 1))
      const amount = Math.round((cat.min + rand() * (cat.max - cat.min)) * 10) / 10
      const date = year + '-' + (month < 10 ? '0' + month : month) + '-' + (day < 10 ? '0' + day : day)
      const hour = 8 + ((k * 3 + day) % 13)
      const minute = (k * 17 + day * 7) % 60
      seq += 1
      list.push({
        id: 'tx_' + seq,
        family_id: familyId,
        type: 'expense',
        amount: amount,
        category_id: cat.id,
        account_id: pick(rand, ACCOUNTS).id,
        member_id: pick(rand, members).id,
        date: date,
        note: pick(rand, NOTES[cat.id] || ['']),
        attachments: [],
        created_at: date + ' ' + pad2(hour) + ':' + pad2(minute) + ':00'
      })
    }
  }

  // 额外补几笔本月收入，让收支两栏更真实
  if (today) {
    const mk = current
    seq += 1
    list.push({
      id: 'tx_' + seq,
      family_id: familyId,
      type: 'income',
      amount: 1280,
      category_id: 'c_redpack',
      account_id: 'a_wechat',
      member_id: 'm_mom',
      date: mk + '-05',
      note: '长辈红包',
      attachments: [],
      created_at: mk + '-05 12:30:00'
    })
  }

  list.sort(function (a, b) {
    if (a.date === b.date) {
      if (a.created_at === b.created_at) return a.id < b.id ? 1 : -1
      return a.created_at < b.created_at ? 1 : -1
    }
    return a.date < b.date ? 1 : -1
  })
  return list
}

function defaultAnnouncements (familyId) {
  const current = monthKey(new Date())
  return [
    {
      id: 'n_budget',
      family_id: familyId || 'fam_home',
      title: '本月家庭预算已同步',
      content: '<p>本月餐饮预算已使用 <strong>80%</strong>，请合理规划接下来的家庭开支。</p><p>如需调整预算，可在「预算」页面修改。</p>',
      created_at: current + '-20 10:00',
      read: false
    },
    {
      id: 'n_report',
      family_id: familyId || 'fam_home',
      title: '报表支持查看近 6 个月趋势',
      content: '报表页可以切换月份查看分类占比、成员支出对比与近 6 个月收支趋势。',
      created_at: current + '-12 09:30',
      read: true
    },
    {
      id: 'n_backup',
      family_id: familyId || 'fam_home',
      title: '记账小提示：补记上月账单',
      content: '在「记一笔」里选择日期即可补记上月流水；切到对应月份后，首页、流水和报表会同步更新。',
      created_at: current + '-05 08:00',
      read: true
    }
  ]
}

/** 投票演示时间：相对当前时间生成，保证进行中 / 已结束 / 已过期边界都能看到 */
function dateTimeOffset (dayOffset, hour, minute) {
  const d = new Date()
  d.setDate(d.getDate() + dayOffset)
  d.setHours(hour == null ? 20 : hour, minute == null ? 0 : minute, 0, 0)
  return dateStr(d) + ' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes())
}

function defaultVotes () {
  const votes = [
    {
      id: 'v_weekend',
      family_id: 'fam_home',
      title: '周末家庭聚餐去哪吃？',
      description: '这周六晚餐，大家投票决定～',
      option_a: '在家做火锅',
      option_b: '出去吃烤鱼',
      deadline: dateTimeOffset(3, 20, 0),
      status: 'active',
      creator_id: 'm_mom',
      creator_name: '林小青',
      created_at: dateTimeOffset(-1, 19, 30),
      ended_at: ''
    },
    {
      id: 'v_trip',
      family_id: 'fam_home',
      title: '下个月短途游目的地',
      description: '两天一夜，选一个全家都轻松的地方。',
      option_a: '周边古镇',
      option_b: '海边露营',
      deadline: dateTimeOffset(5, 21, 0),
      status: 'active',
      creator_id: 'm_dad',
      creator_name: '陈小满',
      created_at: dateTimeOffset(-2, 10, 0),
      ended_at: ''
    },
    {
      id: 'v_zero',
      family_id: 'fam_home',
      title: '客厅要不要换地毯？',
      description: '刚发起的投票，还没有人投票。',
      option_a: '换新的',
      option_b: '先不换',
      deadline: dateTimeOffset(7, 12, 0),
      status: 'active',
      creator_id: 'm_dad',
      creator_name: '陈小满',
      created_at: dateTimeOffset(-3, 8, 0),
      ended_at: ''
    },
    {
      id: 'v_ended',
      family_id: 'fam_home',
      title: '暑假亲子活动投票',
      description: '已经结束的投票，用于查看最终结果。',
      option_a: '博物馆',
      option_b: '动物园',
      deadline: dateTimeOffset(2, 20, 0),
      status: 'ended',
      creator_id: 'm_mom',
      creator_name: '林小青',
      created_at: dateTimeOffset(-8, 9, 0),
      ended_at: dateTimeOffset(-1, 18, 0)
    },
    {
      id: 'v_expired',
      family_id: 'fam_home',
      title: '上周日早餐吃什么',
      description: '截止时间已过，自动变为已过期。',
      option_a: '豆浆油条',
      option_b: '三明治',
      deadline: dateTimeOffset(-2, 9, 0),
      status: 'active',
      creator_id: 'm_dad',
      creator_name: '陈小满',
      created_at: dateTimeOffset(-5, 8, 30),
      ended_at: ''
    }
  ]
  const vote_records = [
    { id: 'vr_1', vote_id: 'v_weekend', family_id: 'fam_home', member_id: 'm_dad', option: 'a', created_at: dateTimeOffset(-1, 20, 0), updated_at: dateTimeOffset(-1, 20, 0) },
    { id: 'vr_2', vote_id: 'v_weekend', family_id: 'fam_home', member_id: 'm_mom', option: 'b', created_at: dateTimeOffset(-1, 20, 10), updated_at: dateTimeOffset(-1, 20, 10) },
    { id: 'vr_10', vote_id: 'v_weekend', family_id: 'fam_home', member_id: 'm_girl', option: 'a', created_at: dateTimeOffset(-1, 20, 15), updated_at: dateTimeOffset(-1, 20, 15) },
    { id: 'vr_11', vote_id: 'v_weekend', family_id: 'fam_home', member_id: 'm_boy', option: 'b', created_at: dateTimeOffset(-1, 20, 20), updated_at: dateTimeOffset(-1, 20, 20) },
    { id: 'vr_3', vote_id: 'v_trip', family_id: 'fam_home', member_id: 'm_dad', option: 'a', created_at: dateTimeOffset(-2, 11, 0), updated_at: dateTimeOffset(-2, 11, 0) },
    { id: 'vr_4', vote_id: 'v_trip', family_id: 'fam_home', member_id: 'm_girl', option: 'a', created_at: dateTimeOffset(-2, 12, 0), updated_at: dateTimeOffset(-2, 12, 0) },
    { id: 'vr_5', vote_id: 'v_ended', family_id: 'fam_home', member_id: 'm_dad', option: 'a', created_at: dateTimeOffset(-7, 10, 0), updated_at: dateTimeOffset(-7, 10, 0) },
    { id: 'vr_6', vote_id: 'v_ended', family_id: 'fam_home', member_id: 'm_mom', option: 'a', created_at: dateTimeOffset(-7, 10, 5), updated_at: dateTimeOffset(-7, 10, 5) },
    { id: 'vr_7', vote_id: 'v_ended', family_id: 'fam_home', member_id: 'm_girl', option: 'b', created_at: dateTimeOffset(-7, 10, 10), updated_at: dateTimeOffset(-7, 10, 10) },
    { id: 'vr_8', vote_id: 'v_expired', family_id: 'fam_home', member_id: 'm_dad', option: 'a', created_at: dateTimeOffset(-5, 9, 0), updated_at: dateTimeOffset(-5, 9, 0) },
    { id: 'vr_9', vote_id: 'v_expired', family_id: 'fam_home', member_id: 'm_mom', option: 'b', created_at: dateTimeOffset(-5, 9, 5), updated_at: dateTimeOffset(-5, 9, 5) }
  ]
  return { votes: votes, vote_records: vote_records }
}

function buildDb () {
  const now = new Date()
  const current = monthKey(now)
  const transactions = buildTransactions('fam_home', MEMBERS)
  const voteData = defaultVotes()
  return {
    version: 1,
    user: {
      id: 'u_1',
      nickname: '陈小满',
      phone: '138****6021',
      initial: '陈',
      color: '#0E7490'
    },
    current_family_id: 'fam_home',
    families: [
      { id: 'fam_home', name: '温馨小家', role: 'owner', role_label: '创建者', member_count: MEMBERS.length, created_at: '2024-03-08' },
      { id: 'fam_parents', name: '爸妈的家', role: 'member', role_label: '成员', member_count: 2, created_at: '2025-01-12' }
    ],
    members: {
      fam_home: MEMBERS,
      fam_parents: [
        { id: 'm_gp1', name: '陈建国', role: 'owner', role_label: '创建者', color: '#6172F3', initial: '建' },
        { id: 'm_gp2', name: '王秀兰', role: 'admin', role_label: '管理员', color: '#EE46BC', initial: '秀' }
      ]
    },
    accounts: ACCOUNTS.map(function (a) {
      return Object.assign({}, a, { family_id: 'fam_home' })
    }),
    categories: CATEGORIES.map(function (c) {
      return {
        id: c.id,
        name: c.name,
        icon: c.icon,
        color: c.color,
        type: c.type
      }
    }),
    transactions: transactions,
    announcements: defaultAnnouncements('fam_home'),
    votes: voteData.votes,
    vote_records: voteData.vote_records,
    budgets: {
      ['fam_home:' + current]: {
        total: 12000,
        items: BUDGET_ITEMS.slice()
      }
    }
  }
}

module.exports = { buildDb, BUDGET_ITEMS, defaultAnnouncements, defaultVotes }
