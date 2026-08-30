<?php

/**
 * NÚT TẢI LẠI TRANG — cố định góc dưới-trái, chỉ trên PC (máy có chuột).
 *
 * Chạy dạng app đã cài thì không còn nút reload của trình duyệt; để luôn một
 * nút cho tiện. Ở tab trình duyệt vẫn hiện — vô hại.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<style>
    #tgs-reload-btn {
        position: fixed;
        left: 14px;
        bottom: 14px;
        z-index: 2147482000;
        width: 40px;
        height: 40px;
        display: none;
        align-items: center;
        justify-content: center;
        border: 0;
        border-radius: 50%;
        background: rgba(17, 24, 39, .82);
        color: #fff;
        font-size: 20px;
        line-height: 1;
        cursor: pointer;
        box-shadow: 0 4px 14px rgba(0, 0, 0, .28);
    }
    #tgs-reload-btn:hover { background: rgba(17, 24, 39, .95); }
    @media print { #tgs-reload-btn { display: none !important; } }
</style>
<script>
    (function () {
        function gan() {
            if (document.getElementById('tgs-reload-btn')) return;
            if (!window.matchMedia ||
                !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return; // PC thôi

            var b = document.createElement('button');
            b.id = 'tgs-reload-btn';
            b.type = 'button';
            b.title = 'Tải lại trang';
            b.setAttribute('aria-label', 'Tải lại trang');
            b.textContent = '⟳';
            b.onclick = function () { window.location.reload(); };
            document.body.appendChild(b);
            b.style.display = 'flex';
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', gan);
        } else {
            gan();
        }
    })();
</script>
