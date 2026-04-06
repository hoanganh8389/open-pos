<?php

/**
 * Standalone Mini Dashboard widget
 * Sử dụng Alpine.js component riêng (miniDashboard()), hoạt động trên tất cả các trang POS.
 * Include từ pos-layout-common.php (các trang orders, customers, expiring, settings).
 * Không include ở pos-layout-tailwind.php vì trang POS chính đã có panel riêng.
 */
if (!defined('ABSPATH')) exit;
?>
<script>
    // Định nghĩa Alpine component miniDashboard - phải chạy trước Alpine init
    function miniDashboard() {
        return {
            show: false,
            loading: false,
            data: {
                todaySales: 0,
                todayOrders: 0,
                avgOrderValue: 0
            },

            init() {
                window.tgsToggleMiniDashboard = () => this.toggle();
            },

            toggle() {
                this.show = !this.show;
                if (this.show) this.load();
            },

            close() {
                this.show = false;
            },

            async load() {
                this.loading = true;
                try {
                    const cfg = window.posTailwindConfig || window.posCommonConfig || {};
                    const fd = new FormData();
                    fd.append('action', 'tgs_pos_list_orders');
                    fd.append('nonce', cfg.nonce || '');
                    const res = await fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', {
                        method: 'POST',
                        body: fd
                    });
                    const json = await res.json();
                    if (json.success && Array.isArray(json.data)) {
                        const today = new Date().toISOString().slice(0, 10);
                        const todayOrders = json.data.filter(o => (o.created_at || '').slice(0, 10) === today);
                        const totalSales = todayOrders.reduce((s, o) => s + parseFloat(o.total || 0), 0);
                        this.data = {
                            todaySales: totalSales,
                            todayOrders: todayOrders.length,
                            avgOrderValue: todayOrders.length > 0 ? Math.round(totalSales / todayOrders.length) : 0,
                        };
                    }
                } catch (e) {
                    console.error('Dashboard load error:', e);
                } finally {
                    this.loading = false;
                }
            },

            formatPrice(v) {
                return new Intl.NumberFormat('vi-VN', {
                    style: 'currency',
                    currency: 'VND'
                }).format(v || 0);
            },
        };
    }

    // Phím tắt F10 mở Dashboard
    document.addEventListener('keydown', function(e) {
        if (e.key === 'F10' && typeof window.tgsToggleMiniDashboard === 'function') {
            e.preventDefault();
            window.tgsToggleMiniDashboard();
        }
    });
</script>
<div id="tgs-mini-dashboard-widget" x-data="miniDashboard()" x-init="init()">

    <!-- Slide Panel -->
    <div x-show="show" x-cloak
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="fixed top-0 right-0 w-80 h-full bg-white shadow-2xl z-[999] flex flex-col"
        @click.outside="close()">

        <!-- Header -->
        <div class="flex items-center justify-between p-4 border-b">
            <h3 class="text-lg font-bold text-gray-800">📊 Dashboard</h3>
            <button @click="close()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Body -->
        <div class="flex-1 overflow-y-auto p-4 space-y-4">
            <div x-show="loading" class="flex items-center justify-center py-8">
                <div style="width:16px;height:16px;border:2px solid #e5e7eb;border-top-color:var(--pos-accent);border-radius:50%;animation:spin 0.6s linear infinite"></div>
            </div>
            <template x-if="!loading">
                <div class="space-y-3">
                    <div class="bg-cyan-50 rounded-xl p-4 border border-cyan-100">
                        <p class="text-xs text-cyan-600 mb-1">Doanh thu hôm nay</p>
                        <p class="text-2xl font-bold text-cyan-700" x-text="formatPrice(data.todaySales)"></p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="bg-blue-50 rounded-xl p-3 border border-blue-100">
                            <p class="text-xs text-blue-600 mb-1">Số đơn</p>
                            <p class="text-xl font-bold text-blue-700" x-text="data.todayOrders"></p>
                        </div>
                        <div class="bg-green-50 rounded-xl p-3 border border-green-100">
                            <p class="text-xs text-green-600 mb-1">TB/đơn</p>
                            <p class="text-xl font-bold text-green-700" x-text="formatPrice(data.avgOrderValue)"></p>
                        </div>
                    </div>
                    <button @click="load()"
                        class="w-full py-2 text-sm text-cyan-600 bg-cyan-50 rounded-lg hover:bg-cyan-100 transition-colors">
                        🔄 Làm mới dữ liệu
                    </button>
                </div>
            </template>
        </div>

        <!-- Keyboard Shortcuts Reference -->
        <div class="p-3 border-t bg-gray-50">
            <p style="font-size:10px" class="text-gray-400 mb-1 font-medium">Phím tắt</p>
            <div class="grid grid-cols-2 gap-x-3" style="font-size:10px;color:#6b7280;row-gap:2px">
                <span><kbd class="bg-gray-200 px-1 rounded">F1</kbd> Tìm SP</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F2</kbd> Khách hàng</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F3</kbd> Thanh toán</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F4</kbd> Hóa đơn mới</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F8</kbd> In hóa đơn</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F9</kbd> Xóa giỏ</span>
                <span><kbd class="bg-gray-200 px-1 rounded">F10</kbd> Dashboard</span>
                <span><kbd class="bg-gray-200 px-1 rounded">Esc</kbd> Đóng modal</span>
            </div>
        </div>
    </div>
</div>

<style>
    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
    }
</style>

<script>
    // Phím tắt F10 mở Dashboard trên các trang không phải POS chính
    document.addEventListener('keydown', function(e) {
        if (e.key === 'F10' && typeof window.tgsToggleMiniDashboard === 'function') {
            e.preventDefault();
            window.tgsToggleMiniDashboard();
        }
    });
</script>