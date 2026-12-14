/*
 * The picker field. It talks to the library only through window events:
 *   field ──cf-media-open──▶ library   (target, multiple, selected, constraints, files)
 *   field ◀──cf-media-picked── library (target, ids, items)
 */
window.cfMediaPickerField = (cfg) => ({
    state: cfg.state,
    items: cfg.items,
    over: false,
    dragFrom: null,

    // Plain ids, or "source:id" for a file of another library source.
    ids() {
        if (cfg.multiple) return Array.isArray(this.state) ? [...this.state] : [];

        return this.state ? [this.state] : [];
    },

    get full() {
        return cfg.multiple && cfg.constraints.max && this.items.length >= cfg.constraints.max;
    },

    open(files = null) {
        if (cfg.disabled) return;

        window.dispatchEvent(new CustomEvent('cf-media-open', {
            detail: { target: cfg.target, multiple: cfg.multiple, selected: this.ids(), constraints: cfg.constraints, files },
        }));
    },

    picked(detail) {
        if (detail.target !== cfg.target) return;

        this.items = detail.items;
        this.state = cfg.multiple ? detail.ids : (detail.ids[0] ?? null);
    },

    remove(id) {
        this.items = this.items.filter((item) => item.id !== id);
        this.state = cfg.multiple ? this.items.map((item) => item.id) : null;
    },

    drop(event) {
        this.over = false;
        if (event.dataTransfer?.files?.length) this.open(event.dataTransfer.files);
    },

    // Reordering a multiple selection by dragging thumbnails.
    startSort(index) {
        this.dragFrom = index;
    },

    sortDrop(index) {
        if (this.dragFrom === null || this.dragFrom === index) return;

        const moved = this.items.splice(this.dragFrom, 1)[0];
        this.items.splice(index, 0, moved);
        this.dragFrom = null;
        this.state = this.items.map((item) => item.id);
    },
});
