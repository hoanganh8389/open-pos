<?php

/**
 * TRA THÔNG TIN DOANH NGHIỆP THEO MÃ SỐ THUẾ.
 *
 * ── NGUỒN ───────────────────────────────────────────────────────────────────
 * https://api.vietqr.io/v2/business/{mst} — dữ liệu tổng hợp từ Trang thông tin
 * điện tử của Tổng cục Thuế (gdt.gov.vn), chính API tự khai trong `metadata`.
 * Không cần khoá, CORS mở.
 *
 * Mã trả về (đã đo thật, không phải đoán):
 *   00  Thành công — data.name / data.address / data.status
 *   51  Mã số thuế không tồn tại
 *   52  Mã số thuế không chính xác (sai định dạng)
 *
 * ── VÌ SAO PHẢI CÓ CACHE ────────────────────────────────────────────────────
 * Header trả về `X-RateLimit-Limit: 2`. Hai request. Với 650 shop dùng chung
 * MỘT địa chỉ IP máy chủ thì đụng trần gần như ngay lập tức.
 *
 * Nên: cache dùng chung TOÀN multisite (`set_site_transient`), 30 ngày. Thông
 * tin doanh nghiệp gần như không đổi, mà một MST khách quen thì cả hệ thống tra
 * đi tra lại. Lần đầu gọi mạng, sau đó đọc cache.
 *
 * ── VÌ SAO CÒN ĐƯỜNG GỌI TỪ TRÌNH DUYỆT ─────────────────────────────────────
 * Máy chủ có thể bị chặn gọi ra ngoài (đã gặp với API Viettel: IP máy chủ chỉ
 * gọi được GET /). Khi ở đây gọi hụt, trả `upstream_unavailable` để phía JS tự
 * gọi thẳng từ TRÌNH DUYỆT của nhân viên — mỗi shop một IP nên vừa né được trần
 * request, vừa không phụ thuộc đường ra của máy chủ. Kết quả JS lấy được gửi
 * ngược về đây cache lại cho shop khác dùng.
 *
 * ── MST 13 SỐ ───────────────────────────────────────────────────────────────
 * API từ chối mã chi nhánh dạng `0106933743001` (trả 52). Ta tra bằng 10 số đầu
 * — thông tin ra là của công ty mẹ, đúng thứ cần điền vào hoá đơn.
 *
 * ── MÃ CÁ NHÂN 12 SỐ (CCCD) ─────────────────────────────────────────────────
 * Từ 01/7/2025 cá nhân dùng SỐ ĐỊNH DANH CÁ NHÂN (căn cước, 12 số) thay cho mã
 * số thuế. Khách lẻ xin hoá đơn thì đưa đúng con số đó.
 *
 * API này tra DOANH NGHIỆP, không biết gì về cá nhân — nên mã 12 số:
 *
 *   • VẪN ĐƯỢC NHẬN (không chặn) — nó là mã hợp lệ để ghi lên hoá đơn.
 *   • KHÔNG đem đi tra, và tuyệt đối KHÔNG cắt 10 số đầu như mã chi nhánh.
 *
 * Chỗ thứ hai là điểm phải cẩn thận: 10 số đầu của một CCCD là một dãy số hợp
 * lệ, API sẽ trả về MỘT DOANH NGHIỆP CÓ THẬT nhưng hoàn toàn xa lạ — rồi hệ
 * thống tự điền tên và địa chỉ công ty đó vào hoá đơn của khách. Sai như vậy
 * còn tệ hơn không tra được, vì không ai nghi ngờ một cái tên hiện ra sẵn.
 *
 * @package tgs_pos
 * @subpackage Functions\AJAX
 * @since 2026-08-25
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Tax_Lookup
{
    const API_URL = 'https://api.vietqr.io/v2/business/';

    /** Thông tin doanh nghiệp gần như không đổi — giữ lâu, đỡ chạm trần request. */
    const CACHE_TTL = 30 * DAY_IN_SECONDS;

    const CACHE_PREFIX = 'tgs_tax_info_';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_lookup_tax_code', [__CLASS__, 'lookup']);
        add_action('wp_ajax_tgs_pos_cache_tax_code', [__CLASS__, 'cache_from_client']);
    }

    /**
     * Chuẩn hoá + kiểm định dạng MST.
     *
     * Ba dạng hợp lệ:
     *   10 số — doanh nghiệp, hoặc cá nhân đã có MST theo cách cũ
     *   12 số — số định danh cá nhân (căn cước), dùng thay MST từ 01/7/2025
     *   13 số — chi nhánh (10 + 3)
     *
     * Người dùng hay gõ kèm dấu gạch `0106933743-001`, bỏ hết cho gọn.
     *
     * @return array digits · lookup (10 số để đi tra, RỖNG với mã cá nhân)
     *               · personal (true = mã cá nhân, đừng tra) · error
     */
    public static function normalize($tax_code)
    {
        $digits = preg_replace('/\D+/', '', (string) $tax_code);

        if ($digits === '') {
            return [
                'digits' => '',
                'lookup' => '',
                'personal' => false,
                'error' => 'Chưa nhập mã số thuế.',
            ];
        }

        $len = strlen($digits);

        /*
         * 12 số = căn cước công dân.
         *
         * `lookup` để RỖNG có chủ đích — xem chú thích "MÃ CÁ NHÂN 12 SỐ" ở đầu
         * tệp. Cắt 10 số đầu đem tra là điền tên một công ty xa lạ vào hoá đơn
         * của khách.
         */
        if ($len === 12) {
            return [
                'digits' => $digits,
                'lookup' => '',
                'personal' => true,
                'error' => '',
            ];
        }

        if ($len !== 10 && $len !== 13) {
            return [
                'digits' => $digits,
                'lookup' => '',
                'personal' => false,
                'error' => 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh.',
            ];
        }

        return [
            'digits' => $digits,
            // API không nhận mã 13 số — tra công ty mẹ bằng 10 số đầu
            'lookup' => substr($digits, 0, 10),
            'personal' => false,
            'error' => '',
        ];
    }

    private static function cache_key($lookup)
    {
        return self::CACHE_PREFIX . $lookup;
    }

    /**
     * Tra MST → tên công ty, địa chỉ, tình trạng hoạt động.
     */
    public static function lookup()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn.']);
        }

        $normalized = self::normalize($_POST['tax_code'] ?? '');

        if ($normalized['error'] !== '') {
            wp_send_json_error([
                'code' => 'invalid_format',
                'message' => $normalized['error'],
            ]);
        }

        /*
         * Mã cá nhân: nhận, nhưng dừng ở đây — không có doanh nghiệp nào để tra.
         *
         * Trả về `success` chứ không phải `error`: người bán KHÔNG làm gì sai,
         * mã vẫn ghi lên hoá đơn được. Báo đỏ ở đây là bắt họ đi sửa một thứ
         * vốn đã đúng.
         */
        if (!empty($normalized['personal'])) {
            wp_send_json_success([
                'personal' => true,
                'tax_code' => $normalized['digits'],
                'message' => 'Mã căn cước cá nhân — không tra được tên đơn vị. '
                    . 'Nhập tên khách bằng tay, mã vẫn lên hoá đơn bình thường.',
            ]);
        }

        $cached = get_site_transient(self::cache_key($normalized['lookup']));

        if (is_array($cached)) {
            $cached['from_cache'] = true;
            wp_send_json_success($cached);
        }

        $response = wp_remote_get(self::API_URL . rawurlencode($normalized['lookup']), [
            'timeout' => 8,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            /*
             * Máy chủ không gọi ra được. KHÔNG coi là lỗi của người dùng — báo
             * mã riêng để phía JS tự gọi từ trình duyệt.
             */
            wp_send_json_error([
                'code' => 'upstream_unavailable',
                'message' => 'Máy chủ chưa gọi được dịch vụ tra cứu.',
                'lookup' => $normalized['lookup'],
            ]);
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        // Chạm trần request (429) hoặc dịch vụ trục trặc → cũng để trình duyệt thử
        if ($status !== 200 || !is_array($body)) {
            wp_send_json_error([
                'code' => 'upstream_unavailable',
                'message' => 'Dịch vụ tra cứu đang bận.',
                'lookup' => $normalized['lookup'],
                'http_status' => $status,
            ]);
        }

        $result = self::format_result($body, $normalized);

        if (!$result['found']) {
            wp_send_json_error([
                'code' => 'not_found',
                'message' => $result['message'],
            ]);
        }

        set_site_transient(self::cache_key($normalized['lookup']), $result, self::CACHE_TTL);

        wp_send_json_success($result);
    }

    /**
     * Trình duyệt gọi được thì gửi kết quả về đây cache cho shop khác dùng.
     *
     * Chỉ nhận đúng những trường cần, và tự dựng lại `found`/`message` — không
     * tin thẳng payload từ client.
     */
    public static function cache_from_client()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn.']);
        }

        $normalized = self::normalize($_POST['tax_code'] ?? '');
        if ($normalized['error'] !== '') {
            wp_send_json_error(['message' => $normalized['error']]);
        }

        /*
         * Mã cá nhân không có gì để cache.
         *
         * `lookup` của nó rỗng, mà cache_key('') ra một khoá dùng chung cho cả
         * multisite — ai gửi lên cũng ghi đè được. Chặn ngay, đừng để một dòng
         * rác nằm trong bộ nhớ đệm của 650 shop.
         */
        if (!empty($normalized['personal'])) {
            wp_send_json_error(['message' => 'Mã cá nhân không tra được tên đơn vị.']);
        }

        $payload = json_decode(wp_unslash($_POST['payload'] ?? ''), true);
        if (!is_array($payload)) {
            wp_send_json_error(['message' => 'Dữ liệu không hợp lệ.']);
        }

        $result = self::format_result($payload, $normalized);

        if (!$result['found']) {
            wp_send_json_error(['message' => $result['message']]);
        }

        set_site_transient(self::cache_key($normalized['lookup']), $result, self::CACHE_TTL);

        wp_send_json_success($result);
    }

    /**
     * Đưa payload của VietQR về đúng bộ trường màn hoá đơn cần.
     *
     * Tách riêng vì cả hai đường (máy chủ gọi, trình duyệt gọi) đều đi qua đây —
     * hai bản dựng thì có ngày lệch nhau.
     */
    private static function format_result(array $body, array $normalized)
    {
        $code = (string) ($body['code'] ?? '');
        $data = is_array($body['data'] ?? null) ? $body['data'] : [];

        if ($code !== '00' || empty($data)) {
            return [
                'found' => false,
                'message' => $code === '51'
                    ? 'Mã số thuế không tồn tại.'
                    : 'Mã số thuế không hợp lệ.',
            ];
        }

        $status = (string) ($data['status'] ?? '');

        return [
            'found' => true,
            // Giữ đúng mã người dùng gõ (có thể 13 số), không trả về mã đã cắt
            'tax_code' => $normalized['digits'],
            'company_name' => (string) ($data['name'] ?? ''),
            'international_name' => (string) ($data['internationalName'] ?? ''),
            'short_name' => (string) ($data['shortName'] ?? ''),
            'address' => (string) ($data['address'] ?? ''),
            'status' => $status,
            /*
             * Doanh nghiệp ngừng hoạt động vẫn tra ra, và vẫn cho điền — nhưng
             * phải báo. Xuất hoá đơn cho đơn vị đã đóng mã số thuế là chuyện
             * nhân viên cần biết trước khi bấm gửi, không phải sau.
             */
            'is_active' => $status === '' || mb_stripos($status, 'đang hoạt động') !== false,
            'source' => (string) ($body['metadata']['source'] ?? 'https://www.gdt.gov.vn'),
            'from_cache' => false,
        ];
    }
}

TGS_POS_Ajax_Tax_Lookup::init();
