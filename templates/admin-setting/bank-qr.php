<?php
/**
 * Bank QR Settings Tab
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 */

defined('ABSPATH') || exit;

global $wpdb;

$pos_table = $wpdb->prefix . 'tmd_pos';
$bank_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE tmd_option = 'tmd_bank_settings'");
$bank_settings = !empty($bank_data->tmd_option_value) ? json_decode($bank_data->tmd_option_value) : null;

$bank_id = $bank_settings->bank_id ?? '';
$account_no = $bank_settings->account_no ?? '';
$account_name = $bank_settings->account_name ?? '';
?>

<div class="tmd-pos-settings-section">
    <h3><?php esc_html_e('Cài đặt tài khoản ngân hàng', 'tmdpos'); ?></h3>
    <p class="text-muted">
        <?php esc_html_e('Cấu hình thông tin tài khoản ngân hàng để tạo mã QR thanh toán chuyển khoản.', 'tmdpos'); ?>
    </p>

    <div class="alert alert-info mb-4">
        <strong>💡 Hướng dẫn:</strong> Thông tin ngân hàng sẽ được sử dụng để tạo mã QR VietQR khi khách hàng chọn
        phương thức thanh toán Chuyển khoản.
        <br>Để lấy mã ngân hàng, vui lòng tham khảo: <a href="https://www.vietqr.io/danh-sach-ngan-hang"
            target="_blank">Danh sách ngân hàng VietQR</a>
    </div>

    <table class="form-table">
        <tr>
            <th scope="row">
                <label for="bank_id"><?php esc_html_e('Mã ngân hàng (Bank ID)', 'tmdpos'); ?></label>
            </th>
            <td>
                <input type="text" name="tmd_bank_id" id="bank_id" class="form-control" style="max-width: 300px;"
                    value="<?php echo esc_attr($bank_id); ?>" placeholder="VD: MB, VCB, TCB, ACB..." />
                <p class="description">
                    <?php esc_html_e('Mã viết tắt của ngân hàng (MB, VCB, TCB, ACB, BIDV, VPB...)', 'tmdpos'); ?></p>
            </td>
        </tr>
        <tr>
            <th scope="row">
                <label for="account_no"><?php esc_html_e('Số tài khoản', 'tmdpos'); ?></label>
            </th>
            <td>
                <input type="text" name="tmd_account_no" id="account_no" class="form-control" style="max-width: 300px;"
                    value="<?php echo esc_attr($account_no); ?>" placeholder="VD: 0123456789" />
            </td>
        </tr>
        <tr>
            <th scope="row">
                <label for="account_name"><?php esc_html_e('Tên chủ tài khoản', 'tmdpos'); ?></label>
            </th>
            <td>
                <input type="text" name="tmd_account_name" id="account_name" class="form-control"
                    style="max-width: 300px;" value="<?php echo esc_attr($account_name); ?>"
                    placeholder="VD: NGUYEN VAN A" />
                <p class="description"><?php esc_html_e('Không dấu, viết HOA', 'tmdpos'); ?></p>
            </td>
        </tr>
    </table>

    <div class="mt-4">
        <h4><?php esc_html_e('Xem trước mã QR', 'tmdpos'); ?></h4>
        <div id="qr-preview" class="border rounded p-3 bg-light" style="max-width: 300px;">
            <?php if ($bank_id && $account_no): ?>
                <img src="https://img.vietqr.io/image/<?php echo esc_attr($bank_id); ?>-<?php echo esc_attr($account_no); ?>-compact2.png?amount=100000&addInfo=Demo&accountName=<?php echo urlencode($account_name); ?>"
                    alt="QR Preview" class="img-fluid" />
            <?php else: ?>
                <p class="text-muted text-center mb-0">
                    <?php esc_html_e('Nhập đầy đủ thông tin để xem trước mã QR', 'tmdpos'); ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<input type="hidden" name="tmd_bank_settings" value="1" />