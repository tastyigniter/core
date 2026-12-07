// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    ti.ready(function () {
        document.querySelectorAll('[data-control="ratings"]').forEach((button) => {
            button.addEventListener('click', function (event) {
                const el = event.currentTarget,
                    tableRow = ti.utils.data(el, 'table-row'),
                    confirmMessage = ti.utils.data(el, 'confirm-message')

                let html = '<tr id="table-row'+tableRow+'">'
                html += '	<td class="list-action text-center handle"><i class="fa fa-arrows-alt-v"></i></td>'
                html += '	<td class="list-action handle"><a role="button" class="btn btn-outline-danger" onclick="confirm(\''+confirmMessage+'\') ? this.parentNode.parentNode.remove() : false;"><i class="fa fa-trash-alt"></i></a></td>'
                html += '	<td><input type="text" name="ratings['+tableRow+']" class="form-control" value="" /></td>'
                html += '</tr>'

                document.querySelectorAll('#ratings-field tbody').forEach((tbody) => tbody.insertAdjacentHTML('beforeend', html))

                el.dataset.tableRow = tableRow+1
            })
        })

        const tbody = document.querySelector('#ratings-field tbody')
        if (tbody) {
            Sortable.create(tbody, {
                handle: '.handle',
            })
        }
    })
})();
