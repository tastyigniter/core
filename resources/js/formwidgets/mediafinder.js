/*
 * Media finder form widget
 *
 * Data attributes:
 * - data-control="mediafinder" - enables the plugin on an element
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData, parseHTML} = ti.utils

    class MediaFinder {
        constructor(element, options) {
            this.el = element
            this.options = options || {}
            this.init()
        }

        init() {
            this.containers = Array.from(this.el.querySelectorAll('.media-image'))
            this.template = this.el.querySelector('[data-image-template]')
            this.blankTemplate = this.el.querySelector('[data-blank-template]')
            this.configTemplate = this.el.querySelector('[data-config-modal-template]')

            if (this.options.isMulti === null) {
                this.options.isMulti = this.el.classList.contains('is-multi')
            }

            this.onFind = (event, el) => this.onClickFindButton(event, el)
            this.onConfig = (event, el) => this.onClickConfigButton(event, el)
            this.onRemove = (event, el) => this.onClickRemoveButton(event, el)

            ti.on(this.el, 'click', '.find-button', this.onFind)
            ti.on(this.el, 'click', '.find-config-button', this.onConfig)
            ti.on(this.el, 'click', '.find-remove-button', this.onRemove)
        }

        dispose() {
            ti.off(this.el, 'click', '.find-button', this.onFind)
            ti.off(this.el, 'click', '.find-config-button', this.onConfig)
            ti.off(this.el, 'click', '.find-remove-button', this.onRemove)
            ti.widget.forget(this.el, 'mediaFinder')

            this.findValue = null
            this.el = null
            this.options = null
        }

        onClickRemoveButton(event) {
            const button = event.target,
                finder = button.closest('.media-finder'),
                findId = finder ? finder.querySelector('[data-find-identifier]') : null

            if (this.options.useAttachment) {
                ti.loadingIndicator.show()
                ti.request(this.options.alias+'::onRemoveAttachment', {
                    data: {media_id: findId ? findId.value : undefined},
                }).then(() => {
                    this.removeMediaItem(button)
                }).catch(() => {}).finally(() => {
                    ti.loadingIndicator.hide()
                })
            } else {
                this.removeMediaItem(button)
            }
        }

        onClickConfigButton(event) {
            const container = event.target.closest('.media-finder'),
                identifierInput = container ? container.querySelector('[data-find-identifier]') : null,
                mediaIdentifier = identifierInput ? identifierInput.value : undefined,
                modalElement = document.createElement('div')

            modalElement.id = this.options.alias+'attachment-config-modal'
            modalElement.className = 'modal fade slideInDown'
            modalElement.setAttribute('role', 'dialog')
            modalElement.setAttribute('tabindex', '-1')
            modalElement.setAttribute('aria-labelledby', '#attachment-config-modal')
            modalElement.setAttribute('aria-hidden', 'true')

            ti.utils.insertHTML(modalElement, this.configTemplate ? this.configTemplate.innerHTML : '')

            modalElement.addEventListener('shown.bs.modal', () => {
                ti.request(this.options.alias+'::onLoadAttachmentConfig', {
                    data: {media_id: mediaIdentifier},
                }).then(() => {
                    const form = modalElement.querySelector('form')
                    if (form) {
                        form.addEventListener('ti:ajaxDone', () => {
                            bootstrap.Modal.getOrCreateInstance(modalElement).hide()
                        })
                    }
                }).catch(() => {})
            }, {once: true})

            modalElement.addEventListener('hide.bs.modal', (event) => {
                event.target.remove()
            }, {once: true})

            const modal = new bootstrap.Modal(modalElement, {backdrop: 'static', keyboard: false})
            modal.show()
        }

        onClickFindButton(event) {
            const self = this,
                button = event.target,
                finder = button.closest('.media-finder'),
                findValue = finder ? finder.querySelector('[data-find-value]') : null

            if (ti.mediaManager === undefined || ti.mediaManager.modal === undefined) {
                ti.flashMessage({text: 'Media manager widget is not loaded, ensure you have the right access', class: 'danger'})
                return
            }

            new ti.mediaManager.modal({
                alias: 'mediamanager',
                selectMode: this.options.isMulti ? 'multi' : 'single',
                chooseButton: true,
                chooseButtonText: this.options.chooseButtonText,
                goToItem: !this.options.useAttachment && findValue ? findValue.value : null,
                onInsert: function (items) {
                    if (!items.length) {
                        alert('Please select image(s) to insert.')
                        return
                    }

                    if (!self.options.isMulti && items.length > 1) {
                        alert('Please select a single item.')
                        return
                    }

                    items = self.extractItemData(items)

                    if (self.options.useAttachment) {
                        ti.loadingIndicator.show()
                        ti.request(self.options.alias+'::onAddAttachment', {
                            data: {items: items},
                        }).then((response) => {
                            self.updateFinder(button, response.result)
                        }).catch(() => {}).finally(() => {
                            ti.loadingIndicator.hide()
                        })
                    } else {
                        self.updateFinder(button, items)
                    }

                    this.hide()
                },
            })
        }

        onModalShown(event) {
            ti.request(this.options.alias+'::onLoadAttachmentConfig', {
                data: {media_id: getData(event.target, 'find-identifier')},
            }).catch(() => {})
        }

        extractItemData(items) {
            const itemsToAttach = []

            Array.from(items).forEach((item) => {
                item.querySelectorAll('[data-media-item-path]').forEach((el) => {
                    itemsToAttach.push(getData(el, 'media-item-data'))
                })
            })

            return itemsToAttach
        }

        removeMediaItem(element) {
            const finder = element.closest('.media-finder')
            if (finder) finder.remove()
            if (!this.options.isMulti && this.blankTemplate) {
                this.containers.forEach((container) => container.insertAdjacentHTML('beforeend', this.blankTemplate.innerHTML))
            }
        }

        updateFinder(element, items) {
            const listElement = this.containers.length ? this.containers[0].closest('.image-list') : null,
                finderElement = element.closest('.media-finder'),
                valueInput = finderElement ? finderElement.querySelector('[data-find-value]') : null,
                isPopulated = valueInput ? valueInput.value : ''

            if ((isPopulated || !this.options.isMulti) && finderElement) {
                const template = parseHTML(this.template.innerHTML)
                this.populateValue(items[0], template)
                finderElement.replaceChildren(template)
            }

            if (!listElement)
                return

            const start = isPopulated ? 1 : 0
            for (let i = start, len = items.length; i < len; i++) {
                const template = parseHTML(this.template.innerHTML)
                this.populateValue(items[i], template)
                const last = listElement.querySelector(':scope > .media-finder:last-child')
                if (last) last.before(template)
            }
        }

        populateValue(item, template) {
            template.querySelectorAll('[data-find-identifier]').forEach((el) => el.value = item.identifier)
            template.querySelectorAll('[data-find-name]').forEach((el) => el.textContent = item.path)
            template.querySelectorAll('[data-find-image]').forEach((el) => el.setAttribute('src', item.publicUrl))
            template.querySelectorAll('[data-find-file]').forEach((el) => {
                el.classList.remove('fa-file')
                el.classList.add('fa-'+item.fileType)
            })
            template.querySelectorAll('[data-find-value]').forEach((el) => el.value = item.path)
            template.querySelectorAll('.media-icon').forEach((icon) => {
                const img = document.createElement('img')
                img.className = 'img-responsive'
                img.src = item.publicUrl
                img.alt = item.path
                icon.before(img)
                icon.remove()
            })

            return template
        }
    }

    MediaFinder.DEFAULTS = {
        alias: undefined,
        mode: null,
        isMulti: null,
        chooseButtonText: 'Choose',
        useAttachment: false,
    }

    ti.widget('mediaFinder', MediaFinder, {selector: '[data-control="mediafinder"]'})
})();
