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
                    status('The camera only works on https:// or on this computer (localhost). Use a USB scanner or type the code.', 'error');
                    return false;
                }
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    status('This browser cannot use the camera. Use a USB scanner or type the code.', 'error');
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

    window.AsviQr = { camera: camera, lookup: lookup, keyboardWedge: keyboardWedge };
})(window);
