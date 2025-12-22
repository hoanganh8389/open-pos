<?php
/**
 * tmd pos checkout 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined("ABSPATH") || exit;

global $wpdb;

$tmd_pos_wc_gateway       = new WC_Payment_Gateways();
$tmd_pos_payment_gateways = $tmd_pos_wc_gateway->get_available_payment_gateways();
$pos_table                = $wpdb->prefix . "tmd_pos";

$paymentdatas             = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_payment_option'");

if( !empty( $paymentdatas ) ){ $payment_datas = json_decode($paymentdatas->tmd_option_value); }

// tmd checkout table
$tmd_general = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
if( !empty( $tmd_general ) ){ 
	$general_datas = json_decode( $tmd_general->tmd_option_value ); 
	$pos_user      = get_user_meta( get_current_user_id(), 'first_name', true );
}

/*order status*/
$checkout_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_checkout_option'");
if(!empty($checkout_data->tmd_option_value)){
	$checkoutpotiondatas = json_decode($checkout_data->tmd_option_value);
}


?>
<div id="tmd_pos_checkout_pop" class="tmd-pos-modal-main">
    <div id="dismiss-checkout" class="cursor_pointer">X</div>
    <div class="checkout-main-div tmd-pos-modal">

        <div class="checkout_form">

            <table class="tmd_pos_table">
                <tbody>
                    <tr>
                        <td class="tmd_pos_td">
                            <input type="checkbox" id="shop_guest" value="Guest" name="tmd_pos_customer"
                                checked="checked" />
                            <label for="shop_guest"><?php esc_html_e( 'Khách hàng', 'tmdpos'); ?></label>
                            <input type="hidden"
                                value="<?php if( !empty( $pos_user ) ){ echo esc_attr( $pos_user ); } ?>"
                                name="tmd_pos_cashier" />
                            <input type="hidden" value="<?php echo absint( get_current_user_id() ); ?>"
                                name="tmd_pos_cashier_id" />
                            <p>---<?php esc_html_e( 'Hoặc', 'tmdpos' ); ?>---</p>
                            <?php esc_html_e( 'Chọn khách hàng', 'tmdpos' );?>
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <div class="shop_customer_select">
                                <select name="shop_customer" class="shop_customer">
                                    <option value="0" disabled="disabled" selected="selected">
                                        <?php esc_html_e('Khách hàng đã từng đặt Web','tmdpos'); ?>
                                    </option>
                                    <?php
										$args = [
									        'blog_id' => 1,
									        'role'    => 'customer',
									        'orderby' => 'nicename',
									        'order'   => 'ASC',
									        'fields'  => 'all',
									    ];
									    $users = get_users($args);
									    foreach ($users as $key => $value) {
									    	?>
                                    <option value="<?php echo esc_attr( $value->ID ); ?>"
                                        data-name="<?php echo esc_attr( $value->user_nicename ); ?>">
                                        <?php echo esc_html( $value->user_nicename ); ?></option>
                                    <?php
									    }
									?>
                                </select>
                            </div>
                            <input type="hidden" name="customer_name" value="" />
                        </td>
                    </tr>


                    <!--
					<tr>
						<td class="tmd_pos_td">
						  <br/>
						  <?php esc_html_e('Add New Customer ','tmdpos');?>
						 
							<a class="button add_new_customer tmdpos-save" href="javascript:void(0)"><?php esc_html_e('+Add New','tmdpos'); ?></a>
							<div class="tmd_notice"></div>
						  <div class="tmd-add-new-customer">	
							<table class="tmd_add_customer">
							
							</table>
						 </div>	
						</td>
					</tr>-->

                    <tr>
                        <td class="tmd_pos_td">Họ và tên&nbsp;<span style="color:red;">*</span>
                            <input type="text" name="biz_customer_name" class="tmd_msg_n" value=""
                                placeholder="Nhập tên khách hàng"><span class="name_error" style="color:red;"></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            Số điện thoại&nbsp;<span style="color:red;">*</span>
                            <input class="tmd_msg_p awesomplete" type="text" name="biz_customer_phone" id="biz_customer_phone" value="" 
                                placeholder="Số điện thoại khách hàng" 
                                inputmode="numeric" maxlength="10" 
                                oninput="getPhoneSuggestions(); validatePhoneNumber();">
                            <span class="phone_error" style="color:red;"></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">Địa chỉ
                            <input type="text" placeholder="Địa chỉ khách hàng" name="biz_customer_address" value="">
                        </td>
                    </tr>

					<tr>
						<td class="tmd_pos_td">Phân loại khách hàng<br/>

							<?php 
								$options = get_option('tmdpos_options');
								$list_data = isset($options['list_data']) ? explode("\n", $options['list_data']) : [];							
							?>
							<select class="tmd_pos_select" name="biz_customer_from">
								<?php foreach ($list_data as $data): $data = trim($data);?>
									<option value="<?php echo esc_attr($data); ?>">
									<?php echo esc_attr( $data ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
						
					</tr>

                    <tr>

                        <td class="tmd_pos_td">
                            <?php esc_html_e('Hình thức thanh toán','tmdpos');?> <br />
                            <div class="payment_select">
                                <select class="tmd_pos_select " name="payment_method">
                                    <?php foreach ($tmd_pos_payment_gateways as $payment_gateway_id => $tmd_pos_payment_mode):?>
                                    <option value="<?php echo esc_attr( $tmd_pos_payment_mode->get_title() ); ?>"
                                        <?php if(empty($payment_datas)){ if($payment_gateway_id == 'tmd_pos_cash'){ echo 'selected'; } } ?>
                                        <?php if(!empty($payment_datas)): foreach($payment_datas as $paymentdatas){ if(!empty($paymentdatas)){ if($paymentdatas == 'default'.'_'.$payment_gateway_id) { echo "selected"; } } } endif; ?>
                                        orderpaymode="<?php echo esc_attr( $payment_gateway_id ); ?>">
                                        <?php echo esc_attr( $tmd_pos_payment_mode->get_title() ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Trạng thái thanh toán','tmdpos');?><br />
                            <?php $tmd_pos_order_status_lists = wc_get_order_statuses();  ?>

                            <div class="order_status"><select class="tmd_pos_select " name="order_status">
                                    <?php foreach ($tmd_pos_order_status_lists as $tmd_pos_key => $tmd_pos_order_status_list): ?>
                                    <option
                                        <?php if(empty($checkoutpotiondatas->_order_status)){ if( $tmd_pos_key == 'wc-pending' ){ echo 'selected'; } } ?>
                                        <?php if(!empty($checkoutpotiondatas->_order_status)){ if($checkoutpotiondatas->_order_status == $tmd_pos_key){ echo "selected"; }} ?>
                                        value="<?php echo esc_attr( $tmd_pos_key ); ?>">
                                        <?php echo esc_attr( $tmd_pos_order_status_list); ?></option>
                                    <?php endforeach; ?></select></div>
                        </td>
                    </tr>

                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Hóa đơn sản phẩm','tmdpos');?><br />
                            <input type="number" readonly="readonly" class="order_now_total" name="order_total"
                                value="" />
                        </td>
                    </tr>

                    <tr>


                        <td class="tmd_pos_td">
                            <?php esc_html_e('Phí ship','tmdpos');?><br />
                            <input type="hidden" name="wt_ship_total" class="wt_ship_total" value="" />
                            <input type="number" min="1" data-total="" onfocus="this.select();" oninput="shipping()"
                                class="shipping_total" name="shipping_cost" value="0" />
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Giảm giá','tmdpos');?><br />
                            <input type="hidden" name="wt_dis_total" class="wt_dis_total" value="" />
                            <input type="number" min="1" data-total="" onfocus="this.select();" oninput="discount()"
                                class="discount_total" name="discount" value="0" />
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Tiền khách hàng đưa','tmdpos');?><br />
                            <input type="number" min="" name="paid_amount" onfocus="this.select();" class="paid_amount"
                                value="0" />
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Tiền trả lại','tmdpos');?><br />
                            <input type="number" readonly="readonly" name="change" class="tmd_change" value="" />
                        </td>
                    </tr>
                    <tr>
                        <td class="tmd_pos_td">
                            <?php esc_html_e('Ghi chú','tmdpos');?><br />
                            <textarea class="tmd_pos_textarea" name="order_note"></textarea>
                        </td>
                    </tr>
                    <tr>

                        <td class="tmd_pos_td"><button
                                class="pos_order_now cursor_pointer button-primary"><?php esc_html_e('Đặt hàng ngay','tmdpos'); ?></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<style>
input#biz_customer_phone,
.awesomplete {
    display: block !important;
}

input#biz_customer_phone {
    margin-bottom: 0px;
}

#tmd_pos_checkout_pop .checkout-main-div .select2-selection,
#tmd_pos_checkout_pop .checkout-main-div input[type=text],
#tmd_pos_checkout_pop .checkout-main-div input[type=search],
#tmd_pos_checkout_pop .checkout-main-div input[type=number],
#tmd_pos_checkout_pop .checkout-main-div input[type=email],
#tmd_pos_checkout_pop .checkout-main-div select,
#tmd_pos_checkout_pop .checkout-main-div textarea {
    margin-bottom: 0px;
}


.awesomplete>ul {
    padding-left: 0px !important;
}
</style>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/awesomplete@1.1.5/awesomplete.min.css">
<script src="https://cdn.jsdelivr.net/npm/awesomplete@1.1.5/awesomplete.min.js"></script>
<script>
let phoneSuggestions = [];
let awesompleteInstance;

function initializeAwesomplete() {
    const inputElement = document.getElementById('biz_customer_phone');

    if (!awesompleteInstance) {
        awesompleteInstance = new Awesomplete(inputElement, {
            minChars: 2,
            autoFirst: true,
            maxItems: 10
        });
    }
}

function getPhoneSuggestions() {
    const phoneInput = document.getElementById('biz_customer_phone');
    const phoneValue = phoneInput.value;

    if (phoneValue.length >= 2) {
        jQuery.ajax({
            url: '<?php echo admin_url('admin-ajax.php'); ?>',
            type: 'GET',
            data: {
                action: 'get_phone_suggestions',
                search: phoneValue
            },
            success: function(response) {
                phoneSuggestions = JSON.parse(response);

                if (awesompleteInstance) {
                    awesompleteInstance.list = phoneSuggestions;
                    awesompleteInstance.evaluate();
                }
            },
            error: function() {
                console.error("Có lỗi xảy ra khi tải gợi ý số điện thoại.");
            }
        });
    }
}

window.onload = initializeAwesomplete;

function validatePhoneNumber() {
    const phoneInput = document.getElementById('biz_customer_phone');
    const phoneError = document.querySelector('.phone_error');
    const phoneValue = phoneInput.value;

    const phoneRegex = /^(0[3|5|7|8|9])+([0-9]{8})$/;

    // Kiểm tra nếu số điện thoại không hợp lệ
    if (phoneValue === "") {
        phoneError.textContent = "Số điện thoại không được để trống!";
        phoneInput.style.borderColor = "red";
    } else if (!phoneRegex.test(phoneValue)) {
        phoneError.textContent = "Số điện thoại không hợp lệ!";
        phoneInput.style.borderColor = "red";
    } else {
        phoneError.textContent = "";
        phoneInput.style.borderColor = "green";
    }

    // Nếu người dùng nhập vượt quá 10 ký tự, cắt bớt
    if (phoneValue.length > 10) {
        phoneInput.value = phoneValue.substring(0, 10);
    }
}

</script>