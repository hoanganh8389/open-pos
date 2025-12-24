jQuery(function ($) {
    "use strict";

    function formatCurrency(amount) {
        return new Intl.NumberFormat('vi-VN').format(amount);
    }
    /*button add to cart option product disable when data is not selected "size and color"*/
    $(document).ready(function () {
        $(".option_add_to_cart").prop('disabled', true);
        $(".pos_add_op_cart").css({
            "cursor": "wait",
            "pointer-events": "none"
        });
        $(".active_cart").removeClass("pos_add_ro_cart");

        $('.tmd_pos_prod_img_slug').change(function () {
            if ($(this).val() == null) {
                $(".option_add_to_cart").attr('disabled', 'disabled');
            }
            else {
                $(".option_add_to_cart").removeAttr('disabled');
                $(".pos_add_op_cart").css({
                    "cursor": "pointer",
                    "pointer-events": "unset"
                });
                $(".pos_add_dummuy_cart ").css({
                    "display": "none",
                });
            }
        });
        
        $('.owl-carousel').owlCarousel({
            items:8.9,
            margin:5,
		    loop:true,
            dots:false,
            nav:true,
            responsive:{
             0:{
                     items:3
                },
                600:{
                    items:4
                },
                1000:{
                    items:6
                },
				 1100:{
                    items:8.9
                }
            }
        })
        $(document).on('click', '.tmdpos-cart-inc-dec .minus', function(){
            var input = $(this).parent().find('input');
            var count = parseInt(input.val()) - 1;
            count = count < 1 ? 1 : count;
            input.val(count);
            $(input).trigger('input');
        });

        $(document).on('click', '.tmdpos-cart-inc-dec .plus', function(){
            var input = $(this).parent().find('input');
            input.val(parseInt(input.val()) + 1);
            $(input).trigger('input');
        });
    });

    /*tmd pos script*/
    $(document).on('click', '.tmdpos_op_pd', function (e) {
        var tmd_cart_pd_option_pd = $(this).attr('tmd-pos-var-id');
        $("#tmd_pop_modal" + tmd_cart_pd_option_pd).css("display", "block");
    });

    $(document).on('click', '.cartpopclose', function (e) {
        var tmd_cart_pd_option_pd_cs = $(this).attr('tmd-pos-var-id-to-close');
        $("#tmd_pop_modal" + tmd_cart_pd_option_pd_cs).css("display", "none");
        //add disable after close product option.
        $(".option_add_to_cart").prop('disabled', true);
        $(".active_cart").attr('data-rel', '');
        $(".active_cart").removeClass("pos_add_ro_cart");
        $(".pos_add_op_cart").css({ "cursor": "wait", "pointer-events": "unset" });
        $('.grp_children_pd').removeAttr("checked");
        $('select').prop('selectedIndex', 0);
    });



    /*tmd pos order list*/
    $(document).on('click', '.tmd_order_list_btn', function () {

        $(".tmd_pos_order_list_main").css({
            "display": "block",
            "height": "86%",
            "width": "79%",
            "position": "fixed",
            "z-index": "99",
            "padding": "20px",
            "top": "46px",
            "left": "18%",
            "background-color": "#ffffff",
            "overflow-x": "hidden",
            "transition": "0.8s",
            "overflow-y": "scroll",
        });

        $('.tmdpos-title-left').show(600);

        // close other page
        $('.tmd_pos_customer_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_product_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_report_list_main').css({ "width": "0", "left": "-100px", });

        /*active button*/
        $(".tmd_order_list_btn > span").html('&#187;');
        $(".tmd_order_list_btn > span").css({ "float": "right", "color": "#ffffff", });

        //deactive button
        $(".tmd_customer_list_btn > span").html('');
        $(".tmd_product_list_btn > span").html('');
        $(".tmd_pos_report_btn > span").html('');

    });

    /*close order list*/
    $(document).on('click', '.close_order_list', function () {
        $('.tmd_pos_order_list_main').css({ "width": "0", "left": "-100px", });
        $(".tmd_order_list_btn > span").html('&#171;');
        $('.tmdpos-title-left').hide();
    });


    $(document).on('click', '.tmd_customer_list_btn', function () {

        $(".tmd_pos_customer_list_main").css({
            "display": "block",
            "height": "86%",
            "width": "79%",
            "position": "fixed",
            "z-index": "99",
            "padding": "20px",
            "top": "46px",
            "left": "18%",
            "background-color": "#ffffff",
            "overflow-x": "hidden",
            "transition": "0.8s",
            "overflow-y": "scroll",
        });

        $('.tmdpos-title-left').show(600);

        // close other page
        $('.tmd_pos_order_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_product_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_report_list_main').css({ "width": "0", "left": "-100px", });

        /*active button*/
        $(".tmd_customer_list_btn > span").html('&#187;');
        $(".tmd_customer_list_btn > span").css({ "float": "right", "color": "#ffffff", });

        //deactive button
        $(".tmd_order_list_btn > span").html('');
        $(".tmd_product_list_btn > span").html('');
        $(".tmd_pos_report_btn > span").html('');
    });

    /*close customer list*/
    $(document).on('click', '.close_customer_list', function () {
        $('.tmd_pos_customer_list_main').css({ "width": "0", "left": "-100px", });
        $(".tmd_customer_list_btn > span").html('&#171;');
        $('.tmdpos-title-left').hide();
    });


    $(document).on('click', '.tmd_product_list_btn', function () {

        $(".tmd_pos_product_list_main").css({
            "display": "block",
            "height": "86%",
            "width": "79%",
            "position": "fixed",
            "z-index": "99",
            "padding": "20px",
            "top": "46px",
            "left": "18%",
            "background-color": "#ffffff",
            "overflow-x": "hidden",
            "transition": "0.8s",
            "overflow-y": "scroll",
        });
        $('.tmdpos-title-left').show(600);
        // close other page
        $('.tmd_pos_order_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_customer_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_report_list_main').css({ "width": "0", "left": "-100px", });

        /*active button*/
        $(".tmd_product_list_btn > span").html('&#187;');
        $(".tmd_product_list_btn > span").css({ "float": "right", "color": "#ffffff", });

        //deactive button
        $(".tmd_order_list_btn > span").html('');
        $(".tmd_customer_list_btn > span").html('');
        $(".tmd_pos_report_btn > span").html('');

    });

    /*close product list*/
    $(document).on('click', '.close_product_list', function () {
        $('.tmd_pos_product_list_main').css({ "width": "0", "left": "-100px", });
        $(".tmd_product_list_btn > span").html('&#171;');
        $('.tmdpos-title-left').hide();
    });



    /*sale report page*/
    $(document).on('click', '.tmd_pos_report_btn', function () {

        $(".tmd_pos_report_list_main").css({
            "display": "block",
            "height": "86%",
            "width": "79%",
            "position": "fixed",
            "z-index": "99",
            "padding": "20px",
            "top": "46px",
            "left": "18%",
            "background-color": "#ffffff",
            "overflow-x": "hidden",
            "transition": "0.8s",
            "overflow-y": "scroll",
        });

        $('.tmdpos-title-left').show(600);

        // close other page
        $('.tmd_pos_order_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_product_list_main').css({ "width": "0", "left": "-100px", });
        $('.tmd_pos_customer_list_main').css({ "width": "0", "left": "-100px", });

        /*active button*/
        $(".tmd_pos_report_btn > span").html('&#187;');
        $(".tmd_pos_report_btn > span").css({ "float": "right", "color": "#ffffff", });

        //deactive button
        $(".tmd_order_list_btn > span").html('');
        $(".tmd_customer_list_btn > span").html('');
        $(".tmd_product_list_btn > span").html('');
    });

    /*close sale report list*/
    $(document).on('click', '.close_repost_list ', function () {
        $('.tmd_pos_report_list_main').css({ "width": "0", "left": "-100px", });
        $(".tmd_pos_report_btn > span").html('&#171;');
        $('.tmdpos-title-left').hide();
    });
    /*sale report page end*/

    /*close order update form*/
    $(document).on('click', '.close_oder_update', function () {
		location.reload();
        $('.order_edit_main').hide();
		
    });

    /*success notice close*/
    $(document).on('click', '.success_notice_close', function () {
        $('.tmd_notice').hide();
    });
    $(document).on('click', '.danger_notice_close', function () {
        $('.tmd_danger_notice').fadeOut(800);
    });

    /*close message box in barcode inventory while generate barcode*/
    $(document).on('click', '.close_message', function () {
        var id = $(this).attr('data-id');
        $('.tmd_message' + id).hide();
    })

    $(document).on('change', '.grp_children_pd', function () {
        var grouped_chld_pd = $(this).attr('data-rel');
        $('.active_cart').addClass('pos_add_ro_cart');
        $('.active_cart').attr({ 'data-rel': grouped_chld_pd });
        $('.option_add_to_cart').prop("disabled", false);
    })

    $(document).on('click', '.layout_img', function () {
        $('.layout_img img').removeClass('pod_layout_active');
        $(this).find('img').addClass('pod_layout_active');
    });

    /*random color genrate*/
    function tmdPosRandomColor() {
        var letters = '0123456789ABCDEF';
        var color = '#';
        for (var i = 0; i < 6; i++) {
            color += letters[Math.floor(Math.random() * 16)];
        }
        return color;
    }
    /*random color genrate END*/

    /*set random color*/
    $(document).ready(function () {
        var myColors = ['#ff0071', '#ffa500', '#ff0010', '#18a003', '#281fff', '#0ec2ba', '#a201ff', '#9db613', '#FF6513'];
        $(".random-color").each(function () {
            var randomize = Math.floor(Math.random() * myColors.length);
            $(this).css("background-color", myColors[randomize]);
        });
    });
    /*set random color END*/

    $(document).ready(function () {
        $('.tmd-pos-user').DataTable();
        $('.dataTables_filter input').attr("placeholder", "Search...");
        $('.dataTables_length').hide();
        $('.dataTables_filter').css({ 'margin-bottom': '20px' });
    });

    var minDate, maxDate;

    // Custom filtering function which will search data in column four between two values
    $.fn.dataTable.ext.search.push(
        function (settings, data, dataIndex) {
            var min = minDate.val();
            var max = maxDate.val();
            var date = new Date(data[4]);

            if (
                (min === null && max === null) ||
                (min === null && date <= max) ||
                (min <= date && max === null) ||
                (min <= date && date <= max)
            ) {
                return true;
            }
            return false;
        }
    );

    $(document).ready(function () {
        // Create date inputs
        minDate = new DateTime($('.date-range-from'), {
            format: 'MMMM DD YYYY'
        });
        maxDate = new DateTime($('.date-range-to'), {
            format: 'MMMM DD YYYY'
        });

        var table = $('.tmd-pos-data-filter').DataTable({ "oLanguage": { "sSearch": "" }, });
        $('.dataTables_filter').find('input').attr("placeholder", "Search...");

        /*add date filter html*/
        var html = '<div class="tmd-pos-filter-container"><div class="tmd-pos-flex"><input type="texr" value="" class="date-range-from" placeholder="Select Date" autocomplete="off"><input type="texr" value="" class="date-range-to" placeholder="Select Date" autocomplete="off"></div></div>';
        $('#DataTables_Table_0_filter').append(html);
    });

    $(document).ready(function () {
        minDate = new DateTime($('.date-range-from'), {
            format: 'MMMM DD YYYY'
        });
        maxDate = new DateTime($('.date-range-to'), {
            format: 'MMMM DD YYYY'
        });

        var table = $('.tmd-pos-data-filter').DataTable();

        // Refilter the table
        $('.date-range-from, .date-range-to').on('change', function () {
            table.draw();
        });
    });

    //barcode generate script START
    $(document).ready(function () {
        function_name();
    });

    $(document).on('click input change', '.pos-barcode-inputs', function () {
        function_name();
    });

    function function_name() {
        var product_sku = $('input[name="product_sku"]').val();
        var layout = $('input[name="barcode_layout"]:checked').val() != undefined ? $('input[name="barcode_layout"]:checked').val() : 'CODE128';
        var label_number = $('input[name="label_number"]').val();
        var label_height = $('input[name="label_height"]').val();
        var label_width = $('input[name="label_width"]').val();
        var barcode_custome_text = $('input[name="barcode_custome_text"]').val();
        $('.barcode-custom-text').val(barcode_custome_text);
        var barcode_text = $('input[name="barcode_text"]:checked').val() != undefined ? $('input[name="barcode_text"]:checked').val() : product_sku;
        var text_position = $('input[name="text-position"]:checked').val() != undefined ? $('input[name="text-position"]:checked').val() : 'bottom';
        var font_option = $('select[name="font_option"]').val();
        var text_align = $('select[name="text_align"]').val();
        var text_margin = $('input[name="text_margin"]').val();
        var font_size = $('input[name="font_size"]').val();
        var html = "";
        for (var i = 0; i < label_number; i++) {
            html += '<svg id="barcode"></svg>'
        }
        $('.pos-barcode-div').html(html);
        JsBarcode("#barcode", product_sku, {
            format: layout,
            width: label_width,
            height: label_height,
            text: barcode_text,
            fontOptions: font_option,
            textAlign: text_align,
            textPosition: text_position,
            textMargin: text_margin,
            fontSize: font_size,
        });
    }

    $(document).on('input', '.paid_amount', function () {
        var paid_amount = $(this).val();
        var OrderTotal = $(this).attr("min");

        if (parseFloat(paid_amount) < parseFloat(OrderTotal)) {
            $(".pos_order_now").attr('disabled', 'disabled');
        }
        else {
            $(".pos_order_now").removeAttr('disabled', 'disabled');
        }
        var tmd_pos_change = parseFloat(paid_amount) - parseFloat(OrderTotal);
        // $('.tmd_change').val(parseFloat(tmd_pos_change).toFixed(0));
        $('.tmd_change').val(formatCurrency(parseFloat(tmd_pos_change).toFixed(0)));
        
    });

    /*new order to load order div*/
    $(document).on('click', '.tmd_pos_new_order', function () {
        $(".tmd_pos_order_data").load(" .tmd_pos_order_data > *");
		$(".item_added_indicator").remove();
		//location.reload();

    });
    /*new order to load order div end*/

    /*tmd pos back button*/
    $(document).on('click', '.tmd_back_button', function () {
        window.location.reload();
    });
    /*tmd pos back button end*/

    $(document).ready(function () {
        $('.tmd_pos_order_list').DataTable({ "oLanguage": { "sSearch": "" }, });
        $('#tmd_pos_order_list_filter input').attr("placeholder", "Search By Order  Id");

        $('#tmd_pos_customer_list').DataTable({ "oLanguage": { "sSearch": "" }, });
        $('#tmd_pos_customer_list_filter input').attr("placeholder", "Search By Name And Email");

        $('#tmd_product_list').DataTable({ "oLanguage": { "sSearch": "" }, });
        $('#tmd_product_list_filter input').attr("placeholder", "Search By Product Id And Name");

        /*tmd pos sale report csv, print and excel*/
        $('.tmd_pos_repost_list').DataTable({
            dom: 'Bfrtip',
            buttons: [
                'print',
                { extend: 'csv', text: 'Export', footer: true, className: 'tmdPosSaleReportExportButton' },
            ],
            "oLanguage": { "sSearch": "" },
        });

        $('#tmd_pos_repost_list_filter input').attr("placeholder", "Search...");
        $('#tmd_barcode_inventory_tbl').DataTable({ "oLanguage": { "sSearch": "" }, });
        $('#tmd_barcode_inventory_tbl_filter input').attr("placeholder", "Search...");
    });

    $(document).on('click', '.tmd_stock_in_close', function () {
        $('.tmd_stock_in_popup').css({ 'display': 'none', });
    })

    $(document).on('click', '.tmd_pos_apply_coupon', function () {

        var html = '';
        html += '<div class="tmd_coupon_model"><div class="tmd_error_message_for_coupon"></div><div class="pop_coupon_modal_close_div"><span>&#10006;</span></div>';
        html += '<table style="width:100%;">';
        html += '<tbody>';
        html += '<tr>';
        html += '<th>Apply Coupon</th>';
        html += '<td><input type="text" value="" class="tmd_coupon_input" placeholder="Enter coupon code" /></td>';
        html += '</tr>';
        html += '</tbody>';
        html += '</table>';
        html += '<p style="margin-bottom: 30px;"><button style="float: right;" class="button-primary tmd_apply_coupon">Apply</button></p>';
        html += '</div>';

        $('.tmd_pos_coupon_model').css('display', 'flex');
        $('.tmd_pos_coupon_model').html(html);

    })

    $(document).on('click', '.pop_coupon_modal_close_div', function () {
        $('.tmd_pos_coupon_model').hide();
    })

    $(document).on('click', '.tmd_pos_hold_order', function () {

        var html = '';
        html += '<div class="tmd_hold_model_main"><div class="tmd_error_message_for_hold"></div><div class="pop_hold_modal_close_div"><span>&#10006;</span></div>';
        html += '<div class="ifmessage_present"><table style="width:100%;">';
        html += '<tbody>';
        html += '<tr>';
        html += '<th>Hold Order</th>';
        html += '<td><input type="text" value="" class="tmd_hold_input" placeholder="Enter hold reason" /></td>';
        html += '</tr>';
        html += '</tbody>';
        html += '</table>';
        html += '<p style="margin-bottom: 30px;"><button style="float: right;" class="button-primary tmd_apply_hold"> || Hold</button></p></div>';
        html += '</div>';

        var order_pd_id = $('.textpad').attr('data-rel-q');
        $('.tmd_pos_hold_order_modal').css('display', 'flex');

        if (order_pd_id != undefined) {
            $('.tmd_pos_hold_order_modal').html(html);
        }
        else {
            var message = '';
            message += '<div class="tmd_hold_model_main"><div class="tmd_error_message_for_hold"></div><div class="pop_hold_modal_close_div"><span>&#10006;</span></div>';
            message += '<div class="ifmessage_present"><table style="width:100%;">';
            message += '<tbody>';
            message += '<tr>';
            message += '<th><p><span style="color:red; text-align: center;">Cart Is Empty !</span></P></th>';
            message += '</tr>';
            message += '</tbody>';
            message += '</table></div>';
            message += '</div>';
            $('.tmd_pos_hold_order_modal').html(message);
        }
    });

    $(document).on('click', '.pop_hold_modal_close_div', function () {
        $('.tmd_pos_hold_order_modal').hide();
    });

    $(document).on('click', '.tmd_apply_hold', function () {
        console.log($(this).attr('data-hold'))
    })

    $(document).on('click', '.hold_order_list', function () {
        $('.tmd_pos_holdorder_list').css('display', 'flex');
    });

    $(document).on('click', '.close_hold_order_list', function () {
        $('.tmd_pos_holdorder_list').hide();
    });

    $(document).on('click', '.close_tmd_print_error_dilog', function () {
		
        $('.error_to_print_order_receipt').hide();
    });

    $(document).on('click', '.tmd-fullscreen-button', function () {
        tmdPosGoFullScreen();
    })

    $(document).on('click', '.tmd_post_outof_icon', function () {
        showPosToast('warning', 'Hết hàng');
    });

    /*close add new customer modal*/
    $(document).on('click', '.tmd-modal-close', function () {
        $('.tmdpos-container-madal').hide();
        $(".tmdpos-container-madal").load(' .tmdpos-container-madal > * ');
    });
    /*close add new customer modal End*/

    /*close notice modal*/
    $(document).on('click', '.tmd-notice-close', function () {
        $('.tmdpos-container-notice-madal').hide();
        $(".tmdpos-container-notice-madal").load(' .tmdpos-container-notice-madal > * ');
    });
    /*close notice modal End*/

    // add non catelog product
    $(document).on('click', '.tmd_pos_add_non_catelog', function () {
        var html = '';
        html += '<div class="tmd_non_catelog_model_main"><div class="tmd_error_message_for_non_catelog"></div><div class="pop_non_catelog_modal_close_div"><span>&#10006;</span></div>';
        html += '<div class="ifmessage_present"><table style="width:100%;">';
        html += '<tbody>';

        html += '<tr>';
        html += '<th>Name:</th>';
        html += '<td><input type="text" class="tmdpos_non_catlg_name" placeholder="Enter Product Name" /></td>';
        html += '</tr>';

        html += '<tr>';
        html += '<th>SKU:</th>';
        html += '<td><input type="text" class="tmdpos_non_catlg_sku" placeholder="Enter Product SKU" /></td>';
        html += '</tr>';

        html += '<tr>';
        html += '<th>Price:</th>';
        html += '<td><input type="number" class="tmdpos_non_catlg_price" placeholder="Enter Product Price" /></td>';
        html += '</tr>';

        html += '<tr>';
        html += '<th>Qty:</th>';
        html += '<td><input type="number" class="tmdpos_non_catlg_qty" placeholder="Enter Product Qty" /></td>';
        html += '</tr>';

        html += '</tbody>';
        html += '</table>';
        html += '<p style="margin-bottom: 30px;"><button style="float: right;" class="button-primary tmd_add_non_catelog">Add</button></p></div>';
        html += '</div>';
        $('.tmd_pos_non_catelog_modal').css('display', 'flex');
        $('.tmd_pos_non_catelog_modal').html(html);
    });

    $(document).on('click', '.pop_non_catelog_modal_close_div', function () {
        $('.tmd_pos_non_catelog_modal').hide();
    });

});
/*tmd pos add grouped product to cart end*/

/*print barcode*/
jQuery(document).on('click', '#tmd-print-pos-barcode', function () {
    var html = jQuery(".pos-barcode-preview").html();
    barcodImg = window.open();
    barcodImg.document.write(html);
    barcodImg.print();
    barcodImg.close();
});
//barcode generate script END


// tmd pos curtain menu
function openNav() {
    "use strict";
    document.getElementById("tmdpos_menu").style.width = "18%";
}

function closeNav() {
    "use strict";
    document.getElementById("tmdpos_menu").style.width = "0%";
    /*close order list*/
    jQuery('.tmd_pos_order_list_main').css({ "width": "0", "left": "-100px", });
    /*close customer list*/
    jQuery('.tmd_pos_customer_list_main').css({ "width": "0", "left": "-100px", });
    /*close product list*/
    jQuery('.tmd_pos_product_list_main').css({ "width": "0", "left": "-100px", });
    /*close sale report list*/
    jQuery('.tmd_pos_report_list_main').css({ "width": "0", "left": "-100px", });
    jQuery('.tmdpos-title-left').hide();
    /*deactive button*/
    jQuery(".tmd_order_list_btn > span").html('');
    jQuery(".tmd_customer_list_btn > span").html('');
    jQuery(".tmd_product_list_btn > span").html('');
    jQuery(".tmd_pos_report_btn > span").html('');
}


/*product size and color selected*/
function tmd_pos_product_change_s(pos_product_id) {
    "use strict"

    var variation_id = jQuery(".product_option" + pos_product_id + " option:selected").val();
    var variation_name = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-name");
    var variation_stqty = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-stqty");
    var variation_cost = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-cost");
    var variation_img = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-img");
    var variation_sku = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-sku");
    var variation_currency = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-currency");
    var variation_status = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-status");
    var variation_backorder = jQuery(".product_option" + pos_product_id + " option:selected").attr("data-backodr");

    if (variation_backorder == 'notify') {
        var backorder = 'Available on backorder';
        jQuery(".vailiable_backorder" + pos_product_id).show();
        jQuery(".vailiable_backorder" + pos_product_id).css({
            "color": "#e9680d",
            "font-weight": 600,
        });
    }
    else if (variation_backorder == 'no') {
        jQuery(".vailiable_backorder" + pos_product_id).hide();
    }

    jQuery(".active_cart").attr('data-rel', variation_id);

    if (variation_status == 'In Stock') {
        jQuery(".option_add_to_cart").removeAttr('disabled', 'disabled');
        jQuery(".active_cart").addClass("pos_add_ro_cart");
        jQuery(".stock_status" + pos_product_id).css({   /*display block stock status*/
            "display": "block",
            "color": "green",
            "font-weight": 600,
        });
    }
    else {
        jQuery(".option_add_to_cart").attr('disabled', 'disabled');
        jQuery(".active_cart").removeClass("pos_add_ro_cart");
        jQuery(".stock_status" + pos_product_id).css({   /*display block stock status*/
            "display": "block",
            "color": "red",
            "font-weight": 600,
        });
    }

    jQuery(".image_pos_product" + pos_product_id).prop('src', variation_img); /*chnage image slug according to color size*/
    jQuery(".stock_status" + pos_product_id).html(variation_status); /*display stock status*/
    jQuery(".stock_qty" + pos_product_id).html('Stock Quantity : ' + variation_stqty); /*Display Stock Qty*/
    jQuery(".vailiable_backorder" + pos_product_id).html(backorder); /*Display Stock Qty*/
    jQuery(".stock_qty" + pos_product_id).show(); /*Display Block Stock Qty*/
    jQuery(".name_pos_product" + pos_product_id).html(variation_name); /*chnage product name according to color size*/
    jQuery(".price_pos_product" + pos_product_id).html(variation_currency + variation_cost); /*chnage product price according to color size*/
}
/*product size and color selected end*/

/*16-may-2023 go full screen page*/
function tmdPosGoFullScreen(e) {
    e = e || document.documentElement;
    if (!document.fullscreenElement && !document.mozFullScreenElement &&
        !document.webkitFullscreenElement && !document.msFullscreenElement) {
        if (e.requestFullscreen) {
            e.requestFullscreen();
        } else if (e.msRequestFullscreen) {
            e.msRequestFullscreen();
        } else if (e.mozRequestFullScreen) {
            elem.mozRequestFullScreen();
        } else if (e.webkitRequestFullscreen) {
            e.webkitRequestFullscreen(Element.ALLOW_KEYBOARD_INPUT);
        }
    } else {
        if (document.exitFullscreen) {
            document.exitFullscreen();
        } else if (document.msExitFullscreen) {
            document.msExitFullscreen();
        } else if (document.mozCancelFullScreen) {
            document.mozCancelFullScreen();
        } else if (document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        }
    }
}

/*pos add shipping cost*/
function shipping() {
    if (jQuery(".shipping_total").val() != null) {
        var shipping_total = jQuery(".shipping_total").val();
        var OrderTotal = jQuery(".shipping_total").attr("data-total");
        shipping_total = shipping_total != '' ? shipping_total : 0;
        var amount_with_ship = parseFloat(shipping_total) + parseFloat(OrderTotal);
        jQuery(".paid_amount").attr({ "min": parseFloat(amount_with_ship).toFixed(2), });
        jQuery(".discount_total").attr({ "data-total": parseFloat(amount_with_ship).toFixed(2) });
        jQuery(".wt_ship_total").val(parseFloat(amount_with_ship).toFixed(2));
        jQuery('input[name=change]').val('');
        discount();
    }
}

/*pos add discount*/
function discount() {
    var discount_total = jQuery(".discount_total").val();
    var paid_amount = jQuery(".discount_total").attr("data-total");
    discount_total = discount_total != '' ? discount_total : 0;
    var amount_with_dis = parseFloat(paid_amount) - parseFloat(discount_total);
    jQuery(".paid_amount").attr({ "min": parseFloat(amount_with_dis).toFixed(0), });
    jQuery(".paid_amount").val(parseFloat(amount_with_dis).toFixed(0));
    
    jQuery(".wt_dis_total").val(parseFloat(amount_with_dis).toFixed(2));
    jQuery('input[name=change]').val('');

    var order_total = jQuery('.order_now_total').val();
    if (parseFloat(order_total) < parseFloat(discount_total)) {
        jQuery(".pos_order_now").attr('disabled', 'disabled');
    }
    else {
        jQuery(".pos_order_now").removeAttr('disabled', 'disabled');
    }
}