/*
 * Rich text editor form field control (WYSIWYG, Jodit)
 *
 * Data attributes:
 * - data-control="rich-editor" - enables the editor on the wrapper of a <textarea>
 * - data-height - editor height in pixels
 *
 * JavaScript API:
 * const richEditor = ti.widget.get(el, 'richEditor')
 * richEditor.editor          // Jodit instance
 * richEditor.getContent() / richEditor.setContent(html)
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class RichEditor {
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

            this.initEditor()
        }

        registerHandlers() {
        }

        unregisterHandlers() {
        }

        dispose() {
            this.unregisterHandlers()

            if (this.editor) this.editor.destruct()

            ti.widget.forget(this.el, 'richEditor')

            this.options = null
            this.el = null
            this.textarea = null
            this.form = null
            this.editor = null
        }

        initEditor() {
            const buttons = (this.options.buttons || RichEditor.DEFAULTS.buttons).slice()

            const config = Object.assign({}, RichEditor.JODIT_DEFAULTS, {
                height: this.options.height,
                language: this.options.language || 'auto',
                buttons: buttons,
                buttonsMD: buttons,
                buttonsSM: buttons,
                buttonsXS: buttons,
                controls: {
                    mediafinder: {
                        name: 'mediafinder',
                        icon: 'image',
                        tooltip: 'Insert media',
                        exec: () => this.onShowImageDialog(),
                    },
                },
            }, this.options.jodit || {})

            this.editor = Jodit.make(this.textarea, config)
        }

        getContent() {
            return this.editor ? this.editor.value : (this.textarea ? this.textarea.value : '')
        }

        setContent(html) {
            if (this.editor) this.editor.value = html
            else if (this.textarea) this.textarea.value = html
        }

        onShowImageDialog() {
            const self = this

            new ti.mediaManager.modal({
                alias: "mediamanager",
                selectMode: this.options.mediaSelectMode,
                chooseButton: true,
                chooseButtonText: this.options.chooseButtonText,
                onInsert: function (items) {
                    if (!items.length) {
                        alert("Please select image(s) to insert.")
                        return
                    }

                    self.insertImageFromMediaPopup(items)

                    this.hide()
                },
            })
        }

        insertImageFromMediaPopup(items) {
            for (let i = 0, len = items.length; i < len; i++) {
                const item = items[i].querySelector("[data-media-item]"),
                    filename = item.getAttribute('data-media-item-name'),
                    url = item.getAttribute('data-media-item-url')

                this.editor.selection.insertImage(url, {alt: filename})
            }
        }
    }

    RichEditor.DEFAULTS = {
        mediaSelectMode: "multi",
        chooseButtonText: 'Insert',
        height: 300,
        // Toolbar equivalent to the former summernote toolbar:
        // style | bold underline clear | fontname | color | ul ol paragraph | table | link mediafinder | fullscreen codeview help
        buttons: [
            'paragraph', '|',
            'bold', 'underline', 'eraser', '|',
            'font', '|',
            'brush', '|',
            'ul', 'ol', 'align', '|',
            'table', '|',
            'link', 'mediafinder', '|',
            'fullsize', 'source', 'about',
        ],
    }

    RichEditor.JODIT_DEFAULTS = {
        toolbarAdaptive: false,
        showCharsCounter: false,
        showWordsCounter: false,
        showXPathInStatusbar: false,
        askBeforePasteHTML: false,
        askBeforePasteFromWord: false,
        defaultActionOnPaste: 'insert_clear_html',
    }

    ti.widget('richEditor', RichEditor, {selector: '[data-control="rich-editor"]'})
})();
