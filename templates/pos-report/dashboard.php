<?php
/**
 * this template for pos pos-report General 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$tmd_pos_wc_gateway       = new WC_Payment_Gateways();
$tmd_pos_payment_gateways = $tmd_pos_wc_gateway->payment_gateways();
$datas 					  = tmdpos_get_order_total_by_payment_type();

$title = []; 
$total = []; 
if( ! empty( $datas ) ){
	foreach ( $datas as $data ){
		$title[] 	= html_entity_decode( "'".tmdpos_get_order_payment_title( $data['id'] )."'" );
		$total[] 	= html_entity_decode( "'".$data['total']."'" );
	}
}
$payment_title = implode(', ', $title);
$payment_total = implode(', ', $total);


$users = get_users( [ 'role__in' => [ 'administrator', 'tmd_pos_user'] ] );	
$cashiers = [];
$u_total  = [];
if( is_array( $users ) ){
    foreach( $users as $user ){
        if( $user->ID ){
            $orders = tmdpos_get_order_by_chasier( $user->ID );
        	foreach( $orders as $key => $order ){
        		if (!empty($orders['cashier'])) {
        			$orders_total = !empty( $orders['total'] )?$orders['total']  : "" ;
	        		$cashiers[] = html_entity_decode( "'".$orders['cashier']."'" );
					$u_total[] 	= html_entity_decode( "'".$orders['total']."'" );
        		}
        	}
        }
    }
}
$user_title = implode(', ', array_unique( $cashiers ));
$user_total = implode(', ', array_unique( $u_total ));

?>
<div class="wrap">
	<h2><?php echo esc_html( $GLOBALS['title'] ); ?></h2>
	<div id="tmd-pos-report-container">
		<div class="tmdpos-pos-report-chart">
			
			<div class="tmd-pos-flex">

				<section id="tmd-pso-report-section-left">
					<div class="tmd-pos-sale-report"><canvas id="tmd-pos-report"></canvas></div><br />
					<h2><?php esc_html_e('Payment Method Report', 'tmdpos' ); ?></h2>
				</section>

				<section id="tmd-pso-report-section-right">
					<div class="tmd-pos-sale-report"><canvas id="tmd-pos-cashier-report"></canvas></div><br />
					<h2><?php esc_html_e('Pos Users Report', 'tmdpos' ); ?></h2>
				</section>
			</div>
			
			<div class="tmd-pos-lst-last-order">
				<br />
				<h2><?php esc_html_e( 'Recent Sales', 'tmdpos' ); ?></h2>
				<br />
				<table>
					<tbody>
						<tr>
							<th>#<?php esc_html_e( 'Invoice No', 'tmdpos' ); ?></th>
							<th><?php esc_html_e( 'Customer Name', 'tmdpos' ); ?></th>
							<th><?php esc_html_e( 'Cashiers Name', 'tmdpos' ); ?></th>
							<th><?php esc_html_e( 'Quantity', 'tmdpos' ); ?></th>
							<th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
						</tr>
						
						<?php 
							$orders = tmdpos_get_recent_sale(); 
							if( !empty( $orders ) ){
								foreach( $orders as $order ){
									$order_details  = json_decode( $order->order_value );
									$wc_order 		= wc_get_order( $order->order_meta );
									$order_data   	= $wc_order->get_data();
									$order_items   	= $wc_order->get_items();
								    $qty    		= 0;
								    foreach( $order_items as $items ):
										$qty    += $items['quantity'];        
								    endforeach;

								    $cashiers_name = !empty( get_user_by( 'id', $order_details->cashier_id )->display_name ) ? get_user_by( 'id', $order_details->cashier_id )->display_name : 'error';
								    $customer_name  = !empty(get_user_by( 'id', $order_data['customer_id'] )->display_name)? get_user_by( 'id', $order_data['customer_id'] )->display_name : "";

									?>
										<tr>
											<td><a target="_blank" href="<?php echo esc_url( admin_url('post.php?post='.absint( $order->order_meta ).'&action=edit') ) ?>"><b><?php echo esc_html('#'.$order->order_meta ); ?><b></a></td>
											<td><?php echo esc_html( $customer_name ); ?></td>
											<td><?php echo esc_html( $cashiers_name ); ?></td>
											<td><?php echo absint( $qty ); ?></td>
											<td><?php echo html_entity_decode( wc_price( $wc_order->get_total() ) ); ?></td>
										</tr>
									<?php
								}
							}
						?>
					</tbody>
				</table>
			</div>
		</div>
		<script>
			jQuery( function( $ ) {

		    	$(document).ready( function() {
		    		"use stict"
		        	/*payment sale report graph*/
		        	const tmd_ctx = document.getElementById('tmd-pos-report');
		        	const data = new Chart(tmd_ctx, {
		                  	type: 'pie',
		                  	data: {
		                      	labels: [<?php echo $payment_title; ?>],
		                      	datasets: [{
			                        label: 'Payment Report',
			                        data: [<?php echo $payment_total; ?>],
			                        backgroundColor: [
			                          	'#ff6513',
			                          	'#88a609',
			                          	'#0fc39b',
			                          	'#810fdd',
			                          	'#ea0339',
			                          	'#1613df',
			                          	'#75dd16',
			                        ],
			                        hoverOffset: 4
			                    }]
		                    },
		                options: {
		                    scales: {
		                        y: {
		                            beginAtZero: true
		                        }
		                    }
		                }
		            });

		        	/*user sale report graph*/
		        	const tmd_c = document.getElementById('tmd-pos-cashier-report');
		        	const uData = new Chart(tmd_c, {
		              	type: 'pie',
		              	data: {
		                  	labels: [<?php echo $user_title; ?>],
		                  	datasets: [{
			            		label: 'Cashier Report',
			                    data: [<?php echo $user_total; ?>],
			                    backgroundColor: [
			                        '#0aa074',
			                        '#8728d5',
			                        '#75dd16',
			                        '#135e96',
			                        '#6aa000',
			                        '#ffb500',
			                        '#1613df',
			                        '#05d1db',
			                        '#d50fed',
			                        '#ed0f0f',
			                        '#d5ed0f',
			                    ],
			                    hoverOffset: 4
		                  	}]
		                },
		                options: {
		                    scales: {
		                        y: {
		                            beginAtZero: true
		                        }
		                    }
		                }
		            });
		    	});
			});
		</script>
	</div>
</div>