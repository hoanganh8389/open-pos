/*
 * Lightweight refresh bridge for pages opened inside the desktop POS tabs.
 *
 * The parent keeps each utility page alive in its iframe so filters and scroll
 * position are preserved.  This bridge only listens for a refresh message and
 * delegates to the page's existing loader; it never polls and never reloads
 * the document.
 */
(function (window, document) {
    'use strict';

    var parentWindow = window.parent && window.parent !== window ? window.parent : null;
    var refreshHandler = null;
    var refreshInFlight = false;
    var refreshQueued = false;
    var lastRefreshAt = 0;
    var dataDirty = false;
    var MIN_REFRESH_INTERVAL = 250;

    function sameOrigin(event) {
        return event && event.origin === window.location.origin;
    }

    function runRefresh(detail) {
        if (typeof refreshHandler !== 'function') {
            return;
        }

        var now = Date.now();
        if (now - lastRefreshAt < MIN_REFRESH_INTERVAL) {
            return;
        }

        if (refreshInFlight) {
            refreshQueued = true;
            return;
        }

        lastRefreshAt = now;
        refreshInFlight = true;

        var result;
        try {
            result = refreshHandler(detail || {});
        } catch (error) {
            result = null;
        }

        Promise.resolve(result).catch(function () {}).then(function () {
            refreshInFlight = false;
            if (refreshQueued) {
                refreshQueued = false;
                runRefresh({ reason: 'queued' });
            }
        });
    }

    window.TGSPosTabSync = {
        register: function (handler) {
            refreshHandler = typeof handler === 'function' ? handler : null;
            return function () {
                if (refreshHandler === handler) {
                    refreshHandler = null;
                }
            };
        },
        refresh: runRefresh,
        isDirty: function () { return dataDirty; },
    };

    window.addEventListener('message', function (event) {
        if (!sameOrigin(event) || !event.data) {
            return;
        }

        if (event.data.type === 'tgs_pos_data_changed') {
            /* Chỉ đánh dấu; không chạy query khi tab chưa được người dùng mở. */
            dataDirty = true;
            return;
        }

        if (event.data.type === 'tgs_pos_tab_refresh') {
            dataDirty = false;
            runRefresh(event.data);
        }
    });

    if (parentWindow) {
        var announceReady = function () {
            try {
                parentWindow.postMessage({ type: 'tgs_pos_tab_ready' }, window.location.origin);
            } catch (error) {}
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', announceReady, { once: true });
        } else {
            announceReady();
        }
    }
}(window, document));
