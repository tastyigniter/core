/*
 * Select list (Choices.js wrapper)
 *
 * Data attributes:
 * - data-control="selectlist" - enables the plugin on a <select>
 *
 * JavaScript API:
 * ti.widget.getOrCreate(el, 'selectList').setChoices([...])
 */
import ti from '../core'

class SelectList {
    constructor(element, options) {
        this.el = element
        this.container = null
        this.choices = null

        this.options = options

        this.init()
    }

    init() {
        if (this.el.querySelectorAll('option').length < 8) {
            this.options.searchEnabled = false
        }

        delete this.options.control

        this.choices = new Choices(this.el, this.options)
    }

    setChoices(choices) {
        this.choices.setChoices(choices, 'value', 'label', true)
    }
}

SelectList.DEFAULTS = {
    removeItemButton: true,
    allowHTML: true,
}

ti.widget('selectList', SelectList, {selector: '[data-control="selectlist"]'})

export default SelectList
