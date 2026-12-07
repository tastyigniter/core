/*
 * The progress indicator.
 *
 * data-progress-indicator="Message" - displays a progress indicator with a supplied message, the element
 * must be wrapped in a `<div class="progress-indicator-container"></div>` container.
 *
 * JavaScript API:
 *
 * ti.progressIndicator(el, { text: 'Saving...', opaque: true }) - display the indicator in a solid (opaque) state
 * ti.progressIndicator(el, { centered: true }) - display the indicator aligned in the center horizontally
 * ti.progressIndicator(el, { size: 'small' }) - display the indicator in small size
 * ti.progressIndicator(el, { text: 'Saving...' }) - display the indicator in a transparent state
 * ti.progressIndicator(el, 'hide') - hide the indicator
 */
import ti from '../core'
import {on} from '../core/events'
import {data as getData, toElements} from '../core/utils'

class ProgressIndicator {
    constructor(element, options) {
        this.el = element
        this.options = options || {}
        this.counter = 0
        this.show()
    }

    hide() {
        this.counter--

        if (this.counter <= 0) {
            this.el.querySelectorAll(':scope div.progress-indicator').forEach((node) => node.remove())
            this.el.classList.remove('in-progress')
        }
    }

    show(options) {
        if (options)
            this.options = options

        this.hide()

        const indicator = document.createElement('div')
        indicator.className = 'progress-indicator'
        const spinner = document.createElement('span')
        spinner.className = 'ti-loading spinner-border'
        const text = document.createElement('div')
        text.textContent = this.options.text === undefined ? '' : this.options.text
        indicator.append(spinner, text)

        if (this.options.opaque !== undefined) {
            indicator.classList.add('is-opaque')
        }
        if (this.options.centered !== undefined) {
            indicator.classList.add('indicator-center')
        }
        if (this.options.size === 'small') {
            indicator.classList.add('size-small')
        }

        this.el.prepend(indicator)
        this.el.classList.add('in-progress')

        this.counter++
    }

    destroy() {
        ti.widget.forget(this.el, 'progressIndicator')
        this.el = null
    }
}

ProgressIndicator.DEFAULTS = {
    text: '',
}

// Calling the jQuery plugin again with options on an existing instance calls show(options)
ProgressIndicator.REINVOKE = 'show'

// PROGRESS INDICATOR PLUGIN DEFINITION
// ============================

ti.widget('progressIndicator', ProgressIndicator, {selector: null})

ti.progressIndicator = function (target, option, ...args) {
    toElements(target).forEach((el) => {
        const instance = ti.widget.get(el, 'progressIndicator')
        const options = Object.assign({}, ProgressIndicator.DEFAULTS, typeof option == 'object' && option)

        if (!instance) {
            if (typeof option == 'string') return
            ti.widget.getOrCreate(el, 'progressIndicator', options)
        } else if (typeof option !== 'string') {
            instance.show(options)
        } else {
            instance[option](...args)
        }
    })
}

// PROGRESS INDICATOR DATA-API
// ==============

on(document, 'ti:ajaxPromise', '[data-progress-indicator]', function (event, el) {
    const container = el.closest('.progress-indicator-container'),
        progressText = getData(el, 'progress-indicator'),
        options = {
            opaque: getData(el, 'progress-indicator-opaque'),
            centered: getData(el, 'progress-indicator-centered'),
            size: getData(el, 'progress-indicator-size'),
        }

    if (progressText)
        options.text = progressText

    if (container) ti.progressIndicator(container, options)
})

on(document, 'ti:ajaxFail ti:ajaxDone', '[data-progress-indicator]', function (event, el) {
    const container = el.closest('.progress-indicator-container')
    if (container) ti.progressIndicator(container, 'hide')
})

export default ProgressIndicator
