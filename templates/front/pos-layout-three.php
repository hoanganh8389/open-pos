<?php
/**
 * this template for pos layout three
 * 
 * @package Poson-woocommerce-point-of-sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;
?>
<div id="tmdpos-layout-two" class="<?php if( ! empty( $pos_layout ) && $pos_layout == 'layout_three' ){ echo esc_html( "tmd-pos-layout-three" ); } ?>">
<div id="pos-layout-three" class="tmdpos-global-holder">
	<!--- left part start here --->
	<div class="tmdpos-right-holder">
	    <div class="tmdpos-product-search">
		    <input type="search" id="lyout_product_search_filter" class="search-product" 
			placeholder="<?php  echo esc_html( "Search By Product Name And SKU (Press enter to search)" );?>" onkeypress="return event.keyCode != 13;" />

			<select class="select-pos-category">
				<option value=""><?php esc_html_e( 'Select Category', 'tmdpos' ); ?></option>
				<?php
	                $general_data       = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
	                $generalpotiondatas = !empty( $general_data->tmd_option_value ) ? json_decode( $general_data->tmd_option_value ) : '';
	                $tmd_pos_terms      = !empty( $generalpotiondatas->_pos_categories ) ? get_terms( 'product_cat', array( 'include' => implode(',' , $generalpotiondatas->_pos_categories ), ) ) : get_terms( 'product_cat' );

	                foreach ( $tmd_pos_terms as $tmd_product_cat ): 
	                	?>
	                		<option class="product_cat" value="<?php esc_attr_e( $tmd_product_cat->term_id );  ?>"><?php  esc_attr_e( $tmd_product_cat->name ); ?></option>
	            		<?php 
	            	endforeach; 
	            ?>
			</select>
		</div>
		<br/>

		<div class="pos-product-holder">
		    <div class="product-inner-product-cnt">
			    <ul class="product-inner-holder">
				    <?php 
					    while ( $tmdposloop->have_posts() ) : $tmdposloop->the_post();  

						    $_tmdpos_product            = wc_get_product( $tmdposloop->post->ID  ); 
						    $tmd_pos_product_varoiation = new WC_Product_Variable( $_tmdpos_product->get_id() );
						    $tmd_product_varoiation     = $tmd_pos_product_varoiation->get_available_variations();
						    $attributes                 = $_tmdpos_product->get_attributes();
						    $attributesdata             = $tmd_pos_product_varoiation->get_variation_attributes();
						    $attribute_keys             = array_keys( $attributesdata );/*product variable option*/
						    $_tmd_pos_pd_id             = $_tmdpos_product->get_id();/*get product stock status*/
						    $stock_status               = $_tmdpos_product->get_stock_status(); // get stock status
						    $stock_pd_qty               = $_tmdpos_product->get_stock_quantity(); // get stock status
						    $variations_id              = $_tmdpos_product->get_children();/*variation details*/
						    $product_description        = apply_filters( 'woocommerce_short_description', $tmdposloop->post->post_excerpt );
						    ?>
							    <li>
						            <?php 
						            	
						            	$class = $currency = $attr = $rel = '';
							            if( $stock_status == 'outofstock' ){
							            	$class = 'tmd_post_outof_icon';
							        	}
							        	else{ 

								            if( empty( $variations_id ) ) {
									            if( ! empty( $_tmdpos_product->get_price_html() ) ){
									            	$class 		=	'pos_add_ro_cart tmd_post_cart_icon'; 
									            	$currency	=	'currency = '.get_woocommerce_currency_symbol().'';
									            	$attr 		=	'data-new=""'; 
									            	$rel 		=	'data-rel='.$_tmd_pos_pd_id.'';
									            }
									            else{ 
									            	$class = 'tmd_post_cart_unable'; 
									            }
								            } 
								            else {
												$class = 'tmdpos_op_pd tmd_post_cart_icon';
												$attr  = 'tmd-pos-var-id='.$_tmdpos_product->get_id().'';
								            }
							            }
						            ?>
							        <div class="product-box-pos tmd_pos_pd_img <?php echo esc_attr( $class ); ?>" <?php echo esc_attr( $currency ).' '.esc_attr( $attr ).' '. esc_attr( $rel ); ?> >
							        
							            <img src="<?php if( has_post_thumbnail(  $_tmdpos_product->get_id()  ) ) { echo wp_get_attachment_url( get_post_thumbnail_id( $_tmdpos_product->get_id() ) ); } else { echo esc_url( $tmd_empty_img ); } ?>" alt="Image" title="<?php the_title(); ?>" />

							        </div>
							        <span class="top product_stock_qty"><?php echo esc_html( $stock_pd_qty ); ?></span>

							        <div class="pos-productholder">
							            <!-- The Modal -->
							            <div id="tmd_pop_modal<?php echo esc_attr( $_tmdpos_product->get_id() ); ?>" class="tmd_pop_option_pd">
							                <!-- Modal content -->
							                <div class="tmdpop-content tmdpos_option_div<?php echo esc_attr( $_tmd_pos_pd_id ); ?>">

							                   

							                    <div class="product_detail_option">
							                    	<div class="tmd_pos_pd_img">
							                    		<img class="tmd_pos_variation_img tmd_pos_variation_imgsz image_pos_product<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" src="<?php if( has_post_thumbnail(  $_tmdpos_product->get_id()  ) ) { echo wp_get_attachment_url( get_post_thumbnail_id( $_tmdpos_product->get_id() ) ); } else { echo  esc_url( $tmd_empty_img ); } ?>" alt="Image" title="<?php the_title(); ?>" />
							                    	</div>
							                    </div>

							                    <div class="tmd_pos_product_description">
							                        <div class="cartpopclose" tmd-pos-var-id-to-close="<?php echo esc_attr( $_tmdpos_product->get_id() ); ?>">&times;</div>

						                            <div class="product_description">
						                                <h2 class="name_pos_product<?php echo esc_attr( $_tmd_pos_pd_id ); ?>"><?php the_title(); ?></h2>
						                                <?php echo html_entity_decode( $product_description ); ?>
						                                <p class="variation_price price_pos_product<?php echo esc_attr( $_tmd_pos_pd_id ); ?>">
						                                	<?php echo $_tmdpos_product->get_price_html(); ?>	
						                                	<span style="display: none" class="currency_symbol get_woocommerce_currency_symbol<?php echo esc_attr( $_tmd_pos_pd_id ); ?>"><?php get_woocommerce_currency_symbol(); ?></span>
						                                </p>
						                            </div>

							                        <?php if(!empty($stockdatas) && $stockdatas->product_status == 'enable' ): ?>
							                            <span style="display: none;" class="stock_status<?php echo esc_attr( $_tmd_pos_pd_id ); ?>"></span>
							                        <?php endif; ?>

							                        <p style="display: none;" class="stock_qty<?php echo esc_attr( $_tmd_pos_pd_id ); ?>"></p>
							                        <p style="display: none;" class="vailiable_backorder<?php echo esc_attr( $_tmd_pos_pd_id ); ?>"></p>
							                        <div class="product_option">
							                            <?php 
			                                                if( count( $tmd_product_varoiation ) > 0 ){
			                                                    ?>
			                                                    <div class="product-variations-dropdown">
			                                                        <select onchange="tmd_pos_product_change_s('<?php echo esc_js( $_tmd_pos_pd_id) ?>')" class="product_option_null product_option<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" name="tmd_product_varoiation">
			                                                            <option value="null" disabled selected>---<?php esc_html_e( 'Choose an option', 'tmdpos' );  ?>---</option>
			                                                            <?php
			                                                                foreach( $tmd_product_varoiation as $variation ){
			                                                                    $option_value = array();

			                                                                    foreach( $variation['attributes'] as $attribute => $term_slug ){
			                                                                        $taxonomy = str_replace( 'attribute_', '', $attribute );
			                                                                        if(!empty(get_taxonomy( $taxonomy )->labels->singular_name)):
			                                                                            $attribute_name = get_taxonomy( $taxonomy )->labels->singular_name; // Attribute name
			                                                                            $term_name      = get_term_by( 'slug', $term_slug, $taxonomy )->name; // Attribute value term name
			                                                                            $variation_n    = wc_get_product($variation['variation_id']); //variation name
			                                                                            $variation_st   = new WC_Product_Variation( $variation['variation_id'] );
			                                                                            $variations_stock = $variation_st->get_stock_quantity(); /*stock qty*/
			                                                                            $option_value[]   = $attribute_name . ': '.$term_name;
			                                                                        endif;
			                                                                    }
			                                                                    $option_value = implode( ' , ', $option_value );
			                                                                    $backordered  = get_post_meta( $variation['variation_id'], '_backorders', true );
			                                                                    $stock_status = $variation['is_in_stock'] == 1 ? __( 'In Stock', 'tmdpos' ) : __( 'Out Of Stock', 'tmdpos' );
			                                                                    ?>
			                                                                    <option 
			                                                                        data-backodr="<?php echo esc_attr( $backordered ); ?>" 
			                                                                        data-status="<?php echo esc_attr( $stock_status ); ?>" 
			                                                                        data-currency="<?php echo esc_attr(get_woocommerce_currency_symbol()); ?>" 
			                                                                        data-sku="<?php echo esc_attr( $variation_n->get_sku() ); ?>" 
			                                                                        data-stqty="<?php echo esc_attr( $variations_stock ); ?>" 
			                                                                        data-name="<?php echo esc_attr( $variation_n->get_name() );?>"  
			                                                                        data-cost="<?php echo esc_attr( get_post_meta($variation['variation_id'], '_price', true) ); ?>"
			                                                                        data-img="<?php echo esc_url( $variation['image']['url'] ); ?>" 
			                                                                        value="<?php echo esc_attr( $variation['variation_id'] ); ?>"><?php echo esc_attr( $option_value ); ?>        
			                                                                    </option>
			                                                                    <?php
			                                                                }
			                                                            ?>
			                                                        </select>
			                                                    </div>
			                                                    <?php 
			                                                }

			                                                if( $_tmdpos_product->is_type( 'grouped' ) ):
			                                                    $children_pds  = $_tmdpos_product->get_children();
			                                                    if(!empty($children_pds)):
			                                                        ?>
			                                                            <table>
			                                                                <tbody>
			                                                                    <?php foreach( $children_pds as $children_pd): ?>
			                                                                        <tr>
			                                                                            <th><input type="radio" data-rel="<?php echo esc_attr( $children_pd ); ?>" class="grp_children_pd" value="<?php echo esc_attr( $children_pd ); ?>" name="child_product"></th>
			                                                                            <td><?php echo esc_attr( get_the_title( $children_pd ) ); ?></td>
			                                                                        </tr>
			                                                                    <?php endforeach; ?>
			                                                                </tbody>
			                                                            </table>
			                                                        <?php 
			                                                    endif; 
			                                                endif; 
			                                            ?>
							                        </div>
							                        <p style="color: red;" class="empty_product_select"></p>
							                        <div class="tmd_pos_cart_btn">        
							                            <button type="button" class="button option_add_to_cart">
							                                <span style="vertical-align: middle;" class="pos_add_ro_cart dashicons dashicons-cart active_cart" currency="<?php get_woocommerce_currency_symbol(); ?>" data-new=""></span>
							                            </button>
							                        </div>
							                    </div>
							                </div>
							            </div>
							            <div class="clear"></div>
							        </div>

							        <div class="prg-content-holder">
							            <div class="pos-p-title">
							                <h4> <?php echo esc_html( substr(get_the_title(), 0, 20) ); ?></h4>

							                <div class="pos-p-price">
							                    <?php echo $_tmdpos_product->get_price_html(); ?>
							                    <input type="hidden" name="product_p<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" value="<?php echo esc_attr( $_tmdpos_product->get_price() ); ?>" />
							                    <input type="hidden" name="product_id<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" value="<?php echo esc_attr( $_tmdpos_product->get_id() ); ?>" />
							                    <input type="hidden" name="product_sku<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" value="<?php echo esc_attr( $_tmdpos_product->get_sku() ); ?>" />
							                    <input type="hidden" name="product_name<?php echo esc_attr( $_tmd_pos_pd_id ); ?>" value="<?php the_title(); ?>">
							                    <input type="hidden" name="currency_symbol" value="<?php get_woocommerce_currency_symbol(); ?>">
							                </div>
							            </div>
							        </div>
							    </li>
						    <?php 
						endwhile; 
					?>
					<br />
					<div class="clear"></div>
					<!--- end product loop--->
				</ul>
			</div>

			<div class="tmd_pos_load_more_div"><a href="#"><button type="button" class="button tmd_pos_lyt2_load_more_btn"><?php esc_html_e( 'Load More', 'tmdpos' ); ?></button></a></div>
			<div class="clear"></div>
		</div>
	</div>
	<!-- left section End -->
	<!-- right section -->
	<div class="tmdpos-left-holder">
	  <button type="button" class="btn tmd_pos_add_non_catelog none-catalog"> <?php esc_html_e( 'Non Catalog', 'tmdpos' ); ?> </button> 
	    <!-- search input -->
		<div class="pos-search-product">

			
			<input type="text" class="pos-searchinput tmd-lout2-cus-srch" placeholder="<?php esc_html_e( 'Enter customer name/email to search', 'tmdpos' ); ?>" />
			<button type="button" class="btn btn-add add-new-customer"> <?php esc_html_e( 'Add', 'tmdpos' ); ?> </button> 
			
		</div>	
		<!-- search input END -->
		<div class="result-table-hoder tmd_pos_order_data">
			<table class="border-bottom">
	            <tbody>
	                <tr>
	                    <td width="75%"><a><?php echo esc_html( $current_user->display_name );  ?></a></td>
	                    
	                </tr>
	            </tbody>
	        </table>

			<table class="layout-tow-cart-header">
				<thead>
					<tr>
						<th class="product-title"><i class="fa fa-th-list" aria-hidden="true"></i> <?php esc_html_e( 'Product', 'tmdpos' ); ?></th>
						<th><i class="fa fa-dollar" aria-hidden="true"></i> <?php esc_html_e( 'Price', 'tmdpos' ); ?></th>
						<th><i class="fa fa-plus-square" aria-hidden="true"></i> <?php esc_html_e( 'Qty', 'tmdpos' ); ?></th>
						<th class=""><i class="fa fa-shopping-bag" aria-hidden="true"></i> <?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
						<th></th>
					</tr>
				</thead>
			</table>

		    <div class="table-responsive">
				<table class="table poschangeoverTable">
					<tbody></tbody>
		  		</table>
				<br/>

				<!------------------------------- table total ---------------------->
				<table class="table table-total">
					<tbody>
						<tr>
						    <th><?php esc_html_e( 'Subtotal', 'tmdpos' ); ?></th>
						    <th></th>
						    <th></th>
						    <th> <span class="pos_inline_Sub_totalSpan tax_rates tmd_float_rigth" cart_subtotal=""></span></th>
						    <th></th>
						</tr>

						<tr>
						    <th><?php esc_html_e( 'Tax', 'tmdpos' ); ?></th>
							<th></th>
							<th></th>
						    <th>
						    	<span class="pos_inline_tax_totalSpan tax_rates tmd_float_rigth"></span>
						    	<input type="hidden" class="pos_inline_tax_totalinput" name="tax_total" value="0.00">
							</th>
							<th></th>
						</tr>
						<tr>
							<td colspan="4" width="100%">
								<div class="Subtotal tmd_coupon_span"></div>
	            			</td>
						</tr>
						<tr>
						    <th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
							<th></th>
							<th></th>
						    <th>
						    	<span class="pos_inline_totalSpan tmd_float_rigth"></span>
						    	<input type="hidden" name="pos_total" value="" class="pos_inline_total">
							</th>
							<th></th>
						</tr>
					</tbody>	
				</table>
				<!---------------------------- table total END ----------------------->
			</div> 
			<!------------------------ tmd layout two left side End ---------------------->
            <br/>
			<!------------- bottom button END ------------->
			<div class="multiple-button">		
				<ul>
				   <li><button type="button" class="btn btn-coupon tmd_pos_apply_coupon"><?php esc_html_e( 'Coupon', 'tmdpos' ); ?></button></li>
				   <li><button type="button" class="product-btn-draft hold_order_list"><?php esc_html_e( 'Draft', 'tmdpos' ); ?></button></li>
				   <li><button type="button" id="tmd_pos_checkout" class="product-btn-payment"><?php esc_html_e( 'Pay', 'tmdpos' ); ?></button></li>
				   <li><button type="button" class="product-btn-card tmd_pos_hold_order"><?php esc_html_e( 'Hold', 'tmdpos' ); ?></button></li>
				   <li><button class="bg-light tmd_pos_clearcart cursor_pointer"><?php esc_html_e( 'Clear', 'tmdpos' ); ?></button></li> 
				</ul>
				<div class="clearfix"></div>
			</div>
			<!------------- bottom button ------------->
		</div>  
	</div>
	<!-- right section end -->	
</div>
</div>