/**
 * 公告 HTML 处理工具
 * - htmlToNodes：把公告 HTML 转成 rich-text 可用的 nodes 数组
 * - htmlToText：去标签取纯文本，用于首页公告标题 / 摘要
 * rich-text 不继承页面样式，因此节点 style 里显式写字号、行高、颜色、段间距。
 */

const MAX_DEPTH = 50

const BASE_TEXT = 'font-size:15px;line-height:1.75;color:#3D434B;word-break:break-word;'

const STYLES = {
  p: 'margin:0 0 12px 0;' + BASE_TEXT,
  h1: 'margin:0 0 12px 0;font-size:20px;line-height:1.5;font-weight:600;color:#1F2329;word-break:break-word;',
  h2: 'margin:0 0 12px 0;font-size:18px;line-height:1.5;font-weight:600;color:#1F2329;word-break:break-word;',
  h3: 'margin:0 0 10px 0;font-size:16px;line-height:1.5;font-weight:600;color:#1F2329;word-break:break-word;',
  h4: 'margin:0 0 10px 0;font-size:15px;line-height:1.5;font-weight:600;color:#1F2329;word-break:break-word;',
  ul: 'margin:0 0 12px 0;padding-left:20px;' + BASE_TEXT,
  ol: 'margin:0 0 12px 0;padding-left:20px;' + BASE_TEXT,
  li: 'margin:0 0 6px 0;' + BASE_TEXT,
  strong: 'font-weight:600;color:#1F2329;',
  b: 'font-weight:600;color:#1F2329;',
  em: 'font-style:italic;',
  i: 'font-style:italic;',
  u: 'text-decoration:underline;',
  a: 'color:#0E7490;text-decoration:underline;word-break:break-all;',
  span: ''
}

const ALLOWED = {
  p: 1, br: 1, strong: 1, b: 1, em: 1, i: 1, u: 1,
  ul: 1, ol: 1, li: 1, h1: 1, h2: 1, h3: 1, h4: 1, span: 1, a: 1
}

const VOID_TAGS = {
  br: 1, img: 1, hr: 1, input: 1, meta: 1, link: 1,
  area: 1, base: 1, col: 1, embed: 1, param: 1, source: 1, track: 1, wbr: 1
}

const DROP_TAGS = {
  img: 1, script: 1, style: 1, template: 1, iframe: 1,
  object: 1, embed: 1, svg: 1, canvas: 1, video: 1, audio: 1
}

const NAMED_ENTITIES = {
  nbsp: ' ',
  amp: '&',
  lt: '<',
  gt: '>',
  quot: '"',
  apos: "'",
  hellip: '…',
  mdash: '—',
  ndash: '–',
  ldquo: '“',
  rdquo: '”',
  lsquo: '‘',
  rsquo: '’',
  middot: '·',
  bull: '•',
  times: '×',
  divide: '÷',
  copy: '©',
  reg: '®',
  trade: '™'
}

function decodeEntities (text) {
  return String(text == null ? '' : text).replace(/&(#x[0-9a-fA-F]+|#[0-9]+|[a-zA-Z][a-zA-Z0-9]+);/g, function (match, code) {
    if (code.charAt(0) === '#') {
      const hex = code.charAt(1).toLowerCase() === 'x'
      const num = parseInt(code.slice(hex ? 2 : 1), hex ? 16 : 10)
      if (!isFinite(num) || num <= 0 || num > 0x10ffff || (num >= 0xd800 && num <= 0xdfff)) return match
      try {
        return String.fromCodePoint(num)
      } catch (e) {
        return match
      }
    }
    const key = code.toLowerCase()
    return Object.prototype.hasOwnProperty.call(NAMED_ENTITIES, key) ? NAMED_ENTITIES[key] : match
  })
}

function parseAttrs (text) {
  const attrs = {}
  const re = /([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'=<>`]+)))?/g
  let match
  while ((match = re.exec(text || ''))) {
    const key = match[1].toLowerCase()
    const value = match[2] != null
      ? match[2]
      : match[3] != null
        ? match[3]
        : match[4] != null
          ? match[4]
          : ''
    attrs[key] = decodeEntities(value)
  }
  return attrs
}

/** 宽松 HTML 解析：自动闭合未闭合标签、忽略错位闭合标签 */
function parseHtml (input) {
  const html = typeof input === 'string' ? input : (input == null ? '' : String(input))
  const root = { type: 'root', children: [] }
  const stack = [root]
  let i = 0

  function current () {
    return stack[stack.length - 1]
  }

  function pushText (text) {
    if (!text) return
    const decoded = decodeEntities(text)
    if (!decoded) return
    current().children.push({ type: 'text', text: decoded })
  }

  while (i < html.length) {
    const lt = html.indexOf('<', i)
    if (lt < 0) {
      pushText(html.slice(i))
      break
    }
    if (lt > i) pushText(html.slice(i, lt))

    if (html.slice(lt, lt + 4) === '<!--') {
      const end = html.indexOf('-->', lt + 4)
      i = end < 0 ? html.length : end + 3
      continue
    }

    const next = html.charAt(lt + 1)
    if (next === '!' || next === '?') {
      const end = html.indexOf('>', lt + 2)
      i = end < 0 ? html.length : end + 1
      continue
    }
    if (!/[a-zA-Z/]/.test(next)) {
      pushText('<')
      i = lt + 1
      continue
    }

    let j = lt + 1
    let quote = ''
    while (j < html.length) {
      const ch = html.charAt(j)
      if (quote) {
        if (ch === quote) quote = ''
      } else if (ch === '"' || ch === "'") {
        quote = ch
      } else if (ch === '>') {
        break
      }
      j++
    }
    if (j >= html.length) {
      // 未闭合到标签结束的残缺片段直接丢弃，避免把标签字面量展示出来
      i = html.length
      break
    }

    const raw = html.slice(lt + 1, j)
    i = j + 1

    if (raw.charAt(0) === '/') {
      const name = raw.slice(1).trim().toLowerCase().split(/\s+/)[0]
      if (!name) continue
      let idx = -1
      for (let k = stack.length - 1; k >= 1; k--) {
        if (stack[k].name === name) {
          idx = k
          break
        }
      }
      if (idx >= 0) stack.length = idx
      continue
    }

    const selfClose = /\/\s*$/.test(raw)
    const body = selfClose ? raw.replace(/\/\s*$/, '') : raw
    const spaceIdx = body.search(/[\s/]/)
    const name = (spaceIdx >= 0 ? body.slice(0, spaceIdx) : body).toLowerCase()
    if (!name) continue
    const attrText = spaceIdx >= 0 ? body.slice(spaceIdx) : ''

    if (DROP_TAGS[name]) {
      if (!VOID_TAGS[name] && !selfClose) {
        const closeRe = new RegExp('<\\s*/\\s*' + name + '\\s*>', 'i')
        const rest = html.slice(i)
        const matched = closeRe.exec(rest)
        i = matched ? i + matched.index + matched[0].length : html.length
      }
      continue
    }

    if (name === 'br') {
      current().children.push({ type: 'element', name: 'br', attrs: {}, children: [] })
      continue
    }
    if (VOID_TAGS[name]) continue

    const node = {
      type: 'element',
      name: name,
      attrs: parseAttrs(attrText),
      children: []
    }
    current().children.push(node)
    if (!selfClose) stack.push(node)
  }

  return root
}

function cleanChildren (children) {
  const out = []
  ;(children || []).forEach(function (node) {
    if (!node) return
    if (node.type === 'text') {
      out.push(node)
      return
    }
    const name = node.name
    if (DROP_TAGS[name]) return
    const cleaned = cleanChildren(node.children)
    if (ALLOWED[name]) {
      out.push({
        type: 'element',
        name: name,
        attrs: node.attrs || {},
        children: cleaned
      })
    } else {
      // 其余标签剥离但保留其中文本
      for (let i = 0; i < cleaned.length; i++) out.push(cleaned[i])
    }
  })
  return out
}

function hasVisible (nodes) {
  if (!nodes || !nodes.length) return false
  for (let i = 0; i < nodes.length; i++) {
    const node = nodes[i]
    if (node.type === 'text') {
      if (String(node.text || '').trim() !== '') return true
    } else if (node.name === 'br') {
      continue
    } else if (hasVisible(node.children)) {
      return true
    }
  }
  return false
}

function safeHref (href) {
  const value = String(href || '').trim()
  if (/^https?:\/\//i.test(value)) return value
  return ''
}

function emitInline (children, depth, out) {
  if (depth > MAX_DEPTH) {
    // 嵌套过深时只保留文本，避免递归过深
    ;(children || []).forEach(function (node) {
      if (node.type === 'text') out.push({ type: 'text', text: node.text })
    })
    return
  }
  ;(children || []).forEach(function (node) {
    if (!node) return
    if (node.type === 'text') {
      const lines = String(node.text || '').replace(/\r\n?/g, '\n').split('\n')
      lines.forEach(function (line, idx) {
        if (idx > 0) out.push({ name: 'br', attrs: {} })
        if (line) out.push({ type: 'text', text: line })
      })
      return
    }
    const name = node.name
    if (name === 'br') {
      out.push({ name: 'br', attrs: {} })
      return
    }
    if (name === 'p' || name === 'li' || name === 'ul' || name === 'ol' || /^h[1-4]$/.test(name)) {
      // 行内标签里夹了块级标签时，降级为行内文本
      emitInline(node.children, depth + 1, out)
      return
    }
    const children = []
    emitInline(node.children, depth + 1, children)
    if (!children.length) return
    const attrs = {}
    if (STYLES[name]) attrs.style = STYLES[name]
    if (name === 'a') {
      const href = safeHref(node.attrs && node.attrs.href)
      if (href) attrs.href = href
    }
    out.push({ name: name, attrs: attrs, children: children })
  })
}

function emitBlock (el, out, depth) {
  const name = el.name
  if (name === 'p' || /^h[1-4]$/.test(name)) {
    const children = []
    emitInline(el.children, depth + 1, children)
    if (!hasVisible(children)) return
    out.push({
      name: name,
      attrs: { style: STYLES[name] },
      children: children
    })
    return
  }
  if (name === 'ul' || name === 'ol') {
    const items = []
    let inlineBuf = []
    function flush () {
      if (!inlineBuf.length) return
      const children = []
      emitInline(inlineBuf, depth + 1, children)
      inlineBuf = []
      if (hasVisible(children)) {
        items.push({ name: 'li', attrs: { style: STYLES.li }, children: children })
      }
    }
    ;(el.children || []).forEach(function (child) {
      if (child && child.type === 'element' && child.name === 'li') {
        flush()
        const children = []
        emitInline(child.children, depth + 1, children)
        if (hasVisible(children)) {
          items.push({ name: 'li', attrs: { style: STYLES.li }, children: children })
        }
      } else {
        inlineBuf.push(child)
      }
    })
    flush()
    if (items.length) {
      out.push({
        name: name,
        attrs: { style: STYLES[name] },
        children: items
      })
    }
    return
  }
  if (name === 'li') {
    const children = []
    emitInline(el.children, depth + 1, children)
    if (!hasVisible(children)) return
    out.push({
      name: 'ul',
      attrs: { style: STYLES.ul },
      children: [{ name: 'li', attrs: { style: STYLES.li }, children: children }]
    })
  }
}

function isBlock (node) {
  if (!node || node.type !== 'element') return false
  return node.name === 'p' || node.name === 'ul' || node.name === 'ol' || node.name === 'li' || /^h[1-4]$/.test(node.name)
}

/** HTML -> rich-text nodes 数组 */
function htmlToNodes (input) {
  try {
    const root = parseHtml(input)
    const children = cleanChildren(root.children)
    const nodes = []
    let inlineBuf = []

    function flushInline () {
      if (!inlineBuf.length) return
      const inlineNodes = []
      emitInline(inlineBuf, 1, inlineNodes)
      inlineBuf = []
      if (hasVisible(inlineNodes)) {
        nodes.push({
          name: 'p',
          attrs: { style: STYLES.p },
          children: inlineNodes
        })
      }
    }

    children.forEach(function (node) {
      if (isBlock(node)) {
        flushInline()
        emitBlock(node, nodes, 1)
        return
      }
      if (node.type === 'text') {
        const lines = String(node.text || '').replace(/\r\n?/g, '\n').split('\n')
        lines.forEach(function (line, idx) {
          if (idx > 0) flushInline()
          if (line) inlineBuf.push({ type: 'text', text: line })
        })
        return
      }
      if (node.type === 'element' && node.name === 'br') {
        flushInline()
        return
      }
      inlineBuf.push(node)
    })
    flushInline()
    return nodes
  } catch (e) {
    const text = htmlToText(input, false)
    if (!text) return []
    return [{
      name: 'p',
      attrs: { style: STYLES.p },
      children: [{ type: 'text', text: text }]
    }]
  }
}

function collectText (children, out) {
  ;(children || []).forEach(function (node) {
    if (!node) return
    if (node.type === 'text') {
      out.push(String(node.text || '').replace(/\u00a0/g, ' '))
      return
    }
    const name = node.name
    if (DROP_TAGS[name]) return
    if (name === 'br') {
      out.push('\n')
      return
    }
    const block = name === 'p' || name === 'li' || /^h[1-4]$/.test(name)
    if (block) out.push('\n')
    collectText(node.children, out)
    if (block) out.push('\n')
  })
}

/** 去标签取纯文本；singleLine=true 时压缩为一行，用于标题 / 摘要 */
function htmlToText (input, singleLine) {
  try {
    if (input == null) return ''
    const html = typeof input === 'string' ? input : String(input)
    if (!html) return ''
    const root = parseHtml(html)
    const out = []
    collectText(root.children, out)
    let text = out.join('').replace(/\u00a0/g, ' ')
    if (singleLine) {
      text = text.replace(/\s+/g, ' ').trim()
    } else {
      text = text.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim()
    }
    return text
  } catch (e) {
    return String(input == null ? '' : input).replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim()
  }
}

module.exports = {
  htmlToNodes,
  htmlToText,
  decodeEntities
}
