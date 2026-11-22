<?php

/**
 * MÃ PHIẾU BÁN & MÃ PHIẾU HOÀN.
 *
 * ⚠️ 09/10/2026: DẠNG MÃ HIỆN HÀNH = hai chế độ theo shop ({shop}AA… | {shop}BT…,
 * bill Z = mã cha + "Z") — xem khối "HAI CHẾ ĐỘ MÃ PHIẾU" bên dưới và
 * tgs_pos/docs/ma-phieu-hai-che-do.md. Phần mô tả ngay dưới đây là LỊCH SỬ
 * (dạng 12 ký tự, tiền tố BT, bill Z {shop}Z{số}Z) — giữ để đọc mã cũ.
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
    const FALLBACK_SITE_PREFIX = 'CNTES';

    /* ─────────────────────────────────────────────────────────────────────────
     * HAI CHẾ ĐỘ MÃ PHIẾU THEO TỪNG SHOP (từ 09/10/2026)
     * Xem tgs_pos/docs/ma-phieu-hai-che-do.md — TÀI LIỆU CHÍNH của phần này.
     *
     *   CHẾ ĐỘ           PHIẾU BÁN          BILL Z              PHIẾU HOÀN
     *   'htsoft'         26001AA20505       26001AA20505Z       26001.A00269
     *   'bt' (mặc định)  26001BT10000       26001BT10000Z       26001.B00001
     *
     *   • {mã shop} = wp_blogs.tgs_site_code (chưa khai → CNTES).
     *   • 'htsoft' = "tuân theo lệ mã phiếu HTsoft": NỐI TIẾP số của phần mềm cũ
     *     (admin đặt số kế thừa ở Cài đặt → Cấu hình mã phiếu kế thừa).
     *   • 'bt'     = mã riêng BTsoft: bán bắt đầu từ 10000, hoàn từ 00001.
     *   • Bill Z LUÔN = mã phiếu cha + "Z". Không tiêu số của bộ đếm.
     *   • Mỗi chế độ MỘT bộ đếm riêng (option riêng) → đổi chế độ qua lại không
     *     làm số của chế độ kia chạy lùi hay trùng.
     *   • Phần số đệm 5 chữ số; vượt 99999 thì tự dài ra, không quay vòng.
     * ──────────────────────────────────────────────────────────────────────── */
    const MODE_OPTION = 'tgs_pos_code_mode';
    const MODE_HTSOFT = 'htsoft';
    const MODE_BT = 'bt';

    /** Mốc phiếu bán / phiếu hoàn của chế độ 'bt'. */
    const SALE_MARKER_BT = 'BT';
    const RETURN_MARKER_BT = 'B';

    /** Số chữ số tối thiểu của phần số (đệm 0 bên trái). */
    const SEQ_PAD = 5;

    /*
     * ─── TRÙNG MÃ CHỈ XÉT TRONG CÙNG LOẠI PHIẾU (09/10/2026) ─────────────────
     *
     * Sổ local_ledger chứa MỌI loại phiếu, và phiếu THU đẩy HTsoft ngày trước
     * mang mã HTsoft cấp cùng dạng với phiếu bán: "Phiếu thu 26001AA20500 (Thu
     * tiền từ 26001AA20128)". HTsoft đánh số hoá đơn và phiếu thu ở hai bảng
     * riêng nên bên đó hai số ấy không đụng nhau; còn bên mình, kiểm "mã đã có
     * trong sổ chưa" mà KHÔNG lọc loại phiếu thì phiếu thu 20500–20577 chiếm chỗ
     * của phiếu bán — vụ Bảo Hà: đặt kế thừa 20505 mà đơn nhảy lên 20578.
     *
     * Nay: phiếu BÁN chỉ so với phiếu bán (loại 10), phiếu HOÀN chỉ so với phiếu
     * hoàn (loại 11). Phiếu bán và phiếu thu trùng mã là hợp lệ, y như HTsoft.
     */
    private static function type_sale()
    {
        return defined('TGS_LEDGER_TYPE_SALE_ORDER') ? (int) TGS_LEDGER_TYPE_SALE_ORDER : 10;
    }

    private static function type_return()
    {
        return defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? (int) TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
    }

    /** Mã này đã có ở một PHIẾU BÁN (kể cả bill Z) trong sổ của blog đang đứng chưa. */
    public static function sale_code_exists($code)
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::ledger_table() . ' WHERE local_ledger_code = %s AND local_ledger_type = %d',
            (string) $code,
            self::type_sale()
        )) > 0;
    }

    /** Số ký tự tối đa của mã shop trong mã phiếu. */
    const SHOP_CODE_MAX = 5;

    /** Số phiếu bán ĐẦU TIÊN của chế độ 'bt'. */
    const BT_SALE_FIRST = 10000;

    /* ─────────────────────────────────────────────────────────────────────────
     * PHIẾU BÁN TRÀN 99999 → SANG DẢI CHỮ KẾ TIẾP (10/2026)
     *
     *   26001AA99999 → 26001AB00001 → … → 26001AB99999 → 26001AC00001 → …
     *   26001BT99999 → 26001BU00001 → …
     *
     * Bộ đếm vẫn là MỘT số nguyên tăng dần (không quay về 1); chỉ cách VIẾT mã
     * là chia theo dải, mỗi dải 99999 số (00001…99999):
     *
     *     dải   = (số - 1) div 99999        → cộng vào cặp chữ mốc (AA + 1 = AB)
     *     số in = (số - 1) mod 99999 + 1
     *
     * Hai chế độ dùng hai khoảng dải KHÔNG giao nhau để nhìn mã là biết của chế
     * độ nào:  'htsoft' = AA … BS (45 dải ≈ 4,5 triệu phiếu) · 'bt' = BT … ZZ.
     * Phiếu HOÀN không chia dải (số tự dài ra khi vượt 99999).
     * ──────────────────────────────────────────────────────────────────────── */
    const SALE_SERIES_SIZE = 99999;

    /** Cặp chữ → số thứ tự 0…675 (AA=0, AB=1, …, ZZ=675). -1 nếu không phải 2 chữ cái. */
    private static function letters_index($letters)
    {
        $letters = strtoupper((string) $letters);
        if (!preg_match('/^[A-Z]{2}$/', $letters)) {
            return -1;
        }

        return (ord($letters[0]) - 65) * 26 + (ord($letters[1]) - 65);
    }

    private static function index_letters($index)
    {
        $index = max(0, min(675, (int) $index));

        return chr(65 + intdiv($index, 26)) . chr(65 + $index % 26);
    }

    /** [dải đầu, dải cuối] (theo letters_index) của một chế độ, nhận diện qua cặp chữ mốc đầu. */
    private static function series_range($start_marker)
    {
        $bt = self::letters_index(self::SALE_MARKER_BT);

        return strtoupper((string) $start_marker) === self::SALE_MARKER_BT
            ? [$bt, 675]
            : [self::letters_index(self::SALE_MARKER), $bt - 1];
    }

    /** Chế độ mã phiếu của shop: 'htsoft' | 'bt' (mặc định 'bt'). */
    public static function mode($blog_id = null)
    {
        $current = get_current_blog_id();
        $blog_id = $blog_id === null ? $current : intval($blog_id);

        $raw = (is_multisite() && $blog_id > 0 && $blog_id !== $current)
            ? TGS_POS_Site::opt($blog_id, self::MODE_OPTION, self::MODE_BT)
            : get_option(self::MODE_OPTION, self::MODE_BT);

        return $raw === self::MODE_HTSOFT ? self::MODE_HTSOFT : self::MODE_BT;
    }

    /** Đặt chế độ cho blog ĐANG ĐỨNG (caller tự switch_to_blog). */
    public static function set_mode($mode)
    {
        $mode = $mode === self::MODE_HTSOFT ? self::MODE_HTSOFT : self::MODE_BT;
        update_option(self::MODE_OPTION, $mode, false);

        return $mode;
    }

    /** Mốc phiếu bán theo chế độ: "AA" (htsoft) | "BT" (bt). */
    public static function sale_marker($blog_id = null)
    {
        return self::mode($blog_id) === self::MODE_HTSOFT ? self::SALE_MARKER : self::SALE_MARKER_BT;
    }

    /** Mốc phiếu hoàn theo chế độ: "A" (htsoft) | "B" (bt). */
    public static function return_marker($blog_id = null)
    {
        return self::mode($blog_id) === self::MODE_HTSOFT ? self::RETURN_MARKER : self::RETURN_MARKER_BT;
    }

    private static function mode_suffix($blog_id = null)
    {
        return self::mode($blog_id) === self::MODE_HTSOFT ? '_ht' : '_bt';
    }

    /** Option BỘ ĐẾM phiếu bán của chế độ đang bật (số vừa cấp gần nhất). */
    public static function sale_seq_option($blog_id = null)
    {
        return 'tgs_pos_sale_seq' . self::mode_suffix($blog_id);
    }

    /** Option SỐ KẾ THỪA phiếu bán của chế độ đang bật (admin đặt). */
    public static function sale_inherit_option($blog_id = null)
    {
        return 'tgs_pos_sale_inherit' . self::mode_suffix($blog_id);
    }

    /** Option BỘ ĐẾM phiếu hoàn (bill chính) của chế độ đang bật. */
    public static function return_seq_option($blog_id = null)
    {
        return 'tgs_pos_return_seq' . self::mode_suffix($blog_id);
    }

    /** Option SỐ KẾ THỪA phiếu hoàn của chế độ đang bật. */
    public static function return_inherit_option($blog_id = null)
    {
        return 'tgs_pos_return_inherit' . self::mode_suffix($blog_id);
    }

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
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        if ($blog_id <= 0) {
            return self::FALLBACK_SITE_PREFIX;
        }

        static $cache = [];
        if (isset($cache[$blog_id])) {
            return $cache[$blog_id];
        }

        // Mã shop đọc qua cache `global.site` (mọi shop một lần). Riêng bộ đếm
        // số phiếu (current_sale_seq/claim_*) vẫn đọc thẳng DB — không qua cache.
        $code = TGS_POS_Site_Reader::code($blog_id);

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)));
        $code = $code !== '' ? $code : self::FALLBACK_SITE_PREFIX;

        /*
         * MÃ SHOP TRONG MÃ PHIẾU TỐI ĐA 5 KÝ TỰ (chốt 10/2026): dài hơn thì lấy
         * 5 ký tự đầu — CNTEST → CNTES. Trùng với cách HTsoft lấy tiền tố chi
         * nhánh (LEFT(tên, 5)), và giữ mã phiếu bán tròn 12 ký tự. Mã shop là
         * CHUỖI: số 0 đứng đầu giữ nguyên (02011 → 02011), không ép thành số.
         */
        if (strlen($code) > self::SHOP_CODE_MAX) {
            $code = substr($code, 0, self::SHOP_CODE_MAX);
        }

        /*
         * Từ 09/10/2026 mã phiếu BÁN / HOÀN mang MÃ SHOP thật (tgs_site_code),
         * không còn tiền tố chung "BT". Phiếu THU / CHI vẫn dùng "BT" — xem
         * generate_receipt_code() / generate_payment_code().
         */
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

    /*
     * ─── SỐ ĐÃ GIỮ MÀ ĐƠN KHÔNG LƯU → CẤP LẠI, KHÔNG ĐỂ THỦNG (09/10/2026) ────
     *
     * Số phiếu bị "tiêu" ngay lúc bấm Thanh toán (claim), TRƯỚC khi đơn nằm
     * trong sổ. Đơn không thành là số đó mất: khách quét QR rồi bỏ, QR hết hạn,
     * nhân viên bấm Huỷ ở màn QR để chia lại tiền, lỗi giữa chừng, máy chủ đứt.
     * Vụ Bảo Hà 09/10: 20514 → 20516, mất 20515, cả ba đơn quanh đó đều là QR.
     * release_sale_sequence() chỉ trả được khi chưa máy nào lấy số sau — nhiều
     * máy bán cùng lúc thì gần như không bao giờ trả được.
     *
     * Nay mỗi số đã giữ được ghi vào một sổ nhỏ (option …_resv):
     *     số chạy => [t => lúc giữ, o => ai giữ (checkout_token của giỏ hàng)]
     *
     *   • Đơn lưu xong  → mã có trong sổ phiếu bán → dòng giữ tự bị dọn.
     *   • Đơn hỏng, release_sale_sequence() gọi được → t = 0: cấp lại NGAY.
     *   • Không ai báo gì (bỏ ngang, máy chủ chết)   → quá RESV_TTL giây là coi
     *     như bỏ, cấp lại. TTL phải dài hơn đời mã QR (5 phút).
     *   • CHÍNH giỏ hàng đó bấm lại (huỷ QR rồi chia lại tiền / đổi sang tiền
     *     mặt) → lấy lại đúng số của mình ngay, không tốn số mới.
     *
     * peek() / issue_sale() / claim_sale_sequence() đều ưu tiên số bỏ dở NHỎ
     * NHẤT trước khi đụng tới bộ đếm, nên dãy mã tự lấp kín. Cái giá: số được
     * lấp có thể ra SAU vài số lớn hơn nó (20515 lập sau 20517) — chấp nhận, vì
     * yêu cầu là không được sót mã.
     *
     * Mọi thay đổi sổ giữ số đi trong GET_LOCK theo shop; không lấy được khoá
     * thì chạy như cũ (chỉ bộ đếm), không đụng sổ giữ số.
     */
    const RESV_TTL = 900;

    /** Ai đang xin số ở request này — checkout_token của giỏ hàng. */
    private static $claim_owner = '';

    public static function set_claim_owner($owner)
    {
        self::$claim_owner = substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $owner), 0, 64);
    }

    private static function resv_option($blog_id = null)
    {
        return self::sale_seq_option($blog_id) . '_resv';
    }

    private static function resv_ttl()
    {
        return max(60, (int) apply_filters('tgs_pos_sale_code_reservation_ttl', self::RESV_TTL));
    }

    private static function seq_lock($blog_id)
    {
        global $wpdb;

        $name = substr('tgs_sale_seq_' . md5(DB_NAME . '|' . $wpdb->options . '|' . self::sale_seq_option($blog_id)), 0, 60);

        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $name)) === 1 ? $name : '';
    }

    private static function seq_unlock($name)
    {
        global $wpdb;

        if ($name !== '') {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    /** @return array<int, array{t:int, o:string}> */
    private static function resv_read($blog_id)
    {
        global $wpdb;

        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::resv_option($blog_id)
        ));
        $map = [];
        foreach ((array) json_decode((string) $raw, true) as $seq => $row) {
            $seq = (int) $seq;
            if ($seq > 0 && is_array($row)) {
                $map[$seq] = ['t' => (int) ($row['t'] ?? 0), 'o' => (string) ($row['o'] ?? '')];
            }
        }
        ksort($map);

        return $map;
    }

    private static function resv_write($blog_id, array $map)
    {
        global $wpdb;

        ksort($map);
        if (count($map) > 500) {
            $map = array_slice($map, -500, null, true);
        }
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')
             ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
            self::resv_option($blog_id),
            wp_json_encode((object) $map)
        ));
    }

    /** Ghi "số này đang có người giữ" — chỉ gọi khi ĐÃ cầm khoá. */
    private static function resv_hold($blog_id, $seq)
    {
        $map = self::resv_read($blog_id);
        $map[(int) $seq] = ['t' => time(), 'o' => self::$claim_owner];
        self::resv_write($blog_id, $map);
    }

    /**
     * Số bỏ dở NHỎ NHẤT đang cấp lại được (0 = không có).
     *
     * @param int  $only_seq Chỉ hỏi riêng số này (lúc chốt mã khách gửi lên).
     * @param bool $write    Dọn luôn các dòng đã hết ý nghĩa — chỉ khi đã cầm khoá.
     */
    private static function reusable_hole($blog_id, $only_seq = 0, $write = false)
    {
        global $wpdb;

        $map = self::resv_read($blog_id);
        if (!$map) {
            return 0;
        }

        $counter_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::sale_seq_option($blog_id)
        ));
        if ($counter_raw === null) {
            return 0;
        }
        $counter = (int) $counter_raw;
        $floor = (int) self::inherited_start($blog_id);
        $prefix = self::site_prefix($blog_id);
        $marker = self::sale_marker($blog_id);
        $expired_before = time() - self::resv_ttl();
        $found = 0;
        $changed = false;

        foreach ($map as $seq => $row) {
            // Bộ đếm đã bị đặt lại thấp hơn, hoặc số nằm dưới mốc kế thừa: bỏ dòng
            if ($seq > $counter || $seq <= $floor) {
                unset($map[$seq]);
                $changed = true;
                continue;
            }
            $code = self::build_sale_code($prefix, $seq, $marker);
            if (is_wp_error($code)) {
                unset($map[$seq]);
                $changed = true;
                continue;
            }
            // Đơn đã lưu (hoặc có bill Z của nó): số đã dùng thật, hết việc
            $used = (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM ' . self::ledger_table() . ' WHERE local_ledger_code IN (%s, %s) AND local_ledger_type = %d',
                $code,
                $code . self::SALE_SPLIT_SUFFIX,
                self::type_sale()
            ));
            if ($used > 0) {
                unset($map[$seq]);
                $changed = true;
                continue;
            }
            if ($found > 0 || ($only_seq > 0 && $seq !== (int) $only_seq)) {
                continue;
            }
            $mine = self::$claim_owner !== '' && $row['o'] === self::$claim_owner;
            if ($row['t'] === 0 || $row['t'] <= $expired_before || $mine) {
                $found = $seq;
            }
        }

        if ($write && $changed) {
            self::resv_write($blog_id, $map);
        }

        return $found;
    }

    /**
     * Khai một số ĐÃ KHUYẾT từ trước (chưa có phiếu bán nào mang) để đơn kế tiếp
     * lấp vào. Dùng cho tools/lap-so-khuyet.php. Trả '' nếu được, hoặc lý do từ chối.
     */
    public static function offer_hole($seq, $blog_id = null)
    {
        $seq = (int) $seq;
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        if ($seq <= 0 || $seq > self::current_sale_seq($blog_id)) {
            return 'Số này chưa tới lượt (lớn hơn bộ đếm) — không phải số khuyết.';
        }
        if ($seq <= (int) self::inherited_start($blog_id)) {
            return 'Số này nằm dưới mốc kế thừa (thuộc phần mềm cũ).';
        }
        $code = self::build_sale_code(self::site_prefix($blog_id), $seq, self::sale_marker($blog_id));
        if (is_wp_error($code)) {
            return $code->get_error_message();
        }
        if (self::sale_code_exists($code) || self::sale_code_exists($code . self::SALE_SPLIT_SUFFIX)) {
            return 'Mã ' . $code . ' đã có phiếu bán — không khuyết.';
        }
        $lock = self::seq_lock($blog_id);
        if ($lock === '') {
            return 'Đang có máy chốt đơn, thử lại sau vài giây.';
        }
        try {
            $map = self::resv_read($blog_id);
            $map[$seq] = ['t' => 0, 'o' => ''];
            self::resv_write($blog_id, $map);
        } finally {
            self::seq_unlock($lock);
        }

        return '';
    }

    /** Các số đang giữ / bỏ dở của shop — cho công cụ kiểm tra. */
    public static function reservations($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);

        return self::resv_read($blog_id);
    }

    /**
     * ─── CHỐT SỐ Ở BƯỚC CUỐI: LÚC ĐƠN GHI VÀO SỔ (09/10/2026) ────────────────
     *
     * Gọi ở đúng một chỗ: TGS_POS_Order_Handler::create_order(), SAU khi đã cầm
     * khoá theo shop và ĐÃ mở transaction, ngay trước khi ghi phiếu bán — với
     * mọi hình thức thanh toán. Trả về mã mà đơn này PHẢI mang:
     *
     *     số bỏ dở nhỏ nhất (nếu có)  →  không thì  bộ đếm + 1
     *
     * Mã đang hiện trên tab / in trong nội dung QR chỉ là mã DỰ KIẾN. Trùng với
     * số tới lượt thì giữ; máy khác đã ra đơn trước thì đơn này nhận số kế tiếp.
     *
     * Vì sao hết thủng số:
     *   • Không ai giữ số trước nữa — khách bỏ QR, QR hết hạn, bấm Huỷ, lỗi kiểm
     *     tra giữa chừng đều KHÔNG tốn số nào.
     *   • Số chỉ tăng bên trong transaction ghi đơn: đơn hỏng → ROLLBACK → bộ
     *     đếm lùi về theo (wp_options InnoDB). Bảng MyISAM thì caller gọi
     *     release_sale_sequence() như cũ, số vào sổ bỏ dở và đơn kế tiếp lấy lại.
     *   • create_order() chạy trong GET_LOCK theo shop → các máy xếp hàng, số ra
     *     đúng thứ tự ghi sổ.
     *
     * Mã không thuộc dãy của shop (mã nhập tay, mã phần mềm cũ) thì trả nguyên.
     */
    public static function final_sale_code($provisional_code, $blog_id = null)
    {
        global $wpdb;

        $provisional_code = strtoupper(trim((string) $provisional_code));
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        if (self::own_series_seq($provisional_code) <= 0) {
            return $provisional_code;
        }

        $prefix = self::site_prefix($blog_id);
        $marker = self::sale_marker($blog_id);
        $lock = self::seq_lock($blog_id);
        try {
            if ($lock !== '') {
                $hole = self::reusable_hole($blog_id, 0, true);
                if ($hole > 0) {
                    $code = self::build_sale_code($prefix, $hole, $marker);
                    if (!is_wp_error($code)) {
                        return $code;
                    }
                }
            }

            for ($attempt = 0; $attempt < 50; $attempt++) {
                $seq = self::next_sale_sequence($prefix, $blog_id);
                if ($seq <= 0) {
                    break;
                }
                $code = self::build_sale_code($prefix, $seq, $marker);
                if (is_wp_error($code)) {
                    break;
                }
                if (!self::sale_code_exists($code)) {
                    return $code;
                }
                // Số này đã có phiếu (nhập tay / phần mềm cũ): bộ đếm đã +1, thử số sau
            }
        } finally {
            self::seq_unlock($lock);
        }

        return $provisional_code;
    }

    /**
     * Như generate() nhưng trả cả số chạy: ['code' => string, 'seq' => int,
     * 'prefix' => string] hoặc WP_Error.
     */
    public static function issue_sale($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        $lock = self::seq_lock($blog_id);
        try {
            return self::issue_sale_locked($blog_id, $lock !== '');
        } finally {
            self::seq_unlock($lock);
        }
    }

    private static function issue_sale_locked($blog_id, $locked)
    {
        global $wpdb;

        $prefix = self::site_prefix($blog_id);
        $ledger_table = self::ledger_table();

        // Có số bỏ dở thì lấp trước, chưa đụng tới bộ đếm
        if ($locked) {
            $hole = self::reusable_hole($blog_id, 0, true);
            if ($hole > 0) {
                $code = self::build_sale_code($prefix, $hole, self::sale_marker($blog_id));
                if (!is_wp_error($code)) {
                    self::resv_hold($blog_id, $hole);

                    return ['code' => $code, 'seq' => $hole, 'prefix' => $prefix];
                }
            }
        }

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sale_sequence($prefix, $blog_id);
            if ($seq <= 0) {
                break;
            }

            $code = self::build_sale_code($prefix, $seq, self::sale_marker($blog_id));
            if (is_wp_error($code)) {
                return $code;
            }

            // Chỉ so với PHIẾU BÁN — phiếu thu / phiếu khác trùng mã không tính
            $exists = self::sale_code_exists($code) ? 1 : 0;

            if ($exists === 0) {
                if ($locked) {
                    self::resv_hold($blog_id, $seq);
                }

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

        // Có số bỏ dở cấp lại được thì đó mới là số kế tiếp (chỉ đọc, không dọn sổ)
        $hole = self::reusable_hole($blog_id);
        $next = $hole > 0 ? $hole : $current + 1;

        $code = self::build_sale_code($prefix, $next, self::sale_marker($blog_id));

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

        $option = self::sale_seq_option($blog_id);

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
                    (string) max($seq, self::sale_seed($blog_id))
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
            self::sale_seq_option($blog_id)
        ));

        if ($current_raw !== null) {
            return (int) $current_raw;
        }

        return self::sale_seed($blog_id);
    }

    /**
     * Số khởi đầu của bộ đếm phiếu bán khi CHƯA có dòng đếm:
     * max(số cao nhất đang có trong sổ của đúng dãy mã này, số kế thừa).
     */
    public static function sale_seed($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);

        return max(
            self::highest_existing_sale_seq(self::site_prefix($blog_id), self::sale_marker($blog_id)),
            self::inherited_start($blog_id)
        );
    }

    /**
     * Số chạy của một mã phiếu bán NẾU nó thuộc đúng dãy đang dùng của shop
     * (đúng mã shop + đúng mốc của chế độ đang bật, không phải bill Z). Khác đi
     * trả 0 — mã của shop khác, của chế độ kia, mã cũ "BTAA…", mã HTsoft lạ…
     * đều KHÔNG được đụng vào bộ đếm.
     */
    public static function own_series_seq($code, $blog_id = null)
    {
        return self::series_seq_of(
            $code,
            self::site_prefix($blog_id),
            self::sale_marker($blog_id)
        );
    }

    /**
     * Số chạy (số nguyên của bộ đếm) của mã {prefix}{cặp chữ}{số} nếu cặp chữ
     * nằm trong khoảng dải của chế độ có mốc đầu $start_marker. Bill Z, mã shop
     * khác, dải của chế độ kia → 0.
     */
    private static function series_seq_of($code, $prefix, $start_marker)
    {
        $code = strtoupper(trim((string) $code));
        $prefix = strtoupper((string) $prefix);
        if ($code === '' || $prefix === ''
            || !preg_match('/^' . preg_quote($prefix, '/') . '([A-Z]{2})(\d+)$/', $code, $m)) {
            return 0;
        }

        [$first, $last] = self::series_range($start_marker);
        $index = self::letters_index($m[1]);
        $number = (int) $m[2];
        if ($index < $first || $index > $last || $number <= 0) {
            return 0;
        }
        // Dải đầu được phép vượt 99999 (mã viết kiểu cũ "tự dài ra"); các dải sau thì không.
        if ($index > $first && $number > self::SALE_SERIES_SIZE) {
            return 0;
        }

        return ($index - $first) * self::SALE_SERIES_SIZE + $number;
    }

    /**
     * TRẢ LẠI số vừa chốt khi đơn KHÔNG lưu được (lỗi tồn, lỗi DB…) — để dãy số
     * không thủng. Chỉ trả khi bộ đếm VẪN đang đứng đúng ở $seq (chưa máy nào
     * lấy số sau đó) và mã chưa nằm trong sổ. Nguyên tử (compare-and-swap);
     * không thoả thì thôi — thà thủng một số còn hơn cấp trùng.
     */
    public static function release_sale_sequence($seq, $blog_id = null)
    {
        global $wpdb;

        $seq = intval($seq);
        if ($seq <= 0) {
            return false;
        }
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);

        $code = self::build_sale_code(self::site_prefix($blog_id), $seq, self::sale_marker($blog_id));
        $used = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::ledger_table() . ' WHERE local_ledger_code IN (%s, %s) AND local_ledger_type = %d',
            $code,
            $code . self::SALE_SPLIT_SUFFIX,
            self::type_sale()
        ));
        if ($used > 0) {
            return false;
        }

        $option = self::sale_seq_option($blog_id);
        $lock = self::seq_lock($blog_id);
        try {
            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
                (string) ($seq - 1),
                $option,
                (string) $seq
            ));
            if ($changed === 1) {
                wp_cache_delete($option, 'options');
            }
            if ($lock !== '') {
                $map = self::resv_read($blog_id);
                if ($changed === 1) {
                    // Bộ đếm đã lùi về: số này lại là "số kế tiếp" bình thường
                    unset($map[$seq]);
                } elseif ($seq <= self::current_sale_seq($blog_id)) {
                    // Máy khác đã lấy số sau → không lùi bộ đếm được. Đánh dấu bỏ dở
                    // (t = 0) để đơn kế tiếp lấy lại đúng số này.
                    $map[$seq] = ['t' => 0, 'o' => ''];
                }
                self::resv_write($blog_id, $map);

                return true;
            }

            return $changed === 1;
        } finally {
            self::seq_unlock($lock);
        }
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
        $lock = self::seq_lock($blog_id);
        try {
            // Số khách gửi lên là một số bỏ dở cấp lại được (hoặc chính giỏ hàng
            // này đã giữ nó ở lần bấm trước) → nhận luôn, không cần là số kế tiếp.
            if ($lock !== '' && self::reusable_hole($blog_id, $seq, true) === $seq) {
                self::resv_hold($blog_id, $seq);

                return true;
            }

            $won = self::claim_sale_sequence_cas($seq, $blog_id);
            if ($won && $lock !== '') {
                self::resv_hold($blog_id, $seq);
            }

            return $won;
        } finally {
            self::seq_unlock($lock);
        }
    }

    private static function claim_sale_sequence_cas($seq, $blog_id)
    {
        global $wpdb;

        $option = self::sale_seq_option($blog_id);
        $expected = $seq - 1;

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                $option
            ));

            if ($current_raw === null) {
                $seed = self::sale_seed($blog_id);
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
        $option = self::sale_inherit_option($blog_id);

        $value = (is_multisite() && $blog_id > 0 && $blog_id !== $current)
            ? (int) TGS_POS_Site::opt($blog_id, $option, 0)
            : (int) get_option($option, 0);

        // Chế độ 'bt': mã đầu tiên là {shop}BT10000 → bộ đếm khởi đầu ở 9999.
        $floor = self::mode($blog_id) === self::MODE_BT ? self::BT_SALE_FIRST - 1 : 0;

        return max($floor, $value);
    }

    /**
     * Số chữ số phần đuôi để thân mã phiếu bán tròn 12 ký tự.
     * digits = 12 - len(shop) - len("AA").
     */
    public static function sale_digits_for($prefix)
    {
        return self::SEQ_PAD; // 26001AA20505 · 26001BT10000 — không còn co giãn theo độ dài mã shop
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
    public static function build_sale_code($prefix, $sequence, $marker = null)
    {
        $sequence = max(1, intval($sequence));
        $marker = $marker === null ? self::sale_marker() : (string) $marker;

        // Tràn 99999 → sang dải chữ kế tiếp: …AA99999 → …AB00001 (xem SALE_SERIES_SIZE).
        [$first, $last] = self::series_range($marker);
        $series = intdiv($sequence - 1, self::SALE_SERIES_SIZE);
        $number = ($sequence - 1) % self::SALE_SERIES_SIZE + 1;
        if ($first + $series > $last) {
            // Hết dải chữ của chế độ (hàng triệu phiếu) — dồn vào dải cuối, số tự dài ra.
            $number = $sequence - ($last - $first) * self::SALE_SERIES_SIZE;
            $series = $last - $first;
        }

        return $prefix . self::index_letters($first + $series)
            . str_pad((string) $number, self::SEQ_PAD, '0', STR_PAD_LEFT);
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

        // Từ 09/10/2026: bill Z = mã phiếu cha + "Z" (26001AA20505 → 26001AA20505Z).
        return $code . self::SALE_SPLIT_SUFFIX;
    }

    /**
     * Mọi mã bill Z có thể có của một phiếu cha — dạng ĐANG DÙNG trước, rồi
     * dạng cũ {shop}Z{số}Z (đơn trước 09/10/2026). Dùng để TÌM bill Z đã có;
     * tạo mới thì luôn dùng to_split_code().
     */
    public static function split_code_candidates($parent_sale_code)
    {
        $code = strtoupper(trim((string) $parent_sale_code));
        if ($code === '') {
            return [];
        }

        $out = [$code . self::SALE_SPLIT_SUFFIX];
        if (preg_match('/^([A-Z0-9]+?)' . self::SALE_MARKER . '(\d+)$/', $code, $m)) {
            $out[] = $m[1] . self::SALE_SPLIT_MARKER . $m[2] . self::SALE_SPLIT_SUFFIX;
        }

        return array_values(array_unique($out));
    }

    /**
     * Bóc mã phiếu bán về ['prefix', 'marker', 'seq', 'is_split'].
     *
     *   26001AA20505   → 26001 · AA · 20505
     *   26001BT10000Z  → 26001 · BT · 10000 · bill Z
     *   BTZ00012340Z   → BT · AA · 12340 · bill Z   (dạng cũ trước 09/10/2026)
     *
     * Trả null nếu không đọc được. KHÔNG tự coi mã là "của shop này" — muốn
     * biết thì dùng own_series_seq().
     */
    public static function parse_sale_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        // {shop}{cặp chữ dải}{số}[Z] — 'seq' ở đây là SỐ IN TRÊN MÃ (chưa quy về
        // số của bộ đếm; muốn số bộ đếm dùng own_series_seq()).
        if (preg_match('/^([A-Z0-9]+?)([A-Z]{2})(\d+)(' . self::SALE_SPLIT_SUFFIX . '?)$/', $code, $m)) {
            return ['prefix' => $m[1], 'marker' => $m[2], 'seq' => (int) $m[3], 'is_split' => $m[4] !== ''];
        }

        // Bill Z dạng cũ {shop}Z{số}Z (mã shop toàn số)
        if (preg_match('/^([A-Z0-9]+?)' . self::SALE_SPLIT_MARKER . '(\d+)' . self::SALE_SPLIT_SUFFIX . '$/', $code, $m)) {
            return ['prefix' => $m[1], 'marker' => self::SALE_MARKER, 'seq' => (int) $m[2], 'is_split' => true];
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
    public static function highest_existing_sale_seq($prefix, $marker = null)
    {
        global $wpdb;

        $prefix = strtoupper((string) $prefix);
        $marker = $marker === null ? self::sale_marker() : (string) $marker;
        $highest = 0;

        // Mọi mã {shop}{cặp chữ}{số}[Z] có cặp chữ thuộc khoảng dải của chế độ.
        // Gồm cả mã HTsoft cấp về ngày trước — cùng dạng nên tự nối tiếp.
        // CHỈ phiếu bán (loại 10) — phiếu thu mang mã HTsoft cùng dạng không tính
        $codes = $wpdb->get_col($wpdb->prepare(
            'SELECT local_ledger_code FROM ' . self::ledger_table() . ' WHERE local_ledger_code LIKE %s AND local_ledger_type = %d',
            $wpdb->esc_like($prefix) . '%',
            self::type_sale()
        ));

        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            /*
             * BỎ QUA mã đuôi Z: bill Z dùng lại số của phiếu cha (cha đã được
             * tính), còn bill Z DẠNG CŨ {shop}Z{số}Z của shop mã 6 ký tự
             * (CNTESTZ12185Z) mà bỏ chữ Z cuối sẽ bị đọc nhầm thành dải "TZ"
             * của mã shop 5 ký tự CNTES — làm bộ đếm nhảy vọt.
             */
            if (substr($code, -1) === self::SALE_SPLIT_SUFFIX) {
                continue;
            }
            $highest = max($highest, self::series_seq_of($code, $prefix, $marker));
        }

        return $highest;
    }

    /**
     * Số chạy phiếu bán kế tiếp bằng phép cộng nguyên tử (KHÔNG qua cache).
     * Dòng đếm chưa có thì seed từ max(mã cao nhất đang có, cấu hình kế thừa).
     * Cùng cơ chế khoá dòng với mọi bộ đếm khác — xem advance_seq_option().
     */
    private static function next_sale_sequence($prefix, $blog_id)
    {
        return self::advance_seq_option(self::sale_seq_option($blog_id), static function () use ($blog_id) {
            return self::sale_seed($blog_id);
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
            self::LOCAL_PREFIX, // thu/chi KHÔNG đổi theo chế độ mã phiếu bán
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
            self::LOCAL_PREFIX,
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
        /*
         * Chốt 10/2026: phiếu hoàn của BILL Z KHÔNG mang đuôi Z và KHÔNG có bộ đếm
         * riêng nữa — mọi phiếu hoàn (của bill chính lẫn bill Z) chạy CHUNG một
         * trình tự {shop}.A{số} / {shop}.B{số}. Chỉ PHIẾU BÁN mới có bill Z (mã
         * cha + "Z"). $source_sale_code giữ lại cho tương thích chỗ gọi.
         */
        $is_split = false;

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

            $code = self::build_return_code($prefix, $seq, $is_split, self::return_marker($blog_id));

            // Chỉ so với PHIẾU HOÀN
            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$ledger_table} WHERE local_ledger_code = %s AND local_ledger_type = %d",
                $code,
                self::type_return()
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
        return self::SEQ_PAD; // 26001.A00269 · 26001.B00001 · 26001.Z00001Z
    }

    /**
     * Ghép mã phiếu hoàn từ số chạy.
     *   107 → 02011.A00107       ($is_split = false)
     *   107 → 02011.Z0107Z       ($is_split = true)
     *
     * Số vượt sức chứa chữ số: KHÔNG chặn — trả mã độ rộng tự nhiên + ghi log
     * (chỉ site CNTEST chưa khai mã mới chạm).
     */
    public static function build_return_code($prefix, $sequence, $is_split = false, $marker = null)
    {
        $sequence = max(1, intval($sequence));
        $number = str_pad((string) $sequence, self::SEQ_PAD, '0', STR_PAD_LEFT);

        $marker = $marker === null ? self::return_marker() : (string) $marker;

        /*
         * Hoàn của bill Z (nội bộ, không đi thuế): CÙNG DẠNG mã hoàn thường, chỉ
         * thêm ĐUÔI "Z" — 26001.A00012Z. KHÔNG còn chữ Z chen giữa (dạng cũ
         * {shop}.Z{số}Z). Số lấy từ bộ đếm RIÊNG của hoàn bill Z nên không ăn vào
         * dãy số chứng từ thuế của phiếu hoàn thường.
         */
        return $prefix . self::RETURN_SEPARATOR . $marker . $number
            . ($is_split ? self::RETURN_SPLIT_SUFFIX : '');
    }

    /**
     * Bóc mã phiếu hoàn về ['prefix', 'marker', 'seq', 'is_split'].
     * Trả null nếu không đọc được (mã cũ có chữ chen, mã PHH-…).
     */
    public static function parse_return_code($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        if (preg_match('/^([A-Z0-9]+?)\.(' . self::RETURN_MARKER . '|' . self::RETURN_MARKER_BT . ')(\d+)(' . self::RETURN_SPLIT_SUFFIX . '?)$/', $code, $m)) {
            return ['prefix' => $m[1], 'marker' => $m[2], 'seq' => (int) $m[3], 'is_split' => $m[4] !== ''];
        }

        if (preg_match('/^([A-Z0-9]+?)\.' . self::RETURN_SPLIT_MARKER . '(\d+)' . self::RETURN_SPLIT_SUFFIX . '$/', $code, $m)) {
            return ['prefix' => $m[1], 'marker' => self::RETURN_SPLIT_MARKER, 'seq' => (int) $m[2], 'is_split' => true];
        }

        return null;
    }

    /** Số phiếu hoàn bắt đầu kế thừa từ phần mềm cũ mà admin cấu hình. 0 = chưa. */
    public static function inherited_return_start($blog_id = null)
    {
        $current = get_current_blog_id();
        $blog_id = $blog_id === null ? $current : intval($blog_id);
        $option = self::return_inherit_option($blog_id);

        if (is_multisite() && $blog_id > 0 && $blog_id !== $current) {
            return max(0, (int) TGS_POS_Site::opt($blog_id, $option, 0));
        }

        return max(0, (int) get_option($option, 0));
    }

    /** Số khởi đầu bộ đếm phiếu hoàn (bill chính) khi chưa có dòng đếm. */
    public static function return_seed($blog_id = null)
    {
        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);

        return max(
            self::highest_existing_return_seq(self::site_prefix($blog_id), self::return_marker($blog_id)),
            self::inherited_return_start($blog_id)
        );
    }

    /**
     * Đẩy bộ đếm phiếu hoàn lên ÍT NHẤT $seq (không bao giờ kéo lùi) — dùng khi
     * HTsoft cấp về một mã hoàn cùng dãy, để số của mình không cấp trùng sau đó.
     */
    public static function mark_return_used($seq, $blog_id = null)
    {
        global $wpdb;

        $seq = intval($seq);
        if ($seq <= 0) {
            return;
        }
        $option = self::return_seq_option($blog_id);
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $option,
            (string) max($seq, self::return_seed($blog_id))
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s
              WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            (string) $seq,
            $option,
            $seq
        ));
        wp_cache_delete($option, 'options');
    }

    /** Số chạy của một mã phiếu HOÀN nếu thuộc đúng dãy đang dùng của shop; khác thì 0. */
    public static function own_return_seq($code, $blog_id = null)
    {
        $parsed = self::parse_return_code($code);
        if (!$parsed || !empty($parsed['is_split'])
            || $parsed['prefix'] !== strtoupper((string) self::site_prefix($blog_id))
            || $parsed['marker'] !== self::return_marker($blog_id)) {
            return 0;
        }

        return (int) $parsed['seq'];
    }

    /* ─────────────────────────────────────────────────────────────────────────
     * SỐ CUỐI CHẾ ĐỘ 'bt' CHO MÁY BÁN REACT (NT-BH-027, chốt 18/11/2026)
     * [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: website tự báo số cuối, nâng bộ đếm 'bt' khi ghi bản sao đơn React (đóng góp)
     *
     * Máy bán React cấp số ở module pos kế toán theo ĐÚNG luật mã chế độ 'bt'
     * ({shop}BT{5 số} / {shop}.B{5 số}, cùng cách đếm một số nguyên). Hai bên
     * nối dãy với nhau qua hai đường, luôn MỘT CHIỀU (chỉ nâng, không hạ):
     *   • bt_last_numbers(): trang vỏ React đưa số cuối bộ đếm 'bt' của shop vào
     *     cấu hình trang → React gửi kèm bootstrap / xin dải → kế toán nâng bộ
     *     đếm của mình lên ≥ số đó (số đầu trên React = số cuối website + 1).
     *   • raise_bt_from_code(): website ghi bản sao đơn / phiếu hoàn React → nâng
     *     bộ đếm 'bt' của website lên ≥ số của mã đó, để shop tắt React quay về
     *     POS cũ không cấp trùng mã.
     * Luôn là bộ đếm của chế độ 'bt' (option …_bt), bất kể shop đang để chế độ
     * nào — React chỉ dùng dạng 'bt'.
     * ──────────────────────────────────────────────────────────────────────── */
    const BT_SALE_SEQ_OPTION = 'tgs_pos_sale_seq_bt';
    const BT_SALE_INHERIT_OPTION = 'tgs_pos_sale_inherit_bt';
    const BT_RETURN_SEQ_OPTION = 'tgs_pos_return_seq_bt';
    const BT_RETURN_INHERIT_OPTION = 'tgs_pos_return_inherit_bt';

    /** Đọc thẳng bảng options (không qua cache) của blog ĐANG ĐỨNG; null nếu chưa có dòng. */
    private static function raw_option($option)
    {
        global $wpdb;
        $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option));

        return $v === null ? null : (int) $v;
    }

    /** Số phiếu bán cuối của bộ đếm 'bt' (blog đang đứng): bộ đếm; chưa có thì max(mã BT trong sổ, kế thừa, 9999). */
    private static function bt_sale_last()
    {
        $current = self::raw_option(self::BT_SALE_SEQ_OPTION);
        if ($current !== null) {
            return max(0, $current);
        }

        return max(
            self::BT_SALE_FIRST - 1,
            (int) get_option(self::BT_SALE_INHERIT_OPTION, 0),
            self::highest_existing_sale_seq(self::site_prefix(), self::SALE_MARKER_BT)
        );
    }

    /** Số phiếu hoàn cuối của bộ đếm 'bt' (blog đang đứng): bộ đếm; chưa có thì max(mã .B trong sổ, kế thừa). */
    private static function bt_return_last()
    {
        $current = self::raw_option(self::BT_RETURN_SEQ_OPTION);
        if ($current !== null) {
            return max(0, $current);
        }

        return max(
            0,
            (int) get_option(self::BT_RETURN_INHERIT_OPTION, 0),
            self::highest_existing_return_seq(self::site_prefix(), self::RETURN_MARKER_BT)
        );
    }

    /**
     * Số cuối bộ đếm 'bt' của shop (blog đang đứng) cho trang vỏ React:
     * ['shop' => mã shop, 'sale' => số bán cuối, 'return' => số hoàn cuối].
     * Shop mới: sale = 9999 (số đầu 10000), return = 0 (số đầu 00001).
     */
    public static function bt_last_numbers()
    {
        return [
            'shop'   => (string) self::site_prefix(),
            'sale'   => (int) self::bt_sale_last(),
            'return' => (int) self::bt_return_last(),
        ];
    }

    /** Nâng option bộ đếm lên ÍT NHẤT $seq (không bao giờ hạ). Chưa có dòng thì tạo với max($seq, $seed). */
    private static function raise_option($option, $seq, $seed)
    {
        global $wpdb;

        $seq = (int) $seq;
        if ($seq <= 0) {
            return;
        }
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $option,
            (string) max($seq, (int) $seed)
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            (string) $seq,
            $option,
            $seq
        ));
        wp_cache_delete($option, 'options');
    }

    /**
     * Mã phiếu của máy bán React (đơn {shop}BT…/BU…, phiếu hoàn {shop}.B…) vừa
     * ghi bản sao ở blog ĐANG ĐỨNG → nâng bộ đếm 'bt' tương ứng lên ≥ số của mã.
     * Bill Z, mã shop khác, mã HD / TH, mã DP (bán dự phòng) → bỏ qua.
     *
     * @return array{kind: string, seq: int}|null loại + số đã nâng; null nếu mã không thuộc dãy 'bt' của shop.
     */
    public static function raise_bt_from_code($code)
    {
        $code = strtoupper(trim((string) $code));
        $prefix = strtoupper((string) self::site_prefix());
        if ($code === '' || substr($code, -1) === self::SALE_SPLIT_SUFFIX) {
            return null;
        }

        $seq = self::series_seq_of($code, $prefix, self::SALE_MARKER_BT);
        if ($seq > 0) {
            self::raise_option(self::BT_SALE_SEQ_OPTION, $seq, self::raw_option(self::BT_SALE_SEQ_OPTION) === null ? self::bt_sale_last() : 0);
            return ['kind' => 'sale', 'seq' => $seq];
        }

        $parsed = self::parse_return_code($code);
        if ($parsed && empty($parsed['is_split']) && $parsed['prefix'] === $prefix
            && $parsed['marker'] === self::RETURN_MARKER_BT && $parsed['seq'] > 0) {
            self::raise_option(self::BT_RETURN_SEQ_OPTION, $parsed['seq'], self::raw_option(self::BT_RETURN_SEQ_OPTION) === null ? self::bt_return_last() : 0);
            return ['kind' => 'return', 'seq' => (int) $parsed['seq']];
        }

        return null;
    }

    /**
     * Một mã do NGUỒN NGOÀI ghi vào sổ (HTsoft cấp về khi đẩy phiếu) — nếu nó
     * thuộc đúng dãy đang dùng của shop thì đẩy bộ đếm lên theo, để lần cấp sau
     * không đụng. Mã khác dãy thì bỏ qua.
     */
    public static function sync_from_external_code($code, $blog_id = null)
    {
        $seq = self::own_series_seq($code, $blog_id);
        if ($seq > 0) {
            self::mark_used($seq, $blog_id);
            return;
        }

        $parsed = self::parse_return_code($code);
        if ($parsed && empty($parsed['is_split'])
            && $parsed['prefix'] === strtoupper((string) self::site_prefix($blog_id))
            && $parsed['marker'] === self::return_marker($blog_id)) {
            self::mark_return_used($parsed['seq'], $blog_id);
        }
    }

    /**
     * Số chạy phiếu hoàn của BILL CHÍNH (chứng từ thuế) lớn nhất đang có:
     * {shop}.A{số} mới + {shop}.B{số}… cũ. KHÔNG tính hoàn của bill Z.
     */
    public static function highest_existing_return_seq($prefix, $marker = null)
    {
        global $wpdb;

        $prefix = strtoupper((string) $prefix);
        $marker = $marker === null ? self::return_marker() : (string) $marker;
        $head = $prefix . self::RETURN_SEPARATOR . $marker;
        $highest = 0;

        $codes = $wpdb->get_col($wpdb->prepare(
            'SELECT local_ledger_code FROM ' . self::ledger_table() . ' WHERE local_ledger_code LIKE %s AND local_ledger_type = %d',
            $wpdb->esc_like($head) . '%',
            self::type_return()
        ));

        // Chỉ {shop}.{mốc}{toàn số} — dạng cũ có chữ chen ({shop}.B0M12) không tính.
        $quoted = preg_quote($head, '/');
        foreach ((array) $codes as $code) {
            if (preg_match('/^' . $quoted . '(\d+)$/', strtoupper(trim((string) $code)), $m)) {
                $highest = max($highest, (int) $m[1]);
            }
        }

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
        $highest = 0;

        $codes = $wpdb->get_col($wpdb->prepare(
            'SELECT local_ledger_code FROM ' . self::ledger_table() . ' WHERE local_ledger_code LIKE %s',
            $wpdb->esc_like($prefix . '.') . '%'
        ));

        // Dạng đang dùng {shop}.A{số}Z / {shop}.B{số}Z và dạng cũ {shop}.Z{số}Z
        $quoted = preg_quote($prefix, '/');
        foreach ((array) $codes as $code) {
            if (preg_match('/^' . $quoted . '\.[ABZ](\d+)' . self::RETURN_SPLIT_SUFFIX . '$/', strtoupper(trim((string) $code)), $m)) {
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
        $is_split = false; // hoàn của bill Z nay chung trình tự với phiếu hoàn thường

        $option = $is_split ? self::RETURN_Z_SEQ_OPTION : self::return_seq_option($blog_id);
        $current_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $option
        ));

        if ($current_raw !== null) {
            $current = (int) $current_raw;
        } elseif ($is_split) {
            $current = self::highest_existing_return_z_seq($prefix);
        } else {
            $current = self::return_seed($blog_id);
        }

        return self::build_return_code($prefix, $current + 1, $is_split, self::return_marker($blog_id));
    }

    /** Số chạy phiếu hoàn BILL CHÍNH kế tiếp — nguyên tử. */
    private static function next_return_sequence($prefix, $blog_id)
    {
        return self::advance_seq_option(self::return_seq_option($blog_id), static function () use ($blog_id) {
            return self::return_seed($blog_id);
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
            /*
             * LAST_INSERT_ID(expr): MySQL ghi nhớ giá trị vừa cộng CHO RIÊNG kết
             * nối này. Bản trước cộng xong rồi SELECT lại option_value — ngoài
             * transaction thì máy khác kịp cộng chen vào giữa hai câu, hai máy
             * cùng đọc ra MỘT số (đo 09/10/2026: 6 tiến trình × 15 mã → 32 mã
             * trùng). Nay số trả về luôn là số do chính câu UPDATE của mình tạo.
             */
            $bumped = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options}
                    SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1)
                  WHERE option_name = %s",
                $option
            ));

            if ($bumped) {
                wp_cache_delete($option, 'options');

                $next = (int) $wpdb->get_var('SELECT LAST_INSERT_ID()');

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

        /*
         * LUÔN theo $wpdb->prefix của blog ĐANG ĐỨNG. Trước đây dùng hằng
         * TGS_TABLE_LOCAL_LEDGER — hằng đó chốt theo site lúc nạp trang, nên ở
         * trang "Cấu hình mã phiếu kế thừa" (đứng ở site quản trị rồi
         * switch_to_blog sang từng shop) mọi shop đều bị đọc sổ của SITE QUẢN
         * TRỊ: cột "Cao nhất" ra 0 và không chặn được việc đặt số thấp hơn số
         * đã có (vụ Bảo Hà 09/10/2026: sổ đã tới 20577 mà vẫn đặt được 20505).
         */
        return $wpdb->prefix . 'local_ledger';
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

        // Dạng ĐANG DÙNG: {mã shop}{cặp chữ dải}{số}[Z] — AA, AB… / BT, BU…
        if (preg_match('/^[A-Z0-9]+[A-Z]{2}\d+' . self::SALE_SPLIT_SUFFIX . '?$/', $sale_code)) {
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

        // Hoàn của bill Z dạng đang dùng: {mã shop}.A{số}Z (dạng .B{số}Z khớp mẫu cũ bên dưới)
        if (preg_match('/^[A-Z0-9]+\.' . self::RETURN_MARKER . '\d+' . self::RETURN_SPLIT_SUFFIX . '$/', $return_code)) {
            return true;
        }

        // Hoàn của bill Z dạng CŨ: {mã shop}.Z{số}Z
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
