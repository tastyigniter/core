/*
 * Field Repeater plugin
 *
 * Data attributes:
 * - data-control="repeater" - enables the plugin on an element
 *
 * Events (window):
 * - ti:repeater.itemAdded
 * - ti:repeater.itemRemoved
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    class Repeater {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.appendTo = this.el.querySelector(this.options.appendTo)
            this.sortable = null
            this.sortableContainer = this.el.querySelector(this.options.sortableContainer)

            this.init()
        }

        init() {
            ti.on(this.el, 'click', '[data-control="add-item"]', (event, target) => this.addItem(event, target))
            ti.on(this.el, 'click', '[data-control="remove-item"]', (event, target) => this.removeItem(event, target))

            this.bindSorting()
        }

        bindSorting() {
            const sortableOptions = {
                handle: this.options.sortableHandle,

                ghostClass: "sortable-ghost",  // Class name for the drop placeholder
                chosenClass: "sortable-chosen",  // Class name for the chosen item
                dragClass: "sortable-drag",  // Class name for the dragging item
                fallbackClass: "sortable-fallback",  // Class name for the cloned DOM Element when using forceFallback
            }

            if (this.sortableContainer)
                this.sortable = Sortable.create(this.sortableContainer, sortableOptions)
        }

        unbind() {
            if (this.sortable) this.sortable.destroy()
            ti.widget.forget(this.el, 'repeater')
        }

        removeItem(event, element) {
            const target = getData(element, 'target'),
                prompt = getData(element, 'prompt')

            const remove = () => {
                if (target) document.querySelectorAll(target).forEach((el) => el.remove())

                ti.trigger(window, 'ti:repeater.itemRemoved', {}, {bubbles: false})
            }

            if (prompt && String(prompt).length) {
                ti.flashMessage.confirm(prompt, remove)

                return false
            }

            remove()
        }

        addItem(event) {
            const template = this.el.querySelector('[data-repeater-template]')

            if (!template) {
                throw new Error("No template element found with attribute [data-repeater-template]")
            }

            const findString = String(getData(template, 'find')),
                find = new RegExp(findString, "g"),
                secFind = new RegExp(findString.replace(/_/g, '-'), "g"),
                replace = getData(template, 'replace')

            if (this.appendTo) {
                this.appendTo.querySelectorAll('.repeater-item-placeholder').forEach((el) => el.remove())
                ti.utils.insertHTML(this.appendTo, template.innerHTML.replace(find, replace).replace(secFind, replace), 'append')
            }

            template.dataset.replace = parseInt(replace)+1

            ti.render.trigger()

            ti.trigger(window, 'ti:repeater.itemAdded', {}, {bubbles: false})
        }
    }

    Repeater.DEFAULTS = {
        appendTo: 'table.repeater-items > tbody',
        sortableContainer: 'table.repeater-items > tbody',
        sortableHandle: '.repeater-item-handle',
    }

    ti.widget('repeater', Repeater)
})();
