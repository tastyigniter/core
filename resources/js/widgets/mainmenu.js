/*
 * Main menu
 *
 * Data attributes:
 * - data-control="mainmenu" - enables the plugin on an element
 * - data-alias - widget alias
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    class MainMenu {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.loadingHtml = '<span class="ti-loading spinner-border text-muted fa-3x fa-fw"></span>'

            this.init()
        }

        init() {
            if (this.options.alias === undefined)
                throw new Error('Main menu option "alias" is not set.')

            ti.on(this.el, 'show.bs.dropdown', '.dropdown', (event) => this.onDropdownShow(event))
        }

        requestOptions(itemMenu) {
            const itemName = getData(itemMenu, 'mainmenu-item'),
                requestHandler = getData(itemMenu, 'mainmenu-item-handler')
                    ? getData(itemMenu, 'mainmenu-item-handler')
                    : this.options.alias+'::onGetDropdownOptions'

            if (itemMenu.classList.contains('is-loaded'))
                return

            ti.request(requestHandler, {
                type: 'GET',
                data: {item: itemName},
            }).then(() => {
                itemMenu.classList.add('is-loaded')
            }).catch(() => {})
        }

        clearOptions(itemName) {
            const itemMenu = this.el.querySelector('[data-mainmenu-item='+itemName+']')

            if (!itemMenu || !itemMenu.classList.contains('is-loaded'))
                return

            const toggle = itemMenu.querySelector('[data-bs-toggle="dropdown"]')
            if (toggle) bootstrap.Dropdown.getOrCreateInstance(toggle).hide()
            itemMenu.classList.remove('is-loaded')
            itemMenu.querySelectorAll('.dropdown-body').forEach((body) => body.innerHTML = this.loadingHtml)
        }

        updateBadgeCount(itemName, count) {
            const itemMenu = this.el.querySelector('[data-mainmenu-item='+itemName+']')
            if (!itemMenu) return

            itemMenu.querySelectorAll('[data-bs-toggle="dropdown"] .badge').forEach((badge) => badge.classList.remove('hide'))
        }

        // EVENT HANDLERS
        // ============================

        onDropdownShow(event) {
            const toggle = event.relatedTarget,
                itemMenu = toggle ? toggle.closest('[data-mainmenu-item]') : null

            // Note: matchMedia() returns an object, so this always runs (unchanged from the jQuery version)
            if (window.matchMedia('(max-width: 600px)')) {
                document.querySelectorAll('.sidebar, .nav-sidebar').forEach((el) => {
                    bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).hide()
                })
            }

            if (!itemMenu)
                return

            this.requestOptions(itemMenu)
        }
    }

    MainMenu.DEFAULTS = {
        alias: undefined,
    }

    ti.widget('mainMenu', MainMenu, {selector: '[data-control="mainmenu"]'})
})();
