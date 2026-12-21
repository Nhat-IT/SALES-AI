/* Adapter scanner nghiệp vụ: dùng trực tiếp controller Quagga2 thử nghiệm. */
(function (global) {
    'use strict';

    var readerNames = {
        code_128: 'code_128_reader',
        code_39: 'code_39_reader',
        code_93: 'code_93_reader',
        codabar: 'codabar_reader',
        ean_13: 'ean_reader',
        ean_8: 'ean_8_reader',
        upc_a: 'upc_reader',
        upc_e: 'upc_e_reader',
        itf: 'i2of5_reader',
        qr_code: 'qr_code_reader'
    };

    var activeScanner = null;

    function readersFor(formats) {
        var list = Array.isArray(formats) && formats.length ? formats : [
            'code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e'
        ];
        return list.map(function (format) {
            return readerNames[String(format).toLowerCase()] || String(format);
        });
    }

    function create(options) {
        options = options || {};
        if (!global.Quagga2ExperimentalScanner || typeof global.Quagga2ExperimentalScanner.create !== 'function') {
            throw new Error('Controller Quagga2 thử nghiệm chưa được nạp.');
        }

        var scanner = global.Quagga2ExperimentalScanner.create({
            video: options.video,
            cameraSelect: options.cameraSelect,
            resolutionSelect: options.resolutionSelect,
            torchButton: options.torchButton,
            readers: readersFor(options.formats),
            onStatus: options.onStatus,
            onResult: options.onResult
        });
        var api = {
            start: function () {
                activeScanner = api;
                return scanner.start();
            },
            stop: function (reason) {
                if (activeScanner === api) activeScanner = null;
                return scanner.stop(reason || 'stop requested');
            },
            isRunning: function () { return scanner.isRunning(); }
        };
        return api;
    }

    function listenWedge(options) {
        options = options || {};
        var buffer = '', first = 0, last = 0;
        var allow = options.allowTarget || function () { return true; };
        document.addEventListener('keydown', function (event) {
            var target = event.target;
            if (event.ctrlKey || event.altKey || event.metaKey ||
                (target && (target.isContentEditable || target.tagName === 'TEXTAREA' ||
                    target.type === 'password' || target.type === 'email')) || !allow(target)) return;
            var now = Date.now();
            if (event.key === 'Enter') {
                if (buffer.length >= (options.minLength || 3) && first &&
                    now - first <= Math.max(120, buffer.length * 50)) {
                    event.preventDefault();
                    event.stopPropagation();
                    options.onCode(buffer);
                }
                buffer = '';
                first = 0;
                return;
            }
            if (event.key.length !== 1) return;
            if (last && now - last > 120) {
                buffer = '';
                first = now;
            }
            if (!first) first = now;
            last = now;
            buffer += event.key;
            if (buffer.length > 128) {
                buffer = '';
                first = 0;
            }
        }, true);
    }

    function attachBarcodeSearchScanner(options) {
        options = options || {};
        var input = document.getElementById(options.inputId);
        var openButton = document.getElementById(options.openButtonId);
        if (!input || !openButton) return;

        var modal = document.createElement('div');
        modal.className = 'barcode-search-scanner-modal';
        modal.hidden = true;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.innerHTML = '<div class="barcode-search-scanner-dialog"><div class="barcode-search-scanner-head"><h3>Quét mã vạch</h3><button type="button" class="secondary-button" data-scanner-close>Đóng</button></div><div class="barcode-search-scanner-stage"><video playsinline muted></video><div class="barcode-search-scanner-frame" aria-hidden="true"></div></div><select aria-label="Chọn camera" data-scanner-camera hidden></select><p class="barcode-search-scanner-status" role="status" aria-live="polite">Sẵn sàng.</p><div class="barcode-search-scanner-actions"><button type="button" class="secondary-button" data-scanner-stop>Dừng camera</button></div></div>';
        document.body.appendChild(modal);

        var message = modal.querySelector('.barcode-search-scanner-status');
        var scanner = create({
            video: modal.querySelector('video'),
            cameraSelect: modal.querySelector('[data-scanner-camera]'),
            formats: options.formats || ['code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_39', 'itf'],
            onStatus: function (text, isError) {
                message.textContent = text;
                message.classList.toggle('barcode-search-scanner-error', !!isError);
            },
            onResult: function (code) {
                input.value = code;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close();
                input.focus();
                return true;
            }
        });

        function close() {
            scanner.stop('close search scanner');
            modal.hidden = true;
        }
        function open() {
            modal.hidden = false;
            message.textContent = 'Đang mở camera…';
            scanner.start();
        }
        openButton.addEventListener('click', open);
        modal.querySelector('[data-scanner-close]').addEventListener('click', close);
        modal.querySelector('[data-scanner-stop]').addEventListener('click', close);
        modal.addEventListener('click', function (event) { if (event.target === modal) close(); });
        global.addEventListener('pagehide', close);
    }

    global.BarcodeScanner = {
        create: create,
        listenWedge: listenWedge,
        attachBarcodeSearchScanner: attachBarcodeSearchScanner
    };
}(window));
