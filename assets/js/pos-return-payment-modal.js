/**
 * Modal "TRẢ LẠI TIỀN CHO KHÁCH" cho phiếu hàng bán trả lại — mirror form HTsoft
 * "Trả tiền nhà cung cấp" (HTsoft coi khách trả hàng như NCC).
 *
 * Dùng: window.TGSReturnPayment.open(returnLedgerId, { ajaxUrl, nonce, onDone })
 * Server: tgs_pos_return_payment_info / tgs_pos_return_payment_save (TGS_POS_Return_Payment).
 */
(function () {
    'use strict';

    var STYLE_ID = 'tgs-rp-style';
    var state = null;

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) {
        return Math.round(Number(n) || 0).toLocaleString('vi-VN');
    }
    function parseMoney(s) {
        return Number(String(s || '').replace(/[^\d]/g, '')) || 0;
    }
    function dmy(s) {
        var m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] : String(s || '');
    }

    function injectStyle() {
        if (document.getElementById(STYLE_ID)) return;
        var css = ''
            + '.tgs-rp-back{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px}'
            + '.tgs-rp{background:#fff;border-radius:12px;width:min(1180px,100%);max-height:94vh;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.3);font-size:14px;color:#1f2937}'
            + '.tgs-rp-hd{display:flex;align-items:flex-start;gap:12px;padding:14px 18px;border-bottom:1px solid #e5e7eb}'
            + '.tgs-rp-hd h3{margin:0;font-size:18px;font-weight:700}'
            + '.tgs-rp-hd p{margin:2px 0 0;font-size:12.5px;color:#64748b}'
            + '.tgs-rp-x{margin-left:auto;border:0;background:none;font-size:26px;line-height:1;cursor:pointer;color:#64748b}'
            + '.tgs-rp-mode{display:inline-block;margin-top:6px;font-size:12px;font-weight:600;border-radius:6px;padding:2px 8px}'
            + '.tgs-rp-mode.htsoft{background:#dcfce7;color:#166534}.tgs-rp-mode.local{background:#fef3c7;color:#92400e}'
            + '.tgs-rp-bd{padding:14px 18px;overflow:auto}'
            + '.tgs-rp-grid{display:grid;grid-template-columns:1.3fr 1fr;gap:14px}'
            + '@media(max-width:860px){.tgs-rp-grid{grid-template-columns:1fr}}'
            + '.tgs-rp-box{border:1px solid #e5e7eb;border-radius:10px;padding:12px;display:grid;grid-template-columns:130px 1fr;gap:8px 10px;align-items:center}'
            + '.tgs-rp-box label{font-size:13px;color:#475569;font-weight:600}'
            + '.tgs-rp-box label .req{color:#dc2626}'
            + '.tgs-rp input,.tgs-rp select{width:100%;border:1px solid #cbd5e1;border-radius:7px;padding:6px 9px;font-size:14px;background:#fff;box-sizing:border-box}'
            + '.tgs-rp input[readonly]{background:#f1f5f9;color:#334155}'
            + '.tgs-rp .pair{display:grid;grid-template-columns:1fr 1.6fr;gap:6px}'
            + '.tgs-rp .amt{display:flex;gap:6px}.tgs-rp .amt input{text-align:right;font-weight:700;font-size:15px}'
            + '.tgs-rp .btn{border:1px solid #cbd5e1;background:#fff;border-radius:7px;padding:6px 12px;cursor:pointer;font-weight:600;white-space:nowrap}'
            + '.tgs-rp .btn:hover{background:#f8fafc}'
            + '.tgs-rp .btn-pri{background:#e11d48;border-color:#e11d48;color:#fff}.tgs-rp .btn-pri:hover{background:#be123c}'
            + '.tgs-rp .btn-pri[disabled]{opacity:.6;cursor:not-allowed}'
            + '.tgs-rp h4{margin:14px 0 6px;font-size:14px;font-weight:700}'
            + '.tgs-rp table{width:100%;border-collapse:collapse;font-size:13px}'
            + '.tgs-rp th,.tgs-rp td{border:1px solid #e5e7eb;padding:6px 8px;text-align:left;white-space:nowrap}'
            + '.tgs-rp th{background:#f8fafc;color:#475569;font-weight:600}'
            + '.tgs-rp td.num,.tgs-rp th.num{text-align:right;font-variant-numeric:tabular-nums}'
            + '.tgs-rp td.pay{background:#fef9c3;font-weight:700}'
            + '.tgs-rp .hint{font-size:12px;color:#64748b;margin-top:4px}'
            + '.tgs-rp-ft{display:flex;align-items:center;gap:10px;padding:12px 18px;border-top:1px solid #e5e7eb;background:#fafafa;border-radius:0 0 12px 12px}'
            + '.tgs-rp-ft .sum{margin-right:auto;font-size:14px}.tgs-rp-ft .sum b{font-size:18px;color:#e11d48}'
            + '.tgs-rp-err{margin-top:10px;padding:8px 10px;border-radius:8px;background:#fef2f2;color:#b91c1c;font-size:13px}'
            + '.tgs-rp-ok{margin-top:10px;padding:8px 10px;border-radius:8px;background:#f0fdf4;color:#166534;font-size:13px}'
            + '.tgs-rp .bank{display:grid;grid-template-columns:1fr;gap:4px}';
        var st = document.createElement('style');
        st.id = STYLE_ID;
        st.textContent = css;
        document.head.appendChild(st);
    }

    function post(action, fields) {
        var fd = new FormData();
        fd.append('action', action);
        fd.append('nonce', state.opts.nonce || '');
        Object.keys(fields || {}).forEach(function (k) { fd.append(k, fields[k]); });
        return fetch(state.opts.ajaxUrl || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) {
                    throw new Error(res && res.data && res.data.message ? res.data.message : 'Lỗi máy chủ.');
                }
                return res.data;
            });
    }

    function close() {
        if (state && state.el) state.el.remove();
        document.removeEventListener('keydown', onKey, true);
        state = null;
    }

    function onKey(e) {
        if (e.key === 'Escape' && state && !state.saving) {
            e.stopPropagation();
            close();
        }
    }

    function bankOptions(banks, keyword) {
        var kw = String(keyword || '').toLowerCase();
        var opts = ['<option value="">— Tiền mặt (để trống ngân hàng) —</option>'];
        banks.forEach(function (b) {
            var text = b.code + ' — ' + b.name + (b.acc ? ' (' + b.acc + ')' : '');
            if (kw && text.toLowerCase().indexOf(kw) === -1) return;
            opts.push('<option value="' + esc(b.id) + '">' + esc(text) + '</option>');
        });
        return opts.join('');
    }

    function render(d) {
        var line = d.line || {};
        var reasons = (d.reasons || []).map(function (r) {
            return '<option value="' + esc(r.code) + '"' + (r.code === 'CNBL' ? ' selected' : '') + '>' + esc(r.code + ' — ' + r.ten) + '</option>';
        }).join('');
        var shifts = (d.shifts || []).map(function (s) {
            return '<option' + (s === d.default_ca ? ' selected' : '') + '>' + esc(s) + '</option>';
        }).join('');
        var conNo = Number(line.con_no || 0);

        state.el.innerHTML = ''
            + '<div class="tgs-rp" role="dialog" aria-modal="true">'
            + '<div class="tgs-rp-hd"><div>'
            + '<h3>Trả lại tiền cho khách — phiếu hàng bán trả lại ' + esc(line.so_hd) + '</h3>'
            + '<p>Giống HTsoft "Trả tiền nhà cung cấp" (khách trả hàng được HTsoft ghi nhận là NCC). Trả xong, phiếu hoàn hết nợ.</p>'
            + '<span class="tgs-rp-mode ' + esc(d.mode) + '">' + esc(d.mode_note) + '</span>'
            + '</div><button type="button" class="tgs-rp-x" data-rp-close aria-label="Đóng">×</button></div>'
            + '<div class="tgs-rp-bd">'
            + '<div class="tgs-rp-grid">'
            + '<div class="tgs-rp-box">'
            + '<label>Mã NCC (khách) <span class="req">*</span></label><div class="pair"><input readonly value="' + esc(d.kh_code) + '"><input readonly value="' + esc(d.kh_ten) + '"></div>'
            + '<label>Mã NV <span class="req">*</span></label><div class="pair"><input readonly value="' + esc(d.nv_code) + '"><input readonly value="' + esc(d.nv_ten) + '"></div>'
            + '<label>Loại tiền TT <span class="req">*</span></label><div class="pair"><input readonly value="VND"><input readonly value="Tỷ giá: 1"></div>'
            + '<label>Tổng tiền TT (VND) <span class="req">*</span></label><div class="amt"><input data-rp-amount inputmode="numeric" value="' + money(conNo) + '"><button type="button" class="btn" data-rp-auto>Trả tự động</button></div>'
            + '<label>Lý do chi <span class="req">*</span></label><select data-rp-reason>' + reasons + '</select>'
            + '<label>Diễn giải</label><input data-rp-note maxlength="400" value="' + esc(d.dien_giai) + '">'
            + '</div>'
            + '<div class="tgs-rp-box">'
            + '<label>Số phiếu TT <span class="req">*</span></label><div><input readonly value="' + esc(d.next_code) + '"><div class="hint">' + (d.mode === 'htsoft' ? 'Mã HTsoft cấp theo chi nhánh lúc Ghi (có thể nhảy số nếu máy khác vừa lập).' : 'Chưa lên HTsoft — dùng mã tạm BT.') + '</div></div>'
            + '<label>Ca làm việc <span class="req">*</span></label><select data-rp-ca>' + shifts + '</select>'
            + '<label>Ngày TT <span class="req">*</span></label><input readonly value="' + esc(dmy(d.ngay_tt)) + '">'
            + '<label>Ngân hàng (rút)</label><div class="bank"><input data-rp-bank-search placeholder="Gõ mã/tên ngân hàng để lọc… (để trống = chi tiền mặt)"><select data-rp-bank>' + bankOptions(d.banks || [], '') + '</select></div>'
            + '</div>'
            + '</div>'
            + '<h4>Chi tiết thanh toán</h4>'
            + '<div style="overflow:auto"><table><thead><tr>'
            + '<th>Ngày HĐ</th><th>Số HĐ</th><th>Lý do nhập</th><th>Hạn TT</th><th>Loại tiền</th><th class="num">Tỷ giá</th>'
            + '<th class="num">Tổng nợ (VND)</th><th class="num">Đã trả</th><th class="num">Đối trừ</th><th class="num">Số còn nợ (VND)</th><th class="num">Số trả (VND)</th><th>Chọn TT</th>'
            + '</tr></thead><tbody><tr>'
            + '<td>' + esc(dmy(line.ngay_hd)) + '</td><td>' + esc(line.so_hd) + '</td><td>' + esc(line.ly_do) + '</td><td>' + esc(dmy(line.han_tt)) + '</td>'
            + '<td>' + esc(line.tien_te) + '</td><td class="num">' + money(line.ti_gia) + '</td>'
            + '<td class="num">' + money(line.tong_no) + '</td><td class="num">' + money(line.da_tra) + '</td><td class="num">' + money(line.doi_tru) + '</td>'
            + '<td class="num">' + money(conNo) + '</td><td class="num pay" data-rp-line-pay>' + money(conNo) + '</td><td style="text-align:center">✔</td>'
            + '</tr></tbody></table></div>'
            + '<div data-rp-msg></div>'
            + '</div>'
            + '<div class="tgs-rp-ft"><div class="sum">Tổng tiền đã chọn: <b data-rp-sum>' + money(conNo) + '</b> đ · còn nợ sau khi trả: <b data-rp-after>0</b> đ</div>'
            + '<button type="button" class="btn" data-rp-close>Hủy</button>'
            + '<button type="button" class="btn btn-pri" data-rp-save' + (conNo > 0 ? '' : ' disabled') + '>Ghi — trả tiền cho khách</button>'
            + '</div></div>';

        var q = function (sel) { return state.el.querySelector(sel); };
        var amountEl = q('[data-rp-amount]');
        var sync = function () {
            var v = Math.min(parseMoney(amountEl.value), conNo);
            q('[data-rp-line-pay]').textContent = money(v);
            q('[data-rp-sum]').textContent = money(v);
            q('[data-rp-after]').textContent = money(conNo - v);
            q('[data-rp-save]').disabled = v <= 0 || state.saving;
        };
        amountEl.addEventListener('input', function () {
            var v = parseMoney(amountEl.value);
            if (v > conNo) v = conNo;
            amountEl.value = v ? money(v) : '';
            sync();
        });
        q('[data-rp-auto]').addEventListener('click', function () {
            amountEl.value = money(conNo);
            sync();
        });
        q('[data-rp-bank-search]').addEventListener('input', function (e) {
            var sel = q('[data-rp-bank]');
            var keep = sel.value;
            sel.innerHTML = bankOptions(d.banks || [], e.target.value);
            sel.value = keep;
        });
        state.el.querySelectorAll('[data-rp-close]').forEach(function (b) {
            b.addEventListener('click', function () { if (!state.saving) close(); });
        });
        q('[data-rp-save]').addEventListener('click', function () { save(d); });
        sync();
        amountEl.focus();
        amountEl.select();
    }

    function msg(type, text) {
        var box = state && state.el.querySelector('[data-rp-msg]');
        if (box) box.innerHTML = text ? '<div class="tgs-rp-' + type + '">' + esc(text) + '</div>' : '';
    }

    function save(d) {
        if (!state || state.saving) return;
        var q = function (sel) { return state.el.querySelector(sel); };
        var amount = parseMoney(q('[data-rp-amount]').value);
        if (amount <= 0) { msg('err', 'Nhập số tiền trả lớn hơn 0.'); return; }
        var bankSel = q('[data-rp-bank]');
        var bankText = bankSel.value ? bankSel.options[bankSel.selectedIndex].text : 'TIỀN MẶT';
        if (!window.confirm('Trả ' + money(amount) + 'đ cho khách (' + bankText + ') — phiếu ' + (d.line && d.line.so_hd) + '?')) return;

        state.saving = true;
        var btn = q('[data-rp-save]');
        btn.disabled = true;
        btn.textContent = 'Đang ghi…';
        msg('', '');
        post('tgs_pos_return_payment_save', {
            return_id: String(d.return_id),
            amount: String(amount),
            nhid: bankSel.value || '',
            ldc_code: q('[data-rp-reason]').value || 'CNBL',
            ca_ten: q('[data-rp-ca]').value || '',
            dien_giai: q('[data-rp-note]').value || ''
        }).then(function (res) {
            msg('ok', res.message || 'Đã trả tiền.');
            var done = state.opts.onDone;
            setTimeout(function () {
                close();
                if (typeof done === 'function') done(res);
            }, 900);
        }).catch(function (err) {
            state.saving = false;
            btn.disabled = false;
            btn.textContent = 'Ghi — trả tiền cho khách';
            msg('err', err.message || 'Không trả được tiền.');
        });
    }

    function open(returnId, opts) {
        injectStyle();
        if (state) close();
        var el = document.createElement('div');
        el.className = 'tgs-rp-back';
        el.innerHTML = '<div class="tgs-rp"><div class="tgs-rp-bd" style="padding:40px;text-align:center;color:#64748b">Đang tải thông tin phiếu…</div></div>';
        document.body.appendChild(el);
        state = { el: el, opts: opts || {}, saving: false };
        document.addEventListener('keydown', onKey, true);
        post('tgs_pos_return_payment_info', { return_id: String(returnId) })
            .then(render)
            .catch(function (err) {
                if (!state) return;
                el.innerHTML = '<div class="tgs-rp"><div class="tgs-rp-bd"><div class="tgs-rp-err">' + esc(err.message) + '</div>'
                    + '<div style="text-align:right;margin-top:12px"><button type="button" class="btn" data-rp-close>Đóng</button></div></div></div>';
                el.querySelector('[data-rp-close]').addEventListener('click', close);
            });
    }

    window.TGSReturnPayment = { open: open, close: close };
})();
