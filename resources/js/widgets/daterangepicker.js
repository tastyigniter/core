/*
 * Date range picker control (flatpickr)
 *
 * Data attributes:
 * - data-control="daterangepicker" - enables the plugin on an element
 * - data-single-date-picker - false for a range with preset ranges (default true)
 * - data-time-picker - true to pick a time too
 * - data-locale - JSON, {"format": "MMM D, YYYY"} (moment.js format tokens)
 *
 * Child elements:
 * - [data-datepicker-trigger] - the visible input
 * - [data-datepicker-input] - hidden input for a single date
 * - [data-datepicker-range-start] / [data-datepicker-range-end] - hidden inputs for a range
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class DateRangePickerControl {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.picker = null

            this.initPicker()
        }

        presetRanges() {
            return {
                'Today': [moment().startOf('day'), moment().endOf('day')],
                'Yesterday': [moment().subtract(1, 'days').startOf('day'), moment().subtract(1, 'days').endOf('day')],
                'Last 7 Days': [moment().subtract(6, 'days').startOf('day'), moment().endOf('day')],
                'Last 30 Days': [moment().subtract(29, 'days').startOf('day'), moment().endOf('day')],
                'This Month': [moment().startOf('month').startOf('day'), moment().endOf('month').endOf('day')],
                'Last Month': [moment().subtract(1, 'month').startOf('month').startOf('day'), moment().subtract(1, 'month').endOf('month').endOf('day')],
                'Lifetime': ['', ''],
            }
        }

        input(selector) {
            return this.el.querySelector(selector)
        }

        initPicker() {
            const options = this.options,
                trigger = this.input('[data-datepicker-trigger]'),
                format = (options.locale && options.locale.format) || DateRangePickerControl.DEFAULTS.locale.format

            if (!trigger) return

            const config = Object.assign(flatpickrMomentFormat(format), {
                mode: options.singleDatePicker ? 'single' : 'range',
                enableTime: !!options.timePicker,
                position: options.opens === 'left' ? 'auto right' : 'auto left',
                allowInput: false,
                clickOpens: !trigger.disabled,
                plugins: [],
            })

            if (options.singleDatePicker) {
                const dateInput = this.input('[data-datepicker-input]')
                if (dateInput && dateInput.value) config.defaultDate = moment(dateInput.value).toDate()
            } else {
                const start = this.input('[data-datepicker-range-start]'),
                    end = this.input('[data-datepicker-range-end]')

                if (start && end && start.value && end.value) {
                    config.defaultDate = [moment(start.value).toDate(), moment(end.value).toDate()]
                }

                config.plugins.push(flatpickrPresetsPlugin(this.presetRanges(), (s, e, label) => this.onDateSelected(s, e, label)))
            }

            config.onClose = (selectedDates) => {
                if (options.singleDatePicker) {
                    if (selectedDates.length) this.onDateSelected(moment(selectedDates[0]), moment(selectedDates[0]))
                } else if (selectedDates.length === 2) {
                    const end = moment(selectedDates[1])
                    this.onDateSelected(moment(selectedDates[0]), options.timePicker ? end : end.endOf('day'))
                }
            }

            this.picker = flatpickr(trigger, config)
        }

        onDateSelected(start, end, label, initialize) {
            const format = this.options.timePicker ? 'YYYY-MM-DD HH:mm:ss' : 'YYYY-MM-DD'
            let inputChanged

            if (!this.options.singleDatePicker) {
                const startInput = this.input('[data-datepicker-range-start]'),
                    endInput = this.input('[data-datepicker-range-end]'),
                    startValue = startInput.value,
                    endValue = endInput.value

                startInput.value = start.isValid() ? start.format(format) : ''
                endInput.value = end.isValid() ? end.format(format) : ''

                inputChanged = startValue != startInput.value || endValue != endInput.value
            } else {
                const dateInput = this.input('[data-datepicker-input]'),
                    dateValue = dateInput.value

                dateInput.value = start.format(format)

                inputChanged = dateValue != dateInput.value
            }

            if (!initialize && inputChanged) {
                const form = this.el.closest('form')
                if (form) form.requestSubmit ? form.requestSubmit() : form.submit()
            }
        }

        unbind() {
            if (this.picker) this.picker.destroy()
            this.picker = null
            ti.widget.forget(this.el, 'dateRangePickerControl')
        }
    }

    DateRangePickerControl.DEFAULTS = {
        opens: 'right',
        singleDatePicker: true,
        timePicker: false,
        locale: {
            format: 'MMM D, YYYY',
        },
    }

    ti.widget('dateRangePickerControl', DateRangePickerControl, {selector: '[data-control="daterangepicker"]'})
})();
