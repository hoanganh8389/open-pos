<?php

/**
 * TGS_POS_Money — NƠI DUY NHẤT tính tiền dòng hàng TRONG PLUGIN POS.
 *
 * ── VÌ SAO CHÉP LẠI THAY VÌ GỌI SANG tgs_shop_management ────────────────────
 *
 * tgs_pos phải chạy ĐỘC LẬP, không phụ thuộc plugin nào khác — POS là thứ bán
 * hàng ngoài quầy, tắt một plugin quản trị không được phép làm sập máy bán hàng.
 * Nên lớp này là bản sao có chủ đích của TGS_Money bên tgs_shop_management.
 *
 * ⚠️ HAI BẢN PHẢI GIỐNG NHAU. Sửa công thức ở một bên thì sửa cả bên kia, và
 * cập nhật tài liệu. Lệch nhau là POS và báo cáo ra hai con số khác nhau cho
 * cùng một đơn — loại lỗi rất khó lần.
 *
 * Tài liệu gốc mô tả mô hình:
 *   tgs_shop_management/docs/mo-hinh-tien-va-bang-local-ledger-item.md
 *
 * ── QUY TẮC ─────────────────────────────────────────────────────────────────
 *
 *   ✅ Mọi chỗ trong POS cần tính tiền dòng hàng đều gọi vào đây
 *   ❌ Không tự nhân chia rải rác trong từng file
 *   ❌ Không ghi hằng số thuế (1.08, 0.08, * 8) ở bất cứ đâu
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Money
{
    /**
     * Làm tròn về ĐỒNG — đơn vị tiền nhỏ nhất thật sự tồn tại.
     *
     * ⚠️ QUY TẮC: LÀM TRÒN TỪNG DÒNG RỒI MỚI CỘNG, không bao giờ cộng thô cả
     * phiếu rồi mới làm tròn một lần.
     *
     * Đơn giá theo ĐVCB gần như luôn lẻ (23.000đ/lốc 3 lon → 7.666,6667đ/lon;
     * giá trước thuế 23.000 ÷ 1,08 = 21.296,2963). Cộng thô rồi làm tròn cuối
     * thì phần lẻ của từng dòng dồn lại: đã gặp hoá đơn 46.000 + 36.000 +
     * 36.000 + 64.000 = 182.000 mà tổng phải thu ra 182.001, khách trả đúng
     * 182.000 nên phiếu treo "chưa thanh toán 1đ" — sai cả đối chiếu quỹ lẫn
     * số liệu gửi cơ quan thuế.
     *
     * Xem mo-hinh-tien-va-bang-local-ledger-item.md, mục 2.
     */
    public static function lam_tron_dong($amount)
    {
        return round((float) $amount, 0);
    }

    /**
     * Tính đầy đủ các con số tiền của MỘT dòng hàng.
     *
     * @param float $qty      Số lượng, theo ĐƠN VỊ NHỎ NHẤT (ĐVCB)
     * @param float $price    Đơn giá gốc: TRƯỚC chiết khấu, TRƯỚC thuế, cho 1 ĐVCB
     * @param float $discount Chiết khấu bằng tiền của CẢ DÒNG, tính trên tiền TRƯỚC thuế
     * @param float $tax_pct  Thuế suất (%) của riêng dòng này
     *
     * @return array tien_hang_truoc_ck · tien_hang_sau_ck · don_gia_gui_thue ·
     *               thue · thanh_tien · don_gia_sau_thue · ck_phan_tram
     */
    public static function line($qty, $price, $discount = 0, $tax_pct = 0)
    {
        $qty      = (float) $qty;
        $price    = (float) $price;
        $discount = (float) $discount;
        $tax_pct  = (float) $tax_pct;

        $truoc_ck = $qty * $price;
        $sau_ck   = $truoc_ck - $discount;

        /*
         * Thuế tính trên tiền hàng SAU chiết khấu, không phải trên giá gốc.
         * Giảm giá thì tiền thuế giảm theo — đúng luật.
         */
        $thue = $sau_ck * $tax_pct / 100;

        return [
            'tien_hang_truoc_ck' => $truoc_ck,
            'tien_hang_sau_ck'   => $sau_ck,
            /* Chia cho 0 khi dòng không có số lượng — trả 0 thay vì lỗi */
            'don_gia_gui_thue'   => $qty != 0 ? $sau_ck / $qty : 0.0,
            'thue'               => $thue,
            'thanh_tien'         => $sau_ck + $thue,
            'don_gia_sau_thue'   => $price * (1 + $tax_pct / 100),
            'ck_phan_tram'       => $truoc_ck != 0 ? $discount / $truoc_ck * 100 : 0.0,
        ];
    }

    /**
     * Tính từ dòng đã lưu trong CSDL — dùng cho hiển thị lại đơn và in bill.
     *
     * ⚠️ CỐ Ý bỏ qua `local_ledger_item_price_after_discount`: cột đó là ĐƠN GIÁ
     * chứ không phải thành tiền. Đọc nhầm nó làm thành tiền là sai ở mọi dòng
     * có số lượng khác 1 — lỗi đã từng xảy ra ở báo cáo bán hàng.
     *
     * @param array|object $item Bản ghi local_ledger_item
     */
    public static function from_item($item)
    {
        $r = (array) $item;

        return self::line(
            $r['quantity'] ?? 0,
            $r['price'] ?? 0,
            $r['local_ledger_item_discount_amount'] ?? 0,
            /* NULL và 0 hiện cùng hiểu là không chịu thuế */
            $r['local_ledger_item_tax_percent'] ?? 0
        );
    }

    /**
     * Đổi chiết khấu NGƯỜI DÙNG NHẬP thành TIỀN CẢ DÒNG để lưu vào CSDL.
     *
     * Cột `discount_amount` luôn là tiền CẢ DÒNG, trước thuế. Người dùng lại
     * nhập nhiều kiểu, và mỗi nơi từng tự quy đổi một khác — POS hiểu `vnd` là
     * tiền MỘT ĐƠN VỊ, luồng mua hàng hiểu `vnd` là tiền CẢ DÒNG. Cùng một chữ,
     * hai nghĩa, lệch nhau đúng bằng số lượng.
     *
     *   percent    Phần trăm trên tiền hàng trước thuế
     *   vnd        Tiền chiết khấu cho MỘT đơn vị  → nhân số lượng
     *   vnd_line   Tiền chiết khấu cho CẢ DÒNG     → dùng thẳng
     *
     * @return float Tiền chiết khấu CẢ DÒNG, trước thuế
     */
    public static function discount_to_amount($qty, $price, $value, $type = 'percent')
    {
        $qty   = (float) $qty;
        $price = (float) $price;
        $value = (float) $value;

        if ($value <= 0) {
            return 0.0;
        }

        if ($type === 'vnd_line') {
            $amount = $value;
        } elseif ($type === 'percent') {
            $amount = $qty * $price * $value / 100;
        } else {
            /* Mặc định là vnd theo đơn vị — kiểu lạ cũng rơi vào đây */
            $amount = $value * $qty;
        }

        /* Không cho chiết khấu vượt tiền hàng: quá tay là thành tiền âm */
        return min(max(0.0, $amount), max(0.0, $qty * $price));
    }

    /**
     * Chiết khấu theo % của một dòng đã lưu — dùng cho màn hiển thị lại đơn.
     *
     * CSDL chỉ lưu SỐ TIỀN chiết khấu; muốn hiện lại phần trăm thì suy ra đây,
     * đừng tự chia lại ở từng màn.
     */
    public static function discount_percent_of($item, $fallback = null)
    {
        $r = (array) $item;

        if ((float) ($r['local_ledger_item_discount_amount'] ?? 0) != 0.0) {
            return round(self::from_item($item)['ck_phan_tram'], 2);
        }

        /*
         * ⚠️ Cột cũ `local_ledger_item_discount` KHÔNG đáng tin: dữ liệu thật
         * cho thấy nó từng chứa cả phần trăm (100), tiền cả dòng (6.065) lẫn
         * tiền một đơn vị (9.676). Chỉ nhận khi nằm trong khoảng % hợp lệ.
         */
        $fallback = (float) $fallback;

        return ($fallback >= 0 && $fallback <= 100) ? $fallback : 0.0;
    }

    /**
     * Quy đổi từ CÁCH NHÌN CỦA POS về giá trị cần LƯU vào CSDL.
     *
     * POS bán theo giá đã gồm thuế: khách thấy 450.000, giảm 20.000, trả
     * 430.000. Nhưng cơ sở dữ liệu luôn lưu số TRƯỚC thuế.
     *
     * Đây là chỗ dễ sai nhất: quên quy đổi chiết khấu về trước thuế thì màn
     * hình vẫn đúng, chỉ có SỐ GỬI CƠ QUAN THUẾ sai — không ai phát hiện.
     *
     * @return array price · discount · tax  (để gán thẳng vào cột) + line
     */
    public static function from_pos($qty, $price_after_tax, $discount_after_tax, $tax_pct)
    {
        $tax_pct = (float) $tax_pct;
        $he_so   = 1 + $tax_pct / 100;

        $price    = (float) $price_after_tax / $he_so;
        $discount = (float) $discount_after_tax / $he_so;

        $line = self::line($qty, $price, $discount, $tax_pct);

        return [
            'price'    => $price,
            'discount' => $discount,
            'tax'      => $line['thue'],
            'line'     => $line,
        ];
    }

    /**
     * Số tiền phải hoàn khi khách trả lại một phần.
     *
     * Chia theo TỈ LỆ SỐ LƯỢNG nên chiết khấu tự khắc được hoàn đúng phần
     * tương ứng. Đơn 450.000 giảm còn 430.000, hoàn hết thì hoàn 430.000 —
     * KHÔNG phải 450.000.
     */
    public static function refund($item, $qty_hoan)
    {
        $r        = (array) $item;
        $qty_ban  = (float) ($r['quantity'] ?? 0);
        $qty_hoan = (float) $qty_hoan;

        if ($qty_ban <= 0 || $qty_hoan <= 0) {
            return 0.0;
        }

        /* Hoàn nhiều hơn đã bán là dữ liệu sai — chặn tại đây thay vì trả ra
           số tiền lớn hơn số khách đã trả */
        if ($qty_hoan > $qty_ban) {
            $qty_hoan = $qty_ban;
        }

        $line = self::from_item($item);

        return $line['thanh_tien'] * ($qty_hoan / $qty_ban);
    }

    /**
     * Cộng tổng nhiều dòng của một phiếu.
     *
     * ⚠️ Tiền thuế của phiếu là TỔNG THUẾ TỪNG DÒNG, không phải tổng tiền hàng
     * nhân một thuế suất chung — mỗi mã hàng có thể một thuế suất khác nhau.
     *
     * `thanh_tien_dong` = SỐ PHẢI THU của phiếu: từng dòng làm tròn về đồng rồi
     * mới cộng, nên luôn bằng đúng tổng cột Thành tiền in trên bill. Dùng con
     * số này cho phiếu thu / công nợ / đối chiếu quỹ. `thanh_tien` giữ nguyên
     * phần thập phân cho các phép tính trung gian.
     */
    public static function total($items)
    {
        $t = [
            'tien_hang_truoc_ck' => 0.0,
            'tien_hang_sau_ck'   => 0.0,
            'thue'               => 0.0,
            'thanh_tien'         => 0.0,
            'thanh_tien_dong'    => 0.0,
        ];

        foreach ((array) $items as $item) {
            $line = self::from_item($item);
            $t['tien_hang_truoc_ck'] += $line['tien_hang_truoc_ck'];
            $t['tien_hang_sau_ck']   += $line['tien_hang_sau_ck'];
            $t['thue']               += $line['thue'];
            $t['thanh_tien']         += $line['thanh_tien'];
            $t['thanh_tien_dong']    += self::lam_tron_dong($line['thanh_tien']);
        }

        return $t;
    }
}
