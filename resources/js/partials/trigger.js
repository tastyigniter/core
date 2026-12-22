/*
 * The trigger API
 *
 * Shows/hides/enables/disables/checks/empties an element based on the state of another field.
 *
 * Data attributes:
 * - data-trigger: selector of the field(s) to watch
 * - data-trigger-action: show|hide|enable|disable|check|empty (pipe separated)
 * - data-trigger-condition: checked|unchecked|value[foo][bar]
 * - data-trigger-closest-parent: optional, limits the watched field lookup to this ancestor
 *
 * Events:
 * - ti:triggerOn.update (listen) - re-evaluate the condition
 * - ti:triggerOn.afterUpdate - detail: {status}
 * - ti:triggerapi.hide / ti:triggerapi.disable - detail: {state}
 * - ti:triggerapi.empty
 */
import ti from '../core'
import {on, trigger} from '../core/events'

const isTriggerableInput = (el) => el.matches('input[type=checkbox], input[type=radio], input[type=button], input[type=submit]')

function query(selector, parent) {
    return Array.from((parent || document).querySelectorAll(selector))
}

class TriggerOn {
    constructor(element, options) {
        this.el = element
        this.options = options || {}

        if (this.options.triggerCondition === false)
            throw new Error('Trigger condition is not specified.')

        if (this.options.trigger === false)
            throw new Error('Trigger selector is not specified.')

        if (this.options.triggerAction === false)
            throw new Error('Trigger action is not specified.')

        this.triggerCondition = this.options.triggerCondition

        if (this.options.triggerCondition.indexOf('value') === 0) {
            const match = this.options.triggerCondition.match(/[^[\]]+(?=])/g)
            this.triggerCondition = 'value'
            this.triggerConditionValue = (match) ? match : ['']
        }

        this.triggerParent = this.options.triggerClosestParent !== undefined
            ? this.el.closest(this.options.triggerClosestParent) || undefined
            : undefined

        if (
            this.triggerCondition === 'checked' ||
            this.triggerCondition === 'unchecked' ||
            this.triggerCondition === 'value'
        ) {
            on(document, 'change', this.options.trigger, () => this.onConditionChanged())
        }

        this.el.addEventListener('ti:triggerOn.update', (e) => {
            e.stopPropagation()
            this.onConditionChanged()
        })

        this.onConditionChanged()
    }

    onConditionChanged() {
        if (this.triggerCondition === 'checked') {
            this.updateTarget(!!query(this.options.trigger, this.triggerParent).filter((el) => el.checked).length)
        } else if (this.triggerCondition === 'unchecked') {
            this.updateTarget(!query(this.options.trigger, this.triggerParent).filter((el) => el.checked).length)
        } else if (this.triggerCondition === 'value') {
            let triggerValue = ''
            let triggers = query(this.options.trigger, this.triggerParent).filter((el) => !isTriggerableInput(el))

            if (!triggers.length) {
                triggers = query(this.options.trigger, this.triggerParent)
                    .filter((el) => el.matches('input[type=checkbox]:checked, input[type=radio]:checked'))
            }

            if (triggers.length) {
                triggerValue = triggers[0].value
            }

            this.updateTarget(this.triggerConditionValue.indexOf(triggerValue) !== -1)
        }
    }

    updateTarget(status) {
        this.options.triggerAction.split('|').forEach((action) => {
            this.updateTargetAction(action, status)
        })

        window.dispatchEvent(new Event('resize'))

        trigger(this.el, 'ti:triggerOn.afterUpdate', {status})
    }

    // While the fade runs, and after it with its fill mode, the field's opacity animation gives it
    // a stacking context of its own, so an open dropdown in it (a Choices list) is painted under
    // the next field. The classes go once the fade has played.
    toggleFadeIn(visible) {
        const el = this.el

        if (this.onFadeInEnd) {
            el.removeEventListener('animationend', this.onFadeInEnd)
            this.onFadeInEnd = null
        }

        if (!visible) {
            el.classList.remove('animated', 'fadeIn')
            return
        }

        this.onFadeInEnd = (event) => {
            if (event.target !== event.currentTarget) return

            el.removeEventListener('animationend', this.onFadeInEnd)
            this.onFadeInEnd = null
            el.classList.remove('animated', 'fadeIn')
        }

        el.classList.add('animated', 'fadeIn')
        el.addEventListener('animationend', this.onFadeInEnd)
    }

    updateTargetAction(action, status) {
        const el = this.el

        if (action === 'show') {
            this.toggleFadeIn(status)
            el.classList.toggle('hide', !status)
            trigger(el, 'ti:triggerapi.hide', {state: !status})
        } else if (action === 'hide') {
            this.toggleFadeIn(!status)
            el.classList.toggle('hide', status)
            trigger(el, 'ti:triggerapi.hide', {state: status})
        } else if (action === 'enable') {
            el.disabled = !status
            el.classList.toggle('control-disabled', !status)
            trigger(el, 'ti:triggerapi.disable', {state: !status})
        } else if (action === 'disable') {
            el.disabled = status
            el.classList.toggle('control-disabled', status)
            trigger(el, 'ti:triggerapi.disable', {state: status})
        } else if (action === 'check' && status) {
            if (el.matches('input[type=checkbox]')) el.checked = true
        } else if (action === 'empty' && status) {
            if (!isTriggerableInput(el)) el.value = ''

            if (el.matches('input[type=checkbox], input[type=radio]')) el.checked = false

            trigger(el, 'ti:triggerapi.empty')
            el.dispatchEvent(new Event('change', {bubbles: true}))
        }

        if (action === 'show' || action === 'hide') {
            this.fixButtonClasses()
        }
    }

    fixButtonClasses() {
        const group = this.el.closest('.btn-group')

        if (group && this.el.matches(':last-child') && this.el.previousElementSibling)
            this.el.previousElementSibling.classList.toggle('last', this.el.classList.contains('hide'))
    }
}

TriggerOn.DEFAULTS = {
    triggerAction: false,
    triggerCondition: false,
    triggerClosestParent: undefined,
    trigger: false,
}

ti.widget('triggerOn', TriggerOn, {selector: '[data-trigger]'})

export default TriggerOn
