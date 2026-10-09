(function () {
  "use strict";

  function isVisible(element) {
    return !!(element && (element.offsetWidth || element.offsetHeight || element.getClientRects().length));
  }

  function pageRoot() {
    var layout = document.body.querySelector(":scope > .flex.h-screen > .flex-1");
    if (!layout) return null;
    return Array.from(layout.children).find(function (child) {
      return child.matches("main, .pos-page-shell, .flex-1.overflow-y-auto, [id$='-page']");
    }) || layout.firstElementChild || layout;
  }

  function normalizeButton(button, primary) {
    if (!button || button.matches("[data-pos-ui-keep='1']")) return;
    button.classList.add("pos-btn");
    if (primary) button.classList.add("pos-btn-primary");
    else button.classList.add("pos-btn-secondary");
  }

  function normalizeTopbar(root) {
    var topbar = root.querySelector(":scope > .pos-page-topbar, :scope > .pos-standard-topbar, :scope > .pos-module-app > .pos-page-topbar");
    if (!topbar) return;
    var title = topbar.querySelector(":scope h1, :scope .pos-page-title");
    if (title) title.classList.add("pos-page-title");
    var actions = topbar.querySelector(":scope > .pos-page-topbar-actions");
    if (!actions) {
      var directChildren = Array.from(topbar.children);
      var actionCandidates = directChildren.filter(function (child) { return !child.contains(title); });
      if (actionCandidates.length === 1 && actionCandidates[0].tagName === "DIV") {
        actions = actionCandidates[0];
      } else {
        actions = document.createElement("div");
        actionCandidates.forEach(function (child) { actions.appendChild(child); });
        topbar.appendChild(actions);
      }
      actions.classList.add("pos-page-topbar-actions", "flex", "items-center", "gap-2");
    }
    topbar.querySelectorAll(":scope > button, :scope > a, :scope > div:last-child button, :scope > div:last-child a").forEach(function (button) {
      var classes = String(button.className || "");
      var primary = classes.indexOf("text-white") !== -1 || button.style.backgroundColor || /tạo|lưu|xuất excel/i.test(button.textContent || "");
      normalizeButton(button, primary);
    });

    var primaryTable = Array.from(root.querySelectorAll("table")).find(function (table) {
      return !table.closest("[id*='modal'], [class*='modal'], [role='dialog']") && !table.querySelector("tbody input, tbody select, tbody textarea");
    });
    var titleText = normalizeTitle(title ? title.textContent : "");
    var hasRefresh = Array.from(actions.querySelectorAll("button, a")).some(function (button) {
      return /làm mới|tải lại/.test(String(button.textContent || "").toLowerCase());
    });
    if (primaryTable && !hasRefresh && /danh sách|lịch sử|báo cáo|tồn kho|theo dõi|quản lý|chính sách|luân chuyển/.test(titleText)) {
      var refresh = document.createElement("button");
      refresh.type = "button";
      refresh.className = "pos-btn pos-btn-secondary pos-ui-refresh-btn";
      refresh.textContent = "Làm mới";
      refresh.addEventListener("click", function () { window.location.reload(); });
      actions.appendChild(refresh);
    }
  }

  function normalizeTitle(value) {
    return String(value || "").toLowerCase().replace(/\s+/g, " ").trim();
  }

  function normalizeCards(root) {
    root.querySelectorAll(".pos-page-card, [data-pos-card='1']").forEach(function (card) {
      if (!card.closest("[id*='modal'], [class*='modal']")) card.classList.add("pos-standard-card");
    });

    root.querySelectorAll("[data-pos-filter-panel='1']").forEach(function (panel) {
      if (!panel.closest("[id*='modal'], [class*='modal']")) panel.classList.add("pos-filter-panel");
    });
  }

  function normalizeActions(root) {
    root.querySelectorAll(".pos-table-tools button").forEach(function (button) {
      normalizeButton(button, button.classList.contains("pos-excel-export-btn"));
    });
  }

  function init() {
    var root = pageRoot();
    if (!root || !isVisible(root)) return;
    root.classList.add("pos-page-shell", "pos-ui-normalized");
    normalizeTopbar(root);
    normalizeCards(root);
    normalizeActions(root);
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();

  window.tgsPosUiSystemInit = init;
})();

(function () {
  "use strict";

  /*
   * KÉO GIÃN khung "Tiêu chí tìm kiếm" — tên danh mục dài bị cắt "Đồ dùng cho mẹ & bé Ch…"
   * nên phải cho kéo rộng ra mà đọc. Kéo tay nắm ở mép phải khung; bấm đúp = về mặc định.
   * Bề rộng lưu theo từng báo cáo, từng máy (localStorage).
   */
  var SIDEBAR_MIN_W = 200;

  function initSidebarResize(root, workspace) {
    if (workspace.querySelector(":scope > .pos-report-sidebar-resizer")) return;

    var key = "tgs_pos_" + (root.id || "report") + "_filter_width";
    var handle = document.createElement("div");
    handle.className = "pos-report-sidebar-resizer";
    handle.title = "Kéo để giãn rộng / thu hẹp — bấm đúp để về mặc định";
    workspace.appendChild(handle);

    /* Luôn chừa ít nhất 320px cho bảng số liệu */
    function clamp(w) {
      var max = Math.max(SIDEBAR_MIN_W, workspace.getBoundingClientRect().width - 320);
      return Math.round(Math.min(max, Math.max(SIDEBAR_MIN_W, w)));
    }
    function apply(w) {
      if (w) workspace.style.setProperty("--pos-report-sidebar-w", w + "px");
      else workspace.style.removeProperty("--pos-report-sidebar-w");
    }
    function save(w) {
      try {
        if (w) localStorage.setItem(key, String(w));
        else localStorage.removeItem(key);
      } catch (error) {}
    }

    var saved = 0;
    try { saved = parseInt(localStorage.getItem(key), 10) || 0; } catch (error) {}
    if (saved) apply(clamp(saved));

    handle.addEventListener("pointerdown", function (ev) {
      if (ev.button !== undefined && ev.button !== 0) return;
      ev.preventDefault();
      var left = workspace.getBoundingClientRect().left;
      var width = 0;
      workspace.classList.add("is-sidebar-resizing");
      try { handle.setPointerCapture(ev.pointerId); } catch (error) {}

      function move(e) {
        width = clamp(e.clientX - left);
        apply(width);
      }
      function stop() {
        handle.removeEventListener("pointermove", move);
        handle.removeEventListener("pointerup", stop);
        handle.removeEventListener("pointercancel", stop);
        workspace.classList.remove("is-sidebar-resizing");
        if (width) save(width);
      }
      handle.addEventListener("pointermove", move);
      handle.addEventListener("pointerup", stop);
      handle.addEventListener("pointercancel", stop);
    });

    handle.addEventListener("dblclick", function () {
      apply(0);
      save(0);
    });
  }

  function initCompactReports() {
    document.querySelectorAll(".pos-report-compact").forEach(function (root) {
      var workspace = root.querySelector(".pos-report-workspace");
      var toggle = root.querySelector("[data-report-sidebar-toggle]");
      var table = root.querySelector("table.pos-smart-grid");
      if (!workspace || !toggle || !table) return;

      var key = "tgs_pos_" + (root.id || "report") + "_filter_collapsed";
      var collapsed = false;
      try { collapsed = localStorage.getItem(key) === "1"; } catch (error) {}

      function setCollapsed(value) {
        collapsed = !!value;
        workspace.classList.toggle("is-filter-collapsed", collapsed);
        toggle.setAttribute("aria-expanded", collapsed ? "false" : "true");
        toggle.title = collapsed ? "Mở tiêu chí tìm kiếm" : "Thu gọn tiêu chí tìm kiếm";
      }

      setCollapsed(collapsed);
      toggle.addEventListener("click", function () {
        setCollapsed(!collapsed);
        try { localStorage.setItem(key, collapsed ? "1" : "0"); } catch (error) {}
      });

      initSidebarResize(root, workspace);

      window.setTimeout(function () {
        if (!table.tHead || !table.tHead.rows.length) return;
        var headers = table.tHead.rows[0].cells;
        function sync() {
          if (!headers[0] || !headers[1]) return;
          root.style.setProperty("--pos-report-freeze-first", headers[0].getBoundingClientRect().width + "px");
          root.style.setProperty("--pos-report-freeze-second", headers[1].getBoundingClientRect().width + "px");
        }
        sync();
        if (window.ResizeObserver) {
          var observer = new ResizeObserver(sync);
          observer.observe(headers[0]);
          observer.observe(headers[1]);
        } else window.addEventListener("resize", sync);
      }, 0);
    });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { window.setTimeout(initCompactReports, 0); });
  else initCompactReports();
})();
