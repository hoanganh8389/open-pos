<?php
/**
 * tmd pos payment gateway 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

 // Exit if accessed directly
defined("ABSPATH") || exit;

#add_action('init', 'tmd_pos_payment_gateway_method_card');
function tmd_pos_payment_gateway_method_card(){

    class TMD_Pos_Payment_Gateway_Card extends WC_Payment_Gateway {

        /**
         * Constructor for the tmd pos pay gateway.
         */
        public function __construct() {

    	    $this->id           = 'card';
		    $this->title        = esc_html( 'Card', 'tmdpos' );
		    $this->description  = '';
		    $this->icon         = apply_filters( 'woocommerce_tmd_pos_card_icon', '' );
            $this->has_fields   =       true;

            // Actions
            add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        }
    }

    /**
     * Tmd pos payment methode
     *
     * @package tmd_pos_pay
     * @return $tmdpos_pay_card
     */
    add_filter( 'woocommerce_payment_gateways', 'tmd_pos_pay_gateway_card' );
    function tmd_pos_pay_gateway_card( $tmdpos_pay_card ) {
        $tmdpos_pay_card[] = 'TMD_Pos_Payment_Gateway_Card'; 
        return $tmdpos_pay_card;
    }
}
#add_action('init', 'tmd_pos_payment_gateway_method_cash');
function tmd_pos_payment_gateway_method_cash(){

    class TMD_Pos_Payment_Gateway_Cash extends WC_Payment_Gateway {

        /**
         * Constructor for the tmd pos pay gateway.
         */
        public function __construct() {
            
    	    $this->id           = 'cash';
		    $this->title        = esc_html( 'Cash', 'tmdpos' );
		    $this->description  = '';
		    $this->icon         = apply_filters( 'woocommerce_tmd_pos_card_icon', '' );
            $this->has_fields   = true;

            // Actions
            add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        }
    }

    /**
     * Tmd pos payment methode
     *
     * @package tmd_pos_pay
     * @return $tmdpos_pay_cash
     */
    add_filter( 'woocommerce_payment_gateways', 'tmd_pos_pay_gateway_cash' );
    function tmd_pos_pay_gateway_cash( $tmdpos_pay_cash ) {
        $tmdpos_pay_cash[] = 'TMD_Pos_Payment_Gateway_Cash'; 
        return $tmdpos_pay_cash;
    }       
}