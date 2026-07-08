(function() {
  "use strict";

  // v0.2.5 - UI Restoration & Stable Architecture
  var cfg = window.GuruChatBotConfig || {};
  var root, launcher, panel, msgList, input, sendBtn, closeBtn;
  var SESSION_KEY = "guru_cb_sid";
  var turnstileId = null;

  function init() {
    console.log("Guru ChatBot v0.2.5 Initialized");
    root = document.getElementById("guru-cb-root");
    if (!root) return;

    launcher = document.getElementById("guru-cb-launcher");
    panel    = document.getElementById("guru-cb-panel");
    msgList  = document.getElementById("guru-cb-messages");
    input    = document.getElementById("guru-cb-input");
    sendBtn  = document.getElementById("guru-cb-send");
    closeBtn = document.getElementById("guru-cb-close");

    if (launcher) launcher.addEventListener("click", togglePanel);
    if (closeBtn) closeBtn.addEventListener("click", togglePanel);
    
    if (sendBtn) {
      sendBtn.onclick = function(e) {
        if (e) e.preventDefault();
        handleSend();
        return false;
      };
    }

    if (input) {
      input.onkeydown = function(e) {
        if (e.keyCode === 13 || e.key === "Enter") {
          if (e) e.preventDefault();
          handleSend();
          return false;
        }
      };
    }

    if (cfg.welcome) {
      setTimeout(function() {
        if (msgList && msgList.children.length === 0) {
          addMessage("assistant", cfg.welcome, true);
        }
      }, 500);
    }

    if (cfg.turnstile && cfg.turnstile.enabled && cfg.turnstile.siteKey) {
      if (window.turnstile) renderTurnstile();
      else {
        var s = document.createElement("script");
        s.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
        s.async = s.defer = true;
        s.onload = renderTurnstile;
        document.head.appendChild(s);
      }
    }
  }

  function renderTurnstile() {
    if (!window.turnstile) return;
    turnstileId = window.turnstile.render("#guru-cb-turnstile", {
      sitekey: cfg.turnstile.siteKey,
      theme: "light", size: "invisible"
    });
  }

  function togglePanel() {
    var isOpen = panel.classList.contains("guru-cb-open");
    if (isOpen) {
      panel.classList.remove("guru-cb-open");
      root.classList.remove("guru-cb-active");
    } else {
      panel.classList.add("guru-cb-open");
      root.classList.add("guru-cb-active");
      if (input) input.focus();
    }
  }

  async function handleSend() {
    var q = (input.value || "").trim();
    if (!q) return;

    input.value = "";
    addMessage("user", q, false);
    addLoadingBubble();

    var token = "";
    if (turnstileId !== null && window.turnstile) {
      token = window.turnstile.getResponse(turnstileId);
      window.turnstile.reset(turnstileId);
    }

    var sid = localStorage.getItem(SESSION_KEY) || "";
    var success = false;
    try {
      success = await tryStream(q, sid, cfg.endpointStream, token);
    } catch (err) {
      console.error("Guru ChatBot: Stream failed", err);
    }

    if (!success) {
      try {
        await tryJson(q, sid, cfg.endpointRest, token);
      } catch (err) {
        console.error("Guru ChatBot: JSON fallback failed", err);
        removeLoadingBubble();
        addMessage("assistant", "Sorry, something went wrong. Please try again later.", false);
      }
    }
  }

  function renderMarkdown(text) {
    if (!text) return "";
    var html = "";
    var lines = text.split("\n");
    var inUl = false, inOl = false;

    function inline(t) {
      t = t.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
      t = t.replace(/\*\*([^*]+?)\*\*/g, "<strong>$1</strong>");
      t = t.replace(/\*([^*\n]+?)\*/g, "<em>$1</em>");
      t = t.replace(/`([^`]+?)`/g, '<code class="guru-cb-code">$1</code>');
      
      // 1. Markdown Links: [text](url) - handle optional space between ] and (
      t = t.replace(/\[([^\]]+)\]\s*\(([^)]+)\)/g, function(match, text, url) {
        var cleanUrl = url.trim();
        if (!cleanUrl.startsWith('http') && !cleanUrl.startsWith('/') && !cleanUrl.startsWith('mailto:') && !cleanUrl.startsWith('tel:')) {
          cleanUrl = 'https://' + cleanUrl;
        }
        return '<a href="' + cleanUrl + '" target="_blank" rel="noreferrer noopener">' + text + '</a>';
      });

      // 2. Naked URLs: https://... (only if not already inside an <a> tag)
      // This regex looks for URLs preceded by space or start of line.
      t = t.replace(/(^|\s)(https?:\/\/[^\s<"']+)/g, function(match, p1, p2) {
        // Basic check to avoid double-linking or breaking existing tags
        return p1 + '<a href="' + p2 + '" target="_blank" rel="noreferrer noopener">' + p2 + '</a>';
      });

      // 3. Phone numbers
      t = t.replace(/(?:\+?\d{1,3}[-.\s]?)?\(?\d{3}\)?[-.\s]?\d{3}[-.\s]?\d{4}/g, function(num) {
        var clean = num.replace(/[^\d+]/g, "");
        if (clean.length >= 10) return '<a href="tel:' + clean + '" class="guru-cb-tel">' + num + '</a>';
        return num;
      });

      t = t.replace(/\s*\[\d+\]/g, "");
      return t;
    }

    lines.forEach(function(line) {
      var trimmed = line.trim();
      if (/^[-*+]\s+/.test(trimmed)) {
        if (inOl) { html += "</ol>"; inOl = false; }
        if (!inUl) { html += '<ul class="guru-cb-md-ul">'; inUl = true; }
        html += "<li>" + inline(trimmed.replace(/^[-*+]\s+/, "")) + "</li>";
        return;
      }
      if (/^\d+\.\s+/.test(trimmed)) {
        if (inUl) { html += "</ul>"; inUl = false; }
        if (!inOl) { html += '<ol class="guru-cb-md-ol">'; inOl = true; }
        html += "<li>" + inline(trimmed.replace(/^\d+\.\s+/, "")) + "</li>";
        return;
      }
      if (trimmed.startsWith("###")) {
        html += "<h3>" + inline(trimmed.replace(/^###\s*/, "")) + "</h3>";
        return;
      }
      if (trimmed === "") {
        if (inUl) { html += "</ul>"; inUl = false; }
        if (inOl) { html += "</ol>"; inOl = false; }
      } else {
        html += "<p>" + inline(line) + "</p>";
      }
    });
    if (inUl) html += "</ul>";
    if (inOl) html += "</ol>";
    return html;
  }

  function addMessage(role, text, asMarkdown, citations) {
    var wrap = document.createElement("div");
    wrap.className = "guru-cb-msg guru-cb-" + role;
    var bubble = document.createElement("div");
    bubble.className = "guru-cb-bubble";
    if (asMarkdown && role === "assistant") {
      bubble.innerHTML = renderMarkdown(text);
      if (citations && citations.length > 0) renderCitations(bubble, citations);
    } else {
      bubble.textContent = text || "";
    }
    wrap.appendChild(bubble);
    msgList.appendChild(wrap);
    msgList.scrollTop = msgList.scrollHeight;
    return bubble;
  }

  function finaliseBubble(bubble, fullText, citations) {
    bubble.innerHTML = renderMarkdown(fullText);
    if (citations && citations.length > 0) renderCitations(bubble, citations);
    msgList.scrollTop = msgList.scrollHeight;
  }

  function addLoadingBubble() {
    removeLoadingBubble();
    var wrap = document.createElement("div");
    wrap.className = "guru-cb-msg guru-cb-assistant";
    wrap.id = "guru-cb-loading";
    var bubble = document.createElement("div");
    bubble.className = "guru-cb-bubble guru-cb-bubble-loading";
    bubble.innerHTML = '<span class="guru-cb-dot"></span><span class="guru-cb-dot"></span><span class="guru-cb-dot"></span>';
    wrap.appendChild(bubble);
    msgList.appendChild(wrap);
    msgList.scrollTop = msgList.scrollHeight;
  }

  function removeLoadingBubble() {
    var el = document.getElementById("guru-cb-loading");
    if (el) el.parentNode.removeChild(el);
  }

  function renderCitations(bubbleEl, citations) {
    var seenU = {}, seenT = {};
    var pages = (citations || []).filter(function(c) {
      var u = (c.url   || "").trim().toLowerCase().replace(/\/+$/, "");
      var t = (c.title || "").trim().toLowerCase();
      if (!u || seenU[u] || (t && seenT[t])) return false;
      seenU[u] = true;
      if (t) seenT[t] = true;
      return true;
    }).slice(0, 5);
    if (!pages.length) return;
    var card = document.createElement("div");
    card.className = "guru-cb-related";
    var label = document.createElement("div");
    label.className = "guru-cb-related-label";
    label.textContent = cfg.citationsLabel || "Learn more:";
    card.appendChild(label);
    pages.forEach(function(c) {
      var row = document.createElement("a");
      row.className = "guru-cb-related-item";
      row.href = c.url; row.target = "_blank"; row.rel = "noreferrer noopener";
      var icon = document.createElement("span");
      icon.className = "guru-cb-related-icon"; icon.textContent = "↗";
      var title = document.createElement("span");
      title.textContent = c.title || c.url;
      row.appendChild(icon); row.appendChild(title);
      card.appendChild(row);
    });
    bubbleEl.appendChild(card);
  }

  async function tryStream(question, sessionId, url, token) {
    if (!url) return false;
    var res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ 
        message: question, 
        lang: getLang(), 
        session_id: sessionId, 
        _wpnonce: cfg.nonce,
        turnstile_token: token
      }),
      credentials: "same-origin",
    });
    if (res.status === 403 && (await tryNonceRefresh())) return tryStream(question, sessionId, url);
    var ctype = (res.headers.get("content-type") || "").toLowerCase();
    if (!res.ok || !ctype.includes("text/event-stream") || !res.body) return false;

    var reader = res.body.getReader(), decoder = new TextDecoder();
    var full = "", buf = "", meta = null, hasTokens = false;
    var bubble, wrap;

    while (true) {
      var chunk = await reader.read();
      if (chunk.done) break;
      buf += decoder.decode(chunk.value, { stream: true });
      var parts = buf.split("\n\n");
      buf = parts.pop() || "";
      for (var i = 0; i < parts.length; i++) {
        var lines = parts[i].split("\n"), event = "", data = "";
        for (var j = 0; j < lines.length; j++) {
          if (lines[j].startsWith("event:")) event = lines[j].slice(6).trim();
          if (lines[j].startsWith("data:"))  data  = lines[j].slice(5).trim();
        }
        if (event === "token") {
          if (!hasTokens) {
            hasTokens = true;
            removeLoadingBubble();
            wrap = document.createElement("div"); wrap.className = "guru-cb-msg guru-cb-assistant";
            bubble = document.createElement("div"); bubble.className = "guru-cb-bubble";
            wrap.appendChild(bubble); msgList.appendChild(wrap);
          }
          try {
            full += JSON.parse(data || "{}").t || "";
            bubble.innerHTML = renderMarkdown(full);
            msgList.scrollTop = msgList.scrollHeight;
          } catch (_) {}
        }
        if (event === "meta") {
          try {
            meta = JSON.parse(data || "{}");
            if (meta && meta.session_id) localStorage.setItem(SESSION_KEY, meta.session_id);
          } catch (_) {}
        }
      }
    }
    if (buf.trim()) {
      var blines = buf.split("\n"), be = "", bd = "";
      for (var k = 0; k < blines.length; k++) {
        var l = blines[k].trim();
        if (l.startsWith("event:")) be = l.slice(6).trim();
        if (l.startsWith("data:"))  bd = l.slice(5).trim();
        if (be === "meta" && bd) { try { meta = JSON.parse(bd); } catch(_) {} }
      }
    }
    if (hasTokens) {
      var citations = (meta && meta.citations) ? meta.citations : [];
      finaliseBubble(bubble, full, citations);
    } else {
      removeLoadingBubble();
    }
    return true;
  }

  async function tryJson(question, sessionId, url, token) {
    if (!url) throw new Error("No endpoint");
    var res = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-WP-Nonce": cfg.nonce },
      body: JSON.stringify({ 
        message: question, 
        lang: getLang(), 
        session_id: sessionId, 
        _wpnonce: cfg.nonce,
        turnstile_token: token
      }),
      credentials: "same-origin",
    });
    if (res.status === 403 && (await tryNonceRefresh())) return tryJson(question, sessionId, url);
    removeLoadingBubble();
    if (!res.ok) { addMessage("assistant", "Sorry, I couldn't answer that.", false); return; }
    var json = await res.json().catch(function() { return null; });
    if (!json || !json.ok) { addMessage("assistant", "Sorry, I couldn't process that.", false); return; }
    if (json.session_id) localStorage.setItem(SESSION_KEY, json.session_id);
    var text  = (json.data && json.data.text)      ? json.data.text      : "";
    var cites = (json.data && json.data.citations) ? json.data.citations : [];
    addMessage("assistant", text, true, cites);
  }

  var isRefreshing = false;
  async function tryNonceRefresh() {
    if (isRefreshing) return false;
    isRefreshing = true;
    try {
      var rUrl = (cfg.endpointStream || "").split("?")[0] + "?action=guru_cb_nonce";
      var rres = await fetch(rUrl, { credentials: "same-origin" });
      var rjson = await rres.json();
      if (rjson && rjson.success && rjson.data && rjson.data.nonce) {
        cfg.nonce = rjson.data.nonce;
        isRefreshing = false;
        return true;
      }
    } catch (e) {}
    isRefreshing = false;
    return false;
  }
  function getLang() { return (document.documentElement.lang || "").slice(0, 5); }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
