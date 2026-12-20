(() => {
    'use strict';
    const rows = [...document.querySelectorAll('.barcode-row')];
    const search = document.getElementById('barcodeSearch');
    const category = document.getElementById('categoryFilter');
    const status = document.getElementById('statusFilter');
    const barcodeFilter = document.getElementById('barcodeFilter');
    const notice = document.getElementById('barcodeNotice');
    const master = document.getElementById('selectAllPage');
    const selected = new Set();
    const allowedPageSizes = [10, 20, 50, 100];
    const pageSizeSelect = document.getElementById('pageSize');
    function parsePageSize(value) {
        const n = parseInt(value, 10);
        return allowedPageSizes.includes(n) ? n : 20;
    }
    let perPage = parsePageSize(pageSizeSelect.value);
    pageSizeSelect.value = String(perPage);
    let page = 1;
    let currentMatches = [];
    function showNotice(text) { notice.textContent = text; notice.hidden = !text; }
    function rowId(row) { return String(row.dataset.id); }
    function checkboxOf(row) { return row.querySelector('.barcode-select'); }
    function pageRows() {
        const start = (page - 1) * perPage;
        return currentMatches.slice(start, start + perPage);
    }
    function selectableOnPage() {
        return pageRows().filter(row => !checkboxOf(row).disabled);
    }
    function updateSelectedUi() {
        const n = selected.size;
        document.getElementById('selectedCount').textContent = n;
        document.getElementById('selectedHint').textContent = 'Đã chọn ' + n + ' sản phẩm';
        const list = selectableOnPage();
        if (!list.length) {
            master.checked = false;
            master.indeterminate = false;
            master.disabled = true;
            return;
        }
        master.disabled = false;
        const chosen = list.filter(row => selected.has(rowId(row))).length;
        master.checked = chosen === list.length;
        master.indeterminate = chosen > 0 && chosen < list.length;
    }
    function syncPageCheckboxes() {
        pageRows().forEach(row => {
            const box = checkboxOf(row);
            if (!box.disabled) box.checked = selected.has(rowId(row));
        });
        updateSelectedUi();
    }
    function pageItems(current, total) {
        if (total <= 1) return [];
        if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
        const keep = new Set([1, total, current - 2, current - 1, current, current + 1, current + 2]);
        const nums = [...keep].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
        const out = [];
        for (let i = 0; i < nums.length; i++) {
            if (i && nums[i] - nums[i - 1] > 1) out.push('...');
            out.push(nums[i]);
        }
        return out;
    }
    function renderPager(pages) {
        const wrap = document.getElementById('pageButtons');
        wrap.replaceChildren();
        const prev = document.createElement('button');
        prev.type = 'button';
        prev.textContent = '‹';
        prev.setAttribute('aria-label', 'Trang trước');
        prev.disabled = page === 1;
        prev.addEventListener('click', () => { if (page > 1) { page--; render(); } });
        wrap.append(prev);
        pageItems(page, pages).forEach(item => {
            if (item === '...') {
                const ellipsis = document.createElement('span');
                ellipsis.className = 'pagination-ellipsis';
                ellipsis.textContent = '…';
                ellipsis.setAttribute('aria-hidden', 'true');
                wrap.append(ellipsis);
                return;
            }
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = String(item);
            if (item === page) {
                btn.className = 'current-page';
                btn.setAttribute('aria-current', 'page');
            }
            btn.addEventListener('click', () => { page = item; render(); });
            wrap.append(btn);
        });
        const next = document.createElement('button');
        next.type = 'button';
        next.textContent = '›';
        next.setAttribute('aria-label', 'Trang sau');
        next.disabled = page === pages;
        next.addEventListener('click', () => { if (page < pages) { page++; render(); } });
        wrap.append(next);
    }
    function render() {
        const term = search.value.trim().toLocaleLowerCase();
        currentMatches = rows.filter(row => {
            const d = row.dataset;
            return (!term || [d.id, d.name, d.barcode, d.category, d.status === '1' ? 'Đang kinh doanh' : 'Ngừng kinh doanh'].some(value => value.toLocaleLowerCase().includes(term))) &&
                (!category.value || d.category === category.value) && (!status.value || d.status === status.value) &&
                (!barcodeFilter.value || (barcodeFilter.value === 'present' ? !!d.barcode : !d.barcode));
        });
        const pages = Math.max(1, Math.ceil(currentMatches.length / perPage));
        page = Math.min(page, pages);
        rows.forEach(row => { row.hidden = true; });
        pageRows().forEach(row => { row.hidden = false; });
        document.getElementById('pageInfo').textContent = `${currentMatches.length} sản phẩm · Trang ${page}/${pages}`;
        renderPager(pages);
        syncPageCheckboxes();
    }
    [search, category, status, barcodeFilter].forEach(input => input.addEventListener('input', () => { page = 1; render(); }));
    pageSizeSelect.addEventListener('change', () => {
        perPage = parsePageSize(pageSizeSelect.value);
        pageSizeSelect.value = String(perPage);
        page = 1;
        render();
    });
    rows.forEach(row => {
        const thumbnail = row.querySelector('.barcode-thumbnail');
        if (thumbnail) {
            try { barcode(thumbnail, row.dataset.barcode); }
            catch (_) { thumbnail.hidden = true; row.querySelector('.barcode-invalid').hidden = false; }
        }
        const checkbox = checkboxOf(row);
        checkbox.addEventListener('change', () => {
            const id = rowId(row);
            if (checkbox.checked) selected.add(id);
            else selected.delete(id);
            updateSelectedUi();
        });
        row.querySelector('.barcode-preview')?.addEventListener('click', () => preview(row));
        row.querySelector('.barcode-print')?.addEventListener('click', () => printRows([row]));
    });
    function setPageSelection(on) {
        selectableOnPage().forEach(row => {
            const id = rowId(row);
            const box = checkboxOf(row);
            box.checked = on;
            if (on) selected.add(id);
            else selected.delete(id);
        });
        updateSelectedUi();
    }
    document.getElementById('selectPageAll').addEventListener('click', () => setPageSelection(true));
    document.getElementById('clearPageAll').addEventListener('click', () => setPageSelection(false));
    master.addEventListener('change', () => setPageSelection(master.checked));
    function barcode(canvas, value) {
        // CODE128 accepts ASCII control and printable characters, not Unicode or empty values.
        if (!value || !/^[\x00-\x7f]+$/.test(value)) throw new Error('Mã vạch không hợp lệ cho Code128.');
        let valid = true;
        JsBarcode(canvas, value, { format: 'CODE128', width: 3, height: 90, margin: 16, background: '#ffffff', lineColor: '#000000', displayValue: true, fontSize: 16, textMargin: 6, valid: result => { valid = result; } });
        if (!valid) throw new Error('Mã vạch không hợp lệ cho Code128.');
    }
    function preview(row) {
        const dialog = document.getElementById('previewDialog');
        const canvas = document.getElementById('previewCanvas');
        const error = document.getElementById('previewError');
        const download = document.getElementById('downloadPng');
        document.getElementById('previewName').textContent = row.dataset.name;
        document.getElementById('previewDetails').textContent = `Mã sản phẩm: ${row.dataset.id} · Mã vạch: ${row.dataset.barcode}`;
        canvas.hidden = true; download.hidden = true; error.textContent = '';
        try { barcode(canvas, row.dataset.barcode); canvas.hidden = false; download.href = canvas.toDataURL('image/png'); download.download = 'barcode_' + row.dataset.barcode.replace(/[^a-zA-Z0-9_-]/g, '_') + '.png'; download.hidden = false; }
        catch (_) { error.textContent = 'Mã vạch hiện có không hợp lệ cho Code128, không thể xem hoặc in.'; }
        dialog.showModal();
    }
    const previewDialog = document.getElementById('previewDialog');
    previewDialog.addEventListener('cancel', event => event.preventDefault());
    document.getElementById('closePreview').addEventListener('click', () => previewDialog.close());
    function printRows(items) {
        if (!items.length) { showNotice('Chọn ít nhất một sản phẩm có mã vạch để in.'); return; }
        const area = document.getElementById('printArea');
        area.replaceChildren();
        const invalid = [];
        items.forEach(row => {
            const label = document.createElement('div'); label.className = 'barcode-label';
            const name = document.createElement('div'); name.textContent = row.dataset.name;
            const canvas = document.createElement('canvas');
            try { barcode(canvas, row.dataset.barcode); label.append(name, canvas); area.append(label); }
            catch (_) { invalid.push(`${row.dataset.id} (${row.dataset.name})`); }
        });
        if (invalid.length) { area.replaceChildren(); showNotice('Mã vạch không hợp lệ cho Code128, không thể in: ' + invalid.join(', ')); return; }
        showNotice(''); window.print();
    }
    document.getElementById('printSelected').addEventListener('click', () => {
        const items = rows.filter(row => selected.has(rowId(row)));
        printRows(items);
    });
    render();
})();
