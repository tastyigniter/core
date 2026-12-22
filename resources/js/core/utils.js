/*
 * Core DOM and data helpers used across the admin JavaScript.
 *
 * Exposed as ti.utils.*
 */

const rbrace = /^(?:\{[\w\W]*\}|\[[\w\W]*\])$/

/**
 * Converts a data-* attribute string to a typed value, using the same rules as jQuery's .data():
 * "true"/"false"/"null" → booleans/null, numeric strings → numbers, JSON-looking strings → parsed JSON.
 */
export function parseDataValue(value) {
    if (value === 'true') return true
    if (value === 'false') return false
    if (value === 'null') return null
    if (value === +value+'') return +value
    if (rbrace.test(value)) {
        try {
            return JSON.parse(value)
        } catch (e) {
            return value
        }
    }

    return value
}

/**
 * Returns all data-* attributes of an element as a camelCased, typed object (like jQuery's $(el).data()).
 */
export function dataOptions(element) {
    const options = {}
    if (!element || !element.dataset) return options

    Object.keys(element.dataset).forEach((key) => {
        options[key] = parseDataValue(element.dataset[key])
    })

    return options
}

/**
 * Returns a single typed data-* value, accepting either 'request-data' or 'requestData'.
 */
export function data(element, key) {
    if (!element || !element.dataset) return undefined
    const camelKey = key.replace(/-([a-z])/g, (m, c) => c.toUpperCase())
    const value = element.dataset[camelKey]

    return value === undefined ? undefined : parseDataValue(value)
}

export function isPlainObject(obj) {
    if (!obj || Object.prototype.toString.call(obj) !== '[object Object]') return false
    const proto = Object.getPrototypeOf(obj)

    return proto === null || proto === Object.prototype
}

/**
 * Merges objects into the target. Pass true as the first argument for a deep merge (like $.extend(true, ...)).
 */
export function extend(...args) {
    let deep = false
    if (typeof args[0] === 'boolean') deep = args.shift()
    const target = args.shift() || {}

    args.forEach((source) => {
        if (!source) return
        Object.keys(source).forEach((key) => {
            const value = source[key]
            if (value === undefined) return
            if (deep && (isPlainObject(value) || Array.isArray(value))) {
                const base = target[key]
                const clone = Array.isArray(value)
                    ? (Array.isArray(base) ? base : [])
                    : (isPlainObject(base) ? base : {})
                target[key] = extend(true, clone, value)
            } else {
                target[key] = value
            }
        })
    })

    return target
}

/**
 * Resolves a selector, element, NodeList or array to an array of elements.
 */
export function toElements(target, context) {
    if (!target) return []
    if (typeof target === 'string') return Array.from((context || document).querySelectorAll(target))
    if (target instanceof Element || target === document || target === window) return [target]
    if (typeof target.length === 'number') return Array.from(target)

    return []
}

export function toElement(target, context) {
    return toElements(target, context)[0] || null
}

export function isVisible(el) {
    return !!(el && (el.offsetWidth || el.offsetHeight || el.getClientRects().length))
}

export function ready(callback) {
    if (document.readyState !== 'loading') {
        callback()
    } else {
        document.addEventListener('DOMContentLoaded', callback, {once: true})
    }
}

/**
 * Serializes an object to a query string, using the same bracket notation as jQuery's $.param().
 */
export function param(obj, prefix) {
    const parts = []
    const add = (key, value) => {
        if (typeof value === 'function') value = value()
        parts.push(encodeURIComponent(key)+'='+encodeURIComponent(value === null || value === undefined ? '' : value))
    }

    const build = (key, value) => {
        if (Array.isArray(value)) {
            value.forEach((v, i) => {
                build(key+'['+(typeof v === 'object' && v !== null ? i : '')+']', v)
            })
        } else if (value !== null && typeof value === 'object') {
            Object.keys(value).forEach((k) => build(key+'['+k+']', value[k]))
        } else {
            add(key, value)
        }
    }

    Object.keys(obj || {}).forEach((key) => build(prefix ? prefix+'['+key+']' : key, obj[key]))

    return parts.join('&').replace(/%20/g, '+')
}

/**
 * Serializes a form's successful controls to a query string, matching jQuery's $(form).serialize().
 */
export function serializeForm(form) {
    if (!form) return ''

    return Array.from(new FormData(form).entries())
        .filter(([, value]) => typeof value === 'string')
        .map(([key, value]) => encodeURIComponent(key)+'='+encodeURIComponent(value.replace(/\r?\n/g, '\r\n')))
        .join('&')
        .replace(/%20/g, '+')
}

/**
 * Parses an HTML string into a DocumentFragment.
 */
export function parseHTML(html) {
    const template = document.createElement('template')
    template.innerHTML = html === null || html === undefined ? '' : String(html).trim()

    return template.content
}

/**
 * Re-creates <script> elements inside container so the browser executes them, in document order.
 * innerHTML/insertAdjacentHTML do not run scripts, unlike jQuery's .html()/.append().
 * Returns a Promise resolved once every script has run.
 */
const isExecutableScript = (s) => !s.type || /^(text|application)\/(javascript|ecmascript)$|^module$/i.test(s.type)

function runScript(oldScript) {
    return new Promise((resolve) => {
        const script = document.createElement('script')
        Array.from(oldScript.attributes).forEach((attr) => script.setAttribute(attr.name, attr.value))
        if (oldScript.src) {
            script.addEventListener('load', resolve)
            script.addEventListener('error', resolve)
        } else {
            script.textContent = oldScript.textContent
        }
        oldScript.replaceWith(script)
        if (!oldScript.src) resolve()
    })
}

export function executeScripts(container) {
    const scripts = container.tagName === 'SCRIPT'
        ? [container]
        : Array.from(container.querySelectorAll('script'))

    return scripts.filter(isExecutableScript)
        .reduce((chain, oldScript) => chain.then(() => runScript(oldScript)), Promise.resolve())
}

/**
 * Inserts HTML relative to an element and executes any scripts it contains.
 * mode: 'html' (replace contents), 'append', 'prepend', 'replace' (replace element).
 * Returns the affected element(s).
 */
export function insertHTML(element, html, mode = 'html') {
    const fragment = parseHTML(html)
    const nodes = Array.from(fragment.childNodes)

    switch (mode) {
        case 'append':
            element.append(fragment)
            break
        case 'prepend':
            element.prepend(fragment)
            break
        case 'replace':
            element.replaceWith(fragment)
            break
        default:
            element.replaceChildren(fragment)
    }

    nodes.filter((node) => node.nodeType === 1)
        .reduce((chain, node) => chain.then(() => executeScripts(node)), Promise.resolve())

    return mode === 'replace' ? nodes.filter((n) => n.nodeType === 1) : [element]
}

/**
 * Evaluates the JS object-literal syntax used in data-request-data / data-request-update attributes,
 * e.g. "foo: 'bar', baz: 1".
 */
export function stringToObj(name, value) {
    if (value === undefined || value === null) value = ''
    if (typeof value === 'object') return value

    try {
        return JSON.parse(JSON.stringify(new Function('return ({'+value+'})')()))
    } catch (e) {
        throw new Error('Error parsing the '+name+' attribute value. '+e)
    }
}

export function debounce(fn, wait) {
    let timer
    return function (...args) {
        clearTimeout(timer)
        timer = setTimeout(() => fn.apply(this, args), wait)
    }
}

/**
 * Element offset relative to the document (like jQuery's .offset()).
 */
export function offset(el) {
    const rect = el.getBoundingClientRect()

    return {top: rect.top+window.scrollY, left: rect.left+window.scrollX}
}

/**
 * Show/hide helpers mirroring jQuery's .show()/.hide()/.toggle() for display toggling.
 */
export function show(el) {
    toElements(el).forEach((e) => {
        e.style.display = ''
        if (getComputedStyle(e).display === 'none') e.style.display = 'block'
    })
}

export function hide(el) {
    toElements(el).forEach((e) => e.style.display = 'none')
}

export function toggle(el, state) {
    toElements(el).forEach((e) => {
        const visible = state === undefined ? getComputedStyle(e).display === 'none' : state
        visible ? show(e) : hide(e)
    })
}
