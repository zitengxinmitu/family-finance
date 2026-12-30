/**
 * 通用格式化工具（金额、日期、月份）
 */

const WEEK = ['周日', '周一', '周二', '周三', '周四', '周五', '周六']

function pad2 (n) {
  return n < 10 ? '0' + n : '' + n
}

/** Date -> 'YYYY-MM-DD' */
function dateStr (d) {
  const date = d instanceof Date ? d : new Date(d)
  return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate())
}

/** Date -> 'YYYY-MM' */
function monthKey (d) {
  const date = d instanceof Date ? d : new Date(d || Date.now())
  return date.getFullYear() + '-' + pad2(date.getMonth() + 1)
}

/** 'YYYY-MM-DD' -> 本地 Date */
function parseDate (str) {
  if (!str) return new Date()
  const parts = String(str).split('-').map(Number)
  return new Date(parts[0], (parts[1] || 1) - 1, parts[2] || 1)
}

/** 'YYYY-MM' -> '2026年12月' */
function monthLabel (key) {
  if (!key) return ''
  const parts = String(key).split('-')
  return parts[0] + '年' + Number(parts[1]) + '月'
}

/** 'YYYY-MM' -> '12月' */
function shortMonth (key) {
  if (!key) return ''
  return Number(String(key).split('-')[1]) + '月'
}

/** 日期标题：今天 / 昨天 / 12月18日 周四 */
function dayTitle (str) {
  const today = dateStr(new Date())
  const d = parseDate(str)
  const yesterday = new Date()
  yesterday.setDate(yesterday.getDate() - 1)
  if (str === today) return '今天'
  if (str === dateStr(yesterday)) return '昨天'
  return (d.getMonth() + 1) + '月' + d.getDate() + '日 ' + WEEK[d.getDay()]
}

/** 流水分组标题：今天 · 12月23日 / 昨天 · 12月22日 / 12月18日 周四 */
function flowDayTitle (str) {
  const today = dateStr(new Date())
  const d = parseDate(str)
  const md = (d.getMonth() + 1) + '月' + d.getDate() + '日'
  const yesterday = new Date()
  yesterday.setDate(yesterday.getDate() - 1)
  if (str === today) return '今天 · ' + md
  if (str === dateStr(yesterday)) return '昨天 · ' + md
  return md + ' ' + WEEK[d.getDay()]
}

function weekday (str) {
  return WEEK[parseDate(str).getDay()]
}

/** 金额分组：1234.5 -> '1,234.50' */
function money (value, opts) {
  const options = Object.assign({ decimals: 2 }, opts || {})
  let num = Number(value)
  if (!isFinite(num)) num = 0
  const negative = num < 0
  num = Math.abs(num)
  const fixed = num.toFixed(options.decimals)
  const parts = fixed.split('.')
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  return (negative ? '-' : '') + parts.join('.')
}

/** 带币种金额：正数 '¥1,234.50'，负数 '-¥1,234.50' */
function yuan (value) {
  const num = Number(value)
  const safe = isFinite(num) ? num : 0
  return (safe < 0 ? '-¥' : '¥') + money(Math.abs(safe))
}

/** 带符号金额：支出 -¥、收入 +¥、转账 ¥ */
function signedMoney (value, type) {
  const text = '¥' + money(Math.abs(Number(value) || 0))
  if (type === 'expense') return '-' + text
  if (type === 'income') return '+' + text
  return text
}

/** 数字键盘输入整理：只保留数字与一个小数点，最多两位小数 */
function formatAmountInput (raw) {
  let text = String(raw == null ? '' : raw).replace(/[^\d.]/g, '')
  const firstDot = text.indexOf('.')
  if (firstDot >= 0) {
    text = text.slice(0, firstDot + 1) + text.slice(firstDot + 1).replace(/\./g, '')
    text = text.slice(0, firstDot + 3)
  }
  text = text.replace(/^0+(\d)/, '$1')
  if (text.length > 12) text = text.slice(0, 12)
  return text
}

/** 占比（整数百分比，用于进度条等宽度计算） */
function percent (part, total) {
  if (!total) return 0
  return Math.round((part / total) * 100)
}

/** 占比文案：保留 1 位小数，0 < 占比 < 1% 显示 '<1%' */
function percentText (part, total) {
  const p = Number(part) || 0
  const t = Number(total) || 0
  if (t <= 0 || p <= 0) return '0.0%'
  const value = (p / t) * 100
  if (value < 1) return '<1%'
  if (!isFinite(value)) return '0.0%'
  return value.toFixed(1) + '%'
}

/** 百分比数值文案：保留 1 位小数，0 < 值 < 1 显示 '<1%' */
function ratioText (value) {
  const num = Math.abs(Number(value) || 0)
  if (num > 0 && num < 1) return '<1%'
  return num.toFixed(1) + '%'
}

/** 当前月份偏移：-1 表示上个月 */
function shiftMonth (key, offset) {
  const parts = String(key).split('-')
  const d = new Date(Number(parts[0]), Number(parts[1]) - 1 + offset, 1)
  return monthKey(d)
}

/** 公告等场景的友好日期：2026年12月29日 23:24 */
function friendlyDateTime (value) {
  if (!value) return ''
  const raw = String(value)
  let d = new Date(raw.replace(' ', 'T'))
  if (isNaN(d.getTime())) {
    const head = raw.slice(0, 10)
    const parts = head.split('-')
    if (parts.length < 3) return raw
    d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))
  }
  if (isNaN(d.getTime())) return raw
  return d.getFullYear() + '年' + (d.getMonth() + 1) + '月' + d.getDate() + '日 ' +
    pad2(d.getHours()) + ':' + pad2(d.getMinutes())
}

module.exports = {
  WEEK,
  dateStr,
  monthKey,
  parseDate,
  monthLabel,
  shortMonth,
  dayTitle,
  flowDayTitle,
  weekday,
  money,
  yuan,
  signedMoney,
  formatAmountInput,
  percent,
  percentText,
  ratioText,
  shiftMonth,
  friendlyDateTime
}
