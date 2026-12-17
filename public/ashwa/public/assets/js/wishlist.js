/**
 * Wishlist heart toggles + review form (Ashwa port of Vishnuit wishlist-button / product-reviews).
 */
(function () {
  if (window.__ASHWA_WISHLIST_JS) return;
  window.__ASHWA_WISHLIST_JS = true;
  function base() {
    return (window.ASHWA_BASE || "").replace(/\/$/, "");
  }
  function csrf() {
    return window.ASHWA_CSRF || (document.querySelector('meta[name="csrf-token"]') || {}).content || "";
  }
  var STORE_KEY = "ashwa_wishlist_v1";

  function isCustomer() {
    return window.ASHWA_CUSTOMER === true || window.ASHWA_CUSTOMER === 1 || window.ASHWA_CUSTOMER === "1";
  }

  function readStore() {
    try {
      var raw = JSON.parse(localStorage.getItem(STORE_KEY) || "[]");
      if (!Array.isArray(raw)) return [];
      return raw.filter(function (row) { return row && Number(row.id) > 0; }).slice(0, 100);
    } catch (e) {
      return [];
    }
  }

  function writeStore(rows) {
    try { localStorage.setItem(STORE_KEY, JSON.stringify(rows.slice(0, 100))); } catch (e) {}
  }

  function guestIds() {
    return readStore().map(function (row) { return Number(row.id); });
  }

  function snapshotFromButton(btn, id) {
    var card = btn.closest("a, [data-wish-card], article") || btn;
    var img = card.querySelector("img");
    var href = card.getAttribute("href") || "";
    var slug = (btn.getAttribute("data-wish-slug") || "").replace(/^.*\/p\//, "").split("?")[0];
    if (!slug && href.indexOf("/p/") !== -1) slug = decodeURIComponent(href.split("/p/").pop().split("?")[0]);
    var nameEl = card.querySelector("p.truncate, [data-wish-name]");
    return {
      id: id,
      slug: slug,
      name: btn.getAttribute("data-wish-name") || (nameEl ? nameEl.textContent.trim() : ""),
      price: Number(btn.getAttribute("data-wish-price") || 0),
      image: btn.getAttribute("data-wish-image") || (img ? img.getAttribute("src") : "") || "",
    };
  }

  function toggleGuest(btn, id) {
    var rows = readStore();
    var at = rows.findIndex(function (row) { return Number(row.id) === id; });
    var on = at === -1;
    if (on) rows.unshift(snapshotFromButton(btn, id));
    else rows.splice(at, 1);
    writeStore(rows);
    return on;
  }

  function mergeGuestToAccount() {
    if (!isCustomer()) return;
    var ids = guestIds();
    if (!ids.length) return;
    api("/api/wishlist", "POST", { merge: true, ids: ids }).then(function (r) {
      if (r.ok) writeStore([]);
    }).catch(function () {});
  }

  window.AshwaWishlist = {
    guest: function () { return !isCustomer(); },
    ids: function () { return guestIds(); },
    items: function () { return readStore(); },
  };

  function api(path, method, body) {
    var opts = {
      method: method || "GET",
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
    };
    if (body) {
      opts.headers["Content-Type"] = "application/json";
      opts.body = JSON.stringify(Object.assign({ csrf: csrf() }, body));
    }
    return fetch(base() + path, opts).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        return { ok: r.ok, status: r.status, data: j };
      });
    });
  }

  function paintHeart(btn, on) {
    btn.setAttribute("data-on", on ? "1" : "0");
    btn.setAttribute("aria-pressed", on ? "true" : "false");
    btn.setAttribute("aria-label", on ? "Remove from wishlist" : "Add to wishlist");
    var label = btn.querySelector("[data-wish-label]");
    if (label) label.textContent = on ? "Saved" : "Wishlist";
    var icon = btn.querySelector("[data-wish-icon]");
    if (icon) {
      icon.classList.toggle("fill-current", on);
      icon.classList.toggle("text-foreground", on);
      icon.classList.remove("text-[#ff3f6c]");
    }
    if (btn.hasAttribute("data-wish-overlay") || btn.classList.contains("absolute")) {
      btn.classList.toggle("bg-foreground/[.08]", on);
      btn.classList.toggle("ring-1", on);
      btn.classList.toggle("ring-foreground/20", on);
      btn.classList.toggle("text-foreground", on);
      btn.classList.toggle("bg-background/90", !on);
      btn.classList.toggle("text-foreground/55", !on);
      btn.classList.toggle("ring-border/60", !on);
      // Drop leftover loud pink classes from older markup
      btn.classList.remove("bg-[#ff3f6c]/[.12]", "ring-2", "ring-[#ff3f6c]/45", "text-[#ff3f6c]");
    } else {
      btn.classList.toggle("border-foreground/20", on);
      btn.classList.toggle("bg-foreground/[.05]", on);
      btn.classList.toggle("text-foreground", on);
      btn.classList.remove("border-[#ff3f6c]/45", "bg-[#ff3f6c]/[.08]", "text-[#ff3f6c]", "shadow-[0_0_0_3px_rgba(255,63,108,.08)]");
    }
  }

  function syncAll(productId, on) {
    document.querySelectorAll('[data-wish-toggle][data-product-id="' + productId + '"]').forEach(function (b) {
      paintHeart(b, on);
      // Account wishlist grid: hide the whole card instantly when unsaved.
      if (!on) {
        var card = b.closest("[data-wish-card]");
        if (card && card.closest("[data-account-wishlist]")) {
          card.classList.add("hidden");
          card.setAttribute("hidden", "");
        }
      }
    });
    var grid = document.querySelector("[data-account-wishlist]");
    if (grid) {
      var cards = grid.querySelectorAll("[data-wish-card]");
      var shown = 0;
      cards.forEach(function (c) {
        if (!c.hasAttribute("hidden") && !c.classList.contains("hidden")) shown += 1;
      });
      var countEl = document.querySelector("[data-account-wish-count]");
      if (countEl) countEl.textContent = "· " + shown;
      var empty = document.querySelector("[data-account-wish-empty]");
      if (!on) {
        if (shown === 0) {
          grid.classList.add("hidden");
          if (empty) empty.classList.remove("hidden");
        }
      } else if (shown > 0) {
        grid.classList.remove("hidden");
        if (empty) empty.classList.add("hidden");
      }
    }
    window.dispatchEvent(new CustomEvent("ashwa-wishlist", { detail: { productId: productId, on: on } }));
  }

  document.addEventListener("click", function (e) {
    var btn = e.target.closest("[data-wish-toggle]");
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (btn.dataset.busy === "1") return;
    var id = Number(btn.getAttribute("data-product-id") || 0);
    if (!id) return;
    btn.dataset.busy = "1";
    var icon = btn.querySelector("[data-wish-icon]") || btn;
    icon.classList.remove("wish-pop");
    void icon.offsetWidth;
    icon.classList.add("wish-pop");
    window.setTimeout(function () { icon.classList.remove("wish-pop"); }, 420);

    if (!isCustomer()) {
      var on = toggleGuest(btn, id);
      btn.dataset.busy = "0";
      syncAll(id, on);
      return;
    }
    api("/api/wishlist", "POST", { product_id: id }).then(function (r) {
      btn.dataset.busy = "0";
      if (r.status === 401) {
        var next = encodeURIComponent(window.location.pathname + window.location.search);
        window.location.href = base() + "/login?next=" + next;
        return;
      }
      if (!r.ok) return;
      syncAll(id, !!r.data.on);
    }).catch(function () { btn.dataset.busy = "0"; });
  }, true);

  function reviewFiles(form) {
    var input = form.querySelector("[data-review-media]");
    return input && input.files ? Array.prototype.slice.call(input.files) : [];
  }

  function paintReviewMedia(form) {
    var box = form.querySelector("[data-review-media-preview]");
    if (!box) return;
    box.innerHTML = "";
    reviewFiles(form).forEach(function (file) {
      var url = URL.createObjectURL(file);
      if ((file.type || "").indexOf("video/") === 0) {
        var v = document.createElement("video");
        v.src = url;
        v.muted = true;
        v.playsInline = true;
        v.className = "h-16 w-24 rounded-lg bg-black object-cover";
        box.appendChild(v);
      } else {
        var img = document.createElement("img");
        img.src = url;
        img.alt = "";
        img.className = "size-16 rounded-lg object-cover";
        box.appendChild(img);
      }
    });
  }

  function uploadReviewFile(file, productId) {
    var fd = new FormData();
    fd.append("file", file);
    fd.append("product_id", String(productId));
    fd.append("_csrf", csrf());
    return fetch(base() + "/api/review-media", {
      method: "POST",
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
      body: fd
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (r.status === 401) return { login: true };
        if (!r.ok || !j.path) throw new Error(j.error || "Could not upload that file.");
        return { path: j.path, type: j.type };
      });
    });
  }

  document.addEventListener("change", function (e) {
    var input = e.target.closest("[data-review-media]");
    if (!input) return;
    var form = input.closest("[data-review-form]");
    if (form) paintReviewMedia(form);
  });

  document.addEventListener("submit", function (e) {
    var form = e.target.closest("[data-review-form]");
    if (!form) return;
    e.preventDefault();
    if (form.dataset.busy === "1") return;
    var pid = Number(form.getAttribute("data-product-id") || 0);
    var rating = Number((form.querySelector("[name=rating]") || {}).value || 0);
    var title = ((form.querySelector("[name=title]") || {}).value || "").trim();
    var body = ((form.querySelector("[name=body]") || {}).value || "").trim();
    var guestName = ((form.querySelector("[name=guest_name]") || {}).value || "").trim();
    var guestEmail = ((form.querySelector("[name=guest_email]") || {}).value || "").trim();
    var errEl = form.querySelector("[data-review-err]");
    if (errEl) errEl.textContent = "";
    var files = reviewFiles(form);
    var photos = files.filter(function (f) { return (f.type || "").indexOf("video/") !== 0; });
    var videos = files.filter(function (f) { return (f.type || "").indexOf("video/") === 0; });
    if (photos.length > 4 || videos.length > 1) {
      if (errEl) errEl.textContent = "Add up to 4 photos and 1 video.";
      return;
    }
    form.dataset.busy = "1";
    files.reduce(function (chain, file) {
      return chain.then(function (saved) {
        return uploadReviewFile(file, pid).then(function (item) {
          if (item.login) {
            window.location.href = base() + "/login?next=" + encodeURIComponent(window.location.pathname);
            throw new Error("login");
          }
          saved.push(item);
          return saved;
        });
      });
    }, Promise.resolve([])).then(function (media) {
      return api("/api/reviews", "POST", {
        product_id: pid,
        rating: rating,
        title: title,
        body: body,
        guest_name: guestName,
        guest_email: guestEmail,
        media: media
      });
    }).then(function (r) {
      form.dataset.busy = "0";
      if (r.status === 401) {
        window.location.href = base() + "/login?next=" + encodeURIComponent(window.location.pathname);
        return;
      }
      if (!r.ok) {
        if (errEl) errEl.textContent = r.data.error || "Could not submit review.";
        return;
      }
      var box = form.closest("[data-review-wrap]");
      if (box) {
        form.classList.add("hidden");
        var ok = box.querySelector("[data-review-done]");
        if (ok) {
          if (r.data && r.data.status === "approved") {
            ok.textContent = "Thanks — your review is live.";
          }
          ok.classList.remove("hidden");
        }
        var openBtn = box.querySelector("[data-review-open]");
        if (openBtn) {
          openBtn.classList.remove("hidden");
          openBtn.textContent = "Write another review";
        }
        form.reset();
        var preview = form.querySelector("[data-review-media-preview]");
        if (preview) preview.innerHTML = "";
        form.classList.add("hidden");
        form.dataset.busy = "0";
        if (r.data && r.data.status === "approved") {
          window.setTimeout(function () { window.location.reload(); }, 700);
        }
      }
    }).catch(function (err) {
      form.dataset.busy = "0";
      if (err && err.message === "login") return;
      if (errEl) errEl.textContent = (err && err.message) || "Could not submit review.";
    });
  });

  document.addEventListener("click", function (e) {
    var more = e.target.closest("[data-review-more]");
    if (more) {
      var text = more.parentElement && more.parentElement.querySelector("[data-review-text]");
      if (text) {
        var clamped = text.classList.toggle("line-clamp-4");
        more.textContent = clamped ? "Read more" : "Show less";
      }
      return;
    }
    var open = e.target.closest("[data-review-open]");
    if (open) {
      var wrap = open.closest("[data-review-wrap]");
      var form = wrap && wrap.querySelector("[data-review-form]");
      if (form) form.classList.remove("hidden");
      open.classList.add("hidden");
      return;
    }
    var close = e.target.closest("[data-review-close]");
    if (close) {
      var wrap2 = close.closest("[data-review-wrap]");
      var form2 = wrap2 && wrap2.querySelector("[data-review-form]");
      var open2 = wrap2 && wrap2.querySelector("[data-review-open]");
      if (form2) form2.classList.add("hidden");
      if (open2) open2.classList.remove("hidden");
      return;
    }
    var star = e.target.closest("[data-review-star]");
    if (star) {
      var form3 = star.closest("[data-review-form]");
      if (!form3) return;
      var n = Number(star.getAttribute("data-review-star") || 5);
      var inp = form3.querySelector("[name=rating]");
      if (inp) inp.value = String(n);
      form3.querySelectorAll("[data-review-star]").forEach(function (s) {
        var i = Number(s.getAttribute("data-review-star") || 0);
        s.classList.toggle("text-amber-400", i <= n);
        s.classList.toggle("fill-amber-400", i <= n);
        s.classList.toggle("text-border", i > n);
      });
    }
  });

  function paintHeaderWishCount(n) {
    n = Number(n) || 0;
    document.querySelectorAll("[data-wishlist-count]").forEach(function (el) {
      el.hidden = n <= 0;
      el.textContent = String(n);
    });
  }

  function refreshHeaderWishCount() {
    if (!document.querySelector("[data-wishlist-count]")) return;
    if (!isCustomer()) {
      paintHeaderWishCount(guestIds().length);
      return;
    }
    api("/api/wishlist", "GET").then(function (r) {
      if (!r.ok) return;
      var ids = (r.data && r.data.ids) || [];
      paintHeaderWishCount(Array.isArray(ids) ? ids.length : 0);
    }).catch(function () {});
  }

  function paintHeartsFromGuestStore() {
    if (isCustomer()) return;
    var ids = guestIds();
    document.querySelectorAll("[data-wish-toggle]").forEach(function (btn) {
      var id = Number(btn.getAttribute("data-product-id") || 0);
      paintHeart(btn, ids.indexOf(id) !== -1);
    });
    refreshHeaderWishCount();
  }

  function bootHearts() {
    mergeGuestToAccount();
    if (isCustomer()) {
      document.querySelectorAll("[data-wish-toggle]").forEach(function (btn) {
        paintHeart(btn, btn.getAttribute("data-on") === "1");
      });
      refreshHeaderWishCount();
      return;
    }
    paintHeartsFromGuestStore();
  }

  document.addEventListener("DOMContentLoaded", bootHearts);
  window.addEventListener("load", paintHeartsFromGuestStore);
  var heartTries = 0;
  var heartTimer = window.setInterval(function () {
    heartTries += 1;
    if (document.querySelector("[data-wish-toggle]") || heartTries > 40) {
      window.clearInterval(heartTimer);
      paintHeartsFromGuestStore();
    }
  }, 120);

  window.addEventListener("ashwa-wishlist", function (e) {
    var d = e.detail || {};
    if (!d.productId) return;
    document.querySelectorAll('[data-wish-toggle][data-product-id="' + d.productId + '"]').forEach(function (b) {
      paintHeart(b, !!d.on);
    });
    refreshHeaderWishCount();
  });
})();
