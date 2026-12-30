/**
 * 真实接口字段适配：金额（分 -> 元）、流水展示字段兜底、报表金额读取
 */

function centsToYuan (value) {
  const num = Number(value)
  return isFinite(num) ? num / 100 : 0
}

/** 报表字段兼容：优先读取 *_cents，缺失时回退旧字段（元） */
function reportYuan (report, key) {
  const source = report || {}
  if (source[key + '_cents'] != null) return centsToYuan(source[key + '_cents'])
  return Number(source[key]) || 0
}

/**
 * 把后端流水（amount_cents / occurred_at / category_name 等）整理为页面可直接渲染的结构。
 * 同时保留原始字段，编辑时可直接回传。
 */
function normalizeTransaction (raw) {
  const t = raw || {}
  const isTransfer = t.type === 'transfer'
  const categoryName = t.category_name || (isTransfer ? '转账' : '未分类')
  const occurred = t.occurred_at || t.date || t.created_at || ''
  const date = t.date ? String(t.date).slice(0, 10) : (occurred ? String(occurred).slice(0, 10) : '')
  const amount = t.amount_cents != null ? centsToYuan(t.amount_cents) : (Number(t.amount) || 0)
  const attachments = (Array.isArray(t.attachments) ? t.attachments : []).map(function (item) {
    if (typeof item === 'string') return { url: item, local_path: '', file_id: null }
    const a = item || {}
    return Object.assign({}, a, {
      url: a.url || '',
      file_id: a.file_id != null ? a.file_id : (a.id != null ? a.id : null)
    })
  })
  return Object.assign({}, t, {
    amount: amount,
    date: date,
    occurred_at: occurred,
    category_name: categoryName,
    category_icon: t.category_icon || String(categoryName).slice(0, 1),
    member_name: t.member_name || '',
    account_name: t.account_name || '',
    to_account_name: t.to_account_name || '',
    category_missing: t.category_missing != null
      ? !!t.category_missing
      : (!isTransfer && (t.category_id == null || t.category_id === '')),
    attachments: attachments
  })
}

module.exports = {
  centsToYuan,
  reportYuan,
  normalizeTransaction
}
