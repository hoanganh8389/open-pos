/**
 * TEMP DEBUG TOOL
 * - Fixed button at bottom-left to clear POS cache quickly.
 * - Enables no-cache mode for POS localStorage keys.
 *
 * Remove this file and its single <script> include in pos-layout-tailwind.php
 * when local performance testing is finished.
 */
(function () {
  "use strict";

  var NO_CACHE_FLAG_KEY = "tgs_pos_disable_cache_mode";
  var POS_KEY_PREFIXES = ["tgs_pos_", "tmd_pos_"];

  function isPosKey(key) {
    if (typeof key !== "string") {
      return false;
    }
    for (var i = 0; i < POS_KEY_PREFIXES.length; i += 1) {
      if (key.indexOf(POS_KEY_PREFIXES[i]) === 0) {
        return true;
      }
    }
    return false;
  }

  function isNoCacheEnabled() {
    try {
      return localStorage.getItem(NO_CACHE_FLAG_KEY) === "1";
    } catch (err) {
      return false;
    }
  }

  function setNoCacheEnabled(enabled) {
    try {
      if (enabled) {
        localStorage.setItem(NO_CACHE_FLAG_KEY, "1");
      } else {
        localStorage.removeItem(NO_CACHE_FLAG_KEY);
      }
    } catch (err) {
      // Ignore storage write errors in debug utility.
    }
  }

  function clearPosStorage(storage) {
    if (!storage) {
      return;
    }

    try {
      for (var i = storage.length - 1; i >= 0; i -= 1) {
        var key = storage.key(i);
        if (isPosKey(key) && key !== NO_CACHE_FLAG_KEY) {
          storage.removeItem(key);
        }
      }
    } catch (err) {
      // Ignore storage access errors in debug utility.
    }
  }

  function clearAllPosCache() {
    clearPosStorage(localStorage);
    clearPosStorage(sessionStorage);
  }

  function patchLocalStorageSetItem() {
    if (typeof Storage === "undefined") {
      return;
    }

    var proto = Storage.prototype;
    if (proto.__tgsPosNoCachePatched) {
      return;
    }

    var originalSetItem = proto.setItem;
    Object.defineProperty(proto, "__tgsPosNoCachePatched", {
      value: true,
      writable: false,
      enumerable: false,
      configurable: false,
    });

    proto.setItem = function (key, value) {
      if (
        this === localStorage &&
        isNoCacheEnabled() &&
        isPosKey(key) &&
        key !== NO_CACHE_FLAG_KEY
      ) {
        return;
      }
      return originalSetItem.call(this, key, value);
    };
  }

  function updateButtonLabel(button) {
    if (!button) {
      return;
    }
    button.textContent = isNoCacheEnabled()
      ? "POS Cache OFF - Reset"
      : "Reset POS Cache";
  }

  function showHint(message) {
    var app = getPosApp();

    try {
      if (app && typeof app.showToast === "function") {
        app.showToast("success", message);
        return;
      }
    } catch (err) {
      // Fall through to alert.
    }

    window.alert(message);
  }

  function getPosApp() {
    var root = document.querySelector("[x-data]");
    if (!root) {
      return null;
    }

    if (root.__x && root.__x.$data) {
      return root.__x.$data;
    }

    try {
      if (window.Alpine && typeof window.Alpine.$data === "function") {
        return window.Alpine.$data(root);
      }
    } catch (err) {
      // Ignore Alpine access errors.
    }

    return null;
  }

  function resetPosRuntimeState() {
    var app = getPosApp();
    if (!app) {
      return false;
    }

    try {
      if (typeof app.clearCartStorage === "function") {
        app.clearCartStorage();
      }

      app.orderTabs = [];
      app.activeTabId = null;
      app.tabCounter = 0;
      app.selectedCustomer = null;
      app.customerSearch = "";
      app.customerResults = [];
      app.showCustomerDropdown = false;

      if (typeof app.resetPromotions === "function") {
        app.resetPromotions();
      }

      if (typeof app.addNewTab === "function") {
        app.addNewTab();
      }

      return true;
    } catch (err) {
      return false;
    }
  }

  function handleResetClick(button) {
    clearAllPosCache();
    setNoCacheEnabled(true);
    updateButtonLabel(button);

    var runtimeResetDone = resetPosRuntimeState();
    if (runtimeResetDone) {
      showHint("POS cache da xoa. No-cache mode dang bat.");
      return;
    }

    showHint("POS cache da xoa. No-cache mode dang bat. Neu UI chua reset, ban co the tu refresh 1 lan.");
  }

  function mountButton() {
    if (document.getElementById("tgs-pos-cache-reset-btn")) {
      return;
    }

    var button = document.createElement("button");
    button.id = "tgs-pos-cache-reset-btn";
    button.type = "button";
    button.style.position = "fixed";
    button.style.left = "12px";
    button.style.bottom = "12px";
    button.style.zIndex = "99999";
    button.style.border = "1px solid #1f2937";
    button.style.background = "#111827";
    button.style.color = "#f9fafb";
    button.style.padding = "8px 12px";
    button.style.borderRadius = "10px";
    button.style.fontSize = "12px";
    button.style.fontWeight = "700";
    button.style.letterSpacing = "0.02em";
    button.style.boxShadow = "0 8px 20px rgba(0, 0, 0, 0.25)";
    button.style.cursor = "pointer";
    button.style.opacity = "0.9";

    button.addEventListener("mouseenter", function () {
      button.style.opacity = "1";
    });

    button.addEventListener("mouseleave", function () {
      button.style.opacity = "0.9";
    });

    button.addEventListener("click", function () {
      handleResetClick(button);
    });

    updateButtonLabel(button);
    document.body.appendChild(button);
  }

  patchLocalStorageSetItem();

  // Keep runtime clean between page loads while no-cache mode is active.
  if (isNoCacheEnabled()) {
    clearAllPosCache();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", mountButton);
  } else {
    mountButton();
  }
})();
