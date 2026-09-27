<?php
/**
 * MÀN HƯỚNG DẪN KIỂM HÀNG — training cho nhân viên cửa hàng.
 *
 * Nội dung tĩnh, viết cho người bán hàng đọc trên điện thoại: câu ngắn, từng
 * bước, có ví dụ và minh hoạ đúng giao diện thật của màn Kiểm hàng
 * (man-kiem-hang.php). Sửa luồng kiểm hàng thì sửa cả trang này.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php tgs_mv2_head('Hướng dẫn kiểm hàng', ['back' => 'mobileBack()']); ?>

<div class="m-body msg-body">

    <div class="msg-hero">
        <div class="msg-hero__title">Kiểm hàng là gì?</div>
        <p>Là <b>đếm hàng thật trên kệ và trong kho</b>, rồi so với số tồn trên phần mềm. Số khớp thì yên tâm; lệch thì báo quản lý để xử lý sớm.</p>
    </div>

    <?php // ─── 1. Chọn kiểu kiểm ───────────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">1</div>
        <div class="msg-sec__body">
            <h4>Chọn kiểu kiểm</h4>
            <div class="msg-choice msg-choice--special">
                <b>Kiểm đặc biệt</b> — làm <u>mỗi ngày</u> (cuối ca hoặc đầu ca).
                <span>Chỉ hiện những mã <b>hôm nay có nhập, xuất, bán, điều chỉnh</b>. Mã không đụng tới thì hôm nay không cần đếm. Nhanh, ít mã.</span>
            </div>
            <div class="msg-choice msg-choice--full">
                <b>Kiểm tổng cửa hàng</b> — khi <u>quản lý yêu cầu</u> (định kỳ).
                <span>Hiện <b>toàn bộ</b> mã của shop. Lâu hơn, nên chia nhau mỗi người một dãy kệ.</span>
            </div>
            <p class="msg-tip">Danh sách trống ở Kiểm đặc biệt = hôm nay chưa có mã nào phát sinh → không cần kiểm.</p>
            <div class="msg-choice msg-choice--yesterday">
                <b>Hôm qua bận chưa kiểm?</b> — bấm <u>Kiểm lại hàng hôm qua</u> ở trang chủ
                (hoặc nút <b>Hôm qua</b> trong màn Kiểm đặc biệt).
                <span>Phần mềm hỏi lại <i>"Bạn muốn kiểm lại hàng của HÔM QUA?"</i> → bấm <b>OK</b>. Danh sách là các mã có nhập, xuất, bán <b>hôm qua</b>; số tồn hiện là <b>số mới nhất bây giờ</b> — cứ đếm hàng trên kệ và so với số đó như bình thường.</span>
            </div>
        </div>
    </div>

    <?php // ─── 2. Đọc số ───────────────────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">2</div>
        <div class="msg-sec__body">
            <h4>Đọc số tồn cho đúng</h4>
            <p>Mỗi mã hiện số theo <b>đơn vị bán</b> (lốc, thùng, vỉ…) để đếm trên kệ cho dễ:</p>
            <div class="msg-demo">
                <div class="msg-demo__name">Sữa Nutricare Gold 200ml</div>
                <div class="msc-qty">
                    <b>16</b><span class="msc-qty__u">Lốc_6</span><span class="msc-qty__r">+4 Hộp lẻ</span>
                </div>
                <div class="msg-demo__small">SL nhỏ nhất: 100 Hộp</div>
            </div>
            <p>Nghĩa là: đếm được <b>16 lốc nguyên</b> (mỗi lốc 6 hộp) <b>và 4 hộp lẻ</b> — tổng 16 × 6 + 4 = <b>100 hộp</b>.</p>
            <ul class="msg-list">
                <li><b>Số đen to</b>: số lốc / thùng / vỉ nguyên.</li>
                <li><span class="msg-chip msg-chip--u">Nhãn tím</span>: đơn vị bán.</li>
                <li><span class="msg-chip msg-chip--r">Nhãn cam</span>: số hộp <b>lẻ</b> không đủ 1 lốc.</li>
                <li><b>SL nhỏ nhất</b>: tổng quy ra hộp / lon — dùng khi cần đối chiếu.</li>
                <li>Số <span style="color:#DC2626;font-weight:800">màu đỏ (âm)</span> = phần mềm đang sai → <b>báo quản lý ngay</b>.</li>
            </ul>
        </div>
    </div>

    <?php // ─── 3. Các bước ─────────────────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">3</div>
        <div class="msg-sec__body">
            <h4>Các bước đi kiểm</h4>
            <ol class="msg-steps">
                <li>Mở màn hình: <b>Trang chủ → Kiểm hàng → Kiểm đặc biệt</b> (hoặc Kiểm tổng).</li>
                <li>Danh sách <b>xếp theo nhóm hàng</b> — đi theo từng kệ, xong kệ này mới sang kệ khác.</li>
                <li>Đếm hàng <b>trên kệ + trong kho</b> của mã đó.</li>
                <li><b>Đếm khớp</b> → bấm ô
                    <span class="msg-ico msg-ico--check"><?php echo tgs_mv2_icon('check'); ?></span>
                    bên trái. Thẻ chuyển <b style="color:#16A34A">màu xanh</b> là xong.</li>
                <li><b>Chưa khớp / chưa đếm xong</b> → bấm
                    <span class="msg-ico"><?php echo tgs_mv2_icon('note'); ?></span>
                    bên phải để <b>ghi chú</b>. Ví dụ: <i>"Kệ có 1 thùng, vào kho tìm thêm 1 thùng"</i>.</li>
                <li>Theo dõi thanh <b>"Đã kiểm 12/40"</b> trên cùng — tới hết là xong.</li>
                <li>Bấm <b>Chưa kiểm</b> để lọc ra những mã còn sót.</li>
            </ol>
        </div>
    </div>

    <?php // ─── 4. Quét mã ──────────────────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">4</div>
        <div class="msg-sec__body">
            <h4>Quét mã vạch xem tồn</h4>
            <p>Đi ngang kệ thấy mã nào nghi ngờ (kể cả <b>không có</b> trong danh sách hôm nay): bấm
                <span class="msg-ico"><?php echo tgs_mv2_icon('scan'); ?></span>
                rồi quét vỏ hộp.</p>
            <ul class="msg-list">
                <li>Hiện ngay <b>tồn mới nhất</b> của mã đó trong một hộp riêng.</li>
                <li>Có nút <b>Đánh dấu đã kiểm</b> và <b>Ghi chú</b> luôn trong hộp.</li>
                <li>Danh sách đang kiểm <b>đứng yên</b>, không bị nhảy — đóng hộp là quay lại đúng chỗ cũ.</li>
                <li>Quét ở đây <b>không thêm vào giỏ bán hàng</b>.</li>
            </ul>
            <p class="msg-tip">Không tìm thấy khi quét? Gõ mã hoặc tên vào ô <b>Tìm</b> (gõ không dấu cũng được).</p>
        </div>
    </div>

    <?php // ─── 5. Đang kiểm có khách mua ────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">5</div>
        <div class="msg-sec__body">
            <h4>Đang kiểm mà có khách mua</h4>
            <p>Số tồn thay đổi ngay khi bán. Trước khi đếm lại mã vừa bán, bấm
                <span class="msg-ico"><?php echo tgs_mv2_icon('refresh'); ?></span>
                <b>Làm mới</b> ở góc trên bên phải để lấy số mới nhất. Dòng <b>"Số liệu lúc 09:15"</b> dưới tiêu đề cho biết số đang xem là của lúc nào.</p>
        </div>
    </div>

    <?php // ─── 6. Nhiều người cùng kiểm ─────────────────────────────────── ?>
    <div class="msg-sec">
        <div class="msg-sec__num">6</div>
        <div class="msg-sec__body">
            <h4>Nhiều người cùng kiểm</h4>
            <ul class="msg-list">
                <li><b>Chia kệ trước</b> — mỗi người một dãy, không đếm trùng.</li>
                <li>Dấu tích và ghi chú <b>dùng chung</b> cho cả shop. Bấm <b>Làm mới</b> để thấy phần người khác đã kiểm.</li>
                <li>Mỗi mã <b>chỉ một người ghi chú</b> — hai người cùng ghi thì ghi chú lưu sau sẽ thay ghi chú trước.</li>
            </ul>
        </div>
    </div>

    <?php // ─── 7. Nhớ kỹ ────────────────────────────────────────────────── ?>
    <div class="msg-sec msg-sec--warn">
        <div class="msg-sec__num">!</div>
        <div class="msg-sec__body">
            <h4>Nhớ kỹ</h4>
            <ul class="msg-list">
                <li>Chỉ bấm <b>✓ khi đã đếm thật</b> — dấu tích là để cả shop biết mã nào đã kiểm xong.</li>
                <li>Thấy lệch: <b>ghi chú rõ</b> rồi <b>báo quản lý / kế toán</b>. <b>Không tự sửa</b> số trên phần mềm.</li>
                <li>Camera không mở: cho phép quyền <b>Camera</b> cho trình duyệt / ứng dụng rồi thử lại.</li>
            </ul>
        </div>
    </div>

    <div style="height:12px"></div>
</div>

<div class="m-foot">
    <button type="button" class="m-btn m-btn--primary" x-on:click="mscOpen('special')">
        <?php echo tgs_mv2_icon('check', ''); ?>
        <span>Bắt đầu Kiểm đặc biệt</span>
    </button>
</div>
