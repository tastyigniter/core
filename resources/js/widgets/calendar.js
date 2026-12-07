/*
 * Calendar plugin (FullCalendar)
 *
 * Data attributes:
 * - data-control="calendar" - enables the plugin on an element
 *
 * JavaScript API:
 * ti.widget.get(el, 'calendar').getCalendar()
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    class Calendar {
        constructor(element, options) {
            this.options = options
            this.el = element
            this.form = this.el.closest('form')
            this.picker = null
            this.calendar = null
            this.eventData = null
            this.modalRootElement = null
            this.popoverTemplate = this.el.querySelector('[data-calendar-popover-template]')

            this.init()
        }

        init() {
            this.calendarEl = document.createElement('div')
            this.calendarEl.id = this.el.getAttribute('id')+'-calendar'

            this.el.append(this.calendarEl)

            this.initFullCalendar()
        }

        initFullCalendar() {
            this.options.locale = String(this.options.locale).replace('_', '-').split('-').shift()
            this.options.events = (fetchInfo, callback, failure) => this.generateEvents(fetchInfo, callback, failure)
            this.calendar = new FullCalendar.Calendar(this.calendarEl, this.options)

            this.calendar.on('eventClick', (eventObj) => this.onClickEvent(eventObj))
            this.calendar.on('eventDrop', (eventObj) => this.onUpdateEvent(eventObj))
            this.calendar.on('eventResize', (eventObj) => this.onUpdateEvent(eventObj))

            this.calendar.render()
        }

        showPopover() {
            const modal = this.modalRootElement = document.createElement('div')
            modal.id = 'calender-editor-modal'
            modal.className = 'calender-editor-modal modal fade'
            modal.setAttribute('role', 'dialog')
            modal.setAttribute('tabindex', '-1')
            modal.setAttribute('aria-hidden', 'true')

            modal.addEventListener('hide.bs.modal', (event) => this.onModalHide(event), {once: true})

            modal.innerHTML = Mustache.render(this.popoverTemplate ? this.popoverTemplate.innerHTML : '', this.eventData)

            document.body.append(modal)

            bootstrap.Modal.getOrCreateInstance(modal).show()
        }

        onClickEvent(eventObj) {
            if (!this.options.editable)
                return

            const renderProps = {...eventObj.event.extendedProps}
            renderProps.id = eventObj.event.id

            this.eventData = renderProps
            this.showPopover()
        }

        onUpdateEvent(eventObj) {
            const calendar = this.calendar

            ti.request(this.form || this.el, this.options.alias+'::onUpdateEvent', {
                data: {
                    eventId: eventObj.event.id,
                    start: eventObj.event.start.toISOString(),
                    end: eventObj.event.end ? eventObj.event.end.toISOString() : eventObj.event.start.clone().endOf('day').toISOString(),
                },
            }).then(() => {
                calendar.refetchEvents()
            }).catch((error) => {
                ti.flashMessage({class: 'danger', text: error && error.response ? error.response.responseText : ''})
                eventObj.revert()
            })
        }

        onPickerDateChanged(selectedDates, dateStr, instance) {
            this.calendar.gotoDate(dateStr)
        }

        onModalHide(event) {
            if (this.modalRootElement) this.modalRootElement.remove()
            this.modalRootElement = null
        }

        generateEvents(fetchInfo, callback, failure) {
            ti.loadingIndicator.show()

            ti.request(this.form || this.el, this.options.alias+'::onGenerateEvents', {
                data: {start: fetchInfo.start.toISOString(), end: fetchInfo.end.toISOString()},
            }).then((json) => {
                callback(json.generatedEvents)
            }).catch(() => {}).finally(() => {
                ti.loadingIndicator.hide()
            })
        }

        getCalendar() {
            return this.calendar
        }
    }

    Calendar.DEFAULTS = {
        alias: undefined,
        aspectRatio: 2,
        editable: false,
        initialDate: null,
        headerToolbar: {
            left: 'prev,today,next',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay',
        },
        themeSystem: 'bootstrap4',
        dayMaxEventRows: 5,
        navLinks: true,
        initialView: 'dayGridMonth',
        locale: 'en',
    }

    ti.widget('calendar', Calendar)
})();
