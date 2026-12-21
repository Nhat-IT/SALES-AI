/* Bộ quét Quagga2 thử nghiệm: gom ứng viên và xác minh qua API sản phẩm. */
(function (global) {
    'use strict';

    var modal = document.getElementById('quagga2ExperimentalModal');
    var viewport = document.getElementById('quagga2Viewport');
    var cameraSelect = document.getElementById('quagga2CameraSelect');
    var startButton = document.getElementById('quagga2StartButton');
    var stopButton = document.getElementById('quagga2StopButton');
    var closeButton = document.getElementById('quagga2CloseButton');
    var copyButton = document.getElementById('quagga2CopyButton');
    var resultValue = document.getElementById('quagga2ResultValue');
    var resultFormat = document.getElementById('quagga2ResultFormat');
    var status = document.getElementById('quagga2Status');
    var resultBox = document.querySelector('.quagga2-result');
    var running = false;
    var session = 0;
    var lastCode = '';
    var candidates = Object.create(null);
    var lookupCache = Object.create(null);
    var pendingLookups = Object.create(null);
    var sharedScanner = null;

    if (!modal || !viewport || !global.Quagga2ExperimentalScanner) return;

    var sharedVideo = viewport.querySelector('video');
    if (!sharedVideo) {
        sharedVideo = document.createElement('video');
        sharedVideo.setAttribute('playsinline', '');
        sharedVideo.muted = true;
        viewport.insertBefore(sharedVideo, viewport.firstChild);
    }

    /* Các tham số được gom tại một chỗ để dễ điều chỉnh sau khi thử nghiệm. */
    var settings = {
        stabilityWindowMs: 2000,
        retryTtlMs: 3000,
        lookupTimeoutMs: 1200,
        duplicateFrameMs: 120,
        sameResultCooldownMs: 2500,
        readers: [
            'ean_reader', 'ean_8_reader', 'upc_reader', 'upc_e_reader',
            'code_128_reader', 'code_39_reader', 'code_93_reader',
            'codabar_reader', 'i2of5_reader'
        ]
    };

    var productBox = document.createElement('div');
    productBox.className = 'quagga2-verified-product';
    productBox.hidden = true;
    productBox.innerHTML = '<small>Sản phẩm đã xác minh</small><strong data-quagga-product-name></strong><span data-quagga-product-state></span>';
    if (resultBox) resultBox.appendChild(productBox);
    var productName = productBox.querySelector('[data-quagga-product-name]');
    var productState = productBox.querySelector('[data-quagga-product-state]');

    function setStatus(message, isError) {
        status.textContent = message;
        status.classList.toggle('quagga2-status-error', !!isError);
    }

    function formatName(format) {
        return String(format || '').replace(/_reader$/, '').replace(/_/g, ' ').toUpperCase();
    }

    function normalizeCode(value) {
        return String(value == null ? '' : value).trim().replace(/ /g, '');
    }

    function checksumOk(code, format) {
        var value = normalizeCode(code);
        var name = String(format || '').toLowerCase();
        if (!/^(ean_reader|ean_8_reader|upc_reader|upc_e_reader)$/.test(name)) return true;
        if (!/^\d+$/.test(value)) return false;
        if (name === 'upc_e_reader') return value.length === 6 || value.length === 8;
        var expectedLength = name === 'ean_reader' ? 13 : name === 'ean_8_reader' ? 8 : 12;
        if (value.length !== expectedLength) return false;
        var sum = 0;
        for (var i = 0; i < value.length - 1; i++) {
            var digit = Number(value.charAt(i));
            var fromRight = value.length - 1 - i;
            sum += fromRight % 2 ? digit * 3 : digit;
        }
        return (10 - (sum % 10)) % 10 === Number(value.charAt(value.length - 1));
    }

    function validCandidate(code, format) {
        var value = normalizeCode(code);
        return value.length >= 3 && value.length <= 80 && /^[\x21-\x7e]+$/.test(value) && checksumOk(value, format) ? value : '';
    }

    function clearResult() {
        resultValue.textContent = 'Chưa có kết quả';
        resultFormat.textContent = '—';
        copyButton.disabled = true;
        lastCode = '';
        productBox.hidden = true;
        productName.textContent = '';
        productState.textContent = '';
    }

    function stopQuagga() {
        if (sharedScanner) return sharedScanner.stop('stop requested');
        return Promise.resolve();
    }

    function finish(message, isError) {
        stopQuagga();
        running = false;
        stopButton.disabled = true;
        startButton.disabled = false;
        if (message) setStatus(message, isError);
    }

    function timeoutLookup() {
        return new Promise(function (resolve) {
            global.setTimeout(function () { resolve({ ok: false, timeout: true }); }, settings.lookupTimeoutMs);
        });
    }

    function lookupProduct(code) {
        var cached = lookupCache[code];
        if (cached && Date.now() - cached.checkedAt < settings.retryTtlMs) return Promise.resolve(cached.result);
        if (cached) delete lookupCache[code];
        if (pendingLookups[code]) return pendingLookups[code];
        var url = 'api/barcode_lookup.php?mode=sales&barcode=' + encodeURIComponent(code);
        var request = Promise.race([
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (response) {
                if (!response.ok) throw new Error('lookup-' + response.status);
                return response.json();
            }),
            timeoutLookup().then(function () { throw new Error('lookup-timeout'); })
        ]).then(function (payload) {
            var product = payload && payload.ok ? payload.product : null;
            /* API có hỗ trợ mã SP theo product_id; experimental chỉ chấp nhận barcode exact. */
            if (product && normalizeCode(product.barcode) !== code) product = null;
            var result = { product: product, unavailable: !product };
            lookupCache[code] = { result: result, checkedAt: Date.now() };
            return result;
        }).catch(function (error) {
            var result = { error: error.message === 'lookup-timeout' ? 'timeout' : 'network' };
            lookupCache[code] = { result: result, checkedAt: Date.now() };
            return result;
        }).finally(function () {
            delete pendingLookups[code];
        });
        pendingLookups[code] = request;
        return request;
    }

    function updateProduct(product, code, format, token) {
        if (token !== session || !running || !product) return false;
        lastCode = code;
        resultValue.textContent = code;
        resultFormat.textContent = formatName(format);
        copyButton.disabled = false;
        productName.textContent = String(product.name || 'Sản phẩm');
        productState.textContent = 'ĐÃ TÌM THẤY SẢN PHẨM · Đã xác minh đúng cửa hàng và sản phẩm đang hoạt động.';
        productBox.hidden = false;
        if (typeof global.salesQuagga2OnVerified === 'function') {
            global.salesQuagga2OnVerified(product, code);
        }
        setStatus('Đã tìm thấy sản phẩm và thêm vào giỏ. Đang tiếp tục quét mã tiếp theo.');
        return true;
    }

    function onDetected(data) {
        if (!running) return;
        var result = data && data.codeResult ? data.codeResult : null;
        var format = result ? String(result.format || '') : '';
        var code = validCandidate(result && result.code, format);
        if (!code) return;
        var now = Date.now();
        var item = candidates[code];
        if (!item) {
            item = candidates[code] = { code: code, format: format, count: 0, firstSeen: now, lastSeen: 0, lastFrame: 0, lastLookupAt: 0, lookupPending: false, lookup: null, product: null, lastShownAt: 0 };
        }
        if (now - item.lastFrame < settings.duplicateFrameMs) return;
        item.lastFrame = now;
        item.lastSeen = now;
        item.count++;
        setStatus('Đang quét liên tục và kiểm tra mã vạch…');
        if (!item.lookupPending && now - item.lastLookupAt >= settings.retryTtlMs) {
            var lookupToken = session;
            item.lookupPending = true;
            item.lastLookupAt = now;
            lookupProduct(code).then(function (lookup) {
                item.lookupPending = false;
                if (lookupToken !== session || !running) return lookup;
                item.lookup = lookup;
                if (lookup.product) {
                    item.product = lookup.product;
                    if (now - item.lastShownAt >= settings.sameResultCooldownMs) {
                        item.lastShownAt = Date.now();
                        updateProduct(lookup.product, code, format, lookupToken);
                    }
                } else if (lookup.error) {
                    setStatus('KHÔNG THỂ KIỂM TRA DATABASE – ĐANG THỬ LẠI');
                } else {
                    setStatus('CHƯA TÌM THẤY SẢN PHẨM – ĐANG TIẾP TỤC QUÉT');
                }
                return lookup;
            });
        }
    }

    function cameraDevices() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return Promise.resolve([]);
        return navigator.mediaDevices.enumerateDevices().then(function (devices) {
            return devices.filter(function (device) { return device.kind === 'videoinput'; });
        });
    }

    function populateCameras() {
        return cameraDevices().then(function (devices) {
            cameraSelect.replaceChildren();
            devices.forEach(function (device, index) {
                var option = document.createElement('option');
                option.value = device.deviceId;
                option.textContent = device.label || ('Camera ' + (index + 1));
                cameraSelect.appendChild(option);
            });
            cameraSelect.hidden = devices.length <= 1;
            return devices;
        }).catch(function () { cameraSelect.hidden = true; return []; });
    }

    function initCamera() {
        var token = ++session;
        sharedScanner.stop('restart requested').then(function () {
            if (token !== session) return;
            running = false;
            candidates = Object.create(null);
            lookupCache = Object.create(null);
            pendingLookups = Object.create(null);
            clearResult();
            setStatus('Đang mở camera và tìm sản phẩm…');
            return sharedScanner.start();
        }).then(function () {
            if (token !== session) return;
            if (!sharedScanner.isRunning()) {
                running = false;
                startButton.disabled = false;
                stopButton.disabled = true;
                return;
            }
            running = true;
            startButton.disabled = true;
            stopButton.disabled = false;
            setStatus('Đang quét liên tục và xác minh sản phẩm…');
            populateCameras();
        });
    }

    function open() {
        modal.classList.add('show');
        clearResult();
        stopButton.disabled = true;
        setStatus('Sẵn sàng. Nhấn “Bắt đầu quét” để tìm sản phẩm.');
        populateCameras().then(function (devices) {
            if (!devices.length) setStatus('Không tìm thấy camera trên thiết bị này.', true);
        });
    }

    function close() {
        session++;
        finish('Camera đã dừng.');
        modal.classList.remove('show');
    }

    sharedScanner = global.Quagga2ExperimentalScanner.create({
        video: sharedVideo,
        cameraSelect: cameraSelect,
        readers: settings.readers,
        onStatus: function (text, isError) { if (!running || isError) setStatus(text, isError); },
        onResult: function (code, format) {
            onDetected({ codeResult: { code: code, format: String(format || '').toLowerCase() } });
        }
    });

    document.getElementById('openQuagga2Experimental').addEventListener('click', open);
    startButton.addEventListener('click', initCamera);
    stopButton.addEventListener('click', function () { session++; finish('Đã dừng camera.'); });
    closeButton.addEventListener('click', close);
    modal.addEventListener('click', function (event) { if (event.target === modal) close(); });
    cameraSelect.addEventListener('change', function () { if (running) { session++; initCamera(); } });
    copyButton.addEventListener('click', function () {
        if (!lastCode || !navigator.clipboard) return;
        navigator.clipboard.writeText(lastCode).then(function () { setStatus('Đã sao chép mã vạch đã xác minh.'); });
    });
    global.addEventListener('pagehide', close);
}(window));
