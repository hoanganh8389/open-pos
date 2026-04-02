/**
 * Gift Lot Selection Functions for POS
 * Handles lot selection specifically for gift products
 */

// Export methods to be mixed into main Alpine component
window.posGiftLotMethods = {
    
    /**
     * Check if a gift product has tracking enabled (SYNC function for x-if)
     */
    checkIfGiftHasTracking(gift) {
        if (!gift || !gift.productId) return false;
        
        // First check if gift itself has tracking info from promotion data
        if (gift.isTracking !== undefined) {
            return gift.isTracking === true || gift.isTracking === 1 || gift.isTracking === '1';
        }
        
        // Check in cart
        const tab = this.getCurrentTab();
        const cartItem = tab.cart.find(p => 
            p.tgsProductId === gift.productId || p.productId === gift.productId
        );
        if (cartItem) {
            return cartItem.isTracking === true || cartItem.isTracking === 1;
        }
        
        // Check in search results
        const product = this.searchResults.find(p => 
            p.tgsProductId === gift.productId || p.id === gift.productId
        );
        if (product) {
            return product.is_tracking === true || product.is_tracking === 1 || product.is_tracking === '1';
        }
        
        // Check in category products
        const catProduct = this.categoryProducts.find(p => 
            p.tgsProductId === gift.productId || p.id === gift.productId
        );
        if (catProduct) {
            return catProduct.is_tracking === true || catProduct.is_tracking === 1 || catProduct.is_tracking === '1';
        }
        
        // Default: assume NO tracking (most gifts are non-tracking)
        return false;
    },

    /**
     * Get selected lots for a gift product (returns full lot details with exp_date)
     */
    getGiftProductLots(gift) {
        const key = `${gift.promoId}_${gift.productId}`;
        const lotData = this.giftProductLots[key] || [];
        
        // Nếu lotData đã là array of objects (có exp_date), trả về luôn
        if (lotData.length > 0 && typeof lotData[0] === 'object') {
            return lotData;
        }
        
        // Nếu là array of strings (chỉ barcodes), convert
        // Tìm exp_date từ giftAvailableLots nếu có
        return lotData.map(barcode => {
            if (typeof barcode === 'object') return barcode;
            
            // Tìm lot detail từ giftAvailableLots
            const lotDetail = this.giftAvailableLots?.find(l => l.barcode === barcode);
            return {
                barcode: barcode,
                lot_code: lotDetail?.lot_code || barcode,
                exp_date: lotDetail?.exp_date || null,
                mfg_date: lotDetail?.mfg_date || null
            };
        });
    },

    /**
     * Open lot selection modal for a gift product
     */
    async openGiftLotModal(gift) {        
        this.selectedGiftForLotSelection = gift;
        
        // Load available lots
        await this.loadGiftAvailableLots(gift.productId);
        
        // Pre-select existing lots
        const key = `${gift.promoId}_${gift.productId}`;
        this.selectedGiftLots = [...(this.giftProductLots[key] || [])];
        
        this.showGiftLotModal = true;
    },

    /**
     * Load available lots for gift product
     */
    async loadGiftAvailableLots(productId) {
        try {
            
            const formData = new FormData();
            formData.append('action', 'tgs_pos_get_product_lots');
            formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');
            formData.append('product_id', productId);

            const response = await fetch(
                window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
                { method: 'POST', body: formData }
            );
            
            const data = await response.json();            
            if (data && data.success && data.data) {
                this.giftAvailableLots = data.data.lots || [];
                return true;
            } else {
                this.giftAvailableLots = [];
                this.showToast('warning', data.data?.message || 'Không tìm thấy mã định danh');
                return false;
            }
        } catch (error) {
            this.giftAvailableLots = [];
            this.showToast('error', 'Lỗi tải danh sách mã định danh');
            return false;
        }
    },

    /**
     * Toggle lot selection for gift
     */
    toggleGiftLotSelection(barcode) {
        const index = this.selectedGiftLots.indexOf(barcode);
        
        if (index > -1) {
            // Remove
            this.selectedGiftLots.splice(index, 1);
        } else {
            // Add - check limit
            const maxQty = this.selectedGiftForLotSelection?.quantity || 0;
            if (this.selectedGiftLots.length >= maxQty) {
                this.showToast('warning', `Chỉ được chọn tối đa ${maxQty} mã`);
                return;
            }
            this.selectedGiftLots.push(barcode);
        }
    },

    /**
     * Check if a lot is already in cart (any product)
     */
    isLotInCart(barcode) {
        const tab = this.getCurrentTab();
        return tab.cart.some(item => 
            item.lotBarcodes && item.lotBarcodes.includes(barcode)
        );
    },

    /**
     * Filter gift lots by search
     */
    filteredGiftLots() {
        if (!this.giftAvailableLots) return [];
        
        const search = this.giftLotSearch.toLowerCase().trim();
        
        return this.giftAvailableLots.filter(lot => {
            if (!search) return true;
            
            const barcode = (lot.barcode || '').toLowerCase();
            const lotCode = (lot.lot_code || '').toLowerCase();
            
            return barcode.includes(search) || lotCode.includes(search);
        });
    },

    /**
     * Confirm gift lot selection - saves full lot details with exp_date
     */
    confirmGiftLotSelection() {
        const gift = this.selectedGiftForLotSelection;
        if (!gift) return;
        
        const requiredQty = gift.quantity;
        const selectedQty = this.selectedGiftLots.length;
        
        if (selectedQty < requiredQty) {
            this.showToast('warning', `Vui lòng chọn đủ ${requiredQty} mã`);
            return;
        }
        
        // Save to giftProductLots with full lot details
        const key = `${gift.promoId}_${gift.productId}`;
        
        // Convert barcodes to full lot objects with exp_date
        const lotDetails = this.selectedGiftLots.map(barcode => {
            if (typeof barcode === 'object') return barcode;
            
            // Tìm lot detail từ giftAvailableLots
            const lotInfo = this.giftAvailableLots?.find(l => l.barcode === barcode);
            return {
                barcode: barcode,
                lot_code: lotInfo?.lot_code || barcode,
                exp_date: lotInfo?.exp_date || null,
                mfg_date: lotInfo?.mfg_date || null
            };
        });
        
        this.giftProductLots[key] = lotDetails;
        
        this.showToast('success', `Đã chọn ${selectedQty} mã cho ${gift.productName}`);
        this.showGiftLotModal = false;
        this.selectedGiftForLotSelection = null;

        if (typeof this.togglePromotionDetails === 'function') {
            this.togglePromotionDetails(true);
        }
    },

    /**
     * Remove a lot from gift product (supports both object and string formats)
     */
    removeGiftLot(gift, lotOrBarcode) {
        const key = `${gift.promoId}_${gift.productId}`;
        const lots = this.giftProductLots[key] || [];
        
        // Get barcode to compare
        const barcodeToRemove = typeof lotOrBarcode === 'object' ? lotOrBarcode.barcode : lotOrBarcode;
        
        this.giftProductLots[key] = lots.filter(lot => {
            const lotBarcode = typeof lot === 'object' ? lot.barcode : lot;
            return lotBarcode !== barcodeToRemove;
        });
    },
};

// Auto-mixin to Alpine app when DOM is ready
document.addEventListener('alpine:init', () => {
});
