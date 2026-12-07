/*
 * Form widget
 *
 * Data attributes:
 * - data-control="formwidget" - enables the plugin on an element
 * - data-alias - widget alias used for handler names
 * - data-refresh-data - extra data sent when refreshing dependant fields
 *
 * JavaScript API:
 * ti.widget.get(el, 'formWidget')
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData, extend, isVisible, stringToObj} = ti.utils

    class FormWidget {
        constructor(element, options) {
            this.el = element
            this.formTabs = this.el.querySelectorAll('[data-control="form-tabs"]')
            this.options = options || {}
            this.fieldElementCache = null
            this.dependantHandlers = []

            this.dependantUpdateInterval = 300
            this.dependantUpdateTimers = {}

            this.init()
        }

        init() {
            this.form = this.el.closest('form')

            this.registerHandlers()
            this.bindDependants()

            this.el.querySelectorAll('[data-control="inputmask"]').forEach((input) => Inputmask().mask(input))

            this.onDispose = () => this.dispose()
            this.el.addEventListener('ti:control.dispose', this.onDispose, {once: true})
        }

        registerHandlers() {
            this.formTabs.forEach((tabs) => {
                ti.on(tabs, 'show.bs.tab', 'a[data-bs-toggle="tab"]', (event) => this.onTabShown(event))
            })
            ti.on(this.el, 'click', '[data-field-checkboxlist-all], [data-field-checkboxlist-none]', (event, link) => this.onCheckboxListToggle(event, link))
        }

        onCheckboxListToggle(event, link) {
            event.preventDefault()

            const checked = link.matches('[data-field-checkboxlist-all]'),
                list = link.closest('.field-checkboxlist')

            if (!list) return

            list.querySelectorAll('input[type="checkbox"]:not(:disabled)').forEach((checkbox) => {
                checkbox.checked = checked
                checkbox.dispatchEvent(new Event('change', {bubbles: true}))
            })
        }

        dispose() {
            this.unbindDependants()

            this.el.removeEventListener('ti:control.dispose', this.onDispose)
            ti.widget.forget(this.el, 'formWidget')

            this.el = null
            this.form = null
            this.options = null
            this.fieldElementCache = null
        }

        getFieldElements() {
            if (this.fieldElementCache !== null) {
                return this.fieldElementCache
            }

            const nestedFields = Array.from(this.el.querySelectorAll('[data-control="formwidget"] [data-field-name]'))

            return this.fieldElementCache = Array.from(this.el.querySelectorAll('[data-field-name]'))
                .filter((field) => nestedFields.indexOf(field) === -1)
        }

        bindDependants() {
            const fieldMap = this.getDependants()
            if (!fieldMap) return

            Object.keys(fieldMap).forEach((fieldName) => {
                const selector = '[data-field-name="'+fieldName+'"]'
                const handler = () => this.onRefreshDependants(fieldName, fieldMap[fieldName])
                ti.on(document, 'change', selector, handler)
                this.dependantHandlers.push([selector, handler])
            })
        }

        unbindDependants() {
            this.dependantHandlers.forEach(([selector, handler]) => ti.off(document, 'change', selector, handler))
            this.dependantHandlers = []
        }

        getDependants() {
            if (!this.el.querySelector('[data-field-depends]')) {
                return
            }

            const fieldMap = {}

            this.getFieldElements().filter((field) => field.matches('[data-field-depends]')).forEach((field) => {
                const name = getData(field, 'field-name'),
                    depends = getData(field, 'field-depends') || []

                depends.forEach((depend) => {
                    if (!fieldMap[depend]) {
                        fieldMap[depend] = {fields: []}
                    }

                    fieldMap[depend].fields.push(name)
                })
            })

            return fieldMap
        }

        // EVENT HANDLERS
        // ============================

        onTabShown(event) {
            // Forms shown in a modal do not remember their tab, so switching tabs sends nothing.
            if (this.options.storeActiveTab === false) {
                return
            }

            const selectedTab = event.target.getAttribute('href')

            ti.request(this.form || this.el, this.options.alias+'::onActiveTab', {
                data: {tab: selectedTab},
            }).catch(() => {})
        }

        onRefreshDependants(fieldName, toRefresh) {
            const formEl = this.form || this.el,
                fieldElements = this.getFieldElements()

            if (this.dependantUpdateTimers[fieldName] !== undefined) {
                window.clearTimeout(this.dependantUpdateTimers[fieldName])
            }

            this.dependantUpdateTimers[fieldName] = window.setTimeout(() => {
                const refreshData = extend({},
                    toRefresh,
                    stringToObj('data-refresh-data', this.options.refreshData),
                )

                ti.request(formEl, this.options.alias+'::onRefresh', {
                    data: refreshData,
                }).then(() => {
                    toRefresh.fields.forEach((field) => {
                        document.querySelectorAll('[data-field-name="'+field+'"]').forEach((el) => {
                            el.dispatchEvent(new Event('change', {bubbles: true}))
                            ti.progressIndicator(el, 'hide')
                        })
                    })
                }).catch(() => {})
            }, this.dependantUpdateInterval)

            toRefresh.fields.forEach((field) => {
                fieldElements
                    .filter((el) => el.matches('[data-field-name="'+field+'"]') && isVisible(el))
                    .forEach((el) => {
                        el.classList.add('progress-indicator-container', 'size-form-field')
                        ti.progressIndicator(el)
                    })
            })
        }
    }

    FormWidget.DEFAULTS = {
        alias: null,
        storeActiveTab: true,
        refreshData: {},
    }

    ti.widget('formWidget', FormWidget, {selector: '[data-control="formwidget"]'})
})();
