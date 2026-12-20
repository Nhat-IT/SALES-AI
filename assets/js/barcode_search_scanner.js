/* Camera barcode input for an existing product search field. */
(function (global) {
    'use strict';

    global.attachBarcodeSearchScanner = function (options) {
        var input = document.getElementById(options.inputId);
        var openButton = document.getElementById(options.openButtonId);
        if (!input || !openButton || !global.BarcodeScanner) return;

        var modal = document.createElement('div');
        modal.className = 'barcode-search-scanner-modal';
        modal.hidden = true;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', options.inputId + 'ScannerTitle');
        modal.innerHTML = '<div class="barcode-search-scanner-dialog">' +
            '<div class="barcode-search-scanner-head"><h3 id="' + options.inputId + 'ScannerTitle">Quét mã vạch</h3>' +
            '<button type="button" class="secondary-button" data-scanner-close>Đóng</button></div>' +
            '<div class="barcode-search-scanner-stage"><video playsinline muted></video><div class="barcode-search-scanner-frame" aria-hidden="true"></div></div>' +
            '<select aria-label="Chọn camera" data-scanner-camera hidden></select>' +
            '<p class="barcode-search-scanner-status" role="status" aria-live="polite">Đưa mã vạch vào khung xanh.</p>' +
            '<div class="barcode-search-scanner-actions"><button type="button" class="secondary-button" data-scanner-stop>Dừng camera</button></div>' +
            '</div>';
        document.body.appendChild(modal);

        var video = modal.querySelector('video');
        var camera = modal.querySelector('[data-scanner-camera]');
        var status = modal.querySelector('.barcode-search-scanner-status');
        var scanner = global.BarcodeScanner.create({
            video: video,
            cameraSelect: camera,
            formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code'],
            onStatus: function (text) { status.textContent = text; },
            onResult: function (code) {
                input.value = code;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = 'Đã nhận mã vạch.';
                close();
                input.focus();
                return true;
            }
        });

        function close() {
            scanner.stop();
            modal.hidden = true;
        }
        function open() {
            modal.hidden = false;
            status.textContent = 'Đang mở camera… Cho phép quyền camera nếu trình duyệt hỏi.';
            scanner.start();
        }

        openButton.addEventListener('click', open);
        modal.querySelector('[data-scanner-close]').addEventListener('click', close);
        modal.querySelector('[data-scanner-stop]').addEventListener('click', close);
        modal.addEventListener('click', function (event) { if (event.target === modal) close(); });
        window.addEventListener('pagehide', close);
    };
}(window));
