<?php
/**
 * this template for pos login
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;
$tmd_empty_img = TMDPOS_IMAGE_PATH. 'company_logo.png';
$pos_table     = $wpdb->prefix . "tmd_pos"; //admin setting invoice table
$invoice_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_invoice_option'");
$invoicedatas  = json_decode($invoice_datas->tmd_option_value);
$logo          = !empty( $invoicedatas->reciept_logo ) ? $invoicedatas->reciept_logo : $tmd_empty_img; 
?>
<!-- The Modal -->
<div class="login-container-main">
 	<!-- Modal content -->
 	<div class="top-bar"></div>
  	<div class="login-container">
  		<div class="tmd-pos-loginholder">
			<div id="tmd-pos-login-container" class="tmd-pos-login-form"></div>
			<div class="login-form">
		       	<div class="form-holder-inner">
					<div class="tmd-pos-login_form tmd-pos-animate">
						<h2><?php esc_html_e( 'BizGPT - PM Bán hàng', 'tmdpos' ); ?></h2>
                        

						<div class="tmd-pos-logo">
							<img src="<?php echo esc_url( $logo ); ?>" />
                            
							<p><?php esc_html_e( 'Phần mềm bán hàng siêu thị, nhà thuốc, check thanh toán ngân hàng tự động', 'tmdpos' ); ?></p>
						</div>
                        <div class="tmd-pos-container2">
                        <?php wp_login_form(); ?>
                        </div>
                        <!--
                        <a href="<? echo home_url('pos-screen');?>?auth=sso">Đăng nhập bằng vivuID</a>
						<div class="tmd-pos-container">
							<div class="tmd_notice">
								<div class="tmd_danger_notice"><i class="fa fa-exclamation-circle"></i>&nbsp;<label class="tmd-login-error-message"></label><span class="danger_notice_close cursor_pointer">&#10006;</span></div>
								<div class="tmd_success_notice"><i class="fa fa-check"></i>&nbsp;<label class="tmd-login-error-message"></label><span class="danger_notice_close cursor_pointer">&#10006;</span></div>
							</div>
							<label for="uname"><b><?php esc_html_e( 'Username', 'tmdpos' ); ?></b></label>
							<div class="login-inp-group">
								<i class="fa fa-envelope"></i>
								<input type="text" placeholder="<?php esc_attr_e( 'Enter Username', 'tmdpos' ); ?>" name="pos_uname" />
							</div>

							<label for="psw"><b><?php esc_html_e( 'Password', 'tmdpos' ); ?></b></label>
							<div class="login-inp-group">
								<i class="fa fa-lock"></i>
								<input type="password" placeholder="<?php esc_attr_e( 'Enter Password', 'tmdpos' ); ?>" name="pos_upass" />
							</div>
							<label>
								<input type="checkbox" checked="checked" name="pos_remember" value="true" /><?php esc_html_e( 'Remember Me', 'tmdpos' ); ?>
							</label>
						</div>
						<div class="login-btn-bottom">
							
                            <button class="tmd-pos-button tmd-pos-user-login-btn" type="button"><i class="fa fa-sign-in" aria-hidden="true"></i>&nbsp;<?php esc_html_e('Login', 'tmdpos'); ?></button>
							
							<button class="tmd-pos-button tmd-pos-user-forget-btn"><i class="fa fa-question-circle" aria-hidden="true"></i>&nbsp;<?php esc_html_e('Forget', 'tmdpos'); ?></button>
						</div>-->
					</div>
				</div>
			</div>
		</div>
  	</div>
</div>
<style>
.tmd-pos-container2 input {border:1px solid #ccc !important}
.tmd-pos-container2 { padding-left:20px; padding-right:20px;}
</style>