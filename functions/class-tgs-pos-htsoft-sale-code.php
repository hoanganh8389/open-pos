<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Chi nhánh HTsoft của site đang bán (srid + prefix mã + tên) — đọc từ danh mục chi nhánh đã đồng bộ.
 * Dùng cho nút "Đẩy phiếu BT lên SO (API)" và phiếu yêu cầu mua hàng.
 * (Hỏi HTsoft cấp số phiếu kế tiếp đã bỏ 20/10/2026 — mã phiếu do TGS_POS_Sale_Code cấp, kế thừa nhập tay.)
 */
class TGS_POS_HTsoft_Sale_Code
{
    /**
     * Chi nhánh HTsoft của SITE đang bán: srid + prefix (LEFT(TEN,5)) + tên.
     * prefix rỗng = site chưa map chi nhánh (Cấu trúc Multisite) hoặc chưa đồng
     * bộ danh mục Chi nhánh.
     */
    public static function branch(): array
    {
        $srid = class_exists('TGS_DM_Site') ? (string) (TGS_DM_Site::htsoft_srid() ?: '') : '';
        $prefix = '';

        // Tên chi nhánh qua cache global.site (đồng bộ chi nhánh HTsoft tự làm mới).
        $ten = class_exists('TGS_POS_HTsoft_Reader') ? TGS_POS_HTsoft_Reader::branch_name($srid) : '';
        if ($ten !== '') {
            $prefix = strtoupper(mb_substr($ten, 0, 5));
        }

        return ['srid' => $srid, 'prefix' => $prefix, 'prefix_len' => 5, 'ten' => $ten];
    }
}
