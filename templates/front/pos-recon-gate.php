<?php
/**
 * Trang chặn bán hàng khi shop chưa giải trình chênh lệch tồn kho.
 *
 * Trang đứng độc lập (không dùng layout POS) để chắc chắn nhân viên không bấm
 * lách sang màn hình bán hàng. Toàn bộ CSS/JS nội tuyến, không phụ thuộc asset
 * nào khác.
 *
 * Biến truyền vào từ TGS_POS_Recon_Gate::render_gate_page():
 *   $snapshot, $lines, $draft, $store_name, $site_code, $ajax_url, $nonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$fmt = function ($n) {
    $n = (float) $n;
    return number_format($n, abs($n - round($n)) < 0.005 ? 0 : 2, ',', '.');
};

$total_over  = 0;
$total_short = 0;
foreach ($lines as $l) {
    if ($l['diff'] > 0) {
        $total_over += $l['diff'];
    } else {
        $total_short += $l['diff'];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cần giải trình chênh lệch tồn kho</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'Manrope', sans-serif;
    background: #eef1f6; color: #1f2937; padding: 20px; line-height: 1.5;
}
.wrap { max-width: 1180px; margin: 0 auto; }

.testbar {
    max-width: 1180px; margin: 0 auto 14px;
    background: #fef3c7; border: 2px dashed #d97706; color: #92400e;
    border-radius: 10px; padding: 11px 16px; font-size: 13.5px; font-weight: 600;
}
.testbar code { background: #fff; padding: 1px 6px; border-radius: 4px; font-size: 12.5px; }

.banner {
    display: flex; align-items: center; gap: 18px; flex-wrap: wrap;
    background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
    color: #fff; border-radius: 14px; padding: 22px 26px; margin-bottom: 16px;
    box-shadow: 0 10px 28px rgba(185, 28, 28, .25);
}
.banner-icon {
    flex: 0 0 58px; height: 58px; border-radius: 50%;
    background: rgba(255,255,255,.18); display: flex; align-items: center; justify-content: center;
    font-size: 30px; font-weight: 700;
}
.banner h1 { font-size: 22px; font-weight: 800; margin-bottom: 4px; }
.banner p { font-size: 14.5px; opacity: .95; }
.banner-shop {
    margin-left: auto; text-align: right; font-size: 13px; opacity: .9;
}
.banner-shop strong { display: block; font-size: 20px; font-family: 'Manrope', sans-serif; }

.card { background: #fff; border-radius: 12px; padding: 18px 20px; margin-bottom: 14px; border: 1px solid #e3e6ef; }

.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1px; background: #e3e6ef; border: 1px solid #e3e6ef; border-radius: 10px; overflow: hidden; margin-bottom: 14px; }
.fact { background: #fff; padding: 12px 14px; }
.fact-label { font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; color: #6b7280; font-weight: 700; }
.fact-value { font-size: 18px; font-weight: 800; margin-top: 2px; }
.fact-value.red { color: #dc2626; }
.fact-value.green { color: #16a34a; }
.fact-sub { font-size: 12px; color: #6b7280; }

.steps { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.step { flex: 1 1 220px; background: #fff; border: 1px solid #e3e6ef; border-left: 4px solid #2563eb; border-radius: 10px; padding: 12px 14px; }
.step b { display: block; font-size: 13.5px; margin-bottom: 2px; }
.step span { font-size: 12.5px; color: #4b5563; }

.general { background: #fffdf5; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; }
.general label { display: block; font-size: 13.5px; font-weight: 700; color: #92400e; margin-bottom: 6px; }
.general label span { display: block; font-weight: 400; font-size: 12px; color: #a16207; margin-top: 1px; }
.general textarea { width: 100%; min-height: 46px; resize: vertical; border: 1px solid #e5d5a8; border-radius: 8px; padding: 8px 10px; font-size: 13.5px; font-family: inherit; background: #fff; }
.general textarea:focus { outline: none; border-color: #d97706; box-shadow: 0 0 0 3px rgba(217,119,6,.14); }

.tools { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 10px; }
.tools input[type=text] { flex: 1 1 240px; max-width: 340px; padding: 9px 12px; border: 1px solid #d6dee8; border-radius: 8px; font-size: 14px; }
.count { margin-left: auto; color: #6b7280; font-size: 13px; }

.table-wrap { border: 1px solid #e3e6ef; border-radius: 10px; overflow: auto; max-height: 52vh; background: #fff; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
th { position: sticky; top: 0; z-index: 2; background: #eef2f7; font-size: 11.5px; text-transform: uppercase; letter-spacing: .2px; color: #4b5563; text-align: left; padding: 9px 10px; border-bottom: 2px solid #d7dee8; }
td { padding: 8px 10px; border-bottom: 1px solid #f1f3f5; font-size: 13.5px; vertical-align: middle; }
tr:last-child td { border-bottom: 0; }
.num { text-align: right; font-variant-numeric: tabular-nums; }
.sku code { background: #f1f3f5; padding: 2px 6px; border-radius: 4px; font-size: 12.5px; }
.name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cmp { background: #f7f9fc; }
.diffcell { background: #fff4f4; font-weight: 800; font-size: 15px; }
.diffcell.over { color: #16a34a; }
.diffcell.short { color: #dc2626; }
td.note textarea { width: 100%; min-height: 32px; resize: vertical; border: 1px solid #d6dee8; border-radius: 6px; padding: 5px 8px; font-size: 13px; font-family: inherit; }
td.note textarea:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.note-state { font-size: 11px; color: #9ca3af; min-height: 13px; }
.note-state.ok { color: #16a34a; }

.actionbar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 14px; }
.btn { border: 0; border-radius: 10px; padding: 13px 22px; font-size: 15px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
.btn-main { background: #dc2626; color: #fff; box-shadow: 0 6px 16px rgba(220,38,38,.28); }
.btn-main:hover:not(:disabled) { background: #b91c1c; }
.btn-main:disabled { opacity: .6; cursor: not-allowed; }
.btn-ghost { background: #fff; color: #374151; border: 1px solid #d6dee8; }
.btn-ghost:hover { background: #f8f9fb; }
.pledge { flex: 1 1 320px; font-size: 13px; color: #6b7280; }

.msg { display: none; border-radius: 10px; padding: 12px 16px; margin-bottom: 14px; font-size: 14px; }
.msg.err { display: block; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
.msg.ok { display: block; background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; }

.done { text-align: center; padding: 50px 20px; }
.done-icon { width: 84px; height: 84px; border-radius: 50%; background: #dcfce7; color: #16a34a; font-size: 44px; display: flex; align-items: center; justify-content: center; margin: 0 auto 18px; }
.done h2 { font-size: 22px; margin-bottom: 8px; }
.done p { color: #4b5563; margin-bottom: 20px; }
.btn-go { background: #16a34a; color: #fff; text-decoration: none; border-radius: 10px; padding: 13px 26px; font-weight: 700; display: inline-block; }

@media (max-width: 720px) {
    .banner-shop { margin-left: 0; text-align: left; }
    .table-wrap { max-height: none; }
    table { min-width: 720px; }
}
</style>
</head>
<body>
<?php if (!empty($test_mode)) : ?>
<div class="testbar">
    ĐANG BẬT CHẾ ĐỘ TEST — hiện là <?php echo esc_html(current_time('H:i')); ?>, ngoài khung giờ
    <?php echo esc_html(TGS_POS_Recon_Gate::WINDOW_START . '–' . TGS_POS_Recon_Gate::WINDOW_END); ?>
    nên bình thường sẽ KHÔNG chặn. Tắt ở <code>Đối chiếu HTSOFT → Cấu hình chặn bán hàng</code>
    (mục "Kiểm tra mọi khung giờ") trước khi chạy thật.
</div>
<?php endif; ?>

<div class="wrap" id="app">

    <div class="banner">
        <div class="banner-icon">!</div>
        <div>
            <h1>Bạn hiện chưa được bán hàng</h1>
            <p>Tồn kho của shop đang lệch so với phần mềm cũ. Hãy rà lại nguyên nhân, rồi tạo phiếu cân hàng để tiếp tục.</p>
        </div>
        <div class="banner-shop">
            Cửa hàng
            <strong><?php echo esc_html($site_code !== '' ? $site_code : '—'); ?></strong>
            <?php echo esc_html($store_name); ?>
        </div>
    </div>

    <div class="msg" id="msg"></div>

    <div class="facts">
        <div class="fact">
            <div class="fact-label">Mặt hàng đang lệch</div>
            <div class="fact-value red" id="factCount"><?php echo count($lines); ?></div>
        </div>
        <div class="fact">
            <div class="fact-label">Hệ thống đang thừa</div>
            <div class="fact-value green">+<?php echo esc_html($fmt($total_over)); ?></div>
        </div>
        <div class="fact">
            <div class="fact-label">Hệ thống đang thiếu</div>
            <div class="fact-value red"><?php echo esc_html($fmt($total_short)); ?></div>
        </div>
        <div class="fact">
            <div class="fact-label">Phần mềm cũ chốt số lúc</div>
            <div class="fact-value" style="font-size:15px">
                <?php echo esc_html(mysql2date('H:i d/m/Y', $snapshot['htsoft_export_at'] ?: $snapshot['scanned_at'])); ?>
            </div>
            <div class="fact-sub">Tồn hệ thống lấy realtime lúc bạn mở trang</div>
        </div>
    </div>

    <div class="steps">
        <div class="step"><b>1. Rà nguyên nhân</b><span>Xem từng dòng lệch bên dưới, đối chiếu với hàng thực tế trên kệ.</span></div>
        <div class="step"><b>2. Ghi giải trình</b><span>Gõ lý do vào cột bên phải. Được phép bỏ trống nếu không rõ nguyên nhân.</span></div>
        <div class="step"><b>3. Tạo phiếu cân hàng</b><span>Tồn hệ thống được đưa về đúng số phần mềm cũ, khoá bán hàng mở ra.</span></div>
    </div>

    <div class="card">
        <div class="general">
            <label for="generalNote">
                Giải trình chung cho cả đợt cân hàng
                <span>không bắt buộc — dùng khi cả loạt chênh lệch có chung một nguyên nhân</span>
            </label>
            <textarea id="generalNote" rows="2"
                placeholder="Ví dụ: hàng nhập chiều qua chưa kịp lên phiếu, kiểm kê lại toàn bộ quầy sữa bột..."><?php
                echo esc_textarea($general);
            ?></textarea>
            <div class="note-state" id="generalState"></div>
        </div>

        <div class="tools">
            <input type="text" id="filter" placeholder="Lọc mã hàng hoặc tên sản phẩm...">
            <button class="btn btn-ghost" id="recheck" type="button">Kiểm tra lại</button>
            <span class="count" id="rowCount"><?php echo count($lines); ?> dòng</span>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th style="width:12%">Mã hàng</th>
                        <th style="width:30%">Tên sản phẩm</th>
                        <th style="width:10%" class="num cmp">Phần mềm cũ</th>
                        <th style="width:10%" class="num cmp">Hệ thống</th>
                        <th style="width:9%" class="num">Lệch</th>
                        <th style="width:29%">Giải trình <span style="font-weight:400;text-transform:none">(không bắt buộc)</span></th>
                    </tr>
                </thead>
                <tbody id="rows">
                <?php foreach ($lines as $line) : ?>
                    <?php
                    $note = isset($draft[$line['sku']]) ? $draft[$line['sku']] : '';
                    $is_over = $line['diff'] > 0;
                    ?>
                    <tr data-search="<?php echo esc_attr(mb_strtolower($line['sku'] . ' ' . $line['name'])); ?>">
                        <td class="sku"><code><?php echo esc_html($line['sku']); ?></code></td>
                        <td class="name" title="<?php echo esc_attr($line['name']); ?>"><?php echo esc_html($line['name']); ?></td>
                        <td class="num cmp"><?php echo esc_html($fmt($line['excel_qty'])); ?></td>
                        <td class="num cmp"><?php echo esc_html($fmt($line['system_qty'])); ?></td>
                        <td class="num diffcell <?php echo $is_over ? 'over' : 'short'; ?>">
                            <?php echo esc_html(($is_over ? '+' : '') . $fmt($line['diff'])); ?>
                        </td>
                        <td class="note">
                            <textarea rows="1" data-sku="<?php echo esc_attr($line['sku']); ?>"
                                placeholder="Vì sao lệch?"><?php echo esc_textarea($note); ?></textarea>
                            <div class="note-state"></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="actionbar">
            <button class="btn btn-main" id="settle" type="button">Tạo phiếu cân hàng cho tất cả</button>
            <span class="pledge">
                Bấm nút này nghĩa là shop <strong>nhận trách nhiệm</strong> với toàn bộ chênh lệch ở trên.
                Phiếu sẽ được ghi lại kèm tên người bấm và thời điểm.
            </span>
        </div>
    </div>
</div>

<script>
(function () {
    var AJAX = <?php echo wp_json_encode($ajax_url); ?>;
    var NONCE = <?php echo wp_json_encode($nonce); ?>;

    function post(action, data, done, fail) {
        var body = new URLSearchParams();
        body.append('action', action);
        body.append('nonce', NONCE);
        Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });

        fetch(AJAX, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success) { done(res.data); }
                else { (fail || function () {})((res && res.data && res.data.message) || 'Có lỗi xảy ra'); }
            })
            .catch(function () { (fail || function () {})('Lỗi kết nối máy chủ'); });
    }

    function message(type, text) {
        var box = document.getElementById('msg');
        box.className = 'msg ' + type;
        box.textContent = text;
    }

    // --- Giải trình: tự lưu sau khi ngừng gõ, không có nút lưu ---
    var timers = {};
    document.getElementById('rows').addEventListener('input', function (e) {
        var el = e.target;
        if (el.tagName !== 'TEXTAREA') { return; }

        var sku = el.getAttribute('data-sku');
        var state = el.parentNode.querySelector('.note-state');
        state.className = 'note-state';
        state.textContent = 'đang gõ...';

        clearTimeout(timers[sku]);
        timers[sku] = setTimeout(function () {
            post('tgs_pos_recon_save_note', { sku: sku, note: el.value }, function () {
                state.className = 'note-state ok';
                state.textContent = 'đã lưu';
            }, function (m) {
                state.textContent = m;
            });
        }, 700);
    });

    // --- Ghi chú chung: cũng tự lưu, dùng chung endpoint với ghi chú từng dòng ---
    var generalTimer = null;
    var generalBox = document.getElementById('generalNote');
    generalBox.addEventListener('input', function () {
        var state = document.getElementById('generalState');
        state.className = 'note-state';
        state.textContent = 'đang gõ...';

        clearTimeout(generalTimer);
        generalTimer = setTimeout(function () {
            post('tgs_pos_recon_save_note', { scope: 'general', note: generalBox.value }, function () {
                state.className = 'note-state ok';
                state.textContent = 'đã lưu';
            }, function (m) {
                state.textContent = m;
            });
        }, 700);
    });

    // Rời ô là lưu ngay, không đợi hết thời gian chờ.
    generalBox.addEventListener('blur', function () {
        if (generalTimer) {
            clearTimeout(generalTimer);
            generalTimer = null;
            post('tgs_pos_recon_save_note', { scope: 'general', note: generalBox.value }, function () {
                var state = document.getElementById('generalState');
                state.className = 'note-state ok';
                state.textContent = 'đã lưu';
            });
        }
    });

    // --- Lọc nhanh ---
    document.getElementById('filter').addEventListener('input', function () {
        var kw = this.value.toLowerCase().trim();
        var shown = 0;
        Array.prototype.forEach.call(document.querySelectorAll('#rows tr'), function (tr) {
            var hit = kw === '' || tr.getAttribute('data-search').indexOf(kw) !== -1;
            tr.style.display = hit ? '' : 'none';
            if (hit) { shown++; }
        });
        document.getElementById('rowCount').textContent = shown + ' dòng';
    });

    // --- Kiểm tra lại: có thể người khác vừa cân hộ, hoặc tồn đã tự khớp ---
    document.getElementById('recheck').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        btn.textContent = 'Đang kiểm tra...';

        post('tgs_pos_recon_state', {}, function (data) {
            if (!data.blocked) {
                showDone('Tồn kho đã khớp. Bạn có thể bán hàng tiếp.');
                return;
            }
            btn.disabled = false;
            btn.textContent = 'Kiểm tra lại';
            message('err', 'Vẫn còn ' + data.diff_count + ' mặt hàng lệch. Tải lại trang để xem danh sách mới nhất.');
        }, function (m) {
            btn.disabled = false;
            btn.textContent = 'Kiểm tra lại';
            message('err', m);
        });
    });

    // --- Tạo phiếu cân hàng ---
    document.getElementById('settle').addEventListener('click', function () {
        var count = document.getElementById('factCount').textContent;
        if (!window.confirm(
            'Tạo phiếu cân hàng cho ' + count + ' mặt hàng đang lệch?\n\n' +
            'Tồn hệ thống sẽ được đưa về đúng số của phần mềm cũ. ' +
            'Shop nhận trách nhiệm với toàn bộ chênh lệch này.'
        )) { return; }

        var btn = this;
        btn.disabled = true;
        btn.textContent = 'Đang tạo phiếu...';

        post('tgs_pos_recon_settle', {}, function (data) {
            showDone(data.message + (data.ledger_code ? ' Mã phiếu: ' + data.ledger_code : ''));
        }, function (m) {
            btn.disabled = false;
            btn.textContent = 'Tạo phiếu cân hàng cho tất cả';
            message('err', m);
        });
    });

    function showDone(text) {
        document.getElementById('app').innerHTML =
            '<div class="card done">' +
                '<div class="done-icon">&#10003;</div>' +
                '<h2>Đã mở khoá bán hàng</h2>' +
                '<p>' + text.replace(/</g, '&lt;') + '</p>' +
                '<a class="btn-go" href="' + window.location.href + '">Vào bán hàng</a>' +
            '</div>';
    }
})();
</script>
</body>
</html>
