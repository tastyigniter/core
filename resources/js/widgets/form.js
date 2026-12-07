/*
 * Form toolbar save actions
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    ti.on(document, 'click', '[data-control="form-save-actions"] .dropdown-menu', function (event) {
        // Keep the save actions dropdown open when choosing an option
        event.stopPropagation()
    })

    ti.on(document, 'change', '[name="toolbar_save_action"]', function (event, el) {
        const selectedAction = el.value

        ti.request(el, ti.utils.data(el, 'handler'), {data: {action: selectedAction}}).catch(() => {})

        document.querySelectorAll('[data-form-save-action]').forEach((input) => {
            input.setAttribute('name', selectedAction)
            input.setAttribute('value', '1')
        })
    })
})();
