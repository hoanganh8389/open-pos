// ===================================================================
// GIFT PRODUCT SELECTION FUNCTIONS - Thêm vào pos-tailwind.js
// Thêm vào sau phần "Promotions/Discounts" methods
// ===================================================================

// Open gift selection modal
openGiftSelectionModal() {
    this.showGiftSelectionModal = true;
},

// Check if a gift product requires tracking
checkIfGiftHasTracking(gift) {
    if (!gift || !gift.productId) return false;
    
    // Search in current products list
    const product = this.searchResults.find(p => p.tgsProductId === gift.productId || p.id === gift.productId);
    if (product) {
        return product.is_tracking === true || product.is_tracking === 1;
    }
    
    // Search in category products
    const catProduct = this.categoryProducts.find(p => p.tgsProductId === gift.productId || p.id === gift.productId);
    if (catProduct) {
        return catProduct.is_tracking === true || catProduct.is_tracking === 1;
    }
    
    return false; // Default: no tracking
},

// Get selected lots for a gift product
getGiftProductLots(gift) {
    const key = `${gift.promoId}_${gift.productId}`;
    return this.giftProductLots[key] || [];
},

// Open lot selection modal for a gift product
async openGiftLotModal(gift) {
    // Find product info
    let product = this.searchResults.find(p => p.tgsProductId === gift.productId || p.id === gift.productId);
    if (!product) {
        product = this.categoryProducts.find(p => p.tgsProductId === gift.productId || p.id === gift.productId);
    }
    
    if (!product) {
        this.showToast('error', 'Không tìm thấy thông tin sản phẩm');
        return;
    }
    
    // Set selected product and gift info
    this.selectedProductForLot = product;
    this.selectedGiftForLot = gift;
    
    // Load available lots
    await this.loadAvailableLots(product.tgsProductId || product.id);
    
    // Pre-select already chosen lots
    const key = `${gift.promoId}_${gift.productId}`;
    this.selectedLots = [...(this.giftProductLots[key] || [])];
    
    this.showLotSelectionModal = true;
},

// IMPORTANT: Update existing confirmLotSelection() method
// Tìm method confirmLotSelection() hiện tại và thay thế bằng code dưới đây:
/*
confirmLotSelection() {
    if (this.selectedLots.length === 0) {
        this.showToast('warning', 'Vui lòng chọn ít nhất 1 mã');
        return;
    }
    
    // If selecting for a gift product  
    if (this.selectedGiftForLot) {
        const gift = this.selectedGiftForLot;
        const key = `${gift.promoId}_${gift.productId}`;
        
        // Check if not exceeding quantity
        if (this.selectedLots.length > gift.quantity) {
            this.showToast('warning', `Chỉ được chọn tối đa ${gift.quantity} mã`);
            return;
        }
        
        this.giftProductLots[key] = [...this.selectedLots];
        this.showToast('success', `Đã chọn ${this.selectedLots.length} mã cho ${gift.productName}`);
        
        this.selectedGiftForLot = null;
        this.showLotSelectionModal = false;
        return;
    }
    
    // Original logic for regular products...
    // (giữ nguyên code cũ ở đây)
},
*/

// Remove a lot from gift product
removeGiftLot(gift, barcode) {
    const key = `${gift.promoId}_${gift.productId}`;
    const lots = this.giftProductLots[key] || [];
    this.giftProductLots[key] = lots.filter(b => b !== barcode);
},

// Check if can confirm gift selection
canConfirmGiftSelection() {
    const gifts = this.getGiftProducts();
    
    for (const gift of gifts) {
        const hasTracking = this.checkIfGiftHasTracking(gift);
        
        if (hasTracking) {
            const selectedLots = this.getGiftProductLots(gift);
            if (selectedLots.length < gift.quantity) {
                return false; // Not enough lots selected
            }
        }
    }
    
    return true;
},

// Confirm gift selection
confirmGiftSelection() {
    if (!this.canConfirmGiftSelection()) {
        this.showToast('warning', 'Vui lòng chọn đủ mã định danh cho tất cả sản phẩm tặng có tracking');
        return;
    }
    
    this.showToast('success', 'Đã xác nhận chọn sản phẩm tặng');
    this.showGiftSelectionModal = false;
},
