/**
 * 网络请求层
 * - 统一前缀 baseUrl + /api/v1
 * - Bearer token 鉴权，401 时用 wx.login 静默重登并自动重试一次
 * - useMock 为 true 时走本地 mock 数据层，路径与真实接口一致
 * - token 只存在 Storage，不写死在代码里
 */

const config = require('../config/config')
const mock = require('../mock/index')

const TOKEN_KEY = 'ff_token'
const USE_MOCK_KEY = 'ff_use_mock'

let loginPromise = null

function useMock () {
  const override = wx.getStorageSync(USE_MOCK_KEY)
  if (override === '' || override === null || override === undefined) return !!config.useMock
  return !!override
}

function setUseMock (value) {
  wx.setStorageSync(USE_MOCK_KEY, !!value)
}

function runtimeConfig () {
  return {
    baseUrl: config.baseUrl,
    timeout: config.timeout,
    mockDelay: config.mockDelay
  }
}

function getToken () {
  return wx.getStorageSync(TOKEN_KEY) || ''
}

function setToken (token) {
  if (token) wx.setStorageSync(TOKEN_KEY, token)
  else wx.removeStorageSync(TOKEN_KEY)
}

function makeError (message, code) {
  const error = new Error(message || '请求失败')
  error.code = code || 0
  return error
}

/** 从 Laravel 常见响应结构中取出业务数据 */
function unwrap (body) {
  if (body && typeof body === 'object' && body.data !== undefined && (body.code !== undefined || body.message !== undefined)) {
    return body.data
  }
  return body
}

function hasChinese (text) {
  return /[\u4e00-\u9fa5]/.test(String(text || ''))
}

function errorMessage (body, statusCode) {
  if (body && typeof body === 'object') {
    const message = body.message || body.error
    if (message) {
      // 后端框架默认英文提示不直接展示给用户
      if (hasChinese(message)) return message
      if (statusCode === 403 || /unauthorized/i.test(String(message))) {
        return '没有权限执行该操作'
      }
    }
  }
  if (statusCode === 403) return '没有权限执行该操作'
  if (statusCode === 404) return '数据不存在'
  if (statusCode === 422) return '提交内容有误'
  if (statusCode >= 500) return '服务器开小差了，请稍后再试'
  return '请求失败(' + statusCode + ')'
}

/** 真实环境下用 wx.login 换 token */
function wxLogin () {
  return new Promise(function (resolve, reject) {
    wx.login({
      success: function (res) {
        if (!res.code) {
          reject(makeError('微信登录失败，请重试'))
          return
        }
        wx.request({
          url: runtimeConfig().baseUrl + '/auth/login',
          method: 'POST',
          data: { code: res.code },
          timeout: runtimeConfig().timeout,
          header: { 'content-type': 'application/json' },
          success: function (r) {
            const data = unwrap(r.data)
            if (r.statusCode >= 200 && r.statusCode < 300 && data && data.token) {
              setToken(data.token)
              resolve(data)
            } else {
              reject(makeError(errorMessage(r.data, r.statusCode), r.statusCode))
            }
          },
          fail: function () {
            reject(makeError('网络异常，请检查网络后重试'))
          }
        })
      },
      fail: function () {
        reject(makeError('微信登录失败，请重试'))
      }
    })
  })
}

/** 登录（并发去重） */
function login () {
  if (loginPromise) return loginPromise
  let task
  if (useMock()) {
    task = mock.request({ url: '/auth/login', method: 'POST', data: {}, delay: 120 }).then(function (data) {
      setToken(data.token)
      return data
    })
  } else if (getToken()) {
    // 已有 token（含本地联调注入）时先校验复用，失效则清掉重新走 wx.login
    task = request('/me', { retried: true }).then(function (me) {
      return { token: getToken(), user: me, families: (me && me.families) || [] }
    }, function (err) {
      if (err && err.code === 401) {
        setToken('')
        return wxLogin()
      }
      throw err
    })
  } else {
    task = wxLogin()
  }
  loginPromise = task.then(function (data) {
    loginPromise = null
    return data
  }, function (err) {
    loginPromise = null
    throw err
  })
  return loginPromise
}

function logout () {
  setToken('')
}

function buildQuery (data) {
  const parts = []
  Object.keys(data || {}).forEach(function (key) {
    const value = data[key]
    if (value === undefined || value === null || value === '') return
    parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value))
  })
  return parts.join('&')
}

/**
 * 发起请求
 * @param {string} path 形如 /transactions，不含 baseUrl
 * @param {object} options { method, data, retried }
 */
function request (path, options) {
  const opts = options || {}
  const method = (opts.method || 'GET').toUpperCase()
  const data = opts.data || {}

  if (useMock()) {
    return mock.request({ url: path, method: method, data: data, delay: opts.delay == null ? runtimeConfig().mockDelay : opts.delay }).then(function (res) {
      return res
    }, function (err) {
      throw makeError((err && err.message) || '请求失败', (err && err.code) || 0)
    })
  }

  const cfg = runtimeConfig()
  let url = cfg.baseUrl + path
  let payload = data
  if (method === 'GET') {
    const qs = buildQuery(data)
    if (qs) url += (url.indexOf('?') >= 0 ? '&' : '?') + qs
    payload = undefined
  }

  return new Promise(function (resolve, reject) {
    wx.request({
      url: url,
      method: method,
      data: payload,
      timeout: cfg.timeout,
      header: Object.assign(
        { 'content-type': 'application/json' },
        getToken() ? { Authorization: 'Bearer ' + getToken() } : {}
      ),
      success: function (res) {
        if (res.statusCode === 401 && !opts.retried) {
          // token 失效：静默重登后重试一次
          login().then(function () {
            request(path, Object.assign({}, opts, { retried: true })).then(resolve, reject)
          }, function (err) {
            reject(err)
          })
          return
        }
        if (res.statusCode >= 200 && res.statusCode < 300) {
          resolve(unwrap(res.data))
          return
        }
        reject(makeError(errorMessage(res.data, res.statusCode), res.statusCode))
      },
      fail: function () {
        reject(makeError('网络异常，请检查网络后重试'))
      }
    })
  })
}

/** 上传附件（票据/小票） */
function upload (filePath, formData) {
  const data = formData || {}
  if (useMock()) {
    return mock.request({ url: '/uploads', method: 'POST', data: data, delay: 400 }).then(function (res) {
      return Object.assign({}, res, { local_path: filePath })
    })
  }
  return new Promise(function (resolve, reject) {
    wx.uploadFile({
      url: runtimeConfig().baseUrl + '/uploads',
      filePath: filePath,
      name: 'file',
      formData: data,
      header: getToken() ? { Authorization: 'Bearer ' + getToken() } : {},
      success: function (res) {
        let body = res.data
        try {
          body = JSON.parse(res.data)
        } catch (e) {
          // 非 JSON 响应按原样处理
        }
        if (res.statusCode >= 200 && res.statusCode < 300) {
          const payload = unwrap(body)
          resolve(Object.assign({}, payload, { local_path: filePath }))
        } else {
          reject(makeError(errorMessage(body, res.statusCode), res.statusCode))
        }
      },
      fail: function () {
        reject(makeError('图片上传失败，请重试'))
      }
    })
  })
}

function toastError (err) {
  const message = (err && err.message) || '操作失败'
  wx.showToast({ title: message, icon: 'none', duration: 2000 })
}

module.exports = {
  request,
  upload,
  login,
  logout,
  getToken,
  setToken,
  useMock,
  setUseMock,
  toastError,
  config
}
