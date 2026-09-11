<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * SỐ PHIẾU XUẤT lấy TỪ HTsoft (gốc) theo chi nhánh của site đang bán.
 *
 * ── VÌ SAO ──────────────────────────────────────────────────────────────────
 * Số phiếu phải ĐỒNG NHẤT với HTsoft: để HTsoft cấp, bên mình chỉ hiển thị lại,
 * không tự sính số. HTsoft cấp qua sp_GetMaxCode2 (FLAG=3 = BHDCODE), dạng
 * {prefix}AA{số} với prefix = LEFT(SHOWROOM.TEN, 5) — trùng đúng dạng mã bên
 * mình đang mirror (26001AA12161 ↔ CNTESAA00066).
 *
 * sp_GetMaxCode2 là MAX+1, KHÔNG tiêu số: gọi bao nhiêu lần vẫn ra cùng một số
 * cho tới khi có phiếu thật được lưu vào HTsoft. Nên gọi mỗi lần mở tab hóa đơn
 * mới là an toàn — nhiều tab thấy cùng một số, chống trùng dồn về lúc lưu (tạo
 * ở HTsoft trước rồi mới ghi local — nhiệm vụ của bước tạo hóa đơn).
 *
 * Endpoint mở tab mới trả về ['sale_code' => ..., 'srid', 'branch', ...] — mở
 * rộng thêm thông tin chi nhánh sau này chỉ cần bồi vào branch()/context().
 */
class TGS_POS_HTsoft_Sale_Code
{
    /** Cổng HTsoft + mapping chi nhánh đã sẵn sàng chưa. */
    public static function ready(): bool
    {
        return class_exists('TGS_HTsoft_Client')
            && class_exists('TGS_HTsoft_Config')
            && class_exists('TGS_DM_Site');
    }

    /**
     * Chi nhánh HTsoft của SITE đang bán: srid + prefix (LEFT(TEN,5)) + tên.
     * prefix rỗng = site chưa map chi nhánh (Cấu trúc Multisite) hoặc chưa đồng
     * bộ danh mục Chi nhánh.
     */
    public static function branch(): array
    {
        global $wpdb;

        $srid = class_exists('TGS_DM_Site') ? (string) (TGS_DM_Site::htsoft_srid() ?: '') : '';
        $prefix = '';
        $ten = '';

        if ($srid !== '') {
            $t = $wpdb->base_prefix . 'htsoft_chinhanh'; // global: chung toàn network
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) {
                $ten = (string) $wpdb->get_var($wpdb->prepare("SELECT TEN FROM {$t} WHERE SRID=%s", $srid));
                if ($ten !== '') {
                    $prefix = strtoupper(mb_substr($ten, 0, 5));
                }
            }
        }

        return ['srid' => $srid, 'prefix' => $prefix, 'prefix_len' => 5, 'ten' => $ten];
    }

    /**
     * Số phiếu xuất KẾ TIẾP HTsoft đang cấp cho chi nhánh này (BHDCODE, FLAG=3).
     * Trả '' khi chưa lấy được (site chưa map chi nhánh / cổng chưa sẵn / lỗi SQL)
     * — caller tự quyết fallback.
     */
    public static function next(): string
    {
        if (!self::ready()) {
            return '';
        }
        $b = self::branch();
        if ($b['prefix'] === '') {
            return '';
        }
        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            $code = $client->getNextBhdCode($b['prefix'], 3, (int) $b['prefix_len']);
            return trim((string) $code);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Gói thông tin mở 1 tab hóa đơn mới. Hiện chỉ có số phiếu + chi nhánh;
     * sau cần thêm gì (kho mặc định, ca, tỉ giá...) bồi thêm vào đây.
     * Trả ['ok'=>bool, 'sale_code'=>string, 'srid'=>..., 'branch'=>...].
     */
    public static function new_invoice_context(): array
    {
        $b = self::branch();
        $code = self::next();
        return [
            'ok'        => $code !== '',
            'sale_code' => $code,
            'srid'      => $b['srid'],
            'branch'    => $b['ten'],
        ];
    }
}
