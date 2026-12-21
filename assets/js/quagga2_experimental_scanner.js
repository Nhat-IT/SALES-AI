/* Scanner Quagga2 riêng cho nút thử nghiệm, không dùng cho nghiệp vụ chính. */
(function (global) {
    'use strict';

    var activeOwner = null;
    var lifecycleQueue = Promise.resolve();
    var ownerSequence = 0;

    function enqueue(task) {
        var next = lifecycleQueue.then(task, task);
        lifecycleQueue = next.catch(function () {});
        return next;
    }

    function create(options) {
        options = options || {};
        var video = options.video;
        var cameraSelect = options.cameraSelect;
        var resolutionSelect = options.resolutionSelect;
        var torchButton = options.torchButton;
        var onStatus = options.onStatus || function () {};
        var onResult = options.onResult || function () {};
        var readers = options.readers || ['code_128_reader', 'code_39_reader', 'ean_reader', 'ean_8_reader', 'upc_reader', 'upc_e_reader', 'i2of5_reader'];
        var generation = 0;
        var desiredState = 'STOPPED';
        var state = 'IDLE';
        var running = false;
        var track = null;
        var trackEndedHandler = null;
        var torchSupported = false;
        var torchOn = false;
        var ownerToken = null;
        var sessionId = 0;
        var armedValue = '';
        var rearmTimer = null;
        var rearmAfterMs = Number(options.rearmAfterMs) > 0 ? Number(options.rearmAfterMs) : 700;

        if (!video || !global.Quagga) throw new Error('Quagga2 chưa được nạp cho nút thử nghiệm.');

        function log(event, reason, before, after) {
            try {
                console.debug('[Quagga2Experimental]', {
                    event: event,
                    timestamp: new Date().toISOString(),
                    sessionId: sessionId,
                    reason: reason || '',
                    before: before || state,
                    after: after || state,
                    owner: ownerToken ? ownerToken.id : null,
                    generation: generation
                });
            } catch (error) { /* Log không được ảnh hưởng camera. */ }
        }

        function setState(next, reason) {
            var before = state;
            state = next;
            log('STATE_CHANGED', reason, before, next);
        }

        function isOwner(token) {
            return activeOwner && activeOwner.instance === api && activeOwner.token === token;
        }

        function getTrack() {
            try {
                if (global.Quagga.CameraAccess && typeof global.Quagga.CameraAccess.getActiveTrack === 'function') return global.Quagga.CameraAccess.getActiveTrack();
            } catch (error) { /* CameraAccess tùy phiên bản Quagga2. */ }
            return null;
        }

        function detachTrack() {
            if (track && trackEndedHandler && typeof track.removeEventListener === 'function') track.removeEventListener('ended', trackEndedHandler);
            track = null;
            trackEndedHandler = null;
        }

        function clearRearm() {
            if (rearmTimer !== null) {
                global.clearTimeout(rearmTimer);
                rearmTimer = null;
            }
            armedValue = '';
        }

        function scheduleRearm(value) {
            if (rearmTimer !== null) global.clearTimeout(rearmTimer);
            rearmTimer = global.setTimeout(function () {
                rearmTimer = null;
                if (armedValue === value) armedValue = '';
            }, rearmAfterMs);
        }

        function cleanup(reason, token) {
            if (token && !isOwner(token)) return;
            if (activeOwner && activeOwner.instance === api && (!token || activeOwner.token === token)) activeOwner = null;
            clearRearm();
            detachTrack();
            try { global.Quagga.offDetected(onDetected); } catch (error) { /* Chưa có listener. */ }
            try { global.Quagga.stop(); } catch (error) { /* Chưa khởi động. */ }
            video.srcObject = null;
            running = false;
            ownerToken = null;
            setState('IDLE', reason || 'cleanup');
            log('CLEANUP_EXECUTED', reason || 'cleanup', 'STOPPING', state);
        }

        function handleTrackEnded(token) {
            if (!isOwner(token) || desiredState !== 'STARTED' || state !== 'RUNNING') return;
            setState('ERROR', 'camera track ended');
            running = false;
            onStatus('Camera đã kết thúc và không thể tiếp tục quét.', true);
            enqueue(function () {
                if (isOwner(token)) cleanup('track ended', token);
            });
        }

        function setupTrack(token) {
            track = getTrack();
            torchSupported = false;
            torchOn = false;
            if (!track) return;
            log('CAMERA_TRACK_STARTED', 'Quagga active track', state, state);
            if (torchButton && typeof track.getCapabilities === 'function') {
                try { torchSupported = !!(track.getCapabilities() || {}).torch; } catch (error) { torchSupported = false; }
                torchButton.hidden = !torchSupported;
                torchButton.setAttribute('aria-pressed', 'false');
            }
            if (typeof track.addEventListener === 'function') {
                trackEndedHandler = function () { handleTrackEnded(token); };
                track.addEventListener('ended', trackEndedHandler, { once: true });
            }
        }

        function onDetected(data) {
            if (!running || desiredState !== 'STARTED' || !isOwner(ownerToken)) return;
            var result = data && data.codeResult;
            if (!result || !result.code) return;
            var value = String(result.code).trim();
            if (!value || value.length < 3 || value.length > 80 || /\s/.test(value)) return;
            if (value === armedValue) {
                scheduleRearm(value);
                return;
            }
            armedValue = value;
            scheduleRearm(value);
            try { onResult(value, String(result.format || '').toUpperCase()); } catch (error) { onStatus('Đã nhận diện mã nhưng lỗi giao diện không làm dừng camera.'); }
        }

        function start() {
            desiredState = 'STARTED';
            var requestGeneration = ++generation;
            sessionId++;
            log('START_REQUESTED', 'caller', state, 'INITIALIZING');
            return enqueue(function () {
                if (desiredState !== 'STARTED' || requestGeneration !== generation) return;
                if (activeOwner && activeOwner.instance !== api) {
                    activeOwner.instance._release('ownership transfer');
                }
                var token = { id: ++ownerSequence, generation: requestGeneration };
                ownerToken = token;
                activeOwner = { instance: api, token: token };
                setState('INITIALIZING', 'Quagga.init');
                onStatus('Đang mở camera…');
                return new Promise(function (resolve) {
                    log('QUAGGA_INIT_STARTED', 'lifecycle queue', state, state);
                    var width = resolutionSelect && resolutionSelect.value === '640' ? 640 : resolutionSelect && resolutionSelect.value === '1920' ? 1920 : 1280;
                    var height = width === 640 ? 480 : 720;
                    global.Quagga.init({
                        inputStream: { name: 'SalesAIQuagga2Experimental', type: 'LiveStream', target: video.parentElement, constraints: { video: { deviceId: cameraSelect && cameraSelect.value ? { exact: cameraSelect.value } : undefined, facingMode: cameraSelect && cameraSelect.value ? undefined : { ideal: 'environment' }, width: { ideal: width }, height: { ideal: height }, frameRate: { ideal: 24 } }, audio: false }, area: { top: '15%', right: '5%', left: '5%', bottom: '15%' } },
                        locator: { patchSize: 'medium', halfSample: true },
                        numOfWorkers: Math.max(1, Math.min(4, (navigator.hardwareConcurrency || 2) - 1)),
                        frequency: 10,
                        decoder: { readers: readers, multiple: false },
                        locate: true
                    }, function (error) {
                        log('QUAGGA_INIT_COMPLETED', error ? 'error' : 'success', state, state);
                        if (!isOwner(token) || desiredState !== 'STARTED' || requestGeneration !== generation) {
                            if (isOwner(token)) cleanup('obsolete init', token);
                            resolve();
                            return;
                        }
                        if (error) {
                            setState('ERROR', 'Quagga.init failed');
                            onStatus('Không thể mở camera: ' + (error.name || 'lỗi không xác định'), true);
                            cleanup('init error', token);
                            resolve();
                            return;
                        }
                        try {
                            global.Quagga.onDetected(onDetected);
                            log('QUAGGA_START_REQUESTED', 'init completed', state, state);
                            global.Quagga.start();
                            running = true;
                            setState('RUNNING', 'Quagga.start completed');
                            log('QUAGGA_START_COMPLETED', 'success', 'INITIALIZING', state);
                            setupTrack(token);
                            onStatus('Đang quét liên tục…');
                        } catch (startError) {
                            setState('ERROR', 'Quagga.start failed');
                            onStatus('Không thể bắt đầu camera: ' + (startError.name || 'lỗi không xác định'), true);
                            cleanup('start error', token);
                        }
                        resolve();
                    });
                });
            });
        }

        function release(reason) {
            if (activeOwner && activeOwner.instance === api) {
                setState('STOPPING', reason || 'release');
                cleanup(reason || 'release', activeOwner.token);
            } else {
                running = false;
                ownerToken = null;
                setState('IDLE', reason || 'stale release');
            }
        }

        function stop(reason) {
            desiredState = 'STOPPED';
            generation++;
            log('STOP_REQUESTED', reason || 'caller', state, 'STOPPING');
            return enqueue(function () { release(reason || 'stop'); });
        }

        if (torchButton) torchButton.addEventListener('click', function () {
            if (!torchSupported || !track || typeof track.applyConstraints !== 'function') return;
            torchOn = !torchOn;
            track.applyConstraints({ advanced: [{ torch: torchOn }] }).then(function () {
                torchButton.setAttribute('aria-pressed', torchOn ? 'true' : 'false');
            }).catch(function () {
                torchOn = false;
                torchButton.setAttribute('aria-pressed', 'false');
                onStatus('Không thể bật đèn flash trên camera này.', true);
            });
        });

        var api = {
            start: start,
            stop: stop,
            isRunning: function () { return running && state === 'RUNNING'; },
            getDiagnostics: function () { return { state: state, desiredState: desiredState, generation: generation, sessionId: sessionId, owner: activeOwner && activeOwner.instance === api }; },
            _release: function (reason) { release(reason); },
            _requestStop: function (reason) { return stop(reason); }
        };
        return api;
    }

    global.Quagga2ExperimentalScanner = { create: create };
}(window));
