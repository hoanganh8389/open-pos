(function () {
    'use strict';

    var PAGE_SIZE = 50;

    function normalize(raw) {
        raw = raw || {};
        var total = Math.max(0, Number(raw.total || raw.total_items || 0));
        var perPage = PAGE_SIZE;
        var pages = Math.max(1, Number(raw.pages || raw.total_pages || Math.ceil(total / perPage) || 1));
        var page = Math.min(pages, Math.max(1, Number(raw.page || 1)));
        var from = total ? Number(raw.from || ((page - 1) * perPage + 1)) : 0;
        var to = total ? Number(raw.to || Math.min(page * perPage, total)) : 0;
        return { page: page, pages: pages, total: total, perPage: perPage, from: from, to: to };
    }

    function pageNumbers(page, pages) {
        var values = [];
        var start = Math.max(1, page - 2);
        var end = Math.min(pages, start + 4);
        start = Math.max(1, end - 4);

        if (start > 1) {
            values.push(1);
            if (start > 2) values.push('gap');
        }
        for (var value = start; value <= end; value++) values.push(value);
        if (end < pages) {
            if (end < pages - 1) values.push('gap');
            values.push(pages);
        }
        return values;
    }

    function button(page, label, disabled, active, title) {
        return '<button type="button" class="pos-pagination__button' + (active ? ' is-active' : '') +
            '" data-pos-page="' + page + '"' + (disabled ? ' disabled' : '') +
            (title ? ' title="' + title + '"' : '') + '>' + label + '</button>';
    }

    function render(target, rawPagination, onPage) {
        var host = typeof target === 'string' ? document.getElementById(target) : target;
        if (!host) return;

        var pagination = normalize(rawPagination);
        var controls = button(pagination.page - 1, '‹', pagination.page <= 1, false, 'Trang trước');
        pageNumbers(pagination.page, pagination.pages).forEach(function (value) {
            controls += value === 'gap'
                ? '<span class="pos-pagination__gap">…</span>'
                : button(value, value, false, value === pagination.page, 'Trang ' + value);
        });
        controls += button(pagination.page + 1, '›', pagination.page >= pagination.pages, false, 'Trang sau');

        host.className = 'pos-pagination';
        host.innerHTML = '<div class="pos-pagination__summary">Hiện <strong>' + pagination.from + '–' +
            pagination.to + '</strong> trong <strong>' + pagination.total + '</strong> dòng</div>' +
            '<div class="pos-pagination__controls">' + controls + '</div>';
        host.hidden = pagination.total === 0;
        host.onclick = function (event) {
            var control = event.target.closest('[data-pos-page]');
            if (!control || control.disabled || typeof onPage !== 'function') return;
            var nextPage = Number(control.dataset.posPage || 0);
            if (nextPage < 1 || nextPage > pagination.pages || nextPage === pagination.page) return;
            onPage(nextPage);
        };
    }

    async function collectAll(fetchPage, onProgress) {
        var allRows = [];
        var page = 1;
        var pages = 1;
        do {
            var result = await fetchPage(page);
            var rows = Array.isArray(result && result.rows) ? result.rows : [];
            var pagination = normalize(result && result.pagination);
            allRows = allRows.concat(rows);
            pages = pagination.pages;
            if (typeof onProgress === 'function') {
                onProgress(8 + Math.round((page / pages) * 47));
            }
            page += 1;
        } while (page <= pages);
        return allRows;
    }

    window.TGSPosPagination = {
        pageSize: PAGE_SIZE,
        normalize: normalize,
        render: render,
        collectAll: collectAll
    };
}());
