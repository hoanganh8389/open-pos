<?php

/**
 * Trang chọn GIAO DIỆN MÀN BÁN HÀNG cho site này.
 *
 * Lựa chọn lưu bằng option nên mỗi website tự quyết — shop này để Trung Thu,
 * shop kia vẫn mặc định. Xem TGS_POS_Shop_Theme.
 */

if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

/*
 * Mở được trang này nghĩa là đã biết có tính năng — tắt phần tô nổi bật ở nút
 * menu. Ghi nhận lúc MỞ chứ không phải lúc lưu: xem xong không đổi gì thì cũng
 * đã biết rồi.
 */
if (class_exists('TGS_POS_Shop_Theme')) {
    TGS_POS_Shop_Theme::mark_seen();
}

$nonce = wp_create_nonce('tmd_pos_nonce');
/*
 * DÙNG selectable() VÀ saved_key(), KHÔNG DÙNG themes()/active_key().
 *
 *   selectable() — bỏ hai bản màn chạm ra khỏi menu. Chúng tự bật theo bề
 *                  ngang màn đang mở, không ai chọn và cũng không lưu được.
 *   saved_key()  — cái ĐÃ LƯU cho máy quầy. Nếu lấy active_key() thì mở
 *                  chính trang này bằng điện thoại sẽ thấy "Đang dùng" nhảy
 *                  đi đâu mất — vì lúc đó giao diện đang chạy là bản điện
 *                  thoại, không có trong danh sách này.
 */
$themes = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::selectable() : [];
$active_key = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::saved_key() : 'mac_dinh';
$default_key = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::DEFAULT_KEY : 'mac_dinh';

tgs_pos_layout_header('Giao diện bán hàng', 'shop_theme');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-6 pb-10">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap"><h1 class="pos-page-title">Giao diện bán hàng</h1></div>
        <div class="pos-page-topbar-actions">
        <button type="button" id="shop-theme-reset"
            class="pos-btn pos-btn-sm pos-btn-secondary"
            <?php echo $active_key === $default_key ? 'disabled' : ''; ?>>
            Quay lại mặc định
        </button>
        </div>
    </div>
    <p class="text-sm text-gray-500 mb-2">
        Chỉ đổi nền và màu của màn bán hàng. Cách bán, tính tiền và tồn kho không đổi.
        Lựa chọn này chỉ áp dụng cho <strong><?php echo esc_html(get_bloginfo('name')); ?></strong>,
        các website khác vẫn giữ giao diện riêng của họ.
    </p>
    <p class="text-sm text-gray-500 mb-5">
        Đây là giao diện của <strong>máy bán hàng ở quầy</strong>. Mở màn bán hàng bằng
        điện thoại hay máy tính bảng thì hệ thống tự chuyển sang bản dành cho màn đó
        — không cần chọn gì, và cũng không làm đổi lựa chọn đã lưu ở đây.
    </p>

    <div class="shop-theme-grid">
        <?php foreach ($themes as $key => $theme) :
            // Ảnh nếu có, không thì dải màu của chính giao diện đó
            $preview = TGS_POS_Shop_Theme::preview_style($theme);
            $is_active = ($key === $active_key);
        ?>
            <button type="button" class="shop-theme-card<?php echo $is_active ? ' is-active' : ''; ?>"
                data-theme-key="<?php echo esc_attr($key); ?>"
                aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>">
                <span class="shop-theme-card__preview"
                    <?php if ($preview) : ?>style="background-image:<?php echo esc_attr($preview); ?>;" <?php endif; ?>>
                    <?php if (!$preview) : ?>
                        <span class="shop-theme-card__plain">Nền trắng</span>
                    <?php endif; ?>
                </span>
                <span class="shop-theme-card__body">
                    <span class="shop-theme-card__name">
                        <?php echo esc_html($theme['label'] ?? $key); ?>
                        <?php if ($key === $default_key) : ?>
                            <span class="shop-theme-card__tag">mặc định</span>
                        <?php endif; ?>
                    </span>
                    <span class="shop-theme-card__note"><?php echo esc_html($theme['note'] ?? ''); ?></span>
                </span>
                <span class="shop-theme-card__state"><?php echo $is_active ? 'Đang dùng' : 'Chọn'; ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <p class="text-xs text-gray-400 mt-4">
        Muốn xem thử trước khi lưu: mở màn bán hàng rồi thêm
        <code>?shop_theme=trung_thu</code> vào cuối địa chỉ — chỉ mình bạn thấy, không ai bị ảnh hưởng.
    </p>

    <!--
        Hộp xác nhận: đổi giao diện là tải lại cả màn bán hàng, nên phải hỏi
        trước. Bấm nhầm một cái mà màn hình tự tải lại giữa lúc đang bán thì
        nhân viên không hiểu chuyện gì vừa xảy ra.
    -->
    <div id="shop-theme-confirm" class="shop-theme-confirm" style="display:none;">
        <div class="shop-theme-confirm__backdrop" data-theme-cancel="1"></div>
        <div class="shop-theme-confirm__box" role="dialog" aria-modal="true">
            <h3 class="shop-theme-confirm__title">Đổi giao diện bán hàng?</h3>
            <p class="shop-theme-confirm__text">
                Chuyển sang <strong id="shop-theme-confirm-name">—</strong>.
                Màn bán hàng sẽ được tải lại ngay để áp dụng.
            </p>
            <p class="shop-theme-confirm__note">
                Hoá đơn đang làm dở sẽ được giữ nguyên.
            </p>
            <div class="shop-theme-confirm__actions">
                <button type="button" class="shop-theme-btn" data-theme-cancel="1">Để sau</button>
                <button type="button" class="shop-theme-btn shop-theme-btn--primary"
                    id="shop-theme-confirm-ok">Đổi và tải lại</button>
            </div>
        </div>
    </div>

    <div id="shop-theme-toast" class="shop-theme-toast" style="display:none;"></div>
</div>

<style>
    .shop-theme-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
        gap: 14px;
    }

    .shop-theme-card {
        display: flex;
        flex-direction: column;
        text-align: left;
        border: 2px solid #e5e7eb;
        border-radius: 14px;
        background: #fff;
        overflow: hidden;
        cursor: pointer;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .shop-theme-card:hover {
        border-color: var(--pos-accent, #0891b2);
        box-shadow: 0 6px 18px rgba(15, 23, 42, .08);
    }

    .shop-theme-card.is-active {
        border-color: var(--pos-accent, #0891b2);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--pos-accent, #0891b2) 18%, transparent);
    }

    .shop-theme-card__preview {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 120px;
        background: #f1f5f9 center/cover no-repeat;
    }

    .shop-theme-card__plain {
        font-size: 12px;
        font-weight: 700;
        color: #94a3b8;
    }

    .shop-theme-card__body {
        display: grid;
        gap: 3px;
        padding: 12px 14px 4px;
    }

    .shop-theme-card__name {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 14.5px;
        font-weight: 700;
        color: #0f172a;
    }

    .shop-theme-card__tag {
        padding: 1px 7px;
        border-radius: 999px;
        background: #f1f5f9;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #64748b;
    }

    .shop-theme-card__note {
        font-size: 12px;
        color: #64748b;
    }

    .shop-theme-card__state {
        padding: 8px 14px 12px;
        font-size: 12.5px;
        font-weight: 700;
        color: #64748b;
    }

    .shop-theme-card.is-active .shop-theme-card__state {
        color: var(--pos-accent, #0891b2);
    }

    .shop-theme-confirm {
        position: fixed;
        inset: 0;
        z-index: 10000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .shop-theme-confirm__backdrop {
        position: absolute;
        inset: 0;
        background: rgba(2, 6, 23, .45);
    }

    .shop-theme-confirm__box {
        position: relative;
        width: min(400px, 100%);
        padding: 20px;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 24px 60px rgba(15, 23, 42, .3);
    }

    .shop-theme-confirm__title {
        margin: 0 0 8px;
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
    }

    .shop-theme-confirm__text {
        margin: 0 0 4px;
        font-size: 13.5px;
        color: #334155;
    }

    .shop-theme-confirm__note {
        margin: 0 0 16px;
        font-size: 12px;
        color: #64748b;
    }

    .shop-theme-confirm__actions {
        display: flex;
        gap: 10px;
    }

    .shop-theme-btn {
        flex: 1;
        height: 40px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        font-size: 13.5px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
    }

    .shop-theme-btn:hover {
        background: #f8fafc;
    }

    .shop-theme-btn--primary {
        border-color: var(--pos-accent, #0891b2);
        background: var(--pos-accent, #0891b2);
        color: #fff;
    }

    .shop-theme-btn--primary:disabled {
        opacity: .6;
        cursor: not-allowed;
    }

    .shop-theme-toast {
        position: fixed;
        right: 18px;
        bottom: 18px;
        z-index: 9999;
        padding: 11px 16px;
        border-radius: 10px;
        background: #0f172a;
        color: #fff;
        font-size: 13px;
        font-weight: 600;
        box-shadow: 0 10px 30px rgba(15, 23, 42, .28);
    }
</style>

<script>
    (function () {
        var ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
        var nonce = <?php echo wp_json_encode($nonce); ?>;
        var defaultKey = <?php echo wp_json_encode($default_key); ?>;

        var grid = document.querySelector('.shop-theme-grid');
        var resetBtn = document.getElementById('shop-theme-reset');
        var toast = document.getElementById('shop-theme-toast');

        var confirmBox = document.getElementById('shop-theme-confirm');
        var confirmName = document.getElementById('shop-theme-confirm-name');
        var confirmOk = document.getElementById('shop-theme-confirm-ok');

        var pendingKey = '';
        var busy = false;

        function say(text) {
            toast.textContent = text;
            toast.style.display = 'block';
            window.clearTimeout(say._t);
            say._t = window.setTimeout(function () { toast.style.display = 'none'; }, 3200);
        }

        function labelOf(key) {
            var card = grid.querySelector('[data-theme-key="' + key + '"]');
            var name = card && card.querySelector('.shop-theme-card__name');
            return name ? name.childNodes[0].textContent.trim() : key;
        }

        function askConfirm(key) {
            if (busy) return;
            pendingKey = key;
            confirmName.textContent = labelOf(key);
            confirmBox.style.display = 'flex';
            confirmOk.focus();
        }

        function closeConfirm() {
            confirmBox.style.display = 'none';
            pendingKey = '';
        }

        function apply(key) {
            if (busy) return;
            busy = true;
            confirmOk.disabled = true;
            confirmOk.textContent = 'Đang đổi…';

            var data = new FormData();
            data.append('action', 'tgs_pos_save_shop_theme');
            data.append('nonce', nonce);
            data.append('theme', key);

            fetch(ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (payload) {
                    if (!payload || !payload.success) {
                        throw new Error((payload && payload.data && payload.data.message) || 'Không lưu được.');
                    }

                    /*
                     * Tải lại CẢ CỬA SỔ, không chỉ khung này.
                     *
                     * Trang cấu hình chạy trong khung con của màn bán hàng. Tải
                     * lại mỗi khung con thì giao diện mới không áp vào đâu cả —
                     * người dùng lưu xong nhìn màn cũ, tưởng bấm hụt.
                     */
                    (window.top || window).location.reload();
                })
                .catch(function (err) {
                    say(err.message || 'Không lưu được.');
                    busy = false;
                    confirmOk.disabled = false;
                    confirmOk.textContent = 'Đổi và tải lại';
                    closeConfirm();
                });
        }

        grid.addEventListener('click', function (event) {
            var card = event.target.closest('.shop-theme-card');
            if (!card) return;

            // Đang dùng rồi thì bấm lại chẳng để làm gì, đừng bắt tải lại trang
            if (card.classList.contains('is-active')) return;

            askConfirm(card.dataset.themeKey);
        });

        resetBtn.addEventListener('click', function () { askConfirm(defaultKey); });

        confirmOk.addEventListener('click', function () {
            if (pendingKey) apply(pendingKey);
        });

        confirmBox.addEventListener('click', function (event) {
            if (event.target.closest('[data-theme-cancel]')) closeConfirm();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && confirmBox.style.display !== 'none' && !busy) {
                closeConfirm();
            }
        });
    }());
</script>

<?php tgs_pos_layout_footer(); ?>
