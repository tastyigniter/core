/*
 * Event helpers: delegated listeners with namespaces, and CustomEvent dispatch.
 *
 * ti.on(document, 'click.myns', 'a[data-foo]', (event, el) => {})
 * ti.off(document, '.myns')
 * const event = ti.trigger(el, 'ti:ajaxSetup', {context})
 * if (event.defaultPrevented) return
 */
import {toElements} from './utils'

const listeners = new WeakMap()

// Only well-known DOM event names may carry a ".namespace" suffix, so that dotted custom
// event names (e.g. "show.bs.modal", "ti.triggerOn.update") are kept intact.
const NATIVE_EVENTS = /^(click|dblclick|mousedown|mouseup|mouseover|mouseout|mouseenter|mouseleave|mousemove|keydown|keyup|keypress|input|change|submit|focus|blur|focusin|focusout|scroll|resize|load|unload|paste|dragstart|dragend|dragover|drop|touchstart|touchend|touchmove|contextmenu|wheel)\./

function isNamespaced(type) {
    return NATIVE_EVENTS.test(type)
}

function splitType(type) {
    if (isNamespaced(type)) {
        const index = type.indexOf('.')
        return {name: type.slice(0, index), namespace: type.slice(index+1)}
    }
    if (type.charAt(0) === '.') return {name: '', namespace: type.slice(1)}

    return {name: type, namespace: ''}
}

export function on(target, types, selector, handler, options) {
    if (typeof selector === 'function') {
        options = handler
        handler = selector
        selector = null
    }

    toElements(target).forEach((el) => {
        const list = listeners.get(el) || []
        listeners.set(el, list)

        types.split(/\s+/).filter(Boolean).map(splitType).forEach(({name, namespace}) => {
            const wrapped = function (event) {
                if (!selector) {
                    return handler.call(el, event, el)
                }

                let node = event.target instanceof Element ? event.target : event.target && event.target.parentElement
                while (node && node !== el) {
                    if (node.matches(selector)) {
                        const result = handler.call(node, event, node)
                        if (result === false) {
                            event.preventDefault()
                            event.stopPropagation()
                        }
                        if (event.cancelBubble) break
                    }
                    node = node.parentElement
                }
            }

            const entry = {name, namespace, selector, handler, wrapped, options}
            list.push(entry)
            el.addEventListener(name, wrapped, options)
        })
    })
}

export function one(target, types, selector, handler) {
    if (typeof selector === 'function') {
        handler = selector
        selector = null
    }

    const once = function (event, el) {
        off(target, types, selector, once)
        return handler.call(this, event, el)
    }

    on(target, types, selector, once)
}

export function off(target, types, selector, handler) {
    if (typeof selector === 'function') {
        handler = selector
        selector = undefined
    }

    toElements(target).forEach((el) => {
        const list = listeners.get(el)
        if (!list) return

        const specs = types ? types.split(/\s+/).filter(Boolean).map(splitType) : [{name: '', namespace: ''}]
        specs.forEach(({name, namespace}) => {
            for (let i = list.length-1; i >= 0; i--) {
                const entry = list[i]
                if (name && entry.name !== name) continue
                if (namespace && entry.namespace !== namespace) continue
                if (selector !== undefined && entry.selector !== selector) continue
                if (handler && entry.handler !== handler) continue
                el.removeEventListener(entry.name, entry.wrapped, entry.options)
                list.splice(i, 1)
            }
        })
    })
}

/**
 * Dispatches a bubbling, cancelable CustomEvent and returns it.
 */
export function trigger(target, name, detail = {}, options = {}) {
    const event = new CustomEvent(name, Object.assign({bubbles: true, cancelable: true, detail}, options))
    const el = target === window || target === document || target instanceof EventTarget ? target : toElements(target)[0]
    if (el) el.dispatchEvent(event)

    return event
}
