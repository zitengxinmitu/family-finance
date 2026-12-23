/**
 * 家庭投票（A/B 对战）页面级冒烟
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
      if (state.failNetwork) {
        if (opts && opts.fail) opts.fail({ errMsg: 'request:fail' })
      } else if (opts && opts.fail) {
        opts.fail({ errMsg: 'request:fail' })
      }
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
  return new Promise(function (resolve) { setTimeout(resolve, ms || 15) })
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

function tapOption (page, choice) {
  page.tapOption({ currentTarget: { dataset: { choice: choice } } })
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

/* 1. 列表页默认「进行中」：字段、进度、百分比、我的选择、过期过滤 */
check('列表页默认进行中：卡片字段/进度/我的选择，过期票按已结束过滤', async function () {
  resetState()
  const page = instantiate('pages/votes/index.js')
  page.onLoad()
  await sleep()
  assertEqual(page.data.loading, false, 'loading')
  assertEqual(page.data.tab, 'open', '默认分段')
  assertEqual(page.data.list.length, 4, '进行中数量')
  assertEqual(page.data.total, 4, 'total')
  assertEqual(page.data.hasMore, false, 'hasMore')
  assert(!findCard(page.data.list, 'v_5') && !findCard(page.data.list, 'v_6') && !findCard(page.data.list, 'v_7'), '已结束/过期不应出现在进行中')

  const card = findCard(page.data.list, 'v_1')
  assert(card, '应包含 v_1')
  assertEqual(card.question, '周末家庭聚餐吃什么？')
  assertEqual(card.optionA.label, '火锅')
  assertEqual(card.optionA.count, 2)
  assertEqual(card.optionA.percentText, '66.7%')
  assertEqual(card.optionA.barWidth, 67)
  assertEqual(card.optionA.color, '#0E7490')
  assertEqual(card.optionB.label, '日料')
  assertEqual(card.optionB.count, 1)
  assertEqual(card.optionB.percentText, '33.3%')
  assertEqual(card.optionB.color, '#1F9AB7')
  assertEqual(card.total, 3)
  assertEqual(card.myChoice, 'a')
  assert(card.myChoiceText.indexOf('火锅') >= 0, '我的选择文案')
  assertEqual(card.statusText, '进行中')
  assert(card.deadlineText.indexOf('截止 ') === 0, '截止时间文案')
  assert(card.createdText.length === 16, '发起时间格式')

  const zero = findCard(page.data.list, 'v_4')
  assert(zero, '应包含 0 票投票')
  assertEqual(zero.total, 0)
  assertEqual(zero.optionA.percentText, '0.0%')
  assertEqual(zero.optionB.percentText, '0.0%')
  assertEqual(zero.optionA.barWidth, 0)
  assertEqual(zero.myChoice, null)
  assertEqual(zero.myChoiceText, '未投票')
})

/* 2. 列表页分段「已结束 / 全部」+ 空态 + 发起入口 */
check('列表页分段切换：已结束/全部，覆盖平票、100%、50% 对 50%、过期自动结束与空态入口', async function () {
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
  assertEqual(expired.optionA.percentText, '100.0%')
  assertEqual(expired.optionA.barWidth, 100)
  assertEqual(expired.optionB.percentText, '0.0%')
  assertEqual(expired.optionB.barWidth, 0)

  const tie = findCard(page.data.list, 'v_7')
  assertEqual(tie.optionA.percentText, '50.0%')
  assertEqual(tie.optionB.percentText, '50.0%')
  assertEqual(tie.optionA.count, 2)
  assertEqual(tie.optionB.count, 2)

  const closed = findCard(page.data.list, 'v_5')
  assertEqual(closed.optionA.percentText, '75.0%')
  assertEqual(closed.optionB.percentText, '25.0%')
  assertEqual(closed.myChoice, 'a')

  page.onTabTap({ currentTarget: { dataset: { key: 'all' } } })
  await sleep()
  assertEqual(page.data.list.length, 7, '全部数量')
  const openCount = page.data.list.filter(function (v) { return v.open }).length
  assertEqual(openCount, 4, '全部里进行中数量')
  assert(page.data.list[0].open, '全部列表进行中在前')

  // 空列表空态 + 发起入口
  resetState()
  mock.db().votes = []
  const emptyPage = instantiate('pages/votes/index.js')
  emptyPage.onLoad()
  await sleep()
  assertEqual(emptyPage.data.list.length, 0)
  assertEqual(emptyPage.data.emptyText, '还没有进行中的投票')
  assertEqual(emptyPage.data.emptyActionText, '发起投票')
  emptyPage.onEmptyAction()
  assertEqual(state.navigations[0], '/pages/votes/create')
})

/* 3. 分页：接口 pagination 结构 + 页面触底加载 */
check('列表分页：pagination 结构严格、触底加载下一页且 hasMore 正确', async function () {
  resetState()
  const first = await req.request('/votes', { data: { status: 'all', page: 1, page_size: 2 } })
  assertEqual(first.list.length, 2)
  assertDeep(first.pagination, { page: 1, page_size: 2, total: 7 })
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
      option_a: '方案甲',
      option_b: '方案乙',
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

/* 4. 发起页校验 */
check('发起页校验：问题/选项为空、相同、超长均拦截并提示', async function () {
  resetState()
  const page = instantiate('pages/votes/create.js')
  page.onLoad()
  const before = mock.db().votes.length

  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写投票问题')

  page.onQuestionInput({ detail: { value: '   ' } })
  page.onOptionAInput({ detail: { value: 'A' } })
  page.onOptionBInput({ detail: { value: 'B' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写投票问题')

  page.onQuestionInput({ detail: { value: '测试问题' } })
  page.onOptionAInput({ detail: { value: '' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写选项 A')

  page.onOptionAInput({ detail: { value: 'A' } })
  page.onOptionBInput({ detail: { value: '' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '请填写选项 B')

  page.onOptionBInput({ detail: { value: 'A' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '两个选项不能相同')

  page.onQuestionInput({ detail: { value: '一二三四五六七八九十一二三四五六七八九十一二三四五六七八九十一' } })
  page.onOptionBInput({ detail: { value: 'B' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '问题不能超过 30 个字')

  page.onQuestionInput({ detail: { value: '测试问题' } })
  page.onOptionAInput({ detail: { value: '一二三四五六七八九十一二三四五六' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项 A 不能超过 15 个字')

  page.onOptionAInput({ detail: { value: 'A' } })
  page.onOptionBInput({ detail: { value: '一二三四五六七八九十一二三四五六' } })
  page.submit()
  assertEqual(state.toasts[state.toasts.length - 1], '选项 B 不能超过 15 个字')

  await sleep(30)
  assertEqual(mock.db().votes.length, before, '校验失败不应创建投票')
})

/* 5. 发起成功、默认 3 天、防重复、截止选项 */
check('发起成功：默认 3 天截止、提交防重复、不设截止与今天 23:59:59', async function () {
  resetState()
  const page = instantiate('pages/votes/create.js')
  page.onLoad()
  assertEqual(page.data.deadline, '3d', '默认 3 天')
  assert(page.data.deadlineHint.indexOf('3 天后截止') === 0)

  const before = mock.db().votes.length
  const start = Date.now()
  page.onQuestionInput({ detail: { value: '   周末去哪玩？   ' } })
  page.onDescriptionInput({ detail: { value: '想听听大家的想法' } })
  page.onOptionAInput({ detail: { value: ' 公园 ' } })
  page.onOptionBInput({ detail: { value: '博物馆' } })
  page.submit()
  page.submit() // 连点防重复
  await sleep(20)

  assertEqual(mock.db().votes.length, before + 1, '只应创建一条')
  const created = mock.db().votes[0]
  assertEqual(created.question, '周末去哪玩？')
  assertEqual(created.description, '想听听大家的想法')
  assertEqual(created.option_a, '公园')
  assertEqual(created.option_b, '博物馆')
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
  page2.onDeadlineTap({ currentTarget: { dataset: { key: 'none' } } })
  page2.onQuestionInput({ detail: { value: '不设截止' } })
  page2.onOptionAInput({ detail: { value: '好' } })
  page2.onOptionBInput({ detail: { value: '不好' } })
  page2.submit()
  await sleep(20)
  const created2 = mock.db().votes[0]
  assertEqual(created2.ends_at, null, '不设截止应为 null')
  assertEqual(created2.description, '', '未填说明')

  // 今天 -> 当天 23:59:59
  const page3 = instantiate('pages/votes/create.js')
  page3.onLoad()
  page3.onDeadlineTap({ currentTarget: { dataset: { key: 'today' } } })
  page3.onQuestionInput({ detail: { value: '今天截止测试' } })
  page3.onOptionAInput({ detail: { value: '是' } })
  page3.onOptionBInput({ detail: { value: '否' } })
  const payload = page3.validate().payload
  assert(/^\d{4}-\d{2}-\d{2} 23:59:59$/.test(payload.ends_at), '今天截止格式：' + payload.ends_at)
  const today = new Date()
  const todayStr = today.getFullYear() + '-' + ('0' + (today.getMonth() + 1)).slice(-2) + '-' + ('0' + today.getDate()).slice(-2)
  assertEqual(payload.ends_at.slice(0, 10), todayStr)
})

/* 6. 详情加载、分组、高亮、颜色、可结束 */
check('详情页加载：两条大进度、A/B 颜色、成员分组、当前选择高亮与 can_close', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_1' })
  await sleep()
  const vote = page.data.vote
  assert(vote, '详情应有数据')
  assertEqual(page.data.loading, false)
  assertEqual(vote.question, '周末家庭聚餐吃什么？')
  assertEqual(vote.description, '本周六晚上，想听听大家的意见。')
  assertEqual(vote.statusText, '进行中')
  assertEqual(vote.creatorName, '陈小满')
  assert(vote.createdText.length === 16)
  assert(vote.endsAt.length === 16)
  assertEqual(vote.total, 3)
  assertEqual(vote.optionA.count, 2)
  assertEqual(vote.optionA.percentText, '66.7%')
  assertEqual(vote.optionA.barWidth, 67)
  assertEqual(vote.optionA.color, '#0E7490')
  assertEqual(vote.optionB.color, '#1F9AB7')
  assertEqual(vote.optionA.active, true, '已选 A 高亮')
  assertEqual(vote.optionB.active, false)
  assertDeep(vote.votersA, [{ member_id: 'm_dad', name: '陈小满' }, { member_id: 'm_mom', name: '林小青' }])
  assertDeep(vote.votersB, [{ member_id: 'm_girl', name: '陈一诺' }])
  assertEqual(vote.canClose, true, '发起人/管理员可结束')

  const missing = instantiate('pages/votes/detail.js')
  missing.onLoad({})
  await sleep()
  assertEqual(missing.data.loading, false)
  assert(missing.data.errorText.length > 0)
})

/* 7. 投票 / 改票 */
check('投票与改票：A -> 改投 B 覆盖票数不翻倍，百分比 50/50 后 25/75，轻提示', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_2' })
  await sleep()
  assertEqual(page.data.vote.myChoice, null, '未投票')
  assertEqual(page.data.vote.total, 3)
  assertEqual(page.data.vote.optionA.count, 1)
  assertEqual(page.data.vote.optionB.count, 2)

  tapOption(page, 'a')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已投票给 A')
  assertEqual(page.data.vote.myChoice, 'a')
  assertEqual(page.data.vote.total, 4)
  assertEqual(page.data.vote.optionA.count, 2)
  assertEqual(page.data.vote.optionB.count, 2)
  assertEqual(page.data.vote.optionA.percentText, '50.0%')
  assertEqual(page.data.vote.optionB.percentText, '50.0%')
  assertEqual(page.data.vote.optionA.active, true)
  assertEqual(page.data.vote.votersA.length, 2)
  assert(page.data.vote.votersA.some(function (v) { return v.member_id === 'm_dad' }))

  const toastCount = state.toasts.length
  tapOption(page, 'a')
  await sleep()
  assertEqual(state.toasts.length, toastCount, '重复点同一项不应再提交')
  assertEqual(page.data.vote.total, 4)

  tapOption(page, 'b')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '已改票为 B')
  assertEqual(page.data.vote.myChoice, 'b')
  assertEqual(page.data.vote.total, 4, '改票后总票数不翻倍')
  assertEqual(page.data.vote.optionA.count, 1)
  assertEqual(page.data.vote.optionB.count, 3)
  assertEqual(page.data.vote.optionA.percentText, '25.0%')
  assertEqual(page.data.vote.optionB.percentText, '75.0%')
  assertEqual(page.data.vote.optionA.active, false)
  assertEqual(page.data.vote.optionB.active, true)
  assertEqual(page.data.vote.votersA.length, 1)
  assertEqual(page.data.vote.votersB.length, 3)
  assertEqual(mock.db().votes.filter(function (v) { return v.id === 'v_2' })[0].ballots.m_dad, 'b')
})

/* 8. 0 票投票后一边 100% */
check('0 票投票：双 0.0%，投票后 100.0% 对 0.0%', async function () {
  resetState()
  const page = instantiate('pages/votes/detail.js')
  page.onLoad({ id: 'v_4' })
  await sleep()
  assertEqual(page.data.vote.total, 0)
  assertEqual(page.data.vote.optionA.percentText, '0.0%')
  assertEqual(page.data.vote.optionB.percentText, '0.0%')
  assertEqual(page.data.vote.votersA.length, 0)
  assertEqual(page.data.vote.votersB.length, 0)

  tapOption(page, 'b')
  await sleep()
  assertEqual(page.data.vote.total, 1)
  assertEqual(page.data.vote.optionA.percentText, '0.0%')
  assertEqual(page.data.vote.optionB.percentText, '100.0%')
  assertEqual(page.data.vote.optionB.barWidth, 100)
  assertEqual(page.data.vote.optionA.barWidth, 0)
  assertEqual(page.data.vote.votersB.length, 1)
  assertEqual(page.data.vote.myChoice, 'b')
})

/* 9. 已结束 / 过期只读 */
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
  tapOption(closedPage, 'b')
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
  assertEqual(expiredPage.data.vote.optionA.percentText, '100.0%')
  assertEqual(expiredPage.data.vote.optionB.percentText, '0.0%')
  tapOption(expiredPage, 'b')
  await sleep()
  assertEqual(state.toasts[state.toasts.length - 1], '投票已结束')
  assertEqual(mock.db().votes.filter(function (v) { return v.id === 'v_6' })[0].ballots.m_dad, 'a')
  assertEqual(expiredPage.data.vote.optionA.count, 4)
  assertEqual(expiredPage.data.vote.optionB.count, 0)
})

/* 10. 结束投票权限与二次确认 */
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

/* 11. 超长截断与 <1% */
check('超长文本截断与 <1% 百分比展示，详情保留全文', async function () {
  resetState()
  const longQ = '这是一个非常非常长的投票问题用来验证列表卡片是否会把超长文本截断避免撑破布局以及详情是否保留原文补充更多文字确保超过截断长度'
  const longA = '选项A非常非常非常非常非常非常非常非常非常长的名称'
  const longB = '选项B同样非常非常非常非常非常非常非常非常非常长的名称'
  const ballots = { m_dad: 'a' }
  for (let i = 0; i < 100; i++) ballots['ghost_' + i] = 'b'
  mock.db().votes.unshift({
    id: 'v_long',
    family_id: 'fam_home',
    question: longQ,
    description: '',
    option_a: longA,
    option_b: longB,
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
  assert(card.optionA.label.length <= 25 && card.optionA.label.slice(-1) === '…', '选项 A 应截断')
  assert(card.optionB.label.length <= 25 && card.optionB.label.slice(-1) === '…', '选项 B 应截断')
  assertEqual(card.optionA.percentText, '<1%', '1/101 应显示 <1%')
  assertEqual(card.optionB.percentText, '99.0%')
  assertEqual(card.total, 101)

  const detail = instantiate('pages/votes/detail.js')
  detail.onLoad({ id: 'v_long' })
  await sleep()
  assertEqual(detail.data.vote.question, longQ, '详情保留完整问题')
  assertEqual(detail.data.vote.optionA.label, longA, '详情保留完整选项')
  assertEqual(detail.data.vote.optionA.percentText, '<1%')
  assertEqual(detail.data.vote.votersB.length, 100)
})

/* 12. 单成员家庭 */
check('单成员家庭：一人投票后 100% 对 0%，成员分组正确', async function () {
  resetState()
  const db = mock.db()
  db.current_family_id = 'fam_parents'
  db.members.fam_parents = [
    { id: 'm_only', name: '王秀兰', role: 'member', role_label: '成员', color: '#EE46BC', initial: '秀' }
  ]
  db.user.nickname = '王秀兰'

  const created = await req.request('/votes', {
    method: 'POST',
    data: { question: '单成员家庭投票', option_a: '是', option_b: '否' }
  })
  const id = created.vote.id
  await req.request('/votes/' + id + '/ballot', { method: 'POST', data: { choice: 'a' } })
  const detail = instantiate('pages/votes/detail.js')
  detail.onLoad({ id: id })
  await sleep()
  const vote = detail.data.vote
  assertEqual(vote.total, 1)
  assertEqual(vote.optionA.count, 1)
  assertEqual(vote.optionB.count, 0)
  assertEqual(vote.optionA.percentText, '100.0%')
  assertEqual(vote.optionB.percentText, '0.0%')
  assertEqual(vote.myChoice, 'a')
  assertDeep(vote.votersA, [{ member_id: 'm_only', name: '王秀兰' }])
  assertDeep(vote.votersB, [])
  assertEqual(vote.canClose, true)
})

/* 13. 个人中心入口 */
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

/* 14. 网络失败 / mock 关闭静默降级 */
check('网络失败与 mock 关闭：列表/详情/发起静默降级不白屏并提示', async function () {
  resetState()
  req.setUseMock(false)
  state.failNetwork = true
  state.requests = []

  const listPage = instantiate('pages/votes/index.js')
  listPage.onLoad()
  await sleep(40)
  assertEqual(listPage.data.loading, false, '列表不能卡在 loading')
  assertEqual(listPage.data.list.length, 0)
  assert(listPage.data.emptyText.length > 0, '应展示空态文案')
  assert(listPage.data.hasMore === false)
  assert(state.toasts.some(function (t) { return t.indexOf('网络异常') >= 0 }), '网络失败提示')
  assert(state.requests.some(function (u) { return u && u.indexOf('/votes') >= 0 }), '应请求真实接口')

  const detailPage = instantiate('pages/votes/detail.js')
  detailPage.onLoad({ id: 'v_1' })
  await sleep(40)
  assertEqual(detailPage.data.loading, false)
  assertEqual(detailPage.data.vote, null)
  assert(detailPage.data.errorText.length > 0, '详情失败展示错误态')

  const createPage = instantiate('pages/votes/create.js')
  createPage.onLoad()
  createPage.onQuestionInput({ detail: { value: '断网测试' } })
  createPage.onOptionAInput({ detail: { value: 'A' } })
  createPage.onOptionBInput({ detail: { value: 'B' } })
  createPage.submit()
  await sleep(40)
  assertEqual(createPage.data.submitting, false, '失败后按钮可重试')
  assertEqual(createPage._submitting, false)

  const profilePage = instantiate('pages/profile/index.js')
  profilePage.onLoad()
  await sleep(40)
  assertEqual(profilePage.data.voteOpenCount, 0, '个人中心降级为 0')

  req.setUseMock(true)
  state.failNetwork = false
  mock.reset()
})

/* 15. 管理员可见发起入口 */
check('管理员权限：GET /votes 返回 can_create=true，列表页/我的页展示发起入口', async function () {
  resetState()
  mock.setRole('admin')
  const res = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 20 } })
  assert(Array.isArray(res.list), '应返回 list')
  assert(res.pagination && typeof res.pagination.total === 'number', '应返回 pagination')
  assertEqual(res.can_create, true, '管理员 can_create 应为 true')

  const listPage = instantiate('pages/votes/index.js')
  listPage.onLoad()
  await sleep()
  assertEqual(listPage.data.canCreate, true, '列表页管理员可发起')
  listPage.goCreate()
  assertEqual(state.navigations[state.navigations.length - 1], '/pages/votes/create', '管理员可从列表页进入创建页')

  // 空态下仍展示发起入口
  resetState()
  mock.setRole('admin')
  mock.db().votes = []
  const emptyPage = instantiate('pages/votes/index.js')
  emptyPage.onLoad()
  await sleep()
  assertEqual(emptyPage.data.emptyActionText, '发起投票', '管理员空态展示发起按钮')
  emptyPage.onEmptyAction()
  assertEqual(state.navigations[state.navigations.length - 1], '/pages/votes/create', '管理员空态按钮可进入创建页')

  const profilePage = instantiate('pages/profile/index.js')
  profilePage.onLoad()
  await sleep(40)
  assertEqual(profilePage.data.canCreate, true, '我的页管理员可发起')
  profilePage.goCreateVote()
  assertEqual(state.navigations[state.navigations.length - 1], '/pages/votes/create', '管理员可从我的页进入创建页')
})

/* 16. 普通成员不可见 + 创建页拦截 */
check('普通成员权限：列表页/我的页隐藏发起入口，直接进入创建页被拦截并返回', async function () {
  resetState()
  mock.setRole('member')
  assertEqual(mock.currentRole(), 'member', 'mock 身份切为普通成员')
  const res = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 20 } })
  assertEqual(res.can_create, false, '普通成员 can_create 应为 false')

  const listPage = instantiate('pages/votes/index.js')
  listPage.onLoad()
  await sleep()
  assertEqual(listPage.data.canCreate, false, '列表页普通成员不可发起')
  assertEqual(listPage.data.loading, false)
  assertEqual(listPage.data.list.length, 4, '列表仍可正常查看')
  state.navigations = []
  state.toasts = []
  listPage.goCreate()
  assertEqual(state.navigations.length, 0, '普通成员不能跳转创建页')
  assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票')

  // 空态不展示发起按钮
  mock.db().votes = []
  const emptyPage = instantiate('pages/votes/index.js')
  emptyPage.onLoad()
  await sleep()
  assertEqual(emptyPage.data.emptyActionText, '', '普通成员空态不展示发起按钮')
  state.navigations = []
  emptyPage.onEmptyAction()
  assertEqual(state.navigations.length, 0, '普通成员空态无跳转')

  const profilePage = instantiate('pages/profile/index.js')
  profilePage.onLoad()
  await sleep(40)
  assertEqual(profilePage.data.canCreate, false, '我的页普通成员不可发起')
  state.navigations = []
  profilePage.goCreateVote()
  assertEqual(state.navigations.length, 0, '我的页普通成员不能跳转创建页')

  // 直接进入创建页：提示并返回上一页，不能提交
  const before = mock.db().votes.length
  const createPage = instantiate('pages/votes/create.js')
  state.toasts = []
  state.navigations = []
  createPage.onLoad()
  await sleep(30)
  assertEqual(createPage.data.canCreate, false)
  assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票', '创建页拦截提示')
  assert(state.navigations.indexOf('back') >= 0, '创建页被拦截后返回上一页')
  createPage.onQuestionInput({ detail: { value: '成员越权发起' } })
  createPage.onOptionAInput({ detail: { value: 'A' } })
  createPage.onOptionBInput({ detail: { value: 'B' } })
  createPage.submit()
  await sleep(30)
  assertEqual(mock.db().votes.length, before, '被拦截的成员不能创建投票')

  // 切回管理员后恢复可发起
  mock.setRole('admin')
  const back = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 1 } })
  assertEqual(back.can_create, true, '切回管理员后恢复 can_create=true')
})

/* 17. can_create 缺失降级 */
check('can_create 缺失/请求失败：按不可发起处理，不报错、不白屏', async function () {
  resetState()
  const originalRequest = mock.request
  mock.request = function (options) {
    return originalRequest(options).then(function (res) {
      if (options && options.url === '/votes' && res && typeof res === 'object') {
        const copy = Object.assign({}, res)
        delete copy.can_create
        return copy
      }
      return res
    })
  }
  try {
    const raw = await req.request('/votes', { data: { status: 'open', page: 1, page_size: 20 } })
    assertEqual(typeof raw.can_create, 'undefined', '模拟老接口不返回 can_create')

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

    const profilePage = instantiate('pages/profile/index.js')
    profilePage.onLoad()
    await sleep(40)
    assertEqual(profilePage.data.canCreate, false, '我的页 can_create 缺失按不可发起处理')
    assertEqual(profilePage.data.voteOpenCount, 4, '我的页仍正常展示进行中数量')

    const createPage = instantiate('pages/votes/create.js')
    state.toasts = []
    state.navigations = []
    createPage.onLoad()
    await sleep(30)
    assertEqual(state.toasts[state.toasts.length - 1], '仅家庭管理员可发起投票', '创建页老接口降级拦截')
    assert(state.navigations.indexOf('back') >= 0, '创建页老接口降级返回上一页')
  } finally {
    mock.request = originalRequest
  }

  // 请求失败同样按不可发起处理
  resetState()
  req.setUseMock(false)
  state.failNetwork = true
  const failPage = instantiate('pages/votes/index.js')
  failPage.onLoad()
  await sleep(40)
  assertEqual(failPage.data.loading, false)
  assertEqual(failPage.data.canCreate, false, '请求失败按不可发起处理')
  assertEqual(failPage.data.emptyActionText, '', '请求失败不展示发起按钮')
  assert(failPage.data.emptyText.length > 0, '失败时仍展示空态不白屏')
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
