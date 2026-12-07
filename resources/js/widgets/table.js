/*
 * Table widget (in-house renderer, replaces bootstrap-table)
 *
 * Data attributes:
 * - data-control="table" - enables the plugin on an element
 * - data-columns - JSON array of {field, title, escape?, align?, width?}
 * - data-data - JSON array of rows (client data source)
 * - data-data-field - key holding the rows in an AJAX response (default "rows")
 * - data-use-ajax - load rows from the {alias}::onGetRecords handler
 * - data-side-pagination - "server" to paginate/search on the server
 * - data-pagination, data-page-size, data-search, data-show-refresh, data-height
 *
 * JavaScript API:
 * ti.widget.get(el, 'table').refresh()
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;')

    class Table {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.table = null
            this.rows = []
            this.total = 0
            this.pageNumber = 1
            this.searchText = ''

            this.init()
        }

        init() {
            this.build()

            if (this.options.useAjax) {
                this.load()
            } else {
                this.rows = Array.isArray(this.options.data) ? this.options.data : []
                this.render()
            }
        }

        isServerSide() {
            return this.options.useAjax && this.options.sidePagination === 'server'
        }

        build() {
            const container = document.createElement('div')
            container.className = 'bootstrap-table'

            if (this.options.search || this.options.showRefresh) {
                const toolbar = document.createElement('div')
                toolbar.className = 'fixed-table-toolbar d-flex justify-content-end gap-2 mb-2'

                if (this.options.search) {
                    const search = document.createElement('input')
                    search.type = 'search'
                    search.className = 'form-control search-input'
                    search.placeholder = 'Search'
                    search.addEventListener('input', ti.utils.debounce(() => {
                        this.searchText = search.value
                        this.pageNumber = 1
                        this.isServerSide() ? this.load() : this.render()
                    }, this.options.searchTimeOut))
                    toolbar.append(search)
                }

                if (this.options.showRefresh) {
                    const refresh = document.createElement('button')
                    refresh.type = 'button'
                    refresh.className = 'btn btn-light'
                    refresh.title = 'Refresh'
                    refresh.innerHTML = '<i class="'+this.options.iconsPrefix+' '+this.options.iconsPrefix+'-sync"></i>'
                    refresh.addEventListener('click', () => this.refresh())
                    toolbar.append(refresh)
                }

                container.append(toolbar)
            }

            const fixedContainer = document.createElement('div')
            fixedContainer.className = 'fixed-table-container'
            if (this.options.height && this.options.height !== 'undefined') {
                fixedContainer.style.height = parseInt(this.options.height, 10)+'px'
            }

            const body = document.createElement('div')
            body.className = 'fixed-table-body'

            this.table = document.createElement('table')
            this.table.id = this.el.getAttribute('id')+'-table'
            this.table.className = this.options.classes

            this.thead = document.createElement('thead')
            this.tbody = document.createElement('tbody')
            this.table.append(this.thead, this.tbody)
            body.append(this.table)
            fixedContainer.append(body)

            this.pagination = document.createElement('div')
            this.pagination.className = 'fixed-table-pagination d-flex justify-content-between align-items-center p-2'

            container.append(fixedContainer, this.pagination)
            this.el.append(container)

            this.renderHeader()
        }

        renderHeader() {
            const tr = document.createElement('tr')
            this.columns().forEach((column) => {
                const th = document.createElement('th')
                th.setAttribute('data-field', column.field)
                if (column.align) th.style.textAlign = column.align
                if (column.width) th.style.width = String(column.width).match(/\D/) ? column.width : column.width+'px'
                const inner = document.createElement('div')
                inner.className = 'th-inner'
                inner.innerHTML = column.title === undefined ? '' : column.title
                th.append(inner)
                tr.append(th)
            })
            this.thead.replaceChildren(tr)
        }

        columns() {
            return (Array.isArray(this.options.columns) ? this.options.columns : [])
                .filter((column) => column.visible !== false)
        }

        refresh() {
            if (this.options.useAjax) {
                this.load()
            } else {
                this.render()
            }
        }

        load() {
            const pageSize = parseInt(this.options.pageSize, 10) || 10
            const params = {search: this.searchText}

            if (this.isServerSide()) {
                params.offset = (this.pageNumber-1) * pageSize
                params.limit = pageSize
            }

            this.el.classList.add('is-loading')

            return ti.request(this.options.alias+'::onGetRecords', {
                data: params,
            }).then((results) => {
                const dataField = this.options.dataField || 'rows'
                this.rows = (results && results[dataField]) || (Array.isArray(results) ? results : [])
                this.total = results && results.total !== undefined ? parseInt(results.total, 10) : this.rows.length
                this.render()
            }).catch(() => {}).finally(() => {
                this.el.classList.remove('is-loading')
            })
        }

        filteredRows() {
            if (this.isServerSide() || !this.searchText) return this.rows

            const search = this.searchText.toLowerCase()
            return this.rows.filter((row) => this.columns().some((column) => {
                const value = row[column.field]
                return value !== null && value !== undefined && String(value).toLowerCase().indexOf(search) !== -1
            }))
        }

        render() {
            const pageSize = parseInt(this.options.pageSize, 10) || 10
            const rows = this.filteredRows()
            const total = this.isServerSide() ? this.total : rows.length
            const paginate = this.options.pagination !== false
            const pages = paginate ? Math.max(1, Math.ceil(total / pageSize)) : 1

            if (this.pageNumber > pages) this.pageNumber = pages

            const pageRows = paginate && !this.isServerSide()
                ? rows.slice((this.pageNumber-1) * pageSize, this.pageNumber * pageSize)
                : rows

            this.renderBody(pageRows)
            this.renderPagination(total, pageSize, pages, paginate)
        }

        renderBody(rows) {
            const columns = this.columns()

            if (!rows.length) {
                const tr = document.createElement('tr')
                tr.className = 'no-records-found'
                const td = document.createElement('td')
                td.colSpan = columns.length || 1
                td.textContent = this.options.formatNoMatches
                tr.append(td)
                this.tbody.replaceChildren(tr)
                return
            }

            const fragment = document.createDocumentFragment()
            rows.forEach((row, index) => {
                const tr = document.createElement('tr')
                tr.setAttribute('data-index', index)
                columns.forEach((column) => {
                    const td = document.createElement('td')
                    if (column.align) td.style.textAlign = column.align
                    let value = row[column.field]
                    if (value === null || value === undefined) value = this.options.undefinedText
                    td.innerHTML = column.escape ? escapeHtml(value) : value
                    tr.append(td)
                })
                fragment.append(tr)
            })
            this.tbody.replaceChildren(fragment)
        }

        renderPagination(total, pageSize, pages, paginate) {
            this.pagination.replaceChildren()
            if (!paginate || !total) return

            const from = (this.pageNumber-1) * pageSize+1,
                to = Math.min(this.pageNumber * pageSize, total)

            const info = document.createElement('div')
            info.className = 'pagination-detail'
            info.textContent = 'Showing '+from+' to '+to+' of '+total+' rows'
            this.pagination.append(info)

            if (pages <= 1) return

            const list = document.createElement('ul')
            list.className = 'pagination mb-0'

            const addItem = (label, page, disabled, active) => {
                const li = document.createElement('li')
                li.className = 'page-item'+(disabled ? ' disabled' : '')+(active ? ' active' : '')
                const a = document.createElement('a')
                a.className = 'page-link'
                a.href = '#'
                a.innerHTML = label
                a.addEventListener('click', (event) => {
                    event.preventDefault()
                    if (disabled || active) return
                    this.goToPage(page)
                })
                li.append(a)
                list.append(li)
            }

            const loop = this.options.paginationLoop
            addItem('&lsaquo;', this.pageNumber === 1 ? pages : this.pageNumber-1, !loop && this.pageNumber === 1, false)

            const start = Math.max(1, this.pageNumber-2),
                end = Math.min(pages, start+4)
            for (let page = start; page <= end; page++) {
                addItem(String(page), page, false, page === this.pageNumber)
            }

            addItem('&rsaquo;', this.pageNumber === pages ? 1 : this.pageNumber+1, !loop && this.pageNumber === pages, false)

            this.pagination.append(list)
        }

        goToPage(page) {
            this.pageNumber = page
            this.isServerSide() ? this.load() : this.render()
        }
    }

    Table.DEFAULTS = {
        columns: [],
        data: [],
        dataField: 'rows',
        classes: 'table table-hover',
        iconsPrefix: 'fa',
        resizable: true,
        pagination: true,
        pageSize: 10,
        paginationLoop: false,
        sidePagination: 'client',
        search: false,
        searchTimeOut: 500,
        showRefresh: false,
        useAjax: false,
        formatNoMatches: 'No matching records found',
        undefinedText: '-',
    }

    ti.widget('table', Table)
})();
