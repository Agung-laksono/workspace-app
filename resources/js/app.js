import Sortable from 'sortablejs';
import autoAnimate from '@formkit/auto-animate';
import './echo';

window.Sortable = Sortable;

window.initKanbanColumnSortable = function (el, wire, canDrag, isTopLevel) {
    if (!window.Sortable || el._sortable_initialized) return;
    el._sortable_initialized = true;
    window.Sortable.create(el, {
        disabled: !canDrag,
        group: {
            name: 'kanban-cols',
            pull: true,
            put: (to, from, dragEl) => {
                if (!dragEl.hasAttribute('data-column-id')) {
                    return false;
                }
                if (!isTopLevel) {
                    return !dragEl.hasAttribute('data-is-group');
                }
                const destParent = to.el.getAttribute('data-parent-id');
                if (destParent !== '' && destParent !== null) {
                    return !dragEl.hasAttribute('data-is-group');
                }
                return true;
            }
        },
        draggable: '[data-column-id]',
        handle: '.column-header-handle',
        animation: 150,
        fallbackOnBody: true,
        touchStartThreshold: 5,
        ghostClass: 'opacity-20',
        dragClass: 'rotate-2',
        onEnd: async (e) => {
            const itemId = e.item.getAttribute('data-column-id');
            if (!itemId) return;
            let newParentId = e.to.getAttribute('data-parent-id') || null;
            if (newParentId === '') newParentId = null;
            const orderedIds = Array.from(e.to.children)
                .filter(c => c.hasAttribute('data-column-id'))
                .map(c => c.getAttribute('data-column-id'));
            const ok = await wire.moveColumnAndReorder(itemId, newParentId, orderedIds);
            if (ok === false && e.from) {
                const siblings = Array.from(e.from.children).filter(c => c.hasAttribute('data-column-id') && c !== e.item);
                const refNode = siblings[e.oldIndex] || null;
                e.from.insertBefore(e.item, refNode);
            }
        }
    });
};

window.initSubtaskSortable = function (el, wire, canEdit) {
    if (!canEdit || !window.Sortable || el._sortable_initialized) return;
    el._sortable_initialized = true;
    window.Sortable.create(el, {
        group: 'subtasks',
        animation: 250,
        fallbackOnBody: true,
        swapThreshold: 0.65,
        draggable: '[data-subtask-id]',
        handle: '.subtask-drag-handle',
        ghostClass: 'subtask-ghost',
        dragClass: 'subtask-drag',
        chosenClass: 'subtask-chosen',
        onEnd: async (e) => {
            const itemId = e.item.getAttribute('data-subtask-id');
            if (!itemId) return;

            const newParentId = e.to.getAttribute('data-parent-id') || null;
            const orderedIds = Array.from(e.to.children)
                .filter(c => c.hasAttribute('data-subtask-id'))
                .map(c => c.getAttribute('data-subtask-id'));

            const ok = await wire.reorderSubtasks(itemId, newParentId, orderedIds);
            if (ok === false && e.from) {
                const siblings = Array.from(e.from.children).filter(c => c.hasAttribute('data-subtask-id') && c !== e.item);
                const firstNonSubtask = Array.from(e.from.children).find(c => !c.hasAttribute('data-subtask-id')) || null;
                const refNode = siblings[e.oldIndex] || firstNonSubtask;
                e.from.insertBefore(e.item, refNode);
            }
        }
    });
};

window.liveTaskTimer = function (startMs = null, serverNowMs = null, baseMinutes = 0) {
    return {
        startMs: startMs ? Number(startMs) : null,
        offsetMs: serverNowMs ? (Date.now() - Number(serverNowMs)) : 0,
        baseMinutes: Number(baseMinutes || 0),
        elapsedSeconds: 0,
        _interval: null,
        _onVisible: null,

        init() {
            this.tick();
            if (!this.startMs) return;

            this._interval = setInterval(() => this.tick(), 1000);
            this._onVisible = () => {
                if (document.visibilityState === 'visible') this.tick();
            };
            document.addEventListener('visibilitychange', this._onVisible);
        },

        destroy() {
            if (this._interval) {
                clearInterval(this._interval);
                this._interval = null;
            }
            if (this._onVisible) {
                document.removeEventListener('visibilitychange', this._onVisible);
                this._onVisible = null;
            }
        },

        tick() {
            if (!this.startMs) {
                this.elapsedSeconds = 0;
                return;
            }
            const nowSynced = Date.now() - this.offsetMs;
            this.elapsedSeconds = Math.max(0, Math.floor((nowSynced - this.startMs) / 1000));
        },

        shortClock() {
            const total = this.elapsedSeconds;
            const h = Math.floor(total / 3600);
            const m = Math.floor((total % 3600) / 60);
            const s = total % 60;
            const pad = (n) => String(n).padStart(2, '0');
            return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
        },

        fullClock() {
            const total = this.elapsedSeconds;
            const h = Math.floor(total / 3600);
            const m = Math.floor((total % 3600) / 60);
            const s = total % 60;
            const pad = (n) => String(n).padStart(2, '0');
            return `${pad(h)}:${pad(m)}:${pad(s)}`;
        },

        totalSummary() {
            const totalSec = Math.max(0, (this.baseMinutes * 60) + this.elapsedSeconds);
            if (totalSec === 0) return '0m';
            const h = Math.floor(totalSec / 3600);
            const m = Math.floor((totalSec % 3600) / 60);
            const s = totalSec % 60;
            if (h > 0) return `${h}j ${m}m`;
            if (m > 0) return this.startMs ? `${m}m ${s}d` : `${m}m`;
            return `${s}d`;
        }
    };
};

function registerAppAlpineComponents() {
    if (!window.Alpine || window.__appAlpineRegistered) return;
    window.__appAlpineRegistered = true;

    window.Alpine.data('liveTaskTimer', window.liveTaskTimer);

    window.Alpine.data('richEditorComponent', ({ value, height = '400px', uploadUrl = '/media/upload', listUrl = '/media/list', deleteUrl = '/media/delete' }) => ({
        value,
        height,
        uploadUrl,
        listUrl,
        deleteUrl,
        showMedia: false,
        _mediaCallback: null,
        _activeEditorInstance: null,
        mediaImages: [],
        mediaLoading: false,
        mediaSearch: '',
        mediaUploading: false,
        mediaDragover: false,
        mediaSelected: null,
        isUpdating: false,
        _isEditorInitialized: false,
        _isInitializing: false,
        _resizeObserver: null,
        _auxObserver: null,
        editorLoading: false,

        init() {
            this.$watch('value', (val) => {
                if (!this.isUpdating) {
                    if (this._activeEditorInstance) {
                        const current = this._activeEditorInstance.getContent();
                        if (current !== (val || '')) {
                            this._activeEditorInstance.setContent(val || '');
                        }
                    } else if (this.$refs.textarea) {
                        this.$refs.textarea.value = val || '';
                    }
                }
            });
        },

        _cleanupAuxObserver() {
            if (this._auxObserver) {
                this._auxObserver.disconnect();
                this._auxObserver = null;
            }
        },

        _adoptModalAuxSinks(modalEl) {
            if (!modalEl || !modalEl.isConnected) return;

            let aux = modalEl.querySelector(':scope > .tinymce-aux-host');
            if (!aux) {
                aux = document.createElement('div');
                aux.className = 'tinymce-aux-host';
                modalEl.appendChild(aux);
            }

            document.querySelectorAll('body > .tox-tinymce-aux, body > .tox-silver-sink').forEach((sink) => {
                if (sink.parentElement !== aux) {
                    aux.appendChild(sink);
                }
            });
        },

        destroy() {
            if (this._resizeObserver) {
                this._resizeObserver.disconnect();
                this._resizeObserver = null;
            }
            this._cleanupAuxObserver();
            if (this._activeEditorInstance && window.tinymce) {
                window.tinymce.remove(this._activeEditorInstance);
            }
            this._activeEditorInstance = null;
            this._isEditorInitialized = false;
            this._isInitializing = false;
            document.body.style.overflow = '';
            document.body.classList.remove('tox-dialog__disable-scroll');
        },

        loadTinyMCE(callback) {
            if (window.tinymce) return callback(true);
            if (!window._tinyLoadingPromise) {
                window._tinyLoadingPromise = new Promise((resolve) => {
                    const script = document.createElement('script');
                    script.src = '/vendor/tinymce/tinymce.min.js';
                    script.onload = () => resolve(true);
                    script.onerror = () => {
                        window._tinyLoadingPromise = null;
                        resolve(false);
                    };
                    document.head.appendChild(script);
                });
            }
            window._tinyLoadingPromise.then(callback);
        },

        initEditor() {
            const self = this;
            const tryInit = () => {
                if (self.$el.offsetWidth > 50 && !self._isEditorInitialized && !self._isInitializing) {
                    self._isInitializing = true;
                    self._doInit();
                }
            };

            const observer = new ResizeObserver((entries) => {
                for (const entry of entries) {
                    const w = entry.contentRect.width;
                    if (w > 50 && !self._isEditorInitialized && !self._isInitializing) {
                        self._isInitializing = true;
                        self._doInit();
                    } else if (w === 0 && (self._isEditorInitialized || self._isInitializing)) {
                        self._isEditorInitialized = false;
                        self._isInitializing = false;
                        self.editorLoading = false;
                        self._cleanupAuxObserver();
                        if (self._activeEditorInstance && window.tinymce) {
                            try { window.tinymce.remove(self._activeEditorInstance); } catch (e) {}
                        }
                        self._activeEditorInstance = null;
                    } else if (w > 50 && self._isEditorInitialized && self._activeEditorInstance) {
                        self._activeEditorInstance.fire('ResizeWindow');
                    }
                }
            });
            observer.observe(this.$el);
            this._resizeObserver = observer;
            this.$nextTick(tryInit);
        },

        _doInit() {
            if (!this.$refs.textarea) {
                this._isInitializing = false;
                return;
            }
            this.editorLoading = true;

            const modalEl = this.$el.closest('[data-rich-editor-modal], dialog');
            const modalAux = modalEl?.querySelector(':scope > .tinymce-aux-host');
            let aux = modalAux;
            if (!aux) {
                const hostParent = modalEl || this.$el.closest('[wire\\:ignore]') || this.$el;
                aux = hostParent.querySelector(':scope > .tinymce-aux-host');
                if (!aux) {
                    aux = document.createElement('div');
                    aux.className = 'tinymce-aux-host';
                    hostParent.appendChild(aux);
                }
            }

            this._cleanupAuxObserver();
            if (modalEl) {
                this._adoptModalAuxSinks(modalEl);
                this._auxObserver = new MutationObserver((mutations) => {
                    for (const m of mutations) {
                        for (const node of m.addedNodes) {
                            if (node.nodeType === 1 && (node.classList.contains('tox-tinymce-aux') || node.classList.contains('tox-silver-sink'))) {
                                this._adoptModalAuxSinks(modalEl);
                                return;
                            }
                        }
                    }
                });
                this._auxObserver.observe(document.body, { childList: true });
            }

            this.loadTinyMCE((loaded) => {
                if (!loaded || !window.tinymce || !this.$refs.textarea || !this.$el.isConnected || this.$el.offsetWidth <= 50) {
                    this.editorLoading = false;
                    this._isInitializing = false;
                    return;
                }

                if (this._activeEditorInstance) {
                    try { window.tinymce.remove(this._activeEditorInstance); } catch (e) {}
                    this._activeEditorInstance = null;
                }

                if (this.$refs.textarea.id) {
                    const existing = window.tinymce.get(this.$refs.textarea.id);
                    if (existing) {
                        try { window.tinymce.remove(existing); } catch (e) {}
                    }
                }

                const isDark = document.documentElement.classList.contains('dark');
                const isFullHeight = String(this.height).trim() === '100%';
                const self = this;

                try {
                    window.tinymce.init({
                        target: this.$refs.textarea,
                        base_url: '/vendor/tinymce',
                        suffix: '.min',
                        ui_container: aux,
                        license_key: 'gpl',
                        ...(isFullHeight
                            ? { height: '100%', resize: false }
                            : { min_height: parseInt(this.height, 10) || 300, max_height: 800, autoresize_bottom_margin: 20 }),
                        menubar: false,
                        promotion: false,
                        branding: false,
                        skin: isDark ? 'oxide-dark' : 'oxide',
                        content_css: isDark ? 'dark' : 'default',
                        plugins: isFullHeight ? 'lists link table code image' : 'lists link table code image autoresize',
                        toolbar_mode: 'wrap',
                        toolbar: 'undo redo | blocks | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright | bullist numlist | blockquote table | link image medialibrary | code',
                        table_toolbar: 'tableprops tabledelete | tableinsertrowbefore tableinsertrowafter tabledeleterow | tableinsertcolbefore tableinsertcolafter tabledeletecol',
                        automatic_uploads: true,
                        images_upload_handler: (blobInfo) => new Promise((resolve, reject) => {
                            const formData = new FormData();
                            formData.append('image', blobInfo.blob(), blobInfo.filename());
                            formData.append('_token', document.querySelector('meta[name=csrf-token]')?.content || '');
                            fetch(self.uploadUrl, { method: 'POST', body: formData })
                                .then((r) => {
                                    if (!r.ok) throw new Error('HTTP ' + r.status);
                                    return r.json();
                                })
                                .then((data) => {
                                    if (!data?.location) throw new Error('Invalid response');
                                    resolve(data.location);
                                })
                                .catch(() => reject('Upload gagal.'));
                        }),
                        setup: (editor) => {
                            editor.ui.registry.addButton('medialibrary', {
                                icon: 'gallery',
                                tooltip: 'Buka Media Library',
                                onAction: () => {
                                    self._activeEditorInstance = editor;
                                    self._mediaCallback = null;
                                    self.openMediaLibrary();
                                }
                            });

                            editor.on('init', () => {
                                self._isEditorInitialized = true;
                                self._isInitializing = false;
                                self._activeEditorInstance = editor;
                                editor.setContent(self.value || '');
                                self.editorLoading = false;
                                if (modalEl) {
                                    self._adoptModalAuxSinks(modalEl);
                                }
                                requestAnimationFrame(() => {
                                    requestAnimationFrame(() => {
                                        editor.fire('ResizeWindow');
                                    });
                                });
                            });

                            editor.on('change keyup paste undo redo ExecCommand SetContent blur', () => {
                                self.isUpdating = true;
                                self.value = editor.getContent();
                                setTimeout(() => { self.isUpdating = false; }, 100);
                            });

                            editor.on('focus', () => {
                                self._activeEditorInstance = editor;
                            });
                        }
                    }).catch(() => {
                        self.editorLoading = false;
                        self._isInitializing = false;
                    });
                } catch (err) {
                    self.editorLoading = false;
                    self._isInitializing = false;
                }
            });
        },

        openMediaLibrary() {
            this.showMedia = true;
            this.mediaSelected = null;
            this.mediaSearch = '';
            this.loadMedia();
        },

        closeMediaLibrary() {
            this.showMedia = false;
            this._mediaCallback = null;
        },

        async loadMedia() {
            this.mediaLoading = true;
            try {
                const url = new URL(this.listUrl, window.location.origin);
                if (this.mediaSearch) url.searchParams.set('search', this.mediaSearch);
                const res = await fetch(url);
                this.mediaImages = await res.json();
            } catch (e) {
                this.mediaImages = [];
            }
            this.mediaLoading = false;
        },

        async uploadMediaFiles(files) {
            if (!files || files.length === 0) return;
            this.mediaUploading = true;
            const token = document.querySelector('meta[name=csrf-token]')?.content || '';
            for (const file of files) {
                if (!file.type.startsWith('image/')) continue;
                const formData = new FormData();
                formData.append('image', file);
                formData.append('_token', token);
                await fetch(this.uploadUrl, { method: 'POST', body: formData });
            }
            this.mediaUploading = false;
            this.loadMedia();
        },

        escapeAttr(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        },

        insertSelectedMedia() {
            if (!this.mediaSelected) return;
            if (this._mediaCallback) {
                this._mediaCallback(this.mediaSelected.url, { title: this.mediaSelected.name });
                this._mediaCallback = null;
            } else if (this._activeEditorInstance) {
                const safeUrl = this.escapeAttr(this.mediaSelected.url);
                const safeName = this.escapeAttr(this.mediaSelected.name);
                this._activeEditorInstance.insertContent(
                    `<img src="${safeUrl}" alt="${safeName}" style="max-width:100%;" />`
                );
            }
            this.showMedia = false;
            this.mediaSelected = null;
        },

        async deleteMedia(img) {
            if (!confirm('Hapus gambar ini permanen?')) return;
            const token = document.querySelector('meta[name=csrf-token]')?.content || '';
            await fetch(this.deleteUrl, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ path: img.path })
            });
            if (this.mediaSelected?.path === img.path) this.mediaSelected = null;
            this.loadMedia();
        },

        formatSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1048576).toFixed(1) + ' MB';
        }
    }));

    window.Alpine.directive('animate', (el) => {
        const animation = autoAnimate(el);
        if (el._x_cleanup) {
            el._x_cleanup(() => {
                if (animation) animation.disable();
            });
        }
    });
}

if (window.Alpine) {
    registerAppAlpineComponents();
} else {
    document.addEventListener('alpine:init', registerAppAlpineComponents);
}

window.toSafeDataUrl = function (canvas, quality) {
    try {
        const webp = canvas.toDataURL('image/webp', quality);
        if (webp && webp.length > 200 && webp.startsWith('data:image/webp')) {
            return { dataUrl: webp, ext: 'webp', mime: 'image/webp' };
        }
    } catch (e) { }
    const jpeg = canvas.toDataURL('image/jpeg', quality ?? 0.85);
    return { dataUrl: jpeg, ext: 'jpg', mime: 'image/jpeg' };
};

window.imageCropperData = (wireModel = 'image', nameModel = null, cropperId = null) => {
    return {
        cropperId: cropperId,
        isProcessing: false,
        isCropping: false,
        isDragging: false,
        originalFile: null,
        originalSize: 0,
        newSize: 0,
        previewSize: 0,
        hasCropped: false,
        maxSize: 800,
        quality: 0.4,
        customFileName: '',

        imgSrc: null,
        workingImgSrc: null,
        croppedImgSrc: null,
        imgNatW: 0,
        imgNatH: 0,
        imgDispW: 0,
        imgDispH: 0,

        cropX: 0,
        cropY: 0,
        cropW: 0,
        cropH: 0,

        dragMode: null,
        dragStartX: 0,
        dragStartY: 0,
        dragStartCropX: 0,
        dragStartCropY: 0,
        dragStartCropW: 0,
        dragStartCropH: 0,

        ratioLabel: '4:3',
        aspectRatio: 4 / 3,

        rotation: 0,
        flipH: false,
        flipV: false,
        containerWidth: 400,
        removedServerImage: false,
        hasServerImage: false,

        async pickFile(mode = 'gallery') {
            if (mode === 'camera') {
                if (this.$refs.fileInputCamera) this.$refs.fileInputCamera.click();
                else if (this.$refs.fileInputServerCamera) this.$refs.fileInputServerCamera.click();
                else if (this.$refs.fileInputAltCamera) this.$refs.fileInputAltCamera.click();
            } else {
                if (this.$refs.fileInputMain) this.$refs.fileInputMain.click();
                else if (this.$refs.fileInputAlt) this.$refs.fileInputAlt.click();
                else if (this.$refs.fileInputServer) this.$refs.fileInputServer.click();
            }
        },

        processFile(file) {
            this.originalFile = file;
            if (this.originalFile) {
                this.removedServerImage = false;
                this.hasCropped = false;
                this.rotation = 0;
                this.flipH = false;
                this.flipV = false;
                this.originalSize = this.originalFile.size;

                let baseName = this.originalFile.name;
                const lastDot = baseName.lastIndexOf('.');
                if (lastDot > 0) baseName = baseName.substring(0, lastDot);
                this.customFileName = baseName;

                this.startCrop();
            }
        },

        handleFile(event) {
            const file = event.target.files[0];
            if (!file) return;
            this.processFile(file);
            event.target.value = '';
        },

        setRatio(label) {
            this.ratioLabel = label;
            switch (label) {
                case '1:1': this.aspectRatio = 1; break;
                case '4:3': this.aspectRatio = 4 / 3; break;
                case '16:9': this.aspectRatio = 16 / 9; break;
                case 'Bebas': this.aspectRatio = null; break;
            }
            this.initCropBox();
            this.$nextTick(() => this.updatePreviewSize());
        },

        startCrop() {
            this.isCropping = true;
            this.isProcessing = false;
            const reader = new FileReader();
            reader.onload = (e) => {
                this.imgSrc = e.target.result;
                this.applyTransformations();
            };
            reader.readAsDataURL(this.originalFile);
        },

        applyTransformations() {
            this.isProcessing = true;
            const img = new Image();
            img.onload = () => {
                const maxCanvasDim = 2048;
                let drawWidth = img.width;
                let drawHeight = img.height;

                if (drawWidth > maxCanvasDim || drawHeight > maxCanvasDim) {
                    const ratio = Math.min(maxCanvasDim / drawWidth, maxCanvasDim / drawHeight);
                    drawWidth = Math.round(drawWidth * ratio);
                    drawHeight = Math.round(drawHeight * ratio);
                }

                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                const isRotated = this.rotation % 180 !== 0;
                canvas.width = isRotated ? drawHeight : drawWidth;
                canvas.height = isRotated ? drawWidth : drawHeight;

                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate((this.rotation * Math.PI) / 180);
                ctx.scale(this.flipH ? -1 : 1, this.flipV ? -1 : 1);
                ctx.drawImage(img, -drawWidth / 2, -drawHeight / 2, drawWidth, drawHeight);

                const hasAlphaSource = ['image/png', 'image/webp', 'image/gif'].includes(this.originalFile?.type);
                this.workingImgSrc = canvas.toDataURL(hasAlphaSource ? 'image/png' : 'image/jpeg', 0.92);
                this.imgNatW = canvas.width;
                this.imgNatH = canvas.height;

                const vw = typeof window !== 'undefined' && window.innerWidth ? window.innerWidth : 400;
                const maxW = Math.min(400, Math.max(200, vw - 64));
                const maxH = 350;
                const ratio = Math.min(maxW / this.imgNatW, maxH / this.imgNatH);

                this.imgDispW = Math.round(this.imgNatW * ratio);
                this.imgDispH = Math.round(this.imgNatH * ratio);
                this.containerWidth = this.imgDispW;

                this.$nextTick(() => {
                    this.initCropBox();
                    this.updatePreviewSize();
                    this.isProcessing = false;
                });
            };
            img.src = this.imgSrc;
        },

        rotateLeft() {
            this.rotation = (this.rotation - 90 + 360) % 360;
            this.applyTransformations();
        },

        rotateRight() {
            this.rotation = (this.rotation + 90) % 360;
            this.applyTransformations();
        },

        toggleFlipH() {
            this.flipH = !this.flipH;
            this.applyTransformations();
        },

        toggleFlipV() {
            this.flipV = !this.flipV;
            this.applyTransformations();
        },

        initCropBox() {
            const ar = this.aspectRatio;
            const w = this.imgDispW;
            const h = this.imgDispH;

            if (ar) {
                if (w / h > ar) {
                    this.cropH = Math.round(h * 0.8);
                    this.cropW = Math.round(this.cropH * ar);
                } else {
                    this.cropW = Math.round(w * 0.8);
                    this.cropH = Math.round(this.cropW / ar);
                }
            } else {
                this.cropW = Math.round(w * 0.8);
                this.cropH = Math.round(h * 0.8);
            }

            this.cropX = Math.round((w - this.cropW) / 2);
            this.cropY = Math.round((h - this.cropH) / 2);
        },

        onPointerDown(e, mode) {
            e.preventDefault();
            this.dragMode = mode;
            const point = e.touches ? e.touches[0] : e;
            this.dragStartX = point.clientX;
            this.dragStartY = point.clientY;
            this.dragStartCropX = this.cropX;
            this.dragStartCropY = this.cropY;
            this.dragStartCropW = this.cropW;
            this.dragStartCropH = this.cropH;

            const onMove = (ev) => this.onPointerMove(ev);
            const onUp = () => {
                if (this.dragMode) {
                    this.updatePreviewSize();
                }
                this.dragMode = null;
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
                document.removeEventListener('touchmove', onMove);
                document.removeEventListener('touchend', onUp);
            };
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
            document.addEventListener('touchmove', onMove, { passive: false });
            document.addEventListener('touchend', onUp);
        },

        onPointerMove(e) {
            if (!this.dragMode) return;
            e.preventDefault();
            const point = e.touches ? e.touches[0] : e;
            const dx = point.clientX - this.dragStartX;
            const dy = point.clientY - this.dragStartY;
            const ar = this.aspectRatio;
            const minSize = 40;

            if (this.dragMode === 'move') {
                let nx = this.dragStartCropX + dx;
                let ny = this.dragStartCropY + dy;
                nx = Math.max(0, Math.min(nx, this.imgDispW - this.cropW));
                ny = Math.max(0, Math.min(ny, this.imgDispH - this.cropH));
                this.cropX = nx;
                this.cropY = ny;
            } else {
                let nw = this.dragStartCropW;
                let nh = this.dragStartCropH;
                let nx = this.dragStartCropX;
                let ny = this.dragStartCropY;

                if (this.dragMode.includes('e')) nw = this.dragStartCropW + dx;
                if (this.dragMode.includes('w')) { nw = this.dragStartCropW - dx; nx = this.dragStartCropX + dx; }
                if (this.dragMode.includes('s')) nh = this.dragStartCropH + dy;
                if (this.dragMode.includes('n')) { nh = this.dragStartCropH - dy; ny = this.dragStartCropY + dy; }

                nw = Math.max(minSize, nw);
                nh = Math.max(minSize, nh);

                if (ar) {
                    if (this.dragMode.includes('e') || this.dragMode.includes('w')) {
                        nh = Math.round(nw / ar);
                    } else {
                        nw = Math.round(nh * ar);
                    }
                }

                if (nx < 0) { nw += nx; nx = 0; }
                if (ny < 0) { nh += ny; ny = 0; }
                if (nx + nw > this.imgDispW) nw = this.imgDispW - nx;
                if (ny + nh > this.imgDispH) nh = this.imgDispH - ny;

                if (ar) nh = Math.round(nw / ar);

                this.cropX = nx;
                this.cropY = ny;
                this.cropW = nw;
                this.cropH = nh;
            }
        },

        generateCanvas() {
            return new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    const scaleX = this.imgNatW / this.imgDispW;
                    const scaleY = this.imgNatH / this.imgDispH;
                    const sx = this.cropX * scaleX;
                    const sy = this.cropY * scaleY;
                    const sw = this.cropW * scaleX;
                    const sh = this.cropH * scaleY;

                    let destW = Math.min(this.maxSize, Math.round(sw));
                    let destH = Math.round(destW * (sh / sw));
                    if (destH > this.maxSize) {
                        destH = this.maxSize;
                        destW = Math.round(destH * (sw / sh));
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = destW;
                    canvas.height = destH;
                    const ctx = canvas.getContext('2d');
                    const hasAlphaSource = ['image/png', 'image/webp', 'image/gif'].includes(this.originalFile?.type);
                    if (!hasAlphaSource) {
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, destW, destH);
                    }
                    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, destW, destH);
                    resolve(canvas);
                };
                img.src = this.workingImgSrc;
            });
        },

        async updatePreviewSize() {
            if (!this.workingImgSrc) return;
            const canvas = await this.generateCanvas();
            const { dataUrl } = window.toSafeDataUrl(canvas, this.quality);
            const base64Length = dataUrl.length - (dataUrl.indexOf(',') + 1);
            this.previewSize = Math.floor(base64Length * 0.75);
        },

        async applyCrop() {
            if (!this.workingImgSrc) return;
            this.isProcessing = true;

            const canvas = await this.generateCanvas();
            const { dataUrl, ext } = window.toSafeDataUrl(canvas, this.quality);
            const base64Length = dataUrl.length - (dataUrl.indexOf(',') + 1);
            this.newSize = Math.floor(base64Length * 0.75);

            this.croppedImgSrc = dataUrl;
            if (this.$wire) {
                this.$wire.set(wireModel, dataUrl);
                if (nameModel && this.originalFile) {
                    let finalName = this.customFileName.trim() ? this.customFileName.trim() : this.originalFile.name;
                    const dotIdx = finalName.lastIndexOf('.');
                    if (dotIdx > 0) finalName = finalName.substring(0, dotIdx);
                    finalName += '.' + ext;
                    this.$wire.set(nameModel, finalName);
                }
            } else {
                let finalName = this.customFileName.trim() ? this.customFileName.trim() : (this.originalFile ? this.originalFile.name : 'image');
                const dotIdx = finalName.lastIndexOf('.');
                if (dotIdx > 0) finalName = finalName.substring(0, dotIdx);
                finalName += '.' + ext;
                this.$dispatch('image-cropped', { dataUrl, finalName, ext, id: cropperId });
            }
            this.hasCropped = true;
            this.isCropping = false;
            this.isProcessing = false;
        },

        cancelCrop() {
            this.isCropping = false;
            if (!this.hasCropped) {
                this.resetCropperState();
            }
        },

        async applyOriginal() {
            if (!this.imgSrc) return;
            this.isProcessing = true;

            const img = new Image();
            img.onload = () => {
                let drawWidth = img.width;
                let drawHeight = img.height;
                const maxDim = this.maxSize || 2048;

                if (drawWidth > maxDim || drawHeight > maxDim) {
                    const ratio = Math.min(maxDim / drawWidth, maxDim / drawHeight);
                    drawWidth = Math.round(drawWidth * ratio);
                    drawHeight = Math.round(drawHeight * ratio);
                }

                const canvas = document.createElement('canvas');
                canvas.width = drawWidth;
                canvas.height = drawHeight;
                const ctx = canvas.getContext('2d');
                const hasAlphaSource = ['image/png', 'image/webp', 'image/gif'].includes(this.originalFile?.type);
                if (!hasAlphaSource) {
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                }
                ctx.drawImage(img, 0, 0, drawWidth, drawHeight);

                const { dataUrl, ext } = window.toSafeDataUrl(canvas, 0.92);
                const base64Length = dataUrl.length - (dataUrl.indexOf(',') + 1);
                this.newSize = Math.floor(base64Length * 0.75);

                this.croppedImgSrc = dataUrl;
                if (this.$wire) {
                    this.$wire.set(wireModel, dataUrl);
                    if (nameModel && this.originalFile) {
                        let finalName = this.customFileName.trim() ? this.customFileName.trim() : this.originalFile.name;
                        const dotIdx = finalName.lastIndexOf('.');
                        if (dotIdx > 0) finalName = finalName.substring(0, dotIdx);
                        finalName += '.' + ext;
                        this.$wire.set(nameModel, finalName);
                    }
                } else {
                    let finalName = this.customFileName.trim() ? this.customFileName.trim() : (this.originalFile ? this.originalFile.name : 'image');
                    const dotIdx = finalName.lastIndexOf('.');
                    if (dotIdx > 0) finalName = finalName.substring(0, dotIdx);
                    finalName += '.' + ext;
                    this.$dispatch('image-cropped', { dataUrl, finalName, ext, id: cropperId });
                }
                this.hasCropped = true;
                this.isCropping = false;
                this.isProcessing = false;
            };
            img.src = this.imgSrc;
        },

        removeImage() {
            const hadServer = this.hasServerImage && !this.originalFile;
            this.removedServerImage = true;
            this.resetCropperState();
            if (this.$wire && wireModel) {
                this.$wire.set(wireModel, hadServer ? '__remove__' : null);
            }
        },

        resetCropper() {
            this.isCropping = false;
            this.hasCropped = false;
            this.removedServerImage = false;
            this.resetCropperState();
        },

        resetCropperState() {
            this.originalFile = null;
            this.imgSrc = null;
            this.workingImgSrc = null;
            this.croppedImgSrc = null;
            this.customFileName = '';
            this.rotation = 0;
            this.flipH = false;
            this.flipV = false;

            if (this.$refs.fileInputMain) this.$refs.fileInputMain.value = '';
            if (this.$refs.fileInputAlt) this.$refs.fileInputAlt.value = '';

            const fileInputs = this.$el.querySelectorAll('input[type="file"]');
            fileInputs.forEach(input => { input.value = ''; });
        },

        formatSize(bytes) {
            if (bytes === 0) return '0 KB';
            return (bytes / 1024).toFixed(1) + ' KB';
        }
    };
};

window.commentComposerComponent = function (users = []) {
    return {
        showEmojiPicker: false,
        mentionOpen: false,
        mentionMode: 'typing',
        mentionQuery: '',
        mentionStartIndex: null,
        mentionActiveIndex: 0,
        mentionSearch: '',
        commentDraft: '',
        users: Array.isArray(users) ? users : [],

        init() {
            this.commentDraft = this.$wire.newComment || '';
            this.$watch('$wire.newComment', (val) => {
                this.commentDraft = val || '';
            });

            if (!customElements.get('emoji-picker')) {
                const s = document.createElement('script');
                s.type = 'module';
                s.src = 'https://cdn.jsdelivr.net/npm/emoji-picker-element@1/index.js';
                document.head.appendChild(s);
            }

            this.$refs.emojiPicker?.addEventListener('emoji-click', (event) => {
                const textarea = this.$refs.textarea;
                if (!textarea) return;
                const start = textarea.selectionStart ?? textarea.value.length;
                const end = textarea.selectionEnd ?? textarea.value.length;
                const text = textarea.value;
                const updated = text.slice(0, start) + event.detail.unicode + text.slice(end);
                textarea.value = updated;
                this.commentDraft = updated;
                const nextPos = start + event.detail.unicode.length;
                textarea.focus();
                textarea.setSelectionRange(nextPos, nextPos);
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                this.showEmojiPicker = false;
            });
        },

        get filteredUsers() {
            const q = (this.mentionMode === 'button' ? this.mentionSearch : this.mentionQuery).trim().toLowerCase();
            if (!q) return this.users;
            return this.users.filter((u) =>
                (u.name && u.name.toLowerCase().includes(q)) ||
                (u.email && u.email.toLowerCase().includes(q))
            );
        },

        get detectedMentions() {
            const text = (this.commentDraft || '').toLowerCase();
            if (!text.includes('@')) return [];
            const sorted = [...this.users].sort((a, b) => (b.name?.length || 0) - (a.name?.length || 0));
            const found = [];
            let masked = text;
            for (const u of sorted) {
                if (!u.name) continue;
                const escaped = u.name.toLowerCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const re = new RegExp('(^|[\\s(\\[{"\'])@' + escaped + '(?=$|[\\s.,!?:;\\)\\]}"\'])', 'i');
                if (re.test(masked)) {
                    found.push(u);
                    masked = masked.replace(re, '$1 ');
                }
            }
            return found;
        },

        onTextareaInput(e) {
            this.commentDraft = e.target.value;
            this.checkMentionTrigger();
        },

        checkMentionTrigger() {
            const ta = this.$refs.textarea;
            if (!ta) return;
            const pos = ta.selectionStart ?? ta.value.length;
            const before = ta.value.slice(0, pos);
            const match = before.match(/(?:^|[\s(\[{"'])@([^\n@]{0,30})$/);

            if (match) {
                const query = match[1];
                const atPos = before.lastIndexOf('@');
                const hasMatches = this.users.some((u) => u.name && u.name.toLowerCase().includes(query.trim().toLowerCase()));

                if (query.includes(' ') && !hasMatches) {
                    if (this.mentionMode === 'typing') {
                        this.mentionOpen = false;
                    }
                    return;
                }

                this.mentionMode = 'typing';
                this.mentionQuery = query;
                this.mentionStartIndex = atPos;
                this.mentionActiveIndex = 0;
                this.mentionOpen = true;
                this.showEmojiPicker = false;
            } else if (this.mentionMode === 'typing') {
                this.mentionOpen = false;
                this.mentionQuery = '';
                this.mentionStartIndex = null;
            }
        },

        toggleMentionButton() {
            if (this.mentionOpen && this.mentionMode === 'button') {
                this.closeMention();
                return;
            }
            this.mentionMode = 'button';
            this.mentionSearch = '';
            this.mentionActiveIndex = 0;
            this.mentionOpen = true;
            this.showEmojiPicker = false;
            this.$nextTick(() => this.$refs.mentionSearchInput?.focus());
        },

        closeMention() {
            this.mentionOpen = false;
            this.mentionQuery = '';
            this.mentionSearch = '';
            this.mentionStartIndex = null;
            this.mentionActiveIndex = 0;
        },

        onTextareaKeydown(e) {
            if (this.mentionOpen && this.mentionMode === 'typing') {
                const list = this.filteredUsers;
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex + 1) % list.length;
                    this.scrollActiveMentionIntoView();
                    return;
                }
                if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex - 1 + list.length) % list.length;
                    this.scrollActiveMentionIntoView();
                    return;
                }
                if ((e.key === 'Enter' || e.key === 'Tab') && list.length > 0) {
                    e.preventDefault();
                    const chosen = list[this.mentionActiveIndex] || list[0];
                    if (chosen) this.insertMention(chosen.name);
                    return;
                }
                if (e.key === 'Escape') {
                    e.preventDefault();
                    this.closeMention();
                    return;
                }
            }

            if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
                e.preventDefault();
                if (this.commentDraft.trim() || this.$wire.commentAttachmentFile) {
                    this.$wire.addComment();
                }
            }
        },

        onButtonSearchKeydown(e) {
            const list = this.filteredUsers;
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex + 1) % list.length;
                this.scrollActiveMentionIntoView();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (list.length > 0) this.mentionActiveIndex = (this.mentionActiveIndex - 1 + list.length) % list.length;
                this.scrollActiveMentionIntoView();
            } else if (e.key === 'Enter' && list.length > 0) {
                e.preventDefault();
                const chosen = list[this.mentionActiveIndex] || list[0];
                if (chosen) this.insertMention(chosen.name);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                this.closeMention();
                this.$refs.textarea?.focus();
            }
        },

        scrollActiveMentionIntoView() {
            this.$nextTick(() => {
                const container = this.$refs.mentionList;
                if (!container) return;
                const activeEl = container.querySelector('[data-mention-active="true"]');
                if (activeEl) activeEl.scrollIntoView({ block: 'nearest' });
            });
        },

        insertMention(name) {
            const ta = this.$refs.textarea;
            if (!ta) return;
            const text = ta.value;
            const start = ta.selectionStart ?? text.length;
            const end = ta.selectionEnd ?? text.length;

            let updated = '';
            let newCursorPos = 0;

            if (this.mentionOpen && this.mentionMode === 'typing' && this.mentionStartIndex !== null) {
                const insertion = '@' + name + ' ';
                updated = text.slice(0, this.mentionStartIndex) + insertion + text.slice(end);
                newCursorPos = this.mentionStartIndex + insertion.length;
            } else {
                const needsSpace = start > 0 && !/[\s(\[{"']/.test(text[start - 1]);
                const insertion = (needsSpace ? ' @' : '@') + name + ' ';
                updated = text.slice(0, start) + insertion + text.slice(end);
                newCursorPos = start + insertion.length;
            }

            ta.value = updated;
            this.commentDraft = updated;
            this.closeMention();
            ta.focus();
            ta.setSelectionRange(newCursorPos, newCursorPos);
            ta.dispatchEvent(new Event('input', { bubbles: true }));
        },

        highlightMatch(name) {
            const safe = String(name || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            const q = (this.mentionMode === 'button' ? this.mentionSearch : this.mentionQuery).trim();
            if (!q) return safe;
            const escapedQ = q
                .replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
            return safe.replace(new RegExp('(' + escapedQ + ')', 'ig'), '<mark class="bg-indigo-100 dark:bg-indigo-500/30 text-indigo-700 dark:text-indigo-200 rounded px-0.5 font-bold">$1</mark>');
        }
    };
};

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => { });
    });
}
