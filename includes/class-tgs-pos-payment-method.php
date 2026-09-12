<?php

/**
 * DANH MỤC HÌNH THỨC THANH TOÁN — MỘT CHỖ DUY NHẤT.
 * =============================================================================
 *
 * Trước đây mỗi nơi tự liệt kê một danh sách:
 *
 *   • Quỹ tiền mặt   : $non_cash_methods = ['bank_transfer','transfer','card','qr']
 *   • Thống kê bán   : if ($method === 'cash') … elseif (in_array($method, ['transfer','card']))
 *   • Lưu phiếu thu  : $mapping = ['cash'=>'cash','transfer'=>'bank_transfer',…]
 *   • Nhãn hiển thị  : $labels = ['cash'=>'Tiền mặt',…]  (ba bản, ba file)
 *
 * Thêm một hình thức mới là phải nhớ đủ bốn chỗ. Quên một chỗ thì KHÔNG có lỗi
 * nào báo — chỉ là tiền chạy nhầm ô: voucher rơi vào danh sách "không phải
 * chuyển khoản" nên bị tính thành TIỀN MẶT, cuối ca đếm két thiếu đúng bằng số
 * voucher đã nhận mà không ai hiểu vì sao.
 *
 * Nay khai một lần ở đây, các nơi kia hỏi lại.
 *
 * ── THÊM MỘT HÌNH THỨC MỚI ─────────────────────────────────────────────────
 *
 *   1. Thêm một dòng vào catalog() — nhớ chọn đúng NHÓM (xem dưới).
 *   2. Xong. Quỹ, thống kê, phiếu thu, nhãn bill đều tự theo.
 *
 * Muốn thêm từ plugin khác thì móc vào bộ lọc 'tgs_pos_payment_methods'.
 *
 * ── BA NHÓM, VÀ VÌ SAO PHẢI CHIA NHÓM ──────────────────────────────────────
 *
 *   cash     — tiền thật vào két. Quỹ tiền mặt đếm đúng nhóm này.
 *   transfer — tiền vào tài khoản (chuyển khoản, thẻ, quét mã).
 *   voucher  — giấy có giá, KHÔNG phải tiền. Vào doanh thu nhưng không vào két.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Payment_Method
{
    const GROUP_CASH = 'cash';
    const GROUP_TRANSFER = 'transfer';
    const GROUP_VOUCHER = 'voucher';

    /** Tiền tố của các cổng quét mã do plugin thanh-toan-chuyen-khoan sinh ra */
    const GATEWAY_PREFIX = 'ttck_up_';

    /**
     * key       — khoá lưu trong phiếu (receipt_method / payment_method)
     * label     — tên hiện trên bill, màn đơn hàng, báo cáo
     * group     — quyết định tiền chạy vào ô nào ở quỹ và thống kê
     * receipt   — khoá THẬT SỰ ghi xuống DB (gộp mấy khoá cùng bản chất)
     * denom     — chỉ voucher: số tiền điền vào phải là bội số của nó
     */
    public static function catalog()
    {
        $catalog = [
            'cash' => [
                'label' => 'Tiền mặt',
                'group' => self::GROUP_CASH,
                'receipt' => 'cash',
            ],
            'transfer' => [
                'label' => 'Chuyển khoản',
                'group' => self::GROUP_TRANSFER,
                'receipt' => 'bank_transfer',
            ],
            'bank_transfer' => [
                'label' => 'Chuyển khoản',
                'group' => self::GROUP_TRANSFER,
                'receipt' => 'bank_transfer',
            ],
            'card' => [
                'label' => 'Thẻ',
                'group' => self::GROUP_TRANSFER,
                'receipt' => 'card',
            ],
            'qr' => [
                'label' => 'QR CODE',
                'group' => self::GROUP_TRANSFER,
                'receipt' => 'bank_transfer',
            ],

            /*
             * ĐỐI TRỪ CÔNG NỢ — KHÔNG phải tiền (giống voucher: vào doanh thu/settlement
             * NHƯNG KHÔNG vào két). Dùng cho phần "đối trừ" của đơn đổi trả: khách lấy
             * tiền phiếu hoàn trừ vào đơn mới. Đưa vào nhóm non-cash để quỹ tiền mặt
             * KHÔNG đếm (khớp HTsoft: đối trừ là công nợ, không phải thu/chi tiền).
             */
            'doi_tru' => [
                'label' => 'Đối trừ công nợ',
                'group' => self::GROUP_VOUCHER,
                'receipt' => 'doi_tru',
            ],

            /*
             * VOUCHER GIẤY — TGS Dokma.
             *
             * Mệnh giá cố định nên số tiền ghi nhận phải là bội số: khách đưa
             * hai tờ 20K thì ghi 40.000. Màn đa hình thức thanh toán chặn ngay
             * lúc nhập, ở đây khai mệnh giá để chỗ đó hỏi lại.
             */
            'voucher_20k' => [
                'label' => 'Voucher 20K - TGS Dokma',
                'group' => self::GROUP_VOUCHER,
                'receipt' => 'voucher',
                'denom' => 20000,
            ],
            'voucher_37k' => [
                'label' => 'Voucher 37K - TGS Dokma',
                'group' => self::GROUP_VOUCHER,
                'receipt' => 'voucher',
                'denom' => 37000,
            ],
            // Khoá đã gộp khi ghi xuống DB — đọc lại vẫn phải ra đúng nhóm
            'voucher' => [
                'label' => 'Voucher',
                'group' => self::GROUP_VOUCHER,
                'receipt' => 'voucher',
            ],
        ];

        return apply_filters('tgs_pos_payment_methods', $catalog);
    }

    /** Chuẩn hoá khoá: cổng quét mã nào cũng quy về 'transfer' */
    public static function normalize($method)
    {
        $method = strtolower(trim((string) $method));

        if ($method === '') {
            return 'cash';
        }

        if (strpos($method, self::GATEWAY_PREFIX) === 0) {
            return 'transfer';
        }

        return $method;
    }

    /**
     * Nhóm của một hình thức.
     *
     * Khoá lạ trả về 'cash' — giữ đúng cách hệ thống vẫn chạy từ trước, để dữ
     * liệu cũ không đổi số sau khi thêm lớp này vào.
     */
    public static function group($method)
    {
        $key = self::normalize($method);
        $catalog = self::catalog();

        return $catalog[$key]['group'] ?? self::GROUP_CASH;
    }

    public static function is_cash($method)
    {
        return self::group($method) === self::GROUP_CASH;
    }

    public static function is_voucher($method)
    {
        return self::group($method) === self::GROUP_VOUCHER;
    }

    /** Nhãn hiển thị; khoá lạ thì viết hoa lên cho dễ nhận ra */
    public static function label($method, $fallback = '')
    {
        $key = self::normalize($method);
        $catalog = self::catalog();

        if (isset($catalog[$key]['label'])) {
            return $catalog[$key]['label'];
        }

        return $fallback !== '' ? $fallback : strtoupper((string) $method);
    }

    /** Khoá ghi xuống phiếu thu trong DB */
    public static function receipt_code($method)
    {
        $key = self::normalize($method);
        $catalog = self::catalog();

        return $catalog[$key]['receipt'] ?? 'cash';
    }

    /** Mệnh giá voucher, 0 nếu không phải voucher mệnh giá cố định */
    public static function voucher_denom($method)
    {
        $key = self::normalize($method);
        $catalog = self::catalog();

        return intval($catalog[$key]['denom'] ?? 0);
    }

    /**
     * Mọi khoá KHÔNG thuộc nhóm tiền mặt.
     *
     * Quỹ tiền mặt đếm bằng cách loại trừ (mọi phiếu thu trừ các khoá này), nên
     * thiếu một khoá ở đây là khoản đó bị tính thành tiền mặt.
     */
    public static function non_cash_keys()
    {
        $keys = [];
        foreach (self::catalog() as $key => $info) {
            if (($info['group'] ?? self::GROUP_CASH) !== self::GROUP_CASH) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** Khoá của một nhóm — dùng khi cần liệt kê để hiển thị hoặc lọc */
    public static function keys_in_group($group)
    {
        $keys = [];
        foreach (self::catalog() as $key => $info) {
            if (($info['group'] ?? self::GROUP_CASH) === $group) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
