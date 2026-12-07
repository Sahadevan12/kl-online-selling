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

/**
 * Phone camera barcode/QR reading, shared by Single, Full set and Scan.
 * The component that spreads this in defines onScan(text).
 */
function cameraScanner() {
    return {
        running: false,
        starting: false,
        error: '',
        stream: null,
        stopZxing: null,
        timer: null,
        seen: {},

        // Camera frames repeat the same code many times a second.
        onCameraText(text) {
            const now = Date.now();
            if (this.seen[text] && now - this.seen[text] < 3000) return;
            this.seen[text] = now;
            this.onScan(text);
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

export function ticketScanner(series) {
    return {
        ...cameraScanner(),
        series,
        codes: [],      // "WA 123456"
        unread: [],     // raw text we couldn't read
        notice: '',
        manual: '',

        onScan(text) {
            this.add(text);
        },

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
    };
}

/**
 * Full set tab: a scanned ticket puts its 6-digit number into the
 * Livewire "numbers" box; the set adds it in every series.
 */
export function setScan(series) {
    return {
        ...cameraScanner(),
        series,
        notice: '',

        onScan(text) {
            const code = parseTicketCode(text, this.series);
            const number = code?.number ?? (String(text).match(/(?<!\d)(\d{6})(?!\d)/) || [])[1];
            if (!number) {
                this.notice = 'Could not read a ticket number from: ' + String(text).slice(0, 60);
                beep(220);
                return;
            }
            const current = String(this.$wire.setNumbers || '').trim();
            if (current.split(/[\s,;]+/).includes(number)) {
                this.notice = number + ' is already in the list.';
                beep(440);
                return;
            }
            this.$wire.set('setNumbers', (current ? current + '\n' : '') + number);
            this.notice = 'Added ' + number + ' as a full set';
            beep(1046);
            navigator.vibrate?.(60);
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
        ...cameraScanner(),
        series,
        current: '',   // series of the last ticket, used when only 6 digits are typed
        number: '',
        codes: [],
        notice: '',
        price: Number(price) || 0,

        pick(s) {
            this.current = s;
            this.$nextTick(() => this.$refs.number.focus());
        },
        /** Typed 6 digits use the picked series; a barcode gun's "WA123456" brings its own. */
        add() {
            const raw = String(this.number).trim();
            this.number = '';
            if (/^\d{6}$/.test(raw)) {
                if (!this.current) { this.notice = 'Type the series too, like ' + (this.series[0] || 'KA') + ' ' + raw + '.'; beep(220); this.number = raw; return; }
                this.push(this.current + ' ' + raw);
            } else if (raw !== '' && parseTicketCode(raw, this.series)) {
                this.onScan(raw);
            } else if (raw !== '') {
                this.notice = 'Type the series and the 6-digit number, like ' + (this.series[0] || 'KA') + ' 123456.';
                this.number = raw;
                beep(220);
            }
            this.$refs.number.focus();
        },
        onScan(text) {
            const code = parseTicketCode(text, this.series);
            if (!code) {
                this.notice = 'Could not read a series and number from: ' + String(text).slice(0, 60);
                beep(220);
                return;
            }
            this.current = code.series;
            this.push(code.series + ' ' + code.number);
        },
        push(code) {
            if (this.codes.includes(code)) {
                this.notice = code + ' is already in the list.';
                beep(440);
                return;
            }
            this.codes.unshift(code);
            this.notice = 'Added ' + code;
            beep(1046);
            navigator.vibrate?.(60);
        },
        remove(code) { this.codes = this.codes.filter((c) => c !== code); },
        clear() { this.codes = []; this.notice = ''; this.number = ''; this.seen = {}; },
        money(n) {
            return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n * this.price);
        },
    };
}

/** The 6-digit number in typed or scanned text ("KA 123456", "123456", gun codes). */
function numberOf(text, series) {
    const t = String(text || '').trim();
    if (/^\d{6}$/.test(t)) return t;
    const code = parseTicketCode(t, series);
    if (code) return code.number;
    const m = t.match(/(?<!\d)(\d{6})(?!\d)/);
    return m ? m[1] : null;
}

/**
 * Full set tab: First ticket and Last ticket, typed or scanned. Every
 * number in between goes in every series of the chosen set type.
 */
export function fullSetEntry(series, sizes) {
    return {
        ...cameraScanner(),
        series,
        sizes,
        first: '',
        last: '',
        target: 'first',
        notice: '',

        scanInto(field) {
            if (this.running && this.target === field) { this.stop(); return; }
            this.target = field;
            this.notice = '';
            this.seen = {};
            if (!this.running) this.start();
        },

        onScan(text) {
            const number = numberOf(text, this.series);
            if (!number) {
                this.notice = 'Could not read a ticket number from: ' + String(text).slice(0, 60);
                beep(220);
                return;
            }
            const code = parseTicketCode(text, this.series);
            this[this.target] = (code ? code.series + ' ' : '') + number;
            beep(1046);
            navigator.vibrate?.(60);
            this.stop();
            if (this.target === 'first' && !this.last) {
                this.notice = 'First ticket ' + this.first + '. Now scan or type the last ticket.';
                this.$nextTick(() => this.$refs.last?.focus());
            } else {
                this.notice = '';
            }
        },

        count() {
            const a = numberOf(this.first, this.series);
            if (!a) return 0;
            const b = String(this.last).trim() ? numberOf(this.last, this.series) : a;
            if (!b) return 0;
            return Math.abs(Number(b) - Number(a)) + 1;
        },

        summary() {
            const n = this.count();
            const per = this.sizes[this.$wire.setTypeId] ?? this.series.length;
            return n + ' number(s) × ' + per + ' series = ' + (n * per).toLocaleString('en-IN') + ' tickets';
        },

        preview() {
            this.stop();
            this.$wire.previewSetRange(this.first, this.last, Number(this.$wire.setTypeId) || null);
        },
    };
}
