/*
 * Language translations editor
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    if (ti.translationsEditor !== undefined) return

    class TranslationsEditor {
        constructor() {
            this.init()
        }

        init() {
            ti.on(document, 'change', '[data-control="string-filter"]', (event) => this.onSubmit(event))
            ti.on(document, 'click', '[data-control="edit-translation"]', (event, el) => this.onToggleEditMode(event, el))
            ti.on(document, 'keyup', '[data-control="search-translations"]', (event) => this.onSubmitSearch(event))
        }

        // EVENT HANDLERS
        // ============================

        onSubmit(event) {
            ti.request(event.target).catch(() => {})
        }

        onSubmitSearch(event) {
            if (event.keyCode === 13) {
                ti.request(event.target).catch(() => {})
            }
        }

        onToggleEditMode(event, el) {
            const container = el.closest('tr'),
                icon = container.querySelector('[data-control="edit-translation"] i'),
                inputName = ti.utils.data(el, 'input-name'),
                source = ti.utils.data(el, 'source'),
                translation = ti.utils.data(el, 'translation')

            if (!container.classList.contains('editing')) {
                container.classList.add('editing')
                if (icon) {
                    icon.classList.remove('fa-pencil')
                    icon.classList.add('fa-xmark-circle')
                }
                container.querySelectorAll('[data-toggle="translation-preview"]').forEach((node) => ti.utils.hide(node))
                container.querySelectorAll('[data-toggle="translation-input"]').forEach((node) => {
                    node.innerHTML = '<input type="hidden" name="'+inputName+'[source]">'
                        +'<textarea rows="1" name="'+inputName+'[translation]" class="form-control"></textarea>'
                })

                container.querySelectorAll('input').forEach((input) => input.value = source === undefined ? '' : source)
                const textarea = container.querySelector('textarea')
                if (textarea) {
                    textarea.textContent = translation === undefined ? '' : translation
                    textarea.focus()
                }
            } else if (el.tagName === 'A') {
                if (confirm('Are you sure you want to cancel editing this translation?')) {
                    container.classList.remove('editing')
                    if (icon) {
                        icon.classList.add('fa-pencil')
                        icon.classList.remove('fa-xmark-circle')
                    }
                    container.querySelectorAll('[data-toggle="translation-preview"]').forEach((node) => ti.utils.show(node))
                    container.querySelectorAll('[data-toggle="translation-input"]').forEach((node) => node.replaceChildren())
                }
            }
        }
    }

    // Bound once with delegated listeners (the jQuery version re-bound on every render)
    ti.translationsEditor = new TranslationsEditor()
})();
