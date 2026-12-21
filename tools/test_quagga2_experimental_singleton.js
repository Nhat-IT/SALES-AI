/* Kiểm thử mock cho scanner Quagga2 thử nghiệm, không dùng database hoặc camera thật. */
'use strict';

const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync('assets/js/quagga2_experimental_scanner.js', 'utf8');

function assert(condition, message) {
    if (!condition) throw new Error(message);
}

function createHarness() {
    const pending = [];
    const calls = { init: 0, start: 0, stop: 0, activeInit: 0, maxActiveInit: 0, tracks: [] };
    const track = () => {
        const listeners = {};
        return {
            readyState: 'live',
            addEventListener(name, handler) { listeners[name] = handler; },
            removeEventListener(name) { delete listeners[name]; },
            end() { this.readyState = 'ended'; if (listeners.ended) listeners.ended(); },
            getCapabilities() { return {}; }
        };
    };
    const quagga = {
        CameraAccess: { getActiveTrack() { return calls.tracks[calls.tracks.length - 1] || null; } },
        init(config, callback) { calls.init++; calls.activeInit++; calls.maxActiveInit = Math.max(calls.maxActiveInit, calls.activeInit); pending.push({ config, callback }); },
        start() { calls.start++; calls.activeInit = Math.max(0, calls.activeInit - 1); const next = track(); calls.tracks.push(next); },
        stop() { calls.stop++; const current = calls.tracks[calls.tracks.length - 1]; if (current && current.readyState === 'live') current.end(); },
        onDetected() {},
        offDetected() {}
    };
    const context = {
        window: null,
        Quagga: quagga,
        console: { debug() {}, error() {} },
        navigator: { hardwareConcurrency: 4 },
        Date,
        Promise,
        setTimeout,
        clearTimeout
    };
    context.window = context;
    vm.runInNewContext(source, context, { filename: 'quagga2_experimental_scanner.js' });
    const video = () => ({ parentElement: {} });
    const make = () => context.Quagga2ExperimentalScanner.create({ video: video(), onStatus() {}, onResult() {} });
    async function flush() { await Promise.resolve(); await Promise.resolve(); }
    async function resolveInit(index, error) {
        for (let attempt = 0; attempt < 100 && !pending[index]; attempt++) {
            await new Promise(resolve => setImmediate(resolve));
            await flush();
        }
        const item = pending[index];
        assert(item, 'Không có callback init ở vị trí ' + index);
        item.callback(error || null);
        await flush();
    }
    return { calls, pending, make, flush, resolveInit };
}

async function test(name, fn) {
    try { await fn(); return { name, result: 'PASS' }; }
    catch (error) { return { name, result: 'FAIL', error: error.message }; }
}

(async function () {
    const results = [];
    results.push(await test('1. A start, A stop, B start', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make();
        const pa = a.start(); const pb = b.start();
        await h.resolveInit(0); await h.resolveInit(1); await Promise.all([pa, pb]);
        assert(b.isRunning(), 'B không chạy'); assert(h.calls.maxActiveInit === 1, 'init chồng lấn');
    }));
    results.push(await test('2. A stop muộn không dừng B', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make();
        const pa = a.start(); await h.resolveInit(0); await pa;
        const pb = b.start(); await h.resolveInit(1); await pb;
        const stops = h.calls.stop; await a.stop('stale A');
        assert(b.isRunning(), 'B bị dừng bởi A'); assert(h.calls.stop === stops, 'A gọi Quagga.stop');
    }));
    results.push(await test('3. Cùng instance STOP rồi START khi init pending', async () => {
        const h = createHarness(); const a = h.make(); const p1 = a.start();
        await new Promise(resolve => setImmediate(resolve)); await h.flush();
        const p2 = a.stop('user stop'); const p3 = a.start();
        await h.resolveInit(0); await h.resolveInit(1); await Promise.all([p1, p2, p3]);
        assert(a.isRunning(), 'Phiên mới không chạy'); assert(h.calls.init === 2, 'Không tạo init mới');
    }));
    results.push(await test('4. Hai instance START đồng thời không init chồng lấn', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make(); const pa = a.start(); const pb = b.start();
        await h.resolveInit(0); await h.resolveInit(1); await Promise.all([pa, pb]);
        assert(h.calls.maxActiveInit === 1, 'Có init đồng thời'); assert(b.isRunning(), 'B không chạy');
    }));
    results.push(await test('5. Đóng modal khi init pending không có camera mồ côi', async () => {
        const h = createHarness(); const a = h.make(); const p = a.start();
        await new Promise(resolve => setImmediate(resolve)); await h.flush();
        const s = a.stop('close modal');
        await h.resolveInit(0); await Promise.all([p, s]);
        assert(!a.isRunning(), 'Scanner còn chạy'); assert(h.calls.stop >= 1, 'Chưa cleanup');
    }));
    results.push(await test('6. Đổi camera khi init pending chỉ còn phiên hợp lệ', async () => {
        const h = createHarness(); const a = h.make(); const p1 = a.start(); const p2 = a.stop('change camera'); const p3 = a.start();
        await h.resolveInit(0); await Promise.all([p1, p2, p3]);
        assert(a.isRunning(), 'Phiên camera mới không chạy'); assert(h.calls.maxActiveInit === 1, 'init chồng lấn');
    }));
    results.push(await test('7. Stop nhiều lần idempotent', async () => {
        const h = createHarness(); const a = h.make(); await a.stop('one'); await a.stop('two'); await a.stop('three');
        assert(!a.isRunning(), 'Scanner chạy sau nhiều stop');
    }));
    results.push(await test('8. Init lỗi rồi khởi động lại', async () => {
        const h = createHarness(); const a = h.make(); const p1 = a.start(); await h.resolveInit(0, { name: 'NotReadableError' }); await p1;
        const p2 = a.start(); await h.resolveInit(1); await p2;
        assert(a.isRunning(), 'Không phục hồi sau init lỗi'); assert(h.calls.init === 2, 'Không thử init lại');
    }));
    results.push(await test('9. Callback A sau khi B làm owner không tác động B', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make(); const pa = a.start(); const pb = b.start();
        await h.resolveInit(0); await h.resolveInit(1); await Promise.all([pa, pb]);
        assert(b.isRunning(), 'B không chạy');
    }));
    results.push(await test('10. Track A ended không ảnh hưởng B', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make(); const pa = a.start(); await h.resolveInit(0); await pa;
        const trackA = h.calls.tracks[0]; const pb = b.start(); await h.resolveInit(1); await pb; trackA.end(); await h.flush();
        assert(b.isRunning(), 'B bị ảnh hưởng bởi track A');
    }));
    results.push(await test('11. Cleanup stream cũ giữ stream mới', async () => {
        const h = createHarness(); const a = h.make(); const b = h.make(); const pa = a.start(); await h.resolveInit(0); await pa;
        const oldTrack = h.calls.tracks[0]; const pb = b.start(); await h.resolveInit(1); await pb; await a.stop('old cleanup');
        assert(oldTrack.readyState === 'ended', 'Stream cũ chưa được cleanup'); assert(b.isRunning(), 'Stream mới bị dừng');
    }));
    results.push(await test('12. Toàn bộ init được tuần tự hóa', async () => {
        const h = createHarness(); const scanners = [h.make(), h.make(), h.make()]; const promises = scanners.map(scanner => scanner.start());
        for (let i = 0; i < 3; i++) await h.resolveInit(i);
        await Promise.all(promises);
        assert(h.calls.maxActiveInit === 1, 'Có init đồng thời'); assert(h.calls.init === 3, 'Thiếu init tuần tự');
    }));

    console.log(JSON.stringify({ results, summary: { pass: results.filter(x => x.result === 'PASS').length, fail: results.filter(x => x.result === 'FAIL').length } }, null, 2));
    if (results.some(x => x.result === 'FAIL')) process.exitCode = 1;
}());
