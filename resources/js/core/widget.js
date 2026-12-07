/*
 * Widget registry and render lifecycle.
 *
 * Register a widget class, auto-bound to [data-control="name"] on every ti:render:
 *
 *   ti.widget('table', Table)
 *   ti.widget('formWidget', FormWidget, {selector: '[data-control="form-widget"]'})
 *
 * Widget classes are constructed as new Class(element, options), where options merge
 * Class.DEFAULTS, the element's data-* attributes and any options passed in.
 *
 *   ti.widget.get(el, 'table')               // existing instance or undefined
 *   ti.widget.getOrCreate(el, 'table', {})   // instance, created if needed
 *
 * Run code on page load and after every AJAX partial update (replaces $(document).render):
 *
 *   ti.render(() => { ... })
 */
import {dataOptions, extend, ready, toElements} from './utils'
import {trigger} from './events'

const definitions = new Map()
const instances = new Map()
let hasRendered = false

export function widget(name, Class, config = {}) {
    const definition = {
        name,
        Class,
        selector: config.selector !== undefined ? config.selector : '[data-control="'+name+'"]',
        auto: config.auto !== false,
        jqueryName: config.jqueryName || name,
        dataKey: config.dataKey || 'ti.'+(config.jqueryName || name),
    }

    definitions.set(name, definition)
    if (!instances.has(name)) instances.set(name, new WeakMap())

    trigger(document, 'ti:widgetRegistered', {definition}, {bubbles: false, cancelable: false})

    if (hasRendered) initWidgets(name)

    return Class
}

widget.definitions = () => definitions

widget.definition = (name) => definitions.get(name)

widget.get = (element, name) => {
    const map = instances.get(name)
    const el = toElements(element)[0]

    return map && el ? map.get(el) : undefined
}

widget.getOrCreate = (element, name, options) => {
    const definition = definitions.get(name)
    if (!definition) throw new Error('Widget "'+name+'" is not registered.')

    const el = toElements(element)[0]
    if (!el) return undefined

    let instance = instances.get(name).get(el)
    if (!instance) {
        const merged = extend({}, definition.Class.DEFAULTS || {}, dataOptions(el), options || {})
        instance = new definition.Class(el, merged)
        instances.get(name).set(el, instance)
        trigger(el.isConnected ? el : document, 'ti:widgetCreated', {name, instance, definition, element: el}, {cancelable: false})
    }

    return instance
}

/**
 * Removes the stored instance for an element (call from a widget's dispose()).
 */
widget.forget = (element, name) => {
    const map = instances.get(name)
    const el = toElements(element)[0]
    if (map && el) map.delete(el)
}

export function initWidgets(name, root = document) {
    const names = name ? [name] : Array.from(definitions.keys())

    names.forEach((n) => {
        const definition = definitions.get(n)
        if (!definition || !definition.auto || !definition.selector) return
        toElements(definition.selector, root).forEach((el) => {
            // One failing widget must not stop the others from initialising
            try {
                widget.getOrCreate(el, n)
            } catch (e) {
                console.error('Failed to initialise widget "'+n+'"', el, e)
            }
        })
    })
}

/**
 * Registers a callback for the ti:render event (DOM ready + after each AJAX update).
 */
export function render(callback) {
    document.addEventListener('ti:render', callback)
}

/**
 * Re-runs widget initialisation and ti:render callbacks (replaces $(document).trigger('render')).
 */
render.trigger = () => dispatchRender()

function dispatchRender() {
    hasRendered = true
    initWidgets()
    trigger(document, 'ti:render', {}, {cancelable: false})
}

ready(dispatchRender)
window.addEventListener('ti:ajaxUpdateComplete', dispatchRender)
