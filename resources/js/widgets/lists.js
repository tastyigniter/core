// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    // Submit list filter form on select change
    ti.on(document, 'change', '.filter-scope select, .filter-scope input[type="checkbox"], .filter-scope input[type="date"]', function (event, el) {
        const form = el.closest('form')
        if (form) form.requestSubmit ? form.requestSubmit() : form.submit()
    })

    // List setup form sortables
    ti.ready(function () {
        const content = document.getElementById('lists-setup-modal-content')
        if (!content) return

        content.addEventListener('ti:ajaxUpdate', function () {
            const sortable = document.getElementById('lists-setup-sortable')
            if (sortable) {
                Sortable.create(sortable, {
                    handle: '.form-check-handle',
                })
            }
        })
    })

    // Bulk actions
    ti.ready(function () {
        // The list is redrawn by AJAX (search, sort, filter, refresh), which replaces
        // the bulk actions bar, so look its elements up on every use.
        const checkedSelector = '.list-table input[name*=checked]:checked'

        const bulkActionsContainer = () => document.querySelector('[data-control="bulk-actions"]')
        const checkedCount = () => document.querySelectorAll(checkedSelector).length
        const totalRecords = () => {
            const container = bulkActionsContainer()
            return container ? getData(container, 'action-total-records') : 0
        }
        const setCounter = (value) => document.querySelectorAll('[data-action-counter]').forEach((el) => el.innerHTML = value)
        const setSelectAllDisabled = (disabled) => document.querySelectorAll('[data-action-select-all]').forEach((el) => el.disabled = disabled)

        ti.on(document, 'change', '.list-table input[name*=checked]', function (event, el) {
            onChangeListCheckboxes(el)
        })

        ti.on(document, 'change', '.list-table input[id^="checkboxAll-"]', function (event, el) {
            document.querySelectorAll('input[id^="checkboxAll-"]').forEach((checkbox) => checkbox.checked = el.checked)
            document.querySelectorAll('[data-control="check-total-records"]').forEach((button) => {
                button.classList.toggle('hide', !(el.checked && parseInt(totalRecords()) > checkedCount()))
            })
            onChangeListCheckboxes(el)
        })

        ti.on(document, 'click', '[data-control="check-total-records"]', function (event, el) {
            el.classList.toggle('active')
            setSelectAllDisabled(!el.classList.contains('active'))
            setCounter(el.classList.contains('active') ? totalRecords() : checkedCount())
        })

        document.querySelectorAll(checkedSelector).forEach((checkbox) => {
            checkbox.dispatchEvent(new Event('change', {bubbles: true}))
        })

        function onChangeListCheckboxes(el) {
            const counter = checkedCount(),
                container = bulkActionsContainer()

            if (container && el.checked) {
                container.classList.remove('hide')
            }

            if (container && counter < 1) {
                container.classList.add('hide')
            }

            setCounter(counter)
            setSelectAllDisabled(true)
        }
    })

    // List auto-refresh
    ti.ready(function () {
        const pendingRequests = {}

        document.querySelectorAll('[data-list-refresh-interval]').forEach((el) => {
            const id = el.getAttribute('id'),
                interval = parseInt(getData(el, 'list-refresh-interval'), 10),
                handler = getData(el, 'list-refresh-handler')

            if (!id || !interval || !handler)
                return

            scheduleRefresh(id, handler, interval * 1000)
        })

        // A fresh lookup by id is required on every tick because onRefresh
        // replaces the list root element (~#id), leaving any cached
        // element reference detached.
        function scheduleRefresh(id, handler, delay) {
            setTimeout(function () {
                const list = document.getElementById(id)

                if (!list)
                    return

                if (shouldSkipRefresh(id, list)) {
                    scheduleRefresh(id, handler, delay)
                    return
                }

                pendingRequests[id] = true
                ti.request(list, handler).catch(() => {}).finally(function () {
                    pendingRequests[id] = false
                    scheduleRefresh(id, handler, delay)
                })
            }, delay)
        }

        function shouldSkipRefresh(id, list) {
            if (document.visibilityState !== 'visible')
                return true

            if (pendingRequests[id])
                return true

            if (list.querySelector('input[name*=checked]:checked'))
                return true

            const activePage = list.querySelector('.page-item.active .page-link')
            if (activePage && activePage.textContent.trim() !== '1')
                return true

            return false
        }
    })
})();
