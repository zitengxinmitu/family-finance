/**
 * 单一主色（#0E7490）的深浅阶
 * 用于分类图标、分类占比环形图、图例等，避免七彩色噪音。
 * 色值与 app.wxss 中的 .tint-0 ~ .tint-7 保持一致。
 */

const TINT_COLORS = [
  '#0A4F63',
  '#0C5A71',
  '#0D657F',
  '#0E708A',
  '#0E7490',
  '#12819C',
  '#188DA9',
  '#1F9AB7'
]

function hashKey (key) {
  const str = String(key == null ? '' : key)
  let hash = 0
  for (let i = 0; i < str.length; i++) {
    hash = (hash * 31 + str.charCodeAt(i)) >>> 0
  }
  return hash
}

function tintIndex (key) {
  return hashKey(key) % TINT_COLORS.length
}

function tintColor (key) {
  return TINT_COLORS[tintIndex(key)]
}

function tintClass (key, missing) {
  if (missing) return 'tint-muted'
  return 'tint-' + tintIndex(key)
}

module.exports = {
  TINT_COLORS,
  tintIndex,
  tintColor,
  tintClass
}
