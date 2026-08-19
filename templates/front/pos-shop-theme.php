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

$nonce = wp_create_nonce('tmd_pos_nonce');
$themes = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::themes() : [];
$active_key = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::active_key() : 'mac_dinh';
$default_key = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::DEFAULT_KEY : 'mac_dinh';

tgs_pos_layout_header('Giao diện bán hàng', 'shop_theme');
?>

<div class="flex-1 overflow-y-auto p-6 pb-10">
    <div class="flex items-center justify-between mb-1">
        <h1 class="text-xl font-bold pos-accent mb-0">Giao diện bán hàng</h1>
        <button type="button" id="shop-theme-reset"
            class="pos-btn pos-btn-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50"
            <?php echo $active_key === $default_key ? 'disabled' : ''; ?>>
            Quay lại mặc định
        </button>
    </div>
    <p class="text-sm text-gray-500 mb-5">
        Chỉ đổi nền và màu của màn bán hàng. Cách bán, tính tiền và tồn kho không đổi.
        Lựa chọn này chỉ áp dụng cho <strong><?php echo esc_html(get_bloginfo('name')); ?></strong>,
        các website khác vẫn giữ giao diện riêng của họ.
    </p>

    <div class="shop-theme-grid">
        <?php foreach ($themes as $key => $theme) :
            $preview = TGS_POS_Shop_Theme::preview_url($theme);
            $is_active = ($key === $active_key);
        ?>
            <button type="button" class="shop-theme-card<?php echo $is_active ? ' is-active' : ''; ?>"
                data-theme-key="<?php echo esc_attr($key); ?>"
                aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>">
                <span class="shop-theme-card__preview"
                    <?php if ($preview) : ?>style="background-image:url('<?php echo esc_url($preview); ?>');" <?php endif; ?>>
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
        var busy = false;

        function say(text) {
            toast.textContent = text;
            toast.style.display = 'block';
            window.clearTimeout(say._t);
            say._t = window.setTimeout(function () { toast.style.display = 'none'; }, 2600);
        }

        /* Vẽ lại trạng thái các thẻ mà không tải lại trang */
        function markActive(key) {
            grid.querySelectorAll('.shop-theme-card').forEach(function (card) {
                var on = card.dataset.themeKey === key;
                card.classList.toggle('is-active', on);
                card.setAttribute('aria-pressed', on ? 'true' : 'false');
                card.querySelector('.shop-theme-card__state').textContent = on ? 'Đang dùng' : 'Chọn';
            });
            resetBtn.disabled = (key === defaultKey);
        }

        function apply(key) {
            if (busy) return;
            busy = true;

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
                    markActive(payload.data.theme);
                    /*
                     * Màn bán hàng nằm ở tab/khung khác nên KHÔNG tự đổi theo.
                     * Nói thẳng là phải tải lại, đừng để nhân viên lưu xong nhìn
                     * màn cũ rồi tưởng bấm hụt.
                     */
                    say('Đã lưu. Tải lại màn bán hàng để thấy giao diện mới.');
                })
                .catch(function (err) { say(err.message || 'Không lưu được.'); })
                .finally(function () { busy = false; });
        }

        grid.addEventListener('click', function (event) {
            var card = event.target.closest('.shop-theme-card');
            if (card) apply(card.dataset.themeKey);
        });

        resetBtn.addEventListener('click', function () { apply(defaultKey); });
    }());
</script>

<?php tgs_pos_layout_footer(); ?>
