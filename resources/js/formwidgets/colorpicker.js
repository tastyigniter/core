/*
 * Color Picker plugin
 *
 * Data attributes:
 * - data-control="colorpicker" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class ColorPicker {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.color = this.el.querySelector('[data-colorpicker-color]')
            this.text = this.el.querySelector('[data-colorpicker-text]')
            this.handlers = []

            this.init()
        }

        listen(target, types, handler) {
            if (!target) return
            types.split(' ').forEach((type) => {
                target.addEventListener(type, handler)
                this.handlers.push([target, type, handler])
            })
        }

        init() {
            this.el.querySelectorAll('[data-swatches-color]').forEach((swatch) => {
                this.listen(swatch, 'click', (event) => this.onPresetClick(event))
            })
            this.listen(this.color, 'input change', () => this.onColorChange())
            this.listen(this.text, 'input', () => this.onTextInput())
            this.listen(this.text, 'change blur', () => this.onTextCommit())
        }

        unbind() {
            this.handlers.forEach(([target, type, handler]) => target.removeEventListener(type, handler))
            this.handlers = []
            ti.widget.forget(this.el, 'colorPicker')
            this.picker = null
        }

        onPresetClick(event) {
            this.setColor(ti.utils.data(event.currentTarget, 'swatches-color'))
        }

        onColorChange() {
            if (this.text) this.text.value = this.color.value
        }

        onTextInput() {
            const color = this.normalizeHex(this.text.value)

            if (color && this.color) {
                this.color.value = color
            }
        }

        onTextCommit() {
            const color = this.normalizeHex(this.text.value)

            if (color) {
                this.setColor(color)
            }
        }

        setColor(color) {
            color = this.normalizeHex(color) || color

            if (this.color) this.color.value = color
            if (this.text) this.text.value = color
        }

        normalizeHex(value) {
            if (!value) {
                return null
            }

            let hex = String(value).trim()

            if (hex.charAt(0) !== '#') {
                hex = '#'+hex
            }

            if (/^#([A-Fa-f0-9]{3})$/.test(hex)) {
                hex = '#'+hex[1]+hex[1]+hex[2]+hex[2]+hex[3]+hex[3]
            }

            if (!/^#([A-Fa-f0-9]{6})$/.test(hex)) {
                return null
            }

            return hex.toLowerCase()
        }
    }

    ColorPicker.DEFAULTS = {}

    ti.widget('colorPicker', ColorPicker, {selector: '[data-control="colorpicker"]', dataKey: 'ti.colorpicker'})
})();
