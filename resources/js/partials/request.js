/*
 * TastyIgniter AJAX framework.
 *
 * Adapted from OctoberCMS AJAX plugin
 *
 * JavaScript API:
 *   ti.request('onSave', {data: {...}})                 // returns a Promise
 *   ti.request(element, 'onSave', {...})               // request bound to an element (and its form)
 *   ti.request(element)                                // handler and options read from data-request-* attributes
 *
 * Events (CustomEvent, see event.detail):
 *   ti:ajaxSetup, ti:ajaxBeforeSend, ti:ajaxPromise, ti:ajaxBeforeUpdate, ti:ajaxBeforeReplace, ti:ajaxUpdate,
 *   ti:ajaxUpdateComplete, ti:ajaxSuccess, ti:ajaxError, ti:ajaxComplete, ti:ajaxDone, ti:ajaxFail, ti:ajaxAlways,
 *   ti:ajaxValidation, ti:ajaxInvalidField, ti:ajaxConfirmMessage, ti:ajaxErrorMessage
 */
import ti from '../core'
import {data as getData, extend, hide, isPlainObject, param, serializeForm, show, stringToObj, toElements, insertHTML} from '../core/utils'
import {on, trigger} from '../core/events'

/**
 * XHR-like wrapper around a fetch Response, passed to callbacks and events as `response`.
 */
class RequestResponse {
    constructor(fetchResponse, responseText) {
        this.raw = fetchResponse || null
        this.status = fetchResponse ? fetchResponse.status : 0
        this.statusText = fetchResponse ? fetchResponse.statusText : 'error'
        this.ok = fetchResponse ? fetchResponse.ok : false
        this.headers = fetchResponse ? fetchResponse.headers : new Headers()
        this.responseText = responseText || ''
        this.responseJSON = undefined

        const contentType = this.headers.get('Content-Type') || ''
        if (contentType.indexOf('json') !== -1 && this.responseText) {
            try {
                this.responseJSON = JSON.parse(this.responseText)
            } catch (e) {
                this.parseError = e
            }
        }
    }

    getResponseHeader(name) {
        return this.headers.get(name)
    }
}

class RequestError extends Error {
    constructor(message, status, response, cause) {
        super(message)
        this.name = 'RequestError'
        this.status = status
        this.response = response
        this.cause = cause
    }
}

function runInline(code, el, args) {
    if (!code) return undefined
    const $el = ti.compat && window.jQuery ? window.jQuery(el) : undefined
    const fn = new Function('el', 'context', 'data', 'response', 'status', '$el', code)

    return fn.call(el, el, args.context, args.data, args.response, args.status, $el)
}

function validationErrorBagsToString(errorBag) {
    let formattedErrorMessage = ''
    for (const errorKey in errorBag) {
        const errors = errorBag[errorKey]
        for (const error in errors) {
            formattedErrorMessage += errors[error]+'<br>'
        }
    }

    return formattedErrorMessage.slice(0, -4)
}

function appendObjToForm(objToAppend, form) {
    Object.keys(objToAppend).forEach((key) => {
        const input = document.createElement('input')
        input.type = 'hidden'
        input.name = key
        input.value = objToAppend[key]
        form.append(input)
    })
}

const isFormControl = (el) => el instanceof HTMLInputElement || el instanceof HTMLSelectElement
    || el instanceof HTMLTextAreaElement || el instanceof HTMLButtonElement

class Request {
    constructor(element, handler, options) {
        this.el = element
        this.handler = handler
        this.options = options || {}
    }

    extractPartials(update) {
        return Object.keys(update || {}).join('&')
    }

    send() {
        const el = this.el,
            handler = this.handler,
            options = this.options,
            form = options.form ? toElements(options.form)[0] || null : el.closest('form'),
            triggerEl = form || el,
            context = {handler, options, el},
            useFlash = options.flash !== undefined

        let loading = options.loading ? toElements(options.loading) : null,
            isRedirect = !!(options.redirect && options.redirect.length)

        if (loading && !loading.length) loading = null

        if (trigger(triggerEl, 'ti:ajaxSetup', {context}).defaultPrevented) {
            return new Promise(() => {})
        }

        const requestHeaders = {
            'X-Requested-With': 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER': handler,
            'X-IGNITER-REQUEST-PARTIALS': this.extractPartials(options.update),
        }

        const token = document.querySelector('meta[name="csrf-token"]')
        if (token && token.getAttribute('content')) {
            requestHeaders['X-CSRF-TOKEN'] = token.getAttribute('content')
        }

        if (useFlash) {
            requestHeaders['X-IGNITER-REQUEST-FLASH'] = 1
        }

        request.headerProviders.forEach((provider) => Object.assign(requestHeaders, provider(context) || {}))

        const submitForm = !!options.submit,
            data = {}

        let ancestor = el.parentElement
        const dataParents = []
        while (ancestor) {
            if (ancestor.hasAttribute('data-request-data')) dataParents.push(ancestor)
            ancestor = ancestor.parentElement
        }
        dataParents.reverse().forEach((parent) => {
            extend(data, stringToObj('data-request-data', getData(parent, 'request-data')))
        })

        if (!options.data) options.data = {}

        if (isFormControl(el) && !form) {
            const inputName = el.getAttribute('name')
            if (inputName && options.data[inputName] === undefined) {
                options.data[inputName] = el.value
            }
        }

        if (isPlainObject(options.data) && Object.keys(options.data).length) {
            extend(data, options.data)
        }

        let requestData
        if (submitForm) {
            data['_handler'] = handler
            if (form) appendObjToForm(data, form)
        } else {
            requestData = [serializeForm(form), param(data)].filter(Boolean).join('&')
        }

        const self = this
        const requestOptions = {
            success(data, status, response) {
                // Stop beforeUpdate() OR data-request-before-update returns false
                if (self.options.beforeUpdate.apply(self, [data, status, response]) === false) return
                if (options.fireBeforeUpdate && runInline(options.fireBeforeUpdate, el, {context, data, status, response}) === false) return

                // Trigger 'ti:ajaxBeforeUpdate' on the form, stop if event.preventDefault() is called
                if (trigger(triggerEl, 'ti:ajaxBeforeUpdate', {context, data, status, response}).defaultPrevented) return

                if (useFlash && data && data['X_IGNITER_FLASH_MESSAGES']) {
                    data['X_IGNITER_FLASH_MESSAGES'].forEach((message) => requestOptions.handleFlashMessage(message))
                }

                // Proceed with the update process
                return Promise.resolve(requestOptions.handleUpdateResponse(data, status, response)).then(() => {
                    trigger(triggerEl, 'ti:ajaxSuccess', {context, data, status, response})
                    runInline(options.fireSuccess, el, {context, data, status, response})
                })
            },

            error(response, status, error) {
                let errorMsg,
                    updatePromise = Promise.resolve()

                if (status === 'abort') return

                isRedirect = false
                options.redirect = null

                const json = response.responseJSON
                if (json && json['X_IGNITER_FLASH_MESSAGES']) {
                    json['X_IGNITER_FLASH_MESSAGES'].forEach((message) => requestOptions.handleFlashMessage(message))
                } else if (response.status === 406 && json) {
                    errorMsg = validationErrorBagsToString(json['X_IGNITER_ERROR_FIELDS'])
                    updatePromise = Promise.resolve(requestOptions.handleUpdateResponse(json, status, response))
                } else {
                    errorMsg = response.responseText ? response.responseText : response.statusText
                }

                return updatePromise.then(() => {
                    if (trigger(triggerEl, 'ti:ajaxError', {context, status, response, error}).defaultPrevented) return

                    // Stop here if the data-request-error attribute returns false
                    if (options.fireError && runInline(options.fireError, el, {context, data: json, status, response}) === false) return

                    requestOptions.handleErrorMessage(errorMsg)
                })
            },

            complete(response, status) {
                trigger(triggerEl, 'ti:ajaxComplete', {context, status, response})
                runInline(options.fireComplete, el, {context, data: response && response.responseJSON, status, response})
            },

            // Custom function, requests confirmation from the user.
            // Returns a Promise resolved when confirmed, or false to send immediately.
            handleConfirmMessage(message) {
                if (!message) return false

                return new Promise((resolve) => {
                    const confirm = () => {
                        options.confirm = null
                        resolve()
                    }

                    // Listeners can take over by calling event.preventDefault(), then event.detail.confirm() when accepted.
                    const event = trigger(window, 'ti:ajaxConfirmMessage', {message, context, confirm}, {bubbles: false})
                    if (event.defaultPrevented) return

                    ti.flashMessage.confirm(message, confirm, () => {})
                })
            },

            handleErrorMessage(message) {
                if (trigger(window, 'ti:ajaxErrorMessage', {message, context}, {bubbles: false}).defaultPrevented) return
                if (message) {
                    ti.flashMessage({html: message, class: 'danger'})
                }
            },

            handleValidationMessage(message, fields) {
                trigger(triggerEl, 'ti:ajaxValidation', {context, message, fields})

                const container = form || triggerEl
                let isFirstInvalidField = true
                Object.keys(fields).forEach((key) => {
                    const fieldMessages = fields[key]
                    const fieldName = key.replace(/\.(\w+)/g, '[$1]')
                    const selector = '[name="'+fieldName+'"], [name="'+fieldName+'[]"], [name$="['+fieldName+']"], [name$="['+fieldName+'][]"]'

                    const fieldElement = Array.from(container.querySelectorAll(selector)).find((f) => !f.disabled)
                    if (fieldElement) {
                        const event = trigger(window, 'ti:ajaxInvalidField', {
                            element: fieldElement,
                            fieldName,
                            fieldMessages,
                            isFirstInvalidField,
                        }, {bubbles: false})

                        if (isFirstInvalidField) {
                            if (!event.defaultPrevented) fieldElement.focus()
                            isFirstInvalidField = false
                        }
                    }
                })
            },

            // Custom function, redirect the browser to another location
            handleRedirectResponse(url) {
                window.location.assign(url)
            },

            // Custom function, handle any application specific response
            handleUpdateResponse(data, status, response) {
                let dataObj = {}
                try {
                    dataObj = isPlainObject(data) ? data : (data ? JSON.parse(data) : {})
                } catch (e) {
                    console.error('JSON parse error', e)
                }

                Object.keys(dataObj).forEach((partial) => {
                    if (partial.indexOf('X_IGNITER_') === 0) return
                    const html = dataObj[partial]
                    if (typeof html !== 'string' && typeof html !== 'number') return

                    const first = partial.charAt(0)
                    const mode = first === '@' ? 'append' : first === '^' ? 'prepend' : first === '~' ? 'replace' : 'html'
                    const selector = mode === 'html' ? partial : partial.substring(1)

                    let targets
                    try {
                        targets = toElements(selector)
                    } catch (e) {
                        return
                    }

                    targets.forEach((target) => {
                        if (mode === 'html') trigger(target, 'ti:ajaxBeforeReplace', {context})
                        insertHTML(target, html, mode).forEach((updated) => {
                            trigger(updated, 'ti:ajaxUpdate', {context, data, status, response})
                        })
                    })
                })

                // Wait for the partial updates to finish rendering
                setTimeout(() => {
                    trigger(window, 'ti:ajaxUpdateComplete', {context, data, status, response}, {bubbles: false})
                    window.dispatchEvent(new Event('resize'))
                }, 0)

                // Handle redirect
                if (dataObj['X_IGNITER_REDIRECT']) {
                    options.redirect = dataObj['X_IGNITER_REDIRECT']
                    isRedirect = true
                }

                if (isRedirect)
                    requestOptions.handleRedirectResponse(options.redirect)

                if (dataObj['X_IGNITER_ERROR_FIELDS'])
                    requestOptions.handleValidationMessage(dataObj['X_IGNITER_ERROR_MESSAGE'], dataObj['X_IGNITER_ERROR_FIELDS'])

                return Promise.resolve()
            },

            handleFlashMessage(message) {
                ti.flashMessage(message)
            },
        }

        // Allow default business logic to be called from user functions
        context.success = requestOptions.success
        context.error = requestOptions.error
        context.complete = requestOptions.complete
        Object.keys(options).forEach((key) => {
            if (typeof options[key] === 'function' && key in requestOptions) requestOptions[key] = options[key]
        })

        // Initiate request
        if (options.confirm) {
            const confirmed = requestOptions.handleConfirmMessage(options.confirm)
            if (confirmed) {
                return confirmed.then(() => new Request(el, handler, options).send())
            }
        }

        if (loading) show(loading)

        if (submitForm) {
            // Native submit: requestSubmit() is ignored when called from inside a submit handler,
            // and the data-request submit handler would only intercept it again
            if (form) HTMLFormElement.prototype.submit.call(form)
            return Promise.resolve()
        }

        trigger(window, 'ti:ajaxBeforeSend', {context}, {bubbles: false})
        trigger(el, 'ti:ajaxPromise', {context})

        const controller = new AbortController()
        context.abort = () => controller.abort()

        const promise = fetch(options.url || window.location.href, {
            method: (options.type || 'POST').toUpperCase(),
            headers: Object.assign({
                'Accept': '*/*',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            }, requestHeaders, options.headers || {}),
            body: requestData,
            credentials: 'same-origin',
            signal: controller.signal,
        }).then(
            (fetchResponse) => fetchResponse.text().then((text) => new RequestResponse(fetchResponse, text)),
            (error) => {
                const response = new RequestResponse(null, '')
                response.statusText = error && error.name === 'AbortError' ? 'abort' : 'error'
                return response
            },
        ).then((response) => {
            if (response.ok) {
                const data = response.responseJSON !== undefined ? response.responseJSON : response.responseText
                // Same order as the former jQuery implementation: success, done, always, complete
                return Promise.resolve(requestOptions.success.call(context, data, 'success', response))
                    .then(() => {
                        if (!isRedirect) trigger(el, 'ti:ajaxDone', {context, data, status: 'success', response})
                        if (loading) hide(loading)
                        trigger(el, 'ti:ajaxAlways', {context, data, status: 'success', response})
                        requestOptions.complete.call(context, response, 'success')

                        return data
                    })
            }

            const status = response.statusText === 'abort' ? 'abort' : (response.parseError ? 'parsererror' : 'error')
            const error = response.statusText

            return Promise.resolve(requestOptions.error.call(context, response, status, error))
                .then(() => {
                    if (!isRedirect) trigger(el, 'ti:ajaxFail', {context, status, response, error})
                    trigger(el, 'ti:ajaxAlways', {context, status, response, error})
                    requestOptions.complete.call(context, response, status)

                    throw new RequestError(error || status, status, response)
                })
        })

        // Allow callers to cancel an in-flight request: ti.request(...).abort()
        promise.abort = context.abort

        return promise
    }
}

Request.DEFAULTS = {
    type: 'POST',
    update: {},
    beforeUpdate() {
    },
    fireBeforeUpdate: null,
    fireSuccess: null,
    fireError: null,
    fireComplete: null,
}

/**
 * Builds request options from an element's data-request-* attributes.
 */
function elementOptions(el) {
    return {
        fireBeforeUpdate: getData(el, 'request-before-update'),
        fireSuccess: getData(el, 'request-success'),
        fireError: getData(el, 'request-error'),
        fireComplete: getData(el, 'request-complete'),
        confirm: getData(el, 'request-confirm'),
        redirect: getData(el, 'request-redirect'),
        loading: getData(el, 'request-loading'),
        submit: getData(el, 'request-submit'),
        form: getData(el, 'request-form'),
        update: stringToObj('data-request-update', getData(el, 'request-update')),
        data: stringToObj('data-request-data', getData(el, 'request-data')),
    }
}

/**
 * ti.request(handler, options)
 * ti.request(element, handler?, options?)
 */
function request(target, handler, option) {
    let el
    if (target instanceof Element) {
        el = target
        if (typeof handler === 'object' && handler !== null) {
            option = handler
            handler = undefined
        }
    } else {
        option = handler
        handler = target
        el = document.createElement('form')
    }

    const attrOptions = elementOptions(el)
    if (!handler) handler = getData(el, 'request')

    const options = extend(true, {}, Request.DEFAULTS, attrOptions, typeof option === 'object' && option)

    return new Request(el, handler, options).send()
}

/*
 * Functions returning extra headers for every request, e.g.
 * ti.request.headerProviders.push(() => ({'X-Foo': 'bar'}))
 */
request.headerProviders = []

request.Request = Request
request.Response = RequestResponse
request.RequestError = RequestError
request.elementOptions = elementOptions

ti.request = request

// REQUEST DATA-API
// ==============

const ignoreRejection = (promise) => promise && promise.catch && promise.catch(() => {})

on(document, 'submit', '[data-request]', function (event, el) {
    event.preventDefault()
    ignoreRejection(request(el))
    return false
})

on(document, 'change', 'select[data-request], input[type=radio][data-request], input[type=checkbox][data-request]', function (event, el) {
    ignoreRejection(request(el))
    return false
})

on(document, 'click', 'a[data-request], button[data-request]', function (event, el) {
    event.preventDefault()
    ignoreRejection(request(el))
    if (el.getAttribute('type') === 'submit')
        return false
})

export default request
