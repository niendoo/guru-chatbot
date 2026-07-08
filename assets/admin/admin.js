(function ($) {
  "use strict";

  var cfg   = window.GuruChatBotAdmin || {};
  var base  = cfg.restBase || "";
  var nonce = cfg.nonce   || "";

  var stopRequested = false;

  // ---------------------------------------------------------------------------
  // Core fetch wrapper
  // ---------------------------------------------------------------------------
  async function api(path, method, body) {
    method = method || "GET";
    try {
      var res = await fetch(base + path, {
        method: method,
        headers: {
          "Content-Type": "application/json",
          "X-WP-Nonce": nonce,
        },
        body: body ? JSON.stringify(body) : null,
        credentials: "same-origin",
      });
      var json = await res.json().catch(function () { return null; });
      return { ok: res.ok, status: res.status, json: json };
    } catch (e) {
      return { ok: false, status: 0, json: null, err: String(e) };
    }
  }

  // ---------------------------------------------------------------------------
  // Error / info banners
  // ---------------------------------------------------------------------------
  function showError(msg) {
    var el = document.getElementById("guru-cb-error-banner");
    if (!el) return;
    if (msg) {
      el.textContent    = "⚠ " + msg;
      el.style.display  = "";
      el.style.background = "#fef2f2";
      el.style.borderColor = "#fca5a5";
      el.style.color = "#991b1b";
    } else {
      el.textContent   = "";
      el.style.display = "none";
    }
  }

  function showInfo(msg) {
    var el = document.getElementById("guru-cb-error-banner");
    if (!el) return;
    if (msg) {
      el.textContent    = "ℹ " + msg;
      el.style.display  = "";
      el.style.background = "#eff6ff";
      el.style.borderColor = "#93c5fd";
      el.style.color = "#1e40af";
    } else {
      el.textContent   = "";
      el.style.display = "none";
    }
  }

  // ---------------------------------------------------------------------------
  // Button state machine
  // State: 'idle' | 'running' | 'stopped' | 'done'
  // ---------------------------------------------------------------------------
  function setButtons(state, done, total) {
    var indexBtn  = document.getElementById("guru-cb-index-all");
    var resumeBtn = document.getElementById("guru-cb-index-resume");
    var stopBtn   = document.getElementById("guru-cb-index-stop");

    // Hide all first
    [indexBtn, resumeBtn, stopBtn].forEach(function (b) {
      if (b) { b.style.display = "none"; b.disabled = false; }
    });

    if (state === "running") {
      if (stopBtn)  { stopBtn.style.display  = ""; stopBtn.textContent = "⬛ Stop indexing"; }
      if (indexBtn) { indexBtn.disabled = true; indexBtn.style.display = ""; indexBtn.textContent = "Indexing…"; }
    } else if (state === "stopped" && done > 0 && done < total) {
      if (indexBtn)  { indexBtn.style.display  = ""; indexBtn.textContent = "↺ Start fresh"; }
      if (resumeBtn) { resumeBtn.style.display = ""; }
    } else {
      // idle / done
      if (indexBtn) { indexBtn.style.display = ""; indexBtn.textContent = "Index all content"; }
    }
  }

  // ---------------------------------------------------------------------------
  // Health check + progress
  // ---------------------------------------------------------------------------
  async function refreshHealth() {
    var el = document.getElementById("guru-cb-health");
    if (!el) return;

    var r = await api("health", "GET");
    if (!r.ok || !r.json || !r.json.ok) {
      el.textContent = "Unable to load health status.";
      return;
    }

    var indexState = r.json.index_state || null;
    var extra = indexState && indexState.running
      ? " · Indexing: " + (indexState.done || 0) + "/" + (indexState.total || 0)
      : "";
    var db = r.json.db || null;
    var dbWarn = db && (db.chunks_table === false || db.embeddings_table === false)
      ? " · ⚠ DB tables missing"
      : "";
    var skipInfo = indexState && (indexState.skipped_embed > 0)
      ? " · " + indexState.skipped_embed + " embed errors"
      : "";

    el.textContent =
      "Chunks: " + r.json.chunks +
      " · Embeddings: " + (r.json.embeddings || 0) +
      " · Last index: " + (r.json.last_index || "—") +
      extra + skipInfo + dbWarn;

    renderProgress(indexState);

    // Show API errors in banner
    if (indexState && indexState.last_error && indexState.last_error !== "") {
      showError(indexState.last_error);
    }

    // Sync button state on page load (e.g. user returns after stopping)
    var done  = indexState ? (indexState.done  || 0) : 0;
    var total = indexState ? (indexState.total || 0) : 0;
    if (indexState && indexState.running) {
      setButtons("running", done, total);
    } else if (indexState && !indexState.running && done > 0 && done < total && !indexState.stopped_by) {
      // Was running but stopped unexpectedly — show Resume
      setButtons("stopped", done, total);
    } else if (indexState && indexState.stopped_by === "user") {
      setButtons("stopped", done, total);
    } else {
      setButtons("idle", done, total);
    }
  }

  function renderProgress(state) {
    var el  = document.getElementById("guru-cb-progress");
    var bar = document.getElementById("guru-cb-progress-bar");
    if (!el || !bar) return;

    if (!state || !state.total) {
      el.textContent  = "—";
      bar.style.width = "0%";
      return;
    }

    var total    = state.total   || 0;
    var done     = state.done    || 0;
    var skipped  = (state.skipped_empty || 0) + (state.skipped_embed || 0);
    var indexed  = state.chunks_indexed || 0;
    var percent  = typeof state.percent === "number" ? state.percent
      : total > 0 ? Math.floor((done / total) * 100) : 0;

    bar.style.width = Math.max(0, Math.min(100, percent)) + "%";

    var skipNote = skipped > 0 ? " (" + skipped + " skipped)" : "";
    var chunkNote = indexed > 0 ? " · " + indexed + " chunks stored" : "";

    if (state.last_error && !state.running) {
      el.textContent = "⚠ Stopped: " + state.last_error;
      return;
    }
    if (state.stopped_by === "user") {
      el.textContent = "⏸ Paused at " + done + "/" + total + " (" + percent + "%)" + skipNote + chunkNote;
      return;
    }
    if (state.running) {
      el.textContent = "Indexing… " + done + "/" + total + " (" + percent + "%)" + skipNote + chunkNote;
      return;
    }
    if (done >= total && total > 0) {
      el.textContent = "✅ Completed: " + done + "/" + total + " · " + indexed + " chunks stored" + skipNote;
      showError(null);
      return;
    }
    el.textContent = "—";
  }

  // ---------------------------------------------------------------------------
  // Indexing actions
  // ---------------------------------------------------------------------------
  async function indexAll() {
    stopRequested = false;
    showError(null);
    setButtons("running", 0, 0);

    var r = await api("index/start", "POST", {});
    if (!r.ok || !r.json || !r.json.ok) {
      setButtons("idle", 0, 0);
      showError("Failed to start indexing. Check your API key in AI Settings and run Diagnostics.");
      return;
    }

    var state = r.json.state || null;
    var total = state ? (state.total || 0) : 0;
    renderProgress(state);
    if (total > 500) {
      showInfo("Large site detected (" + total + " items). Keep this tab open. Use ⬛ Stop and ▶ Resume if needed — progress is saved.");
    }
    await pumpIndexing();
    await refreshHealth();
  }

  async function reindexAll() {
    if (!confirm("This will WIPE all currently indexed chunks and start a fresh index from scratch. Continue?")) return;
    stopRequested = false;
    showError(null);
    setButtons("running", 0, 0);

    var r = await api("index/reindex", "POST", {});
    if (!r.ok || !r.json || !r.json.ok) {
      setButtons("idle", 0, 0);
      showError("Failed to start re-indexing.");
      return;
    }

    var state = r.json.state || null;
    renderProgress(state);
    await pumpIndexing();
    await refreshHealth();
  }

  async function resumeIndexing() {
    stopRequested = false;
    showError(null);
    setButtons("running", 0, 0);

    var r = await api("index/resume", "POST", {});
    if (!r.ok || !r.json || !r.json.ok) {
      showError("Failed to resume. Try clicking 'Index all content' instead.");
      await refreshHealth();
      return;
    }

    var state = r.json.state || null;
    renderProgress(state);
    await pumpIndexing();
    await refreshHealth();
  }

  async function stopIndexing() {
    var stopBtn = document.getElementById("guru-cb-index-stop");
    if (stopBtn) { stopBtn.disabled = true; stopBtn.textContent = "Stopping…"; }
    stopRequested = true;

    var r     = await api("index/stop", "POST", {});
    var state = r.json && r.json.state ? r.json.state : null;
    renderProgress(state);
    await refreshHealth();
  }

  async function resetIndex() {
    if (!confirm("Clear current index state and queue? Progress will be lost.")) return;
    await api("index/reset", "POST", {});
    showError(null);
    setButtons("idle", 0, 0);
    await refreshHealth();
  }

  async function clearSkips() {
    if (!confirm("Are you sure you want to clear the indexing error log?")) return;
    var r = await api("index/clear-skips", "POST", {});
    if (r.ok) {
      $("#guru-cb-skips-panel").fadeOut();
    }
  }

  // ---------------------------------------------------------------------------
  // Skips / Errors Management
  // ---------------------------------------------------------------------------
  async function loadSkips(page) {
    page = page || 1;
    var r = await api("index/skips?page=" + page, "GET");
    if (!r.ok || !r.json || !r.json.data) return;

    var data  = r.json.data;
    var items = data.items || [];
    var panel = document.getElementById("guru-cb-skips-panel");
    var tbody = document.querySelector("#guru-cb-skips-table tbody");
    var pag   = document.getElementById("guru-cb-skips-pagination");

    if (!panel || !tbody) return;

    if (data.total === 0) {
      panel.style.display = "none";
      return;
    }

    panel.style.display = "";
    tbody.innerHTML = "";

    items.forEach(function (s) {
      var tr = document.createElement("tr");
      var editLink = s.edit_url ? ' <a href="' + s.edit_url + '" target="_blank" title="Edit Item" style="text-decoration:none;font-size:12px;">📝</a>' : '';
      var titleHtml = s.edit_url ? '<a href="' + s.edit_url + '" target="_blank" style="text-decoration:none;color:#1d4ed8;font-weight:600;">' + esc(s.title) + '</a>' : '<strong>' + esc(s.title) + '</strong>';

      tr.innerHTML =
        "<td><code style='font-size:10px;text-transform:uppercase;'>" + esc(s.source_type) + "</code></td>" +
        "<td>" + titleHtml + editLink + " <small style='color:#6b7280;'>(ID: " + s.source_id + ")</small></td>" +
        "<td style='color:#991b1b;'>" + esc(s.reason) + "</td>" +
        "<td><small style='font-size:10px;white-space:nowrap;'>" + s.created_at + "</small></td>" +
        "<td><button class='button guru-cb-reindex-item' data-id='" + s.id + "' style='font-size:10px;padding:0 8px;height:24px;line-height:22px;'>🔄 Re-index</button></td>";
      tbody.appendChild(tr);
    });

    // Pagination
    if (pag) {
      pag.innerHTML = "";
      if (data.pages > 1) {
        for (var i = 1; i <= data.pages; i++) {
          var btn = document.createElement("button");
          btn.type = "button";
          btn.className = "button" + (i === data.page ? " button-primary" : "");
          btn.textContent = i;
          btn.style.margin = "0 2px";
          (function (p) {
            btn.onclick = function () { loadSkips(p); };
          })(i);
          pag.appendChild(btn);
        }
      }
    }

    // Bind item reindex buttons
    $(".guru-cb-reindex-item").on("click", async function () {
      var id  = $(this).data("id");
      var btn = $(this);
      btn.prop("disabled", true).text("Wait…");
      var res = await api("index/reindex-skip", "POST", { id: id });
      if (res.ok && res.json && res.json.ok) {
        btn.closest("tr").css("background", "#f0fdf4").fadeOut(function () {
          loadSkips(data.page);
        });
      } else {
        btn.prop("disabled", false).text("Retry 🔄");
        var msg = (res.json && (res.json.error || res.json.message)) || "Unknown error";
        alert("Failed: " + msg);
      }
    });
  }

  async function reindexAllSkips() {
    var btns = $(".guru-cb-reindex-item");
    if (btns.length === 0) return;
    if (!confirm("Attempt to re-index all failures in the current view?")) return;
    
    for (var i = 0; i < btns.length; i++) {
      $(btns[i]).trigger("click");
      await new Promise(res => setTimeout(res, 300));
    }
  }

  // ---------------------------------------------------------------------------
  // Pump loop — sends batches of 50 items
  // ---------------------------------------------------------------------------
  async function pumpIndexing() {
    var MAX = 2000;
    var n   = 0;

    for (;;) {
      if (stopRequested) break;
      if (++n > MAX) {
        showError("Indexing stalled after " + MAX + " batches. Click ▶ Resume to continue.");
        break;
      }

      var r = await api("index/batch", "POST", { limit: 50 });
      if (!r.ok || !r.json || !r.json.ok) {
        showError(
          "Batch request failed (HTTP " + r.status + "): " +
          ((r.json && (r.json.message || r.json.error)) || "Network error. Click ▶ Resume to continue.")
        );
        break;
      }

      var state = r.json.state || null;
      renderProgress(state);
      if (state && state.skipped_embed > 0) {
        loadSkips(); // Refresh the list if we have errors
      }

      // Show embed errors but keep running (soft-fail)
      if (state && state.last_error && state.running) {
        showError("Embed error (continuing): " + state.last_error);
      } else if (state && !state.last_error) {
        showError(null);
      }

      if (!state || !state.running) break;

      // Small yield so the browser stays responsive
      await new Promise(function (res) { setTimeout(res, 50); });
    }
  }

  // ---------------------------------------------------------------------------
  // Diagnostics
  // ---------------------------------------------------------------------------
  async function runDiagnostics() {
    var btn   = document.getElementById("guru-cb-diagnose-btn");
    var panel = document.getElementById("guru-cb-diagnose-panel");
    var tbody = document.querySelector("#guru-cb-diagnose-table tbody");
    if (!panel || !tbody) return;

    if (btn) { btn.disabled = true; btn.textContent = "Running…"; }

    var r = await api("diagnose", "GET");

    if (btn) { btn.disabled = false; btn.textContent = "🔍 Run Diagnostics"; }

    if (!r.ok || !r.json) {
      showError("Diagnostics request failed.");
      return;
    }

    panel.style.display = "";
    tbody.innerHTML     = "";

    (r.json.results || []).forEach(function (row) {
      var tr = document.createElement("tr");
      tr.innerHTML =
        "<td>" + esc(row.check)  + "</td>" +
        "<td>" + (row.ok ? "✅ OK" : "❌ FAIL") + "</td>" +
        "<td>" + esc(row.detail) + "</td>";
      if (!row.ok) tr.style.background = "#fef2f2";
      tbody.appendChild(tr);
    });

    if (!r.json.ok) {
      showError("Diagnostics found issues — see table below.");
    } else {
      showError(null);
    }
  }

  function esc(s) {
    return String(s || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
  }

  // ---------------------------------------------------------------------------
  // Provider toggle (AI Settings page)
  // ---------------------------------------------------------------------------
  function initProviderToggle() {
    var provider = document.querySelector('select[name="provider"]');
    var openai   = document.querySelector(".guru-cb-provider-openai");
    var gemini   = document.querySelector(".guru-cb-provider-gemini");
    if (!provider) return;
    function toggle() {
      var v = provider.value;
      if (openai) openai.style.display = v === "openai" ? "" : "none";
      if (gemini) gemini.style.display = v === "gemini" ? "" : "none";
    }
    provider.addEventListener("change", toggle);
    toggle();
  }

  // ---------------------------------------------------------------------------
  // DOM ready
  // ---------------------------------------------------------------------------
  $(function () {
    refreshHealth();
    loadSkips();
    initProviderToggle();

    if ($.fn.wpColorPicker) {
      $(".guru-cb-color-picker").wpColorPicker();
    }

    // Chatbot widget icon picker via WordPress Media Library
    if (typeof wp !== 'undefined' && wp.media) {
      var frame;
      var $preview  = $('#guru-cb-icon-preview');
      var $urlField = $('#guru-cb-icon-url');
      var $clearBtn = $('#guru-cb-icon-clear');

      $('#guru-cb-icon-choose').on('click', function(e) {
        e.preventDefault();

        if (frame) {
          frame.open();
          return;
        }

        frame = wp.media({
          title:    'Choose Chatbot Icon',
          button:   { text: 'Use this image' },
          multiple: false,
          library:  { type: 'image' },
        });

        frame.on('select', function() {
          var attachment = frame.state().get('selection').first().toJSON();
          var url = attachment.url;

          if (attachment.sizes) {
            var thumb = attachment.sizes.thumbnail || attachment.sizes.medium || null;
            if (thumb) url = thumb.url;
          }

          $urlField.val(url);
          $preview.html('<img src="' + url + '" alt="Chatbot icon" />');
          $clearBtn.show();
        });

        frame.open();
      });

      $clearBtn.on('click', function(e) {
        e.preventDefault();
        $urlField.val('');
        $preview.html('<span class="guru-cb-icon-placeholder">No icon set</span>');
        $(this).hide();
      });
    }

    var indexBtn    = document.getElementById("guru-cb-index-all");
    var resumeBtn   = document.getElementById("guru-cb-index-resume");
    var stopBtn     = document.getElementById("guru-cb-index-stop");
    var diagnoseBtn = document.getElementById("guru-cb-diagnose-btn");
    var resetBtn    = document.getElementById("guru-cb-reset-btn");
    var reindexBtn  = document.getElementById("guru-cb-reindex-btn");
    var clearSkipsBtn = document.getElementById("guru-cb-clear-skips-btn");
    var reindexSkipsBtn = document.getElementById("guru-cb-reindex-skips-btn");

    if (indexBtn)    indexBtn.addEventListener("click",    indexAll);
    if (resumeBtn)   resumeBtn.addEventListener("click",   resumeIndexing);
    if (stopBtn)     stopBtn.addEventListener("click",     stopIndexing);
    if (diagnoseBtn) diagnoseBtn.addEventListener("click", runDiagnostics);
    if (resetBtn)    resetBtn.addEventListener("click",    resetIndex);
    if (reindexBtn)  reindexBtn.addEventListener("click",  reindexAll);
    if (clearSkipsBtn) clearSkipsBtn.addEventListener("click", clearSkips);
    if (reindexSkipsBtn) reindexSkipsBtn.addEventListener("click", reindexAllSkips);
  });
})(jQuery);
