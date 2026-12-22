/*
 * Components form widget
 *
 * Data attributes:
 * - data-control="components" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    class Components {
        constructor(element, options) {
            this.el = element
            this.options = options

            this.init()
            this.initSortable()
        }

        init() {
            ti.on(this.el, 'change', '[data-component-control="attach"]', (event, select) => this.onAttachComponent(event, select))
            ti.on(this.el, 'click', '[data-component-control="load"]', (event, button) => this.onLoadComponent(event, button))
            ti.on(this.el, 'click', '[data-component-control="remove"]', (event, button) => this.onRemoveComponent(event, button))
        }

        initSortable() {
            const sortableContainer = this.el.querySelector(this.options.sortableContainer)
            if (!sortableContainer) return

            Sortable.create(sortableContainer, {
                handle: '.handle',
                animation: 150,
            })
        }

        // EVENT HANDLERS
        // ============================

        onAttachComponent(event, select) {
            const componentAlias = select.value

            select.disabled = true
            ti.request(this.options.attachHandler, {
                data: {recordId: componentAlias},
            }).catch(() => {}).finally(() => {
                select.disabled = false
            })
        }

        onLoadComponent(event, button) {
            const container = this.el.querySelector('.components-container'),
                component = button.closest('[data-control="component"]'),
                componentAlias = getData(component, 'component-alias'),
                componentContext = getData(button, 'component-context')

            new ti.recordEditor.modal({
                alias: this.options.alias,
                recordData: {'context': componentContext, 'alias': componentAlias},
                onSave: function () {
                    this.hide()
                    const last = container ? container.querySelector('.components-item:last-child') : null
                    if (last) container.scrollTo({left: last.offsetLeft, behavior: 'smooth'})
                },
            })
        }

        onRemoveComponent(event, button) {
            const prompt = getData(button, 'prompt'),
                component = button.closest('[data-control="component"]'),
                componentAlias = getData(component, 'component-alias')

            if (prompt && String(prompt).length && !confirm(prompt))
                return false

            ti.loadingIndicator.show()
            ti.request(this.options.removeHandler, {
                data: {code: componentAlias},
            }).then(() => {
                component.remove()
            }).catch(() => {}).finally(() => {
                ti.loadingIndicator.hide()
            })
        }
    }

    Components.DEFAULTS = {
        alias: undefined,
        attachHandler: undefined,
        removeHandler: undefined,
        sortableContainer: '.is-sortable',
    }

    ti.widget('components', Components)
})();
