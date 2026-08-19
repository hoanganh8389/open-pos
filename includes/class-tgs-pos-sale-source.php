<?php

/**
 * NGUỒN BÁN — khách biết tới shop / đặt hàng qua đâu.
 *
 * Thay cho ô "Hình thức giao hàng" cũ ở thanh thông tin phiếu. Danh sách lấy
 * đúng theo phần mềm cũ (HTsoft) để dữ liệu hai bên còn đối chiếu được.
 *
 * ── VÌ SAO DANH SÁCH NẰM Ở PHP ─────────────────────────────────────────────
 *
 * Giao diện đổ ra select, còn server phải chặn giá trị lạ trước khi ghi vào
 * sổ. Hai nơi cùng cần một danh sách — để hai bản thì thêm một nguồn mới ở
 * giao diện xong server lại từ chối, mà chẳng ai hiểu vì sao.
 *
 * Muốn thêm/bớt nguồn cho một shop:
 *     add_filter('tgs_pos_sale_source_options', function ($list) { … });
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Sale_Source
{
    /**
     * Mặc định là "Gần shop": phần lớn đơn tại quầy là khách đi ngang qua.
     * Để mặc định đúng với thực tế thì nhân viên khỏi phải chọn cho hầu hết
     * đơn — chọn tay mọi đơn là kiểu gì cũng có ngày chọn bừa cho xong.
     */
    const DEFAULT_SOURCE = 'Gần shop';

    /** Khoá trong cột JSON `local_ledger_advance_meta`. */
    const META_KEY = 'pos_sale_source';

    /**
     * Danh sách nguồn bán, theo đúng thứ tự hiện trong phần mềm cũ.
     *
     * Lưu ý: phần mềm cũ hiện "Facebook CN)" — dấu ngoặc thừa là lỗi gõ bên đó,
     * ở đây ghi đúng là "Facebook CN".
     */
    public static function options()
    {
        $options = [
            'Gần shop',
            'Giới thiệu',
            'Hotline',
            'Zalo',
            'Website',
            'Khác',
            'Facebook CT',
            'Facebook CN',
            'IG-Tik Tok CT',
            'IG-Tik Tok CN',
            'Livestream CT',
            'Livestream CN',
            'TMĐT-Shopee',
            'TMĐT-Lazada',
        ];

        $options = apply_filters('tgs_pos_sale_source_options', $options);
        $options = is_array($options) ? array_values(array_filter(array_map('strval', $options))) : [];

        // Mất sạch danh sách thì vẫn phải còn đúng một lựa chọn hợp lệ, không
        // để select rỗng rồi đơn nào cũng lưu nguồn trống.
        return $options ? $options : [self::DEFAULT_SOURCE];
    }

    /**
     * Chuẩn hoá giá trị nhận từ trình duyệt.
     *
     * Giá trị lạ (gõ tay qua devtool, hoặc bản cũ gửi lên "Tại chỗ") thì quy về
     * mặc định chứ KHÔNG ghi nguyên trạng: cột này sinh ra để lọc và đối chiếu,
     * lẫn vài giá trị rác là báo cáo sai mà không ai biết.
     */
    public static function sanitize($value)
    {
        $value = sanitize_text_field((string) $value);
        $value = trim($value);

        if ($value === '') {
            return self::DEFAULT_SOURCE;
        }

        $options = self::options();
        if (in_array($value, $options, true)) {
            return $value;
        }

        // So không phân biệt hoa thường / khoảng trắng thừa, cho đỡ khắt khe
        foreach ($options as $option) {
            if (function_exists('mb_strtolower')) {
                if (mb_strtolower($option, 'UTF-8') === mb_strtolower($value, 'UTF-8')) {
                    return $option;
                }
                continue;
            }
            if (strtolower($option) === strtolower($value)) {
                return $option;
            }
        }

        return self::DEFAULT_SOURCE;
    }

    /**
     * Ghi nguồn bán vào cột JSON `local_ledger_advance_meta` của một phiếu.
     *
     * GỘP với dữ liệu sẵn có trong cột (pos_payment, doc_files…) chứ không ghi
     * đè cả cột — nhiều luồng cùng dùng chung cột này.
     */
    public static function save_to_ledger($ledger_id, $source)
    {
        global $wpdb;

        $ledger_id = intval($ledger_id);
        if ($ledger_id <= 0) {
            return;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';

        // Site chưa chạy migration thì bỏ qua, tuyệt đối không làm hỏng đơn
        $has_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_table} LIKE %s",
            'local_ledger_advance_meta'
        ));
        if (!$has_column) {
            return;
        }

        $existing_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM {$ledger_table} WHERE local_ledger_id = %d",
            $ledger_id
        ));
        $existing = json_decode((string) $existing_raw, true);
        $existing = is_array($existing) ? $existing : [];

        $existing[self::META_KEY] = self::sanitize($source);

        $wpdb->update(
            $ledger_table,
            ['local_ledger_advance_meta' => wp_json_encode($existing, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $ledger_id]
        );
    }

    /** Đọc lại nguồn bán của một phiếu (dùng khi xem lại bill, khi lọc). */
    public static function read_from_meta($advance_meta_raw)
    {
        $meta = is_array($advance_meta_raw)
            ? $advance_meta_raw
            : json_decode((string) $advance_meta_raw, true);

        if (!is_array($meta) || !isset($meta[self::META_KEY])) {
            return '';
        }

        return sanitize_text_field((string) $meta[self::META_KEY]);
    }
}
