/* Shared camera scanner. Load zxing-library-0.21.3.min.js before this file. */
(function (global) {
    'use strict';

    var formatNames = {
        aztec: 'AZTEC', codabar: 'CODABAR', code_39: 'CODE_39',
        code_93: 'CODE_93', code_128: 'CODE_128', data_matrix: 'DATA_MATRIX',
        ean_8: 'EAN_8', ean_13: 'EAN_13', itf: 'ITF',
        pdf417: 'PDF_417', qr_code: 'QR_CODE', upc_a: 'UPC_A', upc_e: 'UPC_E'
    };

    function eanChecksumOk(digits) {
        if (!/^\d{8}$|^\d{12}$|^\d{13}$/.test(digits)) return false;
        var len = digits.length;
        var sum = 0;
        for (var i = 0; i < len - 1; i++) {
            var n = digits.charCodeAt(i) - 48;
            var fromRight = len - 1 - i;
            sum += fromRight % 2 === 1 ? n * 3 : n;
        }
        var check = (10 - (sum % 10)) % 10;
        return check === (digits.charCodeAt(len - 1) - 48);
    }

    function plausibleText(text, formatHint) {
        if (text == null) return '';
        var value = String(text).trim();
        if (value.length < 3 || value.length > 80) return '';
        if (!/^[\x21-\x7e]+$/.test(value)) return '';
        if (/\s/.test(value)) return '';
        var hint = String(formatHint || '').toUpperCase();
        if (hint.indexOf('EAN') !== -1 || hint.indexOf('UPC') !== -1) {
            var digits = value.replace(/\D/g, '');
            if (hint.indexOf('EAN_13') !== -1 && !eanChecksumOk(digits.length === 13 ? digits : value)) return '';
            if (hint.indexOf('EAN_8') !== -1 && !eanChecksumOk(digits.length === 8 ? digits : value)) return '';
            if (hint.indexOf('UPC_A') !== -1 && !eanChecksumOk(digits.length === 12 ? digits : value)) return '';
        }
        return value;
    }

    function create(options) {
        var video = options.video;
        var select = options.cameraSelect;
        var resolutionSelect = options.resolutionSelect;
        var torchButton = options.torchButton;
        var formats = options.formats;
        var status = options.onStatus || function () {};
        var onResult = options.onResult || function () {};
        var confirmNeeded = Math.max(1, options.confirmReads || 2);
        var generation = 0, stream = null, timer = null, pending = null, running = false, decodeBusy = false;
        var canvas = null, canvasCtx = null, work = null, workCtx = null;
        var lastCandidate = '', confirmCount = 0, torchOn = false, torchSupported = false;

        if (!video || !Array.isArray(formats) || !formats.length) {
            throw new Error('Cần video và ít nhất một định dạng mã.');
        }
        formats = formats.slice();
        if (formats.indexOf('code_128') !== -1) {
            formats = ['code_128'].concat(formats.filter(function (f) { return f !== 'code_128'; }));
        }

        function stop() {
            generation++;
            running = false;
            pending = null;
            decodeBusy = false;
            lastCandidate = '';
            confirmCount = 0;
            torchOn = false;
            if (timer !== null) clearTimeout(timer);
            timer = null;
            if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
            stream = null;
            video.srcObject = null;
            if (torchButton) {
                torchButton.hidden = true;
                torchButton.setAttribute('aria-pressed', 'false');
            }
        }

        function failure(error) {
            var message = 'Không thể quét mã. Vui lòng thử lại.';
            if (error && (error.name === 'NotAllowedError' || error.name === 'PermissionDeniedError')) {
                message = 'Không được cấp quyền sử dụng camera.';
            } else if (error && (error.name === 'NotReadableError' || error.name === 'TrackStartError')) {
                message = 'Camera đang bận hoặc bị tiến trình khác chiếm dụng.';
            } else if (error && (error.name === 'NotFoundError' || error.name === 'DevicesNotFoundError')) {
                message = 'Không tìm thấy camera trên thiết bị này.';
            } else if (error && error.name === 'OverconstrainedError') {
                message = 'Camera không hỗ trợ độ phân giải đã chọn. Thử mức thấp hơn.';
            } else if (error && error.scannerMessage) {
                message = error.message;
            }
            status(message);
        }

        function isIgnorableDecodeError(error) {
            if (!error) return true;
            var name = String(error.name || '');
            var msg = String(error.message || '');
            if (name === 'NotFoundException' || name === 'ChecksumException' || name === 'FormatException') return true;
            if (/not found|checksum|format exception|no barcode|could not decode/i.test(msg)) return true;
            return false;
        }

        function waitForVideo(token) {
            return new Promise(function (resolve, reject) {
                var tries = 0;
                function check() {
                    if (token !== generation) { reject(new Error('stopped')); return; }
                    if (video.readyState >= 2 && video.videoWidth >= 32 && video.videoHeight >= 32) {
                        resolve();
                        return;
                    }
                    tries++;
                    if (tries > 80) {
                        var empty = new Error('Camera đã mở nhưng chưa nhận được hình ảnh. Kiểm tra camera có bị che hoặc đang dùng ở tab khác.');
                        empty.scannerMessage = true;
                        reject(empty);
                        return;
                    }
                    setTimeout(check, 50);
                }
                check();
            });
        }

        function targetSize() {
            var value = resolutionSelect && resolutionSelect.value;
            if (value === '640') return { width: 640, height: 480 };
            if (value === '1920') return { width: 1920, height: 1080 };
            return { width: 1280, height: 720 };
        }

        function constraintList(deviceId) {
            var size = targetSize();
            var base = deviceId
                ? { deviceId: { exact: deviceId } }
                : { facingMode: { ideal: 'environment' } };
            return [
                { video: Object.assign({}, base, { width: { ideal: size.width }, height: { ideal: size.height }, frameRate: { ideal: 24 }, advanced: [{ focusMode: 'continuous' }, { torch: false }] }), audio: false },
                { video: Object.assign({}, base, { width: { ideal: size.width }, height: { ideal: size.height } }), audio: false },
                { video: base, audio: false },
                { video: true, audio: false }
            ];
        }

        async function acquireCamera(deviceId) {
            var list = constraintList(deviceId);
            var last = null;
            for (var i = 0; i < list.length; i++) {
                try {
                    return await navigator.mediaDevices.getUserMedia(list[i]);
                } catch (error) {
                    last = error;
                }
            }
            throw last || new Error('Không thể mở camera.');
        }

        function ensureCanvas(target, w, h) {
            if (target.width !== w || target.height !== h) {
                target.width = w;
                target.height = h;
            }
        }

        function drawSource() {
            var w = video.videoWidth, h = video.videoHeight;
            if (!w || !h) return null;
            if (!canvas) {
                canvas = document.createElement('canvas');
                canvasCtx = canvas.getContext('2d', { willReadFrequently: true });
            }
            if (!canvasCtx) return null;
            ensureCanvas(canvas, w, h);
            canvasCtx.drawImage(video, 0, 0, w, h);
            return { w: w, h: h };
        }

        function cropToWork(sx, sy, sw, sh, scale, invert, boost) {
            if (!work) {
                work = document.createElement('canvas');
                workCtx = work.getContext('2d', { willReadFrequently: true });
            }
            if (!workCtx || !canvas) return null;
            var dw = Math.max(2, Math.round(sw * scale));
            var dh = Math.max(2, Math.round(sh * scale));
            ensureCanvas(work, dw, dh);
            workCtx.imageSmoothingEnabled = false;
            workCtx.drawImage(canvas, sx, sy, sw, sh, 0, 0, dw, dh);
            try {
                var img = workCtx.getImageData(0, 0, dw, dh);
                var d = img.data;
                var factor = boost || 1.2;
                var intercept = 128 * (1 - factor);
                for (var i = 0; i < d.length; i += 4) {
                    var y = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
                    y = y * factor + intercept;
                    if (invert) y = 255 - y;
                    if (y < 0) y = 0; else if (y > 255) y = 255;
                    d[i] = d[i + 1] = d[i + 2] = y;
                }
                workCtx.putImageData(img, 0, 0);
            } catch (error) {
                // Contrast is optional.
            }
            return work;
        }

        function resultText(result) {
            if (!result) return '';
            var text = result.getText ? result.getText() : '';
            var fmt = '';
            try { if (result.getBarcodeFormat) fmt = String(result.getBarcodeFormat()); } catch (e) { fmt = ''; }
            return plausibleText(text, fmt);
        }

        function makeFallback() {
            var zxing = global.ZXing;
            if (!zxing || !zxing.BrowserMultiFormatReader) {
                var missing = new Error('Không tải được bộ giải mã mã vạch.');
                missing.scannerMessage = true;
                throw missing;
            }
            var mapped = formats.map(function (format) {
                var name = formatNames[format];
                if (!name || zxing.BarcodeFormat[name] === undefined) {
                    var unsupported = new Error('Định dạng mã không được hỗ trợ: ' + format);
                    unsupported.scannerMessage = true;
                    throw unsupported;
                }
                return zxing.BarcodeFormat[name];
            });
            var hints = new Map();
            hints.set(zxing.DecodeHintType.POSSIBLE_FORMATS, mapped);
            if (zxing.DecodeHintType.TRY_HARDER !== undefined) hints.set(zxing.DecodeHintType.TRY_HARDER, true);
            if (zxing.DecodeHintType.PURE_BARCODE !== undefined) hints.set(zxing.DecodeHintType.PURE_BARCODE, false);
            if (zxing.DecodeHintType.ALSO_INVERTED !== undefined) hints.set(zxing.DecodeHintType.ALSO_INVERTED, true);
            var reader = new zxing.BrowserMultiFormatReader(hints);
            function tryDecode(source) {
                if (!source) return '';
                try {
                    return resultText(reader.decode(source));
                } catch (error) {
                    if (isIgnorableDecodeError(error)) return '';
                    if (zxing.NotFoundException && error instanceof zxing.NotFoundException) return '';
                    if (zxing.ChecksumException && error instanceof zxing.ChecksumException) return '';
                    if (zxing.FormatException && error instanceof zxing.FormatException) return '';
                    return '';
                }
            }
            return function decodeZxing() {
                var size = drawSource();
                if (!size) return tryDecode(video);
                var w = size.w, h = size.h;
                var bandW = Math.max(8, Math.round(w * 0.84));
                var bandH = Math.max(8, Math.round(h * 0.36));
                var sx = Math.round((w - bandW) / 2);
                var sy = Math.round((h - bandH) / 2);
                var attempts = [
                    cropToWork(sx, sy, bandW, bandH, 1, false, 1.15),
                    cropToWork(sx, sy, bandW, bandH, 1.5, false, 1.2),
                    cropToWork(sx, sy, bandW, bandH, 1, true, 1.25),
                    cropToWork(0, Math.round(h * 0.28), w, Math.round(h * 0.44), w > 1100 ? 1100 / w : 1, false, 1.1)
                ];
                for (var i = 0; i < attempts.length; i++) {
                    if (!attempts[i]) continue;
                    var text = tryDecode(attempts[i]);
                    if (text) return text;
                }
                return tryDecode(video);
            };
        }

        async function makeNative() {
            if (!(global.BarcodeDetector && typeof global.BarcodeDetector.getSupportedFormats === 'function')) return null;
            try {
                var supported = await global.BarcodeDetector.getSupportedFormats();
                var usable = formats.filter(function (format) { return supported.indexOf(format) !== -1; });
                if (!usable.length) return null;
                var detector = new global.BarcodeDetector({ formats: usable });
                return async function decodeNative() {
                    var found = await detector.detect(video);
                    var raw = found.length && found[0].rawValue ? found[0].rawValue : '';
                    var ok = plausibleText(raw, found.length && found[0].format ? found[0].format : '');
                    if (ok) return ok;
                    var size = drawSource();
                    if (!size) return '';
                    found = await detector.detect(canvas);
                    raw = found.length && found[0].rawValue ? found[0].rawValue : '';
                    return plausibleText(raw, found.length && found[0].format ? found[0].format : '');
                };
            } catch (error) {
                return null;
            }
        }

        async function populateCameras(token) {
            if (!select || !navigator.mediaDevices.enumerateDevices) return;
            try {
                var devices = (await navigator.mediaDevices.enumerateDevices()).filter(function (device) { return device.kind === 'videoinput'; });
                if (token !== generation) return;
                var selected = select.value;
                while (select.firstChild) select.removeChild(select.firstChild);
                devices.forEach(function (device, index) {
                    var option = document.createElement('option');
                    option.value = device.deviceId;
                    var label = device.label || ('Camera ' + (index + 1));
                    if (/back|rear|environment|sau/i.test(label)) label = label + ' (sau)';
                    option.textContent = label;
                    select.appendChild(option);
                });
                if (devices.some(function (device) { return device.deviceId === selected; })) select.value = selected;
                else if (stream && stream.getVideoTracks && stream.getVideoTracks()[0]) {
                    var settings = stream.getVideoTracks()[0].getSettings();
                    if (settings.deviceId) select.value = settings.deviceId;
                }
                select.hidden = devices.length <= 1;
            } catch (error) {
                // Enumeration is optional; the active camera still works.
            }
        }

        function setupTorch() {
            torchSupported = false;
            if (!stream || !stream.getVideoTracks) return;
            var track = stream.getVideoTracks()[0];
            if (!track || typeof track.getCapabilities !== 'function') return;
            var caps = {};
            try { caps = track.getCapabilities() || {}; } catch (e) { caps = {}; }
            torchSupported = !!caps.torch;
            if (torchButton) {
                torchButton.hidden = !torchSupported;
                torchButton.setAttribute('aria-pressed', torchOn ? 'true' : 'false');
            }
        }

        async function setTorch(on) {
            if (!torchSupported || !stream) return;
            var track = stream.getVideoTracks()[0];
            try {
                await track.applyConstraints({ advanced: [{ torch: !!on }] });
                torchOn = !!on;
                if (torchButton) torchButton.setAttribute('aria-pressed', torchOn ? 'true' : 'false');
            } catch (e) {
                torchOn = false;
            }
        }

        function acceptCandidate(value) {
            if (!value) {
                confirmCount = 0;
                lastCandidate = '';
                return '';
            }
            if (value === lastCandidate) confirmCount++;
            else { lastCandidate = value; confirmCount = 1; }
            if (confirmCount < confirmNeeded) return '';
            lastCandidate = '';
            confirmCount = 0;
            return value;
        }

        function start() {
            if (pending) return pending;
            if (running) return Promise.resolve();
            var token = ++generation;
            var task = Promise.resolve().then(async function () {
                try {
                    if (global.isSecureContext === false || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        var insecure = new Error('Camera cần kết nối bảo mật HTTPS hoặc localhost.');
                        insecure.scannerMessage = true;
                        throw insecure;
                    }
                    status('Đang mở camera...');
                    var decodeZxing = makeFallback();
                    var decodeNative = await makeNative();
                    if (token !== generation) return;
                    var deviceId = select && select.value;
                    var acquired = await acquireCamera(deviceId);
                    if (token !== generation) {
                        acquired.getTracks().forEach(function (track) { track.stop(); });
                        return;
                    }
                    stream = acquired;
                    video.style.transform = 'none';
                    video.srcObject = stream;
                    video.setAttribute('playsinline', '');
                    await video.play();
                    if (token !== generation) return;
                    await waitForVideo(token);
                    if (token !== generation) return;
                    running = true;
                    setupTorch();
                    status('Đưa mã vạch Code 128 vào khung giữa, nằm ngang. Tăng sáng màn hình nếu quét từ điện thoại. Giữ ổn định đến khi đọc trùng 2 lần.');
                    populateCameras(token);
                    async function scan() {
                        if (token !== generation) return;
                        if (decodeBusy) {
                            timer = setTimeout(scan, 110);
                            return;
                        }
                        if (!video.videoWidth || !video.videoHeight) {
                            timer = setTimeout(scan, 120);
                            return;
                        }
                        decodeBusy = true;
                        try {
                            var value = '';
                            try {
                                value = decodeZxing() || '';
                            } catch (error) {
                                if (token !== generation) return;
                                if (!isIgnorableDecodeError(error)) {
                                    try {
                                        decodeZxing = makeFallback();
                                        value = decodeZxing() || '';
                                    } catch (retryError) {
                                        value = '';
                                    }
                                }
                            }
                            if (!value && decodeNative) {
                                try { value = (await decodeNative()) || ''; } catch (error) { value = ''; }
                            }
                            if (token !== generation) return;
                            var confirmed = acceptCandidate(value);
                            if (confirmed && onResult(confirmed) === true) {
                                stop();
                                return;
                            }
                            if (value && !confirmed) {
                                status('Đã thấy mã ' + value + '. Giữ yên để xác nhận lần nữa…');
                            }
                        } catch (error) {
                            if (token === generation) {
                                status('Chưa đọc được mã trong khung. Giữ camera ổn định, tăng sáng, đưa mã vào khung giữa.');
                            }
                        } finally {
                            decodeBusy = false;
                        }
                        if (token === generation) timer = setTimeout(scan, 110);
                    }
                    scan();
                } catch (error) {
                    if (token === generation) {
                        stop();
                        failure(error);
                    }
                } finally {
                    if (token === generation) pending = null;
                }
            });
            pending = task;
            return task;
        }

        if (select) select.addEventListener('change', function () {
            if (!running && !pending) return;
            stop();
            start();
        });
        if (resolutionSelect) resolutionSelect.addEventListener('change', function () {
            if (!running && !pending) return;
            stop();
            start();
        });
        if (torchButton) torchButton.addEventListener('click', function () {
            setTorch(!torchOn);
        });
        return { start: start, stop: stop, isRunning: function () { return running; } };
    }

    function listenWedge(options) {
        var minLength = options.minLength || 3;
        var onCode = options.onCode || function () {};
        var allow = options.allowTarget || function () { return true; };
        var buffer = '', first = 0, last = 0;
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey || e.altKey || e.metaKey) return;
            var t = e.target;
            if (t && (t.isContentEditable || t.tagName === 'TEXTAREA' || (t.type === 'password') || (t.type === 'email'))) return;
            if (t && !allow(t)) return;
            var now = Date.now();
            if (e.key === 'Enter') {
                var fast = buffer.length >= minLength && first && (now - first) <= Math.max(120, buffer.length * 50);
                if (fast) {
                    e.preventDefault();
                    e.stopPropagation();
                    var code = buffer;
                    buffer = ''; first = 0;
                    onCode(code);
                } else { buffer = ''; first = 0; }
                return;
            }
            if (e.key.length !== 1) return;
            if (last && now - last > 120) { buffer = ''; first = now; }
            if (!first) first = now;
            last = now;
            buffer += e.key;
            if (buffer.length > 128) { buffer = ''; first = 0; }
        }, true);
    }

    global.BarcodeScanner = { create: create, listenWedge: listenWedge };
}(window));
