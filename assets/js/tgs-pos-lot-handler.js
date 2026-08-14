/**
 * TGS POS Lot Handler
 * Xử lý chọn lot barcode cho sản phẩm tracking
 */
(function ($) {
    'use strict';

    // Simple toast notification function
    function showPosToast(type, message) {
        // Try to use Alpine's showToast if available
        var alpineApp = document.querySelector('#pos-tailwind-app');
        if (alpineApp && alpineApp.__x) {
            alpineApp.__x.$data.showToast(type, message);
            return;
        }
        
        // Fallback: Create simple toast
        var toastId = 'pos-toast-' + Date.now();
        var bgColor = type === 'error' ? '#dc2626' : type === 'warning' ? '#f59e0b' : type === 'success' ? '#16a34a' : '#F5A623';
        var toastHtml = '<div id="' + toastId + '" style="position: fixed; bottom: 20px; right: 20px; padding: 12px 24px; background: ' + bgColor + '; color: white; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); z-index: 99999; font-size: 14px; max-width: 300px;">' + message + '</div>';
        $('body').append(toastHtml);
        setTimeout(function() {
            $('#' + toastId).fadeOut(300, function() { $(this).remove(); });
        }, 3000);
    }

    // Tạo nonce cho AJAX
    var tgsPosNonce = typeof tgsPosAjax !== 'undefined' ? tgsPosAjax.nonce : '';

    /**
     * Hiển thị dialog chọn lot
     */
    function showLotSelectionDialog(productId, productName, quantity, callback) {
        // Lấy danh sách lot
        $.ajax({
            url: typeof tgsPosAjax !== 'undefined' ? tgsPosAjax.ajax_url : tmd_ajax_url.ajax_url,
            type: 'POST',
            data: {
                action: 'tgs_pos_get_product_lots',
                product_id: productId,
                quantity: quantity,
                nonce: tgsPosNonce
            },
            beforeSend: function() {
                $("#tmd-pos-progress-bar").show();
            },
            success: function(response) {
                $("#tmd-pos-progress-bar").hide();
                
                if (!response.success || !response.data || !response.data.lots) {
                    showPosToast('error', 'Không thể lấy danh sách lot. Vui lòng thử lại.');
                    return;
                }

                var lots = response.data.lots;
                
                if (lots.length === 0) {
                    showPosToast('warning', 'Sản phẩm này không có lot nào còn hàng.');
                    return;
                }

                // Tạo HTML dialog
                var dialogHtml = '<div id="tgs-lot-selection-dialog" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 99999;">';
                dialogHtml += '<div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 20px; border-radius: 8px; max-width: 600px; width: 90%; max-height: 80vh; overflow-y: auto;">';
                dialogHtml += '<h3 style="margin-top: 0;">📦 Chọn Lô hàng cho: ' + productName + '</h3>';
                dialogHtml += '<p style="color: #666; margin-bottom: 15px;">Vui lòng chọn ' + quantity + ' lô hàng (có thể scan barcode lot hoặc chọn từ danh sách):</p>';
                
                // Input scan barcode
                dialogHtml += '<div style="margin-bottom: 15px;">';
                dialogHtml += '<label style="display: block; margin-bottom: 5px; font-weight: bold;">🔍 Scan hoặc nhập Barcode Lot:</label>';
                dialogHtml += '<input type="text" id="tgs-lot-barcode-input" placeholder="Scan barcode lot..." style="width: 100%; padding: 10px; border: 2px solid #ddd; border-radius: 4px; font-size: 16px;" autofocus />';
                dialogHtml += '<button type="button" id="tgs-add-barcode-btn" style="margin-top: 5px; padding: 8px 15px; background: #2271b1; color: white; border: none; border-radius: 4px; cursor: pointer;">Thêm</button>';
                dialogHtml += '</div>';
                
                // Danh sách lot
                dialogHtml += '<div style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; border-radius: 4px; padding: 10px;">';
                dialogHtml += '<table style="width: 100%; border-collapse: collapse;">';
                dialogHtml += '<thead><tr style="background: #f5f5f5;"><th style="padding: 8px; text-align: left;">Chọn</th><th style="padding: 8px; text-align: left;">Barcode</th><th style="padding: 8px; text-align: left;">Mã Lô</th><th style="padding: 8px; text-align: left;">HSD</th><th style="padding: 8px; text-align: left;">Còn lại</th></tr></thead>';
                dialogHtml += '<tbody id="tgs-lot-list-body">';
                
                lots.forEach(function(lot, index) {
                    var daysClass = '';
                    var daysText = '';
                    if (lot.days_remaining !== null) {
                        if (lot.days_remaining < 0) {
                            daysClass = 'color: red; font-weight: bold;';
                            daysText = 'Đã hết hạn (' + Math.abs(lot.days_remaining) + ' ngày)';
                        } else if (lot.days_remaining <= 7) {
                            daysClass = 'color: orange; font-weight: bold;';
                            daysText = lot.days_remaining + ' ngày';
                        } else {
                            daysText = lot.days_remaining + ' ngày';
                        }
                    } else {
                        daysText = '—';
                    }
                    
                    dialogHtml += '<tr data-barcode="' + (lot.barcode || '') + '" style="border-bottom: 1px solid #eee;">';
                    dialogHtml += '<td style="padding: 8px;"><input type="checkbox" class="tgs-lot-checkbox" value="' + (lot.barcode || '') + '" data-lot-id="' + lot.lot_id + '" /></td>';
                    dialogHtml += '<td style="padding: 8px; font-family: Manrope, sans-serif; font-weight: bold; color: #2271b1;">' + (lot.barcode || '—') + '</td>';
                    dialogHtml += '<td style="padding: 8px;">' + (lot.lot_code || '—') + '</td>';
                    dialogHtml += '<td style="padding: 8px;">' + lot.exp_date + '</td>';
                    dialogHtml += '<td style="padding: 8px; ' + daysClass + '">' + daysText + '</td>';
                    dialogHtml += '</tr>';
                });
                
                dialogHtml += '</tbody></table>';
                dialogHtml += '</div>';
                
                // Selected lots display
                dialogHtml += '<div id="tgs-selected-lots" style="margin-top: 15px; padding: 10px; background: #f0f0f1; border-radius: 4px; min-height: 40px;">';
                dialogHtml += '<strong>Đã chọn: </strong><span id="tgs-selected-count">0</span>/' + quantity;
                dialogHtml += '<div id="tgs-selected-barcodes" style="margin-top: 5px; font-family: Manrope, sans-serif; font-size: 12px;"></div>';
                dialogHtml += '</div>';
                
                // Buttons
                dialogHtml += '<div style="margin-top: 15px; text-align: right;">';
                dialogHtml += '<button type="button" id="tgs-lot-cancel-btn" style="padding: 10px 20px; margin-right: 10px; background: #ccc; border: none; border-radius: 4px; cursor: pointer;">Hủy</button>';
                dialogHtml += '<button type="button" id="tgs-lot-confirm-btn" style="padding: 10px 20px; background: #00a32a; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold;">Xác nhận</button>';
                dialogHtml += '</div>';
                
                dialogHtml += '</div></div>';
                
                // Thêm vào body
                $('body').append(dialogHtml);
                $('#tgs-lot-selection-dialog').fadeIn(200);
                
                var selectedBarcodes = [];
                
                // Xử lý checkbox
                $('.tgs-lot-checkbox').on('change', function() {
                    var barcode = $(this).val();
                    if ($(this).is(':checked')) {
                        if (selectedBarcodes.length < quantity) {
                            selectedBarcodes.push(barcode);
                        } else {
                            $(this).prop('checked', false);
                            showPosToast('warning', 'Chỉ được chọn tối đa ' + quantity + ' lot.');
                            return;
                        }
                    } else {
                        selectedBarcodes = selectedBarcodes.filter(function(b) { return b !== barcode; });
                    }
                    updateSelectedDisplay();
                });
                
                // Xử lý scan barcode
                $('#tgs-lot-barcode-input').on('keypress', function(e) {
                    if (e.which === 13) { // Enter
                        e.preventDefault();
                        addBarcodeFromInput();
                    }
                });
                
                $('#tgs-add-barcode-btn').on('click', function() {
                    addBarcodeFromInput();
                });
                
                function addBarcodeFromInput() {
                    var barcode = $('#tgs-lot-barcode-input').val().trim();
                    if (!barcode) {
                        showPosToast('warning', 'Vui lòng nhập barcode.');
                        return;
                    }
                    
                    // Tìm lot có barcode này
                    var lotRow = $('tr[data-barcode="' + barcode + '"]');
                    if (lotRow.length > 0) {
                        var checkbox = lotRow.find('.tgs-lot-checkbox');
                        if (!checkbox.is(':checked')) {
                            if (selectedBarcodes.length < quantity) {
                                checkbox.prop('checked', true).trigger('change');
                                $('#tgs-lot-barcode-input').val('').focus();
                            } else {
                                showPosToast('info', 'Đã chọn đủ ' + quantity + ' lot.');
                            }
                        } else {
                            showPosToast('warning', 'Lot này đã được chọn.');
                        }
                    } else {
                        // Nếu không tìm thấy trong danh sách, vẫn thêm vào (có thể là lot mới)
                        if (selectedBarcodes.indexOf(barcode) === -1) {
                            if (selectedBarcodes.length < quantity) {
                                selectedBarcodes.push(barcode);
                                updateSelectedDisplay();
                                $('#tgs-lot-barcode-input').val('').focus();
                            } else {
                                showPosToast('info', 'Đã chọn đủ ' + quantity + ' lot.');
                            }
                        } else {
                            showPosToast('warning', 'Lot này đã được chọn.');
                        }
                    }
                }
                
                function updateSelectedDisplay() {
                    $('#tgs-selected-count').text(selectedBarcodes.length);
                    $('#tgs-selected-barcodes').text(selectedBarcodes.join(', '));
                    
                    // Enable/disable confirm button
                    if (selectedBarcodes.length === quantity) {
                        $('#tgs-lot-confirm-btn').prop('disabled', false).css('opacity', '1');
                    } else {
                        $('#tgs-lot-confirm-btn').prop('disabled', true).css('opacity', '0.5');
                    }
                }
                
                // Cancel button
                $('#tgs-lot-cancel-btn').on('click', function() {
                    $('#tgs-lot-selection-dialog').fadeOut(200, function() {
                        $(this).remove();
                    });
                });
                
                // Confirm button
                $('#tgs-lot-confirm-btn').on('click', function() {
                    if (selectedBarcodes.length !== quantity) {
                        showPosToast('warning', 'Vui lòng chọn đúng ' + quantity + ' lot.');
                        return;
                    }
                    
                    $('#tgs-lot-selection-dialog').fadeOut(200, function() {
                        $(this).remove();
                    });
                    
                    if (callback) {
                        callback(selectedBarcodes);
                    }
                });
                
                // Close on ESC
                $(document).on('keydown', function(e) {
                    if (e.keyCode === 27) { // ESC
                        $('#tgs-lot-cancel-btn').click();
                    }
                });
                
                updateSelectedDisplay();
            },
            error: function() {
                $("#tmd-pos-progress-bar").hide();
                showPosToast('error', 'Lỗi khi lấy danh sách lot. Vui lòng thử lại.');
            }
        });
    }

    /**
     * Override hàm thêm sản phẩm vào cart
     */
    $(document).on('click', '.pos_add_ro_cart', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var product_id = $btn.attr('data-rel');
        var currency = $btn.attr('currency');
        var data_new = $btn.attr('data-new');
        var parent_id = $btn.data('varparentid');
        var quantity = 1; // Mặc định 1, có thể lấy từ input nếu có

        // Kiểm tra sản phẩm có tracking không
        $.ajax({
            url: typeof tgsPosAjax !== 'undefined' ? tgsPosAjax.ajax_url : tmd_ajax_url.ajax_url,
            type: 'POST',
            data: {
                action: 'tgs_pos_get_product_info',
                product_id: product_id,
                nonce: tgsPosNonce
            },
            success: function(response) {
                if (response.success && response.data && response.data.is_tracking) {
                    // Sản phẩm có tracking, hiển thị dialog chọn lot
                    var productName = response.data.product_name || 'Sản phẩm';
                    
                    showLotSelectionDialog(product_id, productName, quantity, function(lotBarcodes) {
                        // Sau khi chọn lot, thêm vào cart
                        addProductToCart(product_id, currency, data_new, parent_id, lotBarcodes, $btn);
                    });
                } else {
                    // Sản phẩm không tracking, thêm vào cart bình thường
                    addProductToCart(product_id, currency, data_new, parent_id, [], $btn);
                }
            },
            error: function() {
                // Nếu lỗi, vẫn thêm vào cart bình thường (fallback)
                addProductToCart(product_id, currency, data_new, parent_id, [], $btn);
            }
        });
    });

    /**
     * Hàm thêm sản phẩm vào cart
     */
    function addProductToCart(product_id, currency, data_new, parent_id, lotBarcodes, $btn) {
        // Visual indicator
        if ($btn.find('.item_added_indicator').length === 0) {
            $btn.find('img').before('<div class="item_added_indicator" id="item_added_indicator'+product_id+'"><i class="fa fa-check-circle" aria-hidden="true"></i></div>');
        }
        if (parent_id && $('.pos-add-prod'+parent_id).find('.item_added_indicator').length === 0) {
            $('.pos-add-prod'+parent_id).find('img').before('<div class="item_added_indicator" id="item_added_indicator'+product_id+'"><i class="fa fa-check-circle" aria-hidden="true"></i></div>');
        }

        if (data_new != '') {
            $('.pos_add_ro_cart').attr({ 'data-new': '' });
        }

        $.ajax({
            url: tmd_ajax_url.ajax_url,
            type: "POST",
            data: {
                product_id: product_id,
                currency: currency,
                lot_barcodes: lotBarcodes, // Gửi lot barcodes
                action: "tmd_pos_varaiation_filter",
            },
            beforeSend: function () {
                $("#tmd-pos-progress-bar").show();
                tmd__pos_progress_bar();
            },
            success: function (json) {
                console.log(json);
                $("#tmd-pos-progress-bar").hide();
                
                // Kiểm tra lỗi từ server
                if (json.error) {
                    showPosToast('error', json.message || 'Không thể thêm sản phẩm vào giỏ hàng.');
                    return;
                }
                
                $('.table-responsive').animate({ scrollTop: 9999 }, 'slow');
                if (parent_id) {
                    $('#tmd_pop_modal' + parent_id).fadeOut();
                }
                loadcart();
                pos_cart_checkout();
            },
            error: function(xhr, status, error) {
                $("#tmd-pos-progress-bar").hide();
                var errorMsg = 'Lỗi khi thêm sản phẩm vào giỏ hàng.';
                try {
                    var response = JSON.parse(xhr.responseText);
                    if (response.error && response.message) {
                        errorMsg = response.message;
                    }
                } catch(e) {}
                showPosToast('error', errorMsg);
            }
        });
    }

})(jQuery);

