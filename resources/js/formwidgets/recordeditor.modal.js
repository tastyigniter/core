/*
 * Record editor modal
 *
 * new ti.recordEditor.modal({
 *     alias: 'statuseditor', recordId: 1,
 *     onLoad(data) {}, onSubmit(context) {}, onSave(context, response) {}, onFail(context, response) {}, onClose() {},
 * })
 *
 * Data API: <button data-toggle="record-editor" data-alias="..." data-record-id="...">
 *
 * Events:
 * - ti:recordEditor.modalShown (window) - detail: {element}; preventDefault() skips onLoad and form bindings
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    if (ti.recordEditor === undefined)
        ti.recordEditor = {}

    // Already loaded (the script can be registered by several widgets)
    if (ti.recordEditor.modal !== undefined)
        return

    // jQuery-style attribute names used by callers (e.g. ariaHidden) → real attribute names
    const ATTRIBUTE_NAMES = {ariaHidden: 'aria-hidden', ariaLabelled: 'aria-labelledby', className: 'class'}

    class RecordEditorModal {
        constructor(options) {
            this.modal = null
            this.modalRootElement = null
            this.modalElement = null

            this.options = Object.assign({}, RecordEditorModal.DEFAULTS, options)

            this.options.attributes = Object.assign({}, {
                id: this.options.alias+'-record-editor-modal',
                ariaLabelled: '#'+this.options.alias+'-record-editor-modal',
            }, this.options.attributes)

            this.init()
            this.show()
        }

        dispose() {
            if (this.modalElement) this.modalElement.remove()
            if (this.modalRootElement) this.modalRootElement.remove()
            this.modalElement = null
            this.modalRootElement = null
            delete RecordEditorModal.DEFAULTS.recordDataCache[this.options.alias]
        }

        init() {
            const root = this.modalRootElement = document.createElement('div')
            Object.keys(this.options.attributes).forEach((name) => {
                const value = this.options.attributes[name]
                if (value === undefined || value === null) return
                root.setAttribute(ATTRIBUTE_NAMES[name] || name, value)
            })

            root.addEventListener('hide.bs.modal', (event) => this.onModalHidden(event), {once: true})
            root.addEventListener('shown.bs.modal', (event) => this.onModalShown(event), {once: true})
        }

        show() {
            this.modalRootElement.innerHTML =
                '<div class="modal-dialog"><div class="modal-content"><div class="modal-body"><div class="text-center">'
                +'<div class="ti-loading spinner-border fa-3x fa-fw" role="status"></div><div class="fw-bold mt-2">Loading...</div>'
                +'</div></div></div></div>'

            document.body.append(this.modalRootElement)

            this.modal = new bootstrap.Modal(this.modalRootElement)
            this.modal.show()
        }

        hide() {
            if (this.modalElement)
                this.modal.hide()
        }

        isOwnForm(context) {
            const form = this.modalElement ? this.modalElement.querySelector('form') : null
            return form && ti.utils.data(form, 'request') === context.handler
        }

        handleFormSetup(event) {
            const {context} = event.detail
            if (!this.isOwnForm(context))
                return

            if (this.options.onSubmit !== undefined)
                this.options.onSubmit.call(this, context)
        }

        handleFormError(event) {
            const {context, response} = event.detail
            if (!this.isOwnForm(context))
                return

            if (this.options.onFail !== undefined)
                this.options.onFail.call(this, context, response)
        }

        handleFormDone(event) {
            const {context, response} = event.detail
            if (!this.isOwnForm(context))
                return

            if (this.options.onSave !== undefined)
                this.options.onSave.call(this, context, response)
        }

        onRecordLoaded(data) {
            ti.utils.insertHTML(this.modalElement, data.result)

            if (ti.trigger(window, 'ti:recordEditor.modalShown', {element: this.modalElement}, {bubbles: false}).defaultPrevented) return

            if (this.options.onLoad !== undefined)
                this.options.onLoad.call(this, data)

            const form = this.modalElement.querySelector('form')
            if (!form) return

            form.addEventListener('ti:ajaxSetup', (event) => this.handleFormSetup(event))
            form.addEventListener('ti:ajaxError', (event) => this.handleFormError(event))
            form.addEventListener('ti:ajaxDone', (event) => this.handleFormDone(event))
        }

        onModalHidden(event) {
            this.dispose()

            if (this.options.onClose !== undefined)
                this.options.onClose.call(this)
        }

        onModalShown(event) {
            const handler = this.options.handler ? this.options.handler : this.options.alias+'::onLoadRecord',
                recordData = this.options.recordData ? this.options.recordData : {recordId: this.options.recordId}

            this.modalElement = event.target

            if (this.options.alias)
                RecordEditorModal.DEFAULTS.recordDataCache[this.options.alias] = recordData

            ti.request(handler, {
                data: recordData,
            }).then((data) => this.onRecordLoaded(data)).catch(() => {
                if (this.modalElement) bootstrap.Modal.getOrCreateInstance(this.modalElement).hide()
            })
        }
    }

    RecordEditorModal.DEFAULTS = {
        alias: undefined,
        handler: undefined,
        recordId: undefined,
        recordData: undefined,
        onLoad: undefined,
        onSubmit: undefined,
        onSave: undefined,
        onFail: undefined,
        onClose: undefined,
        attributes: {
            class: 'record-editor-modal modal fade',
            role: 'dialog',
            tabindex: -1,
            ariaHidden: true,
        },
        recordDataCache: {},
    }

    ti.recordEditor.modal = RecordEditorModal

    ti.on(document, 'click', '[data-toggle="record-editor"]', function (event, button) {
        const options = Object.assign({
            onSave: function () {
                this.hide()
            },
        }, ti.utils.dataOptions(button))

        event.preventDefault()

        new ti.recordEditor.modal(options)
    })

    ti.request.headerProviders.push(function () {
        if (Object.keys(RecordEditorModal.DEFAULTS.recordDataCache).length) {
            return {'X-IGNITER-RECORD-EDITOR-REQUEST-DATA': JSON.stringify(RecordEditorModal.DEFAULTS.recordDataCache)}
        }
    })
})();
