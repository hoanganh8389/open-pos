<?php
/**
 * this template for pos pos-report Payment Vise Report
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$pos_order_datass        = tmdpos_get_orders();
$tmd_pos_wc_gateway      = new WC_Payment_Gateways();
$tmd_pos_payment_gateways = $tmd_pos_wc_gateway->payment_gateways();
$type                    = ! empty( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'bacs';

tmdpos_render_admin_header(
	isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'bizgpt_tmd_pos_paymentreport',
	$GLOBALS['title'],
	__( 'Báo cáo doanh số theo phương thức thanh toán.', 'tmdpos' )
);
?>
    <h2 class="nav-tab-wrapper">
        <?php
            if( ! empty( $tmd_pos_payment_gateways ) ){
                foreach( $tmd_pos_payment_gateways as $gateway_id => $gateway ){
                    ?>
                        <a href="<?php echo esc_url( 'admin.php?page=tmd_pos_paymentreport&type='.$gateway_id ); ?>" class="nav-tab <?php echo $type == $gateway_id ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $gateway->get_title() ); ?></a>
                    <?php
                }
            }
        ?>
    </h2>
    <div id="tmd-pos-report-container">
        <div class="tmd-pos-title"><?php echo esc_html(tmdpos_get_order_payment_title( $type )); ?></div>
        <table class="tmd-pos-data-filter" data-order='[[ 0, "desc" ]]'>
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Invoice No', 'tmdpos' ); ?></th>
                    <th><?php esc_html_e( 'Customer Name', 'tmdpos' ); ?></th>
                    <th><?php esc_html_e( 'Quantity', 'tmdpos' ); ?></th>
                    <th><?php esc_html_e( 'Tax', 'tmdpos' ); ?></th>
                    <th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
                </tr>
            </thead>

            <tbody>
                <?php 
                    $total_tax = $total = $t_qty = 0;
                    if( ! empty ( $pos_order_datass ) ):
                        foreach( $pos_order_datass as $pos_order_datas ):
                            $pos_order_id   = $pos_order_datas->order_meta;
                            $order          = wc_get_order( $pos_order_id );
                            $order_data     = $order->get_data();
                            $payment_method = $order_data['payment_method'];
                            $payment_title  = $order_data['payment_method_title'];
                            $customer_id    = $order_data['customer_id'];
                            $user           = get_user_by( 'id', $customer_id );
                            $order_qty      = tmdpos_get_order_total_product_qty( $order->get_items() );
                            $user_name      = !empty($user->display_name)?$user->display_name :'';
                            if( $payment_method == $type ):
                                ?>
                                    <tr>
                                        <td><?php echo esc_html( $pos_order_id ); ?></td>
                                        <td><?php echo esc_html( $user_name ); ?></td>
                                        <td><?php echo esc_html( $order_qty ); ?></td>
                                        <td><?php echo html_entity_decode( wc_price( $order->get_total_tax() ) ); ?></td>
                                        <td><?php echo html_entity_decode( wc_price( $order->get_total() ) ); ?></td>
                                    </tr>
                                <?php

                                $t_qty     += $order_qty;
                                $total_tax += $order->get_total_tax();
                                $total     += $order->get_total();
                            endif;
                        endforeach;
                    endif;
                ?>
            </tbody>
            <tfoot>
                <tr>
                    <th></th>
                    <th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
                    <th><?php echo esc_html( $t_qty ); ?></th>
                    <th><?php echo html_entity_decode( wc_price( $total_tax ) ); ?></th>
                    <th><?php echo html_entity_decode( wc_price( $total ) ); ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>