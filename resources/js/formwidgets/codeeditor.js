/*
 * Code editor form field control (CodeMirror)
 *
 * Data attributes:
 * - data-control="code-editor" - enables the editor on the wrapper of a <textarea>
 *
 * JavaScript API:
 * ti.widget.get(el, 'codeEditor').editor  // CodeMirror instance
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class CodeEditor {
        constructor(element, options) {
            this.el = element
            this.options = options
            this.textarea = this.el.querySelector(':scope > textarea')
            this.form = this.el.closest('form')
            this.editor = null

            this.init()
        }

        init() {
            this.onDispose = () => this.dispose()
            this.el.addEventListener('ti:control.dispose', this.onDispose, {once: true})

            if (!this.textarea) return

            // Textarea must have an identifier
            if (!this.textarea.getAttribute('id')) {
                this.textarea.setAttribute('id', 'element-'+Math.random().toString(36).substring(7))
            }

            this.registerHandlers()

            this.initCodeMirror()
        }

        registerHandlers() {
            const tabs = this.el.closest('[data-control="form-tabs"]')
            if (!tabs) return

            this.onTabShown = () => this.refreshEditor()
            tabs.querySelectorAll('.nav').forEach((nav) => nav.addEventListener('shown.bs.tab', this.onTabShown))
        }

        unregisterHandlers() {
        }

        dispose() {
            this.unregisterHandlers()

            if (this.editor) this.editor.toTextArea()

            ti.widget.forget(this.el, 'codeEditor')

            this.options = null
            this.el = null
            this.textarea = null
            this.form = null
            this.editor = null
        }

        initCodeMirror() {
            this.editor = CodeMirror.fromTextArea(this.textarea, this.options)
            this.editor.setSize(null, this.options.height)

            if (this.form) this.form.addEventListener('ti:ajaxSetup', () => this.onAjaxSetup())
        }

        refreshEditor() {
            const pane = this.el.closest('.tab-pane')
            if (pane && ti.utils.isVisible(pane)) {
                this.editor.refresh()
            }
        }

        onAjaxSetup() {
            this.editor.save()
        }
    }

    CodeEditor.DEFAULTS = {
        changedSelector: null,
        theme: 'default',
        mode: 'css',
        lineSeparator: null,
        readOnly: false,
        lineNumbers: true,
        dragDrop: false,
        height: 600,
    }

    ti.widget('codeEditor', CodeEditor, {selector: '[data-control="code-editor"]'})

    // BUTTON DEFINITIONS
    // =================

    ti.codeEditorButtons = [
        "paragraphFormat",
        "paragraphStyle",
        "quote",
        "bold",
        "italic",
        "align",
        "formatOL",
        "formatUL",
        "insertTable",
        "insertLink",
        "insertImage",
        "insertVideo",
        "insertAudio",
        "insertFile",
        "insertHR",
        "fullscreen",
        "html",
    ]
})();
