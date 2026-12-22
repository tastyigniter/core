/*
 * jQuery compatibility layer for the vanilla TastyIgniter admin JavaScript.
 *
 * Loads jQuery and maps the former jQuery APIs onto window.ti, so extensions and themes
 * written against the jQuery version keep working:
 *
 *   $.ti.*                          → window.ti (same object)
 *   $.request() / $(el).request()   → ti.request(), returning a jQuery promise
 *   $(document).render(fn)          → ti:render
 *   $(el).on('ajaxSetup', fn)       → ti:ajaxSetup (and the other ajax* events), with positional args
 *   $.fn.<widget>()                 → ti.widget registry (e.g. $(el).selectList('setChoices', [...]))
 *   $(el).data('ti.<widget>')       → widget instance
 *
 * Loaded after app.js when config('igniter-system.loadJqueryCompat') is enabled.
 */
const jQuery = window.jQuery || require('jquery')
window.$ = window.jQuery = jQuery

const ti = window.ti
if (!ti) throw new Error('jquery-compat.js must be loaded after the TastyIgniter app.js.')

ti.compat = {enabled: true, jQuery}

// $.ti namespace is the same object as window.ti
jQuery.ti = ti

/*
 * Ensure the CSRF token is added to all jQuery AJAX requests.
 */
jQuery.ajaxPrefilter(function (options) {
    const token = jQuery('meta[name="csrf-token"]').attr('content')

    if (token) {
        if (!options.headers) options.headers = {}
        options.headers['X-CSRF-TOKEN'] = token
    }

    // Headers registered by vanilla code (e.g. the record editor request data)
    ti.request.headerProviders.forEach((provider) => {
        const headers = provider()
        if (headers) options.headers = Object.assign(options.headers || {}, headers)
    })
})

// EVENTS
// ==============

/*
 * Maps the former jQuery event names to the native ti: events. jQuery handlers bound with
 * $(el).on('ajaxDone', fn) receive (event, ...args) in the old positional order.
 */
const alwaysArgs = (d) => d.status === 'success'
    ? [d.context, d.data, d.status, d.response]
    : [d.context, d.response, d.status, d.error]

const AJAX_EVENTS = {
    ajaxSetup: (d) => [d.context],
    ajaxBeforeSend: (d) => [d.context],
    ajaxPromise: (d) => [d.context],
    ajaxBeforeUpdate: (d) => [d.context, d.data, d.status, d.response],
    ajaxBeforeReplace: () => [],
    ajaxUpdate: (d) => [d.context, d.data, d.status, d.response],
    ajaxUpdateComplete: (d) => [d.context, d.data, d.status, d.response],
    ajaxSuccess: (d) => [d.context, d.data, d.status, d.response],
    ajaxError: (d) => [d.context, d.status, d.response],
    ajaxComplete: (d) => [d.context, d.response, d.status],
    ajaxDone: (d) => [d.context, d.data, d.status, d.response],
    ajaxFail: (d) => [d.context, d.status, d.response],
    ajaxAlways: alwaysArgs,
    ajaxValidation: (d) => [d.context, d.message, d.fields],
    ajaxInvalidField: (d) => [d.element, d.fieldName, d.fieldMessages, d.isFirstInvalidField],
    ajaxErrorMessage: (d) => [d.message],
    ajaxConfirmMessage: (d) => [d.message],
    render: () => [],
}

const nativeDetail = (event) => {
    const original = event.originalEvent
    return original && original.detail && typeof original.detail === 'object' && original.type && original.type.indexOf('ti:') === 0
        ? original.detail
        : null
}

Object.keys(AJAX_EVENTS).forEach((name) => {
    const nativeName = 'ti:'+name
    jQuery.event.special[name] = {
        bindType: nativeName,
        delegateType: nativeName,
        handle(event, ...rest) {
            const handleObj = event.handleObj
            const detail = nativeDetail(event)
            const args = detail
                ? (Array.isArray(detail.args) ? detail.args : AJAX_EVENTS[name](detail))
                : rest

            // ajaxConfirmMessage: a handler returning a value takes over; resolving event.promise confirms
            if (name === 'ajaxConfirmMessage' && detail) {
                event.promise = jQuery.Deferred()
                event.promise.done(() => detail.confirm())
            }

            const type = event.type
            event.type = handleObj.origType
            const result = handleObj.handler.apply(this, [event, ...args])
            event.type = type

            if (name === 'ajaxConfirmMessage' && detail && result !== undefined) {
                event.originalEvent.preventDefault()
            }

            return result
        },
    }
})

// Forward jQuery.trigger('ajax*') calls (from old code) to the native ti: events, so vanilla listeners see them too
Object.keys(AJAX_EVENTS).forEach((name) => {
    // jQuery calls special.trigger.apply(elem, [event, ...data])
    jQuery.event.special[name].trigger = function (event, ...data) {
        // Only forward when triggered from jQuery (not when jQuery is dispatching a native event)
        if (event.originalEvent) return
        // $(document).trigger('render') re-runs widget initialisation as well as ti:render callbacks
        if (name === 'render') {
            ti.render.trigger()
            return false
        }
        // Leave jQuery's own global $.ajax events (ajaxSuccess, ajaxError, ...) alone
        if (data[0] && typeof data[0].getAllResponseHeaders === 'function') return
        const target = this === window || this === document || this.nodeType === 1 ? this : null
        if (!target) return
        const detail = {context: data[0], args: data}
        const nativeEvent = ti.trigger(target, 'ti:'+name, detail)
        if (nativeEvent.defaultPrevented) event.preventDefault()

        // The native dispatch already ran the jQuery handlers (they are bound to the ti: event)
        return false
    }
})

// $(document).render(fn)
jQuery.fn.render = function (callback) {
    jQuery(document).on('render', callback)
}

/*
 * Widget events: native ti:<widget>.<action> events are re-triggered as the former jQuery events.
 * [native name, jQuery name, detail → args]
 */
const WIDGET_EVENTS = [
    ['ti:triggerapi.hide', 'hide.ti.triggerapi', (d) => [d.state]],
    ['ti:triggerapi.disable', 'disable.ti.triggerapi', (d) => [d.state]],
    ['ti:triggerapi.empty', 'empty.ti.triggerapi', () => []],
    ['ti:triggerOn.afterUpdate', 'ti.triggerOn.afterUpdate', (d) => [d.status]],
    ['ti:inputPreset.beforeUpdate', 'ti.inputPreset.beforeUpdate', (d) => [jQuery(d.source)]],
    ['ti:inputPreset.afterUpdate', 'ti.inputPreset.afterUpdate', () => []],
    ['ti:mediamanager.insert', 'insert.media.ti.mediamanager', () => []],
    ['ti:repeater.itemAdded', 'repeaterItemAdded', () => []],
    ['ti:repeater.itemRemoved', 'repeaterItemRemoved', () => []],
    ['ti:recordEditor.modalShown', 'recordEditorModalShown', (d) => [jQuery(d.element)]],
]

/*
 * Events the vanilla widgets listen for, which old code triggers with jQuery.
 * [jQuery name, native name]
 */
const REVERSE_WIDGET_EVENTS = [
    ['ti.triggerOn.update', 'ti:triggerOn.update'],
    ['dispose-control', 'ti:control.dispose'],
]

ti.compatEvents = {
    widget: WIDGET_EVENTS,
    reverse: REVERSE_WIDGET_EVENTS,
}

let forwarding = false

function bridgeWidgetEvent([nativeName, jqueryName, toArgs]) {
    window.addEventListener(nativeName, (nativeEvent) => {
        if (forwarding) return
        const jqEvent = jQuery.Event(jqueryName)
        jqEvent.originalEvent = nativeEvent
        const args = toArgs(nativeEvent.detail || {})

        // Walk the propagation path with triggerHandler, so no native default action (e.g. form.submit()) runs
        let node = nativeEvent.target
        while (node && !jqEvent.isPropagationStopped()) {
            jQuery(node).triggerHandler(jqEvent, args)
            node = node === document ? window : node.parentNode
        }

        if (jqEvent.isDefaultPrevented()) nativeEvent.preventDefault()
    }, true)
}

function sortedNamespace(name) {
    const parts = name.split('.')
    return {type: parts.shift(), namespace: parts.sort().join('.')}
}

function bridgeReverseEvent([jqueryName, nativeName]) {
    const {type, namespace} = sortedNamespace(jqueryName)
    const special = jQuery.event.special[type] = jQuery.event.special[type] || {}
    const previous = special.trigger
    const mappings = special._tiMappings = special._tiMappings || {}
    mappings[namespace] = nativeName

    if (special._tiBridged) return
    special._tiBridged = true
    // jQuery calls special.trigger.apply(elem, [event, ...data])
    special.trigger = function (event, ...data) {
        const target = mappings[event.namespace]
        if (target && !event.originalEvent && this.nodeType === 1) {
            forwarding = true
            try {
                ti.trigger(this, target, {args: data})
            } finally {
                forwarding = false
            }
        }

        return previous ? previous.call(this, event, ...data) : undefined
    }
}

ti.compat.registerWidgetEvent = (mapping) => {
    WIDGET_EVENTS.push(mapping)
    bridgeWidgetEvent(mapping)
}

ti.compat.registerReverseEvent = (mapping) => {
    REVERSE_WIDGET_EVENTS.push(mapping)
    bridgeReverseEvent(mapping)
}

WIDGET_EVENTS.forEach(bridgeWidgetEvent)
REVERSE_WIDGET_EVENTS.forEach(bridgeReverseEvent)

// REQUEST
// ==============

function toJqueryPromise(promise) {
    const deferred = jQuery.Deferred()
    promise.then(
        (data) => deferred.resolve(data, 'success'),
        (error) => deferred.reject(error && error.response, error && error.status, error && error.message),
    )

    return deferred.promise()
}

jQuery.fn.request = function (handler, option) {
    const el = this.get(0)
    if (!el) return undefined
    if (typeof handler === 'object' && handler !== null) {
        option = handler
        handler = undefined
    }

    return toJqueryPromise(ti.request(el, handler, option))
}

jQuery.fn.request.Constructor = ti.request.Request

jQuery.request = function (handler, option) {
    return toJqueryPromise(ti.request(handler, option))
}

// WIDGETS
// ==============

function defineJqueryPlugin(definition) {
    const {name, Class, jqueryName} = definition
    const old = jQuery.fn[jqueryName]

    jQuery.fn[jqueryName] = function (option, ...args) {
        let result

        this.each(function () {
            const existing = ti.widget.get(this, name)

            if (!existing && typeof option === 'string' && Class.REINVOKE) return

            const instance = existing || ti.widget.getOrCreate(this, name, typeof option === 'object' ? option : undefined)

            if (existing && typeof option === 'object' && option !== null && Class.REINVOKE) {
                instance[Class.REINVOKE](jQuery.extend({}, Class.DEFAULTS, option))
            }

            if (typeof option === 'string') {
                result = instance[option].apply(instance, args)
                if (result !== undefined) return false
            }
        })

        return result !== undefined ? result : this
    }

    jQuery.fn[jqueryName].Constructor = Class
    jQuery.fn[jqueryName].noConflict = function () {
        jQuery.fn[jqueryName] = old
        return this
    }
}

ti.widget.definitions().forEach(defineJqueryPlugin)

document.addEventListener('ti:widgetRegistered', (event) => defineJqueryPlugin(event.detail.definition))

document.addEventListener('ti:widgetCreated', (event) => {
    const {instance, definition, element} = event.detail
    jQuery.data(element, definition.dataKey, instance)
    if (!('$el' in instance)) instance.$el = jQuery(element)
})

export default jQuery
