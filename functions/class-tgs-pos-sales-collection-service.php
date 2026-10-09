<?php

defined('ABSPATH') || exit;

/**
 * Read-only report of receipts collected for POS sales in the current shop.
 */
final class TGS_POS_Sales_Collection_Service
{
    public static function report($from, $to)
    {
        global $wpdb;

        $prefix = $wpdb->get_blog_prefix(get_current_blog_id());
        $ledger = $prefix . 'local_ledger';
        $meta = $prefix . 'local_ledger_meta';
        $person = $prefix . 'local_ledger_person';
        $users = $wpdb->users;

        if (self::exists($ledger) !== $ledger) {
            return [];
        }

        [$from, $to] = self::dates($from, $to);
        $has_meta = self::exists($meta) === $meta;
        $has_person = self::exists($person) === $person;
        $meta_join = $has_meta
            ? "LEFT JOIN {$meta} rm ON rm.local_ledger_meta_id = r.local_ledger_meta_id"
            : '';
        $person_join = $has_person
            ? "LEFT JOIN {$person} cp ON cp.local_ledger_person_id = s.local_ledger_person_id"
            : '';
        $meta_field = $has_meta ? "COALESCE(rm.local_ledger_meta_value, '')" : "''";
        $person_fields = $has_person
            ? "COALESCE(cp.local_ledger_person_code, '') AS customer_code,
               COALESCE(cp.local_ledger_person_name, '') AS customer_name"
            : "'' AS customer_code, '' AS customer_name";

        $sql = "SELECT r.local_ledger_id AS receipt_id,
                       COALESCE(r.local_ledger_code, '') AS receipt_code,
                       r.created_at AS receipt_date,
                       COALESCE(r.local_ledger_total_amount, 0) AS paid_amount,
                       COALESCE(r.local_ledger_note, '') AS receipt_note,
                       COALESCE(r.local_ledger_parent_id, 0) AS sale_id,
                       COALESCE(s.local_ledger_code, '') AS sale_code,
                       s.created_at AS sale_date,
                       COALESCE(s.local_ledger_total_amount, 0) AS sale_total,
                       {$person_fields},
                       COALESCE(u.user_login, '') AS receipt_user_login,
                       COALESCE(u.display_name, '') AS receipt_user_name,
                       COALESCE(s.local_ledger_advance_meta, '') AS sale_advance_meta,
                       {$meta_field} AS receipt_meta,
                       COALESCE(r.local_ledger_title, '') AS receipt_title
                  FROM {$ledger} r
                  INNER JOIN {$ledger} s ON s.local_ledger_id = r.local_ledger_parent_id
                  {$meta_join}
                  {$person_join}
                  LEFT JOIN {$users} u ON u.ID = r.user_id
                 WHERE r.local_ledger_type = 7
                   AND s.local_ledger_type = 10
                   AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
                   AND (s.is_deleted = 0 OR s.is_deleted IS NULL)
                   AND r.created_at BETWEEN %s AND %s
                 ORDER BY r.created_at DESC, r.local_ledger_id DESC";

        $rows = $wpdb->get_results($wpdb->prepare(
            $sql,
            $from . ' 00:00:00',
            $to . ' 23:59:59'
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $receipt_meta = self::decode($row['receipt_meta'] ?? '');
            $method_source = (string) ($receipt_meta['receipt_method_source'] ?? $receipt_meta['receipt_method'] ?? '');
            $payment_label = (string) ($receipt_meta['payment_method_label'] ?? '');
            $bank = self::first($receipt_meta, ['bank_code', 'bank_id', 'bank_name', 'payment_bank_code']);
            if ($bank === '' && strpos($method_source, 'ttck_up_') === 0) {
                $bank = substr($method_source, 8);
            }

            $branch = self::branch_code((string) $row['sale_code']);
            // Mã HTsoft của phiếu bán (mapping, không override mã POS) — lấy từ meta.htsoft.
            $sale_meta = self::decode($row['sale_advance_meta'] ?? '');
            $ma_htsoft = (isset($sale_meta['htsoft']) && is_array($sale_meta['htsoft']))
                ? (string) ($sale_meta['htsoft']['bhdcode'] ?? ($sale_meta['htsoft']['bhtcode'] ?? ''))
                : '';
            $reason = self::first($receipt_meta, ['reason_code', 'receipt_reason', 'collect_reason']);
            if ($reason === '') {
                $reason = self::is_cash($method_source, $payment_label) ? 'TBHTM' : 'TTBHK';
            }

            $out[] = [
                'receipt_code' => (string) $row['receipt_code'],
                'receipt_date' => (string) $row['receipt_date'],
                'sale_code' => (string) $row['sale_code'],
                'ma_htsoft' => $ma_htsoft,
                'sale_date' => (string) $row['sale_date'],
                // Báo cáo HTsoft hiển thị theo từng phiếu thu. Nếu một đơn có
                // nhiều phiếu thu, không lặp lại toàn bộ tổng đơn trên mỗi dòng.
                'sale_total' => (float) $row['paid_amount'],
                'paid_amount' => (float) $row['paid_amount'],
                'customer_code' => (string) $row['customer_code'],
                'customer_name' => (string) $row['customer_name'],
                'branch_code' => $branch,
                'bank' => $bank,
                'payment_method' => $payment_label !== '' ? $payment_label : self::method_label($method_source),
                'sale_branch_code' => $branch,
                'reason_code' => $reason,
                'receipt_note' => 'Thanh toán ngay',
                'receipt_type' => 'Phiếu thu tiền khách hàng',
                'created_by' => (string) $row['receipt_user_login'] !== ''
                    ? (string) $row['receipt_user_login']
                    : (string) $row['receipt_user_name'],
                'receipt_id' => (int) $row['receipt_id'],
                'sale_id' => (int) $row['sale_id'],
            ];
        }

        return $out;
    }

    private static function dates($from, $to)
    {
        $today = current_time('Y-m-d');
        $valid = static function ($value) use ($today) {
            $value = sanitize_text_field((string) $value);
            $date = DateTime::createFromFormat('Y-m-d', $value);
            return $date && $date->format('Y-m-d') === $value ? $value : $today;
        };
        $from = $valid($from);
        $to = $valid($to);
        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    private static function exists($table)
    {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    }

    private static function decode($value)
    {
        if (is_array($value)) return $value;
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function first(array $data, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && trim((string) $data[$key]) !== '') {
                return sanitize_text_field((string) $data[$key]);
            }
        }
        return '';
    }

    private static function branch_code($sale_code)
    {
        return preg_match('/^([A-Za-z0-9]{5})/', $sale_code, $match) ? $match[1] : '';
    }

    private static function is_cash($method, $label)
    {
        $method = strtolower(trim($method . ' ' . $label));
        return strpos($method, 'cash') !== false || strpos($method, 'tiền mặt') !== false;
    }

    private static function method_label($method)
    {
        $method = strtolower(trim($method));
        if ($method === '' || $method === 'cash') return 'Tiền mặt';
        if ($method === 'card') return 'Thẻ';
        if (strpos($method, 'voucher') === 0) return 'Voucher';
        if ($method === 'bank_transfer' || $method === 'transfer' || strpos($method, 'ttck_up_') === 0) {
            return 'QR VTB CT';
        }
        return $method;
    }
}
