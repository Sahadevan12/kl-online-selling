/*
 * Ticket scanning and photo capture for the "Add stock" screen.
 *
 * ticketScanner: phone camera (BarcodeDetector where the browser has it,
 * ZXing otherwise, loaded only when the camera starts) or a USB/Bluetooth
 * barcode gun typing into the box. Each code is read into "SERIES NUMBER";
 * the parser mirrors app/Support/TicketCode.php.
 *
 * ticketPhoto: shrinks a phone photo in the browser before uploading.
 */

export function parseTicketCode(text, series) {
    const known = new Set(series.map((s) => s.toUpperCase()));
    const matches = [...String(text).toUpperCase().matchAll(/([A-Z]{1,4})[\s\-/:._]*(\d{6})(?!\d)/g)];
    for (const m of matches.reverse()) {
        const letters = m[1];
        for (let len = Math.min(4, letters.length); len >= 1; len--) {
            const s = letters.slice(-len);
            if (known.has(s)) return { series: s, number: m[2] };
        }
    }
    return null;
}

let audio;
function beep(freq) {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        const o = audio.createOscillator();
        const g = audio.createGain();
        o.frequency.value = freq;
        g.gain.value = 0.08;
        o.connect(g).connect(audio.destination);
        o.start();
        o.stop(audio.currentTime + 0.12);
    } catch (e) { /* no sound is fine */ }
}

export function ticketScanner(series) {
    return {
        series,
        codes: [],      // "WA 123456"
        unread: [],     // raw text we couldn't read
        notice: '',
        running: false,
        starting: false,
        error: '',
        manual: '',
        stream: null,
        stopZxing: null,
        timer: null,
        seen: {},

        add(text) {
            const raw = String(text || '').trim();
            if (!raw) return;
            const code = parseTicketCode(raw, this.series);
            if (!code) {
                if (!this.unread.includes(raw)) this.unread.unshift(raw.slice(0, 120));
                this.notice = 'Could not read a series and number from: ' + raw.slice(0, 60);
                beep(220);
                return;
            }
            const key = code.series + ' ' + code.number;
            if (this.codes.includes(key)) {
                this.notice = key + ' is already in the list.';
                beep(440);
                return;
            }
            this.codes.unshift(key);
            this.notice = 'Added ' + key;
            beep(1046);
            navigator.vibrate?.(60);
        },

        // Camera frames repeat the same code many times a second.
        onCameraText(text) {
            const now = Date.now();
            if (this.seen[text] && now - this.seen[text] < 3000) return;
            this.seen[text] = now;
            this.add(text);
        },

        addManual() {
            this.manual.split(/[\n,;]+/).forEach((line) => this.add(line));
            this.manual = '';
        },

        remove(code) {
            this.codes = this.codes.filter((c) => c !== code);
        },

        clear() {
            this.codes = [];
            this.unread = [];
            this.notice = '';
        },

        async start() {
            this.error = '';
            if (!navigator.mediaDevices?.getUserMedia) {
                this.error = 'This browser cannot open the camera. Use Chrome on the phone, or a barcode gun.';
                return;
            }
            this.starting = true;
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } }, audio: false });
                const video = this.$refs.video;
                video.srcObject = this.stream;
                await video.play();
                this.running = true;

                if ('BarcodeDetector' in window) {
                    const supported = await window.BarcodeDetector.getSupportedFormats();
                    const detector = new window.BarcodeDetector({ formats: supported });
                    const tick = async () => {
                        if (!this.running) return;
                        try {
                            const found = await detector.detect(video);
                            found.forEach((b) => this.onCameraText(b.rawValue));
                        } catch (e) { /* frame not ready */ }
                        this.timer = setTimeout(tick, 200);
                    };
                    tick();
                } else {
                    const { BrowserMultiFormatReader } = await import('@zxing/browser');
                    const reader = new BrowserMultiFormatReader();
                    const controls = await reader.decodeFromVideoElement(video, (result) => {
                        if (result) this.onCameraText(result.getText());
                    });
                    this.stopZxing = () => controls.stop();
                }
            } catch (e) {
                this.error = e?.name === 'NotAllowedError'
                    ? 'Camera permission was refused. Allow the camera for this site and try again.'
                    : 'Could not start the camera: ' + (e?.message || e);
                this.stop();
            } finally {
                this.starting = false;
            }
        },

        stop() {
            this.running = false;
            clearTimeout(this.timer);
            this.stopZxing?.();
            this.stopZxing = null;
            this.stream?.getTracks().forEach((t) => t.stop());
            this.stream = null;
        },

        destroy() {
            this.stop();
        },
    };
}

/** Shrink to 1600 px and re-encode before upload (phone photos are 3–8 MB). */
export function ticketPhoto() {
    return {
        busy: false,
        progress: 0,
        error: '',

        /** Upload the picked photo into the component's `photo` property. */
        async pick(event, done) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            this.error = '';
            this.busy = true;
            this.progress = 0;
            let out = file;
            try {
                const blob = await shrink(file);
                out = new File([blob], 'ticket.' + (blob.type === 'image/webp' ? 'webp' : 'jpg'), { type: blob.type });
            } catch (e) {
                // Fall back to the original file; the server shrinks it too.
            }
            this.$wire.upload('photo', out,
                async () => {
                    this.progress = 100;
                    if (done) await done();
                    this.busy = false;
                    this.progress = 0;
                },
                () => { this.busy = false; this.error = 'Upload failed. Check the connection and try again.'; },
                (e) => { this.progress = e.detail.progress; });
        },

        /** One tap per ticket: upload, then save it for that ticket. */
        pickFor(event, ticketId) {
            return this.pick(event, () => this.$wire.saveTicketPhoto(ticketId));
        },
    };
}

async function shrink(file, maxSide = 1600) {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    const webp = await new Promise((r) => canvas.toBlob(r, 'image/webp', 0.85));
    if (webp && webp.type === 'image/webp') return webp;
    return await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.85));
}

/**
 * Single mode (like the agent apps): tap a series, type the 6-digit
 * number, Add. The series stays picked for the next ticket.
 */
export function singleEntry(series, price) {
    return {
        series,
        current: series[0] ?? '',
        number: '',
        codes: [],
        notice: '',
        price: Number(price) || 0,

        pick(s) {
            this.current = s;
            this.$nextTick(() => this.$refs.number.focus());
        },
        add() {
            if (!this.current) { this.notice = 'Pick a series first.'; return; }
            if (!/^\d{6}$/.test(this.number)) { this.notice = 'The ticket number must be exactly 6 digits.'; this.$refs.number.focus(); return; }
            const code = this.current + ' ' + this.number;
            if (this.codes.includes(code)) {
                this.notice = code + ' is already in the list.';
            } else {
                this.codes.unshift(code);
                this.notice = 'Added ' + code;
            }
            this.number = '';
            this.$refs.number.focus();
        },
        remove(code) { this.codes = this.codes.filter((c) => c !== code); },
        clear() { this.codes = []; this.notice = ''; this.number = ''; },
        money(n) {
            return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n * this.price);
        },
    };
}
