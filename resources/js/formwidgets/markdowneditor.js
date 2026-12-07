/*
 * Markdown editor form field control (EasyMDE)
 *
 * Data attributes:
 * - data-control="markdowneditor" - enables the editor on the wrapper of a <textarea>
 *
 * JavaScript API:
 * ti.widget.get(el, 'markdownEditor').editor  // EasyMDE instance
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class MarkdownEditor {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.textarea = this.el.querySelector('textarea')
            this.editor = null
            this.form = null

            this.init()
        }

        init() {
            // Control must have an identifier
            if (!this.el.getAttribute('id')) {
                this.el.setAttribute('id', 'element-'+Math.random().toString(36).substring(7))
            }

            this.form = this.el.closest('form')

            this.initEditor()
        }

        dispose() {
            ti.widget.forget(this.el, 'markdownEditor')

            this.el = null
            this.textarea = null
            this.toolbar = null
            this.editor = null
            this.form = null

            this.options = null
        }

        initEditor() {
            this.options.element = this.textarea
            this.editor = new EasyMDE(this.options)

            this.editor.codemirror.setSize(null, this.options.height)
        }

        //
        // Media Manager
        //

        launchMediaManager(onSuccess) {
            new ti.mediaManager.popup({
                alias: 'timediamanager',
                cropAndInsertButton: true,
                onInsert: function (items) {
                    if (!items.length) {
                        alert('Please select image(s) to insert.')
                        return
                    }

                    if (items.length > 1) {
                        alert('Please select a single item.')
                        return
                    }

                    let publicUrl
                    for (let i = 0, len = items.length; i < len; i++) {
                        publicUrl = items[i].publicUrl
                    }

                    // Spaces in URLs break Markdown syntax
                    publicUrl = publicUrl.replace(/\s/g, '%20')

                    onSuccess(publicUrl)

                    this.hide()
                },
            })
        }
    }

    MarkdownEditor.DEFAULTS = {
        vendorPath: '/',
        refreshHandler: null,
        viewMode: 'tab',
        element: null,
        forceSync: true,
        autoDownloadFontAwesome: false,
        height: 400,
        toolbar: ['bold', 'italic', 'heading',
            '|', 'quote', 'unordered-list', 'ordered-list',
            '|', 'link', 'image', 'table', 'horizontal-rule',
            '|', 'preview', 'side-by-side', 'fullscreen'],
    }

    ti.widget('markdownEditor', MarkdownEditor, {selector: '[data-control="markdowneditor"]'})

    // BUTTON DEFINITIONS
    // =================

    ti.markdownEditorButtons = {}
})();
