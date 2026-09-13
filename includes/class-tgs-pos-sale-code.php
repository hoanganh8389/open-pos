<?php

/**
 * MÃ PHIẾU BÁN & MÃ PHIẾU HOÀN — dạng ngắn, tối đa 12 ký tự.
 *
 * ── VÌ SAO PHẢI NGẮN ───────────────────────────────────────────────────────
 *
 * Mã phiếu bên mình còn phải đồng bộ ngược về phần mềm cũ, mà bên đó chỉ nhận
 * ĐƯỢC TỐI ĐA 12 KÝ TỰ. Nên toàn hệ thống chốt:
 *
 *     thân mã   = 11 ký tự
 *     + đuôi Z  = 12 ký tự  (phiếu tách hàng khuyến mãi / phiếu hoàn của nó)
 *
 * Đừng nới con số này để "cho dễ đọc": dài hơn 12 là lô mã đó không đẩy ngược
 * về phần mềm cũ được, mà lúc phát hiện thì hoá đơn đã bán xong từ lâu.
 *
 * ── DẠNG MÃ ────────────────────────────────────────────────────────────────
 *
 *   PHIẾU BÁN (đang dùng, tuần tự)      BILL Z (phiếu tách khuyến mãi)
 *     2001 AA 000641                      2001 Z 000641 Z
 *     └─┬┘ └┬┘ └──┬─┘                     └─┬┘ │ └──┬─┘ │
 *       │   │     └── số TUẦN TỰ            │  │    │    └── đuôi Z (dấu bill tách)
 *       │   └──────── mốc "AA"             │  │    └─────── số của PHIẾU CHA
 *       │                                  │  └──────────── mốc "Z" (thay "AA")
 *       └──────────── mã shop              └─────────────── mã shop
 *
 *   Thân mã phiếu bán tròn 12 ký tự: digits = 12 - len(shop) - 2. Bill Z dùng
 *   LẠI số của phiếu cha nên độ dài = độ dài mã cha ≤ 12. KHÔNG còn chữ chen
 *   ngẫu nhiên. Xem khối chú thích ở phần hằng số SALE_* và các hàm
 *   issue_sale() / peek() / mark_used() / to_split_code().
 *
 *   PHIẾU HOÀN / THU / CHI vẫn giữ dạng CŨ (mốc B / T / C + chữ chen), chưa đổi:
 *     26003 . B 0 M 12   phiếu hoàn
 *     26003 T 01 K 234   phiếu thu        26003 C 01 K 234   phiếu chi
 *
 * ── QUY ƯỚC KHÔNG ĐƯỢC PHÁ ────────────────────────────────────────────────
 *
 *   • Mốc phiếu bán là "AA", đứng ngay sau mã shop. Cắt tại "AA" (hoặc "Z" với
 *     bill tách) là ra mã shop — plugin tra-cuu-hoa-don-dien-tu dựa vào đây để
 *     switch_to_blog.
 *   • Bill Z LUÔN kết thúc bằng "Z"; phiếu bán thường LUÔN kết thúc bằng chữ
 *     số. Hạ nguồn nhận diện bill Z = có local_ledger_parent_id + đuôi "Z"
 *     (code_ends_with_split_suffix()), KHÔNG dựa vào "mã con === mã cha + Z".
 *   • Mốc B / . / T / C và chữ chen của phiếu hoàn/thu/chi giữ nguyên.
 *
 * Dạng cũ phiếu bán {shop}B{số}{chữ}{số}, {shop}AA{5 số} và HD{blog_id}_{chuỗi}
 * vẫn phải ĐỌC được ở mọi chỗ kiểm tra — sổ còn hàng nghìn phiếu như thế.
 *
 * ── KHÔNG ĐƯỢC TRÙNG MÃ ────────────────────────────────────────────────────
 *
 * Số chạy lấy qua một phép cộng NGUYÊN TỬ trong MySQL (compare-and-swap), chứ
 * không phải đọc-cộng-ghi ở PHP. Hai máy bán cùng lúc mà đọc-cộng-ghi thì cả
 * hai cùng thấy 6404, cùng ghi 6405, và cùng cấp ra 26003B06405.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Sale_Code
{
    /** Dùng khi website chưa khai wp_blogs.tgs_site_code. */
    const FALLBACK_SITE_PREFIX = 'CNTEST';

    /**
     * Tiền tố mã phiếu khi site KHÔNG đẩy HTsoft (kill-switch TẮT, hoặc thiếu plugin
     * connector). Thay mã shop bằng "BT" để nhìn mã là biết ĐÂY LÀ PHIẾU LOCAL (BTsoft)
     * — chưa/không lên HTsoft. Site bật đẩy: HTsoft cấp mã đè lên (reconcile) nên tiền
     * tố này không dùng. (Sau này đẩy lại HTsoft cấp mã mới -> tính sau.)
     */
    const LOCAL_PREFIX = 'BT';

    /* ─────────────────────────────────────────────────────────────────────────
     * MÃ PHIẾU BÁN — DẠNG TUẦN TỰ (từ 09/2026)
     *
     * Dạng cũ {shop}B{số}{chữ chen}{số} đã bỏ. Dạng đang dùng:
     *
     *     PHIẾU BÁN      2001 AA 000641      = {shop} + "AA" + số tuần tự
     *     BILL Z (tách)  2001 Z  000641 Z    = {shop} + "Z"  + số cha + "Z"
     *
     * • Số chữ số co giãn để thân mã tròn 12: digits = 12 - len(shop) - 2.
     * • KHÔNG còn chữ chen ngẫu nhiên. Số chạy là SỐ TUẦN TỰ nguyên tử, seed từ
     *   max(mã cao nhất đang có, cấu hình kế thừa tgs_pos_sale_seq_inherit_start).
     * • Bill Z dùng LẠI số của phiếu cha (không tiêu thêm 1 số của bộ đếm), chỉ
     *   đổi mốc "AA" → "Z" và nối "Z" ở cuối. Độ dài = độ dài mã cha ≤ 12.
     * • Mọi chỗ hạ nguồn nhận diện bill Z = có local_ledger_parent_id + mã kết
     *   thúc bằng "Z" (xem code_ends_with_split_suffix()).
     * • Vẫn ĐỌC được mọi dạng cũ: {shop}B..., {shop}AA{5 số}, HD{blog}_{chuỗi}.
     * ──────────────────────────────────────────────────────────────────────── */

    /** Mốc phiếu bán dạng mới, đứng ngay sau mã shop. */
    const SALE_MARKER = 'AA';

    /** Mốc + đuôi của bill Z dạng mới: {shop}Z{số}Z. */
    const SALE_SPLIT_MARKER = 'Z';
    const SALE_SPLIT_SUFFIX = 'Z';

    /** Trần độ dài mã phiếu bán (kể cả bill Z) — đồng bộ ngược phần mềm cũ. */
    const SALE_TOTAL_LENGTH = 12;

    /** Ít nhất bấy nhiêu chữ số ở phần số phiếu bán. */
    const SALE_MIN_DIGITS = 2;

    /** Option chứa số chạy phiếu bán dạng mới (mỗi blog một bản). */
    const SALE_SEQ_OPTION = 'tgs_pos_sale_seq';

    /** Option số phiếu bắt đầu kế thừa từ phần mềm cũ (admin cấu hình). */
    const SALE_INHERIT_OPTION = 'tgs_pos_sale_seq_inherit_start';

    /* ─────────────────────────────────────────────────────────────────────────
     * MÃ PHIẾU HOÀN — DẠNG TUẦN TỰ (từ 09/2026)
     *
     * Dạng cũ {shop}.B{số}{chữ chen}{số} đã bỏ. Dạng đang dùng:
     *
     *     PHIẾU HOÀN            02011 . A 00107     = {shop} + ".A" + số tuần tự
     *     HOÀN CỦA BILL Z       02011 . Z 0107 Z    = {shop} + ".Z" + số + "Z"
     *
     * • Vẫn giữ DẤU CHẤM ngay sau mã shop để phân biệt phiếu hoàn với phiếu bán.
     * • Đổi mốc "B" → "A", bỏ chữ chen. digits = 12 - len(shop) - 2 (".", "A").
     * • HAI BỘ ĐẾM TÁCH BIỆT:
     *     - Hoàn của bill CHÍNH (đi thuế — chứng từ chuẩn): tgs_pos_return_seq,
     *       seed max(mã .A cao nhất, cấu hình kế thừa tgs_pos_return_seq_inherit_start).
     *     - Hoàn của bill Z (xử lý NỘI BỘ — không đi thuế): tgs_pos_return_z_seq,
     *       chạy theo THỨ TỰ RIÊNG của các phiếu hoàn bill Z trước đó, KHÔNG dính
     *       bộ đếm chứng từ thuế, KHÔNG có bảng kế thừa.
     * • Hoàn của bill Z: đổi ".A" → ".Z" và nối "Z" — cùng độ dài ≤ 12.
     * • Vẫn ĐỌC được dạng cũ {shop}.B... ở mọi chỗ kiểm tra.
     * ──────────────────────────────────────────────────────────────────────── */

    const RETURN_MARKER = 'A';
    const RETURN_SPLIT_MARKER = 'Z';
    const RETURN_SPLIT_SUFFIX = 'Z';
    const RETURN_TOTAL_LENGTH = 12;
    const RETURN_MIN_DIGITS = 2;

    /** Bộ đếm phiếu hoàn của BILL CHÍNH (chứng từ thuế) — mỗi blog một bản. */
    const RETURN_SEQ_OPTION_NEW = 'tgs_pos_return_seq';

    /** Bộ đếm phiếu hoàn của BILL Z (nội bộ) — thứ tự riêng, không dính thuế. */
    const RETURN_Z_SEQ_OPTION = 'tgs_pos_return_z_seq';

    /** Bảng kế thừa số phiếu hoàn (bill chính) từ phần mềm cũ (admin cấu hình). */
    const RETURN_INHERIT_OPTION = 'tgs_pos_return_seq_inherit_start';

    /** Độ dài mã phiếu bán/hoàn dạng CŨ, CHƯA kể đuôi Z. Xem khối chú thích đầu file. */
    const TOTAL_LENGTH = 11;

    /**
     * Độ dài mã phiếu thu/chi.
     *
     * Thu chi không bao giờ bị nối đuôi Z (đuôi đó chỉ dành cho phiếu tách hàng
     * khuyến mãi và phiếu hoàn của nó), nên tiêu luôn cả 12 ký tự — thêm được
     * một chữ số, tức sức chứa gấp 10 lần.
     */
    const CASH_TOTAL_LENGTH = 12;

    /**
     * Ít nhất bấy nhiêu chữ số trong phần đuôi.
     *
     * 2 là mức tối thiểu để còn chen được chữ vào giữa mà mã vẫn kết thúc bằng
     * chữ số. Chỉ site fallback CNTEST (mã 6 ký tự) mới chạm mức này, và chỉ ở
     * phiếu hoàn — shop thật mã 4–5 ký tự thì rộng hơn nhiều.
     */
    const MIN_DIGITS = 2;

    /**
     * Chữ MỐC, đứng ngay sau mã shop và LUÔN LUÔN là B.
     *
     * Đây là chỗ để tách mã shop ra khỏi phần số: cắt tại chữ B đầu tiên thì
     * phần bên trái là mã shop. Plugin tra-cuu-hoa-don-dien-tu dựa vào đúng
     * quy ước này để biết đơn thuộc site nào mà switch_to_blog. Nên KHÔNG được
     * đổi B thành chữ khác, kể cả khi số chạy tràn.
     */
    const MARKER_LETTER = 'B';

    /** Chữ mốc của PHIẾU THU và PHIẾU CHI — 26003T0A123, 26003C0A123. */
    const MARKER_RECEIPT = 'T';
    const MARKER_PAYMENT = 'C';

    /**
     * Bảng chữ cho CHỮ CHEN GIỮA phần số (26003B01K23 — chữ K).
     *
     * Không có B, T, C (ba chữ mốc — để cắt mã shop không bao giờ nhầm),
     * không có Z (đuôi phiếu tách), không có I và O (nhìn nhầm thành 1 và 0
     * khi khách đọc mã trên bill).
     */
    const INFIX_LETTERS = 'ADEFGHJKLMNPQRSUVWXY';

    /** Dấu nhận biết phiếu hoàn, đứng ngay sau mã shop. */
    const RETURN_SEPARATOR = '.';

    /** Tên option chứa số chạy. Mỗi site một bản (option là của từng blog). */
    const SEQ_OPTION = 'tgs_pos_sale_code_seq';

    /** Số chạy riêng của phiếu hoàn — không dùng chung với phiếu bán. */
    const RETURN_SEQ_OPTION = 'tgs_pos_return_code_seq';

    /** Số chạy của phiếu thu và phiếu chi, mỗi loại một bộ. */
    const RECEIPT_SEQ_OPTION = 'tgs_pos_receipt_code_seq';
    const PAYMENT_SEQ_OPTION = 'tgs_pos_payment_code_seq';

    /**
     * Mã shop đứng đầu mã phiếu.
     *
     * Site chưa khai mã (hoặc bảng blogs chưa có cột) thì dùng CNTEST — vẫn bán
     * được, và nhìn mã là biết ngay site đó còn thiếu khai báo.
     */
    public static function site_prefix($blog_id = null)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        if ($blog_id <= 0) {
            return self::FALLBACK_SITE_PREFIX;
        }

        static $cache = [];
        if (isset($cache[$blog_id])) {
            return $cache[$blog_id];
        }

        $table = $wpdb->base_prefix . 'blogs';

        static $has_column = null;
        if ($has_column === null) {
            $has_column = (bool) $wpdb->get_var(
                "SHOW COLUMNS FROM {$table} LIKE 'tgs_site_code'"
            );
        }

        $code = '';
        if ($has_column) {
            $code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$table} WHERE blog_id = %d",
                $blog_id
            ));
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)));
        $code = $code !== '' ? $code : self::FALLBACK_SITE_PREFIX;

        /*
         * Mã shop dài quá thì cắt bớt, KHÔNG nới thân mã: thà mã shop trong mã
         * phiếu hơi cụt còn hơn cả lô mã vượt 12 ký tự rồi không đồng bộ ngược
         * được. Thực tế mã shop đang là 4–6 ký tự nên nhánh này gần như không
         * chạy tới.
         */
        // Chừa chỗ cho: dấu chấm + chữ mốc + chữ chen + MIN_DIGITS chữ số.
        $max_prefix = self::TOTAL_LENGTH - 3 - self::MIN_DIGITS;
        if (strlen($code) > $max_prefix) {
            $code = substr($code, 0, $max_prefix);
        }

        /*
         * MÃ LOCAL LUÔN mang tiền tố "BT" (BTsoft) — mọi mã bán/hoàn/thu/chi là BT... khi
         * CHƯA được HTsoft xác nhận. HTsoft là gốc cấp số: khi ĐẨY THÀNH CÔNG, reconcile
         * GHI ĐÈ local_ledger_code = mã HTsoft (vd CNTES...). Vậy:
         *   • Đẩy OK   -> mã HTsoft (BT chỉ là placeholder tạm, đã bị đè).
         *   • Đẩy LỖI  -> giữ BT (đơn nằm local, đẩy lại sau).
         *   • Tắt đẩy  -> giữ BT (local thuần).
         * Nhìn tiền tố là biết ngay phiếu đã lên HTsoft (mã CNTES...) hay còn local (BT...).
         * (Bỏ mã shop khỏi mã local: HTsoft cấp mã mới nên mã shop chỉ gây nhầm.)
         */
        $code = self::LOCAL_PREFIX;

        $cache[$blog_id] = $code;

        return $cache[$blog_id];
    }

    /**
     * Cấp một mã phiếu bán mới dạng tuần tự: {mã shop}AA{số} — 2001AA000641.
     *
     * Số chạy lấy nguyên tử qua bộ đếm option, seed từ max(mã cao nhất đang có,
     * cấu hình kế thừa). Vẫn kiểm tra lại trong sổ trước khi trả về — dữ liệu
     * nhập từ phần mềm cũ có thể đã chiếm sẵn vài mã mà bộ đếm chưa biết; trùng
     * thì lấy số kế tiếp.
     *
     * Trả '' khi không cấp được mã sạch (bộ đếm lệch) — KHÔNG rơi về mã đuôi
     * thời gian như dạng cũ; caller phải xử lý chuỗi rỗng.
     */
    public static function generate($blog_id = null)
    {
        $issued = self::issue_sale($blog_id);

        return is_wp_error($issued) ? '' : $issued['code'];
    }

    /**
     * Như generate() nhưng trả cả số chạy: ['code' => string, 'seq' => int,
     * 'prefix' => string] hoặc WP_Error.
     */
    public static function issue_sale($blog_id = null)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $prefix = self::site_prefix($blog_id);
        $ledger_table = self::ledger_table();

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sale_sequence($prefix, $blog_id);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_sale_code($prefix, $seq);
            if (is_wp_error($code)) {
                return $code;
            }

            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$ledger_table} WHERE local_ledger_code = %s",
                $code
            ));

            if ($exists === 0) {
                return ['code' => $code, 'seq' => $seq, 'prefix' => $prefix];
            }
            // Trùng: bộ đếm đã +1 ở next_sale_sequence(), thử số kế tiếp.
        }

        return new WP_Error(
            'sale_code_exhausted',
            'Không cấp được mã phiếu bán sạch sau 50 lần thử — bộ đếm có thể lệch, kiểm tra cấu hình mã phiếu kế thừa.'
        );
    }

    /**
     * Mã kế tiếp sẽ được cấp, KHÔNG tăng bộ đếm. Dùng để hiển thị ở nhiều tab
     * POS — các tab thấy cùng một số cho tới khi có tab thanh toán.
     */
    public static function peek($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $prefix = self::site_prefix($blog_id);
        $current = self::current_sale_seq($blog_id);

        $code = self::build_sale_code($prefix, $current + 1);

        return is_wp_error($code) ? '' : $code;
    }

    /**
     * Sau khi LƯU đơn thành công: đẩy bộ đếm lên ít nhất $seq (nguyên tử).
     * Gợi ý số chạy tiếp theo cho lần bán sau, kể cả khi mã được chốt qua một
     * đường khác (nhập tay, race).
     */
    public static function mark_used($seq, $blog_id = null)
    {
        global $wpdb;

        $seq = intval($seq);
        if ($seq <= 0) {
            return;
        }

        $option = self::SALE_SEQ_OPTION;

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option
            ));

            if ($current_raw === null) {
                $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                     VALUES (%s, %s, 'no')",
                    $option,
                    (string) $seq
                ));
                wp_cache_delete($option, 'options');
                return;
            }

            if ((int) $current_raw >= $seq) {
                return;
            }

            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                  WHERE option_name = %s AND option_value = %s",
                (string) $seq,
                $option,
                (string) $current_raw
            ));

            if ($changed === 1) {
                wp_cache_delete($option, 'options');
                return;
            }
        }
    }

    /**
     * Giá trị bộ đếm phiếu bán ĐANG là bao nhiêu (số vừa cấp gần nhất). Đọc
     * thẳng bảng options, không qua cache — mọi nơi so số phải nhìn cùng một
     * nguồn. Chưa có dòng đếm thì seed từ max(mã cao nhất trong sổ, kế thừa).
     */
    public static function current_sale_seq($blog_id = null)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);

        $current_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::SALE_SEQ_OPTION
        ));

        if ($current_raw !== null) {
            return (int) $current_raw;
        }

        return max(
            self::highest_existing_sale_seq(self::site_prefix($blog_id)),
            self::inherited_start($blog_id)
        );
    }

    /**
     * CHỐT đúng số chạy $seq cho phiếu bán — nguyên tử. Trả true nếu giữ được.
     *
     * ─── VÌ SAO PHẢI CÓ HÀM NÀY ─────────────────────────────────────────────
     *
     * peek() cho mọi tab POS thấy CÙNG một số mà không tăng bộ đếm; số chỉ thật
     * sự bị tiêu lúc bấm Thanh toán. Trước đây lúc chốt chỉ hỏi "mã này đã có
     * trong sổ chưa?" — chưa có là nhận. Hậu quả: một tab mở từ 8h00 (peek ra
     * số 14) mà 8h38 mới bấm thanh toán vẫn được nhận số 14, trong khi các tab
     * khác đã bán tới 18. Số phiếu chạy lùi 18 → 14, sổ chứng từ thuế không còn
     * theo thứ tự thời gian.
     *
     * Nay chốt bằng compare-and-swap: chỉ thắng khi bộ đếm ĐANG là $seq - 1,
     * tức $seq đúng là số kế tiếp ngay lúc này. Thắng thì bộ đếm nhảy lên $seq
     * ngay tại thời điểm chốt (không đợi lưu xong), nên hai tab cùng gửi một số
     * thì chỉ một tab giữ được.
     *
     * Trả false khi:
     *   - bộ đếm đã vượt $seq  → mã cũ, tab để lâu. Nhận là chạy lùi.
     *   - bộ đếm còn thấp hơn $seq - 1 → mã nhảy cóc, để thủng số ở giữa.
     *   - tab khác vừa chốt trước trong tích tắc (CAS thua).
     * Caller phải xin mã mới bằng issue_sale() và báo cho nhân viên.
     */
    public static function claim_sale_sequence($seq, $blog_id = null)
    {
        global $wpdb;

        $seq = intval($seq);
        if ($seq <= 0) {
            return false;
        }

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $option = self::SALE_SEQ_OPTION;
        $expected = $seq - 1;

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option
            ));

            if ($current_raw === null) {
                $seed = max(
                    self::highest_existing_sale_seq(self::site_prefix($blog_id)),
                    self::inherited_start($blog_id)
                );
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                     VALUES (%s, %s, 'no')",
                    $option,
                    (string) $seed
                ));
                if ($inserted) {
                    wp_cache_delete($option, 'options');
                }
                continue;
            }

            if ((int) $current_raw !== $expected) {
                return false;
            }

            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                  WHERE option_name = %s AND option_value = %s",
                (string) $seq,
                $option,
                (string) $current_raw
            ));

            if ($changed === 1) {
                wp_cache_delete($option, 'options');
                return true;
            }

            // CAS thua: có tab khác vừa đổi bộ đếm. Đọc lại để biết còn cơ hội
            // không — vòng sau sẽ thấy $current_raw !== $expected và trả false.
        }

        return false;
    }

    /**
     * Số phiếu bắt đầu kế thừa từ phần mềm cũ mà admin cấu hình cho blog này.
     * 0 = chưa cấu hình.
     */
    public static function inherited_start($blog_id = null)
    {
        $current = get_current_blog_id();
        $blog_id = $blog_id === null ? $current : intval($blog_id);

        if (is_multisite() && $blog_id > 0 && $blog_id !== $current) {
            return max(0, (int) get_blog_option($blog_id, self::SALE_INHERIT_OPTION, 0));
        }

        return max(0, (int) get_option(self::SALE_INHERIT_OPTION, 0));
    }

    /**
     * Số chữ số phần đuôi để thân mã phiếu bán tròn 12 ký tự.
     * digits = 12 - len(shop) - len("AA").
     */
    public static function sale_digits_for($prefix)
    {
        return max(
            self::SALE_MIN_DIGITS,
            self::SALE_TOTAL_LENGTH - strlen((string) $prefix) - strlen(self::SALE_MARKER)
        );
    }

    /**
     * Ghép mã phiếu bán từ số chạy: 641 → 2001AA000641.
     *
     * Số chạy vượt sức chứa chữ số (thân mã > 12 ký tự): KHÔNG chặn bán — trả
     * mã ở độ rộng tự nhiên và ghi log. Chỉ xảy ra ở site chưa khai
     * wp_blogs.tgs_site_code (dùng CNTEST 6 ký tự, chỉ còn 4 chữ số) hoặc số
     * chạy thật sự khổng lồ. Shop thật mã 4–5 ký tự có 5–6 chữ số, thừa cho cả
     * vòng đời — nhánh này gần như không chạy tới.
     */
    public static function build_sale_code($prefix, $sequence)
    {
        $sequence = max(1, intval($sequence));
        $digits = self::sale_digits_for($prefix);
        $number = (string) $sequence;

        if (strlen($number) > $digits) {
            if (function_exists('error_log')) {
                error_log(sprintf(
                    '[TGS_POS_Sale_Code] Số phiếu bán %s vượt %d chữ số cho shop %s — mã sẽ dài hơn 12 ký tự.',
                    $number,
                    $digits,
                    $prefix
                ));
            }
            return $prefix . self::SALE_MARKER . $number;
        }

        return $prefix . self::SALE_MARKER . str_pad($number, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Dựng mã bill Z từ mã phiếu cha.
     *
     *   2001AA000641   → 2001Z000641Z   (dạng mới: đổi mốc + nối Z, cùng độ dài)
     *   26003B01K23    → 26003B01K23Z   (mã cha dạng cũ: giữ quy ước nối "Z")
     */
    public static function to_split_code($parent_sale_code)
    {
        $code = strtoupper(trim((string) $parent_sale_code));
        if ($code === '') {
            return '';
        }

        if (preg_match('/^([A-Z0-9]+?)' . self::SALE_MARKER . '(\d+)$/', $code, $m)) {
            return $m[1] . self::SALE_SPLIT_MARKER . $m[2] . self::SALE_SPLIT_SUFFIX;
        }

        return $code . self::SALE_SPLIT_SUFFIX;
    }

    /**
     * Bóc mã phiếu bán DẠNG MỚI về ['prefix', 'seq', 'is_split'].
     * Trả null nếu không phải dạng mới (mã cũ dùng đường parse riêng).
     */
    public static function parse_sale_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        if (preg_match('/^([A-Z0-9]+?)' . self::SALE_MARKER . '(\d+)$/', $code, $m)) {
            return ['prefix' => $m[1], 'seq' => (int) $m[2], 'is_split' => false];
        }

        if (preg_match('/^([A-Z0-9]+?)' . self::SALE_SPLIT_MARKER . '(\d+)' . self::SALE_SPLIT_SUFFIX . '$/', $code, $m)) {
            return ['prefix' => $m[1], 'seq' => (int) $m[2], 'is_split' => true];
        }

        return null;
    }

    /**
     * Mã phiếu bán này có phải bill Z (phiếu tách khuyến mãi) không — chỉ nhìn
     * ĐUÔI "Z". Đúng cho cả dạng cũ (…Z) lẫn mới (…Z…Z). Nơi gọi phải kết hợp
     * thêm điều kiện có local_ledger_parent_id để loại mã ngẫu nhiên đời cũ tự
     * kết thúc bằng Z (HD113_QFXFZ).
     */
    public static function code_ends_with_split_suffix($code)
    {
        $code = strtoupper(trim((string) $code));

        return $code !== '' && substr($code, -1) === self::SALE_SPLIT_SUFFIX;
    }

    /**
     * Số chạy lớn nhất đang có trong sổ cho phiếu BÁN của site này — gộp mọi
     * dạng: mới {shop}AA{số} / {shop}Z{số}Z, cũ {shop}B…, cũ {shop}{2 chữ}{5 số}.
     * Chỉ chạy khi dựng bộ đếm hoặc lúc peek() chưa có option.
     */
    public static function highest_existing_sale_seq($prefix)
    {
        global $wpdb;

        $prefix = strtoupper((string) $prefix);
        $ledger_table = self::ledger_table();
        $highest = 0;

        // Dạng mới: quét mọi mã bắt đầu bằng {prefix}AA hoặc {prefix}Z
        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table} WHERE local_ledger_code LIKE %s",
            $wpdb->esc_like($prefix) . '%'
        ));

        $quoted = preg_quote($prefix, '/');
        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            if (preg_match('/^' . $quoted . self::SALE_MARKER . '(\d+)$/', $code, $m)
                || preg_match('/^' . $quoted . self::SALE_SPLIT_MARKER . '(\d+)' . self::SALE_SPLIT_SUFFIX . '$/', $code, $m)) {
                $highest = max($highest, (int) $m[1]);
            }
        }

        // Dạng cũ: {shop}B{số}{chữ chen}{số} và {shop}{2 chữ}{5 số}
        $highest = max(
            $highest,
            self::highest_existing_sequence($prefix, '', self::MARKER_LETTER, self::TOTAL_LENGTH)
        );

        return $highest;
    }

    /**
     * Số chạy phiếu bán kế tiếp bằng phép cộng nguyên tử (KHÔNG qua cache).
     * Dòng đếm chưa có thì seed từ max(mã cao nhất đang có, cấu hình kế thừa).
     * Cùng cơ chế khoá dòng với mọi bộ đếm khác — xem advance_seq_option().
     */
    private static function next_sale_sequence($prefix, $blog_id)
    {
        return self::advance_seq_option(self::SALE_SEQ_OPTION, static function () use ($prefix, $blog_id) {
            return max(
                self::highest_existing_sale_seq($prefix),
                self::inherited_start($blog_id)
            );
        });
    }

    /**
     * Cấp mã PHIẾU THU: {mã shop}T{số}{chữ chen}{số} — 26003T01K234.
     *
     * Cùng cơ chế với mã phiếu bán, chỉ khác chữ mốc và không dính đuôi Z. Nhìn
     * mã là biết tiền thu của shop nào, khỏi phải mở phiếu ra xem.
     */
    public static function generate_receipt_code($blog_id = null)
    {
        return self::issue(
            self::site_prefix($blog_id),
            '',
            self::MARKER_RECEIPT,
            self::RECEIPT_SEQ_OPTION,
            self::CASH_TOTAL_LENGTH
        );
    }

    /** Cấp mã PHIẾU CHI: {mã shop}C{số}{chữ chen}{số} — 26003C01K234. */
    public static function generate_payment_code($blog_id = null)
    {
        return self::issue(
            self::site_prefix($blog_id),
            '',
            self::MARKER_PAYMENT,
            self::PAYMENT_SEQ_OPTION,
            self::CASH_TOTAL_LENGTH
        );
    }

    /**
     * Cấp một mã phiếu hoàn mới, DẠNG TUẦN TỰ: {mã shop}.A{số} — 02011.A00107.
     *
     * Hoàn của một bill tách khuyến mãi (mã gốc đuôi Z) thì đổi ".A" → ".Z" và
     * nối "Z" — {mã shop}.Z{số}Z, cùng độ dài ≤ 12.
     *
     * @param string   $source_sale_code Mã đơn bán gốc, để biết có phải hoàn của bill Z không.
     * @param int|null $blog_id
     */
    public static function generate_return_code($source_sale_code = '', $blog_id = null)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $prefix = self::site_prefix($blog_id);
        $ledger_table = self::ledger_table();
        $is_split = self::promo_split_suffix($source_sale_code) !== '';

        for ($attempt = 0; $attempt < 50; $attempt++) {
            /*
             * Hoàn của bill CHÍNH (đi thuế) chạy theo bộ đếm chứng từ chuẩn;
             * hoàn của bill Z (nội bộ) có bộ đếm RIÊNG, không giẫm lên số chứng
             * từ thuế.
             */
            $seq = $is_split
                ? self::next_return_z_sequence($prefix)
                : self::next_return_sequence($prefix, $blog_id);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_return_code($prefix, $seq, $is_split);

            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$ledger_table} WHERE local_ledger_code = %s",
                $code
            ));

            if ($exists === 0) {
                return $code;
            }
        }

        return '';
    }

    /**
     * Số chữ số phần đuôi để thân mã phiếu hoàn tròn 12 ký tự.
     *   thường  digits = 12 - len(shop) - 2   (".", "A")
     *   hoàn Z  digits = 12 - len(shop) - 3   (".", "Z", đuôi "Z")
     */
    public static function return_digits_for($prefix, $is_split = false)
    {
        $used = strlen((string) $prefix) + ($is_split ? 3 : 2);

        return max(self::RETURN_MIN_DIGITS, self::RETURN_TOTAL_LENGTH - $used);
    }

    /**
     * Ghép mã phiếu hoàn từ số chạy.
     *   107 → 02011.A00107       ($is_split = false)
     *   107 → 02011.Z0107Z       ($is_split = true)
     *
     * Số vượt sức chứa chữ số: KHÔNG chặn — trả mã độ rộng tự nhiên + ghi log
     * (chỉ site CNTEST chưa khai mã mới chạm).
     */
    public static function build_return_code($prefix, $sequence, $is_split = false)
    {
        $sequence = max(1, intval($sequence));
        $digits = self::return_digits_for($prefix, $is_split);
        $number = (string) $sequence;
        $marker = $is_split ? self::RETURN_SPLIT_MARKER : self::RETURN_MARKER;
        $suffix = $is_split ? self::RETURN_SPLIT_SUFFIX : '';

        if (strlen($number) > $digits) {
            if (function_exists('error_log')) {
                error_log(sprintf(
                    '[TGS_POS_Sale_Code] Số phiếu hoàn %s vượt %d chữ số cho shop %s — mã sẽ dài hơn 12 ký tự.',
                    $number,
                    $digits,
                    $prefix
                ));
            }
            return $prefix . self::RETURN_SEPARATOR . $marker . $number . $suffix;
        }

        return $prefix . self::RETURN_SEPARATOR . $marker
            . str_pad($number, $digits, '0', STR_PAD_LEFT) . $suffix;
    }

    /**
     * Bóc mã phiếu hoàn DẠNG MỚI về ['prefix', 'seq', 'is_split'].
     * Trả null nếu không phải dạng mới.
     */
    public static function parse_return_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        if (preg_match('/^([A-Z0-9]+?)\.' . self::RETURN_MARKER . '(\d+)$/', $code, $m)) {
            return ['prefix' => $m[1], 'seq' => (int) $m[2], 'is_split' => false];
        }

        if (preg_match('/^([A-Z0-9]+?)\.' . self::RETURN_SPLIT_MARKER . '(\d+)' . self::RETURN_SPLIT_SUFFIX . '$/', $code, $m)) {
            return ['prefix' => $m[1], 'seq' => (int) $m[2], 'is_split' => true];
        }

        return null;
    }

    /** Số phiếu hoàn bắt đầu kế thừa từ phần mềm cũ mà admin cấu hình. 0 = chưa. */
    public static function inherited_return_start($blog_id = null)
    {
        $current = get_current_blog_id();
        $blog_id = $blog_id === null ? $current : intval($blog_id);

        if (is_multisite() && $blog_id > 0 && $blog_id !== $current) {
            return max(0, (int) get_blog_option($blog_id, self::RETURN_INHERIT_OPTION, 0));
        }

        return max(0, (int) get_option(self::RETURN_INHERIT_OPTION, 0));
    }

    /**
     * Số chạy phiếu hoàn của BILL CHÍNH (chứng từ thuế) lớn nhất đang có:
     * {shop}.A{số} mới + {shop}.B{số}… cũ. KHÔNG tính hoàn của bill Z.
     */
    public static function highest_existing_return_seq($prefix)
    {
        global $wpdb;

        $prefix = strtoupper((string) $prefix);
        $ledger_table = self::ledger_table();
        $highest = 0;

        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table} WHERE local_ledger_code LIKE %s",
            $wpdb->esc_like($prefix . '.') . '%'
        ));

        $quoted = preg_quote($prefix, '/');
        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            if (preg_match('/^' . $quoted . '\.' . self::RETURN_MARKER . '(\d+)$/', $code, $m)) {
                $highest = max($highest, (int) $m[1]);
            }
        }

        // Dạng cũ {shop}.B{số}{chữ chen}{số}
        $highest = max(
            $highest,
            self::highest_existing_sequence($prefix, self::RETURN_SEPARATOR, self::MARKER_LETTER, self::TOTAL_LENGTH)
        );

        return $highest;
    }

    /**
     * Số chạy phiếu hoàn của BILL Z (nội bộ) lớn nhất đang có: {shop}.Z{số}Z.
     * Thứ tự riêng, không dính bộ đếm chứng từ thuế.
     */
    public static function highest_existing_return_z_seq($prefix)
    {
        global $wpdb;

        $prefix = strtoupper((string) $prefix);
        $ledger_table = self::ledger_table();
        $highest = 0;

        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table} WHERE local_ledger_code LIKE %s",
            $wpdb->esc_like($prefix . '.') . '%'
        ));

        $quoted = preg_quote($prefix, '/');
        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            if (preg_match('/^' . $quoted . '\.' . self::RETURN_SPLIT_MARKER . '(\d+)' . self::RETURN_SPLIT_SUFFIX . '$/', $code, $m)) {
                $highest = max($highest, (int) $m[1]);
            }
        }

        return $highest;
    }

    /** Mã phiếu hoàn kế tiếp (không tăng bộ đếm) — dùng cho màn cấu hình admin. */
    public static function peek_return_code($blog_id = null, $is_split = false)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $prefix = self::site_prefix($blog_id);

        $option = $is_split ? self::RETURN_Z_SEQ_OPTION : self::RETURN_SEQ_OPTION_NEW;
        $current_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $option
        ));

        if ($current_raw !== null) {
            $current = (int) $current_raw;
        } elseif ($is_split) {
            $current = self::highest_existing_return_z_seq($prefix);
        } else {
            $current = max(self::highest_existing_return_seq($prefix), self::inherited_return_start($blog_id));
        }

        return self::build_return_code($prefix, $current + 1, $is_split);
    }

    /** Số chạy phiếu hoàn BILL CHÍNH kế tiếp — nguyên tử. */
    private static function next_return_sequence($prefix, $blog_id)
    {
        return self::advance_seq_option(self::RETURN_SEQ_OPTION_NEW, static function () use ($prefix, $blog_id) {
            return max(
                self::highest_existing_return_seq($prefix),
                self::inherited_return_start($blog_id)
            );
        });
    }

    /** Số chạy phiếu hoàn BILL Z kế tiếp — nguyên tử, seed theo thứ tự riêng. */
    private static function next_return_z_sequence($prefix)
    {
        return self::advance_seq_option(self::RETURN_Z_SEQ_OPTION, static function () use ($prefix) {
            return self::highest_existing_return_z_seq($prefix);
        });
    }

    /**
     * Cộng nguyên tử một option số chạy (KHÔNG qua cache). Dòng đếm chưa có thì
     * seed bằng $seed_fn() (chỉ gọi khi thật sự cần — tránh quét sổ mỗi lần cấp
     * mã).
     *
     * ─── VÌ SAO KHÔNG DÙNG COMPARE-AND-SWAP Ở ĐÂY ───────────────────────────
     *
     * Mã phiếu hoàn được cấp BÊN TRONG transaction của phiếu hoàn
     * (TGS_POS_Return_Service::commit — START TRANSACTION rồi mới sinh mã). Ở
     * mức cách ly REPEATABLE READ, mọi SELECT thường trong transaction đọc lại
     * đúng một ảnh chụp: vòng "đọc rồi CAS" mà thua tranh chấp một lần thì các
     * vòng sau vẫn đọc ra số cũ, CAS thua mãi, hết 50 vòng trả 0 → mã hoàn rơi
     * về dạng ngẫu nhiên PHH-######## (mất tuần tự). Hai nhân viên bấm hoàn
     * cùng lúc là đủ chạm.
     *
     * Nay cộng bằng MỘT câu UPDATE tự tham chiếu: câu này là "current read",
     * khoá dòng và luôn cộng trên giá trị mới nhất; transaction thứ hai nằm chờ
     * khoá rồi cộng tiếp, không bao giờ ra số trùng hay số lùi. Đọc lại ngay
     * sau đó thấy chính thay đổi của mình (kể cả khi chưa commit).
     */
    private static function advance_seq_option($option, callable $seed_fn)
    {
        global $wpdb;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $bumped = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options}
                    SET option_value = CAST(CAST(option_value AS UNSIGNED) + 1 AS CHAR)
                  WHERE option_name = %s",
                $option
            ));

            if ($bumped) {
                wp_cache_delete($option, 'options');

                $next = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                    $option
                ));

                if ($next > 0) {
                    return $next;
                }
            }

            // Chưa có dòng đếm → seed rồi cộng lại. INSERT IGNORE để hai tiến
            // trình cùng seed thì chỉ một dòng được tạo.
            $seed = max(0, (int) $seed_fn());
            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                 VALUES (%s, %s, 'no')",
                $option,
                (string) $seed
            ));
            wp_cache_delete($option, 'options');
        }

        return 0;
    }

    /**
     * Cấp mã và bảo đảm chưa ai dùng.
     *
     * @param string $prefix    Mã shop.
     * @param string $separator '' cho phiếu bán/thu/chi, '.' cho phiếu hoàn.
     * @param string $marker    Chữ mốc: B bán/hoàn, T thu, C chi.
     * @param string $option    Option chứa số chạy tương ứng.
     * @param int    $total     Độ dài thân mã.
     */
    private static function issue($prefix, $separator, $marker, $option, $total)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sequence($prefix, $separator, $marker, $option, $total);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_code($prefix, $separator, $marker, $seq, $total);

            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$ledger_table} WHERE local_ledger_code = %s",
                $code
            ));

            if ($exists === 0) {
                return $code;
            }
        }

        /*
         * Không lấy được số sạch sau 50 lần: thà cấp mã có phần đuôi thời gian
         * còn hơn chặn không cho bán. Vẫn đúng dạng (kết thúc bằng chữ số) và
         * vẫn đủ ngắn.
         */
        $digits = self::digits_for($prefix, $separator, $total);
        $number = substr(str_pad((string) time(), $digits, '0', STR_PAD_LEFT), -$digits);
        $letter = self::INFIX_LETTERS[random_int(0, strlen(self::INFIX_LETTERS) - 1)];

        return $prefix
            . $separator
            . $marker
            . self::weave_letter($number, $letter);
    }

    /**
     * Số CHỮ SỐ của phần đuôi, sao cho thân mã tròn TOTAL_LENGTH.
     *
     * Đuôi = chữ mốc B + (các chữ số) + đúng MỘT chữ chen giữa, nên trừ đi 2
     * ký tự: một cho B, một cho chữ chen.
     */
    public static function digits_for($prefix, $separator = '', $total = null)
    {
        $total = $total === null ? self::TOTAL_LENGTH : intval($total);
        $used = strlen((string) $prefix) + strlen((string) $separator) + 2;

        return max(self::MIN_DIGITS, $total - $used);
    }

    /** Ghép mã phiếu bán từ số chạy: 123 → 26003B01K23. */
    public static function format($prefix, $sequence)
    {
        return self::build_code($prefix, '', self::MARKER_LETTER, $sequence, self::TOTAL_LENGTH);
    }

    /**
     * Ghép mã từ số chạy.
     *
     *     26003 B 01 K 23
     *           │ └┬┘ │ └┬┘
     *           │  │  │  └── phần số còn lại, LUÔN kết thúc bằng chữ số
     *           │  │  └───── chữ chen, chỗ đứng bốc ngẫu nhiên mỗi lần cấp
     *           │  └──────── ít nhất một chữ số, để chữ chen không dính chữ B
     *           └─────────── chữ mốc, để cắt ra mã shop
     *
     * ── VÌ SAO CHÈN THÊM MỘT CHỮ ───────────────────────────────────────────
     *
     * Nó vừa nhân sức chứa của mã lên (22 chữ × 10^n số thay vì chỉ 10^n), vừa
     * làm mã khó đụng nhau khi có nhiều nguồn cùng ghi vào sổ. Chữ chen KHÔNG
     * bao giờ đứng sát chữ B (còn phải nhìn ra mã shop) và KHÔNG đứng cuối
     * (mã kết thúc bằng chữ số thì không đời nào đội lốt phiếu tách đuôi Z).
     *
     * ── VẪN KHÔNG TRÙNG ────────────────────────────────────────────────────
     *
     * Chỗ đứng của chữ chen là ngẫu nhiên nhưng CẶP (chữ chen, dãy số) thì suy
     * thẳng từ số chạy. Bỏ chữ chen ra khỏi mã là đọc lại được đúng cặp đó, nên
     * hai số chạy khác nhau không thể ra cùng một mã dù chữ rơi vào chỗ nào.
     */
    private static function build_code($prefix, $separator, $marker, $sequence, $total)
    {
        $sequence = max(1, intval($sequence));
        $digits = self::digits_for($prefix, $separator, $total);
        $letters = self::INFIX_LETTERS;
        $per_series = (int) pow(10, $digits);
        $value = $sequence - 1;

        $letter = $letters[intdiv($value, $per_series) % strlen($letters)];
        $number = str_pad((string) ($value % $per_series), $digits, '0', STR_PAD_LEFT);

        return $prefix
            . $separator
            . $marker
            . self::weave_letter($number, $letter);
    }

    /**
     * Chèn chữ vào giữa dãy số: "0123" + K → "01K23".
     *
     * Chừa ít nhất 1 chữ số phía trước (không dính chữ B) và 2 chữ số phía sau
     * khi dãy đủ dài (không sát cuối). Dãy quá ngắn thì chừa 1 chữ số phía sau
     * — vẫn đủ để mã kết thúc bằng chữ số.
     */
    private static function weave_letter($number, $letter)
    {
        $length = strlen($number);
        if ($length < 2) {
            return $number . $letter;   // không còn chỗ chen, không xảy ra trên thực tế
        }

        $tail_min = $length >= 4 ? 2 : 1;
        $max_position = max(1, $length - $tail_min);
        $position = $max_position > 1 ? random_int(1, $max_position) : 1;

        return substr($number, 0, $position) . $letter . substr($number, $position);
    }

    /**
     * Tách mã đã dệt về lại (chữ chen, dãy số): "01K23" → ['K', '0123'].
     *
     * Trả về mảng rỗng nếu đuôi không đúng dạng (mã cũ, mã nhập tay lạ).
     */
    private static function unweave_letter($tail)
    {
        $tail = strtoupper(trim((string) $tail));

        if (!preg_match('/^(\d+)([A-Z])(\d+)$/', $tail, $m)) {
            return [];
        }

        return [$m[2], $m[1] . $m[3]];
    }

    /** Hậu tố phiếu tách (Z) nếu mã đơn bán gốc đang mang hậu tố đó. */
    private static function promo_split_suffix($source_sale_code)
    {
        $source_sale_code = strtoupper(trim((string) $source_sale_code));
        if ($source_sale_code === '') {
            return '';
        }

        $suffix = class_exists('TGS_POS_Order_Handler')
            ? strtoupper((string) TGS_POS_Order_Handler::promo_split_code_suffix())
            : 'Z';

        if ($suffix === '') {
            return '';
        }

        return substr($source_sale_code, -strlen($suffix)) === $suffix ? $suffix : '';
    }

    private static function ledger_table()
    {
        global $wpdb;

        return defined('TGS_TABLE_LOCAL_LEDGER')
            ? TGS_TABLE_LOCAL_LEDGER
            : ($wpdb->prefix . 'local_ledger');
    }

    /**
     * Lấy số kế tiếp bằng phép cộng nguyên tử.
     *
     * Đọc rồi ghi ở PHP là hai máy cùng cấp ra một số. Ở đây dùng
     * compare-and-swap: chỉ máy nào UPDATE trúng giá trị cũ mới nhận số đó,
     * máy còn lại thấy 0 dòng bị đổi và quay lại đọc số mới.
     *
     * KHÔNG dùng get_option(): nó đọc từ cache, mà cache thì không thấy được
     * số vừa bị máy khác đổi.
     */
    private static function next_sequence($prefix, $separator, $marker, $option, $total)
    {
        global $wpdb;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option
            ));

            // Chưa có dòng đếm: dựng từ mã cao nhất đang có trong sổ, để không
            // giẫm lên dữ liệu nhập từ phần mềm cũ.
            if ($current_raw === null) {
                $seed = self::highest_existing_sequence($prefix, $separator, $marker, $total);
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                     VALUES (%s, %s, 'no')",
                    $option,
                    (string) $seed
                ));

                if ($inserted) {
                    wp_cache_delete($option, 'options');
                }
                continue;
            }

            $current = (int) $current_raw;
            $next = $current + 1;

            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                  WHERE option_name = %s AND option_value = %s",
                (string) $next,
                $option,
                (string) $current_raw
            ));

            if ($changed === 1) {
                wp_cache_delete($option, 'options');
                return $next;
            }
            // 0 dòng đổi = máy khác vừa lấy số đó. Đọc lại rồi thử tiếp.
        }

        return 0;
    }

    /**
     * Số chạy lớn nhất đang có trong sổ cho site này.
     *
     * Chỉ chạy đúng một lần cho mỗi site (lúc dựng dòng đếm). Bỏ qua phiếu tách
     * đuôi Z vì nó dùng lại số của phiếu cha, không phải một số riêng.
     *
     * Với phiếu bán còn dò CẢ DẠNG CŨ ({mã shop}AA{5 số}): site nào đang chạy
     * dở dạng cũ mà bộ đếm khởi tạo lại từ 0 thì mã mới sẽ đâm vào khoảng số
     * đã dùng, và issue() phải quay vòng hàng nghìn lần mới ra được mã sạch.
     */
    private static function highest_existing_sequence($prefix, $separator, $marker, $total)
    {
        global $wpdb;

        $ledger_table = self::ledger_table();
        $digits = self::digits_for($prefix, $separator, $total);
        $head = $prefix . $separator . $marker;

        // Đuôi = chữ chen + các chữ số, nên dài hơn số chữ số đúng 1 ký tự.
        $pattern = $wpdb->esc_like($head) . str_repeat('_', $digits + 1);
        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table}
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $letters = self::INFIX_LETTERS;
        $per_series = (int) pow(10, $digits);
        $head_len = strlen($head);
        $highest = 0;

        foreach ((array) $codes as $code) {
            $parts = self::unweave_letter(substr(strtoupper(trim((string) $code)), $head_len));
            if (empty($parts)) {
                continue;
            }

            $letter_index = strpos($letters, $parts[0]);
            if ($letter_index === false) {
                continue;
            }

            $sequence = $letter_index * $per_series + (int) $parts[1] + 1;
            if ($sequence > $highest) {
                $highest = $sequence;
            }
        }

        // Chỉ mã phiếu BÁN mới có dạng cũ để mà kế thừa số chạy.
        if ($separator === '' && $marker === self::MARKER_LETTER) {
            $highest = max($highest, self::highest_legacy_sale_sequence($prefix));
        }

        return $highest;
    }

    /** Số chạy lớn nhất của dạng cũ {mã shop}{2 chữ}{5 số}. */
    private static function highest_legacy_sale_sequence($prefix)
    {
        global $wpdb;

        $legacy_digits = 5;
        $pattern = $wpdb->esc_like($prefix) . '__' . str_repeat('_', $legacy_digits);

        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM " . self::ledger_table() . "
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $prefix_len = strlen($prefix);
        $highest = 0;

        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            $tail = substr($code, $prefix_len);

            if (!preg_match('/^[A-Z]{2}(\d{' . $legacy_digits . '})$/', $tail, $m)) {
                continue;
            }

            $number = (int) $m[1];
            if ($number > $highest) {
                $highest = $number;
            }
        }

        /*
         * Trả thẳng số cũ: build_code() tự cuộn sang chữ chen kế tiếp khi số
         * vượt sức chứa của phần chữ số, nên không lo tràn.
         */
        return $highest;
    }

    /**
     * Mã phiếu BÁN có đúng dạng không — chấp nhận CẢ dạng cũ.
     *
     * Sổ đang có hàng nghìn phiếu mã HD1_A4K9Q và 26003AA01216. Chỉ nhận dạng
     * mới là mọi chỗ kiểm tra sẽ coi đơn cũ là mã hỏng: mở lại bill, hoàn hàng,
     * gửi thuế đều hỏng theo.
     */
    public static function is_valid($sale_code)
    {
        $sale_code = strtoupper(trim((string) $sale_code));
        if ($sale_code === '') {
            return false;
        }

        // Dạng ĐANG DÙNG: {mã shop}AA{số}
        if (preg_match('/^[A-Z0-9]+' . self::SALE_MARKER . '\d+$/', $sale_code)) {
            return true;
        }

        // Bill Z dạng đang dùng: {mã shop}Z{số}Z
        if (preg_match('/^[A-Z0-9]+' . self::SALE_SPLIT_MARKER . '\d+' . self::SALE_SPLIT_SUFFIX . '$/', $sale_code)) {
            return true;
        }

        // Dạng cũ: {mã shop}B{số}[chữ chen]{số}
        if (preg_match('/^[A-Z0-9]+' . self::MARKER_LETTER . '\d+(?:[A-Z]\d+)?Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ: {mã shop}{2 chữ}{5 số}
        if (preg_match('/^[A-Z0-9]+[A-Z]{2}\d{5}Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ hơn nữa: HD{blog_id}_{chuỗi}
        return (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $sale_code);
    }

    /** Mã phiếu THU/CHI có đúng dạng không — {mã shop}T{số}[chữ chen]{số}. */
    public static function is_valid_cash_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return false;
        }

        return (bool) preg_match(
            '/^[A-Z0-9]+[' . self::MARKER_RECEIPT . self::MARKER_PAYMENT . ']\d+(?:[A-Z]\d+)?$/',
            $code
        );
    }

    /** Mã phiếu HOÀN có đúng dạng không — nhận cả dạng ĐANG DÙNG lẫn dạng CŨ. */
    public static function is_valid_return_code($return_code)
    {
        $return_code = strtoupper(trim((string) $return_code));
        if ($return_code === '') {
            return false;
        }

        // Dạng đang dùng: {mã shop}.A{số}
        if (preg_match('/^[A-Z0-9]+\.' . self::RETURN_MARKER . '\d+$/', $return_code)) {
            return true;
        }

        // Hoàn của bill Z dạng đang dùng: {mã shop}.Z{số}Z
        if (preg_match('/^[A-Z0-9]+\.' . self::RETURN_SPLIT_MARKER . '\d+' . self::RETURN_SPLIT_SUFFIX . '$/', $return_code)) {
            return true;
        }

        // Dạng cũ: {mã shop}.B{số}[chữ chen]{số}[Z]
        return (bool) preg_match(
            '/^[A-Z0-9]+\\' . self::RETURN_SEPARATOR . self::MARKER_LETTER . '\d+(?:[A-Z]\d+)?Z?$/',
            $return_code
        );
    }
}
