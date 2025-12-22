<?php
/**
 * this template for pos front view
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

wp_head();
echo html_entity_decode('<style> html { margin-top: 0 !important; } </style>');
$current_user = wp_get_current_user(); /*admin user and user logout url*/

    global $wpdb;
    $tmd_pos_order   =  $wpdb->prefix . "tmd_pos_order";
    $pos_table       = $wpdb->prefix . "tmd_pos";
    $pos_order_id    =  sanitize_text_field( absint( $_GET['order_id'] ) ) ;

    //admin setting invoice table
    $invoice_datas   = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_invoice_option'");
    $invoicedatas    = json_decode($invoice_datas->tmd_option_value);

    // get order data form tmd pos table
    $order_data       = $wpdb->get_row("SELECT * FROM $tmd_pos_order WHERE order_meta = $pos_order_id ");
    $order_meta_datas = json_decode($order_data->order_value);

    if(isset($pos_order_id)):     
        $order         = wc_get_order( $pos_order_id );
        $order_status  = $order_meta_datas->order_status;
        $shipping_cost = $order_meta_datas->shipping_cost;
        $discount      = $order_meta_datas->discount;
        $paid_amount   = $order_meta_datas->paid_amount;
        $order_total   = $order_meta_datas->wt_dis_total;
        $change        = $order_meta_datas->change;
        $order_note    = $order_meta_datas->order_note;
        #if( $order->get_status() != 'pending' && $order->get_status() != 'processing'  && $order->get_status() != 'on-hold' && $order->get_status() != 'refunded'  && $order->get_status() != 'cancelled'  && $order->get_status() != 'failed' ){
            ?>
                <div class="order_invoice_page" style="margin: 0 auto;">
                    <?php if( $invoicedatas->reciept_formate == 'Full Size' ): ?>
                        <div class="height_width_setting" style="width:<?php echo esc_attr( $invoicedatas->reciept_width ); ?>px;">
                            <p style="text-align: center;"><?php esc_html_e( 'Receipt', 'tmdpos' ); ?></p>
							
                            <?php if( empty( $invoicedatas->show_logo ) ): ?>       
                                <div style="height: <?php echo esc_attr( $invoicedatas->logo_size_height ); ?>;
                                width: <?php echo esc_attr($invoicedatas->logo_size_width) ; ?>;
                                background: url(<?php echo esc_url( $invoicedatas->reciept_logo ); ?>)!important;
                                background-size: <?php echo esc_attr( $invoicedatas->logo_size_height ); ?>px <?php echo esc_html( $invoicedatas->logo_size_width ); ?>px;
                                -webkit-print-color-adjust: exact;"></div>
                            <?php endif; ?>

                            <table style="width: 100%;">
                                <!-- header -->
                                <thead>
                                    <tr>
                                        <th style="text-align: left; margin-bottom: 5px; width: 100%; display: block;"><?php esc_html_e( 'TMD POS', 'tmdpos' ); ?></th>
                                    </tr>
                                </thead>
                                <!-- header end-->

                                <tbody>
                                    <tr>
                                        <td style="display: flex;">
                                            <section style="width: 50%; padding: 10px; border: 1px solid #c5c2c2; letter-spacing: 0.7px; line-height: 1.2;">

                                                <?php if( empty( $invoicedatas->show_store_name ) ): ?>       
                                                    <strong><?php echo esc_attr( get_bloginfo( 'name' ) ); ?></strong><br>
                                                <?php endif; ?>

                                                <?php 
                                                    $user    = wp_get_current_user(); // The current user
                                                    $country = $user->billing_country;
                                                    $state   = $user->billing_state;

                                                    // The main address pieces:
                                                    $store_address     = get_option( 'woocommerce_store_address' );
                                                    $store_address_2   = get_option( 'woocommerce_store_address_2' );
                                                    $store_city        = get_option( 'woocommerce_store_city' );
                                                    $store_postcode    = get_option( 'woocommerce_store_postcode' );
                                                    $store_raw_country = get_option( 'woocommerce_default_country' );
                                                    $split_country     = explode( ":", $store_raw_country );
                                                    $store_country     = $split_country[0];// Country and state separated:
                                                    $store_state       = WC()->countries->get_states( $country )[$state];
                                                    
                                                    if( empty( $invoicedatas->show_store_address ) ){
                                                        ?>
                                                            <b><?php esc_html_e( 'Address 1:', 'tmdpos' );?></b>&nbsp;<?php echo esc_html( $store_address ); ?><br />
                                                        <?php
                                                        if ($store_address_2) {
                                                            ?>
                                                                <b><?php esc_html_e( 'Address 2:', 'tmdpos' );?></b>&nbsp;<?php echo esc_html( $store_address_2 ); ?><br />
                                                            <?php
                                                        }
                                                        ?>
                                                            <b><?php esc_html_e( 'Store Location:', 'tmdpos' );?></b>&nbsp;<?php echo esc_html(  $store_city. ', ' .$store_state.' '.$store_postcode ); ?><br />
                                                        <?php
                                                        echo esc_html( $store_country ).'<br>';
                                                    }       

                                                    if( !empty( $invoicedatas->invoice_extra_info ) ){
                                                        ?>
                                                            <b><?php esc_html_e( 'GST', 'tmdpos' );?></b>&nbsp;<?php echo esc_html(  $invoicedatas->invoice_extra_info ); ?><br />
                                                        <?php
                                                    }
                                                ?>
                                            </section>
                                            <section style="width: 50%; padding: 10px; border: 1px solid #c5c2c2; letter-spacing: 0.7px; line-height: 1.2;">
                                                <?php
                                                    $order_status = $order->get_status(); // Get the order status 
                                                    $currency     = $order->get_currency(); // Get the currency used  
                                                    $date_created = $order->get_date_created();
                                                    $order_date   = $date_created->date('Y-m-d h:i:sa');

                                                    if( empty( $invoicedatas->show_order_date ) ): 
                                                        echo '<b>'.esc_html( 'Date Added', 'tmdpos' ).':</b>&nbsp;'.esc_html( $order_date ).'<br>';
                                                    endif;

                                                    if( empty( $invoicedatas->show_invoice_number ) ): 
                                                        echo '<b>'.esc_html( 'Invoice No.', 'tmdpos' ).':</b>&nbsp;'.esc_html( $pos_order_id ).'<br>';
                                                    endif;

                                                        echo '<b>'.esc_html( 'Order Status', 'tmdpos' ).':</b>&nbsp;'.esc_html( $order_status ).'<br>';

                                                    if( empty( $invoicedatas->show_Payment_mode ) ):
                                                        echo '<b>'.esc_html( 'Payment Method', 'tmdpos' ).':</b>&nbsp;'.esc_html( $order_meta_datas->payment_method ).'<br>';
                                                    endif;

                                                    if( empty( $invoicedatas->show_cashier_name ) ):
                                                        echo '<b>'.esc_html( 'Cashier', 'tmdpos' ).':</b>&nbsp;'.esc_html( $order_meta_datas->cashier ).'<br>';
                                                    endif;
                                                        
                                                    if( empty( $invoicedatas->show_customer_name ) ):
                                                        if( !empty( $order_meta_datas->existing_customer ) ){
                                                            echo '<b>'.esc_html( 'Customer', 'tmdpos' ).':</b>&nbsp;'.esc_html( $order_meta_datas->existing_customer ).'<br>';
                                                        } 
                                                        else {
                                                            echo '<b>'.esc_html( 'Customer', 'tmdpos' ).':</b>&nbsp;'. esc_html( $order_meta_datas->tmd_pos_customer ).'<br>';
                                                        }
                                                    endif;
                                                ?>
                                            </section>
                                        </td>
                                    </tr>
                               		<!--
                                    <tr>
                                        <td style="display: flex;">
                                            <?php if( empty( $invoicedatas->show_shipping_address ) ): ?>
                                                <?php if( !empty($order_meta_datas->shipping_cost) ): ?>
                                                    <section style="border: 1px solid #c5c2c2; width: 50%; padding: 10px;">
                                                        <label><strong><?php esc_html_e( 'Shipping address :', 'tmdpos' ); ?></strong><br></label>
                                                        <?php
                                                            $customer = new WP_User( $order_meta_datas->shop_customer );
                                                            $customer_phone = get_user_meta( $order_meta_datas->shop_customer, 'billing_phone', true);
                                                            // Customer shipping information details
                                                            echo '<strong>'.esc_html( $customer->shipping_first_name ).'</strong><br>';
                                                            echo '<strong>'.esc_html( 'Phone :', 'tmdpos' ).'</strong>'.esc_html( $customer_phone );
                                                            echo esc_html( $customer->shipping_company ).'<br>';
                                                            echo esc_html( $customer->shipping_address_1 ).'<br>';
                                                            echo esc_html( $customer->shipping_address_2 ).'<br>';
                                                            echo esc_html( $customer->shipping_city ).'<br>';
                                                            echo esc_html( $customer->shipping_state ).'<br>';
                                                            echo esc_html( $customer->shipping_postcode ).'<br>';
                                                            echo esc_html( $customer->shipping_country ).'<br>';
                                                            echo esc_html( $order->get_customer_note() );
                                                        ?>
                                                    </section>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>-->
                                </tbody>
                            </table>

                            <table style="width: 100%; border-collapse: collapse; margin-top: 30px;">

                                <thead style="text-align: left;">
                                    <tr>
                                        <th style="border: 1px solid #c5c2c2; padding: 10px; width: 40%;"><?php esc_html_e( 'Product', 'tmdpos' ); ?></th>
                                        <th style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php esc_html_e( 'Category', 'tmdpos' ); ?></th>
                                        <th style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php esc_html_e( 'Quantity', 'tmdpos' ); ?></th>
                                        <th style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php esc_html_e( 'Price', 'tmdpos' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody style="text-align: left;">
                                    <?php  

                                        // Iterating through each WC_Order_Item_Product objects
                                        foreach ($order->get_items() as $item_key => $item ):
                                            $item_name      = $item->get_name(); // Name of the product
                                            $quantity       = $item->get_quantity();  
                                            $line_subtotal  = wc_format_decimal( $item->get_subtotal(), 2); // Line subtotal (non discounted)
                                            $line_total_tax = $item->get_total_tax(); // Line total tax (discounted)
                                            $currency       = get_woocommerce_currency_symbol();
                                            
                                            ?>
                                                <tr>
                                                    <td style="border: 1px solid #c5c2c2; padding: 10px; width: 40%;"><?php echo esc_html( $item_name ); ?></td>
                                                    <td style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php echo esc_html( $product_cats ); ?></td>
                                                    <td style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php echo esc_html( $quantity ); ?></td>
                                                    <td style="border: 1px solid #c5c2c2; padding: 10px; width: 20%;"><?php echo esc_html( $currency.($product_price * $quantity ) ); ?></td>
                                                </tr>
                                            <?php
                                        endforeach;
                                        /*get order detial form wc end*/
                                    ?>
                                </tbody>
                            </table>
                            <!-- body end-->

                            <table style="width: 100%; margin: 30px auto; border-collapse: collapse; ">
                                <!-- footer -->
                                <tr>
                                    <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Subtotal', 'tmdpos' ); ?></th>
                                    <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo esc_html( $currency.$order_meta_datas->_subtotal ); ?></td>
                                </tr>

                                <?php if( !empty( $order_meta_datas->shipping_cost ) ): ?>
                                    <tr>
                                        <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Shipping', 'tmdpos' ); ?></th>
                                        <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo esc_html( $currency.$order_meta_datas->shipping_cost ); ?></td>
                                    </tr>
                                <?php endif; ?>
                                
                                <?php if( !empty( $order_meta_datas->discount ) ): ?>
                                    <tr>
                                        <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Discount', 'tmdpos' ); ?></th>
                                        <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo $currency.$order_meta_datas->discount; ?></td>
                                    </tr>
                                <?php endif; ?>

                                <?php if( !empty( $order_meta_datas->coupon_amount ) ): ?>
                                    <tr>
                                        <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e('Coupon','tmdpos'); ?></th>
                                        <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo '-'.esc_html( $currency.$order_meta_datas->coupon_amount ); ?></td>
                                    </tr>
                                <?php endif; ?>

                                <tr>
                                    <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Tax', 'tmdpos' ); ?></th>   
                                    <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo esc_html( $currency.$order_meta_datas->tax_total ); ?></td>
                                </tr>

                                <tr>
                                    <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
                                    <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo esc_html( $currency.$order_meta_datas->wt_dis_total ); ?></td>
                                </tr>
                                <?php $change = !empty( $order_meta_datas->change ) ? $order_meta_datas->change : 0; ?>

                                <?php if( empty( $invoicedatas->show_changes ) ): ?>
                                    <tr>
                                        <th style="text-align: right; border: 1px solid #c5c2c2; padding: 5px; width:80%;"><?php esc_html_e( 'Change', 'tmdpos' ); ?></th>
                                        <td style="border: 1px solid #c5c2c2; padding: 5px; width: 20%;"><?php echo esc_html( $currency.$change ) ; ?></td>
                                    </tr>
                                <?php endif; ?>
                                <!-- footer -->
                            </table>
                            <p><?php echo esc_html( $invoicedatas->invoice_thanks_msg ); ?></p>
                        </div>
                    <?php else: ?>
                        <!-- receipt bill  hmtl start-->
                        <style>
                            #invoice-tmdpos{
                                box-shadow: 0 0 1in -0.25in rgba(0, 0, 0, 0.5);
                                padding:2mm;
                                margin: 0 auto;
                                width: <?php echo esc_html( $invoicedatas->reciept_width ); ?>mm;
                                background: #FFF;  
                            }
							#invoice-tmdpos #top { min-height:50px !important}

                            #invoice-tmdpos ::selection {background: #f31544; color: #FFF;}
                            #invoice-tmdpos ::moz-selection {background: #f31544; color: #FFF;}
                            #invoice-tmdpos h1{
                                font-size: 1.5em;
                                color: #222;
                            }

                            #invoice-tmdpos h2{
                                font-size: .9em;
                            }

                            #invoice-tmdpos h3{
                                font-size: 1.2em;
                                font-weight: 300;
                                line-height: 2em;
                            }

                            #invoice-tmdpos p{
                                font-size: .7em;
                                color: #666;
                                line-height: 1.2em;
                            }
                             
                            #invoice-tmdpos #top, #mid,#bot{ /* Targets all id with 'col-' */
                                border-bottom: 1px solid #EEE;
                            }

                            #invoice-tmdpos #top{ min-height: 100px; }
                            #invoice-tmdpos #mid{ } 
                            #invoice-tmdpos #bot{ min-height: 50px; }

                            #invoice-tmdpos #top .logo{
                                height: <?php echo esc_html( $invoicedatas->logo_size_height ); ?>;
                                width: <?php echo esc_html( $invoicedatas->logo_size_width ); ?>;
                                <?php if( empty( $invoicedatas->show_logo ) ): ?>
                                    background-image: url(<?php echo esc_url( $invoicedatas->reciept_logo ); ?>)!important;
									background-repeat:no-repeat;
                                <?php endif; ?>
                                background-size: <?php echo esc_html( $invoicedatas->logo_size_height ); ?>px <?php echo esc_html( $invoicedatas->logo_size_width ); ?>px;
                                -webkit-print-color-adjust: exact;
                            }
                            #invoice-tmdpos .info{
                                display: block;
                                margin-left: 0;
                            }
                            #invoice-tmdpos .title{
                                float: right;
                            }
                            #invoice-tmdpos .title p{
                                text-align: right;
                            } 
                            #invoice-tmdpos table{
                                width: 100%;
                                border-collapse: collapse;
                            }
                            #invoice-tmdpos td{
                                padding: 5px 0 5px 5px;
                            }
                            #invoice-tmdpos .tabletitle{
                                padding: 5px;
                                font-size: .5em;
                                background: #EEE;
                            }
                            #invoice-tmdpos .service{border-bottom: 1px solid #EEE;}
                            #invoice-tmdpos .item{width: 24mm;}
                            #invoice-tmdpos .itemtext{font-size: .5em;}

                            #invoice-tmdpos #legalcopy{
                                margin-top: 5mm;
                            }
						@media print {
							    #invoice-tmdpos #top .logo{
                                height: <?php echo esc_html( $invoicedatas->logo_size_height ); ?>;
                                width: <?php echo esc_html( $invoicedatas->logo_size_width ); ?>;
                                <?php if( empty( $invoicedatas->show_logo ) ): ?>
                                    background-image: url(<?php echo esc_url( $invoicedatas->reciept_logo ); ?>)!important;
									background-repeat:no-repeat;
                                <?php endif; ?>
                                background-size: <?php echo esc_html( $invoicedatas->logo_size_height ); ?>px <?php echo esc_html( $invoicedatas->logo_size_width ); ?>px;
                                -webkit-print-color-adjust: exact;
                            }
                        </style>
                        <?php    
                            $user    = wp_get_current_user(); // The current user
                            $country = $user->billing_country;
                            $state   = $user->billing_state;

                            // The main address pieces:
                            $store_address     = get_option( 'woocommerce_store_address' );
                            $store_address_2   = get_option( 'woocommerce_store_address_2' );
                            $store_city        = get_option( 'woocommerce_store_city' );
                            $store_postcode    = get_option( 'woocommerce_store_postcode' );

                            // The country/state
                            $store_raw_country = get_option( 'woocommerce_default_country' );

                            // Split the country/state
                            $split_country     = explode( ":", $store_raw_country );

                            // Country and state separated:
                            $store_country = $split_country[0];
                            $store_state   = WC()->countries->get_states( $country )[$state];

                            /*get order detial form wc */
                            $order         = wc_get_order( $pos_order_id );
                            if ($order && is_object($order)) {
								$order_status  = $order->get_status(); // Get the order status 
								$currency      = $order->get_currency(); // Get the currency used  
								$date_created  = $order->get_date_paid();
							} else {
								echo 'Đơn hàng ID $pos_order_id không tồn tại';
								exit();
							}
                            if($date_created)$order_date    = $date_created->date('Y-m-d h:i:sa');
                        ?>
                        <div class="order_invoice_page" id="invoice-tmdpos">
					        <center id="top">
							   <div class="logo"></div>
							    <div class="info"> 
                                    <?php if( empty( $invoicedatas->show_store_name ) ): ?>
                                        <h2><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h2>
                                    <?php endif; ?>
                                </div><!--End Info-->
                            </center><!--End InvoiceTop-->
                                
                            <div id="mid">
                                <div class="info">
                                    <!--<h2><?php esc_html_e( 'Contact Info', 'tmdpos' ); ?></h2>-->
                                 <p style="letter-spacing: 0.7px; line-height: 1.2; color:#000000; ;"> 
                                        <?php
                                            if( empty( $invoicedatas->show_store_address ) ): 

                                                echo '<b>'.esc_html('Địa chỉ:', 'tmdpos').'</b>&nbsp;'. esc_attr( $store_address ). "<br>";
                                                echo ( $store_address_2 ) ? '<b>'.esc_html('Address 2:', 'tmdpos' ).'</b>&nbsp;'. esc_attr( $store_address_2 ) . "<br>" : '';
                                                #echo '<b>'.esc_html('Store Location:', 'tmdpos' ).'</b>&nbsp;'. esc_html( $store_city ).', '.esc_html( $store_state ) . ' ' . esc_html( $store_postcode ). "<br>";
                                                echo esc_html( $store_country ).'<br>';
                                            endif;
                                            
                                            /*extra store info*/
                                            if( !empty( $invoicedatas->invoice_extra_info ) ):
                                                echo '<b>'.esc_html( 'GST', 'tmdpos' ).':</b>&nbsp;'. esc_html( $invoicedatas->invoice_extra_info ).'<br>';
                                            endif;
                                        ?>
                                    </p>
                                </div>
                            </div>

                            <div id="mid">
                                <div class="info">
                                    <!--<h2><?php esc_html_e( 'Order details', 'tmdpos' ); ?></h2>-->
                                    <p style="letter-spacing: 0.7px; line-height: 1.2; color:#000000;">
                                        <?php 
                                            if( empty( $invoicedatas->show_order_date ) ):
                                                echo '<b>'.esc_html( 'Thời gian', 'tmdpos' ).':</b>&nbsp;'. esc_html( $order_date ).'<br>';
                                            endif;

                                            if( empty( $invoicedatas->show_invoice_number ) ):
                                                echo '<b>'.esc_html( 'Số hóa đơn', 'tmdpos' ).':</b>&nbsp;'. esc_html( $pos_order_id ).'<br>';
                                            endif;

                                            echo '<b>'.esc_html( 'Trạng thái', 'tmdpos' ).':</b>&nbsp;'.$order_status.'<br>';

                                            if( empty( $invoicedatas->show_Payment_mode ) ):
                                                echo '<b>'.esc_html( 'Hình thức thanh toán', 'tmdpos' ).':</b>&nbsp;'. esc_html( $order_meta_datas->payment_method ).'<br>';
                                            endif;

                                            // Lấy thông tin khách hàng
                                            if( empty( $invoicedatas->show_customer_name ) ):   
                                                // Lấy số điện thoại khách hàng
                                                $customer_phone = $order->get_billing_phone();
                                                
                                                // Lấy tên khách hàng
                                                $customer_first_name = $order->get_billing_first_name();
                                                $customer_last_name  = $order->get_billing_last_name();
                                                $customer_name = $customer_first_name . ' ' . $customer_last_name;
                                                
                                                // Kiểm tra khách hàng đã tồn tại hay không và hiển thị thông tin
                                                // if( !empty( $order_meta_datas->existing_customer ) || $order_meta_datas->existing_customer !=='0' ){
                                                //     echo '<b>'.esc_html( 'Customer', 'tmdpos' ).':</b>&nbsp;'. esc_html( $order_meta_datas->existing_customer ).'<br>';
                                                // } 
                                                // else {
                                                //     echo '<b>'.esc_html( 'Customer', 'tmdpos' ).':</b>&nbsp;'. esc_html( $order_meta_datas->tmd_pos_customer ).'<br>';
                                                // }

                                                // Hiển thị tên và số điện thoại
                                                echo '<b>'.esc_html( 'Khách hàng', 'tmdpos' ).':</b>&nbsp;' . esc_html( $customer_name ) . '<br>';
                                                echo '<b>'.esc_html( 'Số điện thoại', 'tmdpos' ).':</b>&nbsp;' . esc_html( $customer_phone ) . '<br>';
                                            endif;
                                        ?>
                                    </p>
                                </div>
                            </div>
							<!--
                            <?php  if( empty( $invoicedatas->show_shipping_address ) ): ?>
                                <?php if( !empty($order_meta_datas->shipping_cost) ): ?>
                                    <div id="mid">
                                        <div class="info">
                                        <h2><?php esc_html_e( 'Shipping Address', 'tmdpos' ); ?></h2>
                                            <p>
                                                <?php
                                                    $customer = new WP_User( $order_meta_datas->shop_customer );
                                                    $customer_phone = get_user_meta( $order_meta_datas->shop_customer, 'billing_phone', true);
                                                    // Customer shipping information details
                                                    echo '<strong>'.esc_html( $customer->shipping_first_name ).'</strong><br>';
                                                    echo '<strong>'.esc_html('Phone :', 'tmdpos' ). esc_html( $customer_phone ).'</strong>';
                                                    echo esc_html( $customer->shipping_company ).'<br>';
                                                    echo esc_html( $customer->shipping_address_1 ).'<br>';
                                                    echo esc_html( $customer->shipping_address_2 ).'<br>';
                                                    echo esc_html( $customer->shipping_city ).'<br>';
                                                    echo esc_html( $customer->shipping_state ).'<br>';
                                                    echo esc_html( $customer->shipping_postcode ).'<br>';
                                                    echo esc_html( $customer->shipping_country ).'<br>';
                                                    echo esc_html( $order->get_customer_note() );
                                                ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <!--End Invoice Mid-->
                            <div id="bot">
                                <div id="table">
                                    <table>      
                                        <tr class="tabletitle">
                                            <td class="item"><h2 style="color:#000000; ;"><?php esc_html_e( 'Items', 'tmdpos' ); ?></h2></td>
                                            <td class="Hours"><h2 style="color:#000000; ;"><?php esc_html_e( 'Qty', 'tmdpos' ); ?></h2></td>
                                            <td class="Rate"><h2 style="color:#000000; ;"><?php esc_html_e( 'Sub Total', 'tmdpos' ); ?></h2></td>
                                        </tr>
                                        <?php 
                                            //order details 
                                            foreach ($order->get_items() as $item_key => $item ):
                                                $item_name      = $item->get_name(); // Name of the product
                                                $quantity       = $item->get_quantity();  
                                                $line_subtotal  = wc_format_decimal( $item->get_subtotal(), 2); // Line subtotal (non discounted)
                                                $line_total_tax = $item->get_total_tax(); // Line total tax (discounted)
                                                $currency       = get_woocommerce_currency_symbol();

                                                ?>
                                                    <tr class="service">
                                                        <td class="tableitem"><p style="color:#000000; ;"  class="itemtext"><?php echo esc_html( $item_name ); ?></p></td>
                                                        <td class="tableitem"><p style="color:#000000; ;"  class="itemtext"><?php echo esc_html( $quantity ); ?></p></td>
                                                        <td class="tableitem"><p style="color:#000000; ;"  class="itemtext"><?php echo @esc_html( $currency.number_format($line_subtotal,0) ); ?></p></td>
                                                    </tr>
                                                <?php 
                                            endforeach; 
                                        ?>

                                        <tr class="tabletitle">
                                            <td></td>
                                            <td class="Rate"><h2 style="color:#666; ;"><?php esc_html_e( 'Subtotal', 'tmdpos' ); ?></h2></td>
                                            <td class="payment"><h2 style="color:#000000; ;" ><?php echo @esc_html( $currency.number_format($order_meta_datas->_subtotal,0) ); ?></h2></td>
                                        </tr>

                                        <?php if( !empty( $order_meta_datas->shipping_cost ) ): ?>
                                            <tr class="tabletitle">
                                                <td></td>
                                                <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Shipping', 'tmdpos' ); ?></h2></td>
                                                <td class="payment"><h2 style="color:#000000; ;" ><?php echo esc_html( $currency.$order_meta_datas->shipping_cost ); ?></h2></td>
                                            </tr>
                                        <?php endif;?>

                                        <?php if( !empty( $order_meta_datas->discount ) ): ?>
                                            <tr class="tabletitle">
                                                <td></td>
                                                <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Discount', 'tmdpos' ); ?></h2></td>
                                                <td class="payment"><h2 style="color:#000000; ;" ><?php echo esc_html( $currency.$order_meta_datas->discount ); ?></h2></td>
                                            </tr>
                                        <?php endif; ?>

                                        <tr class="tabletitle">
                                            <td></td>
                                            <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Tax', 'tmdpos' ); ?></h2></td>
                                            <td class="payment"><h2 style="color:#000000; ;" ><?php echo @esc_html( $currency.number_format($order_meta_datas->tax_total,0) ); ?></h2></td>
                                        </tr>

                                        <?php if( !empty( $order_meta_datas->coupon_amount ) ): ?>
                                            <tr class="tabletitle">
                                                <td></td>
                                                <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Coupon', 'tmdpos' ); ?></h2></td>
                                                <td class="payment"><h2 style="color:#000000; ;" ><?php echo '-'. @esc_html( $currency.number_format($order_meta_datas->coupon_amount,0) ); ?></h2></td>
                                            </tr>
                                        <?php endif; ?>

                                        <tr class="tabletitle">
                                            <td></td>
                                            <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Total', 'tmdpos' ); ?></h2></td>
                                            <td class="payment">
											  <h2 style="color:#000000; ;" >
												<?php echo @esc_html( $currency.number_format($order_meta_datas->wt_dis_total,0) ); ?>
											   </h2>
											</td>
                                        </tr>
                                        <?php $change = !empty( $order_meta_datas->change ) ? $order_meta_datas->change : 0.00; ?>
                                        <?php if( empty( $invoicedatas->show_changes ) ): ?>
                                            <tr class="tabletitle">
                                                <td></td>
                                                <td class="Rate"><h2 style="color:#666; ;" ><?php esc_html_e( 'Change', 'tmdpos' ); ?></h2></td>
                                                <td class="payment"><h2 style="color:#000000; ;" ><?php echo esc_html( $currency.$change ); ?></h2></td>
                                            </tr>
                                        <?php endif; ?>
                                    </table>
                                </div><!--End Table-->
                                <?php 
								
								if(class_exists('WC_Base_TTCK')):
								    class WC_Gateway_TTCK_TEST extends WC_Base_TTCK
									{
										public function __construct()
										{
											#$this->bank_id 			  = 'abbank';
											#$this->bank_name		  = "ABBank";
											$pos_order_id    		  =  sanitize_text_field( absint( $_GET['order_id'] ) ) ;
											$get_bank_id			  = get_post_meta($pos_order_id, '_payment_method', true);
											#echo $get_bank_id;
											if($get_bank_id):
												$get_bank_id			  = str_replace('ttck_up_', '', $get_bank_id);
												$this->bank_id 			  = $get_bank_id;
												
											endif;
											#$this->bank_name		  = 	"Techcombank";
											

											$this->has_fields         = false;
											$this->method_title       = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											$this->method_description = __('Payment by bank transfer', 'thanh-toan-chuyen-khoan');
											$this->title       		  = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											parent::__construct();
										}
										public function configure_payment()
										{
											$this->method_title       = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											$this->method_description = __('Make payment by bank transfer.', 'thanh-toan-chuyen-khoan');
										}
									}
								$WC_Gateway_TTCK_TEST = new WC_Gateway_TTCK_TEST();
							    $WC_Gateway_TTCK_TEST->bank_details($pos_order_id);
							    ///
							
								endif;	
								if(class_exists('WC_Base_Casso')):
								    class WC_Gateway_TTCK_Casso extends WC_Base_Casso
									{
										public function __construct()
										{
											#$this->bank_id 			  = 'abbank';
											#$this->bank_name		  = "ABBank";
											$pos_order_id    		  =  sanitize_text_field( absint( $_GET['order_id'] ) ) ;
											$get_bank_id			  = get_post_meta($pos_order_id, '_payment_method', true);
											#echo $get_bank_id;
											if($get_bank_id):
												$get_bank_id			  = str_replace('casso_up_', '', $get_bank_id);
												$this->bank_id 			  = $get_bank_id;
												
											endif;
											#$this->bank_name		  = 	"Techcombank";
											

											$this->has_fields         = false;
											$this->method_title       = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											$this->method_description = __('Payment by bank transfer', 'thanh-toan-chuyen-khoan');
											$this->title       		  = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											parent::__construct();
										}
										public function configure_payment()
										{
											$this->method_title       = sprintf(__('Payment via %s', 'thanh-toan-chuyen-khoan'), $this->bank_name);
											$this->method_description = __('Make payment by bank transfer.', 'thanh-toan-chuyen-khoan');
										}
									}
								
								?>
                                <!--<div id="legalcopy"><p class="legal"><?php echo esc_html( $invoicedatas->invoice_thanks_msg ); ?></p></div>-->
                                <?php
								$WC_Gateway_TTCK_Casso = new WC_Gateway_TTCK_Casso();
								$WC_Gateway_TTCK_Casso->bank_details($pos_order_id);
								endif;
								?>
                            
                            </div><!--End InvoiceBot-->
                            <?php
							
							?>
                        </div><!--End Invoice-->
                    <?php endif; ?>
                </div><!-- receipt bill  html end-->
                <button class="print_hoadon" onclick="printPage()"> Print </button>
                <script>
				  function printPage() {
					 window.print();
				  }
			   </script>
                <style>
				body * {font-family: 'Roboto'}
				#table *{font-family:'Roboto'; font-size:12px}
				#invoice-tmdpos  {padding:5px !important; width:50mm !important}
				#invoice-tmdpos .item {width:auto !important; min-width:auto !important}
				.tabletitle td {font-size:12px}
				.tabletitle p {font-size:12px;}
				#invoice-tmdpos .itemtext  {font-size:12px !important}
				#invoice-tmdpos h2 { font-size: 12px;}

                    button.print_hoadon {
                        width: 100%;
                        background: #FF9800;
                        margin: 0;
                        color: #fff;
                        height: 30px;
                        margin-bottom: 5px;
                    }
                </style>
            <?php
        /*}
        else{
            ?><p class="print_order_message"><?php esc_html_e('Order Is Not Completed Please Complete Order First To Print Order Receipt.','tmdpos'); ?></p><?php 
        }*/
    endif;
?>
