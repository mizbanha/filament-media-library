/*
 * The library modal / page: everything that is not uploading or editing.
 * Built from three parts merged by their property descriptors (a plain
 * spread would freeze the getters): this, cfMediaUploader and cfMediaEditor.
 */
(() => {
    const merge = (...parts) => {
        const out = {};
        parts.forEach((part) => Object.defineProperties(out, Object.getOwnPropertyDescriptors(part)));
        return out;
    };

    const core = (wire, cfg) => ({
        toasts: [],
        confirming: null,
        renaming: null,
        renameValue: '',
        creatingFolder: false,
        folderName: '',
        dropFolder: undefined,
        settingsOpen: false,
        filtersOpen: false,
        options: { ...cfg.upload.defaults },
        detailWanted: null,
        detailPreview: null,
        detailBusy: false,
        dragDepth: 0,
        tagInput: '',
        bulkTagInput: '',
        access: { open: false, id: null, name: '', visibility: 'inherit', password: '', hasPassword: false, members: [] },
        password: '',
        urlImport: { open: false, url: '', busy: false },
        preview: { open: false, kind: null, url: null, name: '', poster: null },
        detailTab: 'info',

        init() {
            this.options = this.loadOptions();
            this.$watch('options', () => {
                if (this._resetting) { this._resetting = false; return; }
                this.saveOptions();
            });
            this.initEditor();

            try {
                const view = localStorage.getItem('cf-media-view');
                if (view && view !== wire.view) wire.setView(view);
            } catch (e) {}
        },

        destroy() {
            window.removeEventListener('resize', this._onResize);
        },

        setView(view) {
            try { localStorage.setItem('cf-media-view', view); } catch (e) {}
            wire.setView(view);
        },

        // ---- upload settings (per browser and source, within what config allows) --
        optionsKey() {
            return 'cf-media-upload-options' + (cfg.source && cfg.source !== 'default' ? ':' + cfg.source : '');
        },

        // The server-side settings of the source now shown (after a switch).
        applyConfig(next) {
            if (next.source === cfg.source) return;

            Object.assign(cfg, next);
            this._resetting = true;
            this.options = this.loadOptions();
        },

        loadOptions() {
            const defaults = { ...cfg.upload.defaults };

            try {
                const saved = JSON.parse(localStorage.getItem(this.optionsKey()) || 'null');

                if (saved && cfg.upload.canOverride) {
                    for (const key of ['optimize', 'format', 'quality']) {
                        if (key in saved) defaults[key] = saved[key];
                    }
                    if (!['original', 'keep', ...cfg.upload.formats].includes(defaults.format)) {
                        defaults.format = cfg.upload.defaults.format;
                    }
                }
                if (saved && cfg.upload.canWatermark && 'watermark' in saved) {
                    defaults.watermark = !!saved.watermark;
                }
            } catch (e) {}

            return defaults;
        },

        saveOptions() {
            // Nothing to remember where the person may not choose.
            if (!cfg.upload.canOverride) return;
            try { localStorage.setItem(this.optionsKey(), JSON.stringify(this.options)); } catch (e) {}
        },

        resetOptions() {
            this._resetting = true;
            this.options = { ...cfg.upload.defaults };
            try { localStorage.removeItem(this.optionsKey()); } catch (e) {}
        },

        setRaw(raw) {
            this.options.format = raw ? 'original' : (cfg.upload.defaults.format === 'original' ? 'keep' : cfg.upload.defaults.format);
        },

        get settingsSummary() {
            const o = this.options;
            if (!o) return '';
            if (o.format === 'original') return cfg.t.original;

            const parts = [o.format === 'keep' ? cfg.t.keep : o.format.toUpperCase()];
            if (o.format !== 'png') parts.push(`${o.quality}%`);
            if (o.watermark) parts.push('©');

            return parts.join(' · ');
        },

        // ---- opening -----------------------------------------------------
        async handleOpen(detail) {
            await wire.openPicker(detail.target, !!detail.multiple, detail.selected || [], detail.constraints || {});
            this.$nextTick(() => this.$refs.search?.focus());

            if (detail.files && detail.files.length) this.enqueue(detail.files);
        },

        // ---- dragging: files from the desktop, or items onto folders -------
        isFileDrag(event) {
            return Array.from(event.dataTransfer?.types || []).includes('Files');
        },

        onDragEnter(event) {
            if (this.isFileDrag(event)) this.dragDepth++;
        },

        onDragLeave(event) {
            if (this.isFileDrag(event)) this.dragDepth = Math.max(0, this.dragDepth - 1);
        },

        onDrop(event) {
            this.dragDepth = 0;
            if (event.dataTransfer?.files?.length) this.enqueue(event.dataTransfer.files);
        },

        startItemDrag(event, id, selected) {
            // Dragging a selected card drags the whole selection.
            const ids = selected.includes(id) ? selected : [id];
            event.dataTransfer.setData('application/x-cf-media', JSON.stringify(ids));
            event.dataTransfer.effectAllowed = 'move';
        },

        startFolderDrag(event, id) {
            event.dataTransfer.setData('application/x-cf-folder', String(id));
            event.dataTransfer.effectAllowed = 'move';
        },

        dropOnFolder(event, folderId) {
            this.dropFolder = undefined;

            if (event.dataTransfer?.files?.length) {
                // Desktop files dropped on a folder: upload there.
                wire.openFolder(folderId).then(() => this.enqueue(event.dataTransfer.files));
                return;
            }

            const media = event.dataTransfer.getData('application/x-cf-media');
            if (media) {
                wire.moveTo(folderId, JSON.parse(media));
                return;
            }

            const folder = event.dataTransfer.getData('application/x-cf-folder');
            if (folder && Number(folder) !== folderId) wire.moveFolder(Number(folder), folderId);
        },

        // ---- folders -------------------------------------------------------
        startRename(id, name) {
            this.renaming = id;
            this.renameValue = name;
            this.$nextTick(() => this.$refs[`rename${id}`]?.select());
        },

        async submitRename() {
            if (this.renaming && this.renameValue.trim()) await wire.renameFolder(this.renaming, this.renameValue);
            this.renaming = null;
        },

        async submitFolder() {
            if (this.folderName.trim()) await wire.createFolder(this.folderName);
            this.creatingFolder = false;
            this.folderName = '';
        },

        async openAccess(id, name) {
            const data = await wire.folderAccess(id);
            this.access = {
                open: true, id, name, visibility: data.visibility, password: '', hasPassword: data.has_password,
                members: data.members.map((m) => ({ user_id: m.user_id ?? '', role: m.role ?? '', permission: m.permission })),
            };
        },

        async saveAccess() {
            const a = this.access;
            await wire.saveFolderAccess(a.id, a.visibility, a.password || null, a.members);
            this.access.open = false;
        },

        async submitPassword() {
            await wire.unlockFolder(this.password);
            this.password = '';
        },

        // ---- details: latest click wins -------------------------------------
        // Livewire sends one request at a time per component, so rapid clicks
        // would otherwise load every file in turn. A click only records which
        // file is wanted; when a request returns for one no longer wanted, its
        // result is never shown — the newest wanted file is requested instead.
        async openDetails(id, preview) {
            this.detailWanted = id;
            this.detailPreview = preview;
            this.detailTab = 'info';

            if (this.detailBusy) return;
            this.detailBusy = true;

            let shown = null;

            try {
                while (this.detailWanted !== null && this.detailWanted !== shown) {
                    shown = this.detailWanted;
                    await wire.showDetails(shown);
                }

                if (this.detailWanted === null && shown !== null) await wire.closeDetails();
            } finally {
                this.detailWanted = null;
                this.detailBusy = false;
            }
        },

        cancelDetails() {
            this.detailWanted = null;
        },

        // ---- tags in the details panel ----------------------------------------
        addTag() {
            const tag = this.tagInput.trim();
            if (!tag) return;
            const tags = wire.edit.tags || [];
            if (!tags.includes(tag)) wire.edit.tags = [...tags, tag];
            this.tagInput = '';
        },

        removeTag(tag) {
            wire.edit.tags = (wire.edit.tags || []).filter((t) => t !== tag);
        },

        // ---- focal point ------------------------------------------------------
        setFocal(event, id) {
            const rect = event.currentTarget.getBoundingClientRect();
            wire.setFocalPoint(id, (event.clientX - rect.left) / rect.width, (event.clientY - rect.top) / rect.height);
        },

        // ---- replacing a file ---------------------------------------------------
        async replaceWith(id, files) {
            const file = files?.[0];
            if (!file) return;
            this.toast({ type: 'success', message: cfg.t.replacing });

            try {
                const uploadId = await this.sendBlob(file, file.name);
                const result = await wire.replaceFile(id, uploadId);
                if (result && !result.ok) this.toast({ type: 'error', message: result.error });
            } catch (e) {
                this.toast({ type: 'error', message: (e && e.message) || cfg.t.failed });
            }
        },

        // ---- upload from a link ----------------------------------------------------
        async submitUrl() {
            const u = this.urlImport;
            if (!u.url.trim() || u.busy) return;
            u.busy = true;

            try {
                const result = await wire.importUrl(u.url, { ...this.options });
                if (result.ok) {
                    this.toast({ type: 'success', message: cfg.t.imported });
                    u.open = false;
                    u.url = '';
                } else {
                    this.toast({ type: 'error', message: result.error });
                }
            } finally {
                u.busy = false;
            }
        },

        // ---- preview overlay ------------------------------------------------------
        openPreview(kind, url, name, poster = null) {
            this.preview = { open: true, kind, url, name, poster };
        },

        // ---- custom actions ---------------------------------------------------------
        async runAction(action, ids) {
            if (action.confirm && !window.confirm(`${action.label}?`)) return;
            await wire.runAction(action.name, ids);
        },

        // ---- small things ---------------------------------------------------
        toast(detail) {
            const toast = { id: `${Date.now()}${Math.random()}`, ...detail };
            this.toasts.push(toast);
            setTimeout(() => (this.toasts = this.toasts.filter((t) => t.id !== toast.id)), detail.type === 'error' ? 7000 : 3500);
        },

        copy(text) {
            navigator.clipboard?.writeText(text);
            this.toast({ type: 'success', message: cfg.t.copied });
        },

        // Screenshots straight from the clipboard.
        onPaste(event) {
            if (!wire.open || this.editor.open || ['INPUT', 'TEXTAREA'].includes(event.target?.tagName)) return;

            const files = Array.from(event.clipboardData?.files || []);
            if (files.length) {
                event.preventDefault();
                this.enqueue(files);
            }
        },

        onKeydown(event) {
            if (!wire.open) return;

            if (this.editor.open) {
                if (event.key === 'Escape' && !event.defaultPrevented) this.closeEditor();
                else this.editorKeydown(event);
                return;
            }

            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName);

            if (event.key === 'Escape') {
                if (event.defaultPrevented) return;
                if (this.preview.open) { this.preview.open = false; return; }
                if (this.access.open) { this.access.open = false; return; }
                if (this.urlImport.open) { this.urlImport.open = false; return; }
                if (this.settingsOpen) { this.settingsOpen = false; return; }
                if (this.filtersOpen) { this.filtersOpen = false; return; }
                if (this.detailWanted !== null) { this.cancelDetails(); return; }
                if (this.confirming) { this.confirming = null; return; }
                if (this.renaming || this.creatingFolder) return;
                wire.escape();
                return;
            }

            if (typing) return;

            if (event.key === '/') {
                event.preventDefault();
                this.$refs.search?.focus();
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'a' && wire.manage) {
                event.preventDefault();
                wire.selectAll();
            }
        },
    });

    window.cfMediaManager = (wire, cfg) => merge(core(wire, cfg), window.cfMediaUploader(wire, cfg), window.cfMediaEditor(wire, cfg));

    /*
     * The folder tree: collapsible, and a proper ARIA tree for the keyboard —
     * ↑ ↓ move, → opens / goes in, ← closes / goes up, Enter opens the folder.
     */
    window.cfMediaTree = (nodes) => ({
        nodes,
        collapsed: (() => {
            try { return JSON.parse(localStorage.getItem('cf-media-tree') || '{}'); } catch (e) { return {}; }
        })(),

        isVisible(node) {
            let parent = node.parent;
            let guard = 0;
            while (parent !== null && guard++ < 50) {
                if (this.collapsed[parent]) return false;
                parent = this.nodes.find((n) => n.id === parent)?.parent ?? null;
            }
            return true;
        },

        toggle(id) {
            this.collapsed[id] = !this.collapsed[id];
            try { localStorage.setItem('cf-media-tree', JSON.stringify(this.collapsed)); } catch (e) {}
        },

        keydown(event) {
            const buttons = Array.from(this.$el.querySelectorAll('[data-tree-item]')).filter((b) => b.offsetParent !== null);
            const index = buttons.indexOf(document.activeElement);
            if (index === -1) return;

            const id = Number(buttons[index].dataset.id) || null;
            const node = this.nodes.find((n) => n.id === id);

            if (event.key === 'ArrowDown') { event.preventDefault(); buttons[Math.min(index + 1, buttons.length - 1)].focus(); }
            if (event.key === 'ArrowUp') { event.preventDefault(); buttons[Math.max(index - 1, 0)].focus(); }
            if (event.key === (document.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight') && node?.children) {
                event.preventDefault();
                if (this.collapsed[id]) this.toggle(id); else buttons[index + 1]?.focus();
            }
            if (event.key === (document.dir === 'rtl' ? 'ArrowRight' : 'ArrowLeft') && node) {
                event.preventDefault();
                if (node.children && !this.collapsed[id]) this.toggle(id);
                else buttons.find((b) => Number(b.dataset.id) === node.parent || (node.parent === null && b.dataset.id === ''))?.focus();
            }
        },
    });
})();
