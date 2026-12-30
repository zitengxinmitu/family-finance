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

function stamp (d) {
  function p (n) { return n < 10 ? '0' + n : '' + n }
  return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' +
    p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds())
}

function offsetHours (now, hours) {
  return new Date(now.getTime() + hours * 3600 * 1000)
}

/**
 * 演示投票数据：覆盖 2/3/4 个选项、0 票、平票、100%、已结束、过期自动结束等场景
 * 仅给默认家庭「温馨小家」生成，其他家庭返回空列表
 */
function defaultVotes (familyId, members) {
  if ((familyId || 'fam_home') !== 'fam_home') return []
  const list = members && members.length ? members : MEMBERS
  const hasSeedMembers = list.some(function (m) { return m.id === 'm_dad' })
  if (!hasSeedMembers) return []

  const now = new Date()
  function byId (id) {
    const hit = list.filter(function (m) { return m.id === id })[0]
    return { id: id, name: hit ? hit.name : id }
  }
  function opts (labels) {
    return labels.map(function (label, index) {
      return { id: 'o' + (index + 1), label: label }
    })
  }
  return [
    {
      id: 'v_1',
      family_id: 'fam_home',
      question: '周末家庭聚餐吃什么？',
      description: '本周六晚上，想听听大家的意见。',
      options: opts(['火锅', '日料']),
      ballots: { m_dad: 'o1', m_mom: 'o1', m_girl: 'o2' },
      created_by: byId('m_dad'),
      ends_at: stamp(offsetHours(now, 72)),
      created_at: stamp(offsetHours(now, -24)),
      status: 'open'
    },
    {
      id: 'v_2',
      family_id: 'fam_home',
      question: '春节旅行更想去哪里？',
      description: '',
      options: opts(['云南', '海南']),
      ballots: { m_mom: 'o1', m_girl: 'o2', m_boy: 'o2' },
      created_by: byId('m_mom'),
      ends_at: stamp(offsetHours(now, 168)),
      created_at: stamp(offsetHours(now, -48)),
      status: 'open'
    },
    {
      id: 'v_3',
      family_id: 'fam_home',
      question: '客厅要不要换投影仪？',
      description: '预算 4000 元左右。',
      options: opts(['换投影仪', '先不换', '再等等']),
      ballots: { m_girl: 'o1', m_boy: 'o2', m_mom: 'o3' },
      created_by: byId('m_dad'),
      ends_at: null,
      created_at: stamp(offsetHours(now, -72)),
      status: 'open'
    },
    {
      id: 'v_4',
      family_id: 'fam_home',
      question: '下个月家庭预算怎么分配？',
      description: '',
      options: opts(['多留餐饮', '多留教育', '多留娱乐', '多留储蓄']),
      ballots: {},
      created_by: byId('m_dad'),
      ends_at: stamp(offsetHours(now, 120)),
      created_at: stamp(offsetHours(now, -4)),
      status: 'open'
    },
    {
      id: 'v_5',
      family_id: 'fam_home',
      question: '要不要买扫地机器人？',
      description: '家里的旧吸尘器已经用了五年。',
      options: opts(['买', '不买']),
      ballots: { m_dad: 'o1', m_mom: 'o1', m_girl: 'o1', m_boy: 'o2' },
      created_by: byId('m_mom'),
      ends_at: stamp(offsetHours(now, 48)),
      created_at: stamp(offsetHours(now, -240)),
      status: 'closed'
    },
    {
      id: 'v_6',
      family_id: 'fam_home',
      question: '晚饭后要不要一起散步？',
      description: '',
      options: opts(['一起散步', '各自休息']),
      ballots: { m_dad: 'o1', m_mom: 'o1', m_girl: 'o1', m_boy: 'o1' },
      created_by: byId('m_dad'),
      ends_at: stamp(offsetHours(now, -24)),
      created_at: stamp(offsetHours(now, -192)),
      status: 'open'
    },
    {
      id: 'v_7',
      family_id: 'fam_home',
      question: '阳台要不要种花？',
      description: '',
      options: opts(['种花', '种菜']),
      ballots: { m_dad: 'o1', m_mom: 'o2', m_girl: 'o1', m_boy: 'o2' },
      created_by: byId('m_mom'),
      ends_at: stamp(offsetHours(now, -120)),
      created_at: stamp(offsetHours(now, -360)),
      status: 'closed'
    }
  ]
}

function buildDb () {
  const now = new Date()
  const current = monthKey(now)
  const transactions = buildTransactions('fam_home', MEMBERS)
  function pastDay (days) {
    const d = new Date(now.getFullYear(), now.getMonth(), now.getDate() - days)
    return dateStr(d)
  }
  const day1 = pastDay(1)
  const day3 = pastDay(3)
  const day4 = pastDay(4)
  return {
    version: 1,
    user: {
      id: 'u_1',
      name: '陈小满',
      nickname: '陈小满',
      avatar: null,
      phone: '138****6021',
      initial: '陈',
      color: '#0E7490'
    },
    current_family_id: 'fam_home',
    families: [
      { id: 'fam_home', name: '温馨小家', owner_id: 'm_dad', role: 'owner', role_label: '创建者', member_count: MEMBERS.length, created_at: '2024-03-08', updated_at: '2024-03-08' },
      { id: 'fam_parents', name: '爸妈的家', owner_id: 'm_gp1', role: 'member', role_label: '成员', member_count: 2, created_at: '2025-01-12', updated_at: '2025-01-12' }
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
    votes: defaultVotes('fam_home', MEMBERS),
    announcements: defaultAnnouncements('fam_home'),
    budgets: {
      ['fam_home:' + current]: {
        total: 12000,
        items: BUDGET_ITEMS.slice()
      }
    },
    announcements: [
      {
        id: 'ann_1',
        family_id: null,
        title: '系统升级公告',
        content: '<p>本周六凌晨 <strong>02:00-04:00</strong> 进行系统维护，期间可能无法正常记账，请提前做好安排。</p><p>维护完成后数据不会受影响，感谢理解与支持。</p>',
        status: 'published',
        published_at: day4 + ' 09:00:00',
        created_at: day4 + ' 08:00:00',
        updated_at: day4 + ' 09:00:00'
      },
      {
        id: 'ann_2',
        family_id: 'fam_home',
        title: '12 月家庭预算提醒',
        content: '<p>本月餐饮预算已使用 <strong>80%</strong>，请合理规划接下来的家庭开支。</p><p>如需要调整预算，可在「预算」页面修改。</p>',
        status: 'published',
        published_at: day3 + ' 10:00:00',
        is_read: true,
        created_at: day3 + ' 09:50:00',
        updated_at: day3 + ' 10:00:00'
      },
      {
        id: 'ann_3',
        family_id: null,
        title: '年终对账提醒',
        content: '<p>临近年底，建议核对各账户余额与年度流水，及时完成对账调整。</p>',
        status: 'published',
        published_at: day1 + ' 08:30:00',
        created_at: day1 + ' 08:00:00',
        updated_at: day1 + ' 08:30:00'
      },
      {
        id: 'ann_4',
        family_id: 'fam_parents',
        title: '爸妈家专属公告',
        content: '<p>这是仅「爸妈的家」成员可见的示例公告。</p>',
        status: 'published',
        published_at: day1 + ' 09:00:00',
        created_at: day1 + ' 08:40:00',
        updated_at: day1 + ' 09:00:00'
      },
      {
        id: 'ann_5',
        family_id: null,
        title: '草稿公告（不展示）',
        content: '草稿状态公告不应在小程序展示。',
        status: 'draft',
        published_at: null,
        created_at: day1 + ' 09:10:00',
        updated_at: day1 + ' 09:10:00'
      }
    ]
  }
}

module.exports = { buildDb, BUDGET_ITEMS, defaultAnnouncements, defaultVotes }
