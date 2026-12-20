const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/barcode_scanner.js'), 'utf8');
const tick = () => new Promise(resolve => setImmediate(resolve));
function setup(config = {}) {
    const events = [], timers = [], streams = [], calls = [], hints = [];
    const select = { value: '', hidden: false, children: [], addEventListener(name, fn) { this.change = fn; },
        get firstChild() { return this.children[0]; }, removeChild() { this.children.shift(); },
        appendChild(option) { this.children.push(option); if (!this.value) this.value = option.value; } };
    const video = { style: {}, srcObject: null, videoWidth: 640, videoHeight: 480, readyState: 4, setAttribute() {}, play: config.play || (() => Promise.resolve()) };
    function makeStream(id) { const track = { stopped: false, stop() { this.stopped = true; }, getSettings() { return { deviceId: id }; } }; const s = { track, getTracks: () => [track], getVideoTracks: () => [track] }; streams.push(s); return s; }
    const mediaDevices = { getUserMedia: c => { calls.push(c); return config.getUserMedia ? config.getUserMedia(makeStream) : Promise.resolve(makeStream('rear')); }, enumerateDevices: () => Promise.resolve(config.devices || [{ kind: 'videoinput', deviceId: 'rear', label: 'Rear' }]) };
    class NotFound extends Error {} class Checksum extends Error {} class Format extends Error {}
    const ZXing = { BarcodeFormat: { EAN_13: 1, QR_CODE: 2, CODE_128: 3 }, DecodeHintType: { POSSIBLE_FORMATS: 1 }, NotFoundException: NotFound, ChecksumException: Checksum, FormatException: Format,
        BrowserMultiFormatReader: class { constructor(h) { hints.push(h); } decode() { if (config.decodeError) throw config.decodeError; if (!config.zxingResult) throw new NotFound(); return { getText: () => config.zxingResult }; } } };
    const window = { isSecureContext: config.secure !== false, ZXing };
    if (config.native) window.BarcodeDetector = class { static async getSupportedFormats() { return config.native; } constructor(o) { events.push(['native', o.formats]); } async detect() { if (config.nativeError) throw Error('bad'); return config.nativeResult ? [{ rawValue: config.nativeResult }] : []; } };
    const context = { window, navigator: { mediaDevices }, document: { createElement: () => ({ getContext: () => null, width: 0, height: 0 }) }, Map, setTimeout: fn => { timers.push(fn); return timers.length; }, clearTimeout() {} };
    vm.runInNewContext(source, context);
    const scanner = window.BarcodeScanner.create({ video, cameraSelect: select, formats: config.formats || ['ean_13'], confirmReads: config.confirmReads || 1, onStatus: s => events.push(['status', s]), onResult: value => { events.push(['result', value]); return config.accept; } });
    return { scanner, select, video, events, streams, calls, hints, timers, makeStream };
}
(async () => {
    let s = setup({ native: ['ean_13'], nativeResult: '123', accept: true });
    await s.scanner.start(); await tick(); assert.deepStrictEqual(s.events.find(x => x[0] === 'result'), ['result', '123']); assert(s.streams[0].track.stopped); assert.strictEqual(s.video.srcObject, null); assert.strictEqual(s.hints.length, 1);
    s = setup({ formats: ['ean_13', 'code_128'], zxingResult: 'DM26S02P00210', accept: true });
    await s.scanner.start(); await tick(); assert.deepStrictEqual(Array.from(s.hints[0].get(1)), [3, 1]); assert.deepStrictEqual(s.events.find(x => x[0] === 'result'), ['result', 'DM26S02P00210']);
    s = setup({ native: ['ean_13'], formats: ['ean_13', 'qr_code'], zxingResult: 'qr01', accept: true });
    await s.scanner.start(); await tick(); assert.deepStrictEqual(Array.from(s.hints[0].get(1)), [1, 2]); assert(s.streams[0].track.stopped);
    s = setup({ formats: ['ean_13'] }); await s.scanner.start(); await tick(); assert.deepStrictEqual(Array.from(s.hints[0].get(1)), [1]); assert(s.select.hidden); s.scanner.stop(); assert(s.streams[0].track.stopped);
    let resolve; s = setup({ getUserMedia: make => new Promise(r => { resolve = () => r(make('rear')); }) });
    const a = s.scanner.start(), b = s.scanner.start(); assert.strictEqual(a, b); await tick(); s.scanner.stop(); resolve(); await a; assert(s.streams[0].track.stopped); assert.strictEqual(s.video.srcObject, null);
    s = setup({ devices: [{kind:'videoinput', deviceId:'rear'}, {kind:'videoinput', deviceId:'front'}] }); await s.scanner.start(); await tick(); assert(!s.select.hidden); s.select.value = 'front'; s.select.change(); await tick(); await tick(); assert(s.streams[0].track.stopped); assert.strictEqual(s.calls[1].video.deviceId.exact, 'front'); s.scanner.stop();
    s = setup({ secure: false }); await s.scanner.start(); await s.scanner.start(); assert.strictEqual(s.events.filter(x => x[0] === 'status').length, 2); assert.strictEqual(s.calls.length, 0);
    s = setup({ native: ['ean_13'], nativeError: true, zxingResult: 'fallback', accept: true }); await s.scanner.start(); await tick(); assert(s.streams[0].track.stopped); assert.deepStrictEqual(s.events.find(x => x[0] === 'result'), ['result', 'fallback']); assert.strictEqual(s.hints.length, 1);
    s = setup({ native: ['ean_13'], nativeError: true, decodeError: new Error('broken') }); await s.scanner.start(); await tick(); assert(!s.streams[0].track.stopped); s.scanner.stop(); assert(s.streams[0].track.stopped);
    s = setup({ getUserMedia: () => Promise.reject(Object.assign(new Error('busy'), { name: 'NotReadableError' })) }); await s.scanner.start(); assert(s.events.some(x => x[1].includes('đang bận')));
    s = setup(); await s.scanner.start(); assert.strictEqual(s.calls[0].video.facingMode.ideal, 'environment'); s.scanner.stop();
    s = setup({ formats: ['unknown'] }); await s.scanner.start(); assert.strictEqual(s.calls.length, 0); assert(s.events.some(x => x[1].includes('không được hỗ trợ')));
    console.log('Scanner mock tests passed (native, fallback, formats, cancellation, selection, security, decoder errors).');
})().catch(error => { console.error(error); process.exitCode = 1; });
