/*
 * TastyIgniter admin JavaScript namespace (window.ti).
 */
import * as utils from './utils'
import {off, on, one, trigger} from './events'
import {initWidgets, render, widget} from './widget'

const ti = window.ti = window.ti || {}

if (ti.widget !== undefined)
    throw new Error('The TastyIgniter Javascript framework is already loaded.')

Object.assign(ti, {
    utils,
    on,
    one,
    off,
    trigger,
    widget,
    initWidgets,
    render,
    ready: utils.ready,
})

export default ti
