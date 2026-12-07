/*
 * Dashboard container widget
 *
 * Data attributes:
 * - data-control="dashboard-container" - enables the dashboard container plugin
 *
 * JavaScript API:
 * ti.widget.get(el, 'dashboardContainer')
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const hideProgressIndicators = () => {
        document.querySelectorAll('.dashboard-widgets .progress-indicator').forEach((el) => {
            el.setAttribute('style', 'display: none !important;')
        })
    }

    class DashboardContainer {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.toolbar = this.el.querySelector('[data-container-toolbar]')
            this.dateRangeEl = (this.toolbar || this.el).querySelector(options.dateRangeSelector)

            this.init()
            this.initSortable()
            this.initDateRange()
        }

        init() {
            this.fetchWidgets()

            ti.on(this.el, 'click', '[data-control="remove-widget"]', (event, btn) => {
                if (!confirm('Are you sure you want to do this?'))
                    return false

                const widgetItem = btn.closest('div.widget-item'),
                    aliasInput = widgetItem ? widgetItem.querySelector('[data-widget-alias]') : null

                ti.loadingIndicator.show()
                ti.request(btn, this.options.alias+'::onRemoveWidget', {
                    data: {
                        'alias': aliasInput ? aliasInput.value : undefined,
                    },
                }).then(() => {
                    const col = btn.closest('div.col')
                    if (col) col.remove()
                }).catch(() => {}).finally(() => {
                    ti.loadingIndicator.hide()
                })
            })
        }

        initSortable() {
            window.addEventListener('ti:ajaxUpdateComplete', () => {
                const sortableContainer = this.el.querySelector(this.options.sortableContainer)
                if (sortableContainer) {
                    Sortable.create(sortableContainer, {
                        handle: '.handle',
                        onSort: () => this.onSortWidgets(),
                    })
                }
            })
        }

        initDateRange() {
            if (!this.dateRangeEl) return

            const data = ti.utils.dataOptions(this.dateRangeEl),
                startDate = data.startDate ? moment(data.startDate) : moment().subtract(29, 'days'),
                endDate = data.endDate ? moment(data.endDate) : moment()

            // The range last sent to the server, by day; closing the picker without changing it sends nothing
            this.appliedRange = this.rangeKey(startDate, endDate)

            // flatpickr needs an input; the toolbar button only opens it
            const input = document.createElement('input')
            input.type = 'text'
            input.className = 'd-none'
            input.setAttribute('aria-hidden', 'true')
            input.tabIndex = -1
            this.dateRangeEl.after(input)

            this.picker = flatpickr(input, Object.assign(flatpickrMomentFormat(this.options.dateRangeFormat), {
                mode: 'range',
                defaultDate: [startDate.toDate(), endDate.toDate()],
                positionElement: this.dateRangeEl,
                position: 'auto right',
                plugins: [flatpickrPresetsPlugin(DashboardContainer.presetRanges(), (start, end) => this.onDateRangeSelected(start, end))],
                onClose: (selectedDates, dateStr, fp) => {
                    if (fp._tiPresetSelected) {
                        fp._tiPresetSelected = false
                        return
                    }
                    if (selectedDates.length !== 2) return

                    const start = moment(selectedDates[0]).startOf('day'),
                        end = moment(selectedDates[1]).endOf('day')

                    if (this.rangeKey(start, end) !== this.appliedRange) {
                        this.onDateRangeSelected(start, end)
                    }
                },
            }))

            // Presets call onDateRangeSelected themselves; skip the onClose that follows
            this.picker.calendarContainer.addEventListener('click', (event) => {
                if (event.target.closest('.flatpickr-preset')) this.picker._tiPresetSelected = true
            }, true)

            this.dateRangeEl.addEventListener('click', (event) => {
                event.preventDefault()
                this.picker.toggle()
            })
        }

        rangeKey(start, end) {
            return moment(start).format('YYYY-MM-DD')+'|'+moment(end).format('YYYY-MM-DD')
        }

        onSortWidgets() {
            const aliases = [],
                sortOrders = []

            this.el.querySelectorAll('[data-widget-alias]').forEach((el) => aliases.push(el.value))
            this.el.querySelectorAll('[data-widget-priority]').forEach((el) => sortOrders.push(el.value))

            ti.request(this.options.alias+'::onSetWidgetPriorities', {
                data: {
                    'aliases': aliases,
                    'priorities': sortOrders,
                },
            }).catch(() => {})
        }

        onDateRangeSelected(start, end) {
            this.appliedRange = this.rangeKey(start, end)

            this.dateRangeEl.querySelectorAll('span').forEach((span) => {
                span.innerHTML = start.format(this.options.dateRangeFormat)+' - '+end.format(this.options.dateRangeFormat)
            })

            document.querySelectorAll('.dashboard-widgets .progress-indicator').forEach((el) => {
                el.removeAttribute('style')
                ti.utils.show(el)
            })

            ti.request(this.dateRangeEl, this.options.alias+'::onSetDateRange', {
                data: {start: start.toISOString(), end: end.toISOString()},
            }).catch(() => {}).finally(hideProgressIndicators)
        }

        fetchWidgets() {
            ti.request(this.options.alias+'::onRenderWidgets').catch(() => {}).finally(hideProgressIndicators)
        }
    }

    DashboardContainer.DEFAULTS = {
        alias: undefined,
        breakpoint: 768,
        columns: 10,
        sortableContainer: '.is-sortable',
        dateRangeFormat: 'MMMM D, YYYY hh:mm A',
        dateRangeSelector: '[data-control="daterange"]',
    }

    DashboardContainer.presetRanges = () => ({
        'Today': [moment().startOf('day'), moment().endOf('day')],
        'Yesterday': [moment().subtract(1, 'days').startOf('day'), moment().subtract(1, 'days').endOf('day')],
        'Last 7 Days': [moment().subtract(6, 'days').startOf('day'), moment()],
        'Last 30 Days': [moment().subtract(29, 'days').startOf('day'), moment()],
        'This Month': [moment().startOf('month'), moment().endOf('month')],
        'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
    })

    ti.widget('dashboardContainer', DashboardContainer, {selector: '[data-control="dashboard-container"]'})
})();
