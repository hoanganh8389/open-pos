<?php
// [2026-11-26 Võ Hoàng] Đề nghị điều chuyển: tồn + chi nhánh nhận lấy từ kế toán cho shop chạy POS React (chốt 26/11) (đóng góp)
/**
 * Nguồn dữ liệu kế toán cho form "Tạo phiếu đề nghị điều chuyển" (AJAX tgs_pos_poa_* — TGS_POS_Ajax_PO_Request):
 *
 *   - TỒN = tồn kế toán, đúng số màn bán hiển thị: GET {core}/m/pos/stock?skus=…&branch=<mã chi nhánh của shop> (module pos của
 *     kế toán — kho bán mặc định của cửa hàng, ĐVT nhỏ nhất, trường `available`). Dùng cho ô tìm hàng / cột "Tồn" VÀ cho bước kiểm lại
 *     tồn phía máy chủ khi tạo / sửa phiếu. Kế toán không trả lời → WP_Error (người gọi báo lỗi, KHÔNG lưu, KHÔNG lùi về tồn website).
 *   - CHI NHÁNH NHẬN = theo cơ cấu tổ chức kế toán (MH15, cha của chi nhánh): GET {core}/branches (orgUnitCode = mã chi nhánh cha).
 *     Danh sách = các chi nhánh CÙNG CHA với shop đang lập + chính chi nhánh cha, bỏ shop đang lập, bỏ chi nhánh ngừng. Shop chưa có
 *     cha (cấp gốc) thì "cùng cha" = các chi nhánh cấp gốc khác.
 *
 * Đăng nhập kế toán: cùng cách máy bán React — vé SSO của người đang dùng (TGS_POS_React_Shell::ticket) đổi lấy phiên ở Core
 * (POST {core}/auth/wp-sso); vé mang quyền pos:sell + catalog:read. Mỗi yêu cầu đổi vé một lần.
 *
 * Chỉ áp dụng khi active(): shop chạy POS React (TGS_POS_React_Shell::engine = 'react'), gốc API là module pos của kế toán
 * (TGS_POS_API_BASE …/api/v1/m) và Cổng kế toán đã khai cho shop. Còn lại (POS cũ, tắt cầu nối, API giả) người gọi
 * dùng đường cũ: tồn website + danh mục chi nhánh wp_htsoft_chinhanh. Không phụ thuộc cứng tsm / bridge (LUAT-TOI-THUONG): mọi lời gọi
 * đều qua class_exists / method_exists. Đổi bằng filter `tgs_pos_de_nghi_use_ketoan` (bool, blog_id).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_De_Nghi_Ketoan
{
    /** Giây chờ mỗi lượt gọi kế toán (như quick_get của cầu nối: màn mở được dù kế toán chậm). */
    const TIMEOUT = 8;
    /** Số mã mỗi lượt đọc tồn (module pos giới hạn 200 mã, chuỗi ≤ 4000 ký tự). */
    const CHUNK = 100;

    /** @var array<string,string|WP_Error> phiên Core theo người dùng + blog (một yêu cầu) */
    private static $sessions = [];

    /** Shop này lấy tồn + chi nhánh nhận từ kế toán không. */
    public static function active($blog_id = 0)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $on = class_exists('TGS_POS_React_Shell') && method_exists('TGS_POS_React_Shell', 'engine')
            && TGS_POS_React_Shell::engine($blog_id) === 'react'
            && self::core_base() !== ''
            && self::bridge_ready($blog_id);
        return (bool) apply_filters('tgs_pos_de_nghi_use_ketoan', $on, $blog_id);
    }

    /** Gốc API Core kế toán (…/api/v1) suy từ gốc module pos (…/api/v1/m); không phải module pos (API giả) → ''. */
    public static function core_base()
    {
        $base = defined('TGS_POS_API_BASE') ? (string) TGS_POS_API_BASE : '';
        return preg_match('#^https?://.+/m/?$#', $base) ? (string) preg_replace('#/m/?$#', '', $base) : '';
    }

    /** Cầu nối kế toán đã khai địa chỉ + khoá cho shop (cầu nối tắt → false). */
    private static function bridge_ready($blog_id)
    {
        if (method_exists('TGS_POS_React_Shell', 'accounting_ready') && TGS_POS_React_Shell::accounting_ready($blog_id)) {
            return true;
        }
        // [2026-11-26 Võ Hoàng] Cổng mới: hỏi đúng blog (ready_for); cổng cũ chỉ có ready() của mạng.
        if (class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'ready_for')) {
            return (bool) TGS_Acc_Config::ready_for((int) $blog_id);
        }
        return class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'ready') && (bool) TGS_Acc_Config::ready();
    }

    /** Mã chi nhánh bên kế toán của shop (cùng mã máy bán dùng). */
    public static function branch_code($blog_id = 0)
    {
        if (!class_exists('TGS_POS_React_Shell') || !method_exists('TGS_POS_React_Shell', 'branch_code')) {
            return '';
        }
        return trim((string) TGS_POS_React_Shell::branch_code($blog_id ?: null));
    }

    /**
     * Tồn kế toán theo mã (kho bán của shop đang mở). Mã kế toán không trả → 0.
     * @return array<string,float>|WP_Error
     */
    public static function stock_map(array $skus)
    {
        $skus = array_values(array_unique(array_filter(array_map(static function ($s) {
            return trim((string) $s);
        }, $skus), 'strlen')));
        if (!$skus) {
            return [];
        }
        $branch = self::branch_code();
        if ($branch === '') {
            return new WP_Error('tgs_pos_ketoan_no_branch', 'Shop chưa nối chi nhánh bên kế toán — không đọc được tồn kế toán.', ['status' => 503]);
        }
        $out = array_fill_keys($skus, 0.0);
        foreach (array_chunk($skus, self::CHUNK) as $part) {
            $rows = self::call('GET', '/m/pos/stock?' . http_build_query(['skus' => implode(',', $part), 'branch' => $branch]), null, $branch);
            if (is_wp_error($rows)) {
                return $rows;
            }
            foreach ((array) $rows as $r) {
                $sku = (string) ($r['sku'] ?? '');
                if ($sku !== '' && array_key_exists($sku, $out)) {
                    $out[$sku] = max(0.0, (float) ($r['available'] ?? 0));
                }
            }
        }
        return $out;
    }

    /**
     * Chi nhánh nhận theo cơ cấu kế toán: cùng cha với shop + chi nhánh cha, bỏ shop đang lập. Mỗi dòng
     * {srid, code, name, blog_id}: srid = SRID ở danh mục chi nhánh multisite (wp_htsoft_chinhanh, TEN = mã) nếu có, không có thì mã
     * chi nhánh; blog_id = website của chi nhánh (externalRef "blog:N" hoặc Cấu hình phân cấp multisite), 0 = không phải website.
     * @return array<int,array>|WP_Error
     */
    public static function branches()
    {
        $self = self::branch_code();
        if ($self === '') {
            return new WP_Error('tgs_pos_ketoan_no_branch', 'Shop chưa nối chi nhánh bên kế toán.', ['status' => 503]);
        }
        $rows = self::call('GET', '/branches', null, $self);
        if (is_wp_error($rows)) {
            return $rows;
        }
        return self::siblings((array) $rows, $self);
    }

    /**
     * Lọc danh sách chi nhánh kế toán (BranchDto: code, name, isActive, orgUnitCode, externalRef) thành lựa chọn "Gửi tới chi nhánh".
     * Tách riêng để kiểm được không cần kế toán.
     */
    public static function siblings(array $rows, $self)
    {
        $self_key = strtoupper(trim((string) $self));
        $me = null;
        foreach ($rows as $r) {
            if (strtoupper(trim((string) ($r['code'] ?? ''))) === $self_key) {
                $me = $r;
                break;
            }
        }
        if ($me === null) {
            return new WP_Error('tgs_pos_ketoan_branch_missing', sprintf('Kế toán chưa có chi nhánh %s của shop này.', $self), ['status' => 409]);
        }
        $parent = strtoupper(trim((string) ($me['orgUnitCode'] ?? '')));
        $srids = self::srid_by_code();
        $blogs = self::blog_by_code();
        $out = [];
        foreach ($rows as $r) {
            $code = trim((string) ($r['code'] ?? ''));
            $key = strtoupper($code);
            if ($code === '' || $key === $self_key || (isset($r['isActive']) && !$r['isActive'])) {
                continue;
            }
            $same_parent = strtoupper(trim((string) ($r['orgUnitCode'] ?? ''))) === $parent;
            $is_parent = $parent !== '' && $key === $parent;
            if (!$same_parent && !$is_parent) {
                continue;
            }
            $blog_id = 0;
            if (preg_match('/^blog:(\d+)$/', trim((string) ($r['externalRef'] ?? '')), $m)) {
                $blog_id = (int) $m[1];
            }
            if ($blog_id <= 0) {
                $blog_id = (int) ($blogs[$key] ?? 0);
            }
            $out[] = [
                'srid' => (string) ($srids[$key] ?? $code),
                'code' => $code,
                'name' => (string) ($r['name'] ?? ''),
                'blog_id' => $blog_id !== (int) get_current_blog_id() ? $blog_id : 0,
                'is_parent' => $is_parent,
            ];
        }
        usort($out, static function ($a, $b) {
            return [$a['is_parent'] ? 0 : 1, $a['code']] <=> [$b['is_parent'] ? 0 : 1, $b['code']];
        });
        return $out;
    }

    /** Mã chi nhánh (TEN, viết hoa) → SRID theo danh mục chi nhánh multisite. */
    private static function srid_by_code()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_chinhanh';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $map = [];
        foreach ((array) $wpdb->get_results("SELECT SRID, TEN FROM {$t}", ARRAY_A) as $r) {
            $ten = strtoupper(trim((string) ($r['TEN'] ?? '')));
            if ($ten !== '' && !isset($map[$ten])) {
                $map[$ten] = (string) $r['SRID'];
            }
        }
        return $map;
    }

    /** Mã chi nhánh (viết hoa) → blog_id theo Cấu hình phân cấp multisite (site → htsoft_srid → TEN). */
    private static function blog_by_code()
    {
        $by_srid = self::blog_by_srid();
        $map = [];
        foreach (self::srid_by_code() as $code => $srid) {
            if (isset($by_srid[strtoupper($srid)])) {
                $map[$code] = $by_srid[strtoupper($srid)];
            }
        }
        return $map;
    }

    /** SRID (viết hoa) → blog_id theo Cấu hình phân cấp multisite (đọc thẳng network option, không cần tsm). */
    public static function blog_by_srid()
    {
        $raw = get_site_option(defined('TGS_HIERARCHY_OPTION_KEY') ? TGS_HIERARCHY_OPTION_KEY : 'tgs_multisite_hierarchy_data', '');
        $data = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        $map = [];
        foreach ((array) ($data['sites'] ?? []) as $bid => $s) {
            $srid = strtoupper(trim((string) ($s['htsoft_srid'] ?? '')));
            if ($srid !== '' && (int) $bid > 0 && !isset($map[$srid])) {
                $map[$srid] = (int) $bid;
            }
        }
        return $map;
    }

    /** Phiên Core của người đang dùng (đổi vé SSO). @return string|WP_Error */
    private static function session()
    {
        $key = get_current_user_id() . ':' . get_current_blog_id();
        if (isset(self::$sessions[$key])) {
            return self::$sessions[$key];
        }
        $ticket = method_exists('TGS_POS_React_Shell', 'ticket') ? TGS_POS_React_Shell::ticket() : null;
        if (!$ticket) {
            return self::$sessions[$key] = new WP_Error('tgs_pos_ketoan_ticket', 'Chưa đăng nhập — không lấy được phiên kế toán.', ['status' => 401]);
        }
        $res = self::request('POST', '/auth/wp-sso', ['ticket' => $ticket], '', '');
        if (is_wp_error($res)) {
            return self::$sessions[$key] = $res;
        }
        $token = (string) ($res['token'] ?? '');
        return self::$sessions[$key] = $token !== '' ? $token : new WP_Error('tgs_pos_ketoan_session', 'Kế toán không cấp phiên đăng nhập.', ['status' => 502]);
    }

    /** Gọi Core bằng phiên của người dùng. @return mixed|WP_Error `data` của phản hồi */
    private static function call($method, $path, $body, $branch)
    {
        $token = self::session();
        return is_wp_error($token) ? $token : self::request($method, $path, $body, $token, $branch);
    }

    /** @return mixed|WP_Error `data` của phản hồi { ok, data } */
    private static function request($method, $path, $body, $token, $branch)
    {
        $core = self::core_base();
        if ($core === '') {
            return new WP_Error('tgs_pos_ketoan_off', 'Chưa khai địa chỉ phần mềm kế toán cho máy bán.', ['status' => 503]);
        }
        $headers = ['Accept' => 'application/json'];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        if ($branch !== '') {
            $headers['X-Branch'] = $branch;
        }
        $res = wp_remote_request($core . $path, [
            'method' => $method,
            'timeout' => self::TIMEOUT,
            'headers' => $headers,
            'body' => $body === null ? null : wp_json_encode($body),
        ]);
        if (is_wp_error($res)) {
            return new WP_Error('tgs_pos_ketoan_unreachable', 'Không kết nối được phần mềm kế toán: ' . $res->get_error_message(), ['status' => 503]);
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $json = json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($json) || empty($json['ok'])) {
            $msg = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
            return new WP_Error('tgs_pos_ketoan_error', 'Phần mềm kế toán báo lỗi' . ($msg !== '' ? ': ' . $msg : " (HTTP {$code})"), ['status' => 503]);
        }
        return $json['data'] ?? null;
    }
}
