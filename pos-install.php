<?php
/**
 * biz tmd pos install tables
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;

$charset_collate    = $wpdb->get_charset_collate();
$tmd_pos_version    = defined( 'TMD_POS_PLUGIN_VERSION' ) ? TMD_POS_PLUGIN_VERSION : '1.0.1';
$tmd_pos_pay        = defined( 'TMDPOS_POS_TABLE' ) ? TMDPOS_POS_TABLE : "{$wpdb->prefix}tmd_pos";
$tmd_pos_order      = defined( 'TMDPOS_POS_ORDER' ) ? TMDPOS_POS_ORDER : "{$wpdb->prefix}tmd_pos_order";
$tmd_pos_order_products = defined( 'TMDPOS_POS_ORDER_PRODUCTS' ) ? TMDPOS_POS_ORDER_PRODUCTS : "{$wpdb->prefix}tmd_pos_order_products";
$tmd_pos_option     = defined( 'TMDPOS_POS_OPTION' ) ? TMDPOS_POS_OPTION : "{$wpdb->prefix}tmd_pos_option";
$tmd_pos_customer   = defined( 'TMDPOS_POS_CUSTOMER' ) ? TMDPOS_POS_CUSTOMER : "{$wpdb->prefix}tmd_pos_customers";

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

// POS settings/options table
dbDelta(
	"CREATE TABLE IF NOT EXISTS {$tmd_pos_pay} (
		`tmd_option_id` bigint(20) NOT NULL AUTO_INCREMENT,
		`tmd_option` varchar(200) NOT NULL,
		`tmd_option_value` longtext NOT NULL,
		PRIMARY KEY (`tmd_option_id`)
	) {$charset_collate}"
);

// POS orders table
dbDelta(
	"CREATE TABLE IF NOT EXISTS {$tmd_pos_order} (
		`tmd_order_id` bigint(20) NOT NULL AUTO_INCREMENT,
		`customer_id` bigint(20) NOT NULL,
		`order_meta` varchar(200) NOT NULL,
		`order_value` longtext NOT NULL,
		`order_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (`tmd_order_id`)
	) {$charset_collate}"
);

// POS customers table
dbDelta(
	"CREATE TABLE IF NOT EXISTS {$tmd_pos_customer} (
		`customer_id` bigint(20) NOT NULL AUTO_INCREMENT,
		`customer_name` varchar(200),
		`customer_phone` varchar(20),
		`customer_address_1` varchar(255),
		`customer_address_2` varchar(255),
		`customer_from` varchar(55),
		`customer_email` varchar(255),
		`order_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (`customer_id`)
	) {$charset_collate}"
);

// POS options blob table
dbDelta(
	"CREATE TABLE IF NOT EXISTS {$tmd_pos_option} (
		`tmd_option_id` bigint(20) NOT NULL AUTO_INCREMENT,
		`option_value` longtext NOT NULL,
		PRIMARY KEY (`tmd_option_id`)
	) {$charset_collate}"
);

// POS order line items
dbDelta(
	"CREATE TABLE IF NOT EXISTS {$tmd_pos_order_products} (
		`id` bigint(20) NOT NULL AUTO_INCREMENT,
		`order_id` bigint(20) NOT NULL,
		`product_id` bigint(20) NOT NULL,
		`product_name` varchar(200) NOT NULL,
		`product_qty` varchar(200) NOT NULL,
		`product_cost` varchar(200) NOT NULL,
		`product_tax` varchar(255) NOT NULL,
		`currency` varchar(200) NOT NULL,
		`order_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (`id`)
	) {$charset_collate}"
);

// Track schema version for future migrations
update_option( 'tmdpos_db_version', $tmd_pos_version );