<?php

/**
 * TGS POS Activity Logger
 *
 * Xử lý logging các hoạt động của nhân viên vào file JSONL
 * Lưu theo cấu trúc: /uploads/sites/{blog_id}/activities_log/DD.MM.YYYY.jsonl
 *
 * @package tgs_pos
 * @subpackage Includes
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Activity_Logger
{
    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Log types mapping (Vietnamese descriptions)
     */
    private static $log_types = [
        'user_login' => 'Đăng nhập',
        'user_logout' => 'Đăng xuất',
        'order_create' => 'Tạo đơn hàng',
        'order_update' => 'Cập nhật đơn hàng',
        'order_delete' => 'Xóa đơn hàng',
        'order_print' => 'In hóa đơn',
        'customer_create' => 'Tạo khách hàng',
        'customer_update' => 'Cập nhật khách hàng',
        'customer_search' => 'Tìm kiếm khách hàng',
        'product_search' => 'Tìm kiếm sản phẩm',
        'product_view' => 'Xem sản phẩm',
        'return_create' => 'Tạo phiếu hoàn hàng',
        'return_update' => 'Cập nhật phiếu hoàn hàng',
        'transfer_create' => 'Tạo phiếu điều chuyển',
        'transfer_update' => 'Cập nhật phiếu điều chuyển',
        'stock_check' => 'Kiểm tra tồn kho',
        'stock_in' => 'Nhập kho',
        'stock_out' => 'Xuất kho',
        'settings_update' => 'Cập nhật cài đặt',
        'receipt_settings_update' => 'Cập nhật cài đặt hóa đơn',
        'theme_color_update' => 'Cập nhật màu giao diện',
        'dashboard_view' => 'Xem dashboard',
        'report_view' => 'Xem báo cáo',
        'report_export' => 'Xuất báo cáo',
        'po_request_create' => 'Tạo yêu cầu nhập hàng',
        'po_request_update' => 'Cập nhật yêu cầu nhập hàng',
        'internal_transfer_create' => 'Tạo phiếu điều chuyển nội bộ',
        'internal_transfer_update' => 'Cập nhật phiếu điều chuyển nội bộ',
        'policy_stats_view' => 'Xem thống kê chính sách',
        'expiring_products_view' => 'Xem sản phẩm sắp hết hạn',
        'stock_max_view' => 'Xem tồn tối đa',
        'stock_max_export' => 'Xuất tồn tối đa',
    ];

    /**
     * Get singleton instance
     */
    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        // Constructor is private for singleton
    }

    /**
     * Lấy thư mục lưu log của blog hiện tại
     */
    private function get_log_directory()
    {
        $blog_id = get_current_blog_id();

        // Với multisite: /uploads/sites/{blog_id}/activities_log/
        // Với single site: /uploads/activities_log/
        $upload_dir = wp_upload_dir();
        $base_dir = $upload_dir['basedir'];

        $log_dir = $base_dir . '/activities_log';

        return $log_dir;
    }

    /**
     * Tạo thư mục log nếu chưa có
     */
    private function ensure_log_directory()
    {
        $log_dir = $this->get_log_directory();

        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);

            // Tạo file .htaccess để bảo mật
            $htaccess_file = $log_dir . '/.htaccess';
            if (!file_exists($htaccess_file)) {
                file_put_contents($htaccess_file, "Deny from all\n");
            }

            // Tạo index.php trống
            $index_file = $log_dir . '/index.php';
            if (!file_exists($index_file)) {
                file_put_contents($index_file, "<?php\n// Silence is golden.\n");
            }
        }

        return $log_dir;
    }

    /**
     * Lấy đường dẫn file log của ngày hiện tại
     */
    private function get_log_file_path($date = null)
    {
        if ($date === null) {
            $date = current_time('d.m.Y');
        }

        $log_dir = $this->ensure_log_directory();
        return $log_dir . '/' . $date . '.jsonl';
    }

    /**
     * Ghi log vào file JSONL
     *
     * @param string $action Loại hành động (key trong $log_types)
     * @param array $data Dữ liệu bổ sung
     * @param int $user_id ID người dùng (mặc định: current user)
     * @return bool
     */
    public function log($action, $data = [], $user_id = null)
    {
        try {
            // Lấy thông tin user
            if ($user_id === null) {
                $user_id = get_current_user_id();
            }

            $user = get_userdata($user_id);
            $user_login = $user ? $user->user_login : 'guest';
            $user_email = $user ? $user->user_email : '';
            $display_name = $user ? $user->display_name : 'Khách';

            // Lấy thông tin blog/shop
            $blog_id = get_current_blog_id();
            $blog_details = get_blog_details($blog_id);

            global $wpdb;
            $tgs_site_code = '';
            if (function_exists('get_current_blog_id')) {
                $tgs_site_code = $wpdb->get_var($wpdb->prepare(
                    "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
                    $blog_id
                ));
            }

            // Tạo log entry
            $log_entry = [
                'timestamp' => current_time('Y-m-d H:i:s'),
                'unix_timestamp' => time(),
                'blog_id' => $blog_id,
                'tgs_site_code' => $tgs_site_code,
                'blog_name' => $blog_details ? $blog_details->blogname : '',
                'user_id' => $user_id,
                'user_login' => $user_login,
                'user_email' => $user_email,
                'display_name' => $display_name,
                'action' => $action,
                'action_label' => isset(self::$log_types[$action]) ? self::$log_types[$action] : $action,
                'ip_address' => $this->get_client_ip(),
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
                'request_uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
                'data' => $data,
            ];

            // Chuyển thành JSON (1 dòng)
            $json_line = json_encode($log_entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

            // Ghi vào file
            $log_file = $this->get_log_file_path();
            $result = file_put_contents($log_file, $json_line, FILE_APPEND | LOCK_EX);

            return $result !== false;

        } catch (Exception $e) {
            error_log('TGS POS Activity Logger Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lấy IP của client
     */
    private function get_client_ip()
    {
        $ip = '';

        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        }

        return $ip;
    }

    /**
     * Đọc log từ file JSONL
     *
     * @param string $date Ngày cần đọc (DD.MM.YYYY)
     * @param array $filters Bộ lọc
     * @return array
     */
    public function read_logs($date = null, $filters = [])
    {
        $log_file = $this->get_log_file_path($date);

        if (!file_exists($log_file)) {
            return [];
        }

        $logs = [];
        $handle = fopen($log_file, 'r');

        if ($handle) {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if (empty($line)) {
                    continue;
                }

                $log = json_decode($line, true);
                if ($log && $this->match_filters($log, $filters)) {
                    $logs[] = $log;
                }
            }

            fclose($handle);
        }

        // Sắp xếp theo thời gian mới nhất
        usort($logs, function($a, $b) {
            return $b['unix_timestamp'] - $a['unix_timestamp'];
        });

        return $logs;
    }

    /**
     * Kiểm tra log có khớp với filters không
     */
    private function match_filters($log, $filters)
    {
        if (empty($filters)) {
            return true;
        }

        // Filter theo user_id
        if (!empty($filters['user_id']) && $log['user_id'] != $filters['user_id']) {
            return false;
        }

        // Filter theo action
        if (!empty($filters['action']) && $log['action'] != $filters['action']) {
            return false;
        }

        // Filter theo search (tìm trong user_login, display_name, action_label)
        if (!empty($filters['search'])) {
            $search = mb_strtolower($filters['search'], 'UTF-8');
            $searchable = mb_strtolower(
                $log['user_login'] . ' ' .
                $log['display_name'] . ' ' .
                $log['action_label'],
                'UTF-8'
            );

            if (strpos($searchable, $search) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lấy danh sách các file log có sẵn
     */
    public function get_available_log_files()
    {
        $log_dir = $this->get_log_directory();

        if (!is_dir($log_dir)) {
            return [];
        }

        $files = [];
        $handle = opendir($log_dir);

        if ($handle) {
            while (($file = readdir($handle)) !== false) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'jsonl') {
                    $filepath = $log_dir . '/' . $file;
                    $files[] = [
                        'filename' => $file,
                        'date' => str_replace('.jsonl', '', $file),
                        'size' => filesize($filepath),
                        'modified' => filemtime($filepath),
                    ];
                }
            }
            closedir($handle);
        }

        // Sắp xếp theo ngày mới nhất
        usort($files, function($a, $b) {
            return $b['modified'] - $a['modified'];
        });

        return $files;
    }

    /**
     * Lấy danh sách action types
     */
    public static function get_action_types()
    {
        return self::$log_types;
    }

    /**
     * Xóa log cũ (tự động dọn dẹp)
     * @param int $days_to_keep Số ngày giữ lại
     */
    public function cleanup_old_logs($days_to_keep = 90)
    {
        $log_dir = $this->get_log_directory();

        if (!is_dir($log_dir)) {
            return;
        }

        $cutoff_time = time() - ($days_to_keep * 86400);
        $handle = opendir($log_dir);

        if ($handle) {
            while (($file = readdir($handle)) !== false) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'jsonl') {
                    $filepath = $log_dir . '/' . $file;
                    if (filemtime($filepath) < $cutoff_time) {
                        @unlink($filepath);
                    }
                }
            }
            closedir($handle);
        }
    }
}

// Initialize singleton
TGS_POS_Activity_Logger::instance();
