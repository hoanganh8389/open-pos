(function ($) {
    "use strict";

    function formatCurrency(amount) {
        return new Intl.NumberFormat('vi-VN').format(amount);
    }

    $(document).on('click', '.pos_add_ro_cart', function (e) {
        e.preventDefault();
        var product_id = $(this).attr('data-rel');
        var currency   = $(this).attr('currency');
        var data_new   = $(this).attr('data-new');
        var parent_id  = $(this).data('varparentid');

        if ($(this).find('.item_added_indicator').length === 0) {
            $(this).find('img').before('<div class="item_added_indicator" id="item_added_indicator'+product_id+'"><i class="fa fa-check-circle" aria-hidden="true"></i></div>');
        }
        if (parent_id && $('.pos-add-prod'+parent_id).find('.item_added_indicator').length === 0) {
            $('.pos-add-prod'+parent_id).find('img').before('<div class="item_added_indicator" id="item_added_indicator'+product_id+'"><i class="fa fa-check-circle" aria-hidden="true"></i></div>');
        }

        /*condition to load cart page when cart page have order paid data*/
        if (data_new != '') {
            $('.pos_add_ro_cart').attr({ 'data-new': '' });
        }
        /*condition to load cart page when cart page have order paid data end*/
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            data: {
                product_id: product_id,
                currency: currency,
                action: "tmd_pos_varaiation_filter",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                console.log(json);
                $("#tmd-pos-progress-bar").hide();
                $('.table-responsive').animate({ scrollTop: 9999 }, 'slow');
                if (parent_id) {
                    $('#tmd_pop_modal' + parent_id).fadeOut();
                }
                loadcart();
                pos_cart_checkout();
            }
        });
    });

    $(document).on('click', '.tmd_add_non_catelog', function () {
        var name  = $('.tmdpos_non_catlg_name').val();
        var sku   = $('.tmdpos_non_catlg_sku').val();
        var price = $('.tmdpos_non_catlg_price').val();
        var qty   = $('.tmdpos_non_catlg_qty').val();
        var msg   = 'Enter Product Name, Price and Qty.';
        if (name === '' || price === '' || qty === '') {
            $('.tmd_error_message_for_non_catelog').text(msg);
        }
        else {
            $('.tmd_error_message_for_non_catelog').text('');
            /*condition to load cart page when cart page have order paid data end*/
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                data: {
                    name: name,
                    sku: sku,
                    price: price,
                    qty: qty,
                    action: "tmd_pos_add_non_catelog",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },
                success: function (json) {
                    $("#tmd-pos-progress-bar").hide();
                    $(".tmd_pos_non_catelog_modal").hide();
                    $('.table-responsive').animate({ scrollTop: 9999 }, 'slow');
                    loadcart();
                    pos_cart_checkout();
                },
            });
        }
    });

    /* get session data*/
    function loadcart() {

        var row = 0;
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            dataType: "html",
            data: {
                action: "tmd_pos_cart_session",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                if (json != '') {
                    $('.poschangeoverTable tbody').html(json);
                    $("#tmd-pos-progress-bar").hide();
                }
                else {
                    $('.poschangeoverTable tbody').html('');
                    $("#tmd-pos-progress-bar").hide();
                }
            }
        });
    }

    /*remove cart items*/
    $(document).on('click', '.tmdpos_remove', function (e) {
        e.preventDefault();
        var remove_id = $(this).attr('data-rel-r');
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: "html",
            data: {
                remove_id: remove_id,
                action: "tmd_pos_remove_cart_items",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },

            success: function (html) {
                loadcart();
                pos_cart_checkout();
                $("#tmd-pos-progress-bar").hide();
                $('#item_added_indicator'+remove_id).remove();
            },
        });
    });
    /*remove cart items end*/

    /*CLEAR cart items*/
    $(document).on('click', '.tmd_pos_clearcart', function (e) {
        e.preventDefault();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: "html",
            data: {
                action: "tmd_pos_clear_cart_items",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
				  $(".item_added_indicator").remove();
            },

            success: function (html) {
                loadcart();
                pos_cart_checkout();
                $('.pos_inline_total').val('');
                $("#tmd-pos-progress-bar").hide();
              
            },
        });
    });
    /*CLEAR cart items end*/

    /*update cart inline price*/
    $(document).on('input', '.qty', function (e) {

        var cart_id = $(this).attr('data-rel-q');
        var inputval = $(this).val();
        e.preventDefault();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            data: {
                cart_id: cart_id,
                inputval: inputval,
                action: "update_cart",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                loadcart();
                pos_cart_checkout();
                $("#tmd-pos-progress-bar").hide();
            },

        });

    });

    /*update cart inline price*/
    pos_cart_checkout();
    /*tmd pos cart checkout*/
    function pos_cart_checkout() {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'POST',
            data: {
                action: "pos_cart_checkout",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },

            success: function (json) {
                var subtotal = json['subtotal'];
                var total_tax = json['total_tax'];
                var total = json['total'];
                var currency = json['currency'];

                if (subtotal === undefined || subtotal === null || subtotal === '') {

                    $(".pos_inline_Sub_totalSpan").html('');
                    $(".pos_inline_tax_totalSpan").html('');
                    $(".pos_inline_totalSpan").html('');
                    $(".pos_inline_Sub_totalSpan").attr({ 'cart_subtotal': '' });

                } else {

                    $(".pos_inline_Sub_totalSpan").html(currency + parseFloat(subtotal).toFixed(2));
                    $(".pos_inline_Sub_totalSpan").attr({ 'cart_subtotal': parseFloat(subtotal).toFixed(2) });
                    $(".pos_inline_tax_totalSpan").html(currency + parseFloat(total_tax).toFixed(2));
                    $(".pos_inline_tax_totalinput").val(parseFloat(total_tax).toFixed(2));
                    $(".pos_inline_totalSpan").html(currency + parseFloat(total).toFixed(2));
                    $('.pos_inline_total').val(parseFloat(total).toFixed(2));

                }

                $("#tmd-pos-progress-bar").hide();

                /*coupon data*/
                if (json['tmd_coupon'] != null) {
                    $('.tmd_coupon_span').html(json['tmd_coupon']);
                } else {
                    $('.tmd_coupon_span').html('');
                }
                /*coupon data end*/
            },
        });
    }

    /*tmd pos cart checkout end*/

    /*tmd pos coupon code strat */
    $(document).on('click', '.tmd_apply_coupon', function () {
        var coupon_code = $('.tmd_coupon_input').val();
        var cart_subtotal = $('.pos_inline_Sub_totalSpan').attr('cart_subtotal');
        var cart_tax = $('.pos_inline_tax_totalinput').val();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: 'json',
            data: {
                coupon_code: coupon_code,
                cart_subtotal: cart_subtotal,
                cart_tax: cart_tax,
                action: "tmd_apply_coupon",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();
                if (json['message1'] != undefined) {
                    $('.tmd_error_message_for_coupon').html(json['message1']);
                }
                if (json['message2'] != undefined) {
                    $('.tmd_error_message_for_coupon').html(json['message2']);
                }
                if (json['tmd_coupon']['data1'] != undefined) {
                    $('.tmd_coupon_span').html(json['tmd_coupon']['data1']);
                    $('.tmd_pos_coupon_model').hide();
                }
                if (json['tmd_coupon']['data2'] != undefined) {
                    $('.tmd_coupon_span').html(json['tmd_coupon']['data2']);
                    $('.tmd_pos_coupon_model').hide();
                }
                pos_cart_checkout(); /*trigger cart function*/
            },
        });
    });
    /*tmd pos coupon code strat end*/


    /*tmd pos hold order*/
    $(document).on('click', '.tmd_apply_hold', function () {
        var hold_note = $('.tmd_hold_input').val();
        if (hold_note != '') {
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                dataType: 'json',
                data: {
                    hold_note: hold_note,
                    action: "tmd_hold_order",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },
                success: function (json) {
                    $("#tmd-pos-progress-bar").hide();
                    loadcart(); /*after hold load cart*/
                    pos_cart_checkout(); /* after hold load checkout */
                    $('.ifmessage_present').html(json);
                    $('.tmd_error_message_for_hold').html('');
                    $('.hold_order_list_main').load(' .hold_order_list_main > * ');
                },
            });
        } else {
            var message = '<p><span style="color: red;">Please Enter Hold Order Reason.</span></p>';
            $('.tmd_error_message_for_hold').html(message);
        }
    });
    /*tmd pos hold order end*/


    /*tmd pos hold order*/
    $(document).on('click', '.hold_order_add_to_cart', function () {
        var hold_order_id = $(this).attr('data-hold-id');
        if (hold_order_id != '') {
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                dataType: 'json',
                data: {
                    hold_order_id: hold_order_id,
                    action: "tmd_hold_order_to_cart",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },
                success: function (json) {
                    $("#tmd-pos-progress-bar").hide();
                    loadcart(); /*after hold load cart*/
                    pos_cart_checkout(); /* after hold load checkout */
                    $('.tmd_pos_holdorder_list').hide(); /*hide after load cart*/
                    $('.hold_order_list_main').load(' .hold_order_list_main > * ');
                },
            });
        } else {
            var message = '<p style="margin-left: 35px;"><span style="color: red;">There is an error to cart this hold order.</span></p>';
            $('.for_message_div').html(message);
        }
    })
    /*tmd pos hold order end*/

    loadcart();
    /*scan filter product to trigger direct to cart*/

    /*remove space form search input*/
    $(document).on('paste', '#product_search_filter', function (e) {
        window.setTimeout(function () {
            var withoutSpaces = $("#product_search_filter").val();
            withoutSpaces = withoutSpaces.replace(/\s+/g, '');
            $("#product_search_filter").val(withoutSpaces);
        }, 1);
    });

    /*tmd pos product filter*/
    $(document).on('click', '.tmd_pos_search_icon', function () {
        var product_title = $('#product_search_filter').val();
        if (product_title !== '' && product_title !== undefined) {
            tmd_pos_product_filter_add(product_title);
        }
        else {
            $(".tmdpos_products").load(window.location.href + " .tmdpos_products");
        }
    });
    /*tmd pos product filter*/
    $(document).on('keypress', '#product_search_filter', function (e) {
        if (e.which == 13) {
            var product_title = $('#product_search_filter').val();

            if (product_title !== '' && product_title !== undefined) {
                tmd_pos_product_filter_add(product_title);
            }
            else {
                $(".tmdpos_products").load(window.location.href + " .tmdpos_products");
            }
        }
    });
    function tmd_pos_product_filter_add(product_title) {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'POST',
            dataType: 'html',
            data: {
                product_title: product_title,
                action: "tmd_pos_product_filter_by_name_sku",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('.tmdpos_products').html(html);
                $('#product_search_filter').select();

                var numItems = $('.tmd_post_cart_icon').length;
                if (numItems == '1') {
                    $('.tmd_post_cart_icon').trigger('click');
                }
            },
        });
    }
    /*tmd pos product filter end*/


    /*order now start*/

    $(document).on('click', '.pos_order_now', function () {

        var customer_name = $('input[name=biz_customer_name]').val();
        var customer_phone = $('input[name=biz_customer_phone]').val();
        var valid = true;

        if (customer_name.trim() === '') {
            $('.name_error').text('Vui lòng nhập họ và tên!');
            valid = false;
        } else {
            $('.name_error').text('');
        }

        if (customer_phone.trim() === '') {
            $('.phone_error').text('Vui lòng nhập số điện thoại!');
            valid = false;
        } else {
            var phoneRegex = /^[0-9]{10}$/;
            if (!phoneRegex.test(customer_phone)) {
                $('.phone_error').text('Số điện thoại không hợp lệ!');
                valid = false;
            } else {
                $('.phone_error').text('');
            }
        }

        if (!valid) {
            return;
        }

        if ($('select[name=shop_customer]').find('option:selected').text() == '---Select Customer---') {
            var shop_customer = $('input[name=tmd_pos_customer]').val();
        }
        else {
            shop_customer = $('select[name=shop_customer]').find('option:selected').text();
        }

        var payment_id = $('select[name=payment_method]').find('option:selected').attr('orderpaymode');

        var tmd_order_data = {};

        tmd_order_data['tmd_pos_customer'] = $('input[name=tmd_pos_customer]').val();
        tmd_order_data['shop_customer'] = $('select[name=shop_customer]').val();
        tmd_order_data['biz_customer_phone'] 	= $('input[name=biz_customer_phone]').val();
        tmd_order_data['biz_customer_email'] 		= $('input[name=biz_customer_email]').val();
        tmd_order_data['biz_customer_name'] = $('input[name=biz_customer_name]').val();
        tmd_order_data['biz_customer_address'] = $('input[name=biz_customer_address]').val();
        tmd_order_data['biz_customer_from'] = $('select[name=biz_customer_from]').val();
		tmd_order_data['payment_method'] = $('select[name=payment_method]').val();
        tmd_order_data['payment_id'] = payment_id;
        tmd_order_data['coupon_code'] = $(this).attr('coupon_code');
        tmd_order_data['coupon_amount'] = $(this).attr('data-amount');
        tmd_order_data['order_status'] = $('select[name=order_status]').val();
        tmd_order_data['_subtotal'] = $('.pos_inline_Sub_totalSpan ').attr('cart_subtotal');
        tmd_order_data['order_total'] = $('input[name=order_total]').val();
        tmd_order_data['shipping_cost'] = $('input[name=shipping_cost]').val();
        tmd_order_data['discount'] = $('input[name=discount]').val();
        tmd_order_data['paid_amount'] = $('input[name=paid_amount]').val();
        tmd_order_data['change'] = $('input[name=change]').val();
        tmd_order_data['order_note'] = $('textarea[name=order_note]').val();
        tmd_order_data['wt_ship_total'] = $('input[name=wt_ship_total]').val();
        tmd_order_data['wt_dis_total'] = $('input[name=wt_dis_total]').val();
        tmd_order_data['tax_total'] = $('input[name=tax_total]').val();
        tmd_order_data['cashier'] = $('input[name=tmd_pos_cashier]').val();
        tmd_order_data['cashier_id'] = $('input[name=tmd_pos_cashier_id]').val();
        tmd_order_data['existing_customer'] = shop_customer;
        tmd_order_data['tmd_change'] = $('input[name=tmd_change]').val();

        var existing_customer = $('select[name=shop_customer]').val();
        var coupon_code = $(this).attr('coupon_code');

        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "post",
            dataType: "json",
            data: {
                tmd_order_data: tmd_order_data,
                coupon_code: coupon_code,
                existing_customer: existing_customer,
                payment_id: payment_id,
                action: "tmd_pos_order_now",
            },
            beforeSend: function () {
                $('.tmd_data_loader').show(); /*Show loader when data load*/
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $('.tmd_data_loader').hide(); /*hide loader when data loaded*/
                $("#tmd-pos-progress-bar").hide();
                var pos_order_id = json['data'];
                var pos_order_status = json['status'];
                if(pos_order_status){
                    $(".tmdpos_products").load(window.location.href + " .pos-rightpart");
                }
                $('.pos_add_ro_cart').attr({ 'data-new': pos_order_id });
                $('.active_cart').attr({ 'data-new': pos_order_id });

                /*close order popup page*/
                $("#tmd_pos_checkout_pop").css({ "display": "none", });

                /*load cart after order success*/
                $(".poschangeoverTable").load(" .poschangeoverTable > *");
                $(".pos_inline_totalSpan").load(" .pos_inline_totalSpan > *");
                $("#tmd_pos_tax").load(" #tmd_pos_tax > *");

                /*pos total empty after order success to return cart validation*/
                $('input[name=pos_total]').val('');

                /*order success message with print btn and email*/
                var html = '';
                html += '<div class="tmd_order_success_message">';
                html += '<div class="meaage_container">';
                html += '<div class="messgae">Order Complete <p>Amount Paid:' + json['data_currency'] + tmd_order_data['wt_dis_total'] + '</p></div>';
                html += '</div>';
                html += '<div class="tmd_button">';
                html += '<button class="print_button" data-order="' + pos_order_id + '"><i class="fa fa-print" aria-hidden="true"></i> Print bằng máy tính</button>';
                html += '<a href="/pos-screen-print/?order_id=' + pos_order_id + '" target="_blank" class="print_button_new" data-order="' + pos_order_id + '"><i class="fa fa-print" aria-hidden="true"></i> Print bằng Android hoặc iPad, iPhone</a>';
				html += '<a href="/checkout/order-received/' + pos_order_id + '/?key='+json['order_key']+'" class="print_button_new" style="background:#334862" target="_blank"><i class="fa fa-qrcode" aria-hidden="true"></i> Lấy mã QR & Kiểm tra thanh toán</a>';
                html += '</div>';
                html += '<button class="tmd_pos_new_order"> <i class="fa fa-reply" aria-hidden="true"></i>Create New Order</div>';
                html += '</div>';

                $('.tmd_pos_order_data').html(html);
                /*order success message with print btn and email end*/

                $(".tmd_pos_repost_list").load(' .tmd_pos_repost_list > * '); /*after order complete reload sale report list*/
                $(".tmd_pos_order_list").load(' .tmd_pos_order_list > * '); /*after order complete reload order list*/
            },
        });
    });
    /*order now end*/


    /*category Filter*/
    $(document).on('click', '.product_cat', function (e) {
        e.preventDefault();
        var category_id = $(this).attr('data-cat');
        $('.product_cat').removeClass('current');
        $(this).addClass('current');
        if (category_id !== '' && category_id !== undefined) {
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                dataType: "html",
                data: {
                    category_id: category_id,
                    action: "tmd_filter_product_by_cat",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },

                success: function (html) {
                    $("#tmd-pos-progress-bar").hide();
                    $('.tmdpos_products').html(html);
                },
            });
        }
        else {
            $(".tmdpos_products").load(window.location.href + " .pos-rightpart");
        }
    });
    /*category Filter end*/

    /*add new customer*/
    $(document).on('click', '.cancel_new_customer', function () {
        $('.tmd_add_customer').html('');
    });

    $(document).on('click', '.add_new_customer', function () {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "GET",
            dataType: "json",
            data: {
                action: "tmd_get_country",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();

                var countries = json['countries'];
                var country_code = json['country_code'];

                /*add new customer form*/
                var html = '';

                html += '<tbody><tr>';
                html += '<th class="tmd_pos_th">Name&nbsp;<span style="color:red;">*</span></th>';
                html += '<td class="tmd_pos_td"><input type="text" name="customer_name" class="tmd_msg_n" value="" placeholder="Enter Name" /><span class="name_error" style="color:red;"></span></td></tr>';

                html += '<tr><th class="tmd_pos_th">Email&nbsp;<span style="color:red;">*</span></th>';
                html += '<td class="tmd_pos_td"><input class="tmd_msg_e" type="email" name="customer_email" value="" placeholder="Enter Email" /><span class="email_error" style="color:red;"></span></td></tr>';

                html += '<tr><th class="tmd_pos_th">Phone&nbsp;<span style="color:red;">*</span></th>';
                html += '<td class="tmd_pos_td"><input class="tmd_msg_p" type="number" name="customer_phone" value="" placeholder="Enter Phone Number" /><span class="phone_error" style="color:red;"></span></td></tr>';

                html += '<tr><th class="tmd_pos_th">Address</th>';
                html += '<td class="tmd_pos_td"><input type="text" placeholder="Enter Address" name="customer_address" value="" /></td></tr>';

                html += '<tr><th class="tmd_pos_th">Address 2</th>';
                html += '<td class="tmd_pos_td"><input type="text" placeholder="Enter Address 2" name="customer_address2" value="" /></td></tr>';

                html += '<tr><th class="tmd_pos_th">City</th>';
                html += '<td class="tmd_pos_td"><input type="text" placeholder="Enter City" name="customer_city" value="" /></td></tr>';

                html += '<tr><th class="tmd_pos_th">Postcode&nbsp;<span style="color:red;">*</span></th>';
                html += '<td class="tmd_pos_td"><input placeholder="Enter Postcode" type="number" name="customer_postcode" value="" /><span class="postcode_error" style="color:red;"></span></td></tr>';

                html += '<tr><th class="tmd_pos_th">Country</th>';
                html += '<td class="tmd_pos_td"><select name="customer_country" class="customer_select customer_select_country"><option value="null" disabled selected>---Select Country---</option>';

                for (var i = 0; i < countries.length; ++i) {
                    for (var i = 0; i < country_code.length; ++i) {

                        html += '<option value="' + country_code[i] + '" data-country="' + countries[i] + '">' + countries[i] + '</option>';
                    }
                }

                html += '</select></td></tr>';

                html += '<tr><th class="tmd_pos_th state_td">State</th>';
                html += '<td class="tmd_pos_td state_td"><select name="customer_state" class="customer_select customer_select_state"><option value="null" disabled selected>---Select State---</option></select></td></tr>';

                html += '<tr><td class=""><p class="tmd-pos-flex-center"><button class="button button-primary save_new_customer tmdpos-save">Save</button>&nbsp;&nbsp;&nbsp;';
                html += '<button class="button cancel_new_customer tmdpos-cancel">Cancel</button></p></td></tr>';

                html += '</tbody>';
                $('.tmd_add_customer').html(html);
            },
        });
    });

    $(document).ready(function () {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "GET",
            dataType: "json",
            data: {
                action: "tmd_get_country",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();

                var countries = json['countries'];
                var country_code = json['country_code'];

                /*add new customer form*/
                var html = '';
                html += '<div class="tmd_notice"></div>';
                html += '<h2>Thêm mới Khách hàng</h2>';
                html += '<table>';
                html += '<tbody>';

                html += '<tr><td><input type="text" name="customer_name" class="tmd_msg_n" placeholder="Nhập tên" /><span class="name_error" style="color:red;"></span></td></tr>';

                
                html += '<tr><td><input type="number" name="customer_phone" class="tmd_msg_p" placeholder="Nhập sdt" /><span class="phone_error" style="color:red;"></span></td></tr>';

                html += '<tr><td><input type="email" name="customer_email" class="tmd_msg_e" placeholder="Nhập email" /><span class="email_error" style="color:red;"></span></td></tr>';

				html += '<tr><td><input type="text" name="customer_address" placeholder="Nhập địa chỉ giao hàng 1" /></td></tr>';

                html += '<tr><td><input type="text" name="customer_address2" placeholder="Nhập địa chỉ giao hàng 2" /></td></tr>';

                html += '<tr><td><input type="text" name="customer_city" placeholder="Nhập thành phố" /></td></tr>';

                /*html += '<tr><td><input type="number" name="customer_postcode" placeholder="Enter Postcode"  /><span class="postcode_error" style="color:red;"></span></td></tr>';*/

                /*html += '<tr><td><select name="customer_country" class="customer_select customer_select_country">';
                html += '<option value="null" disabled selected>---Select Country---</option>';

                for (var i = 0; i < countries.length; ++i) {
                    for (var i = 0; i < country_code.length; ++i) {
                        html += '<option value="' + country_code[i] + '" data-country="' + countries[i] + '">' + countries[i] + '</option>';
                    }
                }
                html += '</select></td></tr>';

                html += '<tr><td class="tmd_pos_td state_td"><select name="customer_state" class="customer_select customer_select_state"><option value="null" disabled selected>---Select State---</option></select></td></tr>';*/

                html += '</tbody>';
                html += '</table>';

                html += '<button class="button save_new_customer"><i class="fa fa-user-plus" aria-hidden="true"></i>&nbsp;Save Customer</button>';
                $('#tmdpos-customer-right').html(html);
            },
        });

    });


    $(document).on('change', '.customer_select_country', function () {

        var country_code = $(this).val();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: "json",
            data: {
                country_code: country_code,
                action: "tmd_get_state",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();
                var state = json['country_state'];
                var state_code = json['country_state_code'];
                var option = '';
                if (state != undefined) {
                    for (var i = 0; i < state.length; ++i) {
                        for (var i = 0; i < state_code.length; ++i) {
                            option += '<option value="' + state_code[i] + '">' + state[i] + '</option>';
                        }
                    }
                    $('.customer_select_state').html(option);
                    $('.state_td').show();
                }
                else {
                    option += '<option value="null" disabled selected>---Select Country First---</option>';
                    $('.state_td').hide();
                }
            },
        });
    });


    /*save new customer data*/
    $(document).on('click', '.save_new_customer', function () {
        var error = true;
        var customer_name = $('.tmd_msg_n').val();
        var customer_id = $('input[name=customer_id]') ? $('input[name=customer_id]').val() : '';
        var customer_email = $('input[name=customer_email]').val();
        var customer_phone = $('input[name=customer_phone]').val();
        var customer_postcode = $('input[name=customer_postcode]').val();
        var customer_from = $('select[name=customer_from]').val();
        var customer_data = {};

        customer_data['name'] = customer_name;
        customer_data['id'] = customer_id;
        customer_data['email'] = customer_email;
        customer_data['phone'] = customer_phone;
        customer_data['from'] = customer_from;
        customer_data['address'] = $('input[name=customer_address]').val();
        customer_data['address2'] = $('input[name=customer_address2]').val();
        customer_data['city'] = $('input[name=customer_city]').val();
        customer_data['postcode'] = customer_postcode;
        customer_data['country'] = $('select[name=customer_country]').val();
        customer_data['state'] = $('select[name=customer_state]').val();

        /*email validation
        var regex = /^([a-zA-Z0-9_\.\-\+])+\@(([a-zA-Z0-9\-])+\.)+([a-zA-Z0-9]{2,4})+$/;

        if (!regex.test(customer_email)) {
            $('.email_error').html('Please Enter valid Email');
            $('.tmd_msg_e').css({ 'border': '1px solid red', });
            error = false;
        }
        else {
            $('.email_error').html('');
            $('.tmd_msg_e').css({ 'border': '1px solid #8c8f94', });
        }*/

        /*name*/
        if (customer_name == '') {
            $('.name_error').html('Please Enter Name');
            $('.tmd_msg_n').css({ 'border': '1px solid red', });
            error = false;
        }
        else {
            $('.name_error').html('');
            $('.tmd_msg_n').css({ 'border': '1px solid #8c8f94', });
        }
        /*phone*/
        if (customer_phone == '') {
            $('.phone_error').html('Please Enter Phone Number');
            $('.tmd_msg_p').css({ 'border': '1px solid red', });
            error = false;
        }
        else {
            $('.phone_error').html('');
            $('.tmd_msg_p').css({ 'border': '1px solid #8c8f94', });
        }

        /*postcode
        if (customer_postcode == '') {
            $('.postcode_error').html('Please Enter Postcode');
            $('input[name=customer_postcode]').css({ 'border': '1px solid red', });
            error = false;
        }
        else {
            $('.postcode_error').html('');
            $('input[name=customer_postcode]').css({ 'border': '1px solid #8c8f94', });
        }*/
        if (error != false) {
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                dataType: "json",
                data: {
                    customer_data: customer_data,
                    action: "tmd_save_customer_data",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },
                success: function (json) {
                    $("#tmd-pos-progress-bar").hide();
                    $('.tmd_notice').html(json); /*notice*/
                    $(".shop_customer_select ").load(" .shop_customer_select  > *"); /*load customer select*/
                    $('.tmd_add_customer').html('');/*after adding customer form close*/
                    $('.tmdpos-container-madal').hide();
                    $(".tmdpos-container-madal").load(" .tmdpos-container-madal  > *"); /*load customer select*/
                    $("#tmd_pos_customer_list").load(" #tmd_pos_customer_list  > *"); /*load customer select*/

                },
            });
					//location.reload();
        }

    });
    /*add new customer end*/

    /*tmd update order*/
    $(document).on('click', '.edit_order_details', function () {
        var order_id = $(this).attr('data-orderid');
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: "html",
            data: {
                order_id: order_id,
                action: "tmd_pos_update_order_form",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('.tmd_pos_order_update_container').html(html);
                $('.order_edit_main').show();
            },
        });

    });

    /*tmd update order end*/
    $(document).on('click', '.update_order', function () {
        var order_id = $('.update_order_id').val();
        var order_status = $('.up_order_status').val();
        var order_payment = $('.up_order_payment').val();
        var order_note = $('.up_order_note').val();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: 'json',
            data: {
                order_id: order_id,
                order_status: order_status,
                order_payment: order_payment,
                order_note: order_note,
                action: "tmd_pos_update_order",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();
                $("#tmd_pos_order_list").load(" #tmd_pos_order_list > *");
                $('.tmd_notice_update').html(json);
				location.reload();
                //$('.order_edit_main').hide();
            },
        });
    });

    

    /*checkout popup*/
    $(document).on('click', '#tmd_pos_checkout', function () {
        $(".order_status").load(" .order_status > *");
        $(".payment_select").load(" .payment_select > *");
        var OrderTotal = $('.pos_inline_totalSpan').text();
        var OrderTotalInp = $('.pos_inline_total').val();
        console.log(OrderTotalInp)
        var data_coupon = $('.tmd_coupon_type').attr('data-coupon');
        var data_amount = $('.tmd_coupon_value').attr('data-amount');
        var customer = $('.tmd-pos-selected-customer').val();

        $(".pos_order_now").attr({ 'coupon_code': data_coupon });
        $(".pos_order_now").attr({ 'data-amount': data_amount });

        if (OrderTotal !== '') {

            $.ajax({
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    $('.tmd_data_loader').show(); /*Show loader when data load*/
                    tmd__pos_progress_bar();
                    /*if customer is selected case to auto select customer*/
                    if (customer !== '' && customer !== undefined) {
                        $(".shop_customer option").each(function () {
                            $(this).removeAttr('selected');

                            if ($(this).val() == customer) {
                                $('#shop_guest').removeAttr('checked');
                                $('.shop_customer').val(customer).change();
                            }
                        });
                    }
                    else {
                        $('#shop_guest').prop('checked', true);
                        $('.shop_customer option').removeAttr('disabled', 'disabled');
                        $('.shop_customer').val(0).change();
                    }
                },
                success: function () {
                    $("#tmd-pos-progress-bar").hide();
                    $('.tmd_data_loader').hide(); /*Hide loader when data load*/
                    $('.checkout-main-div').show(); /*show checkout popup*/
                    $("#tmd_pos_checkout_pop").css({ "display": "flex" });
                    $('.order_now_total').val(formatCurrency(parseFloat(OrderTotalInp).toFixed(0)));
                    // $('.order_now_total').val(parseFloat(OrderTotalInp).toFixed(0));
                    // $('.paid_amount').val(parseFloat(OrderTotalInp).toFixed(2));
                    $('.paid_amount').val(formatCurrency(parseFloat(OrderTotalInp).toFixed(0)));
                    $(".paid_amount").attr({ "min": parseFloat(OrderTotalInp), });
                    $(".discount_total").attr({ "data-total": OrderTotalInp, });
                    $(".shipping_total").attr({ "data-total": parseFloat(OrderTotalInp) });
                    $(".wt_dis_total").val(parseFloat(OrderTotalInp).toFixed(2));
                    shipping();/*trigger shipping function*/
                    discount();/*trigger shipping discount*/
                },
            });
        }
        else {
            alert('Cart Is Empty');
        }
    });

    $(document).on('click', '#dismiss-checkout', function () {
        jQuery("#tmd_pos_checkout_pop").css({
            "display": "none",
        });
    });
    /*checkout popup end*/
 $(document).on('click', '.tmdpos_refresh', function () {
	 location.reload();
	 
 });	
	

    /*tmd pos scan to add product stock */
    $(document).on('click', '.tmd_pos_barcode_icon', function (e) {
        var product_sku = $('.tmd_scan_product').val();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: 'html',
            data: {
                product_sku: product_sku,
                action: "tmd_pos_stock_in",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                // $('.tmd_stock_in_popup').css({ 'display': 'flex', });
                $('.stock_in_success_msg').hide();
                $('.tmd_stock_in_popup2').html(html); /*stock in popup*/
            },
        });
    });
    $(document).on('keypress', '.tmd_scan_product', function (e) {
        if (e.which == 13) { // the enter key code
            $('.tmd_pos_barcode_icon').trigger('click');
        }
    });
    /*tmd pos stock in product end*/

    /*on esc key to close (hide) all popup*/
    $(document).on('keydown', function (event) {
        if (event.key == "Escape") {
            $('.tmd_pos_coupon_model').hide();
            $('.tmd_pos_holdorder_list').hide();
            $('.tmdpos-container-madal').hide();
            $('#tmd_pos_checkout_pop').hide();
            $('.tmd_pos_hold_order_modal').hide();
            $('.tmd_pos_non_catelog_modal').hide();
            $('.tmd_stock_in_popup').hide();
        }
    });
    /*on esc key to close (hide) all popup END*/


    /* tmd pos update stock qty */
    $(document).on('click', '.tmd_stock_in_btn', function () {
        var product_id = $("input[name='product_id']").val();
        var product_qty = $("input[name='product_qty']").val();

        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: 'json',
            data: {
                product_id: product_id,
                product_qty: product_qty,
                action: "tmd_pos_stock_update",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();
                $('.stock_in_success_msg').show();
                $('.stock_in_success_msg').html(json);
                $('#tmd_product_list').load(" #tmd_product_list  > *");
				location.reload();
		    },
        });
    });
    /* tmd pos update stock qty end*/

    /*tmd pos load more product*/
    var count = 0;
    $(document).on('click', '.tmd_pos_load_more_btn', function () {
        count += 1;
        var load_more_pd = parseInt(count * '12');
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'POST',
            dataType: 'html',
            data: {
                load_more_pd: load_more_pd,
                action: "tmd_pos_load_more_product",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('.tmdpos_products').html(html);
            },
        });
    });
    /*tmd pos load more product end*/

    /*tmd pos user login*/
    $(document).on('click', '.tmd-pos-user-login-btn', function () {
        $('.tmd_danger_notice').hide();
        var udata = {
            'uname': $('input[name="pos_uname"]').val(),
            'upass': $('input[name="pos_upass"]').val(),
            'remember': $('input[name="pos_remember"]').val()
        }
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'post',
            dataType: 'json',
            data: {
                udata: udata,
                action: 'tmd_pos_user_login'
            },
            beforeSend: function () {
                $('body').css('cursor', 'progress');
            },
            success: function (json) {
                $('body').css('cursor', '');
                if (json.status === 'fail') {
                    $('.tmd-login-error-message').html(json.message);
                    $('.tmd_danger_notice').fadeIn(600);
                }
                else{
                    $('.tmd-login-error-message').html(json.message);
                    $('.tmd_success_notice').fadeIn(600);
                    setTimeout( function(){ 
                        location.reload();
                    }  , 2000 );
                }
            }
        });
    });


    /*tmd pos user login END*//*tmd pos user login*/
    $(document).on('click', '.tmd-pos-user-forget-btn', function () {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'post',
            dataType: 'html',
            data: {
                action: 'tmd_pos_pass_forget_html'
            },
            beforeSend: function () {
                $('body').css('cursor', 'progress');
            },
            success: function (json) {
                $('body').css('cursor', '');
                $('.form-holder-inner').html(json);
            },
            error:function(error){
                console.log(error)
            }
        });
    });
    /*tmd pos user login END*/

    /*tmd pos user login END*//*tmd pos user login*/
    $(document).on('click', '.tmd-pos-user-sendmail-btn', function () {
        var userName = $('input[name="pos_uname_email"]').val();
        $('.tmd_danger_notice').hide();
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'post',
            dataType: 'json',
            data: {
                user_login:userName,
                action: 'tmd_pos_custom_forgot_password'
            },
            beforeSend: function () {
                $('body').css('cursor', 'progress');
            },
            success: function (json) {
                $('body').css('cursor', '');
                if (json.status === 'fail') {
                    $('.tmd-login-error-message').html(json.message);
                    $('.tmd_danger_notice').fadeIn(600);
                }
                else{
                    $('.tmd-login-error-message').html(json.message);
                    $('.tmd_success_notice').fadeIn(600);
                    setTimeout( function(){ 
                        tmd_confirm_password();
                    }  , 2000 );
                }
            },
            error:function(error){
                console.log(error)
            }
        });

    function tmd_confirm_password() {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'post',
            dataType: 'html',
            data: {
                action: 'tmd_pos_new_pass_html'
            },
            beforeSend: function () {
                $('body').css('cursor', 'progress');
            },
            success: function (json) {
                $('body').css('cursor', '');
                $('.form-holder-inner').html(json);
            },
            error:function(error){
                console.log(error)
            }
        });
    }

    });/*tmd pos user login END*//*tmd pos user login*/
    $(document).on('click', '.tmd-pos-user-reset-pass-btn', function () {
        var resetCode    = $('input[name="pos_reset_code"]').val();
        var newPass      = $('input[name="pos_new_pass"]').val();
        var confNewPass  = $('input[name="pos_conf_new_pass"]').val();
        $('.tmd_danger_notice').hide();

        if (newPass === '' ) {
            $('.tmd-login-error-message').text('Please enter new password.');
            $('.tmd_danger_notice').fadeIn(600);
        }
        else if(newPass !== confNewPass){
            $('.tmd-login-error-message').text('Password does not match.');
            $('.tmd_danger_notice').fadeIn(600);
        }
        else{
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: 'post',
                dataType: 'json',
                data: {
                    reset_code: resetCode,
                    new_password: newPass,
                    action: 'tmd_pos_reset_password'
                },
                beforeSend: function () {
                    $('body').css('cursor', 'progress');
                },
                success: function (json) {
                    $('body').css('cursor', '');
                    if (json.status === 'fail') {
                        $('.tmd-login-error-message').html(json.message);
                        $('.tmd_danger_notice').fadeIn(600);
                    }
                    else{
                        $('.tmd-login-error-message').html(json.message);
                        $('.tmd_success_notice').fadeIn(600);
                        setTimeout( function(){ 
                            tmd_pos_load_login_form_html();
                        }  , 2000 );
                    }
                    
                },
                error:function(error){
                    console.log(error)
                }
            });
        }
    });

    $(document).on('click', '.tmd-pos-user-cancel-btn', function(){
        tmd_pos_load_login_form_html();
    });

    function tmd_pos_load_login_form_html() {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'post',
            dataType: 'html',
            data: {
                action: 'tmd_pos_load_login_form_html'
            },
            beforeSend: function () {
                $('body').css('cursor', 'progress');
            },
            success: function (json) {
                $('body').css('cursor', '');
                $('.form-holder-inner').html(json);
            },
            error:function(error){
                console.log(error)
            }
        });
    }


    $(document).on('keypress', '#lyout_product_search_filter', function (e) {
        if (e.which == 13) {
            var product_title = $('#lyout_product_search_filter').val();

            if (product_title !== '' && product_title !== undefined) {
                tmd_pos_product_filter_add_lyot2(product_title);
            }
            else {
                $(".product-inner-product-cnt").load(window.location.href + " .product-inner-product-cnt");
            }
        }
    });

    function tmd_pos_product_filter_add_lyot2(product_title) {
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: 'POST',
            dataType: 'html',
            data: {
                product_title: product_title,
                action: "tmd_pos_layout_two_product_filter_by_name_sku",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('.product-inner-product-cnt').html(html);
                $('#lyout_product_search_filter').select();

                var numItems = $('.tmd_post_cart_icon').length;
                if (numItems == '1') {
                    $('.tmd_post_cart_icon').trigger('click');
                }
            },
        });
    }
    /*layout two/three tmd pos product filter end*/


    /*tmd pos layout two/three product filter by category*/
    $(document).on('change', '.select-pos-category', function () {
        var category_id = $(this).val();
        if (category_id !== '' && category_id !== undefined) {
            $.ajax({
                url: tmd_ajax_url.ajax_url,
                type: "POST",
                dataType: "html",
                data: {
                    category_id: category_id,
                    action: "tmd_layout_two_product_filter_by_category",
                },
                beforeSend: function () {
                    $("#tmd-pos-progress-bar").show();
                    tmd__pos_progress_bar();
                },
                success: function (html) {
                    $("#tmd-pos-progress-bar").hide();
                    $('.product-inner-product-cnt').html(html);
                },
            });
        }
        else {
            $(".product-inner-product-cnt").load(window.location.href + " .product-inner-product-cnt");
        }
    });
    /*tmd pos layout two/three product filter by category END*/


    /*---------------------- tmd pos layout two/three load more --------------*/
    var count = 0;
    $(document).on('click', '.tmd_pos_lyt2_load_more_btn', function () {

        count += 1;
        var load_more_pd = parseInt(count * '10');
        $.ajax({

            url: tmd_ajax_url.ajax_url,
            type: 'POST',
            dataType: 'html',
            data: {
                load_more_pd: load_more_pd,
                action: "tmd_pos_layout_two_load_more",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('.product-inner-product-cnt').html(html);
            },
        });
    });
    /*------------------ tmd pos layout two/three load more END --------------*/


    /*--------------------------- layout two/three customer search ---------------------------*/
    $(document).on('input', '.tmd-lout2-cus-srch', function () {
        $('.tmd-pos-selected-customer').val('');
        $(".tmd-lout2-cus-srch").autocomplete({
            source: function (request, response) {
                $.ajax({
                    url: tmd_ajax_url.ajax_url,
                    type: "post",
                    data: {
                        request,
                        action: "tmd_pos_layout_two_customer_search"
                    },
                    success: function (data) {

                        if (data !== '' && data !== undefined) {
                            response($.map(data, function (el) {
                                return {
                                    label: el.name,
                                    value: el.id
                                };
                            }));
                        }
                    }
                });
            },
            select: function (event, ui) {
                this.value = ui.item.label;
                $(".tmd-pos-selected-customer").val(ui.item.value);
                event.preventDefault();
            }
        });

    });
    /*------------------------- layout two/three customer search END -------------------------*/

    /*--------------------- add new customer on layout two/three -----------------------------*/
    $(document).on('click', '.add-new-customer', function () {
        $('.tmdpos-container-madal').show();
    });
    /*------------------- add new customer on layout two/three END ---------------------------*/

    function tmd__pos_progress_bar() {
        var width = 1;
        var id = setInterval(frame, 20);
        function frame() {
            if (width >= 100) {
                clearInterval(id);
                var i = 0;
            } else {
                width++;
                $('#tmd-pos-progress-bar').css('width', width + '%');
            }
        }
    }
    $(document).ready(function () {
        $('#tmdpos-order-row').trigger('click');
    });

    $(document).on('click', '#tmdpos-order-row', function () {
        var order_id = $(this).data('id');

        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: 'html',
            data: {
                order_id: order_id,
                action: "tmd_pos_order_detail",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
            },
            success: function (html) {
                $("#tmd-pos-progress-bar").hide();
                $('#tmdpos-order-right').html(html);

            },
        });
    });

    $(document).on('click', '#tmdpos-edit-customer', function () {
        var customer_id = $(this).data('id');
        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            dataType: "html",
            data: {
                id: customer_id,
                action: "tmdpos_get_customer_data",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                $("#tmd-pos-progress-bar").hide();
                $('#tmdpos-customer-right').html(json);
            },
        });
    });

}(jQuery));


/*print update order */
jQuery(document).on('click', '.print_order_details', function () {
    var order_id = jQuery(this).attr('data-orderid');

    jQuery.ajax({
        url: tmd_ajax_url.ajax_url,
        type: "POST",
        dataType: 'html',
        data: {
            order_id: order_id,
            action: "tmd_pos_order_print_from_list",
        },
        beforeSend: function () {
            jQuery("#tmd-pos-progress-bar").show();
        },
        success: function (html) {
            jQuery("#tmd-pos-progress-bar").hide();

            if (html == '<p class="print_order_message">Order Is Not Completed Please Complete Order First To Print Order Receipt.</p>') {
                jQuery('.error_to_print_order_receipt').show();
                jQuery('.tmd_print_error_message').html(html);
            }
            else {
               w = window.open();
                w.document.write(html);
                w.print();
                w.close(jQuery('.tmd_pos_order_print_div').hide()); 
            }
        },
    });
});

/*tmd pos order print after order success*/
jQuery(document).on('click', '.print_button', function () {
    var pos_order_id = jQuery(this).attr('data-order');
    jQuery.ajax({
        url: tmd_ajax_url.ajax_url,
        type: "POST",
        dataType: "html",
        data: {
            pos_order_id: pos_order_id,
            action: "tmd_pos_order_print",
        },
        beforeSend: function () {
            jQuery("#tmd-pos-progress-bar").show();
        },
        success: function (html) {
            jQuery("#tmd-pos-progress-bar").hide();

            if (html == '<p class="print_order_message">Order Is Not Completed Please Complete Order First To Print Order Receipt.</p>') {
                jQuery('.error_to_print_order_receipt').show();
                jQuery('.tmd_print_error_message').html(html);
            } else {
                jQuery('.tmd_order_invoice_print').html(html);/*invoice print page*/
                w = window.open();
                w.document.write(jQuery('.tmd_order_invoice_print').html());
                w.print();
				setTimeout(function (){
				   w.close();
				}, 2000);
               w.close(jQuery('.tmd_pos_order_print_div').hide());
			
            }
        },
    });
});


/*tmd pos order print after order success end*/

/*tmd pos print sale report*/
jQuery(document).on('click', '.print_sale_report', function () {
    jQuery.ajax({
        url: tmd_ajax_url.ajax_url,
        dataType: 'html',
        data: {
            action: "tmd_pos_sale_report_print",
        },
        beforeSend: function () {
            jQuery("#tmd-pos-progress-bar").show();
        },
        success: function (html) {
            jQuery("#tmd-pos-progress-bar").hide();
            jQuery('.tmd_pos_sale_report_main_div').html(html);
            var TableToPrint = document.getElementById('tmd_pos_sale_report_tbl');
            var htmlToPrint = '' +
                '<style type="text/css">' +
                'table th, table td {' +
                'padding: 5px; ' +
                '}' +
                ' #tmd_pos_sale_report_tbl{padding: 4px; border: 1px solid; width:100%; border-collapse:collapse; font; font-size:12pt;}' +
                ' th{ border-bottom: solid black 1px; border-right: solid black 1px!important; }' +
                ' td{ border-bottom: solid black 1px; border-right: solid black 1px!important; }' +
                ' td{ border-bottom: solid black 1px; border-right: solid black 1px!important; border-left: solid black 1px!important; }' +
                '</style>';
            htmlToPrint += TableToPrint.outerHTML;
            reportPage = window.open("");
            reportPage.document.write(htmlToPrint);
            reportPage.print();
            reportPage.close(jQuery('.tmd_pos_sale_report_main_div').hide());
        },
    });
});
/*tmd pos print sale report end*/