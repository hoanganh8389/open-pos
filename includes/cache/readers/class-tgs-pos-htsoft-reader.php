<?php
/**
 * Đọc danh mục HTsoft đã mirror về bảng toàn mạng (plugin tgs_htsoft_danhmuc).
 *
 *   employee($nvid)          wp_htsoft_nhanvien  → nhóm `global.employee`
 *   pos_payment_methods()    wp_htsoft_hinhthuctt → nhóm `global.reference`
 *
 * Làm mới: tgs_htsoft_danhmuc bắn do_action('tgs_cache_table_changed', '<bảng>')
 * sau mỗi lần đồng bộ / tick "Hiện POS"; ánh xạ bảng → nhóm nằm ở
 * TGS_Cache_Registry::table_defaults().
 */

defined('ABSPATH') || exit;

class TGS_POS_HTsoft_Reader
{
    /**
     * Nhân viên HTsoft theo NVID.
     *
     * @return array{code:string,name:string}|null
     */
    public static function employee($nvid)
    {
        $nvid = trim((string) $nvid);
        if ($nvid === '') {
            return null;
        }

        $row = TGS_POS_Cache::remember('global.employee', 'htsoft_nv:' . $nvid, function () use ($nvid) {
            global $wpdb;

            $t = $wpdb->base_prefix . 'htsoft_nhanvien';
            if (!TGS_POS_Cache::table_exists($t)) {
                return null;
            }
            $r = $wpdb->get_row($wpdb->prepare("SELECT NVCODE, NVTEN FROM {$t} WHERE NVID=%s", $nvid), ARRAY_A);
            if ($wpdb->last_error !== '') {
                return new WP_Error('tgs_pos_htsoft_reader', $wpdb->last_error);
            }

            return $r ? ['code' => (string) $r['NVCODE'], 'name' => (string) $r['NVTEN']] : null;
        });

        return is_array($row) ? $row : null;
    }

    /**
     * Tên chi nhánh HTsoft theo SRID (wp_htsoft_chinhanh) — nhóm `global.site`.
     * Làm mới khi tgs_htsoft_danhmuc đồng bộ chi nhánh.
     */
    public static function branch_name($srid)
    {
        $srid = trim((string) $srid);
        if ($srid === '') {
            return '';
        }

        $ten = TGS_POS_Cache::remember('global.site', 'htsoft_cn:' . $srid, function () use ($srid) {
            global $wpdb;

            $t = $wpdb->base_prefix . 'htsoft_chinhanh';
            if (!TGS_POS_Cache::table_exists($t)) {
                return '';
            }
            $ten = $wpdb->get_var($wpdb->prepare("SELECT TEN FROM {$t} WHERE SRID=%s", $srid));
            if ($wpdb->last_error !== '') {
                return new WP_Error('tgs_pos_htsoft_reader', $wpdb->last_error);
            }

            return (string) $ten;
        });

        return is_string($ten) ? $ten : '';
    }

    /**
     * Hình thức thanh toán HTsoft được tick "Hiện POS" (show_pos=1), trừ các
     * loại POS đã có nút riêng (Tiền mặt / QR VTB CT / Đa HTTT). "Chuyển khoản" (về TK công ty
     * NHCT09 — khách sàn TMĐT) HIỆN trong Đa HTTT nếu danh mục tick Hiện POS.
     * Dùng cho modal Đa HTTT; value = 'httt_<HTTTID>' để đẩy đúng phiếu thu.
     *
     * @return array<int,array{value:string,htttid:string,label:string,nhid:string,via_bank:int}>
     */
    public static function pos_payment_methods()
    {
        $rows = TGS_POS_Cache::remember('global.reference', 'htsoft_httt:pos:v2', function () {
            global $wpdb;

            $t = $wpdb->base_prefix . 'htsoft_hinhthuctt';
            if (!TGS_POS_Cache::table_exists($t)) {
                return [];
            }
            $rows = $wpdb->get_results(
                "SELECT HTTTID, HTTTTEN, HASDETAIL, PaidByQRCode, NHID FROM {$t}
                  WHERE show_pos=1 AND HTTTTEN NOT IN (N'Tiền mặt', N'QR VTB CT', N'Đa HTTT')
                  ORDER BY SortOrder, HTTTTEN",
                ARRAY_A
            );
            if ($wpdb->last_error !== '') {
                return new WP_Error('tgs_pos_htsoft_reader', $wpdb->last_error);
            }

            $out = [];
            foreach ((array) $rows as $r) {
                $out[] = [
                    'value'    => 'httt_' . $r['HTTTID'],
                    'htttid'   => (string) $r['HTTTID'],
                    'label'    => (string) $r['HTTTTEN'],
                    'nhid'     => (string) ($r['NHID'] ?? ''),
                    'via_bank' => (int) ($r['HASDETAIL'] ?? 0) ? 1 : 0,
                ];
            }

            return $out;
        });

        return is_array($rows) ? $rows : [];
    }
}
