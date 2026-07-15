/**
 * TGS POS - Search Cache & Debounce
 * Cache search results trong localStorage để tăng tốc độ tìm kiếm
 */

(function($) {
    'use strict';

    const CACHE_KEY = 'tgs_pos_search_cache';
    const CACHE_TTL = 60000; // 60 giây
    const DEBOUNCE_DELAY = 300; // 300ms

    window.TGS_POS_SearchCache = {
        // Get cached search result
        get: function(query) {
            try {
                const cacheData = localStorage.getItem(CACHE_KEY);
                if (!cacheData) return null;

                const cache = JSON.parse(cacheData);
                const key = this._normalizeQuery(query);

                if (cache[key] && cache[key].timestamp) {
                    const age = Date.now() - cache[key].timestamp;
                    if (age < CACHE_TTL) {
                        return cache[key].results;
                    }
                }
            } catch (e) {
                console.error('Search cache get error:', e);
            }
            return null;
        },

        // Set search result to cache
        set: function(query, results) {
            try {
                const cacheData = localStorage.getItem(CACHE_KEY);
                const cache = cacheData ? JSON.parse(cacheData) : {};
                const key = this._normalizeQuery(query);

                cache[key] = {
                    results: results,
                    timestamp: Date.now()
                };

                // Giới hạn cache chỉ lưu 50 query gần nhất
                const keys = Object.keys(cache);
                if (keys.length > 50) {
                    // Xóa entry cũ nhất
                    const oldestKey = keys.reduce((oldest, k) => {
                        return (!oldest || cache[k].timestamp < cache[oldest].timestamp) ? k : oldest;
                    }, null);
                    if (oldestKey) {
                        delete cache[oldestKey];
                    }
                }

                localStorage.setItem(CACHE_KEY, JSON.stringify(cache));
            } catch (e) {
                console.error('Search cache set error:', e);
            }
        },

        // Clear all cache
        clear: function() {
            try {
                localStorage.removeItem(CACHE_KEY);
            } catch (e) {
                console.error('Search cache clear error:', e);
            }
        },

        // Normalize query để làm cache key
        _normalizeQuery: function(query) {
            return String(query).trim().toLowerCase();
        },

        // Debounce helper
        debounce: function(func, delay) {
            let timeoutId;
            return function(...args) {
                clearTimeout(timeoutId);
                timeoutId = setTimeout(() => func.apply(this, args), delay);
            };
        }
    };

    // Auto-clear expired cache mỗi 5 phút
    setInterval(function() {
        try {
            const cacheData = localStorage.getItem(CACHE_KEY);
            if (!cacheData) return;

            const cache = JSON.parse(cacheData);
            const now = Date.now();
            let hasExpired = false;

            Object.keys(cache).forEach(key => {
                if (cache[key].timestamp && (now - cache[key].timestamp > CACHE_TTL)) {
                    delete cache[key];
                    hasExpired = true;
                }
            });

            if (hasExpired) {
                localStorage.setItem(CACHE_KEY, JSON.stringify(cache));
            }
        } catch (e) {
            console.error('Search cache cleanup error:', e);
        }
    }, 300000); // 5 phút

})(jQuery);
