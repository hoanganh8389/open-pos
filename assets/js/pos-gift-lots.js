/**
 * Gift Lot Selection Functions for POS
 * Handles lot selection specifically for gift products
 */

// Export methods to be mixed into main Alpine component
window.posGiftLotMethods = {

    normalizeGiftHsdFilter(filter) {
        if (!filter || typeof filter !== 'object') return null;
        const mode = String(filter.mode || '').trim();
        const year = parseInt(filter.year, 10);
        if (!year || year < 1900 || year > 2100) return null;
        if (mode === 'year') {
            return { mode: 'year', year };
        }
        if (mode === 'month_year') {
            const month = parseInt(filter.month, 10);
            if (!month || month < 1 || month > 12) return null;
            return { mode: 'month_year', year, month };
        }
        return null;
    },

    parseGiftDateParts(rawDate) {
        const raw = String(rawDate || '').trim();
        if (!raw) return null;

        let match = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
        if (match) {
            return {
                year: parseInt(match[1], 10),
                month: parseInt(match[2], 10),
            };
        }

        match = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (match) {
            return {
                year: parseInt(match[3], 10),
                month: parseInt(match[2], 10),
            };
        }

        const dateObj = new Date(raw);
        if (!Number.isNaN(dateObj.getTime())) {
            return {
                year: dateObj.getFullYear(),
                month: dateObj.getMonth() + 1,
            };
        }

        return null;
    },

    doesGiftDateMatchFilter(rawDate, filter) {
        const normalizedFilter = this.normalizeGiftHsdFilter(filter);
        if (!normalizedFilter) return true;
        const parts = this.parseGiftDateParts(rawDate);
        if (!parts) return false;
        if (normalizedFilter.mode === 'year') {
            return parts.year === normalizedFilter.year;
        }
        return parts.year === normalizedFilter.year && parts.month === normalizedFilter.month;
    },
    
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
                lot_code: lotDetail?.lot_code || null,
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
                const lots = Array.isArray(data.data.lots) ? data.data.lots : [];
                const filter = this.selectedGiftForLotSelection?.hsdFilter || null;
                this.giftAvailableLots = lots.filter((lot) => this.doesGiftDateMatchFilter(lot?.exp_date, filter));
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
                lot_code: lotInfo?.lot_code || null,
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

    // ==================== Gift HSD Child Selection ====================

    /**
     * Open HSD child selection modal for a gift product
     */
    async openGiftHsdModal(gift) {
        this.selectedGiftForHsd = gift;
        this.giftHsdChildren = [];
        this.giftHsdChildQuantities = {};

        await this.loadGiftHsdChildren(gift.productId);

        // Pre-fill from existing selections
        const key = `${gift.promoId}_${gift.productId}`;
        const existing = this.giftHsdSelections?.[key];
        if (existing && Array.isArray(existing)) {
            for (const sel of existing) {
                if (sel.childId && sel.qty > 0) {
                    this.giftHsdChildQuantities[sel.childId] = sel.qty;
                }
            }
        }

        this.showGiftHsdModal = true;
    },

    /**
     * Load HSD children for a gift product via AJAX
     */
    async loadGiftHsdChildren(productId) {
        try {
            const formData = new FormData();
            formData.append('action', 'tgs_pos_get_hsd_children');
            formData.append('nonce', window.posTailwindConfig?.tgsNonce || '');
            formData.append('product_id', productId);

            const response = await fetch(
                window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php',
                { method: 'POST', body: formData }
            );

            const data = await response.json();
            if (data && data.success && data.data?.children) {
                const children = Array.isArray(data.data.children) ? data.data.children : [];
                const filter = this.selectedGiftForHsd?.hsdFilter || null;
                this.giftHsdChildren = children.filter((child) => this.doesGiftDateMatchFilter(child?.hsd, filter));
                // Initialize quantities to 0
                for (const child of this.giftHsdChildren) {
                    if (!(child.id in this.giftHsdChildQuantities)) {
                        this.giftHsdChildQuantities[child.id] = 0;
                    }
                }
            } else {
                this.giftHsdChildren = [];
                this.showToast('warning', data?.data?.message || 'Không tìm thấy sản phẩm HSD con');
            }
        } catch (error) {
            this.giftHsdChildren = [];
            this.showToast('error', 'Lỗi tải danh sách HSD');
        }
    },

    /**
     * Change gift HSD child quantity by delta
     */
    changeGiftHsdChildQty(childId, delta) {
        const current = this.giftHsdChildQuantities[childId] || 0;
        const child = this.giftHsdChildren.find(c => c.id === childId);
        const maxStock = child ? parseInt(child.stock_qty || child.stock || 0) : 0;
        const gift = this.selectedGiftForHsd;
        const requiredTotal = gift ? parseInt(gift.quantity || 1) : 1;
        const currentTotal = this.getGiftHsdTotalSelected();
        const remaining = requiredTotal - currentTotal + current;
        const maxAllowed = Math.min(maxStock, remaining);
        const newQty = Math.max(0, Math.min(current + delta, maxAllowed));
        this.giftHsdChildQuantities[childId] = newQty;
    },

    /**
     * Set gift HSD child quantity directly
     */
    setGiftHsdChildQty(childId, qty) {
        const child = this.giftHsdChildren.find(c => c.id === childId);
        const maxStock = child ? parseInt(child.stock_qty || child.stock || 0) : 0;
        const gift = this.selectedGiftForHsd;
        const requiredTotal = gift ? parseInt(gift.quantity || 1) : 1;
        const currentTotal = this.getGiftHsdTotalSelected() - (this.giftHsdChildQuantities[childId] || 0);
        const remaining = requiredTotal - currentTotal;
        const maxAllowed = Math.min(maxStock, remaining);
        this.giftHsdChildQuantities[childId] = Math.max(0, Math.min(parseInt(qty) || 0, maxAllowed));
    },

    /**
     * Get total selected quantity across all HSD children for gift
     */
    getGiftHsdTotalSelected() {
        return Object.values(this.giftHsdChildQuantities).reduce((sum, q) => sum + (parseInt(q) || 0), 0);
    },

    /**
     * Confirm gift HSD selection
     */
    confirmGiftHsdSelection() {
        const gift = this.selectedGiftForHsd;
        if (!gift) return;

        const requiredQty = parseInt(gift.quantity || 1);
        const totalSelected = this.getGiftHsdTotalSelected();

        if (totalSelected < requiredQty) {
            this.showToast('warning', `Vui lòng chọn đủ ${requiredQty} sản phẩm`);
            return;
        }

        // Build selections array
        const key = `${gift.promoId}_${gift.productId}`;
        const selections = [];
        for (const child of this.giftHsdChildren) {
            const qty = this.giftHsdChildQuantities[child.id] || 0;
            if (qty > 0) {
                selections.push({
                    childId: child.id,
                    childName: child.display_name || child.name,
                    qty: qty,
                    hsd: child.hsd || '',
                    price: 0,
                    sku: child.sku || '',
                });
            }
        }

        this.giftHsdSelections[key] = selections;

        this.showToast('success', `Đã chọn ${totalSelected} sản phẩm HSD cho ${gift.productName}`);
        this.showGiftHsdModal = false;
        this.selectedGiftForHsd = null;

        if (typeof this.togglePromotionDetails === 'function') {
            this.togglePromotionDetails(true);
        }
    },

    /**
     * Cancel gift HSD selection
     */
    cancelGiftHsdSelection() {
        this.showGiftHsdModal = false;
        this.selectedGiftForHsd = null;
        this.giftHsdChildren = [];
        this.giftHsdChildQuantities = {};
    },

    /**
     * Check if a gift has HSD selections made
     */
    hasGiftHsdSelections(gift) {
        if (!gift) return false;
        const key = `${gift.promoId}_${gift.productId}`;
        const selections = this.giftHsdSelections?.[key];
        return selections && Array.isArray(selections) && selections.length > 0;
    },

    /**
     * Get HSD selections for a gift
     */
    getGiftHsdSelections(gift) {
        if (!gift) return [];
        const key = `${gift.promoId}_${gift.productId}`;
        return this.giftHsdSelections?.[key] || [];
    },

    /**
     * Get total selected HSD qty for a gift
     */
    getGiftHsdSelectedQty(gift) {
        return this.getGiftHsdSelections(gift).reduce((sum, s) => sum + (parseInt(s.qty) || 0), 0);
    },

    /**
     * Remove an HSD selection from a gift
     */
    removeGiftHsdSelection(gift, childId) {
        const key = `${gift.promoId}_${gift.productId}`;
        const selections = this.giftHsdSelections?.[key] || [];
        this.giftHsdSelections[key] = selections.filter(s => s.childId !== childId);
    },
};
