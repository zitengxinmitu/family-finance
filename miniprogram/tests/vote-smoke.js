/**
 * 家庭投票（2–10 个自定义选项）页面级冒烟
 * 运行：node miniprogram/tests/vote-smoke.js
 * 无第三方依赖：用最小的 wx / Page / getApp 桩加载真实页面与 mock 数据层。
 */

const path = require('path')

const ROOT = path.join(__dirname, '..')
const storage = {}
const state = {
  toasts: [],
  modals: [],
  navigations: [],
  pullStops: 0,
  modalConfirm: true,
  failNetwork: false,
  requests: [],
  currentPages: [{}, {}]
}

function clone (value) {
  if (value === undefined) return undefined
  return JSON.parse(JSON.stringify(value))
}

global.wx = {
  getStorageSync: function (key) {
    return storage[key] === undefined ? '' : clone(storage[key])
  },
  setStorageSync: function (key, value) {
    storage[key] = clone(value)
  },
  removeStorageSync: function (key) {
    delete storage[key]
  },
  showToast: function (opts) {
    state.toasts.push((opts && opts.title) || '')
  },
  showModal: function (opts) {
    state.modals.push(opts || {})
    if (opts && typeof opts.success === 'function') {
      setTimeout(function () {
        opts.success({ confirm: state.modalConfirm, cancel: !state.modalConfirm })
      }, 0)
    }
  },
  navigateTo: function (opts) {
    state.navigations.push((opts && opts.url) || '')
  },
  redirectTo: function (opts) {
    state.navigations.push((opts && opts.url) || '')
  },
  navigateBack: function () {
    state.navigations.push('back')
  },
  stopPullDownRefresh: function () {
    state.pullStops += 1
  },
  showLoading: function () {},
  hideLoading: function () {},
  request: function (opts) {
    state.requests.push(opts && opts.url)
    setTimeout(function () {
      if (opts && opts.fail) opts.fail({ errMsg: 'request:fail' })
    }, 0)
  }
}

global.getCurrentPages = function () {
  return state.currentPages
}

const app = {
  globalData: { dataVersion: 0 },
  ensureReady: function () {
    return Promise.resolve({})
  },
  markDirty: function () {
    app.globalData.dataVersion += 1
  },
  resetLogin: function () {}
}
global.getApp = function () {
  return app
}

const config = require('../config/config')
config.mockDelay = 0
const req = require('../utils/request')
const mock = require('../mock/index')
const voteUtil = require('../utils/vote')

function resetState () {
  mock.reset()
  req.setUseMock(true)
  req.logout()
  app.globalData.dataVersion = 0
  state.toasts = []
  state.modals = []
  state.navigations = []
  state.pullStops = 0
  state.modalConfirm = true
  state.failNetwork = false
  state.requests = []
  state.currentPages = [{}, {}]
}

function sleep (ms) {
  return new Promise(function (resolve) { setTimeout(resolve, ms || 30) })
}

function setPath (target, key, value) {
  const parts = String(key).split('.')
  let cur = target
  for (let i = 0; i < parts.length - 1; i++) {
    if (cur[parts[i]] == null) cur[parts[i]] = {}
    cur = cur[parts[i]]
  }
  cur[parts[parts.length - 1]] = value
}

function instantiate (relPath) {
  const abs = path.join(ROOT, relPath)
  delete require.cache[require.resolve(abs)]
  let captured = null
  global.Page = function (cfg) { captured = cfg }
  require(abs)
  if (!captured) throw new Error('页面未注册 Page: ' + relPath)
  const inst = Object.create(captured)
  inst.data = clone(captured.data || {})
  inst.setData = function (patch) {
    Object.keys(patch || {}).forEach(function (key) {
      setPath(inst.data, key, patch[key])
    })
  }
  return inst
}

function tapOption (page, optionId) {
  page.tapOption({ currentTarget: { dataset: { optionId: optionId } } })
}

function setOption (page, index, value) {
  page.onOptionInput({ currentTarget: { dataset: { index: index } }, detail: { value: value } })
}

function removeOption (page, index) {
  page.removeOption({ currentTarget: { dataset: { index: index } } })
}

function fillCreate (page, question, options, description) {
  page.onQuestionInput({ detail: { value: question } })
  if (description != null) page.onDescriptionInput({ detail: { value: description } })
  options.forEach(function (value, index) {
    while (page.data.options.length <= index) page.addOption()
    setOption(page, index, value)
  })
}

const checks = []
function check (name, fn) {
  checks.push({ name: name, fn: fn })
}

function assert (cond, message) {
  if (!cond) throw new Error(message || '断言失败')
}

function assertEqual (actual, expected, message) {
  if (actual !== expected) {
    throw new Error((message || '不相等') + '：期望 ' + JSON.stringify(expected) + '，实际 ' + JSON.stringify(actual))
  }
}

function assertDeep (actual, expected, message) {
  const a = JSON.stringify(actual)
  const e = JSON.stringify(expected)
  if (a !== e) throw new Error((message || '不相等') + '：期望 ' + e + '，实际 ' + a)
}

function findCard (list, id) {
  return list.filter(function (item) { return item.id === id })[0]
}

/* 1. utils/vote.js 归一化、百分比、过期判断、can_create / can_close */
check('utils/vote.js：2/3/4 选项归一化、百分比、过期、详情 voters 与权限字段', async function () {
  const raw3 = {
    id: 10,
    question: '三选一',
    description: '说明',
    options: [
      { id: 1, label: '甲', count: 1 },
      { id: 2, label: '乙', count: 1 },
      { id: 3, label: '丙', count: 1 }
    ],
    total: 3,
    my_option_id: 2,
    status: 'open',
    can_create: true,
    created_by: { id: 7, name: '陈小满' },
    ends_at: '2099-01-01 12:00:00',
    created_at: '2026-12-29 10:00:00'
  }
  const d3 = voteUtil.decorateVote(raw3, false)
  assertEqual(d3.options.length, 3)
  assertEqual(d3.isVersus, false)
  assertEqual(d3.isList, true)
  assertEqual(d3.total, 3)
  assertEqual(d3.myOptionId, 2)
  assertEqual(d3.options[1].active, true)
  assertEqual(d3.options[1].badge, 'B')
  assertEqual(d3.options[1].percentText, '33.3%')
  assertEqual(d3.options[1].barWidth, 33)
  assertEqual(d3.options[0].color, '#0E7490')
  assertEqual(d3.options[2].color, '#188DA9')
  assertEqual(d3.canCreate, true)
  assert(d3.myChoiceText.indexOf('乙') >= 0, '我的选择文案')

  const d2 = voteUtil.decorateVote({
    id: 11,
    question: '二选一',
    options: [{ id: 'o1', label: '是', count: 2 }, { id: 'o2', label: '否', count: 1 }],
    my_option_id: 'o1',
    status: 'open',
    created_by: { id: 1, name: 'A' }
  }, false)
  assertEqual(d2.isVersus, true)
  assertEqual(d2.options[0].color, '#0E7490')
  assertEqual(d2.options[1].color, '#1F9AB7')
  assertEqual(d2.options[0].percentText, '66.7%')
  assertEqual(d2.options[0].barWidth, 67)

  const d4 = voteUtil.decorateVote({
    id: 12,
    question: '四选一',
    options: [
      { id: 'o1', label: '一', count: 0 },
      { id: 'o2', label: '二', count: 0 },
      { id: 'o3', label: '三', count: 0 },
      { id: 'o4', label: '四', count: 0 }
    ],
    my_option_id: null,
    status: 'open',
    created_by: { id: 1, name: 'A' }
  }, false)
  assertEqual(d4.total, 0)
  assertEqual(d4.options.length, 4)
  d4.options.forEach(function (opt) {
    assertEqual(opt.percentText, '0.0%')
    assertEqual(opt.barWidth, 0)
    assertEqual(opt.active, false)
  })
  assertEqual(d4.myChoiceText, '未投票')

  const expired = voteUtil.decorateVote({
    id: 13,
    question: '过期',
    options: [{ id: 'o1', label: '甲', count: 1 }, { id: 'o2', label: '乙', count: 0 }],
    my_option_id: 'o1',
    status: 'open',
    can_create: false,
    created_by: { id: 1, name: 'A' },
    ends_at: '2020-01-01 00:00:00'
  }, true)
  assertEqual(expired.status, 'closed')
  assertEqual(expired.open, false)
  assertEqual(expired.deadlineText, '已结束')
  assertEqual(expired.canClose, false)

  const detail = voteUtil.decorateVote({
    id: 14,
    question: '详情',
    options: [
      { id: 'o1', label: '甲', count: 1, voters: [{ member_id: 'm1', name: '张三' }] },
      { id: 'o2', label: '乙', count: 0, voters: [] }
    ],
    my_option_id: 'o1',
    status: 'open',
    can_close: true,
    created_by: { id: 1, name: 'A' }
  }, true)
  assertEqual(detail.canClose, true)
  assertDeep(detail.options[0].voters, [{ member_id: 'm1', name: '张三' }])
  assertDeep(detail.options[1].voters, [])
  assertEqual(voteUtil.resolveCanCreate({ list: [{ can_create: true }] }), true)
  assertEqual(voteUtil.resolveCanCreate({ list: [] }), null)
  assertEqual(voteUtil.canCreateFromMe({ family: { role: 'admin' } }), true)
  assertEqual(voteUtil.canCreateFromMe({ families: [{ role: 'member' }] }), false)
})

/* 2. 列表页默认「进行中」：2 选项对战条、3/4 选项列表进度条、0 票、过期过滤 */
check('列表页默认进行中：2 选项对战条、3/4 选项进度条、0 票、我的选择与过期过滤', async function () {
  resetState()
  const page = instantiate('pages/votes/index.js')
  page.onLoad()
  await sleep()
  assertEqual(page.data.loading, false, 'loading')
  assertEqual(page.data.tab, 'open', '默认分段')
  assertEqual(page.data.list.length, 4, '进行中数量')
  assertEqual(page.data.total, 4, 'total')
  assertEqual(page.data.hasMore, false, 'hasMore')
  assertEqual(page.data.canCreate, true, '默认创建者可见发起入口')
  assert(!findCard(page.data.list, 'v_5') && !findCard(page.data.list, 'v_6') && !findCard(page.data.list, 'v_7'), '已结束/过期不应出现在进行中')

  const card = findCard(page.data.list, 'v_1')
  assert(card, '应包含 v_1')
  assertEqual(card.question, '周末家庭聚餐吃什么？')
  assertEqual(card.isVersus, true)
  assertEqual(card.options.length, 2)
  assertEqual(card.options[0].id, 'o1')
  assertEqual(card.options[0].label, '火锅')
  assertEqual(card.options[0].count, 2)
  assertEqual(card.options[0].percentText, '66.7%')
  assertEqual(card.options[0].barWidth, 67)
  assertEqual(card.options[0].color, '#0E7490')
  assertEqual(card.options[0].badge, 'A')
  assertEqual(card.options[0].active, true)
  assertEqual(card.options[1].label, '日料')
  assertEqual(card.options[1].count, 1)
  assertEqual(card.options[1].percentText, '33.3%')
  assertEqual(card.options[1].color, '#1F9AB7')
  assertEqual(card.options[1].badge, 'B')
  assertEqual(card.total, 3)
  assertEqual(card.myOptionId, 'o1')
  assertEqual(card.myChoiceText, '我选了 A · 火锅')
  assertEqual(card.statusText, '进行中')
  assert(card.deadlineText.indexOf('截止 ') === 0, '截止时间文案')
  assertEqual(card.createdText.length, 16, '发起时间格式')

  const three = findCard(page.data.list, 'v_3')
  assert(three, '应包含 3 选项投票')
  assertEqual(three.isVersus, false)
  assertEqual(three.isList, true)
  assertEqual(three.options.length, 3)
  three.options.forEach(function (opt, index) {
    assertEqual(opt.count, 1, '3 选项票数')
    assertEqual(opt.percentText, '33.3%', '3 选项百分比')
    assertEqual(opt.barWidth, 33, '3 选项进度')
    assertEqual(opt.active, false, '3 选项未投')
    assertEqual(opt.badge, ['A', 'B', 'C'][index])
  })
  assertEqual(three.myOptionId, null)
  assertEqual(three.myChoiceText, '未投票')

  const zero = findCard(page.data.list, 'v_4')
  assert(zero, '应包含 4 选项 0 票投票')
  assertEqual(zero.options.length, 4)
  assertEqual(zero.total, 0)
  zero.options.forEach(function (opt) {
    assertEqual(opt.percentText, '0.0%')
    assertEqual(opt.barWidth, 0)
    assertEqual(opt.active, false)
  })
  assertEqual(zero.myOptionId, null)
  assertEqual(zero.myChoiceText, '未投票')
})

/* 3. 列表页分段「已结束 / 全部」+ 平票、100%、75/25、空态入口 */
check('列表页分段切换：已结束/全部，覆盖平票、100%、过期自动结束与空态入口', async function () {
  resetState()
  const page = instantiate('pages/votes/index.js')
  page.onLoad()
  await sleep()

  page.onTabTap({ currentTarget: { dataset: { key: 'closed' } } })
  await sleep()
  assertEqual(page.data.tab, 'closed')
  assertEqual(page.data.list.length, 3, '已结束数量')
  assertEqual(page.data.total, 3)
  assert(findCard(page.data.list, 'v_6'), '过期投票应归入已结束')
  const expired = findCard(page.data.list, 'v_6')
  assertEqual(expired.status, 'closed')
  assertEqual(expired.open, false)
  assertEqual(expired.deadlineText, '已结束')
  assertEqual(expired.options[0].percentText, '100.0%')
  assertEqual(expired.options[0].barWidth, 100)
  assertEqual(expired.options[1].percentText, '0.0%')
  assertEqual(expired.options[1].barWidth, 0)

  const tie = findCard(page.data.list, 'v_7')
  assertEqual(tie.options[0].percentText, '50.0%')
  assertEqual(tie.options[1].percentText, '50.0%')
  assertEqual(tie.options[0].count, 2)
  assertEqual(tie.options[1].count, 2)

  const closed = findCard(page.data.list, 'v_5')
  assertEqual(closed.options[0].percentText, '75.0%')
  assertEqual(closed.options[1].percentText, '25.0%')
  assertEqual(closed.myOptionId, 'o1')

  page.onTabTap({ currentTarget: { dataset: { key: 'all' } } })
  await sleep()
  assertEqual(page.data.list.length, 7, '全部数量')
  const openCount = page.data.list.filter(function (v) { return v.open }).length
  assertEqual(openCount, 4, '全部里进行中数量')
  assert(page.data.list[0].open, '全部列表进行中在前')

  // 空列表空态 + 管理员发起入口
  resetState()
  mock.db().votes = []
  const emptyPage = instantiate('pages/votes/index.js')
  emptyPage.onLoad()
  await sleep()
  assertEqual(emptyPage.data.list.length, 0)
  assertEqual(emptyPage.data.canCreate, true, '空列表回退 /me 判断管理员')
  assertEqual(emptyPage.data.emptyText, '还没有进行中的投票')
  assertEqual(emptyPage.data.emptyActionText, '发起投票')
  emptyPage.onEmptyAction()
  assertEqual(state.navigations[0], '/pages/votes/create')
})

/* 4. 分页：接口 pagination 结构 + 页面触底加载 */
check('列表分页：pagination 结构严格、触底加载下一页且 hasMore 正确', async function () {
  resetState()
  const first = await req.request('/votes', { data: { status: 'all', page: 1, page_size: 2 } })
  assertEqual(first.list.length, 2)
  assertDeep(first.pagination, { page: 1, page_size: 2, total: 7 })
  assert(first.list[0].options && first.list[0].options.length >= 2, '列表对象应含 options')
  assert(typeof first.list[0].can_create === 'boolean', '列表对象应含 can_create')
  assert(first.list[0].my_option_id !== undefined, '列表对象应含 my_option_id')
  const last = await req.request('/votes', { data: { status: 'all', page: 4, page_size: 2 } })
  assertEqual(last.list.length, 1)
  assertDeep(last.pagination, { page: 4, page_size: 2, total: 7 })

  // 追加 21 条进行中投票，触发 20 条一页的分页
  const db = mock.db()
  for (let i = 0; i < 21; i++) {
    db.votes.push({
      id: 'v_page_' + i,
      family_id: 'fam_home',
      question: '分页投票 ' + i,
      description: '',
      options: [{ id: 'o1', label: '方案甲' }, { id: 'o2', label: '方案乙' }],
      ballots: {},
      created_by: { id: 'm_dad', name: '陈小满' },
      ends_at: null,
      created_at: '2026-01-01 10:00:0' + (i % 10),
      status: 'open'
    })
  }
  const page = instantiate('pages/votes/index.js')
  page.onLoad()
  await sleep()
  assertEqual(page.data.list.length, 20, '首屏 20 条')
  assertEqual(page.data.total, 25)
  assertEqual(page.data.hasMore, true)
  page.onReachBottom()
  await sleep()
  assertEqual(page.data.list.length, 25, '加载后 25 条')
  assertEqual(page.data.hasMore, false)
  assertEqual(page.data.page, 2)

  state.pullStops = 0
  page.onPullDownRefresh()
  await sleep()
  assert(state.pullStops >= 1, '下拉刷新应停止刷新动画')
  assertEqual(page.data.list.length, 20, '下拉刷新回到第一页')
})

/* 5. 发起页选项增删：默认 2 条、下限 2、上限 10、提交 options 数组 */
check('发起页选项增删：默认 2 条、增删重排 A/B/C、下限 2 条、上限 10 条', async function () {
  resetState()
  const page = instantiate('pages/votes/create.js')
  page.onLoad()
  await sleep()
  assertEqual(page.data.options.length, 2, '默认 2 条')
  assertEqual(page.data.options[0].badge, 'A')
  assertEqual(page.data.options[1].badge, 'B')
  assertEqual(page.data.permissionChecked, true)
  assertEqual(page.data.canCreate, true)

  setOption(page, 0, '甲')
  setOption(page, 1, '乙')
  page.addOption()
  assertEqual(page.data.options.length, 3)
  assertEqual(page.data.options[2].badge, 'C')
  setOption(page, 2, '丙')
  assertDeep(page.data.options.map(function (o) { return o.value }), ['甲', '乙', '丙'])
  removeOption(page, 1)
  assertEqual(page.data.options.length, 2)
  assertDeep(page.data.options.map(function (o) { return o.value }), ['甲', '丙'])
  assertEqual(page.data.options[0].badge, 'A')
  assertEqual(page.data.options[1].badge, 'B')
  removeOption(page, 0)
  assertEqual(state.toasts[state.toasts.length - 1], '至少保留 2 个选项')
  assertEqual(page.data.options.length, 2)

  for (let i = 0; i < 8; i++) page.addOption()
  assertEqual(page.data.options.length, 10, '上限 10 条')
  page.addOption()
  assertEqual(state.toasts[state.toasts.length - 1], '最多添加 10 个选项')
  assertEqual(page.data.options.length, 10)
  for (let i = 0; i < 10; i++) setOption(page, i, '选项' + i)
  page.onQuestionInput({ detail: { value: '十选项' } })
  const payload = page.validate().payload
  assertEqual(payload.options.length, 10)
  assert(Array.isArray(payload.options), 'payload.options 应为数组')
})

/* 6. 发起页校验 + mock 接口校验 */
check('发起页与 mock 校验：问题/选项为空、相同、超长、数量边界均拦截', async function () {
  resetState()
  const page = instantiate('pages/votes/create.js')
  page.onLoad()
  await sleep()
  const before = mock.db().votes.length

  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写投票问题')

  page.onQuestionInput({ detail: { value: '   ' } })
  setOption(page, 0, 'A')
  setOption(page, 1, 'B')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写投票问题')

  page.onQuestionInput({ detail: { value: '测试问题' } })
  setOption(page, 0, '')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写选项 A')

  setOption(page, 0, 'A')
  setOption(page, 1, '')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写选项 B')

  setOption(page, 1, 'A')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项不能相同')

  page.onQuestionInput({ detail: { value: '一二三四五六七八九十一二三四五六七八九十一二三四五六七八九十一' } })
  setOption(page, 1, 'B')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '问题不能超过 30 个字')

  page.onQuestionInput({ detail: { value: '测试问题' } })
  setOption(page, 0, '一二三四五六七八九十一二三四五六')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项 A 不能超过 15 个字')

  setOption(page, 0, 'A')
  setOption(page, 1, '一二三四五六七八九十一二三四五六')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项 B 不能超过 15 个字')

  // 三选项含空格与重复校验
  page.addOption()
  setOption(page, 0, ' 公园 ')
  setOption(page, 1, '博物馆')
  setOption(page, 2, '公园')
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项不能相同')
  setOption(page, 2, '科技馆')
  const payload = page.validate().payload
  assertDeep(payload.options, ['公园', '博物馆', '科技馆'])
  assertEqual(payload.description, undefined, '未填说明不发送 description')

  // mock 接口层校验
  let error = ''
  try {
    await req.request('/votes', { method: 'POST', data: { question: 'x', options: ['只有一个'] } })
  } catch (e) { error = e.message }
  assertEqual(error, '请至少填写 2 个选项')

  error = ''
  const eleven = []
  for (let i = 0; i < 11; i++) eleven.push('选项' + i)
  try {
    await req.request('/votes', { method: 'POST', data: { question: 'x', options: eleven } })
  } catch (e) { error = e.message }
  assertEqual(error, '最多添加 10 个选项')

  error = ''
  try {
    await req.request('/votes', { method: 'POST', data: { question: 'x', options: ['A', 'a'] } })
  } catch (e) { error = e.message }
  assertEqual(error, '选项不能相同')

  error = ''
  try {
    await req.request('/votes', { method: 'POST', data: { question: 'x', options: ['A', ''] } })
  } catch (e) { error = e.message }
  assertEqual(error, '请填写选项 B')

  error = ''
  try {
    await req.request('/votes', { method: 'POST', data: { question: 'x', options: ['A', '一二三四五六七八九十一二三四五六'] } })
  } catch (e) { error = e.message }
  assertEqual(error, '选项 B 不能超过 15 个字')

  await sleep(30)
  assertEqual(mock.db().votes.length, before, '校验失败不应创建投票')
})

/* 7. 发起成功、默认 3 天、防重复、截止选项、多选项创建 */
check('发起成功：提交 options 数组、默认 3 天截止、防重复、不设截止与今天 23:59:59', async function () {
  resetState()
  const page = instantiate('pages/votes/create.js')
  page.onLoad()
  await sleep()
  assertEqual(page.data.deadline, '3d', '默认 3 天')
  assert(page.data.deadlineHint.indexOf('3 天后截止') === 0)

  const before = mock.db().votes.length
  const start = Date.now()
  fillCreate(page, '   周末去哪玩？   ', [' 公园 ', '博物馆'], '想听听大家的想法')
  page.submit()
  page.submit() // 连点防重复
  await sleep(20)

  assertEqual(mock.db().votes.length, before + 1, '只应创建一条')
  const created = mock.db().votes[0]
  assertEqual(created.question, '周末去哪玩？')
  assertEqual(created.description, '想听听大家的想法')
  assertDeep(created.options, [{ id: 'o1', label: '公园' }, { id: 'o2', label: '博物馆' }])
  assertEqual(created.status, 'open')
  assert(created.ends_at, '默认应带截止时间')
  const diffHours = (new Date(created.ends_at.replace(' ', 'T')).getTime() - start) / 3600000
  assert(diffHours > 71.5 && diffHours < 72.5, '默认 3 天后截止，实际 ' + diffHours)
  assert(state.toasts.indexOf('已发起投票') >= 0, '成功提示')
  await sleep(560)
  assert(state.navigations.indexOf('back') >= 0, '提交后返回列表')

  // 不设截止 + 空说明不发送 description
  resetState()
  const page2 = instantiate('pages/votes/create.js')
  page2.onLoad()
  await sleep()
  page2.onDeadlineTap({ currentTarget: { dataset: { key: 'none' } } })
  fillCreate(page2, '不设截止', ['好', '不好'])
  page2.submit()
  await sleep(20)
  const created2 = mock.db().votes[0]
  assertEqual(created2.ends_at, null, '不设截止应为 null')
  assertEqual(created2.description, '', '未填说明')

  // 今天 -> 当天 23:59:59
  const page3 = instantiate('pages/votes/create.js')
  page3.onLoad()
  await sleep()
  page3.onDeadlineTap({ currentTarget: { dataset: { key: 'today' } } })
  fillCreate(page3, '今天截止测试', ['是', '否'])
  const payload = page3.validate().payload
  assert(/^\d{4}-\d{2}-\d{2} 23:59:59$/.test(payload.ends_at), '今天截止格式：' + payload.ends_at)
  const today = new Date()
  const todayStr = today.getFullYear() + '-' + ('0' + (today.getMonth() + 1)).slice(-2) + '-' + ('0' + today.getDate()).slice(-2)
  assertEqual(payload.ends_at.slice(0, 10), todayStr)

  // 3 个自定义选项创建
  resetState()
  const page4 = instantiate('pages/votes/create.js')
  page4.onLoad()
  await sleep()
  page4.onDeadlineTap({ currentTarget: { dataset: { key: 'none' } } })
  fillCreate(page4, '三选项创建', ['一', '二', '三'])
  page4.submit()
  await sleep(20)
  const created4 = mock.db().votes[0]
  assertDeep(created4.options, [
    { id: 'o1', label: '一' },
    { id: 'o2', label: '二' },
    { id: 'o3', label: '三' }
  ])
})

/* 8. 详情加载：2 选项对战卡片、voters、高亮、can_close */
check('详情页加载：2 选项大进度、颜色、成员分组、当前选择高亮与 can_close', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_1' })
  await sleep()
  const vote = page.data.vote
  assert(vote, '详情应有数据')
  assertEqual(page.data.loading, false)
  assertEqual(vote.isVersus, true)
  assertEqual(vote.question, '周末家庭聚餐吃什么？')
  assertEqual(vote.description, '本周六晚上，想听听大家的意见。')
  assertEqual(vote.statusText, '进行中')
  assertEqual(vote.creatorName, '陈小满')
  assert(vote.createdText.length === 16)
  assert(vote.endsAt.length === 16)
  assertEqual(vote.total, 3)
  assertEqual(vote.options.length, 2)
  assertEqual(vote.options[0].id, 'o1')
  assertEqual(vote.options[0].count, 2)
  assertEqual(vote.options[0].percentText, '66.7%')
  assertEqual(vote.options[0].barWidth, 67)
  assertEqual(vote.options[0].color, '#0E7490')
  assertEqual(vote.options[0].badge, 'A')
  assertEqual(vote.options[1].color, '#1F9AB7')
  assertEqual(vote.options[0].active, true, '已选 A 高亮')
  assertEqual(vote.options[1].active, false)
  assertDeep(vote.options[0].voters, [{ member_id: 'm_dad', name: '陈小满' }, { member_id: 'm_mom', name: '林小青' }])
  assertDeep(vote.options[1].voters, [{ member_id: 'm_girl', name: '陈一诺' }])
  assertEqual(vote.canClose, true, '发起人/管理员可结束')

  const missing = instantiate('pages/votes/detail.js')
  missing.onLoad({})
  await sleep()
  assertEqual(missing.data.loading, false)
  assert(missing.data.errorText.length > 0)
})

/* 9. 2 选项投票 / 改票：option_id 提交、覆盖不翻倍 */
check('投票与改票：option_id 提交，A -> 改投 B 覆盖票数不翻倍，百分比 50/50 后 25/75', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_2' })
  await sleep()
  assertEqual(page.data.vote.myOptionId, null, '未投票')
  assertEqual(page.data.vote.total, 3)
  assertEqual(page.data.vote.options[0].count, 1)
  assertEqual(page.data.vote.options[1].count, 2)

  tapOption(page, 'o1')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已投票给 A')
  assertEqual(page.data.vote.myOptionId, 'o1')
  assertEqual(page.data.vote.total, 4)
  assertEqual(page.data.vote.options[0].count, 2)
  assertEqual(page.data.vote.options[1].count, 2)
  assertEqual(page.data.vote.options[0].percentText, '50.0%')
  assertEqual(page.data.vote.options[1].percentText, '50.0%')
  assertEqual(page.data.vote.options[0].active, true)
  assertEqual(page.data.vote.options[0].voters.length, 2)
  assert(page.data.vote.options[0].voters.some(function (v) { return v.member_id === 'm_dad' }))

  const toastCount = state.toasts.length
  tapOption(page, 'o1')
  await sleep()
  assertEqual(state.toasts.length, toastCount, '重复点同一项不应再提交')
  assertEqual(page.data.vote.total, 4)

  tapOption(page, 'o2')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已改票为 B')
  assertEqual(page.data.vote.myOptionId, 'o2')
  assertEqual(page.data.vote.total, 4, '改票后总票数不翻倍')
  assertEqual(page.data.vote.options[0].count, 1)
  assertEqual(page.data.vote.options[1].count, 3)
  assertEqual(page.data.vote.options[0].percentText, '25.0%')
  assertEqual(page.data.vote.options[1].percentText, '75.0%')
  assertEqual(page.data.vote.options[0].active, false)
  assertEqual(page.data.vote.options[1].active, true)
  assertEqual(page.data.vote.options[0].voters.length, 1)
  assertEqual(page.data.vote.options[1].voters.length, 3)
  assertEqual(mock.db().votes.filter(function (v) { return v.id === 'v_2' })[0].ballots.m_dad, 'o2')
})

/* 10. 4 选项 0 票：列表进度条与投票后单项 100% */
check('4 选项 0 票：全部 0.0%，投票后单项 100.0%，其余 0.0%', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_4' })
  await sleep()
  const vote = page.data.vote
  assertEqual(vote.isVersus, false)
  assertEqual(vote.options.length, 4)
  assertEqual(vote.total, 0)
  vote.options.forEach(function (opt) {
    assertEqual(opt.percentText, '0.0%')
    assertEqual(opt.barWidth, 0)
    assertDeep(opt.voters, [])
  })

  tapOption(page, 'o3')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已投票给 C')
  assertEqual(page.data.vote.total, 1)
  assertEqual(page.data.vote.myOptionId, 'o3')
  assertEqual(page.data.vote.options[2].count, 1)
  assertEqual(page.data.vote.options[2].percentText, '100.0%')
  assertEqual(page.data.vote.options[2].barWidth, 100)
  assertEqual(page.data.vote.options[2].active, true)
  assertEqual(page.data.vote.options[0].percentText, '0.0%')
  assertEqual(page.data.vote.options[0].barWidth, 0)
  assertDeep(page.data.vote.options[2].voters, [{ member_id: 'm_dad', name: '陈小满' }])
})

/* 11. 3 选项详情与投票：列表进度条、voters、25/50/25 */
check('3 选项详情与投票：列表进度条展示，投票后 25/50/25 且我的选择标记正确', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_3' })
  await sleep()
  const vote = page.data.vote
  assertEqual(vote.isVersus, false)
  assertEqual(vote.options.length, 3)
  assertEqual(vote.total, 3)
  vote.options.forEach(function (opt) {
    assertEqual(opt.count, 1)
    assertEqual(opt.percentText, '33.3%')
    assertEqual(opt.barWidth, 33)
    assertEqual(opt.active, false)
    assertEqual(opt.voters.length, 1)
  })

  tapOption(page, 'o2')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已投票给 B')
  assertEqual(page.data.vote.myOptionId, 'o2')
  assertEqual(page.data.vote.total, 4)
  assertEqual(page.data.vote.options[0].count, 1)
  assertEqual(page.data.vote.options[1].count, 2)
  assertEqual(page.data.vote.options[2].count, 1)
  assertEqual(page.data.vote.options[0].percentText, '25.0%')
  assertEqual(page.data.vote.options[1].percentText, '50.0%')
  assertEqual(page.data.vote.options[2].percentText, '25.0%')
  assertEqual(page.data.vote.options[0].active, false)
  assertEqual(page.data.vote.options[1].active, true)
  assertEqual(page.data.vote.options[2].active, false)
  assertEqual(page.data.vote.options[1].voters.length, 2)
})

/* 12. 已结束 / 过期只读 */
check('已结束与过期：置灰只读，点击不提交并提示投票已结束', async function () {
  resetState()
  const closedPage = instantiate('pages/votes/detail.js')
  closedPage.onLoad({ id: 'v_5' })
  await sleep()
  assertEqual(closedPage.data.vote.status, 'closed')
  assertEqual(closedPage.data.vote.open, false)
  assertEqual(closedPage.data.vote.deadlineText, '已结束')
  assertEqual(closedPage.data.vote.canClose, false)
  const before5 = clone(mock.db().votes.filter(function (v) { return v.id === 'v_5' })[0].ballots)
  tapOption(closedPage, 'o2')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '投票已结束')
  assertDeep(mock.db().votes.filter(function (v) { return v.id === 'v_5' })[0].ballots, before5)
  assertEqual(closedPage.data.vote.total, 4)

  const expiredPage = instantiate('pages/votes/detail.js')
  expiredPage.onLoad({ id: 'v_6' })
  await sleep()
  assertEqual(expiredPage.data.vote.status, 'closed', '过期自动按 closed')
  assertEqual(expiredPage.data.vote.open, false)
  assertEqual(expiredPage.data.vote.deadlineText, '已结束')
  assertEqual(expiredPage.data.vote.canClose, false)
  assertEqual(expiredPage.data.vote.options[0].percentText, '100.0%')
  assertEqual(expiredPage.data.vote.options[1].percentText, '0.0%')
  tapOption(expiredPage, 'o2')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '投票已结束')
  assertEqual(mock.db().votes.filter(function (v) { return v.id === 'v_6' })[0].ballots.m_dad, 'o1')
  assertEqual(expiredPage.data.vote.options[0].count, 4)
  assertEqual(expiredPage.data.vote.options[1].count, 0)
})

/* 13. 结束投票权限与二次确认 */
check('结束投票：仅发起人/管理员可见，二次确认，取消不结束、确认后置灰', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_1' })
  await sleep()
  assertEqual(page.data.vote.canClose, true)

  state.modalConfirm = false
  page.closeVote()
  await sleep()
  assertEqual(state.modals.length, 1)
  assertEqual(state.modals[0].title, '结束投票？')
  assertEqual(page.data.vote.open, true, '取消不应结束')
  assertEqual(mock.db().votes.filter(function (v) { return v.id === 'v_1' })[0].status, 'open')

  state.modalConfirm = true
  page.closeVote()
  await sleep()
  assertEqual(state.modals.length, 2)
  assertEqual(page.data.vote.status, 'closed')
  assertEqual(page.data.vote.open, false)
  assertEqual(page.data.vote.canClose, false)
  assertEqual(page.data.vote.deadlineText, '已结束')
  assertEqual(state.toasts[state.toasts.length - 1], '投票已结束')

  const modalCount = state.modals.length
  page.closeVote()
  await sleep()
  assertEqual(state.modals.length, modalCount, '已结束不再弹确认框')

  // 普通成员：非发起人不可结束；管理员可以
  resetState()
  mock.db().user.nickname = '陈一诺'
  const asMember = await req.request('/votes/v_1')
  assertEqual(asMember.vote.can_close, false, '普通成员非发起人不可结束')
  mock.db().votes.filter(function (v) { return v.id === 'v_3' })[0].created_by = { id: 'm_girl', name: '陈一诺' }
  const asCreator = await req.request('/votes/v_3')
  assertEqual(asCreator.vote.can_close, true, '发起人本人可以结束')
  let closeError = ''
  try {
    await req.request('/votes/v_1/close', { method: 'POST' })
  } catch (e) {
    closeError = e.message
  }
  assertEqual(closeError, '只有发起人或管理员可以结束投票')

  mock.db().user.nickname = '林小青'
  const asAdmin = await req.request('/votes/v_1')
  assertEqual(asAdmin.vote.can_close, true, '管理员可以结束')
})

/* 14. 超长截断与 <1% */
check('超长文本截断与 <1% 百分比展示，详情保留全文', async function () {
  resetState()
  const longQ = '这是一个非常非常长的投票问题用来验证列表卡片是否会把超长文本截断避免撑破布局以及详情是否保留原文补充更多文字确保超过截断长度'
  const longA = '选项A非常非常非常非常非常非常非常非常非常长的名称'
  const longB = '选项B同样非常非常非常非常非常非常非常非常非常长的名称'
  const ballots = { m_dad: 'o1' }
  for (let i = 0; i < 100; i++) ballots['ghost_' + i] = 'o2'
  mock.db().votes.unshift({
    id: 'v_long',
    family_id: 'fam_home',
    question: longQ,
    description: '',
    options: [{ id: 'o1', label: longA }, { id: 'o2', label: longB }],
    ballots: ballots,
    created_by: { id: 'm_dad', name: '陈小满' },
    ends_at: null,
    created_at: '2026-12-23 10:00:00',
    status: 'open'
  })
  const page = instantiate('pages/votes/index.js')
  page.onLoad()
  await sleep()
  const card = findCard(page.data.list, 'v_long')
  assert(card, '应包含超长投票')
  assert(card.question.length <= 49 && card.question.slice(-1) === '…', '问题应截断：' + card.question.length)
  assert(card.options[0].label.length <= 25 && card.options[0].label.slice(-1) === '…', '选项 A 应截断')
  assert(card.options[1].label.length <= 25 && card.options[1].label.slice(-1) === '…', '选项 B 应截断')
  assertEqual(card.options[0].percentText, '<1%', '1/101 应显示 <1%')
  assertEqual(card.options[1].percentText, '99.0%')
  assertEqual(card.total, 101)

  const detail = instantiate('pages/votes/detail.js')
  detail.onLoad({ id: 'v_long' })
  await sleep()
  assertEqual(detail.data.vote.question, longQ, '详情保留完整问题')
  assertEqual(detail.data.vote.options[0].label, longA, '详情保留完整选项')
  assertEqual(detail.data.vote.options[0].percentText, '<1%')
  assertEqual(detail.data.vote.options[1].voters.length, 100)
})

/* 15. 单成员家庭 */
check('单成员家庭：一人投票后 100% 对 0%，成员分组正确', async function () {
  resetState()
  const db = mock.db()
  db.current_family_id = 'fam_parents'
  db.members.fam_parents = [
    { id: 'm_only', name: '王秀兰', role: 'owner', role_label: '创建者', color: '#EE46BC', initial: '秀' }
  ]
  db.user.nickname = '王秀兰'

  const created = await req.request('/votes', {
    method: 'POST',
    data: { question: '单成员家庭投票', options: ['是', '否'] }
  })
  const id = created.vote.id
  await req.request('/votes/' + id + '/ballot', { method: 'POST', data: { option_id: created.vote.options[0].id } })
  const detail = instantiate('pages/votes/detail.js')
  detail.onLoad({ id: id })
  await sleep()
  const vote = detail.data.vote
  assertEqual(vote.total, 1)
  assertEqual(vote.options[0].count, 1)
  assertEqual(vote.options[1].count, 0)
  assertEqual(vote.options[0].percentText, '100.0%')
  assertEqual(vote.options[1].percentText, '0.0%')
  assertEqual(vote.myOptionId, created.vote.options[0].id)
  assertDeep(vote.options[0].voters, [{ member_id: 'm_only', name: '王秀兰' }])
  assertDeep(vote.options[1].voters, [])
  assertEqual(vote.canClose, true)
})

/* 16. 个人中心入口 */
check('个人中心入口：展示进行中数量并可跳转家庭投票列表', async function () {
  resetState()
  const page = instantiate('pages/profile/index.js')
  page.onLoad()
  await sleep(40)
  assertEqual(page.data.voteOpenCount, 4, '进行中数量')
  page.goVotes()
  assertEqual(state.navigations[state.navigations.length - 1], '/pages/votes/index')

  await req.request('/votes/v_1/close', { method: 'POST' })
  const page2 = instantiate('pages/profile/index.js')
  page2.onLoad()
  await sleep(40)
  assertEqual(page2.data.voteOpenCount, 3, '结束一个后进行中数量减少')
})

/* 17. 管理员权限：仅管理员可见/可进入发起页 */
check('管理员权限：管理员可见并进入发起页，普通成员隐藏入口且创建页拦截', async function () {
  resetState()
  const res = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 20 } })
  assertEqual(res.list[0].can_create, true, '管理员列表对象 can_create=true')

  const listPage = instantiate('pages/votes/index.js')
  listPage.onLoad()
  await sleep()
  assertEqual(listPage.data.canCreate, true, '列表页管理员可发起')
  listPage.goCreate()
  assertEqual(state.navigations[state.navigations.length - 1], '/pages/votes/create')

  const createPage = instantiate('pages/votes/create.js')
  createPage.onLoad()
  await sleep(30)
  assertEqual(createPage.data.canCreate, true)
  assertEqual(createPage.data.permissionChecked, true)
  assertEqual(createPage._blocked, false)
  fillCreate(createPage, '管理员发起', ['甲', '乙'])
  createPage.submit()
  await sleep(20)
  assertEqual(mock.db().votes[0].question, '管理员发起')

  // 普通成员
  resetState()
  mock.db().user.nickname = '陈一诺'
  const memberRes = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 20 } })
  assertEqual(memberRes.list[0].can_create, false, '普通成员 can_create=false')
  const memberList = instantiate('pages/votes/index.js')
  memberList.onLoad()
  await sleep()
  assertEqual(memberList.data.canCreate, false)
  assertEqual(memberList.data.list.length, 4, '普通成员仍可查看列表')
  state.navigations = []
  state.toasts = []
  memberList.goCreate()
  assertEqual(state.navigations.length, 0, '普通成员不能进入创建页')
  assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票')

  // 普通成员空列表不展示发起入口
  mock.db().votes = []
  const emptyMember = instantiate('pages/votes/index.js')
  emptyMember.onLoad()
  await sleep()
  assertEqual(emptyMember.data.canCreate, false, '空列表回退 /me 判断普通成员')
  assertEqual(emptyMember.data.emptyActionText, '')
  state.navigations = []
  emptyMember.onEmptyAction()
  assertEqual(state.navigations.length, 0)

  // 直接进入创建页被拦截
  const before = mock.db().votes.length
  const blockedCreate = instantiate('pages/votes/create.js')
  state.toasts = []
  state.navigations = []
  blockedCreate.onLoad()
  await sleep(30)
  assertEqual(blockedCreate.data.canCreate, false)
  assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票')
  assert(state.navigations.indexOf('back') >= 0, '拦截后返回上一页')
  fillCreate(blockedCreate, '成员越权发起', ['甲', '乙'])
  blockedCreate.submit()
  await sleep(20)
  assertEqual(mock.db().votes.length, before, '被拦截的成员不能创建投票')

  // mock 接口也拒绝普通成员创建
  let error = ''
  try {
    await req.request('/votes', { method: 'POST', data: { question: '越权', options: ['甲', '乙'] } })
  } catch (e) { error = e.message }
  assertEqual(error, '仅家庭管理员可发起投票')
})

/* 18. can_create 缺失 / 网络失败降级 */
check('can_create 缺失与网络失败：按不可发起处理，不卡 loading、不白屏', async function () {
  resetState()
  const originalRequest = mock.request
  mock.request = function (options) {
    return originalRequest(options).then(function (res) {
      if (options && options.url === '/votes' && (options.method || 'GET') === 'GET' && res && Array.isArray(res.list)) {
        const copy = Object.assign({}, res)
        copy.list = res.list.map(function (item) {
          const one = Object.assign({}, item)
          delete one.can_create
          return one
        })
        return copy
      }
      return res
    })
  }
  try {
    const listPage = instantiate('pages/votes/index.js')
    listPage.onLoad()
    await sleep()
    assertEqual(listPage.data.loading, false, '列表不能卡在 loading')
    assertEqual(listPage.data.list.length, 4, '老接口仍展示列表')
    assertEqual(listPage.data.canCreate, false, 'can_create 缺失按不可发起处理')
    state.toasts = []
    state.navigations = []
    listPage.goCreate()
    assertEqual(state.navigations.length, 0, 'can_create 缺失不能进入创建页')
    assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票')

    const createPage = instantiate('pages/votes/create.js')
    state.toasts = []
    state.navigations = []
    createPage.onLoad()
    await sleep(30)
    assertEqual(createPage.data.canCreate, false, '创建页 can_create 缺失降级拦截')
    assert(state.navigations.indexOf('back') >= 0, '创建页降级返回上一页')
  } finally {
    mock.request = originalRequest
  }

  // 网络失败
  resetState()
  req.setUseMock(false)
  state.failNetwork = true
  state.requests = []
  const failList = instantiate('pages/votes/index.js')
  failList.onLoad()
  await sleep(40)
  assertEqual(failList.data.loading, false, '列表不能卡在 loading')
  assertEqual(failList.data.list.length, 0)
  assertEqual(failList.data.canCreate, false)
  assert(failList.data.emptyText.length > 0, '应展示空态文案')
  assert(failList.data.hasMore === false)
  assert(state.toasts.some(function (t) { return t.indexOf('网络异常') >= 0 }), '网络失败提示')
  assert(state.requests.some(function (u) { return u && u.indexOf('/votes') >= 0 }), '应请求真实接口')

  const failDetail = instantiate('pages/votes/detail.js')
  failDetail.onLoad({ id: 'v_1' })
  await sleep(40)
  assertEqual(failDetail.data.loading, false)
  assertEqual(failDetail.data.vote, null)
  assert(failDetail.data.errorText.length > 0, '详情失败展示错误态')

  const failCreate = instantiate('pages/votes/create.js')
  state.toasts = []
  state.navigations = []
  failCreate.onLoad()
  await sleep(40)
  assertEqual(failCreate.data.canCreate, false, '权限校验失败按不可发起处理')
  assertEqual(failCreate.data.submitting, false, '失败后按钮可重试')
  assertEqual(failCreate._submitting, false)
  fillCreate(failCreate, '断网测试', ['A', 'B'])
  failCreate.submit()
  await sleep(20)
  assertEqual(failCreate.data.submitting, false)

  const failProfile = instantiate('pages/profile/index.js')
  failProfile.onLoad()
  await sleep(40)
  assertEqual(failProfile.data.voteOpenCount, 0, '个人中心降级为 0')

  req.setUseMock(true)
  state.failNetwork = false
  mock.reset()
})

async function main () {
  let passed = 0
  for (const item of checks) {
    try {
      await item.fn()
      passed += 1
      console.log('PASS  ' + item.name)
    } catch (err) {
      console.error('FAIL  ' + item.name + '\n      ' + (err && err.message))
      process.exitCode = 1
    }
  }
  console.log('\n投票页面级冒烟：' + passed + '/' + checks.length + ' 项通过')
  if (passed !== checks.length) process.exitCode = 1
}

main()
