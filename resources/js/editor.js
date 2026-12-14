/*
 * The image editor. Everything is rendered in the browser by one pipeline,
 * used both for the preview and for the saved file, so what is seen is what
 * is saved — text in any script included:
 *
 *   oriented (90° turns, flips, straighten)
 *     → adjustments (pixel maths, same code at every size)
 *     → annotations (text, shapes, arrows, pen)
 *     → crop → watermark → resize
 *
 * The result is sent as a chunked upload and the server swaps it in, keeping
 * the old file as a version (MediaManager::saveEditedImage).
 */
(() => {
    const ADJUST = {
        exposure: 0, brightness: 0, contrast: 0, gamma: 1, saturation: 0, hue: 0, warmth: 0, tint: 0,
        sharpen: 0, blur: 0, vignette: 0, sepia: 0, grayscale: false, invert: false,
    };

    const PRESETS = {
        none: {},
        vivid: { saturation: 40, contrast: 15 },
        warm: { warmth: 35, saturation: 10 },
        cool: { warmth: -35, saturation: 5 },
        vintage: { sepia: 35, contrast: -10, saturation: -20, vignette: 40, warmth: 15 },
        fade: { contrast: -25, brightness: 10, saturation: -30 },
        dramatic: { contrast: 40, saturation: -10, vignette: 55 },
        mono: { grayscale: true },
        noir: { grayscale: true, contrast: 45, vignette: 30 },
        sepia: { sepia: 85 },
    };

    const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));

    // ---- pixel maths -------------------------------------------------------------
    function adjustPixels(ctx, w, h, a) {
        const neutral = Object.keys(ADJUST).every((k) => a[k] === ADJUST[k]);
        if (neutral) return;

        const img = ctx.getImageData(0, 0, w, h);
        const d = img.data;
        const exposure = Math.pow(2, a.exposure / 50);
        const bright = a.brightness * 2.55;
        const contrast = Math.pow((100 + a.contrast) / 100, 2);
        const sat = 1 + a.saturation / 100;
        const gammaLut = new Uint8ClampedArray(256);
        for (let i = 0; i < 256; i++) gammaLut[i] = 255 * Math.pow(i / 255, 1 / a.gamma);
        const warm = a.warmth * 0.6;
        const tint = a.tint * 0.6;
        const sepia = a.sepia / 100;

        // Hue rotation (the matrix CSS hue-rotate uses).
        const rad = (a.hue * Math.PI) / 180;
        const cos = Math.cos(rad);
        const sin = Math.sin(rad);
        const hm = [
            0.213 + cos * 0.787 - sin * 0.213, 0.715 - cos * 0.715 - sin * 0.715, 0.072 - cos * 0.072 + sin * 0.928,
            0.213 - cos * 0.213 + sin * 0.143, 0.715 + cos * 0.285 + sin * 0.140, 0.072 - cos * 0.072 - sin * 0.283,
            0.213 - cos * 0.213 - sin * 0.787, 0.715 - cos * 0.715 + sin * 0.715, 0.072 + cos * 0.928 + sin * 0.072,
        ];
        const cx = w / 2;
        const cy = h / 2;
        const maxD = Math.sqrt(cx * cx + cy * cy);
        const vig = a.vignette / 100;

        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                const i = (y * w + x) * 4;
                let r = d[i] * exposure + bright;
                let g = d[i + 1] * exposure + bright;
                let b = d[i + 2] * exposure + bright;

                r = (r - 128) * contrast + 128;
                g = (g - 128) * contrast + 128;
                b = (b - 128) * contrast + 128;

                if (a.saturation !== 0) {
                    const gray = 0.299 * r + 0.587 * g + 0.114 * b;
                    r = gray + (r - gray) * sat;
                    g = gray + (g - gray) * sat;
                    b = gray + (b - gray) * sat;
                }

                if (a.hue !== 0) {
                    const [rr, gg, bb] = [r, g, b];
                    r = rr * hm[0] + gg * hm[1] + bb * hm[2];
                    g = rr * hm[3] + gg * hm[4] + bb * hm[5];
                    b = rr * hm[6] + gg * hm[7] + bb * hm[8];
                }

                r += warm; b -= warm; g += tint;

                if (a.grayscale) {
                    r = g = b = 0.299 * r + 0.587 * g + 0.114 * b;
                }

                if (sepia > 0) {
                    const [rr, gg, bb] = [r, g, b];
                    r = rr * (1 - 0.607 * sepia) + gg * 0.769 * sepia + bb * 0.189 * sepia;
                    g = rr * 0.349 * sepia + gg * (1 - 0.314 * sepia) + bb * 0.168 * sepia;
                    b = rr * 0.272 * sepia + gg * 0.534 * sepia + bb * (1 - 0.869 * sepia);
                }

                if (a.invert) { r = 255 - r; g = 255 - g; b = 255 - b; }

                if (vig > 0) {
                    const dist = Math.sqrt((x - cx) ** 2 + (y - cy) ** 2) / maxD;
                    const f = 1 - vig * Math.max(0, (dist - 0.35) / 0.65) ** 1.6;
                    r *= f; g *= f; b *= f;
                }

                d[i] = gammaLut[clamp(r, 0, 255) | 0];
                d[i + 1] = gammaLut[clamp(g, 0, 255) | 0];
                d[i + 2] = gammaLut[clamp(b, 0, 255) | 0];
            }
        }

        if (a.blur > 0) boxBlur(d, w, h, Math.max(1, Math.round(a.blur * Math.max(w, h) / 1500)));
        if (a.sharpen > 0) sharpen(d, w, h, a.sharpen / 100);

        ctx.putImageData(img, 0, 0);
    }

    function boxBlur(d, w, h, radius) {
        const tmp = new Uint8ClampedArray(d.length);
        for (let pass = 0; pass < 2; pass++) {
            const [src, dst] = pass === 0 ? [d, tmp] : [tmp, d];
            const horizontal = pass === 0;
            const lenA = horizontal ? h : w;
            const lenB = horizontal ? w : h;
            for (let a = 0; a < lenA; a++) {
                for (let c = 0; c < 3; c++) {
                    let sum = 0;
                    const idx = (b) => (horizontal ? (a * w + b) : (b * w + a)) * 4 + c;
                    for (let b = -radius; b <= radius; b++) sum += src[idx(clamp(b, 0, lenB - 1))];
                    for (let b = 0; b < lenB; b++) {
                        dst[idx(b)] = sum / (radius * 2 + 1);
                        sum += src[idx(clamp(b + radius + 1, 0, lenB - 1))] - src[idx(clamp(b - radius, 0, lenB - 1))];
                    }
                }
                if (horizontal) for (let b = 0; b < lenB; b++) dst[(a * w + b) * 4 + 3] = src[(a * w + b) * 4 + 3];
            }
        }
    }

    function sharpen(d, w, h, amount) {
        const src = new Uint8ClampedArray(d);
        for (let y = 1; y < h - 1; y++) {
            for (let x = 1; x < w - 1; x++) {
                for (let c = 0; c < 3; c++) {
                    const i = (y * w + x) * 4 + c;
                    const edge = 4 * src[i] - src[i - 4] - src[i + 4] - src[i - w * 4] - src[i + w * 4];
                    d[i] = src[i] + edge * amount;
                }
            }
        }
    }

    // ---- drawing -----------------------------------------------------------------
    function drawArrowHead(ctx, x1, y1, x2, y2, size) {
        const angle = Math.atan2(y2 - y1, x2 - x1);
        ctx.beginPath();
        ctx.moveTo(x2, y2);
        ctx.lineTo(x2 - size * Math.cos(angle - Math.PI / 7), y2 - size * Math.sin(angle - Math.PI / 7));
        ctx.lineTo(x2 - size * Math.cos(angle + Math.PI / 7), y2 - size * Math.sin(angle + Math.PI / 7));
        ctx.closePath();
        ctx.fill();
    }

    // Annotations are stored in fractions of the oriented image; `s` is the
    // drawing scale relative to a 1000px-wide image, so sizes look the same
    // in the preview and in the full-size file.
    function drawAnnotations(ctx, w, h, list, selected) {
        const s = w / 1000;

        list.forEach((n, index) => {
            ctx.save();
            ctx.strokeStyle = n.color;
            ctx.fillStyle = n.color;
            ctx.lineWidth = Math.max(1, n.width * s);
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            const [x1, y1, x2, y2] = [n.x1 * w, n.y1 * h, n.x2 * w, n.y2 * h];

            if (n.type === 'rect') {
                n.fill ? ctx.fillRect(Math.min(x1, x2), Math.min(y1, y2), Math.abs(x2 - x1), Math.abs(y2 - y1))
                    : ctx.strokeRect(Math.min(x1, x2), Math.min(y1, y2), Math.abs(x2 - x1), Math.abs(y2 - y1));
            } else if (n.type === 'ellipse') {
                ctx.beginPath();
                ctx.ellipse((x1 + x2) / 2, (y1 + y2) / 2, Math.abs(x2 - x1) / 2, Math.abs(y2 - y1) / 2, 0, 0, Math.PI * 2);
                n.fill ? ctx.fill() : ctx.stroke();
            } else if (n.type === 'line' || n.type === 'arrow') {
                ctx.beginPath();
                ctx.moveTo(x1, y1);
                ctx.lineTo(x2, y2);
                ctx.stroke();
                if (n.type === 'arrow') drawArrowHead(ctx, x1, y1, x2, y2, Math.max(8, n.width * s * 4));
            } else if (n.type === 'pen' && n.points?.length) {
                ctx.beginPath();
                n.points.forEach(([px, py], i) => (i ? ctx.lineTo(px * w, py * h) : ctx.moveTo(px * w, py * h)));
                ctx.stroke();
            } else if (n.type === 'text') {
                const size = n.size * s;
                ctx.font = `${n.bold ? 'bold ' : ''}${size}px ${n.font}`;
                ctx.textBaseline = 'top';
                ctx.direction = /[֐-ࣿ]/.test(n.text) ? 'rtl' : 'ltr';
                ctx.textAlign = ctx.direction === 'rtl' ? 'right' : 'left';
                if (n.background) {
                    const m = ctx.measureText(n.text);
                    ctx.fillStyle = n.background;
                    const left = ctx.direction === 'rtl' ? x1 - m.width : x1;
                    ctx.fillRect(left - size * 0.25, y1 - size * 0.15, m.width + size * 0.5, size * 1.35);
                    ctx.fillStyle = n.color;
                }
                ctx.fillText(n.text, x1, y1);
            }

            if (index === selected) {
                const box = bounds(ctx, n, w, h);
                ctx.setLineDash([6, 4]);
                ctx.lineWidth = 1.5;
                ctx.strokeStyle = '#3b82f6';
                ctx.strokeRect(box.x - 4, box.y - 4, box.w + 8, box.h + 8);
            }

            ctx.restore();
        });
    }

    function bounds(ctx, n, w, h) {
        if (n.type === 'pen') {
            const xs = n.points.map((p) => p[0] * w);
            const ys = n.points.map((p) => p[1] * h);
            return { x: Math.min(...xs), y: Math.min(...ys), w: Math.max(...xs) - Math.min(...xs), h: Math.max(...ys) - Math.min(...ys) };
        }
        if (n.type === 'text') {
            const size = n.size * (w / 1000);
            ctx.save();
            ctx.font = `${n.bold ? 'bold ' : ''}${size}px ${n.font}`;
            const width = ctx.measureText(n.text).width;
            ctx.restore();
            const rtl = /[֐-ࣿ]/.test(n.text);
            return { x: rtl ? n.x1 * w - width : n.x1 * w, y: n.y1 * h, w: width, h: size * 1.2 };
        }
        return { x: Math.min(n.x1, n.x2) * w, y: Math.min(n.y1, n.y2) * h, w: Math.abs(n.x2 - n.x1) * w, h: Math.abs(n.y2 - n.y1) * h };
    }

    function drawWatermark(ctx, x, y, w, h, wm, logo) {
        if (!wm.enabled) return;
        ctx.save();
        ctx.globalAlpha = wm.opacity / 100;
        const margin = (wm.margin / 100) * w;
        let mw;
        let mh;

        if (wm.type === 'image' && logo) {
            mw = (wm.size / 100) * w;
            mh = mw * (logo.naturalHeight / logo.naturalWidth);
        } else {
            const size = (wm.size / 100) * w * 0.25;
            ctx.font = `bold ${size}px ${wm.font}`;
            ctx.textBaseline = 'top';
            mw = ctx.measureText(wm.text).width;
            mh = size * 1.2;
            ctx.fillStyle = wm.color;
            ctx.shadowColor = 'rgba(0,0,0,.35)';
            ctx.shadowBlur = size / 8;
        }

        const draw = (px, py) => (wm.type === 'image' && logo) ? ctx.drawImage(logo, px, py, mw, mh) : ctx.fillText(wm.text, px, py);

        if (wm.tile) {
            const gap = Math.max(mw, mh) * 0.8;
            ctx.translate(x + w / 2, y + h / 2);
            ctx.rotate(-Math.PI / 8);
            for (let ty = -h; ty < h; ty += mh + gap) for (let tx = -w; tx < w; tx += mw + gap) draw(tx, ty);
        } else {
            const [vy, hx] = wm.position.includes('-') ? wm.position.split('-') : (['top', 'bottom'].includes(wm.position) ? [wm.position, 'center'] : (wm.position === 'center' ? ['center', 'center'] : ['center', wm.position]));
            const px = hx === 'left' ? x + margin : (hx === 'right' ? x + w - mw - margin : x + (w - mw) / 2);
            const py = vy === 'top' ? y + margin : (vy === 'bottom' ? y + h - mh - margin : y + (h - mh) / 2);
            draw(px, py);
        }

        ctx.restore();
    }

    // Draw the image turned (90° steps), flipped and straightened onto a canvas
    // of the turned size; straightening zooms in just enough to hide corners.
    function orient(image, e, scale) {
        const [w, h] = e.rotate % 180 === 0 ? [image.naturalWidth, image.naturalHeight] : [image.naturalHeight, image.naturalWidth];
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        const ctx = canvas.getContext('2d');
        const rad = (e.straighten * Math.PI) / 180;
        const zoom = Math.abs(Math.cos(rad)) + Math.abs(Math.sin(rad)) * Math.max(canvas.width / canvas.height, canvas.height / canvas.width);

        ctx.translate(canvas.width / 2, canvas.height / 2);
        ctx.rotate(rad);
        if (e.straighten) ctx.scale(zoom, zoom);
        ctx.scale(e.flipX ? -1 : 1, e.flipY ? -1 : 1);
        ctx.rotate((e.rotate * Math.PI) / 180);
        ctx.drawImage(image, (-image.naturalWidth * scale) / 2, (-image.naturalHeight * scale) / 2, image.naturalWidth * scale, image.naturalHeight * scale);
        // Back to plain pixel coordinates for everything drawn after this.
        ctx.setTransform(1, 0, 0, 1, 0, 0);

        return canvas;
    }

    const blank = (cfg) => ({
                open: false, ready: false, dirty: false, saving: false, id: null, image: null,
                rotate: 0, straighten: 0, flipX: false, flipY: false,
                crop: { x: 0, y: 0, w: 1, h: 1 }, ratio: null,
                adjust: { ...ADJUST }, preset: 'none',
                annotations: [], selected: null, tool: 'select',
                color: '#ef4444', strokeWidth: 6, fontSize: 48, font: cfg.editor.fonts[0] || 'Tahoma', text: '', textBackground: false, fill: false, bold: true,
                watermark: { enabled: false, type: cfg.editor.watermarks.length ? 'image' : 'text', src: cfg.editor.watermarks[0]?.url || null, text: cfg.editor.watermarkText || '©', font: cfg.editor.fonts[0] || 'Tahoma', color: '#ffffff', position: 'bottom-right', opacity: 70, size: 18, margin: 3, tile: false },
                resize: { width: null, height: null, lock: true },
                format: 'keep', curation: null,
                history: [], future: [], fw: 0, fh: 0,
    });

    window.cfMediaEditor = (wire, cfg) => ({
        editor: blank(cfg),
        editorTab: 'crop',

        blankEditor() {
            return blank(cfg);
        },

        initEditor() {
            this._onResize = () => this.editor.open && this.draw();
            window.addEventListener('resize', this._onResize);
        },

        openEditor(id, url, width, height) {
            this.editor = { ...this.blankEditor(), open: true, id };
            this.editorTab = 'crop';
            this.watermarkImage = null;

            const image = new Image();
            image.crossOrigin = 'anonymous';
            image.onload = () => {
                this.editor.image = image;
                this.editor.ready = true;
                this.$nextTick(() => this.draw());
            };
            image.onerror = () => {
                this.toast({ type: 'error', message: cfg.t.failed });
                this.closeEditor();
            };
            image.src = url;
            this.loadWatermark();
        },

        closeEditor() {
            if (this.editor.saving) return;
            this.editor.open = false;
            this.editor.image = null;
        },

        // ---- history ----------------------------------------------------------------
        snapshot() {
            const e = this.editor;
            return JSON.stringify({ rotate: e.rotate, straighten: e.straighten, flipX: e.flipX, flipY: e.flipY, crop: e.crop, ratio: e.ratio, adjust: e.adjust, preset: e.preset, annotations: e.annotations, watermark: e.watermark, resize: e.resize });
        },

        remember() {
            const e = this.editor;
            e.history.push(this._last ?? this.snapshot());
            if (e.history.length > 60) e.history.shift();
            e.future = [];
            e.dirty = true;
        },

        // Call before a change: keeps the state as it was.
        before() {
            this._last = this.snapshot();
            this.remember();
            this._last = null;
        },

        restoreState(json) {
            Object.assign(this.editor, JSON.parse(json));
            this.editor.selected = null;
            this.draw();
        },

        undo() {
            const e = this.editor;
            if (!e.history.length) return;
            e.future.push(this.snapshot());
            this.restoreState(e.history.pop());
            e.dirty = e.history.length > 0;
        },

        redo() {
            const e = this.editor;
            if (!e.future.length) return;
            e.history.push(this.snapshot());
            this.restoreState(e.future.pop());
            e.dirty = true;
        },

        resetEditor() {
            this.before();
            Object.assign(this.editor, {
                rotate: 0, straighten: 0, flipX: false, flipY: false, crop: { x: 0, y: 0, w: 1, h: 1 }, ratio: null,
                adjust: { ...ADJUST }, preset: 'none', annotations: [], selected: null,
                watermark: { ...this.editor.watermark, enabled: false }, resize: { width: null, height: null, lock: true },
            });
            this.draw();
        },

        // ---- geometry -------------------------------------------------------------
        rotatedSize() {
            if (!this.editor.image) return [1, 1];
            const { naturalWidth: w, naturalHeight: h } = this.editor.image;
            return this.editor.rotate % 180 === 0 ? [w, h] : [h, w];
        },

        rotate(degrees) {
            this.before();
            this.editor.rotate = (this.editor.rotate + degrees + 360) % 360;
            this.editor.crop = { x: 0, y: 0, w: 1, h: 1 };
            this.setRatio(this.editor.ratio, false);
            this.draw();
        },

        flip(axis) {
            this.before();
            axis === 'x' ? (this.editor.flipX = !this.editor.flipX) : (this.editor.flipY = !this.editor.flipY);
            this.draw();
        },

        ratioFraction() {
            if (!this.editor.ratio) return null;
            const [a, b] = String(this.editor.ratio).split(':').map(Number);
            const [w, h] = this.rotatedSize();
            return (a / b) * (h / w);
        },

        setRatio(ratio, record = true) {
            if (record) this.before();
            this.editor.ratio = ratio;
            const r = this.ratioFraction();
            if (r === null) return;
            let w = 1;
            let h = 1 / r;
            if (h > 1) { h = 1; w = r; }
            this.editor.crop = { x: (1 - w) / 2, y: (1 - h) / 2, w, h };
        },

        startCrop(event, mode) {
            const e = this.editor;
            this.before();
            const start = { px: event.clientX, py: event.clientY, ...e.crop };
            const min = 24 / Math.max(e.fw, 1);
            const r = this.ratioFraction();

            const move = (ev) => {
                const dx = (ev.clientX - start.px) / e.fw;
                const dy = (ev.clientY - start.py) / e.fh;

                if (mode === 'move') {
                    e.crop = { ...e.crop, x: clamp(start.x + dx, 0, 1 - start.w), y: clamp(start.y + dy, 0, 1 - start.h) };
                    return;
                }

                let left = start.x;
                let right = start.x + start.w;
                let top = start.y;
                let bottom = start.y + start.h;

                if (r !== null && mode.length === 2) {
                    const east = mode.includes('e');
                    const south = mode.includes('s');
                    const maxW = Math.min(east ? 1 - left : right, (south ? 1 - top : bottom) * r);
                    const w = clamp(start.w + (east ? dx : -dx), min, maxW);
                    const h = w / r;
                    if (east) right = left + w; else left = right - w;
                    if (south) bottom = top + h; else top = bottom - h;
                } else {
                    if (mode.includes('w')) left = clamp(start.x + dx, 0, right - min);
                    if (mode.includes('e')) right = clamp(right + dx, left + min, 1);
                    if (mode.includes('n')) top = clamp(start.y + dy, 0, bottom - min);
                    if (mode.includes('s')) bottom = clamp(bottom + dy, top + min, 1);
                }

                e.crop = { x: left, y: top, w: right - left, h: bottom - top };
            };

            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                this.draw();
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
        },

        get cropLabel() {
            if (!this.editor?.image) return '';
            const [w, h] = this.outputSize();
            return `${w} × ${h}`;
        },

        cropPixels() {
            const [w, h] = this.rotatedSize();
            return [Math.max(1, Math.round(this.editor.crop.w * w)), Math.max(1, Math.round(this.editor.crop.h * h))];
        },

        outputSize() {
            const [cw, ch] = this.cropPixels();
            const { width, height } = this.editor.resize;
            if (width && height) return [Number(width), Number(height)];
            if (width) return [Number(width), Math.round((ch * width) / cw)];
            if (height) return [Math.round((cw * height) / ch), Number(height)];
            return [cw, ch];
        },

        setResize(side, value) {
            this.before();
            const [cw, ch] = this.cropPixels();
            const v = value ? Math.max(1, Math.min(10000, parseInt(value, 10))) : null;
            if (side === 'width') {
                this.editor.resize.width = v;
                if (this.editor.resize.lock) this.editor.resize.height = v ? Math.round((ch * v) / cw) : null;
            } else {
                this.editor.resize.height = v;
                if (this.editor.resize.lock) this.editor.resize.width = v ? Math.round((cw * v) / ch) : null;
            }
        },

        // ---- adjustments / filters ------------------------------------------------
        setAdjust(key, value) {
            if (!this._adjusting) { this.before(); this._adjusting = true; }
            this.editor.adjust[key] = typeof ADJUST[key] === 'boolean' ? !!value : Number(value);
            this.editor.preset = 'custom';
            this.scheduleDraw();
        },

        endAdjust() {
            this._adjusting = false;
        },

        applyPreset(name) {
            this.before();
            this.editor.adjust = { ...ADJUST, ...PRESETS[name] };
            this.editor.preset = name;
            this.draw();
        },

        presetNames() {
            return Object.keys(PRESETS);
        },

        // A tiny preview of each preset on the current image.
        presetThumb(name) {
            if (!this.editor?.image) return '';
            this._thumbs ??= {};
            const key = `${this.editor.id}:${name}:${this.editor.rotate}:${this.editor.flipX}:${this.editor.flipY}`;
            if (this._thumbs[key]) return this._thumbs[key];
            const c = orient(this.editor.image, { ...this.editor, straighten: 0 }, 96 / Math.max(...this.rotatedSize()));
            adjustPixels(c.getContext('2d'), c.width, c.height, { ...ADJUST, ...PRESETS[name] });
            return (this._thumbs[key] = c.toDataURL('image/jpeg', 0.7));
        },

        // ---- annotations ------------------------------------------------------------
        pointerToImage(event) {
            const rect = this.$refs.canvas.getBoundingClientRect();
            return [clamp((event.clientX - rect.left) / rect.width, 0, 1), clamp((event.clientY - rect.top) / rect.height, 0, 1)];
        },

        startDraw(event) {
            const e = this.editor;
            const [x, y] = this.pointerToImage(event);

            if (e.tool === 'select') {
                const ctx = this.$refs.canvas.getContext('2d');
                const w = this.$refs.canvas.width;
                const h = this.$refs.canvas.height;
                const hit = [...e.annotations].reverse().findIndex((n) => {
                    const b = bounds(ctx, n, w, h);
                    return x * w >= b.x - 8 && x * w <= b.x + b.w + 8 && y * h >= b.y - 8 && y * h <= b.y + b.h + 8;
                });
                e.selected = hit === -1 ? null : e.annotations.length - 1 - hit;
                this.draw();

                if (e.selected === null) return;

                this.before();
                const n = e.annotations[e.selected];
                const origin = JSON.parse(JSON.stringify(n));
                const move = (ev) => {
                    const [mx, my] = this.pointerToImage(ev);
                    const dx = mx - x;
                    const dy = my - y;
                    n.x1 = origin.x1 + dx; n.y1 = origin.y1 + dy; n.x2 = origin.x2 + dx; n.y2 = origin.y2 + dy;
                    if (n.points) n.points = origin.points.map(([px, py]) => [px + dx, py + dy]);
                    this.scheduleDraw();
                };
                const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); };
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
                return;
            }

            if (e.tool === 'text') {
                if (!e.text.trim()) { this.toast({ type: 'error', message: cfg.t.typeText }); return; }
                this.before();
                e.annotations.push({ type: 'text', x1: x, y1: y, x2: x, y2: y, text: e.text, color: e.color, size: e.fontSize, font: e.font, bold: e.bold, background: e.textBackground ? 'rgba(0,0,0,.55)' : null, width: 1 });
                e.selected = e.annotations.length - 1;
                this.draw();
                return;
            }

            this.before();
            const n = { type: e.tool, x1: x, y1: y, x2: x, y2: y, color: e.color, width: e.strokeWidth, fill: e.fill, points: e.tool === 'pen' ? [[x, y]] : null };
            e.annotations.push(n);
            e.selected = null;

            const move = (ev) => {
                const [mx, my] = this.pointerToImage(ev);
                n.x2 = mx; n.y2 = my;
                if (n.points) n.points.push([mx, my]);
                this.scheduleDraw();
            };
            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                if (n.type !== 'pen' && Math.abs(n.x2 - n.x1) < 0.005 && Math.abs(n.y2 - n.y1) < 0.005) e.annotations.pop();
                this.draw();
            };
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
        },

        deleteSelected() {
            const e = this.editor;
            if (e.selected === null) return;
            this.before();
            e.annotations.splice(e.selected, 1);
            e.selected = null;
            this.draw();
        },

        updateSelected(key, value) {
            const e = this.editor;
            if (e.selected === null) return;
            this.before();
            e.annotations[e.selected][key] = value;
            this.draw();
        },

        // ---- watermark ----------------------------------------------------------------
        loadWatermark() {
            const wm = this.editor.watermark;
            if (wm.type !== 'image' || !wm.src) { this.watermarkImage = null; return; }
            const logo = new Image();
            logo.onload = () => { this.watermarkImage = logo; this.draw(); };
            logo.src = wm.src;
        },

        setWatermark(key, value) {
            this.before();
            this.editor.watermark[key] = value;
            if (key === 'src' || key === 'type') this.loadWatermark();
            this.scheduleDraw();
        },

        // ---- curations (named crops) -------------------------------------------------
        async startCuration(preset) {
            const e = this.editor;
            // Crops are cut from the original pixels: no turns or flips here.
            Object.assign(e, { rotate: 0, straighten: 0, flipX: false, flipY: false, curation: preset.name });
            this.setRatio(`${preset.width}:${preset.height}`, false);

            try {
                const saved = (await wire.curationsOf(e.id))[preset.name];
                if (saved) e.crop = saved;
            } catch (err) {}

            this.draw();
        },

        async saveCuration() {
            const e = this.editor;
            if (!e.curation) return;
            e.saving = true;
            try {
                await wire.saveCuration(e.id, e.curation, e.crop);
            } finally {
                e.saving = false;
            }
            e.curation = null;
            e.ratio = null;
            e.crop = { x: 0, y: 0, w: 1, h: 1 };
            this.draw();
        },

        // ---- rendering --------------------------------------------------------------------
        scheduleDraw() {
            if (this._raf) return;
            this._raf = requestAnimationFrame(() => { this._raf = null; this.draw(); });
        },

        // The stage: the oriented, adjusted, annotated image with the crop box
        // and the watermark drawn inside it.
        draw() {
            const e = this.editor;
            const canvas = this.$refs.canvas;
            const stage = this.$refs.stage;
            if (!e?.image || !canvas || !stage) return;

            const [w, h] = this.rotatedSize();
            const fit = Math.min((stage.clientWidth - 48) / w, (stage.clientHeight - 48) / h, 1);
            e.fw = Math.max(1, Math.round(w * fit));
            e.fh = Math.max(1, Math.round(h * fit));

            // Render at screen resolution (sharper on HiDPI), at most 1600px.
            const scale = Math.min(1, (1600 / Math.max(w, h)), (fit * (window.devicePixelRatio || 1)));
            const oriented = orient(e.image, e, scale);
            const ctx = oriented.getContext('2d');
            adjustPixels(ctx, oriented.width, oriented.height, e.adjust);
            drawAnnotations(ctx, oriented.width, oriented.height, e.annotations, e.selected);

            const c = e.crop;
            drawWatermark(ctx, c.x * oriented.width, c.y * oriented.height, c.w * oriented.width, c.h * oriented.height, e.watermark, this.watermarkImage);

            canvas.width = oriented.width;
            canvas.height = oriented.height;
            canvas.getContext('2d').drawImage(oriented, 0, 0);
        },

        // The same pipeline at full size, cropped and resized: the saved file.
        renderFinal() {
            const e = this.editor;
            const [w, h] = this.rotatedSize();
            const oriented = orient(e.image, e, 1);
            const ctx = oriented.getContext('2d');
            adjustPixels(ctx, w, h, e.adjust);
            drawAnnotations(ctx, w, h, e.annotations, null);

            const [cx, cy, cw, ch] = [Math.round(e.crop.x * w), Math.round(e.crop.y * h), ...this.cropPixels()];
            const cropped = document.createElement('canvas');
            cropped.width = cw;
            cropped.height = ch;
            const cctx = cropped.getContext('2d');
            cctx.drawImage(oriented, cx, cy, cw, ch, 0, 0, cw, ch);
            drawWatermark(cctx, 0, 0, cw, ch, e.watermark, this.watermarkImage);

            const [ow, oh] = this.outputSize();
            if (ow === cw && oh === ch) return cropped;

            const out = document.createElement('canvas');
            out.width = ow;
            out.height = oh;
            const octx = out.getContext('2d');
            octx.imageSmoothingQuality = 'high';
            octx.drawImage(cropped, 0, 0, ow, oh);

            return out;
        },

        async saveEdit(asCopy) {
            const e = this.editor;
            if (e.saving || !e.dirty) return;
            e.saving = true;

            try {
                const canvas = this.renderFinal();
                // Lossless-ish to the server, which encodes in the file's own format.
                let blob = await new Promise((r) => canvas.toBlob(r, 'image/webp', 0.97));
                if (!blob || blob.type !== 'image/webp') blob = await new Promise((r) => canvas.toBlob(r, 'image/png'));

                const uploadId = await this.sendBlob(blob, `edit.${blob.type === 'image/webp' ? 'webp' : 'png'}`);
                await wire.saveEditedImage(e.id, uploadId, asCopy, { format: e.format });
            } catch (err) {
                this.toast({ type: 'error', message: (err && err.message) || cfg.t.failed });
                e.saving = false;
                return;
            }

            e.saving = false;
            this.closeEditor();
        },

        editorKeydown(event) {
            if (!this.editor.open) return;
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName);
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
                event.preventDefault();
                event.shiftKey ? this.redo() : this.undo();
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'y') {
                event.preventDefault();
                this.redo();
            } else if (!typing && (event.key === 'Delete' || event.key === 'Backspace')) {
                this.deleteSelected();
            }
        },
    });
})();
