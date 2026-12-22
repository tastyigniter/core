/*
 * Connector form widget
 *
 * Data attributes:
 * - data-control="connector" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class Connector {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.sortable = null
            this.sortableContainer = this.el.querySelector(this.options.sortableContainer)

            this.init()
        }

        init() {
            if (!this.options.editable)
                return

            ti.on(this.el, 'click', '[data-control="load-item"]', (event, button) => this.onLoadItem(event, button))

            this.bindSorting()
        }

        bindSorting() {
            if (!this.sortableContainer) return

            this.sortable = Sortable.create(this.sortableContainer, {
                handle: this.options.sortableHandle,
            })
        }

        unbind() {
            if (this.sortable) this.sortable.destroy()
            ti.widget.forget(this.el, 'connector')
            this.el = null
        }

        // EVENT HANDLERS
        // ============================

        onLoadItem(event, button) {
            new ti.recordEditor.modal({
                alias: this.options.alias,
                recordId: ti.utils.data(button, 'item-id'),
                onSave: function () {
                    this.hide()
                },
            })
        }
    }

    Connector.DEFAULTS = {
        alias: undefined,
        editable: true,
        sortableHandle: '.connector-item-handle',
        sortableContainer: '.field-connector-items',
    }

    ti.widget('connector', Connector)
})();
