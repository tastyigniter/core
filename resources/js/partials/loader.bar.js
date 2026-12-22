/*
 * The loading indicator.
 *
 * Displays the animated loading indicator at the top of the page.
 *
 * JavaScript API:
 * ti.loadingIndicator.show()
 * ti.loadingIndicator.hide()
 *
 * By default if the show() method has been called several times, the hide() method should be
 * called the same number of times in order to hide the card. Use hide(true) to hide the
 * indicator forcibly.
 */
import ti from '../core'
import {on, one} from '../core/events'
import {data as getData, ready} from '../core/utils'

const LOADER_CLASS = 'ti-loading',
    LOADER_MARGIN = 12.5,
    LOADER_LEFT_MARGIN = LOADER_MARGIN / 100,
    LOADER_RIGHT_MARGIN = 1-LOADER_LEFT_MARGIN

class LoadingIndicator {
    constructor() {
        this.timeout = undefined
        this.counter = 0
        this.progress = 0

        this.indicator = document.createElement('div')
        this.indicator.className = 'bar-loading-indicator loaded'
        this.bar = document.createElement('div')
        this.bar.className = 'bar'
        this.bar.innerHTML = '<div class="peg"></div>'
        const loaded = document.createElement('div')
        loaded.className = 'bar-loaded'
        this.indicator.append(this.bar, loaded)

        ready(() => document.body.append(this.indicator))
    }

    show() {
        this.counter++

        // Restart the animation
        const clone = this.bar.cloneNode(true)
        this.bar.replaceWith(clone)
        this.bar = clone

        if (this.counter > 1)
            return

        this.progress = LOADER_LEFT_MARGIN
        this.indicator.classList.remove('loaded')
        document.body.classList.add('ti-loading')

        setTimeout(() => {
            this.animate()
            this.trickle()
        }, 0)
    }

    hide(force) {
        this.counter--
        if (force !== undefined && force)
            this.counter = 0

        if (this.counter <= 0) {
            this.indicator.classList.add('loaded')
            document.body.classList.remove('ti-loading')
        }
    }

    animate() {
        // Progress is tracked for API compatibility; the bar itself is animated with CSS.
    }

    clear() {
        if (this.timeout) clearTimeout(this.timeout)
        this.timeout = undefined
    }

    trickle() {
        this.timeout = setTimeout(() => {
            this.increment((LOADER_RIGHT_MARGIN-this.progress) * .035 * Math.random())
            this.trickle()
        }, 350+(400 * Math.random()))
    }

    increment(amount) {
        if (this.progress < LOADER_RIGHT_MARGIN) this.progress += amount || .05
        this.animate()
    }
}

LoadingIndicator.barTemplate = [
    '<div class="bar" role="bar">',
    '<div class="peg"></div>',
    '</div>',
].join('\n')

ti.loadingIndicator = new LoadingIndicator()
ti.loadingIndicator.Constructor = LoadingIndicator

// BAR LOAD INDICATOR DATA-API
// ==============

on(document, 'ti:ajaxPromise', '[data-request]', function (event, el) {
    // Prevent this event from bubbling up to a non-related data-request
    // element, for example a <form> tag wrapping a <button> tag
    event.stopPropagation()

    ti.loadingIndicator.show()

    // This code will cover instances where the element has been removed
    // from the DOM, making the resolution event below an orphan.
    one(window, 'ti:ajaxUpdateComplete', function () {
        if (!el.isConnected)
            ti.loadingIndicator.hide()
    })
})

on(document, 'ti:ajaxFail ti:ajaxDone', '[data-request]', function (event) {
    event.stopPropagation()
    ti.loadingIndicator.hide()
})

// BUTTON LOAD INDICATOR DATA-API
// ==============

function toggleTargetLoading(target, show) {
    if (getData(target, 'attach-loading') !== undefined) {
        attachLoadingToggleClass(target, show)
    }

    if (target.tagName === 'FORM') {
        target.querySelectorAll('[data-attach-loading]').forEach((el) => attachLoadingToggleClass(el, show))
        target.querySelectorAll('[data-replace-loading]').forEach((el) => replaceLoadingToggleClass(el, show))
    }

    if (getData(target, 'replace-loading') !== undefined) {
        replaceLoadingToggleClass(target, show)
    }
}

on(document, 'ti:ajaxPromise', '[data-request]', function (event, el) {
    toggleTargetLoading(el, true)
})

on(document, 'ti:ajaxFail ti:ajaxDone', '[data-request]', function (event, el) {
    toggleTargetLoading(el, false)
})

function attachLoadingToggleClass(el, show) {
    if (!el) return

    const loaderClass = el.getAttribute('data-attach-loading') || LOADER_CLASS

    el.classList.toggle(loaderClass, show === true)
    el.disabled = show === true
}

function replaceLoadingToggleClass(el, show) {
    if (!el) return

    const loaderClass = el.getAttribute('data-replace-loading') || LOADER_CLASS

    if (show === true) {
        // Same as jQuery's children().wrapAll(): only element children are wrapped
        const children = Array.from(el.children)
        if (children.length) {
            const backup = document.createElement('div')
            backup.className = 'replace-loading-bk d-none'
            children[0].before(backup)
            backup.append(...children)
            const icon = document.createElement('i')
            icon.className = 'replace-loading '+loaderClass
            backup.before(icon)
        }
        el.disabled = true
    } else {
        el.querySelectorAll('.replace-loading').forEach((node) => node.remove())
        el.querySelectorAll('.replace-loading-bk').forEach((backup) => backup.replaceWith(...backup.childNodes))
        el.disabled = false
    }
}

export default LoadingIndicator
