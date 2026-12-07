/* ========================================================================
 * TastyIgniter: updates.js v3.0.0
 * https://tastyigniter.com/docs/javascript
 * ======================================================================== */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData, parseHTML, show, hide} = ti.utils

    /*
     * Marketplace search autocomplete (replaces typeahead.js/Bloodhound).
     * Markup/classes follow typeahead's (.twitter-typeahead, .tt-menu, .tt-suggestion) so existing styles apply.
     */
    class SearchAutocomplete {
        constructor(input, options) {
            this.input = input
            this.options = options
            this.results = []
            this.activeIndex = -1
            this.request = null

            const wrapper = document.createElement('span')
            wrapper.className = 'twitter-typeahead'
            wrapper.style.position = 'relative'
            wrapper.style.display = 'inline-block'
            input.before(wrapper)
            wrapper.append(input)
            input.classList.add('tt-input')
            input.setAttribute('autocomplete', 'off')

            this.menu = document.createElement('div')
            this.menu.className = 'tt-menu'
            this.menu.style.position = 'absolute'
            this.menu.style.top = '100%'
            this.menu.style.left = '0'
            this.menu.style.zIndex = '100'
            this.menu.style.display = 'none'
            this.dataset = document.createElement('div')
            this.dataset.className = 'tt-dataset tt-dataset-items'
            this.menu.append(this.dataset)
            wrapper.append(this.menu)

            input.addEventListener('input', ti.utils.debounce(() => this.search(input.value), 300))
            input.addEventListener('keydown', (event) => this.onKeyDown(event))
            input.addEventListener('blur', () => setTimeout(() => this.close(), 150))
            input.addEventListener('focus', () => {
                if (this.results.length) this.open()
            })
        }

        search(query) {
            query = query.trim()
            if (!query.length) {
                this.results = []
                this.close()
                return
            }

            if (this.request) this.request.abort()
            const controller = this.request = new AbortController()

            this.options.onRequest()
            const url = this.options.url.replace('%QUERY', encodeURIComponent(query))

            fetch(url, {
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => response.json())
                .then((response) => {
                    const items = (response && response.hasOwnProperty('data')) ? response.data : []
                    this.results = items.slice(0, this.options.limit)
                    this.render(query)
                })
                .catch(() => {})
                .finally(() => {
                    if (this.request === controller) {
                        this.request = null
                        this.options.onReceive()
                    }
                })
        }

        render(query) {
            this.activeIndex = -1
            this.dataset.replaceChildren()

            if (!this.results.length) {
                this.dataset.innerHTML = this.options.notFound
            } else {
                this.results.forEach((item, index) => {
                    const suggestion = document.createElement('div')
                    suggestion.className = 'tt-suggestion tt-selectable'
                    suggestion.innerHTML = this.options.suggestion(item)
                    if (this.options.highlight) this.highlight(suggestion, query)
                    suggestion.addEventListener('mousedown', (event) => {
                        event.preventDefault()
                        this.select(index)
                    })
                    this.dataset.append(suggestion)
                })
            }

            this.open()
        }

        highlight(node, query) {
            const pattern = new RegExp('('+query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')+')', 'gi')
            const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT)
            const textNodes = []
            while (walker.nextNode()) textNodes.push(walker.currentNode)
            textNodes.forEach((text) => {
                if (!pattern.test(text.nodeValue)) return
                pattern.lastIndex = 0
                const span = document.createElement('span')
                span.innerHTML = text.nodeValue.replace(/&/g, '&amp;').replace(/</g, '&lt;')
                    .replace(pattern, '<strong class="tt-highlight">$1</strong>')
                text.replaceWith(...span.childNodes)
            })
        }

        select(index) {
            const item = this.results[index]
            if (!item) return
            this.input.value = item[this.options.display] || ''
            this.close()
            this.options.onSelect(item)
        }

        onKeyDown(event) {
            const suggestions = this.dataset.querySelectorAll('.tt-suggestion')
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (!suggestions.length) return
                event.preventDefault()
                this.activeIndex = (this.activeIndex+(event.key === 'ArrowDown' ? 1 : -1)+suggestions.length) % suggestions.length
                suggestions.forEach((el, i) => el.classList.toggle('tt-cursor', i === this.activeIndex))
            } else if (event.key === 'Enter' && this.activeIndex >= 0) {
                event.preventDefault()
                this.select(this.activeIndex)
            } else if (event.key === 'Escape') {
                this.close()
            }
        }

        open() {
            this.menu.style.display = 'block'
            this.menu.classList.add('tt-open')
        }

        close() {
            this.menu.style.display = 'none'
            this.menu.classList.remove('tt-open')
        }
    }

    // UPDATES CLASS DEFINITION
    // =========================

    class Updates {
        constructor(element, options) {
            this.options = options
            this.container = element
            this.itemModal = null

            this.init()
        }

        init() {
            this.bindSearch(this.options.searchInput)

            ti.on(document, 'click', '#update-carte', (event, button) => this.onUpdateCarteClick(event, button))
            ti.on(document, 'click', '[data-control="apply-updates"]', (event, button) => this.onApplyUpdateClick(event, button))
            ti.on(document, 'click', '[data-control="apply-install"]', (event) => this.onApplyInstallClick(event))

            ti.on(document, 'click', '[data-release-notes-toggle]', (event, toggle) => this.onReleaseNotesToggleClick(event, toggle))

            this.initReleaseNotes = this.initReleaseNotes.bind(this)
            window.addEventListener('resize', this.initReleaseNotes)
            document.addEventListener('ti:render', this.initReleaseNotes)
            this.initReleaseNotes()
        }

        // Show the toggle only when the release notes overflow their clamped (collapsed) height.
        initReleaseNotes() {
            document.querySelectorAll('[data-release-notes]').forEach((releaseNotes) => {
                const body = releaseNotes.querySelector('.release-notes-body')

                if (!body || releaseNotes.classList.contains('expanded')) return

                releaseNotes.querySelectorAll('[data-release-notes-toggle]').forEach((toggle) => {
                    toggle.classList.toggle('d-none', body.scrollHeight <= body.clientHeight)
                })
            })
        }

        onReleaseNotesToggleClick(event, toggle) {
            event.preventDefault()

            const releaseNotes = toggle.closest('[data-release-notes]'),
                expanded = !releaseNotes.classList.contains('expanded')

            releaseNotes.classList.toggle('expanded', expanded)
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false')
            toggle.textContent = expanded ? toggle.dataset.labelLess : toggle.dataset.labelMore
        }

        createModal() {
            this.itemModal = parseHTML(Updates.TEMPLATES.modal).firstElementChild
            document.body.append(this.itemModal)
            this.itemModal.addEventListener('hidden.bs.modal', (event) => this.clearModal(event))

            const modal = new bootstrap.Modal(this.itemModal, {backdrop: 'static', keyboard: false})
            modal.show()
        }

        openModal(itemToOpen, context) {
            if (!itemToOpen || !context) return

            this.itemModal = null
            this.createModal()
            this.itemModal.querySelector('.modal-title').innerHTML = itemToOpen.title

            this.options.itemInModal = Object.assign({}, context, itemToOpen)
            this.loadModal()
        }

        loadModal() {
            if (!this.options.itemInModal) return

            const context = this.options.itemInModal

            this.itemModal.querySelector('.item-details').innerHTML = Mustache.render(Updates.TEMPLATES.modalBody, context)
            this.itemModal.querySelector('.modal-footer').innerHTML = Mustache.render(Updates.TEMPLATES.modalFooter, context)
        }

        clearModal(event) {
            this.itemModal = null
            this.options.itemInModal = null
            event.currentTarget.remove()
        }

        showProgressBar() {
            if (!this.itemModal) {
                this.createModal()
            }

            const modalContent = this.itemModal.querySelector('.modal-content')

            modalContent.querySelectorAll(':scope > div').forEach((el) => hide(el))
            this.itemModal.querySelectorAll('.modal-header').forEach((el) => hide(el))
            modalContent.innerHTML = Updates.TEMPLATES.progressBar
        }

        setProgressBar(message, context) {
            const container = document.getElementById('progressBar')
            if (!container) return

            const messageEl = container.querySelector('.message'),
                spinner = container.querySelector('.spinner'),
                icon = container.querySelector('.icon')

            if (message) {
                if (context === 'danger') {
                    message = '<span class="text-danger">'+message+'</span>'
                }

                messageEl.insertAdjacentHTML('beforeend', message+'<br>')
            }

            if (context) {
                icon.classList.add('fas', 'fa-3x', 'text-'+context, 'fa-circle-'+(context == 'danger' ? 'exclamation' : 'check'))
                if (spinner) spinner.remove()

                if (context === 'danger') {
                    this.appendModalFooter('<button type="button" class="btn btn-secondary btn-block" data-bs-dismiss="modal" aria-hidden="true">Close</button>')
                }
            }
        }

        appendModalFooter(html) {
            if (!this.itemModal) return
            this.itemModal.querySelector('.modal-content').insertAdjacentHTML('beforeend', '<div class="modal-footer">'+html+'</div>')
        }

        handleInstallOrUpdateResponse(json) {
            this.setProgressBar(json.message, json.success ? 'success' : 'danger')

            if (json.redirect) {
                setTimeout(() => {
                    this.appendModalFooter('<a class="btn btn-secondary btn-block" href="'+json.redirect+'">Close</a>')
                })
            }
        }

        setButtonDisabled(button, disabled) {
            button.setAttribute('disable', disabled ? 'true' : 'false')
            button.classList.toggle('disabled', disabled)
        }

        onUpdateCarteClick(event, button) {
            const icon = button.querySelector('.fa'),
                form = button.closest('#carte-form'),
                modal = button.closest('#carte-modal')

            if (button.classList.contains('disabled')) return

            this.setButtonDisabled(button, true)
            if (icon) {
                icon.classList.remove('fa-arrow-right')
                icon.classList.add('fa-spinner', 'fa-spin')
            }

            ti.request(form || button, 'onApplyCarte').catch(() => {
                if (modal) bootstrap.Modal.getOrCreateInstance(modal).hide()
            }).finally(() => {
                this.setButtonDisabled(button, false)
                if (icon) {
                    icon.classList.remove('fa-spinner', 'fa-spin')
                    icon.classList.add('fa-arrow-right')
                }
            })
        }

        onApplyInstallClick(event) {
            const button = event.target,
                modal = button.closest('.modal')

            if (button.classList.contains('disabled')) return

            this.setButtonDisabled(button, true)

            const item = this.options.itemInModal
            this.showProgressBar()
            ti.request('onApplyItems', {
                data: {
                    item: {
                        code: item.code,
                        name: item.name,
                        type: item.type,
                        version: item.version,
                        package: item.package,
                        action: item.action,
                    },
                },
            }).then((json) => {
                this.handleInstallOrUpdateResponse(json)
            }).catch(() => {
                if (modal) bootstrap.Modal.getOrCreateInstance(modal).hide()
            }).finally(() => {
                this.setButtonDisabled(button, false)
            })

            this.options.itemsToApply = []
        }

        onApplyUpdateClick(event, button) {
            if (button.classList.contains('disabled')) return

            this.setButtonDisabled(button, true)

            this.showProgressBar()
            ti.request('onApplyUpdate').then((json) => {
                this.handleInstallOrUpdateResponse(json)
            }).catch(() => {}).finally(() => {
                this.setButtonDisabled(button, false)
            })
        }

        bindSearch(selector) {
            const field = document.querySelector(selector)
            if (!field) return

            const container = field.closest(this.options.searchContainer),
                searchType = getData(field, 'search-type'),
                searchAction = getData(field, 'search-action'),
                template = Updates.TEMPLATES.suggestion

            Mustache.parse(template)

            const icons = (selector) => container ? container.querySelectorAll(selector) : []

            this.search = new SearchAutocomplete(field, {
                url: searchAction+'?filter[type]='+searchType+'&filter[search]=%QUERY',
                limit: 15,
                highlight: true,
                display: 'name',
                notFound: [
                    '<div class="empty-message">',
                    'Unable to find any '+searchType+' that match the current query <br>',
                    '<b>If you have not already attached a carte key, please do so from the updates page</b>',
                    '</div>',
                ].join('\n'),
                suggestion: (context) => Mustache.render(template, context),
                onRequest: () => {
                    icons('.fa-icon').forEach((el) => hide(el))
                    icons('.fa-icon.loading').forEach((el) => {
                        el.classList.add('fa-pulse')
                        show(el)
                    })
                },
                onReceive: () => {
                    icons('.fa-icon').forEach((el) => show(el))
                    icons('.fa-icon.loading').forEach((el) => hide(el))
                },
                onSelect: (context) => {
                    this.openModal({
                        title: 'Add '+context.name,
                        code: context.code,
                        type: context.type,
                        ver: context.version,
                        action: 'install',
                        submit: context.installed ? 'Already Added' : 'Add '+context.type,
                    }, context)
                },
            })
        }
    }

    Updates.DEFAULTS = {
        carteModal: '#carte-modal',
        itemModal: '#item-modal',
        searchContainer: '#marketplace-search',
        searchInput: '#marketplace-search .search',
        updateSteps: [],
        itemInModal: null,
        itemsToApply: [],
        installedItems: [],
    }

    Updates.TEMPLATES = {
        suggestion: [
            '<div class="item-details">',
            '<div class="item-thumb text-muted">',
            '{{#icon.url}}',
            '<img src="{{icon.url}}" class="img-rounded" alt="No Image" style="width: 48px; height: 48px;" />',
            '{{/icon.url}}{{^icon.url}}',
            '<span class="extension-icon rounded" style="{{icon.styles}};"><i class="{{icon.class}}"></i></span>',
            '{{/icon.url}}',
            '</div>',
            '<div class="item-name">{{name}}</div>',
            '<div class="item-description text-muted text-overflow">{{{description}}}</div>',
            '</div>'
        ].join(''),

        modal: [
            '<div id="item-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="modalLabel" aria-hidden="true">',
            '<div class="modal-dialog"><div class="modal-content"><div class="modal-header">',
            '<h4 class="modal-title"></h4>',
            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>',
            '</div><div class="modal-body wrap-none">',
            '<div class="item-details"></div>',
            '</div><div class="modal-footer">',
            '</div></div></div></div></div>',
        ].join(''),

        modalBody: [
            '<div class="text-center py-4 px-3"><a>',
            '{{#icon.url}}',
            '<img src="{{icon.url}}" class="img-rounded" alt="No Image" style="width: 68px; height: 68px;">',
            '{{/icon.url}}{{^icon.url}}',
            '<span class="extension-icon icon-lg rounded" style="{{icon.styles}};"><i class="{{icon.class}}"></i></span>',
            '{{/icon.url}}',
            '</a><div class="pt-4">',
            '<p>{{{description}}}</p><span class="text-muted">Version:</span> <strong>{{version}}</strong>, ',
            '<span class="text-muted">Author:</span> <strong>{{author}}</strong>',
            '</div></div>',
        ].join(''),

        modalFooter: [
            '<div class="text-right">',
            '<button type="button" class="btn btn-link text-decoration-none fw-bold" data-bs-dismiss="modal" aria-hidden="true">Close</button>',
            '&nbsp;&nbsp;&nbsp;&nbsp;',
            '{{#installed}}',
            '<button class="btn btn-primary" disabled><i class="fa fa-cloud-download"></i>&nbsp;&nbsp;{{submit}}</button>',
            '{{/installed}}{{^installed}}',
            '<button type="submit" class="btn btn-primary" data-control="apply-install">',
            '<i class="fa fa-cloud-download"></i>&nbsp;&nbsp;{{submit}}</button>',
            '{{/installed}}',
            '</div>',
        ].join(''),

        progressBar: [
            '<div id="progressBar" class="p-3"><div class="card-body text-center">',
            '<div class="spinner spinner-grow" role="status"><span class="visually-hidden">Loading...</span></div>',
            '<i class="icon"></i>',
            '<p class="mt-4">Please <b>do not refresh</b> or <b>close the page</b> while the update is running. <br>Interrupting the update may cause incomplete installations or system errors.</p>',
            '<pre class="message bg-black rounded text-start text-white p-3 mt-4 mb-0 text-wrap fs-5"><code>Starting...<br></code></pre></div></div></div>',
        ].join(''),
    }

    ti.widget('updates', Updates, {selector: 'body'})
})();
