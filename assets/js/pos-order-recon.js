/**
 * CÔNG CỤ ĐỐI SOÁT LỆCH TIỀN NHANH — trang Đơn hàng (pos-orders).
 *
 * Hai phần mềm chạy song song, cuối ngày tổng tiền lệch mà không biết lệch ở
 * đơn nào. Công cụ này lấy ĐÚNG những đơn đang hiện trên trang Đơn hàng (khoảng
 * ngày + mọi ô lọc đang chọn, ví dụ Thanh toán = Tiền mặt) rồi so với file Excel
 * xuất từ HTsoft (BCAD136 - Báo cáo thu tiền bán hàng), chỉ ra chỗ chênh.
 *
 * MÃ PHIẾU HAI BÊN KHÔNG PHẢI LÚC NÀO CŨNG TRÙNG (shop chế độ mã BTsoft ra
 * BTAA0000…, HTsoft ra 18009AA…), nên ghép theo thứ tự chắc dần → lỏng dần:
 *
 *   1. Trùng mã       — "Số phiếu bán hàng" = mã đơn, hoặc = mã HTsoft đã đẩy
 *   2. Cùng ngày + cùng tiền + cùng tên khách
 *   3. Cùng ngày + cùng tiền (khác tên — vẫn coi là khớp, có ghi chú)
 *   4. Cùng ngày + cùng tên khách, KHÁC tiền  → LỆCH TIỀN
 *   5. Cùng tiền + cùng tên khách, KHÁC ngày  → khớp, ghi chú lệch ngày
 *
 * Còn lại là "chỉ có ở BTsoft" / "chỉ có ở HTsoft". Luôn đúng đẳng thức:
 *   chênh tổng = Σ lệch tiền + Σ chỉ BTsoft − Σ chỉ HTsoft
 *
 * Chỉ ĐỌC và so sánh trên trình duyệt — không ghi gì, không gửi file đi đâu.
 * Mọi CSS bó trong #tgs-odr-modal.
 *
 * Gọi: window.TGSOrderRecon.open({ refresh, describe, openOrder })
 */
(function () {
  'use strict';

  var XLSX_URL = 'https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js';
  var ctx = null;
  var workbook = null;
  var lastResult = null;
  var modal = null;

  var FIELDS = [
    { key: 'sale', label: 'Số phiếu bán hàng', re: /so ?phieu ?ban/ },
    { key: 'receipt', label: 'Số phiếu thu tiền', re: /so ?phieu ?thu/ },
    { key: 'date', label: 'Ngày thu tiền', re: /ngay ?thu/, re2: /ngay ?phieu ?ban|^ngay/ },
    { key: 'customer', label: 'Tên khách hàng', re: /ten ?khach/ },
    { key: 'total', label: 'Tổng tiền', re: /^tong ?tien/ },
    { key: 'paid', label: 'Số tiền đã thanh toán', re: /da ?thanh ?toan|da ?thu/ },
  ];

  function norm(value) {
    return String(value == null ? '' : value)
      .normalize('NFD').replace(/[̀-ͯ]/g, '')
      .replace(/đ/g, 'd').replace(/Đ/g, 'D')
      .toLowerCase().replace(/\s+/g, ' ').trim();
  }

  function esc(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function money(n) {
    return Math.round(Number(n) || 0).toLocaleString('vi-VN') + 'đ';
  }

  function signed(n) {
    var v = Math.round(Number(n) || 0);
    return (v > 0 ? '+' : '') + v.toLocaleString('vi-VN') + 'đ';
  }

  function toNum(v) {
    if (typeof v === 'number') return isFinite(v) ? v : 0;
    var s = String(v == null ? '' : v).replace(/[^\d,.\-]/g, '').trim();
    if (!s) return 0;
    if (s.indexOf('.') !== -1 && s.indexOf(',') !== -1) {
      // 1.234,5 (VN) hoặc 1,234.5 (US): dấu đứng SAU là dấu thập phân
      s = s.lastIndexOf(',') > s.lastIndexOf('.') ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
    } else if (/^-?\d{1,3}([.,]\d{3})+$/.test(s)) {
      s = s.replace(/[.,]/g, '');
    } else if (s.indexOf(',') !== -1) {
      s = s.replace(',', '.');
    }
    var n = Number(s);
    return isFinite(n) ? n : 0;
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  /*
   * Ngày trong file HTsoft → 'YYYY-MM-DD'.
   * Ô ngày thật của Excel là SỐ SERIAL: đổi bằng phép tính thuần theo UTC, không
   * qua Date giờ địa phương (múi giờ VN lịch sử lệch 7:06:40 làm ngày tụt 1).
   * Ô dạng chữ: HTsoft xuất dd/mm/yyyy.
   */
  function toDay(v) {
    if (v instanceof Date && !isNaN(v)) {
      return v.getFullYear() + '-' + pad(v.getMonth() + 1) + '-' + pad(v.getDate());
    }
    if (typeof v === 'number' && v > 20000 && v < 80000) {
      var d = new Date(Math.round((Math.floor(v) - 25569) * 86400000));
      return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate());
    }
    var s = String(v == null ? '' : v).trim();
    var m = s.match(/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/);
    if (m) return m[1] + '-' + pad(+m[2]) + '-' + pad(+m[3]);
    m = s.match(/(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})/);
    if (m) return (m[3].length === 2 ? '20' + m[3] : m[3]) + '-' + pad(+m[2]) + '-' + pad(+m[1]);
    return '';
  }

  function dayVn(day) {
    var m = String(day || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? m[3] + '/' + m[2] + '/' + m[1] : (day || '—');
  }

  // "Khách lẻ" bên mình = "Bán cho người tiêu dùng" / KL bên HTsoft
  function isAnon(name) {
    var n = norm(name);
    return n === '' || n === 'kl' || n === 'khach le' || n.indexOf('ban cho nguoi tieu dung') === 0;
  }

  function sameName(a, b) {
    var aa = isAnon(a), bb = isAnon(b);
    if (aa || bb) return aa && bb;
    var x = norm(a), y = norm(b);
    return x === y || (x.length >= 4 && y.indexOf(x) !== -1) || (y.length >= 4 && x.indexOf(y) !== -1);
  }

  function codeKey(v) { return String(v == null ? '' : v).toUpperCase().replace(/\s+/g, ''); }

  /* ───────────────────────── modal ───────────────────────── */

  function buildModal() {
    if (modal) return modal;
    var style = document.createElement('style');
    style.textContent = [
      '#tgs-odr-modal{position:fixed;inset:0;z-index:45;display:none;align-items:flex-start;justify-content:center;padding:18px;font-size:13px;color:#0f172a}',
      '#tgs-odr-modal.is-open{display:flex}',
      '#tgs-odr-modal .odr-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.45)}',
      '#tgs-odr-modal .odr-box{position:relative;width:min(1180px,100%);max-height:calc(100vh - 36px);display:flex;flex-direction:column;background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(15,23,42,.3);overflow:hidden}',
      '#tgs-odr-modal .odr-head{display:flex;align-items:center;justify-content:space-between;padding:12px 18px;border-bottom:1px solid #e2e8f0}',
      '#tgs-odr-modal .odr-head h3{margin:0;font-size:16px;font-weight:800}',
      '#tgs-odr-modal .odr-x{width:32px;height:32px;border:0;border-radius:999px;background:transparent;font-size:20px;line-height:1;color:#64748b;cursor:pointer}',
      '#tgs-odr-modal .odr-x:hover{background:#f1f5f9}',
      '#tgs-odr-modal .odr-body{padding:14px 18px;overflow:auto}',
      '#tgs-odr-modal .odr-ctx{background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:8px 12px;margin-bottom:12px;line-height:1.5}',
      '#tgs-odr-modal .odr-row{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:10px}',
      '#tgs-odr-modal label{display:flex;flex-direction:column;gap:3px;font-size:11px;font-weight:700;color:#475569}',
      '#tgs-odr-modal select,#tgs-odr-modal input[type=file]{border:1px solid #cbd5e1;border-radius:8px;padding:5px 8px;font-size:13px;background:#fff;max-width:210px}',
      '#tgs-odr-modal .odr-btn{border:0;border-radius:10px;padding:8px 16px;font-weight:800;font-size:13px;cursor:pointer;background:#2563eb;color:#fff}',
      '#tgs-odr-modal .odr-btn:disabled{opacity:.5;cursor:default}',
      '#tgs-odr-modal .odr-btn.is-light{background:#fff;color:#1d4ed8;border:1px solid #93c5fd}',
      '#tgs-odr-modal .odr-hint{color:#64748b;font-size:12px;margin:0 0 10px}',
      '#tgs-odr-modal .odr-err{color:#be123c;font-weight:700;margin:6px 0}',
      '#tgs-odr-modal .odr-cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:12px 0}',
      '#tgs-odr-modal .odr-card{border:1px solid #e2e8f0;border-radius:12px;padding:10px 12px;background:#f8fafc}',
      '#tgs-odr-modal .odr-card b{display:block;font-size:18px;margin-top:2px}',
      '#tgs-odr-modal .odr-card.is-diff{background:#fff1f2;border-color:#fecdd3}',
      '#tgs-odr-modal .odr-card.is-ok{background:#f0fdf4;border-color:#bbf7d0}',
      '#tgs-odr-modal .odr-explain{background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:8px 12px;margin-bottom:12px;line-height:1.6}',
      '#tgs-odr-modal .odr-sec{margin:14px 0 4px;font-weight:800;font-size:13px}',
      '#tgs-odr-modal .odr-sec.is-red{color:#be123c}#tgs-odr-modal .odr-sec.is-amber{color:#b45309}#tgs-odr-modal .odr-sec.is-blue{color:#0369a1}#tgs-odr-modal .odr-sec.is-gray{color:#475569}',
      '#tgs-odr-modal table{width:100%;border-collapse:collapse;font-size:12px}',
      '#tgs-odr-modal th,#tgs-odr-modal td{border:1px solid #e2e8f0;padding:4px 8px;text-align:left;vertical-align:top}',
      '#tgs-odr-modal th{background:#f1f5f9;font-weight:700;white-space:nowrap}',
      '#tgs-odr-modal td.is-num,#tgs-odr-modal th.is-num{text-align:right;white-space:nowrap}',
      '#tgs-odr-modal .odr-link{color:#1d4ed8;font-weight:700;cursor:pointer;background:none;border:0;padding:0;font-size:12px}',
      '#tgs-odr-modal .odr-link:hover{text-decoration:underline}',
      '#tgs-odr-modal .odr-tag{display:inline-block;border-radius:999px;padding:1px 7px;font-size:11px;font-weight:700;background:#e2e8f0;color:#334155}',
      '#tgs-odr-modal details{margin-top:12px}#tgs-odr-modal summary{cursor:pointer;font-weight:800;color:#047857}',
      '#tgs-odr-modal ul.odr-tips{margin:4px 0 0 18px;padding:0;list-style:disc}',
    ].join('\n');
    document.head.appendChild(style);

    modal = document.createElement('div');
    modal.id = 'tgs-odr-modal';
    modal.innerHTML =
      '<div class="odr-backdrop" data-odr-close></div>' +
      '<div class="odr-box">' +
      '  <div class="odr-head"><h3>Công cụ đối soát lệch tiền nhanh</h3><button type="button" class="odr-x" data-odr-close aria-label="Đóng">×</button></div>' +
      '  <div class="odr-body">' +
      '    <div class="odr-ctx" id="odr-ctx"></div>' +
      '    <p class="odr-hint">Chọn file Excel xuất từ HTsoft (BCAD136 - Báo cáo thu tiền bán hàng). File chỉ được đọc trên máy này, không gửi đi đâu.</p>' +
      '    <div class="odr-row">' +
      '      <label>File Excel HTsoft<input type="file" id="odr-file" accept=".xlsx,.xls,.csv"></label>' +
      '      <label id="odr-sheet-wrap" hidden>Sheet<select id="odr-sheet"></select></label>' +
      '    </div>' +
      '    <div id="odr-map" hidden>' +
      '      <div class="odr-row" id="odr-cols"></div>' +
      '      <div class="odr-row">' +
      '        <label>So tiền theo<select id="odr-mode">' +
      '          <option value="total">Tổng tiền (HTsoft) ↔ Tổng tiền (đơn)</option>' +
      '          <option value="paid">Số tiền đã thanh toán (HTsoft) ↔ Đã thu (đơn)</option>' +
      '        </select></label>' +
      '        <button type="button" class="odr-btn" id="odr-run">So sánh</button>' +
      '        <button type="button" class="odr-btn is-light" id="odr-export" hidden>Xuất kết quả Excel</button>' +
      '      </div>' +
      '    </div>' +
      '    <div id="odr-msg"></div>' +
      '    <div id="odr-result"></div>' +
      '  </div>' +
      '</div>';
    document.body.appendChild(modal);

    modal.addEventListener('click', function (event) {
      if (event.target.closest('[data-odr-close]')) { close(); return; }
      var link = event.target.closest('[data-odr-order]');
      if (link && ctx && typeof ctx.openOrder === 'function') {
        ctx.openOrder(Number(link.getAttribute('data-odr-order') || 0));
      }
    });
    modal.querySelector('#odr-file').addEventListener('change', onFile);
    modal.querySelector('#odr-sheet').addEventListener('change', fillColumns);
    modal.querySelector('#odr-run').addEventListener('click', run);
    modal.querySelector('#odr-export').addEventListener('click', exportResult);
    return modal;
  }

  function $(id) { return modal.querySelector('#' + id); }

  function setMsg(html, isError) {
    $('odr-msg').innerHTML = html ? '<p class="' + (isError ? 'odr-err' : 'odr-hint') + '">' + html + '</p>' : '';
  }

  function renderContext() {
    var d = (ctx && typeof ctx.describe === 'function') ? ctx.describe() : {};
    var filters = (d.filters || []).map(function (f) {
      return '<span class="odr-tag">' + esc(f.label) + ': ' + esc(f.value) + '</span>';
    }).join(' ');
    $('odr-ctx').innerHTML =
      'Sẽ so với <b>' + (d.count || 0) + '</b> đơn đang hiện trên trang Đơn hàng — từ <b>' + esc(dayVn(d.start)) +
      '</b> đến <b>' + esc(dayVn(d.end)) + '</b>. ' +
      (filters ? 'Đang lọc: ' + filters : 'Không có ô lọc nào.') +
      '<br>Muốn so khoảng ngày / hình thức thanh toán khác: đóng hộp này, lọc lại trên trang rồi mở lại.';
  }

  function open(context) {
    ctx = context || {};
    buildModal();
    renderContext();
    modal.classList.add('is-open');
  }

  function close() {
    if (modal) modal.classList.remove('is-open');
  }

  /* ───────────────────────── đọc Excel ───────────────────────── */

  function loadXlsx() {
    if (window.XLSX) return Promise.resolve();
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = XLSX_URL;
      s.onload = function () { window.XLSX ? resolve() : reject(new Error('Thư viện đọc Excel không nạp được')); };
      s.onerror = function () { reject(new Error('Không tải được thư viện đọc Excel (kiểm tra mạng)')); };
      document.head.appendChild(s);
    });
  }

  function onFile() {
    var file = $('odr-file').files && $('odr-file').files[0];
    workbook = null;
    lastResult = null;
    $('odr-result').innerHTML = '';
    $('odr-map').hidden = true;
    $('odr-export').hidden = true;
    if (!file) return;
    setMsg('Đang đọc file…');
    loadXlsx().then(function () {
      return new Promise(function (resolve, reject) {
        var reader = new FileReader();
        reader.onload = function (e) { resolve(e.target.result); };
        reader.onerror = function () { reject(new Error('Không đọc được file')); };
        reader.readAsArrayBuffer(file);
      });
    }).then(function (buffer) {
      workbook = window.XLSX.read(buffer, { type: 'array' });
      var names = workbook.SheetNames || [];
      $('odr-sheet').innerHTML = names.map(function (n) { return '<option value="' + esc(n) + '">' + esc(n) + '</option>'; }).join('');
      $('odr-sheet-wrap').hidden = names.length < 2;
      fillColumns();
      $('odr-map').hidden = false;
      setMsg('');
    }).catch(function (err) {
      setMsg('Không đọc được file Excel: ' + esc(err && err.message || ''), true);
    });
  }

  function sheetRows() {
    var sheet = workbook && workbook.Sheets[$('odr-sheet').value];
    if (!sheet) return [];
    // raw:true → ô ngày ra số serial, ô tiền ra số thật (không dính định dạng hiển thị)
    return window.XLSX.utils.sheet_to_json(sheet, { header: 1, raw: true, defval: '' }) || [];
  }

  // File xuất có thể kèm vài dòng tên báo cáo phía trên: tìm dòng tiêu đề thật
  function findHeaderRow(rows) {
    var best = 0, bestHits = 0;
    for (var i = 0; i < Math.min(rows.length, 30); i++) {
      var cells = (rows[i] || []).map(norm);
      var hits = FIELDS.filter(function (f) { return cells.some(function (c) { return f.re.test(c); }); }).length;
      if (hits > bestHits) { bestHits = hits; best = i; }
    }
    return best;
  }

  function fillColumns() {
    var rows = sheetRows();
    var headerIndex = findHeaderRow(rows);
    var header = rows[headerIndex] || [];
    var options = '<option value="-1">— không có —</option>' + header.map(function (h, i) {
      return '<option value="' + i + '">' + esc(String(h || '').trim() || ('Cột ' + (i + 1))) + '</option>';
    }).join('');
    var normed = header.map(norm);
    $('odr-cols').innerHTML = FIELDS.map(function (f) {
      return '<label>' + esc(f.label) + '<select data-odr-col="' + f.key + '">' + options + '</select></label>';
    }).join('');
    FIELDS.forEach(function (f) {
      var idx = normed.findIndex(function (c) { return f.re.test(c); });
      if (idx < 0 && f.re2) idx = normed.findIndex(function (c) { return f.re2.test(c); });
      modal.querySelector('[data-odr-col="' + f.key + '"]').value = String(idx);
    });
    modal.dataset.headerIndex = String(headerIndex);
  }

  function readHtsoft(mode, range) {
    var rows = sheetRows();
    var headerIndex = parseInt(modal.dataset.headerIndex || '0', 10) || 0;
    var col = {};
    FIELDS.forEach(function (f) {
      col[f.key] = parseInt(modal.querySelector('[data-odr-col="' + f.key + '"]').value, 10);
    });
    var cell = function (row, key) { return col[key] >= 0 ? row[col[key]] : ''; };

    // Một phiếu bán có thể có nhiều phiếu thu → gộp theo số phiếu bán
    var groups = {}, order = [], outOfRange = [], noDate = 0;
    for (var i = headerIndex + 1; i < rows.length; i++) {
      var row = rows[i] || [];
      var sale = codeKey(cell(row, 'sale'));
      var receipt = codeKey(cell(row, 'receipt'));
      if (!sale && !receipt) continue; // dòng trống / dòng tổng cuối bảng
      var key = sale || ('#' + receipt);
      var g = groups[key];
      if (!g) {
        g = groups[key] = { sale: sale, receipts: [], day: '', name: '', total: 0, paid: 0, line: i + 1 };
        order.push(key);
      }
      if (receipt) g.receipts.push(receipt);
      g.day = g.day || toDay(cell(row, 'date'));
      g.name = g.name || String(cell(row, 'customer') || '').trim();
      g.total = Math.max(g.total, toNum(cell(row, 'total')));
      g.paid += toNum(cell(row, 'paid'));
    }

    var list = [];
    order.forEach(function (key) {
      var g = groups[key];
      g.amt = Math.round(mode === 'paid' ? g.paid : (g.total || g.paid));
      if (!g.day) noDate++;
      if (g.day && range.start && range.end && (g.day < range.start || g.day > range.end)) {
        outOfRange.push(g);
        return;
      }
      list.push(g);
    });
    return { list: list, outOfRange: outOfRange, noDate: noDate, missing: { sale: col.sale < 0, date: col.date < 0, amount: (mode === 'paid' ? col.paid : col.total) < 0 && col.paid < 0 } };
  }

  /* ───────────────────────── ghép cặp ───────────────────────── */

  function match(bt, ht) {
    var pairs = [];
    var pair = function (b, h, how) { b.used = true; h.used = true; pairs.push({ b: b, h: h, how: how, d: b.amt - h.amt }); };
    var free = function (list) { return list.filter(function (x) { return !x.used; }); };

    // 1. trùng mã
    var byCode = {};
    ht.forEach(function (h) { if (h.sale) byCode[h.sale] = h; });
    bt.forEach(function (b) {
      var h = (b.ht && byCode[b.ht]) || byCode[b.code];
      if (h && !h.used) pair(b, h, 'code');
    });

    // 2–3. cùng ngày + cùng tiền, ưu tiên cùng tên
    [true, false].forEach(function (needName) {
      free(bt).forEach(function (b) {
        var h = ht.find(function (x) {
          return !x.used && x.day === b.day && x.amt === b.amt && (!needName || sameName(b.name, x.name));
        });
        if (h) pair(b, h, needName ? 'amount_name' : 'amount');
      });
    });

    // 4. cùng ngày + cùng tên (khách có tên), khác tiền → lệch tiền; lấy cặp sát tiền nhất
    free(bt).forEach(function (b) {
      if (isAnon(b.name)) return;
      var best = null;
      ht.forEach(function (x) {
        if (x.used || x.day !== b.day || isAnon(x.name) || !sameName(b.name, x.name)) return;
        if (!best || Math.abs(x.amt - b.amt) < Math.abs(best.amt - b.amt)) best = x;
      });
      if (best) pair(b, best, 'name');
    });

    // 5. cùng tiền + cùng tên (khách có tên), khác ngày
    free(bt).forEach(function (b) {
      if (isAnon(b.name)) return;
      var h = ht.find(function (x) { return !x.used && x.amt === b.amt && !isAnon(x.name) && sameName(b.name, x.name); });
      if (h) pair(b, h, 'other_day');
    });

    var onlyBt = free(bt), onlyHt = free(ht);
    return {
      pairs: pairs,
      diff: pairs.filter(function (p) { return p.d !== 0; }).sort(function (a, b) { return Math.abs(b.d) - Math.abs(a.d); }),
      watch: pairs.filter(function (p) { return p.d === 0 && (p.how === 'other_day' || (p.how === 'amount' && !sameName(p.b.name, p.h.name))); }),
      ok: pairs.filter(function (p) { return p.d === 0; }),
      onlyBt: onlyBt,
      onlyHt: onlyHt,
      tips: buildTips(onlyBt, onlyHt),
    };
  }

  // Gợi ý: một phiếu bên này = tổng hai phiếu bên kia cùng ngày (tách / gộp bill)
  function buildTips(onlyBt, onlyHt) {
    var tips = [];
    var scan = function (singles, others, singleName, otherName, label) {
      singles.forEach(function (s) {
        var same = others.filter(function (o) { return o.day === s.day; });
        for (var i = 0; i < same.length; i++) {
          for (var j = i + 1; j < same.length; j++) {
            if (same[i].amt + same[j].amt === s.amt && s.amt > 0) {
              tips.push(singleName + ' <b>' + esc(label(s)) + '</b> (' + money(s.amt) + ') = ' + otherName + ' <b>' +
                esc(label(same[i])) + '</b> (' + money(same[i].amt) + ') + <b>' + esc(label(same[j])) + '</b> (' + money(same[j].amt) +
                ') — có thể một bên gộp, một bên tách bill.');
              return;
            }
          }
        }
      });
    };
    scan(onlyBt, onlyHt, 'BTsoft', 'HTsoft', function (x) { return x.code || x.sale; });
    scan(onlyHt, onlyBt, 'HTsoft', 'BTsoft', function (x) { return x.sale || x.code; });
    return tips.slice(0, 20);
  }

  /* ───────────────────────── chạy + hiển thị ───────────────────────── */

  function run() {
    if (!workbook) return;
    var button = $('odr-run');
    var mode = $('odr-mode').value === 'paid' ? 'paid' : 'total';
    button.disabled = true;
    setMsg('Đang tải lại danh sách đơn mới nhất…');

    // Luôn tải lại đơn theo đúng bộ lọc đang chọn — không so với bảng đã cũ
    Promise.resolve(ctx && typeof ctx.refresh === 'function' ? ctx.refresh() : []).then(function (orders) {
      renderContext();
      var d = (ctx && typeof ctx.describe === 'function') ? ctx.describe() : {};
      var range = { start: d.start || '', end: d.end || '' };
      var htsoft = readHtsoft(mode, range);
      if (htsoft.missing.sale || htsoft.missing.amount) {
        setMsg('Chưa chọn đủ cột: cần ít nhất cột Số phiếu bán hàng và cột tiền.', true);
        return;
      }
      var bt = (orders || []).map(function (o) {
        return {
          id: Number(o.id || 0),
          code: codeKey(o.code),
          ht: codeKey(o.ma_htsoft),
          day: String(o.created_at || '').slice(0, 10),
          time: String(o.created_at || '').slice(11, 16),
          name: String(o.customer_name || '').trim(),
          pay: String(o.payment_display_text || o.payment_method_label || ''),
          amt: Math.round(Number(mode === 'paid' ? o.paid_total : o.total) || 0),
        };
      });
      var result = match(bt, htsoft.list);
      result.bt = bt;
      result.ht = htsoft.list;
      result.outOfRange = htsoft.outOfRange;
      result.noDate = htsoft.noDate;
      result.mode = mode;
      lastResult = result;
      setMsg('');
      render(result);
      $('odr-export').hidden = false;
    }).catch(function (err) {
      setMsg('Không so sánh được: ' + esc(err && err.message || ''), true);
    }).then(function () {
      button.disabled = false;
    });
  }

  function sum(list) { return list.reduce(function (s, x) { return s + (x.amt || 0); }, 0); }

  function btCell(b) {
    return '<button type="button" class="odr-link" data-odr-order="' + b.id + '" title="Mở chi tiết đơn">' + esc(b.code) + '</button>' +
      (b.ht && b.ht !== b.code ? ' <span class="odr-tag">HT ' + esc(b.ht) + '</span>' : '');
  }

  function htCell(h) {
    return esc(h.sale || '—') + (h.receipts.length ? ' <span class="odr-tag">PT ' + esc(h.receipts.join(', ')) + '</span>' : '');
  }

  function table(heads, rows) {
    return '<table><thead><tr>' + heads.map(function (h) {
      return '<th' + (h.num ? ' class="is-num"' : '') + '>' + h.t + '</th>';
    }).join('') + '</tr></thead><tbody>' + rows.map(function (cells) {
      return '<tr>' + cells.map(function (c, i) { return '<td' + (heads[i].num ? ' class="is-num"' : '') + '>' + c + '</td>'; }).join('') + '</tr>';
    }).join('') + '</tbody></table>';
  }

  var HOW = {
    code: 'trùng mã',
    amount_name: 'cùng ngày, tiền, tên',
    amount: 'cùng ngày, cùng tiền',
    name: 'cùng ngày, cùng tên',
    other_day: 'cùng tiền, cùng tên, KHÁC NGÀY',
  };

  function pairRows(pairs) {
    return pairs.map(function (p) {
      return [dayVn(p.b.day) + ' ' + esc(p.b.time), btCell(p.b), esc(p.b.name || 'Khách lẻ'), money(p.b.amt),
        dayVn(p.h.day), htCell(p.h), esc(p.h.name), money(p.h.amt), '<b>' + signed(p.d) + '</b>', HOW[p.how] || ''];
    });
  }

  var PAIR_HEADS = [{ t: 'Ngày giờ (BTsoft)' }, { t: 'Mã đơn BTsoft' }, { t: 'Khách (BTsoft)' }, { t: 'Tiền BTsoft', num: 1 },
    { t: 'Ngày (HTsoft)' }, { t: 'Số phiếu bán HTsoft' }, { t: 'Khách (HTsoft)' }, { t: 'Tiền HTsoft', num: 1 },
    { t: 'Chênh (BT − HT)', num: 1 }, { t: 'Ghép theo' }];

  function render(r) {
    var sumBt = sum(r.bt), sumHt = sum(r.ht), gap = sumBt - sumHt;
    var sumDiff = r.diff.reduce(function (s, p) { return s + p.d; }, 0);
    var html = '';

    html += '<div class="odr-cards">' +
      '<div class="odr-card">BTsoft — ' + r.bt.length + ' đơn<b>' + money(sumBt) + '</b></div>' +
      '<div class="odr-card">HTsoft — ' + r.ht.length + ' phiếu bán<b>' + money(sumHt) + '</b></div>' +
      '<div class="odr-card ' + (gap === 0 ? 'is-ok' : 'is-diff') + '">Chênh (BTsoft − HTsoft)<b>' + signed(gap) + '</b></div>' +
      '</div>';

    if (gap === 0 && !r.diff.length && !r.onlyBt.length && !r.onlyHt.length) {
      html += '<div class="odr-explain">Hai bên khớp hoàn toàn: ' + r.ok.length + ' phiếu, không lệch đồng nào.</div>';
    } else {
      html += '<div class="odr-explain">Chênh <b>' + signed(gap) + '</b> gồm: ' +
        'lệch tiền <b>' + signed(sumDiff) + '</b> (' + r.diff.length + ' phiếu) ' +
        '+ chỉ có ở BTsoft <b>' + signed(sum(r.onlyBt)) + '</b> (' + r.onlyBt.length + ' đơn) ' +
        '− chỉ có ở HTsoft <b>' + money(sum(r.onlyHt)) + '</b> (' + r.onlyHt.length + ' phiếu).' +
        (r.tips.length ? '<ul class="odr-tips">' + r.tips.map(function (t) { return '<li>' + t + '</li>'; }).join('') + '</ul>' : '') +
        '</div>';
    }

    if (r.outOfRange.length || r.noDate) {
      html += '<p class="odr-hint">' +
        (r.outOfRange.length ? 'Bỏ qua <b>' + r.outOfRange.length + '</b> phiếu trong file (' + money(sum(r.outOfRange)) + ') vì nằm ngoài khoảng ngày đang lọc. ' : '') +
        (r.noDate ? '<b>' + r.noDate + '</b> phiếu trong file không đọc được ngày — chỉ ghép được theo mã.' : '') + '</p>';
    }

    // Theo ngày — chỉ khi quét nhiều ngày
    var days = {};
    r.bt.forEach(function (b) { (days[b.day] = days[b.day] || { bn: 0, bs: 0, hn: 0, hs: 0 }).bn++; days[b.day].bs += b.amt; });
    r.ht.forEach(function (h) { var k = h.day || '?'; (days[k] = days[k] || { bn: 0, bs: 0, hn: 0, hs: 0 }).hn++; days[k].hs += h.amt; });
    var dayKeys = Object.keys(days).sort();
    if (dayKeys.length > 1) {
      html += '<div class="odr-sec is-gray">Theo từng ngày</div>' + table(
        [{ t: 'Ngày' }, { t: 'Đơn BTsoft', num: 1 }, { t: 'Tiền BTsoft', num: 1 }, { t: 'Phiếu HTsoft', num: 1 }, { t: 'Tiền HTsoft', num: 1 }, { t: 'Chênh', num: 1 }],
        dayKeys.map(function (k) {
          var x = days[k], d = x.bs - x.hs;
          return [dayVn(k), x.bn, money(x.bs), x.hn, money(x.hs), d === 0 ? '0đ' : '<b style="color:#be123c">' + signed(d) + '</b>'];
        }));
    }

    html += '<div class="odr-sec is-red">Lệch tiền — ghép được phiếu nhưng khác số tiền: ' + r.diff.length + '</div>';
    if (r.diff.length) html += table(PAIR_HEADS, pairRows(r.diff));

    html += '<div class="odr-sec is-amber">Chỉ có ở BTsoft — không tìm thấy bên HTsoft: ' + r.onlyBt.length + ' (' + money(sum(r.onlyBt)) + ')</div>';
    if (r.onlyBt.length) {
      html += table([{ t: 'Ngày giờ' }, { t: 'Mã đơn' }, { t: 'Khách hàng' }, { t: 'Thanh toán' }, { t: 'Tiền', num: 1 }],
        r.onlyBt.map(function (b) { return [dayVn(b.day) + ' ' + esc(b.time), btCell(b), esc(b.name || 'Khách lẻ'), esc(b.pay), money(b.amt)]; }));
    }

    html += '<div class="odr-sec is-blue">Chỉ có ở HTsoft — không tìm thấy bên BTsoft: ' + r.onlyHt.length + ' (' + money(sum(r.onlyHt)) + ')</div>';
    if (r.onlyHt.length) {
      html += table([{ t: 'Ngày thu' }, { t: 'Số phiếu bán hàng' }, { t: 'Khách hàng' }, { t: 'Tiền', num: 1 }],
        r.onlyHt.map(function (h) { return [dayVn(h.day), htCell(h), esc(h.name), money(h.amt)]; }));
    }

    if (r.watch.length) {
      html += '<div class="odr-sec is-gray">Khớp tiền nhưng nên xem lại (khác tên hoặc khác ngày): ' + r.watch.length + '</div>' +
        table(PAIR_HEADS, pairRows(r.watch));
    }

    html += '<details><summary>Khớp đủ tiền: ' + r.ok.length + ' phiếu (bấm để xem)</summary>' +
      (r.ok.length ? table(PAIR_HEADS, pairRows(r.ok)) : '') + '</details>';

    $('odr-result').innerHTML = html;
  }

  function exportResult() {
    var r = lastResult;
    if (!r || !window.XLSX) return;
    var rows = [['Nhóm', 'Ngày BTsoft', 'Mã đơn BTsoft', 'Mã HTsoft đã đẩy', 'Khách BTsoft', 'Tiền BTsoft',
      'Ngày HTsoft', 'Số phiếu bán HTsoft', 'Số phiếu thu HTsoft', 'Khách HTsoft', 'Tiền HTsoft', 'Chênh (BT − HT)', 'Ghép theo']];
    var push = function (group, b, h, how) {
      rows.push([group, b ? dayVn(b.day) + ' ' + b.time : '', b ? b.code : '', b ? b.ht : '', b ? b.name : '', b ? b.amt : '',
        h ? dayVn(h.day) : '', h ? h.sale : '', h ? h.receipts.join(', ') : '', h ? h.name : '', h ? h.amt : '',
        (b ? b.amt : 0) - (h ? h.amt : 0), how ? (HOW[how] || '') : '']);
    };
    r.diff.forEach(function (p) { push('Lệch tiền', p.b, p.h, p.how); });
    r.onlyBt.forEach(function (b) { push('Chỉ có ở BTsoft', b, null, ''); });
    r.onlyHt.forEach(function (h) { push('Chỉ có ở HTsoft', null, h, ''); });
    r.watch.forEach(function (p) { push('Khớp tiền, nên xem lại', p.b, p.h, p.how); });
    r.ok.filter(function (p) { return r.watch.indexOf(p) === -1; }).forEach(function (p) { push('Khớp', p.b, p.h, p.how); });

    var ws = window.XLSX.utils.aoa_to_sheet(rows);
    ws['!cols'] = [18, 18, 18, 18, 24, 14, 12, 20, 24, 24, 14, 16, 26].map(function (w) { return { wch: w }; });
    var wb = window.XLSX.utils.book_new();
    window.XLSX.utils.book_append_sheet(wb, ws, 'Doi soat');
    var d = (ctx && typeof ctx.describe === 'function') ? ctx.describe() : {};
    window.XLSX.writeFile(wb, 'doi-soat-lech-tien_' + (d.start || '') + '_' + (d.end || '') + '.xlsx');
  }

  window.TGSOrderRecon = {
    open: open,
    // lộ ra để kiểm thử thuật toán ghép ngoài trình duyệt
    _test: { match: match, toDay: toDay, toNum: toNum, sameName: sameName, isAnon: isAnon },
  };
})();
