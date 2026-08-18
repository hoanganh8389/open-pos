<?php
defined('ABSPATH') || exit;

$tgs_pmf_network = TGS_POS_Manual_Promotion_Fallback::get_network_override();
$tgs_pmf_nonce = wp_create_nonce('tgs_admin_settings_nonce');
?>
<div class="col-12 col-lg-6 mb-4" id="posManualPromotionFallbackSettings">
    <div class="card h-100">
        <div class="card-header">
            <h5 class="mb-0"><i class="bx bx-gift text-primary me-2"></i>Khuyến mại thủ công tạm thời</h5>
        </div>
        <div class="card-body">
            <p class="text-muted mb-4">Dùng khi chính sách từ hệ thống ngoài chưa đồng bộ đủ quà tặng hoặc chiết khấu.</p>

            <div id="posManualPromotionOverrideBanner" class="alert alert-warning py-2 px-3 mb-3" style="<?php echo $tgs_pmf_network['enabled'] ? '' : 'display:none;'; ?>">
                <i class="bx bx-info-circle me-1"></i>
                Đang bị <strong>ghi đè toàn site</strong>, công tắc riêng của website này tạm thời không có tác dụng.
            </div>

            <div class="d-flex justify-content-between align-items-center gap-3">
                <div>
                    <strong>Cho phép thao tác khuyến mại thủ công tại POS</strong><br>
                    <small class="text-muted">Nhân viên có thể chọn quà và nhập chiết khấu theo từng dòng. Mọi thao tác được đánh dấu trên phiếu để đối soát.</small>
                </div>
                <div class="form-check form-switch form-check-primary">
                    <input class="form-check-input feature-toggle" type="checkbox"
                        id="featurePosManualPromotionFallback"
                        data-feature="pos_manual_promotion_fallback"
                        style="width:3rem;height:1.5rem;">
                </div>
            </div>

            <?php if (is_multisite()): ?>
            <hr class="my-3">
            <div class="d-flex justify-content-between align-items-center gap-3">
                <div>
                    <strong>Áp dụng toàn site (ghi đè)</strong><br>
                    <small class="text-muted">Khi bật, giá trị bên dưới áp dụng cho <strong>TẤT CẢ</strong> website, bất kể công tắc riêng từng site. Tắt đi để dùng lại công tắc riêng từng site &mdash; cấu hình riêng vẫn được giữ nguyên.</small>
                </div>
                <div class="form-check form-switch form-check-danger">
                    <input class="form-check-input" type="checkbox" id="posManualPromotionNetworkEnabled"
                        <?php checked($tgs_pmf_network['enabled']); ?>
                        style="width:3rem;height:1.5rem;">
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center gap-3 mt-3" id="posManualPromotionNetworkValueRow"
                style="<?php echo $tgs_pmf_network['enabled'] ? '' : 'opacity:.5;'; ?>">
                <div>
                    <strong>Giá trị ghi đè</strong><br>
                    <small class="text-muted">BẬT = cho phép khuyến mại thủ công ở mọi site. TẮT = khoá khuyến mại thủ công ở mọi site.</small>
                </div>
                <div class="form-check form-switch form-check-primary">
                    <input class="form-check-input" type="checkbox" id="posManualPromotionNetworkValue"
                        <?php checked($tgs_pmf_network['value']); ?>
                        <?php disabled(!$tgs_pmf_network['enabled']); ?>
                        style="width:3rem;height:1.5rem;">
                </div>
            </div>
            <small class="text-muted d-block mt-2">Trạng thái ghi đè lưu chung toàn mạng (network), không theo từng site.</small>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (is_multisite()): ?>
<script>
(function() {
    const AJAX_URL = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
    const NONCE = <?php echo wp_json_encode($tgs_pmf_nonce); ?>;

    document.addEventListener('DOMContentLoaded', function() {
        const enabledToggle = document.getElementById('posManualPromotionNetworkEnabled');
        const valueToggle = document.getElementById('posManualPromotionNetworkValue');
        const valueRow = document.getElementById('posManualPromotionNetworkValueRow');
        const banner = document.getElementById('posManualPromotionOverrideBanner');
        if (!enabledToggle || !valueToggle) return;

        function syncUi(enabled) {
            valueToggle.disabled = !enabled;
            valueRow.style.opacity = enabled ? '1' : '.5';
            if (banner) banner.style.display = enabled ? '' : 'none';
        }

        function notify(message, type) {
            if (typeof TGS_Toast !== 'undefined' && TGS_Toast[type]) {
                TGS_Toast[type](message);
            } else if (message) {
                alert(message);
            }
        }

        async function saveOverride() {
            const enabled = enabledToggle.checked;
            const value = valueToggle.checked;

            try {
                const response = await fetch(AJAX_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: 'tgs_pos_manual_promotion_network_save',
                        nonce: NONCE,
                        override_enabled: enabled ? 1 : 0,
                        override_value: value ? 1 : 0
                    })
                });
                const result = await response.json();

                if (result.success) {
                    syncUi(enabled);
                    notify(result.data?.message, enabled ? 'warning' : 'success');
                } else {
                    notify(result.data?.message || 'Lỗi lưu cấu hình ghi đè toàn site', 'error');
                }
            } catch (err) {
                console.error('Error saving network override:', err);
                notify('Lỗi kết nối khi lưu cấu hình ghi đè toàn site', 'error');
            }
        }

        enabledToggle.addEventListener('change', function() {
            const enabled = enabledToggle.checked;
            const ok = !enabled || confirm(
                'Xác nhận GHI ĐÈ cấu hình khuyến mại thủ công cho TOÀN BỘ website?\n\n' +
                'Công tắc riêng của từng site sẽ tạm thời không có tác dụng cho tới khi bạn tắt ghi đè này.'
            );
            if (!ok) {
                enabledToggle.checked = false;
                return;
            }
            syncUi(enabled);
            saveOverride();
        });

        valueToggle.addEventListener('change', saveOverride);
    });
})();
</script>
<?php endif; ?>
