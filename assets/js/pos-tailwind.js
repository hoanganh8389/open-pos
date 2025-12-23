/**
 * POS Tailwind App - Enhanced Modern POS Interface v2
 * 
 * Features:
 * - Multi-tab orders with confirmation dialog
 * - Customer search dropdown
 * - Bank transfer QR code
 * - Payment methods
 * - KiotViet-style receipt
 */

function initPosApp() {
    return {
        // Config
        moneys: window.posTailwindConfig?.moneys || [10000, 20000, 50000, 100000, 200000, 500000],
        soundPath: window.posTailwindConfig?.soundPath || '',
        storeName: window.posTailwindConfig?.storeName || 'POS',
        storeAddress: window.posTailwindConfig?.storeAddress || '',
        storePhone: window.posTailwindConfig?.storePhone || '',
        bankInfo: window.posTailwindConfig?.bankInfo || null,
        
        // Products
        products: [],
        keyword: '',
        
        // Multi-tab orders
        orderTabs: [],
        activeTabId: null,
        tabCounter: 0,
        
        // Tab close confirmation
        showCloseTabModal: false,
        tabToClose: null,
        
        // Customer
        customerSearch: '',
        customerResults: [],
        selectedCustomer: null,
        isSearchingCustomer: false,
        showCustomerDropdown: false,
        showCustomerModal: false,
        newCustomer: {
            name: '',
            phone: '',
            address: '',
            email: '',
            note: ''
        },
        
        // Payment
        paymentMethod: 'cash',
        cash: 0,
        change: 0,
        
        // QR Modal
        showQRModal: false,
        qrImageUrl: '',
        
        // Receipt
        showReceiptModal: false,
        receiptNo: null,
        receiptDate: null,
        
        /**
         * Initialize
         */
        init() {
            this.loadProducts();
            this.addNewTab();
            
            // Click outside to close dropdown
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.customer-search-container')) {
                    this.showCustomerDropdown = false;
                }
            });
        },
        
        /**
         * Load products from DOM
         */
        loadProducts() {
            const productElements = document.querySelectorAll('[data-product]');
            this.products = Array.from(productElements).map(el => {
                try {
                    return JSON.parse(el.dataset.product);
                } catch (e) {
                    return null;
                }
            }).filter(p => p !== null);
        },
        
        /**
         * Filter products
         */
        filteredProducts() {
            if (!this.keyword) return this.products;
            const regex = new RegExp(this.keyword, 'gi');
            return this.products.filter(p => 
                p.name.match(regex) || (p.sku && p.sku.match(regex))
            );
        },
        
        // === TAB MANAGEMENT ===
        
        addNewTab() {
            this.tabCounter++;
            const newTab = {
                id: this.tabCounter,
                cart: [],
                customer: null
            };
            this.orderTabs.push(newTab);
            this.activeTabId = newTab.id;
        },
        
        switchTab(tabId) {
            this.activeTabId = tabId;
            const tab = this.getCurrentTab();
            this.selectedCustomer = tab.customer;
            this.customerSearch = tab.customer ? `${tab.customer.name} - ${tab.customer.phone}` : '';
        },
        
        // Request close tab - shows confirmation modal
        requestCloseTab(tabId) {
            this.tabToClose = tabId;
            this.showCloseTabModal = true;
        },
        
        // Confirm close tab
        confirmCloseTab() {
            if (this.tabToClose) {
                const index = this.orderTabs.findIndex(t => t.id === this.tabToClose);
                if (index > -1) {
                    this.orderTabs.splice(index, 1);
                    if (this.activeTabId === this.tabToClose) {
                        this.activeTabId = this.orderTabs[0]?.id;
                    }
                }
                if (this.orderTabs.length === 0) {
                    this.addNewTab();
                }
            }
            this.showCloseTabModal = false;
            this.tabToClose = null;
        },
        
        // Cancel close tab
        cancelCloseTab() {
            this.showCloseTabModal = false;
            this.tabToClose = null;
        },
        
        getCurrentTab() {
            return this.orderTabs.find(t => t.id === this.activeTabId) || this.orderTabs[0] || { cart: [], customer: null };
        },
        
        // === CART OPERATIONS ===
        
        addToCart(product) {
            if (!product.inStock) return;
            
            const tab = this.getCurrentTab();
            const index = tab.cart.findIndex(p => p.productId === product.id);
            
            if (index === -1) {
                tab.cart.push({
                    productId: product.id,
                    image: product.image,
                    name: product.name,
                    price: product.price,
                    regularPrice: product.regularPrice,
                    salePrice: product.salePrice,
                    qty: 1
                });
            } else {
                tab.cart[index].qty += 1;
            }
            this.beep();
            this.updateChange();
        },
        
        addQty(item, qty) {
            const tab = this.getCurrentTab();
            const index = tab.cart.findIndex(i => i.productId === item.productId);
            if (index === -1) return;
            
            const afterAdd = item.qty + qty;
            if (afterAdd <= 0) {
                tab.cart.splice(index, 1);
                this.clearSound();
            } else {
                tab.cart[index].qty = afterAdd;
                this.beep();
            }
            this.updateChange();
        },
        
        clearCart() {
            const tab = this.getCurrentTab();
            tab.cart = [];
            this.cash = 0;
            this.change = 0;
            this.clearSound();
        },
        
        getTotalPrice() {
            const tab = this.getCurrentTab();
            return tab.cart.reduce((total, item) => total + (item.qty * item.price), 0);
        },
        
        // === PAYMENT ===
        
        addCash(amount) {
            this.cash = (this.cash || 0) + amount;
            this.updateChange();
            this.beep();
        },
        
        updateCash(value) {
            this.cash = parseFloat(String(value).replace(/[^0-9]/g, '')) || 0;
            this.updateChange();
        },
        
        updateChange() {
            this.change = this.cash - this.getTotalPrice();
        },
        
        canSubmit() {
            const tab = this.getCurrentTab();
            if (tab.cart.length === 0) return false;
            
            if (this.paymentMethod === 'cash') {
                return this.cash >= this.getTotalPrice();
            }
            return true;
        },
        
        // === CUSTOMER SEARCH DROPDOWN ===
        
        searchCustomer() {
            if (!this.customerSearch || this.customerSearch.length < 2) {
                this.customerResults = [];
                this.showCustomerDropdown = false;
                return;
            }
            
            this.isSearchingCustomer = true;
            this.showCustomerDropdown = true;
            
            // AJAX search
            const formData = new FormData();
            formData.append('action', 'tmd_pos_search_customer');
            formData.append('query', this.customerSearch);
            formData.append('nonce', window.posTailwindConfig?.nonce || '');
            
            fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                this.isSearchingCustomer = false;
                if (data.success && Array.isArray(data.data)) {
                    this.customerResults = data.data;
                } else {
                    this.customerResults = [];
                }
            })
            .catch(() => {
                this.isSearchingCustomer = false;
                this.customerResults = [];
            });
        },
        
        selectCustomer(customer) {
            this.selectedCustomer = customer;
            this.customerSearch = `${customer.name} - ${customer.phone}`;
            this.getCurrentTab().customer = customer;
            this.showCustomerDropdown = false;
            this.beep();
        },
        
        clearCustomer() {
            this.selectedCustomer = null;
            this.customerSearch = '';
            this.customerResults = [];
            this.showCustomerDropdown = false;
            this.getCurrentTab().customer = null;
        },
        
        openCustomerModal() {
            this.newCustomer = {
                name: '',
                phone: this.customerSearch.replace(/[^0-9]/g, ''),
                address: '',
                email: '',
                note: ''
            };
            this.showCustomerModal = true;
        },
        
        saveCustomer() {
            if (!this.newCustomer.phone) {
                alert('Vui lòng nhập số điện thoại');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'tmd_pos_save_customer');
            formData.append('nonce', window.posTailwindConfig?.nonce || '');
            formData.append('name', this.newCustomer.name);
            formData.append('phone', this.newCustomer.phone);
            formData.append('address', this.newCustomer.address);
            formData.append('email', this.newCustomer.email);
            formData.append('note', this.newCustomer.note);
            
            fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    this.selectCustomer(data.data);
                    this.showCustomerModal = false;
                    this.beep();
                } else {
                    alert(data.data?.message || 'Có lỗi xảy ra');
                }
            })
            .catch(() => {
                alert('Có lỗi xảy ra');
            });
        },
        
        // === ORDER SUBMISSION ===
        
        submitOrder() {
            if (!this.canSubmit()) return;
            
            const time = new Date();
            this.receiptNo = `HD${Math.round(time.getTime() / 1000)}`;
            this.receiptDate = this.formatDate(time);
            
            // For bank transfer, show QR first
            if (this.paymentMethod === 'transfer' && this.bankInfo) {
                this.generateQRCode();
                this.showQRModal = true;
            } else {
                // Show receipt
                this.showReceiptModal = true;
            }
        },
        
        // QR Code for bank transfer
        generateQRCode() {
            if (!this.bankInfo) return;
            
            const amount = this.getTotalPrice();
            const bankId = this.bankInfo.bankId || '';
            const accountNo = this.bankInfo.accountNo || '';
            const accountName = this.bankInfo.accountName || '';
            const template = 'compact2';
            const memo = this.receiptNo;
            
            // VietQR API
            this.qrImageUrl = `https://img.vietqr.io/image/${bankId}-${accountNo}-${template}.png?amount=${amount}&addInfo=${encodeURIComponent(memo)}&accountName=${encodeURIComponent(accountName)}`;
        },
        
        confirmBankTransfer() {
            this.showQRModal = false;
            this.showReceiptModal = true;
        },
        
        printReceipt() {
            const receiptContent = document.getElementById('receipt-content');
            const printArea = document.getElementById('print-area');
            const titleBefore = document.title;
            
            if (receiptContent && printArea) {
                printArea.innerHTML = receiptContent.innerHTML;
                document.title = this.receiptNo;
                window.print();
                printArea.innerHTML = '';
                document.title = titleBefore;
            }
            
            // Submit to server
            this.saveOrderToServer();
            
            // Reset
            this.showReceiptModal = false;
            this.clearCart();
            this.clearCustomer();
        },
        
        saveOrderToServer() {
            const tab = this.getCurrentTab();
            const formData = new FormData();
            formData.append('action', 'tmd_pos_save_order');
            formData.append('nonce', window.posTailwindConfig?.nonce || '');
            formData.append('items', JSON.stringify(tab.cart));
            formData.append('total', this.getTotalPrice());
            formData.append('payment_method', this.paymentMethod);
            formData.append('cash', this.cash);
            formData.append('change', this.change);
            formData.append('receipt_no', this.receiptNo);
            formData.append('customer_id', this.selectedCustomer?.id || '');
            formData.append('customer_phone', this.selectedCustomer?.phone || '');
            
            fetch(window.posTailwindConfig?.ajaxUrl || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                body: formData
            }).catch(() => {});
        },
        
        // === FORMATTING ===
        
        formatNumber(number) {
            return (number || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        },
        
        formatPrice(number) {
            return this.formatNumber(number) + 'đ';
        },
        
        formatDate(date) {
            const d = date.getDate().toString().padStart(2, '0');
            const m = (date.getMonth() + 1).toString().padStart(2, '0');
            const y = date.getFullYear();
            const h = date.getHours().toString().padStart(2, '0');
            const min = date.getMinutes().toString().padStart(2, '0');
            return `Ngày ${d} tháng ${m} năm ${y} ${h}:${min}`;
        },
        
        // === SOUNDS ===
        
        beep() {
            this.playSound('beep-29.mp3');
        },
        
        clearSound() {
            this.playSound('button-21.mp3');
        },
        
        playSound(filename) {
            if (!this.soundPath) return;
            try {
                const sound = new Audio(this.soundPath + filename);
                sound.volume = 0.3;
                sound.play().catch(() => {});
            } catch (e) {}
        }
    };
}

window.initPosApp = initPosApp;
