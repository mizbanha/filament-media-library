/*
 * Uploads: every file goes up in resumable chunks (or straight to S3 in
 * parts), with its own progress bar, pause / resume / retry / cancel, a few at
 * a time. When the last byte is in, the library component takes the file in
 * (MediaManager::storeChunked) with this batch's settings.
 */
window.cfMediaUploader = (wire, cfg) => ({
    queue: [],

    enqueue(fileList) {
        if (!cfg.canCreate) {
            this.toast({ type: 'error', message: cfg.t.forbidden });
            return;
        }

        for (const file of Array.from(fileList)) {
            const item = {
                key: `${Date.now()}-${Math.random()}`,
                file,
                name: file.name,
                size: file.size,
                progress: 0,
                status: 'waiting',
                error: null,
                paused: false,
                offset: 0,
                uploadId: null,
                xhr: null,
                retries: 0,
                duplicate: null,
                held: null,
                mediaId: null,
                preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
            };

            // Checked here first so a wrong file fails instantly instead of
            // after a full upload; the server checks again regardless.
            if (!this.accepts(file)) {
                item.status = 'error';
                item.error = cfg.t.badType;
            } else if (file.size > cfg.maxKb * 1024) {
                item.status = 'error';
                item.error = cfg.t.tooBig;
            }

            this.queue.push(item);
        }

        this.pump();
    },

    // The same rules as MediaLibrary::accepts(): '' = anything, else MIME
    // types, 'type/*' wildcards and '.ext' extensions.
    accepts(file) {
        if (!cfg.accept) return true;

        const type = (file.type || '').toLowerCase();
        const ext = '.' + (file.name.split('.').pop() || '').toLowerCase();

        return cfg.accept.split(',').some((rule) => rule === type || rule === ext
            || (rule.endsWith('/*') && type.startsWith(rule.slice(0, -1))));
    },

    pump() {
        const running = this.queue.filter((i) => i.status === 'uploading').length;
        const free = Math.max(0, cfg.uploader.parallel - running);

        this.queue.filter((i) => i.status === 'waiting').slice(0, free).forEach((item) => this.run(item));
    },

    async run(item) {
        item.status = 'uploading';
        item.error = null;

        try {
            const result = cfg.uploader.s3 ? await this.runS3(item) : await this.runChunked(item);

            if (result === 'paused') {
                item.status = 'paused';
                return;
            }

            item.status = 'processing';
            this.handleResult(item, await wire.storeChunked(item.uploadId, { ...this.options }));
        } catch (e) {
            if (item.paused) {
                item.status = 'paused';
            } else {
                item.status = 'error';
                item.error = (e && e.message) || cfg.t.failed;
            }
        } finally {
            item.xhr = null;
            this.pump();
        }
    },

    handleResult(item, result) {
        if (result && result.ok) {
            item.status = 'done';
            item.mediaId = result.id;

            if (result.poster) this.makePoster(item.file, result.id);

            return;
        }

        if (result && result.duplicate) {
            item.status = 'duplicate';
            item.duplicate = result.duplicate;
            item.held = result.held || null;
            item.error = result.error;
            return;
        }

        item.status = 'error';
        item.error = (result && result.error) || cfg.t.failed;
        // Also as a toast: the queue may be scrolled away or collapsed.
        this.toast({ type: 'error', message: `${item.name}: ${item.error}` });
    },

    // ---- chunked --------------------------------------------------------
    csrf() {
        return document.querySelector('meta[name="csrf-token"]')?.content
            || window.livewireScriptConfig?.csrf
            || '';
    },

    async startSession(file) {
        const response = await fetch(cfg.uploader.start, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf() },
            credentials: 'same-origin',
            body: JSON.stringify({ name: file.name, size: file.size, fingerprint: `${file.name}|${file.size}|${file.lastModified}` }),
        });

        if (!response.ok) {
            throw new Error(response.status === 403 ? cfg.t.forbidden : (response.status === 422 ? cfg.t.tooBig : cfg.t.failed));
        }

        return response.json();
    },

    sendChunk(item, blob, offset) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            item.xhr = xhr;
            xhr.open('POST', cfg.uploader.append.replace('__ID__', item.uploadId));
            xhr.setRequestHeader('X-CSRF-TOKEN', this.csrf());
            xhr.setRequestHeader('X-Chunk-Offset', String(offset));
            xhr.setRequestHeader('Content-Type', 'application/octet-stream');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.withCredentials = true;
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) item.progress = Math.min(99, Math.round(((offset + e.loaded) / item.size) * 100));
            };
            xhr.onload = () => (xhr.status >= 200 && xhr.status < 300)
                ? resolve(JSON.parse(xhr.responseText).received)
                : reject(Object.assign(new Error(cfg.t.failed), { status: xhr.status }));
            xhr.onerror = () => reject(Object.assign(new Error(cfg.t.network), { network: true }));
            xhr.onabort = () => reject(Object.assign(new Error('aborted'), { aborted: true }));
            xhr.send(blob);
        });
    },

    // Resumes from what the server already has: after a pause, a dropped
    // connection, or the same file chosen again after a reload.
    async runChunked(item) {
        if (!item.uploadId) {
            const session = await this.startSession(item.file);
            item.uploadId = session.id;
            item.offset = session.received;
        }

        const size = cfg.uploader.chunkSize;

        while (item.offset < item.size) {
            if (item.paused) return 'paused';

            try {
                item.offset = await this.sendChunk(item, item.file.slice(item.offset, item.offset + size), item.offset);
                item.retries = 0;
                item.progress = Math.min(99, Math.round((item.offset / item.size) * 100));
            } catch (e) {
                if (item.paused || e.aborted) return 'paused';

                // Network trouble: wait and try again, a little longer each time.
                if ((e.network || e.status >= 500 || e.status === 409) && item.retries < 6) {
                    item.retries++;
                    item.error = cfg.t.retrying;
                    await new Promise((r) => setTimeout(r, Math.min(15000, 800 * 2 ** item.retries)));
                    item.error = null;

                    if (e.status === 409) {
                        const session = await this.startSession(item.file);
                        item.offset = session.received;
                    }

                    continue;
                }

                throw e;
            }
        }

        item.progress = 100;

        return 'done';
    },

    // ---- S3 direct ---------------------------------------------------------
    async runS3(item) {
        const partSize = Math.max(cfg.uploader.chunkSize, 5 * 1024 * 1024);
        const count = Math.max(1, Math.ceil(item.size / partSize));

        if (!item.s3) {
            const init = await wire.s3Initiate(item.name, item.file.type || '', item.size);
            item.s3 = { key: init.key, uploadId: init.uploadId, parts: [] };
        }

        for (let first = item.s3.parts.length + 1; first <= count; first += 10) {
            const numbers = Array.from({ length: Math.min(10, count - first + 1) }, (_, i) => first + i);
            const urls = await wire.s3Sign(item.s3.key, item.s3.uploadId, numbers);

            for (const number of numbers) {
                if (item.paused) return 'paused';

                const start = (number - 1) * partSize;
                const etag = await new Promise((resolve, reject) => {
                    const xhr = new XMLHttpRequest();
                    item.xhr = xhr;
                    xhr.open('PUT', urls[number]);
                    xhr.upload.onprogress = (e) => {
                        if (e.lengthComputable) item.progress = Math.min(99, Math.round(((start + e.loaded) / item.size) * 100));
                    };
                    xhr.onload = () => (xhr.status >= 200 && xhr.status < 300) ? resolve(xhr.getResponseHeader('ETag')) : reject(new Error(cfg.t.failed));
                    xhr.onerror = () => reject(new Error(cfg.t.network));
                    xhr.onabort = () => reject(Object.assign(new Error('aborted'), { aborted: true }));
                    xhr.send(item.file.slice(start, start + partSize));
                });

                if (!etag) throw new Error(cfg.t.s3Cors);
                item.s3.parts.push({ PartNumber: number, ETag: etag });
            }
        }

        item.progress = 100;
        item.status = 'processing';
        this.handleResult(item, await wire.s3Complete(item.s3.key, item.s3.uploadId, item.s3.parts, item.name, { ...this.options }));

        return 'handled';
    },

    // ---- controls ------------------------------------------------------------
    pause(item) {
        item.paused = true;
        item.xhr?.abort();
    },

    resume(item) {
        item.paused = false;
        item.status = 'waiting';
        this.pump();
    },

    retry(item) {
        item.paused = false;
        item.retries = 0;
        item.error = null;
        item.status = 'waiting';
        this.pump();
    },

    cancel(item) {
        item.paused = true;
        item.xhr?.abort();

        if (item.uploadId) {
            fetch(cfg.uploader.append.replace('__ID__', item.uploadId), {
                method: 'DELETE', headers: { 'X-CSRF-TOKEN': this.csrf(), Accept: 'application/json' }, credentials: 'same-origin',
            }).catch(() => {});
        }

        if (item.s3) wire.s3Abort(item.s3.key, item.s3.uploadId);
        if (item.held) wire.storeHeld(item.held, {}, false);

        item.preview && URL.revokeObjectURL(item.preview);
        this.queue = this.queue.filter((i) => i !== item);
        this.pump();
    },

    async useExisting(item) {
        if (item.held) await wire.storeHeld(item.held, {}, false);
        await wire.useExisting(item.duplicate);
        item.status = 'done';
        item.held = null;
    },

    async uploadAnyway(item) {
        item.status = 'processing';
        const result = await wire.storeHeld(item.held, { ...this.options }, true);
        item.held = null;
        item.duplicate = null;
        this.handleResult(item, result);
    },

    // The bytes of a Blob as a finished chunked upload (editor saves, replacing a file).
    async sendBlob(blob, name) {
        const file = blob instanceof File ? blob : new File([blob], name, { type: blob.type, lastModified: Date.now() });
        const item = { file, name: file.name, size: file.size, progress: 0, offset: 0, uploadId: null, paused: false, retries: 0, xhr: null };
        await this.runChunked(item);

        return item.uploadId;
    },

    get activeUploads() {
        return this.queue.filter((i) => ['waiting', 'uploading', 'processing'].includes(i.status)).length;
    },

    get overall() {
        const counted = this.queue.filter((i) => !['error', 'duplicate'].includes(i.status));
        if (!counted.length) return 0;

        return Math.round(counted.reduce((sum, i) => sum + (i.status === 'done' ? 100 : i.progress), 0) / counted.length);
    },

    clearFinished() {
        this.queue
            .filter((i) => ['done', 'error'].includes(i.status))
            .forEach((i) => i.preview && URL.revokeObjectURL(i.preview));
        this.queue = this.queue.filter((i) => !['done', 'error'].includes(i.status));
    },

    humanSize(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
        if (bytes < 1024 * 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
        return `${(bytes / 1024 / 1024 / 1024).toFixed(2)} GB`;
    },

    // ---- posters the server cannot make (no ffmpeg / Imagick) ------------------
    async makePoster(file, id) {
        try {
            const dataUrl = file.type === 'application/pdf' ? await this.pdfPoster(file) : await this.videoPoster(file);
            if (dataUrl) await wire.storePoster(id, dataUrl);
        } catch (e) {}
    },

    videoPoster(file) {
        return new Promise((resolve) => {
            const video = document.createElement('video');
            const url = URL.createObjectURL(file);
            video.muted = true;
            video.preload = 'metadata';
            video.src = url;
            video.onloadeddata = () => { video.currentTime = Math.min(1, (video.duration || 2) / 3); };
            video.onseeked = () => {
                const scale = Math.min(1, 1280 / Math.max(video.videoWidth, video.videoHeight));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                URL.revokeObjectURL(url);
                resolve(canvas.toDataURL('image/jpeg', 0.85));
            };
            video.onerror = () => { URL.revokeObjectURL(url); resolve(null); };
        });
    },

    async pdfPoster(file) {
        if (!window.pdfjsLib) {
            // pdf.js 4 is an ES module; it sets globalThis.pdfjsLib itself, so a module <script> keeps SRI.
            const cdn = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.10.38/';
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.type = 'module';
                script.src = cdn + 'pdf.min.mjs';
                script.integrity = 'sha512-K759UcqPOazaRfbfxhXn1AEIDPCD6G7v8GJtV2nnAxWkrsVAZ4aIPqqiak9jch/1fCrMClzcJ8CGwsS/kv6yUg==';
                script.crossOrigin = 'anonymous';
                script.onload = resolve;
                script.onerror = reject;
                document.head.append(script);
            });
            window.pdfjsLib.GlobalWorkerOptions.workerSrc = cdn + 'pdf.worker.min.mjs';
        }

        const pdf = await window.pdfjsLib.getDocument({ data: await file.arrayBuffer(), isEvalSupported: false }).promise;
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: Math.min(2, 1000 / Math.max(base.width, base.height)) });
        const canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({ canvasContext: ctx, viewport }).promise;

        return canvas.toDataURL('image/jpeg', 0.85);
    },
});
