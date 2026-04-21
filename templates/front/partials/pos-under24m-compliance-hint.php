<?php
/**
 * Compliance hint banner – gợi ý cashier khi cart có sữa 0-24 tháng + đang
 * có CTKM. Chỉ là GỢI Ý, dữ liệu nội bộ vẫn lưu đầy đủ cho kế toán.
 *
 * Yêu cầu Alpine context có sẵn:
 *   - shouldShowUnder24mComplianceHint()
 *   - cartUnder24mPromotionCount()
 */
if (!defined('ABSPATH')) exit;
?>
<template x-if="shouldShowUnder24mComplianceHint()">
    <div class="mb-2 rounded-lg border border-amber-300 bg-amber-50 p-2">
        <div class="flex items-start gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"
                 class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true">
                <path fill-rule="evenodd"
                    d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6zm0 8a1 1 0 100-2 1 1 0 000 2z"
                    clip-rule="evenodd" />
            </svg>
            <div class="min-w-0 flex-1 leading-snug">
                <p class="mb-0.5 text-[11px] font-semibold text-amber-800">
                    Đơn có sữa cho trẻ 0–24 tháng
                </p>
                <p class="mb-0 text-[10px] text-gray-700">
                    Bill cho khách sẽ <span class="font-semibold">tự động ẩn</span>
                    <span class="font-semibold" x-text="cartUnder24mPromotionCount()"></span>
                    CTKM/quà tặng liên quan theo quy định pháp luật.
                    Bản nội bộ vẫn lưu đầy đủ cho kế toán &amp; HĐĐT.
                </p>
            </div>
        </div>
    </div>
</template>
