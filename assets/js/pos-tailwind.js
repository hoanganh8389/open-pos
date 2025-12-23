/**
 * POS Tailwind App - Modern POS Interface
 * 
 * Features:
 * - Multi-tab orders with confirmation dialog
 * - Customer search dropdown
 * - Bank transfer QR code
 * - Payment methods
 * - KiotViet-style receipt
 * - Barcode scanning support (camera + scanner)
 * - Bootstrap toasts for notifications
 * - Responsive design for tablet/mobile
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
        
        // Barcode scanning
        lastInputTime: 0,
        barcodeBuffer: '',
        isBarcodeScan: false,
        html5QrCode: null,
        lastScannedBarcode: '',
        
        // Mobile/Responsive
        isMobile: window.innerWidth < 1024,
        isMobileMenuOpen: false,
        
        /**
         * Initialize
         */
        init() {
            this.loadProducts();
            this.addNewTab();
            this.checkMobile();
            this.initBarcodeScannerModal();
            
            // Click outside to close dropdown
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.customer-search-container')) {
                    this.showCustomerDropdown = false;
                }
            });
            
            // Handle window resize for responsive
            window.addEventListener('resize', () => {
                this.checkMobile();
            });
        },
        
        /**
         * Check if mobile/tablet view
         */
        checkMobile() {
            this.isMobile = window.innerWidth < 1024;
            if (!this.isMobile) {
                this.isMobileMenuOpen = false;
            }
        },
        
        /**
         * Toggle mobile menu
         */
        toggleMobileMenu() {
            this.isMobileMenuOpen = !this.isMobileMenuOpen;
        },
        
        /**
         * Close mobile menu
         */
        closeMobileMenu() {
            this.isMobileMenuOpen = false;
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
        
        // === TOAST NOTIFICATIONS ===
        
        /**
         * Show toast notification
         */
        showToast(type, message) {
            const toastMap = {
                'success': 'successToast',
                'error': 'errorToast',
                'info': 'infoToast',
                'warning': 'warningToast'
            };
            
            const toastId = toastMap[type] || 'infoToast';
            const messageId = toastId + 'Message';
            
            const toastEl = document.getElementById(toastId);
            const messageEl = document.getElementById(messageId);
            
            if (toastEl && messageEl) {
                messageEl.textContent = message;
                const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
                toast.show();
            }
        },
        
        // === BARCODE CAMERA SCANNING ===
        
        /**
         * Initialize barcode scanner modal listeners
         */
        initBarcodeScannerModal() {
            const modal = document.getElementById('barcodeScannerModal');
            if (!modal) return;
            
            // When modal is shown, start camera
            modal.addEventListener('shown.bs.modal', () => {
                this.startBarcodeScanner();
            });
            
            // When modal is hidden, stop camera
            modal.addEventListener('hidden.bs.modal', () => {
                this.stopBarcodeScanner();
            });
            
            // Use scanned barcode button
            const useBtn = document.getElementById('use-scanned-barcode');
            if (useBtn) {
                useBtn.addEventListener('click', () => {
                    if (this.lastScannedBarcode) {
                        this.keyword = this.lastScannedBarcode;
                        bootstrap.Modal.getInstance(modal).hide();
                        this.showToast('success', 'Đã quét: ' + this.lastScannedBarcode);
                    }
                });
            }
        },
        
        /**
         * Open barcode scanner modal
         */
        openBarcodeScanner() {
            const modal = new bootstrap.Modal(document.getElementById('barcodeScannerModal'));
            modal.show();
        },
        
        /**
         * Start barcode scanner camera
         */
        startBarcodeScanner() {
            const readerElement = document.getElementById('barcode-reader');
            if (!readerElement || typeof Html5Qrcode === 'undefined') {
                this.showToast('error', 'Không thể khởi động camera');
                return;
            }
            
            // Hide result area
            document.getElementById('barcode-result').style.display = 'none';
            
            this.html5QrCode = new Html5Qrcode('barcode-reader');
            
            const config = { fps: 10, qrbox: { width: 250, height: 250 } };
            
            this.html5QrCode.start(
                { facingMode: 'environment' },
                config,
                (decodedText) => {
                    // On successful scan
                    this.lastScannedBarcode = decodedText;
                    document.getElementById('scanned-barcode-text').textContent = decodedText;
                    document.getElementById('barcode-result').style.display = 'block';
                    this.beep();
                },
                (errorMessage) => {
                    // Ignore errors during scanning
                }
            ).catch(err => {
                console.error('Camera error:', err);
                this.showToast('error', 'Không thể truy cập camera. Vui lòng cấp quyền camera.');
            });
        },
        
        /**
         * Stop barcode scanner camera
         */
        stopBarcodeScanner() {
            if (this.html5QrCode && this.html5QrCode.isScanning) {
                this.html5QrCode.stop().then(() => {
                    this.html5QrCode.clear();
                }).catch(err => {
                    console.error('Error stopping camera:', err);
                });
            }
            this.lastScannedBarcode = '';
        },
        
        // === BARCODE INPUT SCANNING ===
        
        /**
         * Handle barcode keydown for detecting scan patterns
         */
        handleBarcodeKeydown(e) {
            const now = Date.now();
            const timeDiff = now - this.lastInputTime;
            
            if (e.key === 'Enter') {
                e.preventDefault();
                // Just filter by keyword - no special barcode logic needed
                this.barcodeBuffer = '';
                this.isBarcodeScan = false;
                return;
            }
            
            if (timeDiff < 50) {
                this.isBarcodeScan = true;
            }
            
            this.lastInputTime = now;
        },
        
        /**
         * Handle search input changes
         */
        handleSearchInput(e) {
            if (e.inputType === 'insertText' && e.data) {
                this.barcodeBuffer += e.data;
            } else {
                this.barcodeBuffer = '';
                this.isBarcodeScan = false;
            }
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
        
        requestCloseTab(tabId) {
            this.tabToClose = tabId;
            this.showCloseTabModal = true;
        },
        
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
                    regularPrice: product.regularPrice || product.price,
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
                this.showToast('warning', 'Vui lòng nhập số điện thoại');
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
                    this.showToast('success', 'Đã lưu khách hàng');
                } else {
                    this.showToast('error', data.data?.message || 'Có lỗi xảy ra');
                }
            })
            .catch(() => {
                this.showToast('error', 'Có lỗi xảy ra');
            });
        },
        
        // === ORDER SUBMISSION ===
        
        submitOrder() {
            if (!this.canSubmit()) return;
            
            const time = new Date();
            this.receiptNo = `HD${Math.round(time.getTime() / 1000)}`;
            this.receiptDate = this.formatDate(time);
            
            if (this.paymentMethod === 'transfer' && this.bankInfo) {
                this.generateQRCode();
                this.showQRModal = true;
            } else {
                this.showReceiptModal = true;
            }
        },
        
        generateQRCode() {
            if (!this.bankInfo) return;
            
            const amount = this.getTotalPrice();
            const bankId = this.bankInfo.bankId || '';
            const accountNo = this.bankInfo.accountNo || '';
            const accountName = this.bankInfo.accountName || '';
            const template = 'compact2';
            const memo = this.receiptNo;
            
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
            
            this.saveOrderToServer();
            
            this.showReceiptModal = false;
            this.clearCart();
            this.clearCustomer();
            this.showToast('success', 'Đơn hàng đã được lưu thành công');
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
        
        formatDateShort(dateStr) {
            if (!dateStr) return '---';
            const date = new Date(dateStr);
            if (isNaN(date.getTime())) return dateStr;
            const d = date.getDate().toString().padStart(2, '0');
            const m = (date.getMonth() + 1).toString().padStart(2, '0');
            const y = date.getFullYear();
            return `${d}/${m}/${y}`;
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
