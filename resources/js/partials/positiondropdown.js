/*
 * Repositions Choices.js and Bootstrap dropdowns rendered inside .table-responsive
 * containers so they are not clipped by the scroll container.
 */
import {off, on, one} from '../core/events'

// position choices dropdown
on(document, 'showDropdown', '.choices', (e) =>
    positionDropdown(e.target, '.choices', '.choices__list--dropdown', 'hideDropdown'))

// position bootstrap dropdown
on(document, 'show.bs.dropdown', '.dropdown', (e) =>
    positionDropdown(e.target, '.dropdown', '.dropdown-menu', 'hidden.bs.dropdown'))

const positionDropdown = (eventTarget, dropdownClass, menuClass, onHideEventName) => {
    // update dropdown position only if parent has table-responsive class
    if (!eventTarget.closest('.table-responsive')) {
        return
    }

    const dropdown = eventTarget.closest(dropdownClass),
        dropdownMenu = dropdown ? dropdown.querySelector(menuClass) : null,
        scrollContainer = getScrollContainer(dropdown),
        namespace = 'positiondropdown'+dropdownClass

    cleanUpDropdownState(dropdownMenu, scrollContainer, namespace)

    // Delay the position update until old dropdowns are hidden
    const timeoutId = setTimeout(() => {
        updatePosition(dropdown, dropdownMenu)
        // Update the position of the dropdown menu when the scroll container is scrolled
        on(scrollContainer, 'scroll.'+namespace, () => updatePosition(dropdown, dropdownMenu))

        // Update the position of the dropdown menu when the window is resized
        on(window, 'resize.'+namespace, () => updatePosition(dropdown, dropdownMenu))
    }, 0)

    // Clean up the dropdown state when the dropdown is hidden
    one(dropdown, onHideEventName, () => {
        clearTimeout(timeoutId)
        cleanUpDropdownState(dropdownMenu, scrollContainer, namespace)
    })
}

const updatePosition = (dropdown, dropdownMenu) => {
    // Check if elements still exist in DOM before updating position
    if (!dropdown || !dropdownMenu || !dropdown.isConnected) {
        return
    }

    // Calculate the position of the dropdown menu and set its styles
    const rect = dropdown.getBoundingClientRect(),
        left = rect.left+window.scrollX,
        menuInputWidth = rect.width,
        viewportHeight = window.innerHeight,
        menuHeight = dropdownMenu.offsetHeight,
        dropdownHeight = rect.height

    let top = rect.top+window.scrollY+dropdownHeight

    // If there's not enough space below, position menu above the dropdown
    const spaceBelow = viewportHeight-top

    if (spaceBelow < menuHeight) {
        top -= menuHeight+dropdownHeight
    }

    Object.assign(dropdownMenu.style, {
        position: 'fixed',
        inset: '0 auto auto 0',
        transform: `translate(${left}px, ${top}px)`,
        display: 'block',
        maxWidth: menuInputWidth+'px',
    })
}

// Get the scroll container for the dropdown element
const getScrollContainer = (element) => {
    let parent = element ? element.parentElement : null
    const skipSelectors = ['.table-responsive']
    while (parent) {
        if (parent === document.body || parent === document.documentElement) {
            return window
        }
        if (parent.matches(skipSelectors.join(','))) {
            parent = parent.parentElement
            continue
        }
        const overflowY = getComputedStyle(parent).overflowY
        const isScrollable = /(auto|scroll|overlay)/.test(overflowY)
        if (isScrollable && parent.scrollHeight > parent.clientHeight) {
            return parent
        }
        parent = parent.parentElement
    }
    return window
}

const cleanUpDropdownState = (dropdownMenu, scrollContainer, namespace) => {
    if (dropdownMenu) dropdownMenu.removeAttribute('style')
    off(scrollContainer, '.'+namespace)
    off(window, '.'+namespace)
}
