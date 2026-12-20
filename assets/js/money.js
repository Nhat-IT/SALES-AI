/* Shared Vietnamese money format/parse. Database still stores numeric values. */
(function (global) {
  'use strict';

  function strip(raw) {
    return String(raw ?? '').replace(/[\s đĐ₫]/g, '');
  }

  function parse(raw) {
    var s = strip(raw);
    if (s === '') return NaN;
    if (!/^[0-9.,]+$/.test(s)) return NaN;
    var lastComma = s.lastIndexOf(',');
    var lastDot = s.lastIndexOf('.');
    if (lastComma !== -1 && lastDot !== -1) {
      if (lastComma > lastDot) s = s.replace(/\./g, '').replace(',', '.');
      else s = s.replace(/,/g, '');
    } else if (lastComma !== -1) {
      s = s.replace(/\./g, '').replace(',', '.');
    } else if (lastDot !== -1) {
      if (/^\d{1,3}(\.\d{3})+$/.test(s)) s = s.replace(/\./g, '');
      else if (!/^\d+\.\d{1,4}$/.test(s)) return NaN;
    }
    var n = Number(s);
    return Number.isFinite(n) && n >= 0 ? n : NaN;
  }

  function isEn() {
    return (global.SALES_LOCALE || document.documentElement.lang || 'vi') === 'en';
  }

  function format(value) {
    var n = typeof value === 'number' ? value : parse(value);
    if (!Number.isFinite(n)) return '';
    var negative = n < 0;
    n = Math.abs(n);
    var rounded = Math.round(n * 10000) / 10000;
    var intPart = Math.floor(rounded + 1e-9);
    var frac = Math.round((rounded - intPart) * 10000);
    var grouped = String(intPart).replace(/\B(?=(\d{3})+(?!\d))/g, isEn() ? ',' : '.');
    var text = grouped;
    if (frac > 0) {
      var dec = String(frac).padStart(4, '0').replace(/0+$/, '');
      text += (isEn() ? '.' : ',') + dec;
    }
    return (negative ? '-' : '') + text;
  }

  function formatWithUnit(value) {
    var t = format(value);
    var unit = isEn() ? ' VND' : ' đ';
    return t === '' ? '0' + unit : t + unit;
  }

  function countSignificant(str, pos) {
    var slice = str.slice(0, pos);
    var n = 0;
    for (var i = 0; i < slice.length; i++) {
      if (/[\d,]/.test(slice[i])) n++;
    }
    return n;
  }

  function setBySignificant(input, count) {
    var v = input.value;
    if (count <= 0) { input.setSelectionRange(0, 0); return; }
    var seen = 0;
    for (var i = 0; i < v.length; i++) {
      if (/[\d,]/.test(v[i])) seen++;
      if (seen >= count) { input.setSelectionRange(i + 1, i + 1); return; }
    }
    input.setSelectionRange(v.length, v.length);
  }

  function liveMask(raw) {
    var en = isEn();
    var s = String(raw ?? '').replace(en ? /[^\d.]/g : /[^\d,]/g, '');
    var sep = en ? '.' : ',';
    var comma = s.indexOf(sep);
    var intPart, decPart;
    if (comma >= 0) {
      intPart = s.slice(0, comma).replace(/[.,]/g, '');
      decPart = s.slice(comma + 1).replace(/\D/g, '').slice(0, 4);
    } else {
      intPart = s.replace(/[.,]/g, '');
      decPart = null;
    }
    intPart = intPart.replace(/^0+(?=\d)/, '');
    var grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, en ? ',' : '.');
    return decPart !== null ? grouped + sep + decPart : grouped;
  }

  function bind(input) {
    if (!input || input.dataset.moneyBound === '1') return;
    input.dataset.moneyBound = '1';
    input.setAttribute('inputmode', 'decimal');
    input.setAttribute('autocomplete', 'off');
    if (input.type === 'number') input.type = 'text';
    if (input.value !== '') {
      var initial = parse(input.value);
      if (Number.isFinite(initial)) input.value = format(initial);
    }
    input.addEventListener('input', function () {
      var start = input.selectionStart || 0;
      var sig = countSignificant(input.value, start);
      var next = liveMask(input.value);
      if (next === input.value) return;
      input.value = next;
      setBySignificant(input, sig);
    });
    input.addEventListener('blur', function () {
      var n = parse(input.value);
      if (input.value.trim() === '') return;
      if (!Number.isFinite(n)) { input.value = ''; return; }
      input.value = format(n);
    });
    input.addEventListener('paste', function (e) {
      var text = (e.clipboardData || global.clipboardData).getData('text');
      if (!text) return;
      e.preventDefault();
      var n = parse(text);
      input.value = Number.isFinite(n) ? format(n) : liveMask(text);
    });
  }

  function numericString(input) {
    var n = parse(input.value);
    if (!Number.isFinite(n)) return '';
    if (Math.abs(n - Math.round(n)) < 1e-9) return String(Math.round(n));
    return String(Math.round(n * 10000) / 10000);
  }

  function bindAll(root) {
    (root || document).querySelectorAll('[data-money]').forEach(bind);
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    form.querySelectorAll('[data-money]').forEach(function (input) {
      var n = numericString(input);
      if (n !== '') input.value = n;
    });
  }, true);

  document.addEventListener('DOMContentLoaded', function () { bindAll(document); });

  global.SalesMoney = {
    parse: parse,
    format: format,
    formatWithUnit: formatWithUnit,
    bind: bind,
    bindAll: bindAll,
    numericString: numericString
  };
}(window));
