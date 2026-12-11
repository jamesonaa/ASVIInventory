/*
 * ASVI QR scanner: camera (webcam or phone camera) decoded with jsQR, plus USB scanners that type like a keyboard.
 *
 *   const scanner = AsviQr.camera({ video, onCode(code) {}, onStatus(text, kind) {} });
 *   scanner.start(); scanner.stop();
 *   AsviQr.lookup(code) -> Promise<{ok, status, data}>   (asks the Laravel backend which item it is)
 *   AsviQr.keyboardWedge(onCode)                          (USB scanner typing anywhere on the page)
 */
(function (window) {
    'use strict';

    function camera(opts) {
        const video = opts.video;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const status = opts.onStatus || function () {};
        let stream = null, running = false, lastCode = '', lastAt = 0, lastScan = 0;

        function tick(now) {
            if (!running) return;
            if (video.readyState === video.HAVE_ENOUGH_DATA && now - lastScan > 120) {
                lastScan = now;
                const w = video.videoWidth, h = video.videoHeight;
                if (w && h) {
                    // Scale big frames down: faster, and QR labels still decode well.
                    const scale = Math.min(1, 800 / Math.max(w, h));
                    canvas.width = Math.round(w * scale);
                    canvas.height = Math.round(h * scale);
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    const found = window.jsQR ? window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' }) : null;
                    if (found && found.data) {
                        const code = String(found.data).trim();
                        // The same label held in front of the camera is read once, not over and over.
                        if (code !== lastCode || now - lastAt > 2500) {
                            lastCode = code; lastAt = now;
                            opts.onCode(code);
                        }
                    }
                }
            }
            window.requestAnimationFrame(tick);
        }

        return {
            async start() {
                if (running) return true;
                if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                    status('The live camera only works on https:// or on this computer (localhost). Use "Take a photo of the label" instead, or a USB scanner, or type the code.', 'error');
                    return false;
                }
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    status('This browser cannot use the live camera. Use "Take a photo of the label" instead, or a USB scanner, or type the code.', 'error');
                    return false;
                }
                try {
                    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                } catch (err) {
                    status(err && err.name === 'NotAllowedError'
                        ? 'Camera access was blocked. Allow the camera in the browser\'s address bar, then press Start Scanner again.'
                        : 'No camera was found or it is in use by another app.', 'error');
                    return false;
                }
                video.srcObject = stream;
                video.setAttribute('playsinline', '');
                video.muted = true;
                await video.play();
                running = true; lastCode = '';
                status('Scanner on. Hold the QR label in front of the camera.', 'info');
                window.requestAnimationFrame(tick);
                return true;
            },
            stop() {
                running = false;
                if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
                video.srcObject = null;
            },
            isRunning() { return running; },
            reset() { lastCode = ''; },
        };
    }

    async function lookup(code) {
        const url = (window.AsviQrLookupUrl || '/qr/lookup') + '?code=' + encodeURIComponent(code);
        try {
            const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            let data = {};
            try { data = await res.json(); } catch (e) { /* not JSON */ }
            if (res.status === 401 || res.status === 419) data.message = 'Your session has ended. Reload the page and sign in again.';
            if (res.status === 403) data.message = data.message || 'Your account cannot look up items.';
            return { ok: res.ok, status: res.status, data: data };
        } catch (err) {
            return { ok: false, status: 0, data: { message: 'Could not reach the server. Check the connection and try again.' } };
        }
    }

    /* USB scanners type the code very fast and press Enter. Catch that when no text box has focus. */
    function keyboardWedge(onCode) {
        let buf = '', last = 0;
        document.addEventListener('keydown', function (e) {
            const t = e.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
            const now = Date.now();
            if (now - last > 80) buf = '';
            last = now;
            if (e.key === 'Enter') {
                if (buf.length >= 6) { e.preventDefault(); onCode(buf); }
                buf = '';
            } else if (e.key.length === 1) {
                buf += e.key;
            }
        });
    }

    /* Can this page use the live camera? Phones allow it only on https:// or localhost. */
    function canUseLiveCamera() {
        const local = location.hostname === 'localhost' || location.hostname === '127.0.0.1';
        return (window.isSecureContext || local) && !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    }

    async function loadImage(file) {
        // createImageBitmap turns the photo the right way up (EXIF) where the browser supports it.
        if (window.createImageBitmap) {
            try { return await window.createImageBitmap(file, { imageOrientation: 'from-image' }); } catch (e) { /* fall back */ }
        }
        const url = URL.createObjectURL(file);
        try {
            return await new Promise(function (resolve, reject) {
                const i = new Image();
                i.onload = function () { resolve(i); };
                i.onerror = reject;
                i.src = url;
            });
        } finally {
            setTimeout(function () { URL.revokeObjectURL(url); }, 0);
        }
    }

    /* Read a QR code from a photo (the phone's camera app or a picture file). Works on plain http too.
       Resolves to the text in the QR code, or null if none was found. */
    async function fromImageFile(file) {
        if (!file || !window.jsQR) return null;
        let img;
        try { img = await loadImage(file); } catch (e) { return null; }
        const w = img.width || img.naturalWidth, h = img.height || img.naturalHeight;
        if (!w || !h) return null;
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });

        function attempt(sx, sy, sw, sh, max) {
            const scale = Math.min(1, max / Math.max(sw, sh));
            canvas.width = Math.max(1, Math.round(sw * scale));
            canvas.height = Math.max(1, Math.round(sh * scale));
            ctx.drawImage(img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
            const d = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const found = window.jsQR(d.data, d.width, d.height, { inversionAttempts: 'attemptBoth' });
            return found && found.data ? String(found.data).trim() : null;
        }

        // Whole photo at about 1200 px, then smaller and larger, then the middle of the photo.
        const tries = [
            [0, 0, w, h, 1200], [0, 0, w, h, 800], [0, 0, w, h, 1800],
            [w * 0.2, h * 0.2, w * 0.6, h * 0.6, 1200], [w * 0.3, h * 0.3, w * 0.4, h * 0.4, 1000],
        ];
        for (const t of tries) {
            const code = attempt(t[0], t[1], t[2], t[3], t[4]);
            if (code) return code;
        }
        return null;
    }

    /* Wire a "Take a photo of the label" file input: the decoded text goes to onCode, like a live scan. */
    function photoInput(input, opts) {
        const status = opts.onStatus || function () {};
        input.addEventListener('change', async function () {
            const file = input.files && input.files[0];
            input.value = '';
            if (!file) return;
            status('Reading the photo…', 'info');
            const code = await fromImageFile(file);
            if (!code) {
                feedback('error', 'No QR code found in the photo');
                status('No QR code found in the photo. Try again closer, so the label fills most of the picture, in good light.', 'error');
                return;
            }
            opts.onCode(code);
        });
    }

    /* ---- Scan feedback: a beep, a buzz on phones, and a big banner, so staff know what happened ---- */
    const SOUND_KEY = 'asviScanSound';
    let audio = null;
    function soundOn() { try { return window.localStorage.getItem(SOUND_KEY) !== 'off'; } catch (e) { return true; } }
    function unlockAudio() {
        // Phones only allow sound after a tap: create / wake the audio engine on the first one.
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!audio) audio = new Ctx();
            if (audio.state === 'suspended') audio.resume();
        } catch (e) { /* no sound on this browser */ }
    }
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, unlockAudio, { passive: true }); });

    function tone(freq, start, ms, type, gain) {
        const o = audio.createOscillator(), g = audio.createGain();
        o.type = type; o.frequency.value = freq;
        const t = audio.currentTime + start;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(gain, t + 0.01);
        g.gain.exponentialRampToValueAtTime(0.0001, t + ms / 1000);
        o.connect(g); g.connect(audio.destination);
        o.start(t); o.stop(t + ms / 1000 + 0.02);
    }
    function beep(kind) {
        if (!soundOn()) return;
        unlockAudio();
        if (!audio || audio.state !== 'running') return;
        if (kind === 'ok') tone(1000, 0, 120, 'sine', 0.35);
        else if (kind === 'duplicate') { tone(620, 0, 110, 'sine', 0.35); tone(620, 0.18, 110, 'sine', 0.35); }
        else tone(250, 0, 250, 'square', 0.18);
    }

    let toastEl = null, toastTimer = null;
    function toast(kind, text) {
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            toastEl.style.cssText = 'position:fixed;left:50%;top:16px;transform:translateX(-50%);z-index:2000;max-width:min(92vw,560px);'
                + 'padding:14px 18px;border-radius:12px;font:700 1.05rem/1.35 "IBM Plex Sans",system-ui,sans-serif;'
                + 'box-shadow:0 10px 30px rgba(0,0,0,.25);display:none;align-items:center;gap:10px;pointer-events:none;';
            document.body.appendChild(toastEl);
        }
        const look = {
            ok: ['#1F7A44', '#fff', '✔'],
            duplicate: ['#F6B719', '#3a2a00', '↺'],
            error: ['#B42318', '#fff', '✖'],
        }[kind] || ['#082B51', '#fff', 'ℹ'];
        toastEl.style.background = look[0];
        toastEl.style.color = look[1];
        toastEl.innerHTML = '<span style="font-size:1.5rem;line-height:1" aria-hidden="true">' + look[2] + '</span><span></span>';
        toastEl.lastChild.textContent = text;
        toastEl.style.display = 'flex';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toastEl.style.display = 'none'; }, kind === 'error' ? 3200 : 2200);
    }

    /* kind: 'ok' (added / found), 'duplicate' (already scanned), 'error' (unknown or invalid code). */
    function feedback(kind, text) {
        beep(kind);
        if (navigator.vibrate) { try { navigator.vibrate(kind === 'ok' ? 80 : kind === 'duplicate' ? [60, 60, 60] : 200); } catch (e) { /* ignore */ } }
        if (text) toast(kind, text);
    }

    /* "Sound on / off" buttons: any element with data-asvi-sound-toggle becomes one (remembered on this device). */
    function initSoundToggles() {
        document.querySelectorAll('[data-asvi-sound-toggle]:not([data-ready])').forEach(function (el) {
            el.setAttribute('data-ready', '1');
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-secondary';
            function paint() {
                const on = soundOn();
                b.innerHTML = '<i class="bi ' + (on ? 'bi-volume-up' : 'bi-volume-mute') + ' me-1" aria-hidden="true"></i>Sound ' + (on ? 'on' : 'off');
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
            b.addEventListener('click', function () {
                try { window.localStorage.setItem(SOUND_KEY, soundOn() ? 'off' : 'on'); } catch (e) { /* ignore */ }
                document.querySelectorAll('[data-asvi-sound-toggle] button').forEach(function (x) { x.dispatchEvent(new Event('asvi-repaint')); });
                if (soundOn()) beep('ok');
            });
            b.addEventListener('asvi-repaint', paint);
            paint();
            el.appendChild(b);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSoundToggles); else initSoundToggles();

    window.AsviQr = {
        camera: camera, lookup: lookup, keyboardWedge: keyboardWedge,
        canUseLiveCamera: canUseLiveCamera, fromImageFile: fromImageFile, photoInput: photoInput,
        feedback: feedback, soundOn: soundOn,
    };
})(window);
