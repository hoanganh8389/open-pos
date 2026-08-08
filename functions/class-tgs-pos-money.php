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
     */
    public static function total($items)
    {
        $t = [
            'tien_hang_truoc_ck' => 0.0,
            'tien_hang_sau_ck'   => 0.0,
            'thue'               => 0.0,
            'thanh_tien'         => 0.0,
        ];

        foreach ((array) $items as $item) {
            $line = self::from_item($item);
            foreach ($t as $k => $v) {
                $t[$k] += $line[$k];
            }
        }

        return $t;
    }
}
