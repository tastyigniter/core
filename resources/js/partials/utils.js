/*
 * Admin UI glue: sidebar, tooltips, alerts, stacked modals, modal content and the asset manager.
 */
import ti from '../core'
import {on} from '../core/events'
import {isVisible, ready} from '../core/utils'

ready(() => {
    const navSidebar = document.getElementById('navSidebar')
    if (!navSidebar) return

    navSidebar.addEventListener('show.bs.collapse', () => {
        document.querySelectorAll('.sidebar').forEach((el) => el.classList.add('show'))
    })
    navSidebar.addEventListener('hide.bs.collapse', () => {
        document.querySelectorAll('.sidebar').forEach((el) => el.classList.remove('show'))
    })
})

ti.render(function () {
    document.querySelectorAll('a[title], span[title], button[title]').forEach((el) => {
        if (el.matches('[data-bs-toggle=dropdown]')) return
        bootstrap.Tooltip.getOrCreateInstance(el, {placement: 'bottom'})
    })
    document.querySelectorAll('.alert').forEach((el) => bootstrap.Alert.getOrCreateInstance(el))
})

const visibleModals = () => Array.from(document.querySelectorAll('.modal')).filter(isVisible)

// Multiple Modal Fix
on(document, 'show.bs.modal', '.modal', function (event, modal) {
    const zIndex = 1040+(10 * visibleModals().length+1)
    modal.style.zIndex = zIndex

    const stackBackdrops = (offset) => {
        document.querySelectorAll('.modal-backdrop:not(.modal-stack)').forEach((backdrop) => {
            backdrop.style.zIndex = zIndex-offset
            backdrop.classList.add('modal-stack')
        })
    }

    stackBackdrops(2)
    setTimeout(() => stackBackdrops(1), 0)
})

on(document, 'hidden.bs.modal', '.modal', function () {
    visibleModals().length && document.body.classList.add('modal-open')
})

// Varying modal content
on(document, 'show.bs.modal', '.modal', function (event, modal) {
    const button = event.relatedTarget
    if (!button) return

    Array.from(button.attributes).forEach((attribute) => {
        if (/^data-modal-/.test(attribute.name)) {
            const attrName = attribute.name.substr(11),
                attrValue = attribute.value

            modal.querySelectorAll('[data-modal-html="'+attrName+'"]').forEach((el) => el.innerHTML = attrValue)
            modal.querySelectorAll('[data-modal-text="'+attrName+'"]').forEach((el) => el.textContent = attrValue)
            modal.querySelectorAll('[data-modal-input="'+attrName+'"]').forEach((el) => el.value = attrValue)
        }
    })
})

/*
 * Asset Manager
 *
 * Usage: assetManager.load({ css:[], js:[], img:[] }, onLoadedCallback)
 */
const AssetManager = function () {
    const o = {
        load(collection, callback) {
            let jsList = (collection.js) ? collection.js : [],
                cssList = (collection.css) ? collection.css : []
            const imgList = (collection.img) ? collection.img : []

            jsList = jsList.filter((item) => !document.querySelector('head script[src="'+item+'"]'))
            cssList = cssList.filter((item) => !document.querySelector('head link[href="'+item+'"]'))

            let cssCounter = 0,
                jsLoaded = false,
                imgLoaded = false

            if (jsList.length === 0 && cssList.length === 0 && imgList.length === 0) {
                callback && callback()
                return
            }

            o.loadJavaScript(jsList, function () {
                jsLoaded = true
                checkLoaded()
            })

            cssList.forEach((source) => {
                o.loadStyleSheet(source, function () {
                    cssCounter++
                    checkLoaded()
                })
            })

            o.loadImage(imgList, function () {
                imgLoaded = true
                checkLoaded()
            })

            function checkLoaded() {
                if (!imgLoaded)
                    return false

                if (!jsLoaded)
                    return false

                if (cssCounter < cssList.length)
                    return false

                callback && callback()
            }
        },

        /*
         * Loads StyleSheet files
         */
        loadStyleSheet(source, callback) {
            const cssElement = document.createElement('link')

            cssElement.setAttribute('rel', 'stylesheet')
            cssElement.setAttribute('type', 'text/css')
            cssElement.setAttribute('href', source)
            cssElement.addEventListener('load', callback, false)

            document.head.appendChild(cssElement)

            return cssElement
        },

        /*
         * Loads JavaScript files in sequence
         */
        loadJavaScript(sources, callback) {
            if (sources.length <= 0)
                return callback()

            const source = sources.shift(),
                jsElement = document.createElement('script')

            jsElement.setAttribute('type', 'text/javascript')
            jsElement.setAttribute('src', source)
            jsElement.addEventListener('load', function () {
                o.loadJavaScript(sources, callback)
            }, false)

            document.head.appendChild(jsElement)
        },

        /*
         * Loads Image files
         */
        loadImage(sources, callback) {
            if (sources.length <= 0)
                return callback()

            let loaded = 0
            sources.forEach((source) => {
                const img = new Image()
                img.onload = function () {
                    if (++loaded == sources.length && callback)
                        callback()
                }
                img.src = source
            })
        },
    }

    return o
}

window.AssetManager = AssetManager
window.assetManager = new AssetManager()
ti.assetManager = window.assetManager
