/**
 * Progressive enhancement: submit login forms via fetch (no full reload).
 * Keeps native POST as no-JS fallback.
 */
(function () {
  function csrfFrom(form) {
    return (
      form.querySelector('input[name="_csrf"]')?.value ||
      document.querySelector('meta[name="csrf-token"]')?.content ||
      window.ASHWA_CSRF ||
      ""
    );
  }

  function setCsrf(form, token) {
    if (!token) return;
    window.ASHWA_CSRF = token;
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) meta.setAttribute("content", token);
    const input = form.querySelector('input[name="_csrf"]');
    if (input) input.value = token;
  }

  function ensureErrorEl(form) {
    let el = form.querySelector("[data-login-error]");
    if (el) return el;
    el = document.createElement("p");
    el.setAttribute("data-login-error", "");
    el.className = "rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500";
    el.hidden = true;
    form.insertBefore(el, form.firstChild);
    return el;
  }

  function showError(errEl, data) {
    errEl.replaceChildren();
    const msg = (data && data.error) || "Could not log in.";
    if (data && data.code === "wrong_role" && data.alt_login) {
      // "This is a seller account — use Seller login." → text + real link
      const parts = String(msg).split(/\s*[—–-]\s*use\s+/i);
      errEl.appendChild(document.createTextNode(parts[0].replace(/\s+$/, "") || msg));
      errEl.appendChild(document.createTextNode(" — "));
      const a = document.createElement("a");
      a.href = data.alt_login;
      a.className = "font-semibold underline underline-offset-2";
      a.textContent = data.alt_label || parts[1] || "Seller login";
      errEl.appendChild(a);
    } else {
      errEl.textContent = msg;
    }
    errEl.hidden = false;
  }

  function formBody(form) {
    // Explicit fields — never rely solely on FormData→URLSearchParams quirks.
    const body = new URLSearchParams();
    const csrf = csrfFrom(form);
    if (csrf) body.set("_csrf", csrf);
    const id =
      form.querySelector('[name="email"], [name="id"]') ||
      form.querySelector('input[type="email"], input[autocomplete="username"]');
    const password = form.querySelector('[name="password"]');
    const next = form.querySelector('[name="next"]');
    const remember = form.querySelector('[name="remember"]');
    if (id && id.name) body.set(id.name, id.value || "");
    if (password) body.set("password", password.value || "");
    if (next) body.set("next", next.value || "");
    if (remember && remember.checked) body.set("remember", remember.value || "1");
    // Include any other named inputs (hidden fields) without overriding the above.
    new FormData(form).forEach((value, key) => {
      if (!body.has(key) && typeof value === "string") body.set(key, value);
    });
    return body;
  }

  function bind(form) {
    if (!form || form.dataset.ajaxLogin === "1") return;
    form.dataset.ajaxLogin = "1";
    form.addEventListener("submit", async function (e) {
      e.preventDefault();
      const btn = form.querySelector('button[type="submit"]');
      const errEl = ensureErrorEl(form);
      errEl.hidden = true;
      errEl.replaceChildren();
      const emailInput = form.querySelector('[name="email"], [name="id"]');
      if (btn) {
        btn.disabled = true;
        btn.dataset.label = btn.dataset.label || btn.innerHTML;
        btn.innerHTML = "Signing in…";
      }
      try {
        const body = formBody(form);
        const csrf = body.get("_csrf") || "";
        const res = await fetch(form.action || location.href, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "X-Requested-With": "fetch",
            "Content-Type": "application/x-www-form-urlencoded",
            ...(csrf ? { "X-CSRF-TOKEN": csrf } : {}),
          },
          body,
        });
        const raw = await res.text();
        let data = {};
        try { data = raw ? JSON.parse(raw) : {}; } catch (_) {
          showError(errEl, { error: res.status === 429 ? "Too many attempts. Please wait a few minutes." : "Could not log in. Refresh and try again." });
          if (emailInput) emailInput.focus();
          return;
        }
        if (data.csrf) setCsrf(form, data.csrf);
        if (!res.ok || !data.ok) {
          showError(errEl, data);
          if (emailInput) emailInput.focus();
          return;
        }
        location.assign(data.redirect || form.getAttribute("data-next") || "/");
      } catch (err) {
        errEl.textContent = "Network error. Please try again.";
        errEl.hidden = false;
      } finally {
        if (btn) {
          btn.disabled = false;
          if (btn.dataset.label) btn.innerHTML = btn.dataset.label;
        }
      }
    });
  }

  document.querySelectorAll("form[data-login-form]").forEach(bind);
})();
