<?php
/**
 * biz tmd pos install tables
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;
global $wpdb;

$charset_collate = $wpdb->get_charset_collate();
require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

$sql1 = "CREATE TABLE IF NOT EXISTS $tmd_pos_pay(
	`tmd_option_id` bigint(20) NOT NULL AUTO_INCREMENT,
	`tmd_option` varchar(200) NOT NULL,
	`tmd_option_value` longtext NOT NULL,
	PRIMARY KEY (`tmd_option_id`)
)$charset_collate";
dbDelta($sql1);

$sql2 = "CREATE TABLE IF NOT EXISTS $tmd_pos_order (
	`tmd_order_id` bigint(20) NOT NULL AUTO_INCREMENT,
	`customer_id` bigint(20) NOT NULL,
	`order_meta` varchar(200) NOT NULL,
	`order_value` longtext NOT NULL,
	`order_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	PRIMARY KEY (`tmd_order_id`)
)$charset_collate";
dbDelta($sql2);
$sql_alter = "ALTER TABLE `$tmd_pos_customer` ADD IF NOT EXISTS `customer_from` VARCHAR(50) NOT NULL AFTER `customer_email`;;";
$wpdb->query($sql_alter);
$sql3 = "

	CREATE TABLE IF NOT EXISTS $tmd_pos_customer (
	`customer_id` bigint(20) NOT NULL AUTO_INCREMENT,
	`customer_name` varchar(200),
	`customer_phone` varchar(20),
	`customer_address_1` varchar(255),
	`customer_address_2` varchar(255),
	`customer_from` varchar(55),
	`customer_email` varchar(255),
	`order_date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	PRIMARY KEY (`customer_id`)
)$charset_collate";
dbDelta($sql3);

$sql4 = "CREATE TABLE IF NOT EXISTS $tmd_pos_option (
	`tmd_option_id` bigint(20) NOT NULL AUTO_INCREMENT,
	`option_value` longtext NOT NULL,
	PRIMARY KEY (`tmd_option_id`)
)$charset_collate";
dbDelta($sql4);

$sql5 = "CREATE TABLE IF NOT EXISTS $tmd_pos_order_products (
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
)$charset_collate";
dbDelta($sql5);
add_option("my_db_version", $tmd_pos_version);