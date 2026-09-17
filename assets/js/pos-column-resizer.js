(function () {
  "use strict";

  var canvas = document.createElement("canvas");
  var context = canvas.getContext("2d");

  function clamp(value, min, max) {
    return Math.max(min, Math.min(max, value));
  }

  function cellText(cell) {
    if (!cell) return "";
    var control = cell.querySelector("input:not([type='hidden']), select, textarea");
    if (control) return String(control.value || "").replace(/\s+/g, " ").trim();
    var renderedText = typeof cell.innerText === "string" ? cell.innerText : cell.textContent;
    return String(renderedText || "").replace(/\s+/g, " ").trim();
  }

  function measureCell(cell, minWidth, extraWidth) {
    if (!cell) return minWidth;
    var styles = window.getComputedStyle(cell);
    var text = cellText(cell);
    var padding = (parseFloat(styles.paddingLeft) || 0) + (parseFloat(styles.paddingRight) || 0);
    if (!context || !text) return Math.max(minWidth, Math.ceil(padding + extraWidth));

    context.font = [styles.fontStyle, styles.fontWeight, styles.fontSize, styles.fontFamily].join(" ");
    return Math.max(minWidth, Math.ceil(context.measureText(text).width + padding + extraWidth));
  }

  function autoFit(options, header, index, key) {
    var minWidth = Number(options.minWidth) || 48;
    var maxWidth = Number(options.maxWidth) || 1200;
    var extraWidth = Number(options.extraWidth) || 24;
    var cells = typeof options.getCells === "function" ? options.getCells(header, index, key) : [];
    var width = [header].concat(Array.from(cells || [])).reduce(function (max, cell) {
      return Math.max(max, measureCell(cell, minWidth, extraWidth));
    }, minWidth);
    options.setWidth(clamp(width, minWidth, maxWidth), header, index, key, true);
    if (typeof options.onEnd === "function") options.onEnd(header, index, key, true);
  }

  function bind(options) {
    if (!options || typeof options.setWidth !== "function") return;
    var table = options.table;
    var headers = Array.from(options.headers || (table ? table.querySelectorAll("thead tr:first-child th") : []));
    var minWidth = Number(options.minWidth) || 48;
    var maxWidth = Number(options.maxWidth) || 1200;

    headers.forEach(function (header, index) {
      var key = typeof options.getKey === "function" ? options.getKey(header, index) : index;
      var existing = header.querySelector(".pos-excel-resizer");
      if (existing) existing.remove();
      if (window.getComputedStyle(header).position === "static") header.style.position = "relative";

      var resizer = document.createElement("span");
      resizer.className = "pos-excel-resizer";
      resizer.setAttribute("aria-hidden", "true");
      resizer.title = "Kéo để đổi độ rộng, nhấn đúp để vừa nội dung";

      /* Click sinh ra sau pointerup là một event riêng. Chặn ngay trên tay nắm
         để các bảng có sort ở <th> không hiểu nhầm thao tác kéo thành sort. */
      resizer.addEventListener("click", function (event) {
        event.preventDefault();
        event.stopPropagation();
      });

      resizer.addEventListener("pointerdown", function (event) {
        if (event.button !== undefined && event.button !== 0) return;
        event.preventDefault();
        event.stopPropagation();
        var startX = event.clientX;
        var measured = header.getBoundingClientRect().width;
        var startWidth = typeof options.getWidth === "function"
          ? Number(options.getWidth(header, index, key)) || measured
          : measured;
        var pendingWidth = startWidth;
        var frameId = 0;

        function applyPendingWidth() {
          frameId = 0;
          options.setWidth(pendingWidth, header, index, key, false);
        }

        if (typeof options.onStart === "function") options.onStart(header, index, key);
        if (typeof resizer.setPointerCapture === "function" && event.pointerId !== undefined) {
          try { resizer.setPointerCapture(event.pointerId); } catch (error) { /* trình duyệt cũ */ }
        }
        resizer.classList.add("is-dragging");
        if (table) table.classList.add("is-column-resizing");
        document.body.style.cursor = "col-resize";
        document.body.style.userSelect = "none";

        function move(moveEvent) {
          pendingWidth = clamp(startWidth + moveEvent.clientX - startX, minWidth, maxWidth);
          if (!frameId) frameId = window.requestAnimationFrame(applyPendingWidth);
        }

        function stop() {
          document.removeEventListener("pointermove", move);
          document.removeEventListener("pointerup", stop);
          document.removeEventListener("pointercancel", stop);
          if (frameId) {
            window.cancelAnimationFrame(frameId);
            applyPendingWidth();
          }
          resizer.classList.remove("is-dragging");
          if (table) table.classList.remove("is-column-resizing");
          document.body.style.cursor = "";
          document.body.style.userSelect = "";
          if (typeof options.onEnd === "function") options.onEnd(header, index, key, false);
        }

        document.addEventListener("pointermove", move);
        document.addEventListener("pointerup", stop);
        document.addEventListener("pointercancel", stop);
      });

      resizer.addEventListener("dblclick", function (event) {
        event.preventDefault();
        event.stopPropagation();
        autoFit(options, header, index, key);
      });

      header.appendChild(resizer);
    });
  }

  window.TgsPosColumnResizer = {
    bind: bind,
    autoFit: autoFit,
    measureCell: measureCell
  };
})();
