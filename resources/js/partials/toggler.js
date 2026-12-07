/*
 * Toggler: makes [data-toggle="disabled"] inputs read-only until clicked.
 */
import ti from '../core'

class Toggler {
    constructor(element, options) {
        this.options = options
        this.el = element

        this.el.addEventListener('click', (event) => this.onClicked(event))

        if (this.options.disabled)
            this.el.setAttribute('readonly', 'readonly')
    }

    onClicked(event) {
        if (event.target.hasAttribute('readonly'))
            this.el.removeAttribute('readonly')
    }
}

Toggler.DEFAULTS = {
    disabled: true,
}

ti.widget('toggler', Toggler, {selector: '[data-toggle="disabled"]'})

export default Toggler
