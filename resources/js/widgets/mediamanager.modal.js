/*
 * Media manager modal
 *
 * new ti.mediaManager.modal({
 *     alias: 'mediamanager',
 *     selectMode: 'single',
 *     onInsert(items) {},   // items: array of selected .media-item elements
 *     onClose() {},
 * })
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    if (ti.mediaManager === undefined)
        ti.mediaManager = {}

    class MediaManagerModal {
        constructor(options) {
            this.modal = null
            this.modalRootElement = null
            this.modalElement = null

            this.options = Object.assign({}, MediaManagerModal.DEFAULTS, options)

            this.init()
            this.show()
        }

        dispose() {
            if (this.modal) this.modal.hide()
            if (this.modalRootElement) this.modalRootElement.remove()
            this.modalElement = null
            this.modalRootElement = null
        }

        init() {
            if (this.options.alias === undefined)
                throw new Error('Media Manager modal option "alias" is not set.')

            const root = this.modalRootElement = document.createElement('div')
            root.id = 'media-manager'
            root.className = 'media-modal modal fade'
            root.setAttribute('role', 'dialog')
            root.setAttribute('tabindex', '-1')
            root.setAttribute('aria-labelledby', '#media-manager')
            root.setAttribute('aria-hidden', 'true')

            root.addEventListener('hide.bs.modal', (event) => this.onModalHidden(event), {once: true})
            root.addEventListener('shown.bs.modal', (event) => this.onModalShown(event), {once: true})
        }

        show() {
            const handler = this.options.alias+'::onLoadPopup'

            const data = {
                selectMode: this.options.selectMode,
                goToItem: this.options.goToItem,
                chooseButton: this.options.chooseButton ? 1 : 0,
                chooseButtonText: this.options.chooseButtonText,
            }

            ti.loadingIndicator.show()
            ti.request(handler, {data: data})
                .then((json) => {
                    ti.utils.insertHTML(this.modalRootElement, json.result)
                    document.body.append(this.modalRootElement)
                    this.modal = new bootstrap.Modal(this.modalRootElement)
                    this.modal.show()
                })
                .catch(() => {})
                .finally(() => {
                    ti.loadingIndicator.hide()
                })
        }

        hide() {
            if (this.modalElement)
                this.modal.hide()
        }

        getMediaManagerElement() {
            return this.modalElement ? this.modalElement.querySelector('[data-control="media-manager"]') : null
        }

        getMediaManager() {
            const element = this.getMediaManagerElement()
            return element ? ti.widget.getOrCreate(element, 'mediaManager') : null
        }

        insertMedia() {
            const mediaManager = this.getMediaManager(),
                items = mediaManager ? mediaManager.getSelectedItems() : []

            if (this.options.onInsert !== undefined)
                this.options.onInsert.call(this, items)
        }

        onModalHidden(event) {
            const mediaManager = this.getMediaManagerElement()

            this.dispose()

            if (mediaManager) mediaManager.remove()

            if (this.options.onClose !== undefined)
                this.options.onClose.call(this)
        }

        onModalShown(event) {
            this.modalElement = event.target

            this.modalElement.addEventListener('ti:mediamanager.insert', () => this.insertMedia())

            // The popup markup is rendered after the last ti:render, so initialise widgets in it now
            ti.initWidgets(null, this.modalElement)

            const mediaManager = this.getMediaManager()
            if (mediaManager) mediaManager.selectMarkedItem()
        }
    }

    MediaManagerModal.DEFAULTS = {
        alias: undefined,
        selectMode: undefined,
        onInsert: undefined,
        onClose: undefined,
    }

    ti.mediaManager.modal = MediaManagerModal
})();
