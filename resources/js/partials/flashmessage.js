/* ========================================================================
 * TastyIgniter: flashmessage.js v3.0.0
 * https://tastyigniter.com/docs/javascript
 *
 * JavaScript API:
 *   ti.flashMessage({text: 'Saved', class: 'success'})
 *   ti.flashMessage.overlay({title: '...', text: '...'})
 *   ti.flashMessage.confirm('Are you sure?', onConfirm, onCancel)
 * ======================================================================== */
import ti from '../core'
import {dataOptions, extend} from '../core/utils'
import {on, one} from '../core/events'

const FlashMessage = function (options, el) {
    // Toasts and prompts share one popup: hold toasts while a prompt is open.
    if (FlashMessage.promptOpen && !(options && options.overlay)) {
        FlashMessage.queue.push([options, el])

        return Promise.resolve()
    }

    options = extend({}, FlashMessage.DEFAULTS, options)

    if (options.interval > 0) {
        options.timer = options.interval * 1000
    }

    if (!options.allowDismiss || options.important) {
        options.timer = 0
        options.allowOutsideClick = false
        options.allowEscapeKey = false
    }

    if (options.overlay) {
        return FlashMessage.overlay(options)
    }

    // Merge into a new object: extending TOAST_DEFAULTS itself would carry one toast's text, html
    // and icon over to the next
    options = extend({}, FlashMessage.TOAST_DEFAULTS, options, FlashMessage.getIcon(options))

    return Swal.fire(FlashMessage.parseOptions(options))
}

FlashMessage.overlay = function (options) {
    options = extend({},
        FlashMessage.DEFAULTS,
        FlashMessage.SWAL_DEFAULTS,
        options, FlashMessage.getIcon(options)
    )

    return Swal.fire(FlashMessage.parseOptions(options)).then((result) => {
        if (result.isConfirmed && options.actionUrl) {
            window.location.assign(options.actionUrl)
        }
    })
}

FlashMessage.confirm = function (message, confirmCallback, cancelCallback) {
    var options = extend({
        text: message,
        showCancelButton: true,
        allowOutsideClick: false,
        allowEscapeKey: false,
    }, FlashMessage.DEFAULTS, FlashMessage.SWAL_DEFAULTS)

    FlashMessage.promptOpen = true

    return Swal.fire(FlashMessage.parseOptions(options)).then((result) => {
        FlashMessage.promptOpen = false

        if (result.isConfirmed) {
            confirmCallback()
        } else if (result.isDismissed && typeof cancelCallback === 'function') {
            cancelCallback()
        }

        FlashMessage.showQueued()
    })
}

FlashMessage.promptOpen = false

FlashMessage.queue = []

FlashMessage.showQueued = function () {
    FlashMessage.queue.splice(0).forEach((args, index) => {
        setTimeout(() => FlashMessage(...args), index * 500)
    })
}

FlashMessage.getIcon = function (options) {
    return FlashMessage.ICONS[options.level ?? options.class]
}

FlashMessage.parseOptions = function (options) {
    return Object.keys(options)
        .filter(key => !Object.keys(FlashMessage.DEFAULTS)
            .includes(key)).reduce((obj, key) => {
            obj[key] = options[key];
            return obj;
        }, {});
}

FlashMessage.TOAST_DEFAULTS = {
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 0,
    timerProgressBar: true,
    showClass: {
        popup: 'animated fadeInRight'
    },
    hideClass: {
        popup: 'animated fadeOutRight'
    },
    didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer)
        toast.addEventListener('mouseleave', Swal.resumeTimer)
    },
}

FlashMessage.SWAL_DEFAULTS = {
    position: 'top',
    timerProgressBar: true,
    reverseButtons: true,
    buttonsStyling: false,
    customClass: {
        container: 'modal-backdrop',
        confirmButton: 'btn btn-primary mx-2',
        cancelButton: 'btn btn-light mx-2',
        closeButton: 'btn btn-danger mx-2',
        denyButton: 'btn btn-danger mx-2',
    },
    showClass: {
        popup: 'animated fadeInDown'
    },
    hideClass: {
        popup: 'animated fadeOutUp'
    },
}

FlashMessage.DEFAULTS = {
    control: undefined,
    container: '#notification',
    level: undefined,
    important: undefined,
    overlay: undefined,
    class: 'success',
    interval: 5,
    allowDismiss: true,
    actionUrl: undefined,
}

FlashMessage.ICONS = {
    warning: {
        icon: 'warning',
        iconHtml: '<i class="fa fa-fw fa-xs fa-exclamation-triangle"></i>',
    },
    danger: {
        icon: 'error',
        iconHtml: '<i class="fa fa-fw fa-xs fa-times-circle"></i>',
    },
    success: {
        icon: 'success',
        iconHtml: '<i class="fa fa-fw fa-xs fa-circle-check"></i>',
    },
    info: {
        icon: 'info',
        iconHtml: '<i class="fa fa-fw fa-xs fa-info-circle"></i>',
    },
    question: {
        icon: 'question',
        iconHtml: '<i class="fa fa-fw fa-xs fa-question-circle"></i>',
    },
}

// FLASH MESSAGE PLUGIN DEFINITION
// ============================

ti.flashMessage = FlashMessage

// FLASH MESSAGE DATA-API
// ===============

ti.render(function () {
    document.querySelectorAll('[data-control="flash-message"]:not(.loaded)').forEach(function (element, index) {
        setTimeout(function () {
            ti.flashMessage(dataOptions(element), element)
        }, (index+1) * 500)
        element.classList.add('loaded')
    })

    document.querySelectorAll('[data-control="flash-overlay"]:not(.loaded)').forEach(function (element, index) {
        const options = dataOptions(element)
        ti.flashMessage.overlay(extend({}, options, options.closeOnEsc === true ? {
            timer: (index+1) * 3000,
        } : {}))
        element.classList.add('loaded')
    })
})

on(document, 'ti:ajaxValidation', '[data-request][data-request-validate]', function (event, el) {
    const form = el.closest('form'),
        {message: errorMsg, fields} = event.detail
    if (!form) return

    let messages = []

    Object.keys(fields).forEach((fieldName) => {
        const fieldMessages = fields[fieldName]
        const field = form.querySelector('[data-validate-for="'+fieldName+'"]')
        messages = messages.concat(fieldMessages)
        if (field) {
            if (!field.textContent.length || field.dataset.emptyMode === 'true') {
                field.dataset.emptyMode = 'true'
                field.textContent = fieldMessages.join(', ')
            }
            field.classList.add('visible')
        }
    })

    form.querySelectorAll('[data-validate-error]').forEach((container) => {
        const oldMessages = container.querySelectorAll('[data-message]')
        container.classList.add('visible')

        if (oldMessages.length) {
            const clone = oldMessages[0]
            let last = clone
            messages.forEach((message) => {
                const node = clone.cloneNode(true)
                node.textContent = message
                last.after(node)
                last = node
            })

            oldMessages.forEach((node) => node.remove())
        } else {
            container.textContent = errorMsg
        }
    })

    one(form, 'ti:ajaxError', function (event) {
        event.preventDefault()
    })
})

on(document, 'ti:ajaxPromise', '[data-request][data-request-validate]', function (event, el) {
    const form = el.closest('form')
    if (!form) return
    form.querySelectorAll('[data-validate-for]').forEach((node) => node.classList.remove('visible'))
    form.querySelectorAll('[data-validate-error]').forEach((node) => node.classList.remove('visible'))
})

window.addEventListener('ti:ajaxInvalidField', function (event) {
    const {element: fieldElement, fieldName, fieldMessages} = event.detail
    fieldElement.classList.add('has-error')

    const fieldContainer = fieldElement.closest('[data-field-name]')
    if (!fieldContainer) return

    const feedbackElement = document.createElement('div')
    feedbackElement.setAttribute('data-error-name', fieldName)
    feedbackElement.className = 'text-sm text-danger mt-1'
    feedbackElement.textContent = fieldMessages.join('<br>')

    fieldContainer.querySelectorAll('[data-error-name]').forEach((node) => node.remove())
    fieldContainer.querySelectorAll('.form-label').forEach((node) => node.classList.add('text-danger'))
    fieldContainer.append(feedbackElement)
})

on(document, 'input', 'input.has-error, textarea.has-error, select.has-error', function (event, el) {
    const fieldContainer = el.closest('[data-field-name]')
    if (!fieldContainer) return
    fieldContainer.querySelectorAll('[data-error-name]').forEach((node) => node.remove())
    fieldContainer.querySelectorAll('.form-label').forEach((node) => node.classList.remove('text-danger'))
})

window.legacyAlert = window.alert
window.alert = function (message, title, type, params) {
    ti.flashMessage.overlay(extend({
        title: title,
        text: message,
        type: type,
    }, params || {}))
}

export default FlashMessage
