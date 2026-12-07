/*
 * Status editor form widget
 *
 * Data attributes:
 * - data-control="status-editor" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    class StatusEditor {
        constructor(element, options) {
            this.el = element
            this.options = options
            this.editorModal = null

            this.init()
        }

        dispose() {
            if (this.editorModal) this.editorModal.dispose()
            this.editorModal = null
        }

        init() {
            ti.on(this.el, 'click', '[data-editor-control]', (event, target) => this.onControlClick(event, target))
            ti.on(document, 'change', '[data-status-value]', (event, target) => this.onStatusChanged(event, target))
            ti.on(document, 'change', '[data-assign-group]', (event, target) => this.onAssignGroupChanged(event, target))
        }

        loadRecordForm(event, button) {
            this.editorModal = new ti.recordEditor.modal({
                alias: this.options.alias,
                recordId: getData(button, 'editor-control'),
                onSave: function () {
                    this.hide()
                },
            })
        }

        propFormFields(form, status) {
            if (!form)
                return

            form.querySelectorAll('[data-status-value], [data-status-comment], [data-status-notify], [data-assign-group], [data-assign-staff]')
                .forEach((el) => el.disabled = status)
        }

        updateFormFields(form, status) {
            if (!form)
                return

            form.querySelectorAll('[data-status-comment]').forEach((el) => el.innerHTML = status.status_comment)
            form.querySelectorAll('[data-status-notify]').forEach((el) => el.checked = !!status.notify_customer)
        }

        // EVENT HANDLERS
        // ============================

        onControlClick(event, target) {
            switch (getData(target, 'editor-control')) {
                case 'load-status':
                case 'load-assignee':
                    this.loadRecordForm(event, target)
                    break
                case 'load-assigndee':
                    this.loadAssigneeForm(event, target)
                    break
            }
        }

        onStatusChanged(event, el) {
            const form = el.closest('form')

            this.propFormFields(form, true)
            ti.request(this.options.alias+'::onLoadStatus', {
                data: {statusId: el.value},
            }).finally(() => {
                this.propFormFields(form, false)
            }).then((json) => {
                this.updateFormFields(form, json)
            }).catch(() => {})
        }

        onAssignGroupChanged(event, el) {
            const form = el.closest('form')

            this.propFormFields(form, true)
            ti.request(this.options.alias+'::onLoadAssigneeList', {
                data: {groupId: el.value},
            }).catch(() => {}).finally(() => {
                this.propFormFields(form, false)
            })
        }
    }

    StatusEditor.DEFAULTS = {
        data: {},
        alias: undefined,
    }

    ti.widget('statusEditor', StatusEditor, {selector: '[data-control="status-editor"]'})
})();
