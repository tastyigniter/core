/*
 * Media manager control class
 *
 * Data attributes:
 * - data-control="media-manager" - enables the plugin on a div
 *
 * Events:
 * - ti:mediamanager.insert - dispatched on the element when items are chosen
 */
// Leading semicolon: this file is concatenated with others that may lack a trailing one
;(function () {
    "use strict";

    const {data: getData} = ti.utils

    if (ti.mediaManager === undefined)
        ti.mediaManager = {}

    /*
     * Item selection for the media list (replaces the selectonic jQuery plugin).
     * Click selects, Ctrl/Cmd+click toggles and Shift+click selects a range (multi mode),
     * arrow keys move the focus/selection.
     */
    class MediaSelection {
        constructor(list, options) {
            this.list = list
            this.options = options
            this.focusIndex = -1
            this.anchorIndex = -1

            this.list.classList.add(options.listClass)
            if (!this.list.hasAttribute('tabindex')) this.list.setAttribute('tabindex', '0')

            this.onClick = (event) => this.handleClick(event)
            this.onKeyDown = (event) => this.handleKeyDown(event)
            this.list.addEventListener('click', this.onClick)
            if (options.keyboard) this.list.addEventListener('keydown', this.onKeyDown)
        }

        items() {
            return Array.from(this.list.children).filter((el) => !el.classList.contains(this.options.disabledClass))
        }

        getSelected() {
            return Array.from(this.list.children).filter((el) => el.classList.contains(this.options.selectedClass))
        }

        notify(type, event, items) {
            if (this.options[type]) this.options[type](event, {items, target: event ? event.target : null})
        }

        unselect(event) {
            const selected = this.getSelected()
            selected.forEach((el) => el.classList.remove(this.options.selectedClass))
            if (selected.length) this.notify('unselectAll', event, selected)
        }

        select(index, event) {
            const item = this.items()[index]
            if (!item) return
            if (!this.options.multi) this.unselect(event)
            item.classList.add(this.options.selectedClass)
            this.anchorIndex = index
            this.notify('select', event, [item])
        }

        toggle(index, event) {
            const item = this.items()[index]
            if (!item) return
            if (item.classList.contains(this.options.selectedClass)) {
                item.classList.remove(this.options.selectedClass)
                this.notify('unselect', event, [item])
            } else {
                item.classList.add(this.options.selectedClass)
                this.notify('select', event, [item])
            }
            this.anchorIndex = index
        }

        selectRange(index, event) {
            const items = this.items(),
                from = Math.min(this.anchorIndex < 0 ? index : this.anchorIndex, index),
                to = Math.max(this.anchorIndex < 0 ? index : this.anchorIndex, index)

            this.unselect(event)
            const range = items.slice(from, to+1)
            range.forEach((el) => el.classList.add(this.options.selectedClass))
            this.notify('select', event, range)
        }

        focus(index) {
            const items = this.items()
            items.forEach((el) => el.classList.remove(this.options.focusClass))
            if (items[index]) items[index].classList.add(this.options.focusClass)
            this.focusIndex = index
        }

        handleClick(event) {
            const items = this.items()
            let item = event.target
            while (item && item.parentElement !== this.list) item = item.parentElement
            const index = item ? items.indexOf(item) : -1

            if (index < 0) {
                this.unselect(event)
            } else if (this.options.multi && event.shiftKey) {
                this.selectRange(index, event)
            } else if (this.options.multi && (event.ctrlKey || event.metaKey)) {
                this.toggle(index, event)
            } else {
                this.unselect(event)
                this.select(index, event)
            }

            if (index >= 0) this.focus(index)
            this.notify('stop', event, this.getSelected())
        }

        handleKeyDown(event) {
            const items = this.items()
            if (!items.length) return

            const keys = {ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1}
            if (keys[event.key] === undefined) return

            event.preventDefault()
            const index = Math.min(items.length-1, Math.max(0, this.focusIndex+keys[event.key]))
            if (this.options.multi && event.shiftKey) {
                this.selectRange(index, event)
            } else {
                this.unselect(event)
                this.select(index, event)
            }
            this.focus(index)
            items[index].scrollIntoView({block: 'nearest'})
            this.notify('stop', event, this.getSelected())
        }

        destroy() {
            this.list.removeEventListener('click', this.onClick)
            this.list.removeEventListener('keydown', this.onKeyDown)
            this.list.classList.remove(this.options.listClass)
        }
    }

    class MediaManager {
        constructor(element, options) {
            this.el = element
            this.form = this.el.closest('form')

            this.options = options

            this.mediaListElement = null
            this.selection = null
            this.dialogElement = null
            this.dropzone = null
            this.navigationAjax = null
            this.selectTimer = null
            this.searchTrackInputTimer = null

            this.init()
        }

        dispose() {
            this.unregisterHandlers()
            this.clearSelectTimer()
            this.destroySelection()
            this.clearSearchTrackInputTimer()
            this.destroyUploader()
            ti.widget.forget(this.el, 'mediaManager')

            this.el = null
            this.form = null
            this.mediaListElement = null
            this.navigationAjax = null
            this.folderTreeElement = null
        }

        init() {
            this.mediaListElement = this.el.querySelector('[data-control="media-list"]')

            this.registerHandlers()

            this.initScroll()
            this.initUploader()
            this.initSelection()
            this.initFolderTree()
        }

        registerHandlers() {
            ti.on(this.el, 'dblclick', '[data-control="media-list"]', (event) => this.onChoose(event))
            ti.on(this.el, 'click', '[data-control="media-choose"]', (event) => this.onChoose(event))
            ti.on(this.el, 'click', '[data-media-control]', (event, target) => this.onControlClick(event, target))

            ti.on(this.el, 'click', '[data-media-sort]', (event, target) => this.onSortingChanged(event, target))
            ti.on(this.el, 'click', '[data-media-filter]', (event, target) => this.onFilterChanged(event, target))
            ti.on(this.el, 'keyup', '[data-media-control="search"]', (event, target) => this.onSearchChanged(event, target))
            ti.on(this.el, 'click', '[data-media-breadcrumb]', (event, target) => this.onBreadcrumbClick(event, target))

            this.onWindowResize = () => this.initScroll()
            window.addEventListener('load', this.onWindowResize)
            window.addEventListener('resize', this.onWindowResize)
        }

        unregisterHandlers() {
            window.removeEventListener('load', this.onWindowResize)
            window.removeEventListener('resize', this.onWindowResize)
        }

        currentFolder() {
            const input = this.el.querySelector('[data-media-type="current-folder"]')
            return input ? input.value : undefined
        }

        initScroll() {
            if (!this.el || !this.mediaListElement)
                return

            this.mediaListElement.querySelectorAll('.media-list-container').forEach((el) => {
                el.style.height = '67vh'
                el.style.overflowY = 'scroll'
            })
        }

        //
        // Selecting

        clearSelectTimer() {
            if (this.selectTimer === null)
                return

            clearTimeout(this.selectTimer)
            this.selectTimer = null
        }

        mediaList() {
            return this.mediaListElement ? this.mediaListElement.querySelector('.media-list') : null
        }

        initSelection() {
            const list = this.mediaList()
            if (!list)
                return

            this.destroySelection()
            this.selection = new MediaSelection(list, {
                multi: this.options.selectMode == 'multi',
                listClass: 'selectable',
                selectedClass: 'selected',
                focusClass: 'focused',
                disabledClass: 'disabled',
                keyboard: true,
                select: (event, ui) => this.toggleSelection(event, ui),
                unselect: (event, ui) => this.toggleSelection(event, ui),
                unselectAll: (event, ui) => this.toggleSelection(event, ui),
                stop: (event, ui) => {
                    if (ui.target)
                        this.updateStatusBar()
                },
            })
        }

        scrollToTop() {
            if (this.mediaListElement) this.mediaListElement.scrollTo({top: 0, behavior: 'smooth'})
        }

        selectMarkedItem() {
            if (!this.mediaListElement)
                return

            this.selectItem('[data-media-item-marked]')
        }

        selectFirstItem() {
            if (!this.mediaListElement)
                return

            this.selectItem('[data-media-item]')
        }

        selectItem(selector) {
            const mediaList = this.mediaList()
            if (!mediaList || !this.selection) return

            const found = mediaList.querySelector(selector),
                itemElement = found ? found.closest('.media-item') : null,
                indexPosition = itemElement ? Array.from(mediaList.children).indexOf(itemElement) : -1

            if (!itemElement || indexPosition < 0)
                return

            this.selection.unselect()
            this.selection.select(indexPosition)
            this.selection.focus(indexPosition)

            mediaList.scrollTop = itemElement.offsetTop-30
        }

        getSelectedItems() {
            return this.selection ? this.selection.getSelected() : []
        }

        toggleSelection(event, selection) {
            if (!selection.items)
                return

            const items = this.getSelectedItems()

            if (this.isPreviewSidebarVisible()) {
                this.updateSidebar(items)
            }
        }

        cancelSelection() {
            if (this.selection) this.selection.unselect()
        }

        destroySelection() {
            if (this.selection) this.selection.destroy()
            this.selection = null
        }

        //
        // Navigation

        goToFolder(path, resetSearch) {
            const data = {
                path: path,
                resetSearch: resetSearch !== undefined ? 1 : 0,
            }

            this.execNavigationRequest('onGoToFolder', data)
        }

        afterNavigate() {
            this.initScroll()
            this.initUploader()
            this.initSelection()
            this.initFolderTree()
            this.selectFirstItem()
            this.scrollToTop()
        }

        refresh() {
            this.execNavigationRequest('onGoToFolder', {path: this.currentFolder()})
        }

        execNavigationRequest(handler, data, element) {
            if (element === undefined)
                element = this.form || this.el

            if (this.navigationAjax !== null) {
                try {
                    this.navigationAjax.abort()
                } catch (e) {
                }
                this.releaseNavigationAjax()
            }

            ti.loadingIndicator.show()
            const request = this.navigationAjax = ti.request(element, this.options.alias+'::'+handler, {
                data: data,
            })

            request.finally(() => ti.loadingIndicator.hide())
                .then(() => this.afterNavigate())
                .catch(() => {})
                .finally(() => {
                    if (this.navigationAjax === request) this.releaseNavigationAjax()
                })
        }

        releaseNavigationAjax() {
            this.navigationAjax = null
        }

        //
        // Sidebar

        isPreviewSidebarVisible() {
            const container = this.el.querySelector('[data-media-preview-container]')
            return !!container && !container.classList.contains('hide')
        }

        updateSidebar(items) {
            let container = this.el,
                previewContainer = container.querySelector('[data-media-preview-container]'),
                template, previewTemplate

            // Single selection
            if (items.length == 1) {
                var item = items[0].querySelector('[data-media-item]'),
                    previewSelector = '[data-media-file-selection-template]',
                    itemFileType = item.getAttribute('data-media-item-file-type')

                if (itemFileType === 'video')
                    previewSelector = '[data-media-video-selection-template]'

                if (itemFileType === 'audio')
                    previewSelector = '[data-media-audio-selection-template]'

                if (itemFileType === 'image')
                    previewSelector = '[data-media-image-selection-template]'

                previewTemplate = container.querySelector(previewSelector).innerHTML
                    .replace('{fileType}', itemFileType)
                    .replace('{src}', item.getAttribute('data-media-item-url'))
                    .replace('{url}', item.getAttribute('data-media-item-url'))

                template = container.querySelector('[data-media-single-selection-template]').innerHTML
                previewContainer.innerHTML = template
                    .replace('{name}', item.getAttribute('data-media-item-name'))
                    .replace('{size}', item.getAttribute('data-media-item-size'))
                    .replace('{dimension}', item.getAttribute('data-media-item-dimension'))
                    .replace('{src}', item.getAttribute('data-media-item-url'))
                    .replace('{url}', item.getAttribute('data-media-item-url'))
                    .replace('{path}', item.getAttribute('data-media-item-path'))
                    .replace('{modified}', item.getAttribute('data-media-item-modified'))
                    .replace('<div data-media-preview-placeholder></div>', previewTemplate)
            }
            // No selection
            else if (items.length == 0) {
                template = container.querySelector('[data-media-no-selection-template]').innerHTML
                previewContainer.innerHTML = template
            }
            // Multiple selection
            else {
                template = container.querySelector('[data-media-multi-selection-template]').innerHTML
                previewContainer.innerHTML = template
            }
        }
        updateStatusBar() {
            if (!this.mediaListElement)
                return

            const totalSelected = this.getSelectedItems().length
            document.querySelectorAll('[data-media-total-size]').forEach((el) => el.innerHTML = totalSelected)
        }

        //
        // Uploader

        initUploader() {
            const uploader = this.mediaListElement ? this.mediaListElement.querySelector('[data-control="media-upload"]') : null
            if (!uploader || this.dropzone)
                return

            const dropzoneOptions = {
                url: this.options.url,
                headers: {},
                paramName: 'file_data',
                addRemoveLinks: true,
                maxFilesize: this.options.maxUploadSize, // MB
                clickable: '[data-media-control="upload"]',
                dictInvalidFileType: this.options.extensionNotAllowed,
                dictFileTooBig: 'The uploaded file exceeds the max size allowed.',
                accept: (file, done) => this.checkUploadAllowedType(file, done),
            }

            if (this.options.uniqueId) {
                const token = document.querySelector('meta[name="csrf-token"]')
                dropzoneOptions.headers['X-CSRF-TOKEN'] = token ? token.getAttribute('content') : undefined
                dropzoneOptions.headers['X-IGNITER-FILEUPLOAD'] = this.options.uniqueId
            }

            this.dropzone = uploader.dropzone || new Dropzone(uploader, dropzoneOptions)
            this.dropzone.on('addedfile', () => this.uploadFileAdded())
            this.dropzone.on('error', (file, message, xhr) => this.uploadError(file, message, xhr))
            this.dropzone.on('sending', (file, xhr, formData) => this.uploadSending(file, xhr, formData))
            this.dropzone.on('queuecomplete', () => this.uploadQueueComplete())
        }

        showUploadZone() {
            this.el.querySelectorAll('[data-control="media-upload"]').forEach((el) => ti.utils.show(el))
        }

        hideUploadZone() {
            this.el.querySelectorAll('[data-control="media-upload"]').forEach((el) => ti.utils.hide(el))
        }

        checkUploadAllowedType(file, done) {
            const fileExt = file.name.split('.').pop().toLowerCase()

            done(this.options.allowedExtensions.indexOf(fileExt) == -1 ? this.options.extensionNotAllowed : null)
        }

        destroyUploader() {
            if (!this.dropzone)
                return

            this.dropzone.destroy()
            this.dropzone = null
        }

        uploadFileAdded() {
            this.showUploadZone()
        }

        uploadSending(file, xhr, formData) {
            formData.append('path', this.currentFolder())
        }

        uploadError(file, message, xhr) {
            ti.flashMessage({class: 'danger', text: message})
        }

        uploadQueueComplete() {
            const status = this.dropzone.getAcceptedFiles().some((file) => file.status === 'success')

            if (status) this.refresh()
        }

        //
        // Dialog

        showDialog(options) {
            Swal.fire(Object.assign({}, MediaManager.DIALOG_DEFAULTS, options))
        }

        //
        // Folder Tree

        initFolderTree() {
            this.folderTreeElement = this.el.querySelector('[data-media-control="folder-tree"]')
            if (!this.folderTreeElement || this.folderTreeElement._tiBound) return
            this.folderTreeElement._tiBound = true
            ti.on(this.folderTreeElement, 'click', '[data-media-control="folder-tree-item"]', (event, node) => this.onTreeNodeSelected(event, node))
        }

        folderOptions() {
            const tree = this.folderTreeElement ? this.folderTreeElement.querySelector('.folder-tree') : null
            return tree ? JSON.parse(tree.getAttribute('data-folders')) : {}
        }

        //
        // File and folder operations

        createFolder(event, target) {
            this.showDialog({
                input: 'text',
                text: getData(target, 'swal-title'),
                preConfirm: (name) => this.onCreateFolderSubmit(name),
            })
        }

        renameFolder(event, target) {
            if (this.currentFolder() === '/') {
                ti.flashMessage({text: this.options.renameDisabled, class: 'warning'})
                return
            }

            this.showDialog({
                input: 'text',
                text: getData(target, 'swal-title'),
                preConfirm: (name) => this.onRenameFolderSubmit(name),
            })
        }

        deleteFolder(event, target) {
            if (this.currentFolder() === '/') {
                ti.flashMessage({text: this.options.deleteDisabled, class: 'warning'})
                return
            }

            this.showDialog({
                text: getData(target, 'swal-confirm'),
                icon: 'warning',
                customClass: {
                    confirmButton: "btn-danger",
                },
                preConfirm: () => this.onDeleteFolderSubmit(),
            })
        }

        renameItem(event, target) {
            const items = this.getSelectedItems()
            if (items.length > 1) {
                ti.flashMessage({text: this.options.selectSingleImage, class: 'danger'})
                return
            }

            this.showDialog({
                input: 'text',
                text: getData(target, 'swal-title'),
                preConfirm: (name) => this.onRenameFileSubmit(name),
            })
        }

        moveItems(event, target) {
            if (!this.getSelectedItems().length) {
                ti.flashMessage({text: this.options.moveEmpty, class: 'danger'})
                return
            }

            this.showDialog({
                input: 'select',
                inputOptions: this.folderOptions(),
                text: getData(target, 'swal-title'),
                preConfirm: (selected) => this.onMoveFilesSubmit(selected),
            })
        }

        copyItems(event, target) {
            if (!this.getSelectedItems().length) {
                ti.flashMessage({text: this.options.copyEmpty, class: 'danger'})
                return
            }

            this.showDialog({
                input: 'select',
                inputOptions: this.folderOptions(),
                text: getData(target, 'swal-title'),
                preConfirm: (selected) => this.onCopyFilesSubmit(selected),
            })
        }

        deleteItems(event, target) {
            if (!this.getSelectedItems().length) {
                ti.flashMessage({text: this.options.deleteEmpty, class: 'danger'})
                return
            }

            this.showDialog({
                text: getData(target, 'swal-confirm'),
                icon: 'warning',
                customClass: {
                    confirmButton: "btn-danger",
                },
                preConfirm: () => this.onDeleteFilesSubmit(),
            })
        }

        clearSearchTrackInputTimer() {
            if (this.searchTrackInputTimer === null)
                return

            clearTimeout(this.searchTrackInputTimer)
            this.searchTrackInputTimer = null
        }

        // EVENT HANDLERS
        // ============================

        onBreadcrumbClick(event, target) {
            const path = getData(target, 'path')
            if (path !== undefined && String(path).length)
                this.goToFolder(path)
        }

        onTreeNodeSelected(event, node) {
            const path = getData(node, 'path')
            if (path !== undefined && String(path).length)
                this.goToFolder(path)
        }

        onChoose(event) {
            ti.trigger(this.el, 'ti:mediamanager.insert')
        }

        onControlClick(event, target) {
            switch (getData(target, 'media-control')) {
                case 'refresh':
                    this.refresh()
                    break
                case 'cancel-selection':
                    this.cancelSelection()
                    break
                case 'close-uploader':
                    this.hideUploadZone()
                    break
                case 'new-folder':
                    this.createFolder(event, target)
                    break
                case 'rename-folder':
                    this.renameFolder(event, target)
                    break
                case 'delete-folder':
                    this.deleteFolder(event, target)
                    break
                case 'rename-item':
                    this.renameItem(event, target)
                    break
                case 'move-item':
                    this.moveItems(event, target)
                    break
                case 'copy-item':
                    this.copyItems(event, target)
                    break
                case 'delete-item':
                    this.deleteItems(event, target)
                    break
            }
        }

        onSortingChanged(event, target) {
            this.execNavigationRequest('onSetSorting', {
                sortBy: getData(target, 'media-sort'),
                path: this.currentFolder(),
            })
        }

        onFilterChanged(event, target) {
            this.execNavigationRequest('onSetFilter', {
                filterBy: getData(target, 'media-filter'),
            })
        }

        onSearchChanged(event, target) {
            const data = {
                search: target.value,
            }

            this.clearSearchTrackInputTimer()

            this.searchTrackInputTimer = window.setTimeout(() => {
                this.execNavigationRequest('onSearch', data)
            }, 500)
        }

        submitOperation(handler, data) {
            ti.loadingIndicator.show()

            return ti.request(this.form || this.el, this.options.alias+'::'+handler, {
                data: data,
            }).finally(() => {
                ti.loadingIndicator.hide()
            }).then(() => this.afterNavigate())
        }

        selectedFiles() {
            return this.getSelectedItems().map((element) => {
                const item = element.querySelector('[data-media-item]')
                return {
                    'path': item.getAttribute('data-media-item-name'),
                    'type': item.getAttribute('data-media-item-type'),
                }
            })
        }

        onCreateFolderSubmit(name) {
            return this.submitOperation('onCreateFolder', {name: name, path: this.currentFolder()})
        }

        onRenameFolderSubmit(name) {
            return this.submitOperation('onRenameFolder', {name: name, path: this.currentFolder()})
        }

        onDeleteFolderSubmit() {
            return this.submitOperation('onDeleteFolder', {path: this.currentFolder()})
        }

        onRenameFileSubmit(name) {
            const item = this.getSelectedItems()[0].querySelector('[data-media-item]')

            return this.submitOperation('onRenameFile', {
                file: item.getAttribute('data-media-item-name'),
                name: name,
                path: this.currentFolder(),
            })
        }

        onMoveFilesSubmit(selected) {
            return this.submitOperation('onMoveFiles', {files: this.selectedFiles(), destination: selected, path: this.currentFolder()})
        }

        onCopyFilesSubmit(selected) {
            return this.submitOperation('onCopyFiles', {files: this.selectedFiles(), destination: selected, path: this.currentFolder()})
        }

        onDeleteFilesSubmit() {
            return this.submitOperation('onDeleteFiles', {files: this.selectedFiles(), path: this.currentFolder()})
        }
    }

    MediaManager.DIALOG_DEFAULTS = {
        title: '',
        confirmButtonText: 'Apply',
        cancelButtonText: 'Cancel',
        showCancelButton: true,
        showLoaderOnConfirm: true,
        customClass: {
            confirmButton: "btn-primary",
            cancelButton: "btn-default",
        },
    }

    MediaManager.DEFAULTS = {
        url: window.location,
        alias: '',
        selectMode: 'multi',
        chooseButton: false,
        chooseButtonText: 'Choose',
        uniqueId: null,
        maxUploadSize: 0,
        allowedExtensions: [],
        renameDisabled: 'Folder can not be renamed.',
        moveDisabled: 'Folder can not be moved.',
        deleteDisabled: 'Folder can not be deleted.',
        deleteConfirm: 'Delete the selected folder/file(s)?',
        moveEmpty: 'Please select files to move.',
        copyEmpty: 'Please select files to copy.',
        deleteEmpty: 'Please select files to delete.',
        selectSingleImage: 'Please select a single image.',
        selectionNotImage: 'The selected item is not an image.',
        extensionNotAllowed: 'File extension is not allowed.',
    }

    ti.mediaManager.Selection = MediaSelection

    ti.widget('mediaManager', MediaManager, {selector: 'div[data-control=media-manager]'})
})();
