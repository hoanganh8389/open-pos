<?php
/**
 * Cấu hình ĐẨY "Yêu-cầu-chuyển-kho (SO)" từ POS sang HTsoft (Đợt 2).
 *
 * CHỈ còn công tắc RIÊNG theo shop — lưu **option theo blog** `tgs_htsoft_so_push_enabled`
 * ('1'|'0'), NHẤT QUÁN với các công tắc đẩy khác (bán/chuyển kho/điều chỉnh/VAT), bật/tắt
 * ngay tại trang "Cấu hình đẩy phiếu" (tgs_htsoft_danhmuc). MẶC ĐỊNH TẮT.
 *
 * KHÁCH HÀNG + LÝ DO của SO nay chọn TRÊN FORM tạo phiếu (lưu theo từng phiếu ở
 * global_po_adjustment.htsoft_kh_code/reason_code) — KHÔNG cấu hình chung nữa.
 */
if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Transfer_SO_Config
{
    /** Option công tắc đẩy SO — THEO BLOG. Đồng bộ với TGS_DM_Admin::OPT_SO_PUSH_ENABLED. */
    const OPT_ENABLED = 'tgs_htsoft_so_push_enabled';

    /** Shop này có bật đẩy SO không? (option theo blog) */
    public static function is_enabled($blog_id = null): bool
    {
        $blog_id = (int) ($blog_id ?: get_current_blog_id());
        return (string) TGS_POS_Site::opt($blog_id, self::OPT_ENABLED, '') === '1';
    }

    /** Bật/tắt cho 1 blog. */
    public static function set_enabled(int $blog_id, bool $on): void
    {
        TGS_POS_Site::set($blog_id, self::OPT_ENABLED, $on ? '1' : '0');
    }
}
