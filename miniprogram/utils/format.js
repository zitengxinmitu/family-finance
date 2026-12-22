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

function weekday (str) {
  return WEEK[parseDate(str).getDay()]
}

/** 金额分组：1234.5 -> '1,234.50' */
function money (value, opts) {
  const options = Object.assign({ decimals: 2 }, opts || {})
  let num = Number(value || 0)
  const negative = num < 0
  num = Math.abs(num)
  const fixed = num.toFixed(options.decimals)
  const parts = fixed.split('.')
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',')
  return (negative ? '-' : '') + parts.join('.')
}

/** 带符号金额：支出 -、收入 + */
function signedMoney (value, type) {
  const text = money(value)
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

/** 占比（整数百分比） */
function percent (part, total) {
  if (!total) return 0
  return Math.round((part / total) * 100)
}

/** 当前月份偏移：-1 表示上个月 */
function shiftMonth (key, offset) {
  const parts = String(key).split('-')
  const d = new Date(Number(parts[0]), Number(parts[1]) - 1 + offset, 1)
  return monthKey(d)
}

module.exports = {
  WEEK,
  dateStr,
  monthKey,
  parseDate,
  monthLabel,
  shortMonth,
  dayTitle,
  weekday,
  money,
  signedMoney,
  formatAmountInput,
  percent,
  shiftMonth
}
