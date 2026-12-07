/*
 * flatpickr preset ranges plugin (replaces daterangepicker's "ranges" sidebar)
 *
 * flatpickr(input, {
 *     mode: 'range',
 *     plugins: [flatpickrPresetsPlugin({
 *         'Today': [moment().startOf('day'), moment().endOf('day')],
 *         'Lifetime': ['', ''],   // clears the selection
 *     }, onSelect)],
 * })
 *
 * onSelect(start, end, label) is called with moment objects (invalid moments for an empty range).
 *
 * Also exposes flatpickrMomentFormat: flatpickr options that format/parse dates with moment.js tokens,
 * so existing format strings (e.g. 'MMM D, YYYY') keep working.
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    window.flatpickrMomentFormat = function (format) {
        return {
            dateFormat: format,
            altFormat: format,
            // Day cell labels (flatpickr's default 'F j, Y' is not a moment format)
            ariaDateFormat: 'MMMM D, YYYY',
            formatDate: (date, fmt) => moment(date).format(fmt),
            parseDate: (value, fmt) => {
                const parsed = moment(value, fmt)
                return parsed.isValid() ? parsed.toDate() : undefined
            },
        }
    }

    window.flatpickrPresetsPlugin = function (ranges, onSelect) {
        return function (fp) {
            return {
                onReady() {
                    if (!ranges || fp.calendarContainer.querySelector('.flatpickr-presets')) return

                    fp.calendarContainer.classList.add('has-presets')

                    const list = document.createElement('ul')
                    list.className = 'flatpickr-presets list-unstyled mb-0'

                    Object.keys(ranges).forEach((label) => {
                        const [start, end] = ranges[label]
                        const item = document.createElement('li')
                        const button = document.createElement('button')
                        button.type = 'button'
                        button.className = 'flatpickr-preset'
                        button.textContent = label
                        button.addEventListener('click', () => {
                            const startDate = moment(start), endDate = moment(end)
                            if (start === '' || end === '') {
                                fp.clear(false)
                            } else {
                                fp.setDate([startDate.toDate(), endDate.toDate()], false)
                            }
                            list.querySelectorAll('.active').forEach((el) => el.classList.remove('active'))
                            button.classList.add('active')
                            fp.close()
                            onSelect && onSelect(startDate, endDate, label)
                        })
                        item.append(button)
                        list.append(item)
                    })

                    // Keep flatpickr's own markup together in one column, next to the presets column
                    const main = document.createElement('div')
                    main.className = 'flatpickr-main'
                    main.append(...fp.calendarContainer.childNodes)
                    fp.calendarContainer.append(list, main)
                },
            }
        }
    }
})();
