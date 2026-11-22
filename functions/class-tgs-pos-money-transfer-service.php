<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Money_Transfer_Service
{
    const DIR_IN = 1;
    const DIR_OUT = 2;

    const FUND_CASH = 1;
    const FUND_BANK = 2;

    const PARTNER_OTHER = 0;
    const PARTNER_SUPPLIER = 1;
    const PARTNER_CUSTOMER = 2;
    const PARTNER_INTERNAL = 3;

    const ST_DRAFT = 0;
    const ST_PENDING = 1;
    const ST_APPROVED = 2;
    const ST_REJECTED = 3;
    const ST_CANCELED = 4;

    const TRANSFER_NONE = 0;
    const TRANSFER_SENT = 1;
    const TRANSFER_ARRIVED = 2;

    const LOCK_OPTION = 'tgs_pos_mv_lock_date';
    const REASON_SEED_OPTION = 'tgs_pos_mv_reason_seeded_v1';

    public static function t_bank()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_bank';
    }

    public static function t_reason()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_expense_reason';
    }

    public static function t_voucher()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_money_voucher';
    }

    public static function t_alloc()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_money_allocation';
    }

    public static function t_log()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_money_voucher_log';
    }

    public static function ensure_dependencies()
    {
        return self::ensure_tables();
    }

    public static function get_bootstrap($voucher_id = 0)
    {
        $ready = self::ensure_tables();
        if (is_wp_error($ready)) {
            return $ready;
        }

        $voucher_id = (int) $voucher_id;
        $edit = null;

        if ($voucher_id > 0) {
            $edit = self::find($voucher_id);
            if (!$edit) {
                return new WP_Error('voucher_not_found', 'Không tìm thấy phiếu chuyển tiền cần sửa.');
            }
            if (!self::in_scope($edit)) {
                return new WP_Error('voucher_not_in_scope', 'Phiếu này không thuộc phạm vi chi nhánh đang đăng nhập.');
            }
            if ((int) ($edit['transfer_state'] ?? 0) === self::TRANSFER_NONE) {
                return new WP_Error('voucher_not_transfer', 'Phiếu này không phải phiếu chuyển quỹ.');
            }

            if (!empty($edit['counter_user_id'])) {
                $user = get_userdata((int) $edit['counter_user_id']);
                $edit['counter_user_name'] = $user ? ($user->display_name ?: $user->user_login) : '';
            }

            $edit['status_label'] = self::status_label((int) ($edit['status'] ?? 0));
            $edit['status_class'] = self::status_class((int) ($edit['status'] ?? 0));
            $edit['is_editable'] = self::pos_is_editable((int) ($edit['status'] ?? 0));
        }

        return [
            'current_blog_id' => (int) get_current_blog_id(),
            'current_blog_name' => get_bloginfo('name'),
            'current_blog_address' => (string) get_option('tgs_shop_address', ''),
            'today' => current_time('Y-m-d'),
            'banks' => self::banks(),
            'reasons_out' => self::reasons(self::DIR_OUT),
            'reasons_in' => self::reasons(self::DIR_IN),
            'sites' => self::get_sites(),
            'edit' => $edit,
            'can_edit' => current_user_can('read'),
            'can_approve' => current_user_can('manage_options'),
            'create_url' => home_url('pos-money-transfer-create'),
            'list_url' => home_url('pos-money-transfer'),
            'is_view_only' => $edit ? !self::pos_is_editable((int) ($edit['status'] ?? 0)) : false,
        ];
    }

    public static function list_transfers($limit = 50, $offset = 0, &$total = null, $filters = [])
    {
        global $wpdb;

        $ready = self::ensure_tables();
        if (is_wp_error($ready)) {
            return $ready;
        }

        $limit = max(1, min(500, (int) $limit));
        $offset = max(0, (int) $offset);
        $where = [
            'is_deleted = 0',
            'transfer_state <> ' . self::TRANSFER_NONE,
        ];
        $args = [];

        $scope = self::scope_blog_ids();
        if (!empty($scope)) {
            $placeholders = implode(',', array_fill(0, count($scope), '%d'));
            $where[] = '(issuer_blog_id IN (' . $placeholders . ') OR source_blog_id IN (' . $placeholders . ') OR counter_blog_id IN (' . $placeholders . '))';
            $args = array_merge($args, $scope, $scope, $scope);
        }

        $where_sql = implode(' AND ', $where);
        $sql = 'SELECT * FROM ' . self::t_voucher() . ' WHERE ' . $where_sql . ' ORDER BY voucher_id DESC';
        $rows = $wpdb->get_results(empty($args) ? $sql : $wpdb->prepare($sql, $args), ARRAY_A) ?: [];

        $banks = [];
        foreach (self::banks() as $bank) {
            $banks[(int) $bank['bank_id']] = $bank;
        }

        $rows = array_map(static function ($row) use ($banks) {
            $status = (int) ($row['status'] ?? 0);
            $from_bank = !empty($row['bank_id']) && isset($banks[(int) $row['bank_id']]) ? $banks[(int) $row['bank_id']] : null;
            $to_bank = !empty($row['counter_bank_id']) && isset($banks[(int) $row['counter_bank_id']]) ? $banks[(int) $row['counter_bank_id']] : null;

            $row['status_label'] = self::status_label($status);
            $row['status_class'] = self::status_class($status);
            $row['is_editable'] = self::pos_is_editable($status);
            $row['from_label'] = self::fund_label((int) ($row['fund_type'] ?? 0), $from_bank);
            $row['to_label'] = self::fund_label((int) ($row['counter_fund_type'] ?? 0), $to_bank);
            $row['detail_url'] = add_query_arg('voucher_id', (int) $row['voucher_id'], home_url('pos-money-transfer-create'));
            $row['source_blog_name'] = !empty($row['source_blog_id']) ? TGS_POS_Site::opt((int) $row['source_blog_id'], 'blogname', 'Site #' . (int) $row['source_blog_id']) : get_bloginfo('name');
            $row['counter_blog_name'] = !empty($row['counter_blog_id']) ? TGS_POS_Site::opt((int) $row['counter_blog_id'], 'blogname', 'Site #' . (int) $row['counter_blog_id']) : get_bloginfo('name');
            return $row;
        }, $rows);

        $filters = is_array($filters) ? $filters : [];
        $rows = array_values(array_filter($rows, static function ($row) use ($filters) {
            $values = [
                'code' => (string) ($row['voucher_code'] ?? ''),
                'from' => (string) ($row['from_label'] ?? ''),
                'to' => (string) ($row['to_label'] ?? ''),
                'amount' => number_format((float) ($row['amount'] ?? 0), 0, ',', '.') . 'đ',
                'status' => (string) ($row['status_label'] ?? ''),
                'date' => (string) ($row['voucher_date'] ?? ''),
            ];
            foreach ($filters as $key => $needle) {
                if ($key === 'amount') {
                    $numeric_needle = preg_replace('/\D+/', '', (string) $needle);
                    $numeric_value = preg_replace('/\D+/', '', (string) $values[$key]);
                    if (trim((string) $needle) !== '' && ($numeric_needle === '' || strpos($numeric_value, $numeric_needle) === false)) {
                        return false;
                    }
                    continue;
                }
                $needle = mb_strtolower(remove_accents(trim((string) $needle)));
                if ($needle === '' || !array_key_exists($key, $values)) {
                    continue;
                }
                $haystack = mb_strtolower(remove_accents((string) $values[$key]));
                if (mb_strpos($haystack, $needle) === false) {
                    return false;
                }
            }
            return true;
        }));

        $total = count($rows);
        return array_slice($rows, $offset, $limit);
    }

    public static function search_users($query, $blog_id = 0)
    {
        $query = sanitize_text_field((string) $query);
        $blog_id = (int) $blog_id;

        if (function_exists('mb_strlen')) {
            if (mb_strlen($query) < 2) {
                return [];
            }
        } elseif (strlen($query) < 2) {
            return [];
        }

        $args = [
            'search' => '*' . $query . '*',
            'search_columns' => ['user_login', 'user_email', 'display_name'],
            'number' => 20,
            'orderby' => 'display_name',
            'fields' => ['ID', 'display_name', 'user_login', 'user_email'],
        ];

        if ($blog_id > 0) {
            $args['blog_id'] = $blog_id;
        }

        $rows = [];
        foreach ((array) get_users($args) as $user) {
            $rows[] = [
                'id' => (int) $user->ID,
                'name' => $user->display_name ?: $user->user_login,
                'login' => $user->user_login,
                'email' => $user->user_email,
            ];
        }

        if (empty($rows) && $blog_id > 0) {
            unset($args['blog_id']);
            foreach ((array) get_users($args) as $user) {
                $rows[] = [
                    'id' => (int) $user->ID,
                    'name' => $user->display_name ?: $user->user_login,
                    'login' => $user->user_login,
                    'email' => $user->user_email,
                ];
            }
        }

        return $rows;
    }

    public static function save_transfer($payload)
    {
        $ready = self::ensure_tables();
        if (is_wp_error($ready)) {
            return $ready;
        }

        $voucher_id = isset($payload['voucher_id']) ? (int) $payload['voucher_id'] : 0;
        $amount = isset($payload['amount']) ? (float) $payload['amount'] : 0;
        $from = isset($payload['from_fund_type']) ? (int) $payload['from_fund_type'] : self::FUND_CASH;
        $to = isset($payload['to_fund_type']) ? (int) $payload['to_fund_type'] : self::FUND_BANK;
        $status = isset($payload['status']) ? (int) $payload['status'] : self::ST_PENDING;
        $ref = sanitize_text_field((string) ($payload['reference_code'] ?? ''));
        $note = sanitize_textarea_field((string) ($payload['note'] ?? ''));

        if ($ref !== '') {
            $note = trim($note . ($note !== '' ? "\n" : '') . 'Số giấy nộp tiền/UNC: ' . $ref);
        }

        $data = [
            'direction' => self::DIR_OUT,
            'fund_type' => $from,
            'bank_id' => !empty($payload['from_bank_id']) ? (int) $payload['from_bank_id'] : 0,
            'transfer_state' => self::TRANSFER_SENT,
            'counter_fund_type' => $to,
            'counter_bank_id' => !empty($payload['to_bank_id']) ? (int) $payload['to_bank_id'] : 0,
            'counter_blog_id' => !empty($payload['to_blog_id']) ? (int) $payload['to_blog_id'] : 0,
            'source_blog_id' => !empty($payload['from_blog_id']) ? (int) $payload['from_blog_id'] : 0,
            'counter_reason_id' => !empty($payload['reason_in_id']) ? (int) $payload['reason_in_id'] : 0,
            'counter_account_code' => sanitize_text_field((string) ($payload['reason_in_account_code'] ?? '')),
            'counter_user_id' => !empty($payload['to_user_id']) ? (int) $payload['to_user_id'] : 0,
            'partner_type' => self::PARTNER_INTERNAL,
            'partner_name' => 'Nội bộ',
            'reason_id' => !empty($payload['reason_out_id']) ? (int) $payload['reason_out_id'] : 0,
            'account_code' => sanitize_text_field((string) ($payload['reason_out_account_code'] ?? '')),
            'currency' => 'VND',
            'exchange_rate' => 1,
            'amount' => $amount,
            'voucher_date' => sanitize_text_field((string) ($payload['voucher_date'] ?? current_time('Y-m-d'))),
            'shift_code' => sanitize_text_field((string) ($payload['shift_code'] ?? '')),
            'description' => sanitize_text_field((string) ($payload['description'] ?? '')),
            'note' => $note,
            'status' => $status,
        ];

        $result = self::save($data, [], $voucher_id);
        if (empty($result['ok'])) {
            return new WP_Error('save_failed', (string) ($result['message'] ?? 'Không thể lưu phiếu chuyển tiền.'));
        }

        return $result;
    }

    public static function get_sites()
    {
        if (class_exists('TGS_BCTK_Sites') && method_exists('TGS_BCTK_Sites', 'list_sites')) {
            return array_values(array_filter((array) TGS_BCTK_Sites::list_sites(), static function ($site) {
                return !is_array($site) || ($site['type'] ?? '') !== 'warehouse';
            }));
        }

        $current_id = (int) get_current_blog_id();
        $current_name = get_bloginfo('name');

        if (!is_multisite()) {
            return [[
                'blog_id' => $current_id,
                'name' => $current_name,
                'label' => $current_name,
            ]];
        }

        $sites = [];
        foreach ((array) TGS_POS_Site::sites(['number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0]) as $site) {
            $blog_id = (int) $site->blog_id;
            $name = TGS_POS_Site::opt($blog_id, 'blogname', 'Site #' . $blog_id);
            $sites[] = [
                'blog_id' => $blog_id,
                'name' => $name,
                'label' => $name,
            ];
        }

        if (empty($sites)) {
            $sites[] = [
                'blog_id' => $current_id,
                'name' => $current_name,
                'label' => $current_name,
            ];
        }

        return $sites;
    }

    public static function tables_ready()
    {
        global $wpdb;
        foreach ([self::t_bank(), self::t_reason(), self::t_voucher(), self::t_alloc(), self::t_log()] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
                return false;
            }
        }
        return true;
    }

    public static function ensure_tables()
    {
        global $wpdb;

        if (self::tables_ready()) {
            self::seed_default_reasons();
            return true;
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        dbDelta(self::sql_global_bank($charset_collate));
        dbDelta(self::sql_global_expense_reason($charset_collate));
        dbDelta(self::sql_global_money_voucher($charset_collate));
        dbDelta(self::sql_global_money_allocation($charset_collate));
        dbDelta(self::sql_global_money_voucher_log($charset_collate));

        if (!self::tables_ready()) {
            return new WP_Error('money_tables_not_ready', 'Không tạo được bảng dữ liệu chuyển quỹ cho POS.');
        }

        self::seed_default_reasons();

        return true;
    }

    private static function sql_global_bank($charset_collate)
    {
        $table = self::t_bank();
        return "CREATE TABLE {$table} (
            bank_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bank_code VARCHAR(50) NOT NULL,
            bank_name VARCHAR(255) NOT NULL DEFAULT '',
            bank_address TEXT DEFAULT NULL,
            bank_phone VARCHAR(50) DEFAULT NULL,
            account_holder VARCHAR(255) DEFAULT NULL,
            account_number VARCHAR(100) DEFAULT NULL,
            contact_person VARCHAR(255) DEFAULT NULL,
            note TEXT DEFAULT NULL,
            accounting_code VARCHAR(50) DEFAULT NULL,
            bank_status TINYINT NOT NULL DEFAULT 1,
            is_deleted TINYINT NOT NULL DEFAULT 0,
            deleted_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (bank_id),
            UNIQUE KEY uk_bank_code (bank_code),
            KEY idx_bank_status (bank_status),
            KEY idx_bank_account_number (account_number),
            KEY idx_bank_accounting_code (accounting_code)
        ) {$charset_collate};";
    }

    private static function sql_global_expense_reason($charset_collate)
    {
        $table = self::t_reason();
        return "CREATE TABLE {$table} (
            reason_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            reason_code VARCHAR(50) NOT NULL,
            reason_name VARCHAR(255) NOT NULL DEFAULT '',
            account_code VARCHAR(50) DEFAULT NULL,
            direction TINYINT NOT NULL DEFAULT 0,
            reason_status TINYINT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            is_deleted TINYINT NOT NULL DEFAULT 0,
            deleted_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (reason_id),
            UNIQUE KEY uk_reason_code (reason_code),
            KEY idx_reason_status (reason_status),
            KEY idx_reason_account (account_code)
        ) {$charset_collate};";
    }

    private static function sql_global_money_voucher($charset_collate)
    {
        $table = self::t_voucher();
        return "CREATE TABLE {$table} (
            voucher_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            voucher_code VARCHAR(50) NOT NULL,
            direction TINYINT NOT NULL,
            fund_type TINYINT NOT NULL DEFAULT 1,
            bank_id BIGINT UNSIGNED DEFAULT NULL,
            payment_method_id BIGINT UNSIGNED DEFAULT NULL,
            reason_id BIGINT UNSIGNED DEFAULT NULL,
            account_code VARCHAR(50) DEFAULT NULL,
            partner_type TINYINT NOT NULL DEFAULT 0,
            supplier_id BIGINT UNSIGNED DEFAULT NULL,
            person_id BIGINT UNSIGNED DEFAULT NULL,
            person_blog_id BIGINT UNSIGNED DEFAULT NULL,
            partner_name VARCHAR(255) DEFAULT NULL,
            issuer_blog_id BIGINT UNSIGNED NOT NULL,
            issuer_tier TINYINT NOT NULL DEFAULT 1,
            currency VARCHAR(10) NOT NULL DEFAULT 'VND',
            exchange_rate DECIMAL(15,4) NOT NULL DEFAULT 1,
            amount DECIMAL(18,3) NOT NULL DEFAULT 0,
            amount_vnd DECIMAL(18,3) NOT NULL DEFAULT 0,
            allocated_vnd DECIMAL(18,3) NOT NULL DEFAULT 0,
            unallocated_vnd DECIMAL(18,3) NOT NULL DEFAULT 0,
            source_blog_id BIGINT UNSIGNED DEFAULT NULL,
            counter_fund_type TINYINT DEFAULT NULL,
            counter_bank_id BIGINT UNSIGNED DEFAULT NULL,
            counter_blog_id BIGINT UNSIGNED DEFAULT NULL,
            counter_reason_id BIGINT UNSIGNED DEFAULT NULL,
            counter_account_code VARCHAR(50) DEFAULT NULL,
            counter_user_id BIGINT UNSIGNED DEFAULT NULL,
            transfer_state TINYINT NOT NULL DEFAULT 0,
            confirmed_by BIGINT UNSIGNED DEFAULT NULL,
            confirmed_at DATETIME DEFAULT NULL,
            voucher_date DATE DEFAULT NULL,
            shift_code VARCHAR(50) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            note TEXT DEFAULT NULL,
            status TINYINT NOT NULL DEFAULT 0,
            approved_by BIGINT UNSIGNED DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            is_deleted TINYINT NOT NULL DEFAULT 0,
            deleted_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            updated_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (voucher_id),
            UNIQUE KEY uk_voucher_code (voucher_code),
            KEY idx_mv_dir_fund (direction, fund_type),
            KEY idx_mv_supplier (supplier_id),
            KEY idx_mv_person (person_id, person_blog_id),
            KEY idx_mv_issuer (issuer_blog_id, issuer_tier),
            KEY idx_mv_bank (bank_id),
            KEY idx_mv_status (status),
            KEY idx_mv_date (voucher_date),
            KEY idx_mv_reason (reason_id)
        ) {$charset_collate};";
    }

    private static function sql_global_money_allocation($charset_collate)
    {
        $table = self::t_alloc();
        return "CREATE TABLE {$table} (
            allocation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            voucher_id BIGINT UNSIGNED NOT NULL,
            target_type TINYINT NOT NULL DEFAULT 1,
            target_id BIGINT UNSIGNED NOT NULL,
            target_blog_id BIGINT UNSIGNED DEFAULT NULL,
            target_code VARCHAR(100) DEFAULT NULL,
            amount_vnd DECIMAL(18,3) NOT NULL DEFAULT 0,
            note VARCHAR(255) DEFAULT NULL,
            is_deleted TINYINT NOT NULL DEFAULT 0,
            deleted_at DATETIME DEFAULT NULL,
            created_by BIGINT UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (allocation_id),
            KEY idx_alloc_voucher (voucher_id),
            KEY idx_alloc_target (target_type, target_id, target_blog_id)
        ) {$charset_collate};";
    }

    private static function sql_global_money_voucher_log($charset_collate)
    {
        $table = self::t_log();
        return "CREATE TABLE {$table} (
            log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            voucher_id BIGINT UNSIGNED NOT NULL,
            action VARCHAR(50) NOT NULL,
            old_value LONGTEXT DEFAULT NULL,
            new_value LONGTEXT DEFAULT NULL,
            description VARCHAR(255) DEFAULT NULL,
            user_id BIGINT UNSIGNED DEFAULT NULL,
            user_login VARCHAR(100) DEFAULT NULL,
            blog_id BIGINT UNSIGNED DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at DATETIME DEFAULT NULL,
            PRIMARY KEY (log_id),
            KEY idx_mvlog_voucher (voucher_id),
            KEY idx_mvlog_user (user_id),
            KEY idx_mvlog_created (created_at)
        ) {$charset_collate};";
    }

    private static function seed_default_reasons()
    {
        global $wpdb;

        if (get_site_option(self::REASON_SEED_OPTION)) {
            return;
        }

        $table = self::t_reason();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return;
        }

        $seed = [
            ['CPCT', 'Phiếu chi chuyển tiền', '1111', self::DIR_OUT],
            ['CMH', 'Trả tiền mua hàng', '3312', self::DIR_OUT],
            ['CPQL', 'Thanh toán chi phí quản lý', '64288', self::DIR_OUT],
            ['TNNH', 'Nộp tiền mặt vào ngân hàng', '113', self::DIR_IN],
            ['TBH', 'Thu tiền bán hàng', '131', self::DIR_IN],
            ['TKHAC', 'Thu khác', '711', self::DIR_IN],
        ];

        $now = current_time('mysql');
        $order = (int) $wpdb->get_var("SELECT COALESCE(MAX(sort_order), 0) FROM {$table}");

        foreach ($seed as $row) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT reason_id FROM {$table} WHERE reason_code = %s",
                $row[0]
            ));
            if ($exists) {
                continue;
            }

            $wpdb->insert($table, [
                'reason_code' => $row[0],
                'reason_name' => $row[1],
                'account_code' => $row[2],
                'direction' => $row[3],
                'reason_status' => 1,
                'sort_order' => ++$order,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        update_site_option(self::REASON_SEED_OPTION, 1);
    }

    public static function banks()
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT * FROM " . self::t_bank() . " WHERE is_deleted = 0 AND bank_status = 1 ORDER BY bank_code ASC, bank_name ASC",
            ARRAY_A
        ) ?: [];
    }

    public static function reasons($direction = null)
    {
        global $wpdb;

        $sql = "SELECT * FROM " . self::t_reason() . " WHERE is_deleted = 0 AND reason_status = 1";
        if ($direction !== null) {
            $sql .= $wpdb->prepare(" AND direction IN (0, %d)", (int) $direction);
        }
        $sql .= " ORDER BY sort_order ASC, reason_code ASC";

        return $wpdb->get_results($sql, ARRAY_A) ?: [];
    }

    public static function find($voucher_id)
    {
        global $wpdb;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM " . self::t_voucher() . " WHERE voucher_id = %d AND is_deleted = 0", (int) $voucher_id),
            ARRAY_A
        );
    }

    public static function can_see_all_branches()
    {
        return (bool) apply_filters('tgs_pos_mv_can_see_all_branches', is_super_admin());
    }

    public static function scope_blog_ids()
    {
        if (!is_multisite()) {
            return [];
        }

        if (self::can_see_all_branches()) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            'intval',
            (array) apply_filters('tgs_pos_mv_scope_blog_ids', [get_current_blog_id()])
        ))));
    }

    public static function in_scope($voucher)
    {
        $scope = self::scope_blog_ids();
        if (empty($scope)) {
            return true;
        }

        foreach (['issuer_blog_id', 'source_blog_id', 'counter_blog_id'] as $field) {
            if (!empty($voucher[$field]) && in_array((int) $voucher[$field], $scope, true)) {
                return true;
            }
        }

        return false;
    }

    public static function lock_date()
    {
        $date = (string) get_site_option(self::LOCK_OPTION, '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '';
    }

    public static function is_locked($voucher_date)
    {
        $lock = self::lock_date();
        if ($lock === '' || empty($voucher_date)) {
            return false;
        }

        return strtotime((string) $voucher_date) <= strtotime($lock);
    }

    public static function is_editable($status)
    {
        return !in_array((int) $status, [self::ST_APPROVED, self::ST_CANCELED], true);
    }

    public static function pos_is_editable($status)
    {
        return (int) $status === self::ST_DRAFT;
    }

    public static function status_label($status)
    {
        switch ((int) $status) {
            case self::ST_DRAFT:
                return 'Nháp';
            case self::ST_PENDING:
                return 'Chờ duyệt';
            case self::ST_APPROVED:
                return 'Đã duyệt';
            case self::ST_REJECTED:
                return 'Từ chối';
            case self::ST_CANCELED:
                return 'Đã hủy';
            default:
                return 'Không rõ';
        }
    }

    public static function status_class($status)
    {
        switch ((int) $status) {
            case self::ST_DRAFT:
                return 'bg-slate-100 text-slate-700';
            case self::ST_PENDING:
                return 'bg-amber-100 text-amber-800';
            case self::ST_APPROVED:
                return 'bg-emerald-100 text-emerald-800';
            case self::ST_REJECTED:
                return 'bg-rose-100 text-rose-700';
            case self::ST_CANCELED:
                return 'bg-slate-200 text-slate-700';
            default:
                return 'bg-slate-100 text-slate-700';
        }
    }

    public static function fund_label($fund_type, $bank = null)
    {
        if ((int) $fund_type === self::FUND_BANK) {
            if (is_array($bank)) {
                $parts = array_filter([
                    $bank['bank_code'] ?? '',
                    $bank['bank_name'] ?? '',
                    $bank['account_number'] ?? '',
                ]);
                return implode(' - ', $parts);
            }
            return 'Tài khoản ngân hàng';
        }

        return 'Két tiền mặt';
    }

    public static function code_prefix($direction, $fund_type, $transfer_state = 0)
    {
        if ((int) $transfer_state !== self::TRANSFER_NONE) {
            return 'CT';
        }

        if ((int) $direction === self::DIR_IN) {
            return (int) $fund_type === self::FUND_BANK ? 'BC' : 'PT';
        }

        return (int) $fund_type === self::FUND_BANK ? 'UNC' : 'PC';
    }

    public static function next_code($direction, $fund_type, $transfer_state = 0)
    {
        global $wpdb;

        $prefix = self::code_prefix($direction, $fund_type, $transfer_state);
        $day = date('ymd', strtotime(current_time('mysql')));
        $like = $prefix . '-' . $day . '-%';

        $last = $wpdb->get_var($wpdb->prepare(
            "SELECT voucher_code FROM " . self::t_voucher() . " WHERE voucher_code LIKE %s ORDER BY voucher_id DESC LIMIT 1",
            $like
        ));

        $n = 1;
        if ($last && preg_match('/-(\d+)$/', $last, $m)) {
            $n = (int) $m[1] + 1;
        }

        return $prefix . '-' . $day . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public static function save($data, $allocations, $voucher_id = 0)
    {
        global $wpdb;

        $voucher_id = (int) $voucher_id;
        $direction = (int) ($data['direction'] ?? self::DIR_OUT);
        $fund_type = (int) ($data['fund_type'] ?? self::FUND_CASH);
        $rate = (float) ($data['exchange_rate'] ?? 1);
        $amount = (float) ($data['amount'] ?? 0);
        $transfer_state = (int) ($data['transfer_state'] ?? self::TRANSFER_NONE);

        if ($rate <= 0) {
            $rate = 1;
        }

        $amount_vnd = round($amount * $rate, 3);
        if ($amount_vnd <= 0) {
            return ['ok' => false, 'message' => 'Số tiền phải lớn hơn 0.', 'voucher_id' => 0, 'code' => ''];
        }

        $voucher_date = !empty($data['voucher_date']) ? sanitize_text_field((string) $data['voucher_date']) : current_time('Y-m-d');
        if (self::is_locked($voucher_date)) {
            return ['ok' => false, 'message' => 'Kỳ kế toán đến ' . self::lock_date() . ' đã khóa sổ.', 'voucher_id' => 0, 'code' => ''];
        }

        if (empty($data['reason_id'])) {
            return ['ok' => false, 'message' => 'Chưa chọn lý do chi.', 'voucher_id' => 0, 'code' => ''];
        }

        if ($fund_type === self::FUND_BANK && empty($data['bank_id'])) {
            return ['ok' => false, 'message' => 'Rút từ ngân hàng thì phải chọn tài khoản nguồn.', 'voucher_id' => 0, 'code' => ''];
        }

        if ($transfer_state !== self::TRANSFER_NONE) {
            $counter_fund_type = (int) ($data['counter_fund_type'] ?? 0);
            if (!in_array($counter_fund_type, [self::FUND_CASH, self::FUND_BANK], true)) {
                return ['ok' => false, 'message' => 'Chưa chọn nơi tiền đến.', 'voucher_id' => 0, 'code' => ''];
            }
            if ($counter_fund_type === self::FUND_BANK && empty($data['counter_bank_id'])) {
                return ['ok' => false, 'message' => 'Chuyển vào ngân hàng thì phải chọn tài khoản nhận.', 'voucher_id' => 0, 'code' => ''];
            }

            $same_blog = (int) ($data['counter_blog_id'] ?? 0) === 0 || (int) ($data['counter_blog_id'] ?? 0) === (int) get_current_blog_id();
            if (
                $same_blog &&
                $counter_fund_type === $fund_type &&
                (int) ($data['counter_bank_id'] ?? 0) === (int) ($data['bank_id'] ?? 0)
            ) {
                return ['ok' => false, 'message' => 'Nơi đi và nơi đến đang trùng nhau.', 'voucher_id' => 0, 'code' => ''];
            }
        }

        $sum = 0.0;
        $rows = [];
        foreach ((array) $allocations as $allocation) {
            $amt = round((float) ($allocation['amount_vnd'] ?? 0), 3);
            if ($amt <= 0 || empty($allocation['target_id'])) {
                continue;
            }
            $rows[] = [
                'target_type' => (int) ($allocation['target_type'] ?? 1),
                'target_id' => (int) $allocation['target_id'],
                'target_blog_id' => !empty($allocation['target_blog_id']) ? (int) $allocation['target_blog_id'] : null,
                'target_code' => sanitize_text_field((string) ($allocation['target_code'] ?? '')),
                'amount_vnd' => $amt,
            ];
            $sum += $amt;
        }

        if ($sum - $amount_vnd > 0.001) {
            return ['ok' => false, 'message' => 'Tổng phân bổ vượt quá số tiền phiếu.', 'voucher_id' => 0, 'code' => ''];
        }

        $now = current_time('mysql');
        $uid = (int) get_current_user_id() ?: null;
        $status = (int) ($data['status'] ?? self::ST_PENDING);

        $row = [
            'direction' => $direction,
            'fund_type' => $fund_type,
            'bank_id' => !empty($data['bank_id']) ? (int) $data['bank_id'] : null,
            'payment_method_id' => !empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null,
            'reason_id' => !empty($data['reason_id']) ? (int) $data['reason_id'] : null,
            'account_code' => sanitize_text_field((string) ($data['account_code'] ?? '')) ?: null,
            'partner_type' => (int) ($data['partner_type'] ?? self::PARTNER_OTHER),
            'supplier_id' => !empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
            'person_id' => !empty($data['person_id']) ? (int) $data['person_id'] : null,
            'person_blog_id' => !empty($data['person_blog_id']) ? (int) $data['person_blog_id'] : null,
            'partner_name' => sanitize_text_field((string) ($data['partner_name'] ?? '')) ?: null,
            'issuer_blog_id' => (int) get_current_blog_id(),
            'issuer_tier' => (int) ($data['issuer_tier'] ?? 1),
            'currency' => sanitize_text_field((string) ($data['currency'] ?? 'VND')) ?: 'VND',
            'exchange_rate' => $rate,
            'amount' => $amount,
            'amount_vnd' => $amount_vnd,
            'allocated_vnd' => $sum,
            'unallocated_vnd' => round($amount_vnd - $sum, 3),
            'source_blog_id' => !empty($data['source_blog_id']) ? (int) $data['source_blog_id'] : null,
            'counter_fund_type' => $transfer_state !== self::TRANSFER_NONE ? (int) ($data['counter_fund_type'] ?? 0) : null,
            'counter_bank_id' => !empty($data['counter_bank_id']) ? (int) $data['counter_bank_id'] : null,
            'counter_blog_id' => !empty($data['counter_blog_id']) ? (int) $data['counter_blog_id'] : null,
            'counter_reason_id' => !empty($data['counter_reason_id']) ? (int) $data['counter_reason_id'] : null,
            'counter_account_code' => sanitize_text_field((string) ($data['counter_account_code'] ?? '')) ?: null,
            'counter_user_id' => !empty($data['counter_user_id']) ? (int) $data['counter_user_id'] : null,
            'transfer_state' => $transfer_state,
            'voucher_date' => $voucher_date,
            'shift_code' => sanitize_text_field((string) ($data['shift_code'] ?? '')) ?: null,
            'description' => sanitize_textarea_field((string) ($data['description'] ?? '')),
            'note' => sanitize_textarea_field((string) ($data['note'] ?? '')),
            'status' => $status,
            'updated_at' => $now,
            'updated_by' => $uid,
        ];

        if ($status === self::ST_APPROVED) {
            $row['approved_by'] = $uid;
            $row['approved_at'] = $now;
        }

        $wpdb->query('START TRANSACTION');

        if ($voucher_id > 0) {
            $before = self::find($voucher_id);
            if (!$before) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Không tìm thấy phiếu.', 'voucher_id' => 0, 'code' => ''];
            }
            if (!self::in_scope($before)) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Phiếu này thuộc chi nhánh khác.', 'voucher_id' => 0, 'code' => ''];
            }
            if (self::is_locked($before['voucher_date'])) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Phiếu nằm trong kỳ đã khóa sổ.', 'voucher_id' => 0, 'code' => ''];
            }
            if (!self::pos_is_editable((int) $before['status'])) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'POS chỉ cho phép sửa phiếu ở trạng thái Nháp.', 'voucher_id' => 0, 'code' => ''];
            }

            if ($wpdb->update(self::t_voucher(), $row, ['voucher_id' => $voucher_id]) === false) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Cập nhật phiếu thất bại.', 'voucher_id' => 0, 'code' => ''];
            }

            $wpdb->update(self::t_alloc(), ['is_deleted' => 1, 'deleted_at' => $now], ['voucher_id' => $voucher_id]);
            $code = (string) $before['voucher_code'];
            self::log($voucher_id, 'update', $before, $row, 'Sửa phiếu ' . $code);
        } else {
            $code = self::next_code($direction, $fund_type, $transfer_state);

            $row['voucher_code'] = $code;
            $row['created_at'] = $now;
            $row['created_by'] = $uid;
            $row['is_deleted'] = 0;

            if ($wpdb->insert(self::t_voucher(), $row) === false) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Tạo phiếu thất bại: ' . $wpdb->last_error, 'voucher_id' => 0, 'code' => ''];
            }

            $voucher_id = (int) $wpdb->insert_id;
            self::log($voucher_id, 'create', null, $row, 'Lập phiếu ' . $code);
        }

        foreach ($rows as $alloc_row) {
            $alloc_row['voucher_id'] = $voucher_id;
            $alloc_row['is_deleted'] = 0;
            $alloc_row['created_by'] = $uid;
            $alloc_row['created_at'] = $now;
            $alloc_row['updated_at'] = $now;

            if ($wpdb->insert(self::t_alloc(), $alloc_row) === false) {
                $wpdb->query('ROLLBACK');
                return ['ok' => false, 'message' => 'Ghi dong phan bo that bai: ' . $wpdb->last_error, 'voucher_id' => 0, 'code' => ''];
            }
        }

        $wpdb->query('COMMIT');

        return [
            'ok' => true,
            'message' => 'Đã lưu phiếu ' . $code . '.',
            'voucher_id' => $voucher_id,
            'code' => $code,
        ];
    }

    public static function log($voucher_id, $action, $old, $new, $description = '')
    {
        global $wpdb;

        $user = wp_get_current_user();
        $wpdb->insert(self::t_log(), [
            'voucher_id' => (int) $voucher_id,
            'action' => sanitize_text_field((string) $action),
            'old_value' => $old !== null ? wp_json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            'new_value' => $new !== null ? wp_json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            'description' => sanitize_text_field((string) $description),
            'user_id' => $user && $user->ID ? (int) $user->ID : null,
            'user_login' => $user && $user->ID ? $user->user_login : null,
            'blog_id' => (int) get_current_blog_id(),
            'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : null,
            'created_at' => current_time('mysql'),
        ]);
    }
}
