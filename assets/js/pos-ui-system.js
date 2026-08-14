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
    var title = root.querySelector("h1");
    if (!title) return;
    title.classList.add("pos-standard-title");

    var topbar = title.closest(".pos-page-topbar");
    if (!topbar) {
      var candidate = title;
      while (candidate && candidate.parentElement && candidate.parentElement !== root) candidate = candidate.parentElement;
      topbar = candidate || title.parentElement;
      if (topbar && !topbar.closest("[id*='modal'], [class*='modal']")) topbar.classList.add("pos-standard-topbar");
    }

    if (!topbar) return;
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
    var titleText = normalizeTitle(title.textContent);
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
    root.querySelectorAll(".bg-white.rounded-xl, .bg-white.rounded-2xl, .pos-page-card").forEach(function (card) {
      if (!card.closest("[id*='modal'], [class*='modal']")) card.classList.add("pos-standard-card");
    });

    root.querySelectorAll("section, .pos-page-card, .pos-standard-card").forEach(function (panel) {
      if (panel.closest("[id*='modal'], [class*='modal']")) return;
      if (panel.dataset.posFilterPanel === "off") return;
      if (panel.querySelector("input, select") && !panel.querySelector("tbody input, tbody select")) {
        panel.classList.add("pos-filter-panel");
      }
    });
  }

  function normalizeActions(root) {
    root.querySelectorAll(".pos-table-tools button").forEach(function (button) {
      normalizeButton(button, button.classList.contains("pos-excel-export-btn"));
    });
    root.querySelectorAll("button[id*='refresh' i], button[id*='reload' i]").forEach(function (button) {
      normalizeButton(button, false);
    });
    root.querySelectorAll("button, a").forEach(function (button) {
      if (button.closest("thead, tbody, [id*='modal'], [class*='modal']") || button.classList.contains("pos-tab")) return;
      var label = String(button.textContent || "").replace(/\s+/g, " ").trim().toLowerCase();
      if (/^(tạo|lưu|gửi|xác nhận|xuất excel|áp dụng)/.test(label) || /submit|save|create/i.test(button.id || "")) {
        normalizeButton(button, true);
      } else if (/làm mới|tải lại|hôm nay|xóa lọc|về danh sách|quay lại|hủy/.test(label)) {
        normalizeButton(button, false);
      }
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
