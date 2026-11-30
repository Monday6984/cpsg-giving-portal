/* CPSG Giving Portal — checkout (give.html) */
(function () {
  var G = window.GIVING;
  var form = document.getElementById("gift-form");
  var $ = function (id) { return document.getElementById(id); };
  var params = new URLSearchParams(location.search);
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  var state = {
    step: 1,
    freq: params.get("freq") === "once" ? "once" : (params.get("freq") === "monthly" ? "monthly" : G.defaultFrequency),
    currency: G.currencies[params.get("currency")] ? params.get("currency") : G.defaultCurrency,
    amount: parseInt(params.get("amount"), 10) || 0,
    reference: null
  };

  // Paystack is on unless the server says otherwise. Accounts come from the server.
  var settings = { live: false, paystack: true, accounts: {} };

  /* Fields */
  var curSel = $("currency"), amtInput = $("amount"), hint = $("amount-hint"), fundSel = $("fund");
  var hintDefault = hint.textContent;
  window.fillCurrencies(curSel, window.innerWidth > 600);
  curSel.value = state.currency;
  if (state.amount) amtInput.value = state.amount.toLocaleString("en-NG");
  Object.keys(G.funds).forEach(function (k) {
    var o = document.createElement("option"); o.value = k; o.textContent = G.funds[k]; fundSel.appendChild(o);
  });
  if (params.get("fund") && G.funds[params.get("fund")]) fundSel.value = params.get("fund");
  if (params.get("honour") === "1") $("in-honour").checked = true;

  /* Card payment (Paystack) is naira only; everything else is a direct transfer. */
  function byCard() { return settings.paystack && state.currency === "NGN"; }
  function feeOn() { return byCard() && $("cover-fee").checked; }
  function total() { return feeOn() ? window.grossUp(state.amount) : state.amount; }
  function m(n) { return window.money(n, state.currency); }
  function account() { return settings.accounts[state.currency] || null; }

  function render() {
    document.body.classList.toggle("transfer-mode", !byCard());
    document.querySelectorAll("[data-freq]").forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.freq === state.freq); });
    $("honour-fields").hidden = !$("in-honour").checked;

    var amt = state.amount, monthly = state.freq === "monthly", t = total();
    var min = window.minFor(state.currency), ok = amt >= min;
    if (amt && !ok) {
      hint.textContent = "The minimum gift is " + m(min) + (state.currency !== "NGN" ? " (about " + window.naira(G.minNaira) + ")" : "") + ".";
      hint.classList.add("is-warn");
    } else { hint.textContent = hintDefault; hint.classList.remove("is-warn"); }

    $("sum-total").textContent = m(ok ? t : 0);
    var how = byCard() ? (monthly ? "every month" : "one-off gift") : (monthly ? "every month, by standing order" : "one-off gift by bank transfer");
    $("sum-sub").textContent = how + (feeOn() && ok ? ", including the processing fee" : "");
    $("sum-year").textContent = monthly && ok ? "That is " + m(t * 12) + " over a year." : "";
    $("sum-equiv").textContent = state.currency !== "NGN" && ok ? "About " + window.naira(amt * window.cur(state.currency).rate) + " at today's rate." : "";
    $("sum-impact").textContent = G.thanksLine;
    $("sum-circle").textContent = monthly ? "You will join the Stewards' Circle." : "";
    $("sum-cancel").hidden = !monthly;
    $("pay-btn").textContent = "Pay " + m(t) + (monthly ? " monthly" : "") + " securely";
    if (state.step === 3) buildReview();
  }

  function data() {
    return {
      frequency: state.freq,
      currency: state.currency,
      amount: state.amount,
      cover_fee: feeOn(),
      fund: fundSel.value,
      in_honour: $("in-honour").checked,
      honour_name: $("honour-name").value.trim(),
      honour_email: $("honour-email").value.trim(),
      honour_message: $("honour-message").value.trim(),
      first_name: $("first-name").value.trim(),
      last_name: $("last-name").value.trim(),
      email: $("email").value.trim(),
      phone: $("phone").value.trim(),
      organisation: $("organisation").value.trim(),
      anonymous: $("anonymous").checked,
      updates: $("updates").checked
    };
  }

  function showErr(step, msg) { var e = $("err-" + step); e.textContent = msg || ""; e.hidden = !msg; }
  function mark(el, bad) { el.setAttribute("aria-invalid", bad ? "true" : "false"); }

  function validate(step) {
    var d = data();
    if (step === 1) {
      var min = window.minFor(d.currency), max = window.maxFor(d.currency);
      if (!(d.amount >= min)) { mark(amtInput, true); showErr(1, d.amount ? "The minimum gift is " + m(min) + "." : "Enter the amount you would like to give."); amtInput.focus(); return false; }
      if (d.amount > max) { mark(amtInput, true); showErr(1, "For gifts above " + m(max) + ", please contact the giving desk at info@publicsecgov.org."); return false; }
      mark(amtInput, false);
      if (d.in_honour && !d.honour_name) { mark($("honour-name"), true); showErr(1, "Add the name of the person you are honouring."); return false; }
      if (d.honour_email && !EMAIL.test(d.honour_email)) { mark($("honour-email"), true); showErr(1, "Check their email address."); return false; }
    }
    if (step === 2) {
      var bad = [];
      [["first-name", d.first_name], ["last-name", d.last_name]].forEach(function (f) { var b = !f[1]; mark($(f[0]), b); if (b) bad.push(f[0]); });
      var em = EMAIL.test(d.email); mark($("email"), !em);
      if (bad.length || !em) { showErr(2, !em && !bad.length ? "Enter a valid email address for your receipt." : "Fill in your name and a valid email address."); return false; }
    }
    showErr(step, ""); return true;
  }

  function go(step) {
    state.step = step;
    document.querySelectorAll(".step-pane").forEach(function (p) { p.hidden = p.dataset.step !== String(step); });
    document.querySelectorAll("[data-step-label]").forEach(function (li) {
      var n = parseInt(li.dataset.stepLabel, 10);
      li.classList.toggle("done", n < step);
      if (n === step) li.setAttribute("aria-current", "step"); else li.removeAttribute("aria-current");
    });
    if (step === 3) buildReview();
    form.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  function row(dl, k, v) {
    var div = document.createElement("div"), dt = document.createElement("dt"), dd = document.createElement("dd");
    dt.textContent = k; dd.textContent = v; div.appendChild(dt); div.appendChild(dd); dl.appendChild(div);
  }
  function buildReview() {
    var d = data(), dl = $("review"); dl.innerHTML = "";
    row(dl, "Gift", m(total()) + (d.frequency === "monthly" ? " every month" : " once"));
    if (d.cover_fee) row(dl, "Includes fee", m(total() - d.amount));
    row(dl, "Directed to", G.funds[d.fund]);
    row(dl, "Name", d.first_name + " " + d.last_name);
    row(dl, "Email", d.email);
    if (d.in_honour) row(dl, "In honour of", d.honour_name);
    buildTransfer();
  }

  function makeRef() {
    var n = new Date(), p = function (x) { return String(x).padStart(2, "0"); };
    return "CPSG-" + String(n.getFullYear()).slice(2) + p(n.getMonth() + 1) + p(n.getDate()) + "-" + Math.floor(Math.random() * 9000 + 1000);
  }

  function buildTransfer() {
    var box = $("transfer-box"), acct = account(), dl = $("bank"), intl = $("intl-note"), sent = $("sent-btn");
    if (!settings.live) { box.hidden = true; return; }
    if (!state.reference) state.reference = makeRef();
    box.hidden = byCard() && !acct;
    box.open = !byCard();
    box.querySelector("summary").textContent = byCard() ? "Prefer a direct bank transfer?" : "Pay by bank transfer";
    dl.innerHTML = "";
    intl.hidden = true;

    if (acct) {
      var rows = [["Bank", acct.bank_name], ["Account name", acct.account_name], ["Account number", acct.account_number]];
      if (acct.swift) rows.push(["SWIFT / BIC", acct.swift]);
      if (acct.iban) rows.push(["IBAN", acct.iban]);
      if (acct.sort_code) rows.push(["Sort code", acct.sort_code]);
      rows.push(["Reference", state.reference], ["Amount", m(state.amount)]);
      rows.forEach(function (r) {
        var div = document.createElement("div"), dt = document.createElement("dt"), dd = document.createElement("dd"), b = document.createElement("button");
        dt.textContent = r[0]; dd.textContent = r[1]; b.type = "button"; b.className = "copy"; b.textContent = "Copy";
        b.addEventListener("click", function () { copy(r[0] === "Amount" ? String(state.amount) : r[1], b); });
        div.appendChild(dt); div.appendChild(dd); div.appendChild(b); dl.appendChild(div);
      });
      $("transfer-note").textContent = "Transfer " + m(state.amount) + " (no processing fee applies) and use the reference exactly so we can match your gift." +
        (state.freq === "monthly" ? " For monthly gifts, set up a standing order with your bank using the same reference." : "");
      $("transfer-note").hidden = false;
      sent.textContent = "I have sent the transfer";
    } else {
      // No account for this currency yet: record the pledge and let the giving desk send instructions.
      $("transfer-note").hidden = true;
      intl.hidden = false;
      intl.innerHTML = "";
      var b1 = document.createElement("b"); b1.textContent = "Giving " + m(state.amount) + " from abroad";
      var p1 = document.createElement("span"); p1.textContent = "Our " + state.currency + " account details are being finalised. Click the button below and our giving desk will email you the transfer instructions for your gift, usually within one working day.";
      var p2 = document.createElement("span"); p2.textContent = "Your reference: " + state.reference;
      intl.appendChild(b1); intl.appendChild(p1); intl.appendChild(p2);
      sent.textContent = "Email me the transfer details";
    }
  }

  function copy(text, btn) {
    var done = function () { btn.textContent = "Copied"; setTimeout(function () { btn.textContent = "Copy"; }, 1500); };
    if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, function () {}); else done();
  }

  async function post(url, body) {
    var r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
    var j = null; try { j = await r.json(); } catch (e) {}
    if (!r.ok || !j || j.ok === false) throw new Error((j && j.error) || "Something went wrong. Please try again.");
    return j;
  }

  /* Events */
  document.querySelectorAll("[data-freq]").forEach(function (b) { b.addEventListener("click", function () { state.freq = b.dataset.freq; render(); }); });
  curSel.addEventListener("change", function () { state.currency = curSel.value; state.reference = null; render(); });
  window.bindAmount(amtInput, function (v) { state.amount = v; mark(amtInput, false); render(); });
  ["cover-fee", "in-honour"].forEach(function (id) { $(id).addEventListener("change", render); });
  form.addEventListener("input", function (e) { if (e.target.getAttribute("aria-invalid") === "true" && e.target !== amtInput) mark(e.target, false); });
  form.addEventListener("keydown", function (e) {
    if (e.key === "Enter" && e.target.tagName === "INPUT") { e.preventDefault(); var nx = form.querySelector('.step-pane:not([hidden]) [data-next]'); if (nx) nx.click(); }
  });
  document.querySelectorAll("[data-next]").forEach(function (b) {
    b.addEventListener("click", function () { var n = parseInt(b.dataset.next, 10); if (validate(n - 1)) go(n); });
  });
  document.querySelectorAll("[data-back]").forEach(function (b) { b.addEventListener("click", function () { go(parseInt(b.dataset.back, 10)); }); });

  form.addEventListener("submit", async function (e) {
    e.preventDefault();
    if (!validate(1)) return go(1);
    if (!validate(2)) return go(2);
    if (!byCard()) return;
    var btn = $("pay-btn"), label = btn.textContent;
    btn.disabled = true; btn.textContent = "Opening secure checkout…"; showErr(3, "");
    try {
      var res = await post("api/initialize.php", data());
      location.href = res.authorization_url;
    } catch (err) {
      showErr(3, settings.live ? err.message : offlineMessage());
      btn.disabled = false; btn.textContent = label;
    }
  });

  $("sent-btn").addEventListener("click", async function () {
    if (!validate(1)) return go(1);
    if (!validate(2)) return go(2);
    var b = this; b.disabled = true;
    try {
      var d = data(); d.reference = state.reference;
      var res = await post("api/pledge.php", d);
      location.href = "thank-you.php?pledge=" + encodeURIComponent(res.reference);
    } catch (err) {
      showErr(3, settings.live ? err.message : offlineMessage());
      b.disabled = false;
    }
  });

  /* Server settings: payment mode, rates, minimums, bank accounts. */
  var isPreview = /claude\.ai|claudeusercontent|^file:/.test(location.href) || location.hostname === "";
  fetch("api/settings.php", { cache: "no-store" }).then(function (r) {
    return r.json().catch(function () { return { ok: false, error: "The payment server returned an error (HTTP " + r.status + ")." }; });
  }).then(function (s) {
    if (!s || !s.ok) { settings.loadError = (s && s.error) || "The payment server could not be reached."; return; }
    settings.live = true;
    settings.paystack = s.paystack !== false;
    settings.accounts = s.accounts || (s.bank ? { NGN: s.bank } : {});
    window.applyServerCurrencies(s);
    if (!settings.paystack) $("cover-fee").checked = false;
    render();
  }).catch(function () { settings.loadError = "The payment server could not be reached."; });

  function offlineMessage() {
    if (isPreview) return "Payments are not connected in this preview. Once the portal is on the CPSG server, this button opens Paystack's secure checkout.";
    return "We could not start your payment just now. Please try again in a few minutes, or contact info@publicsecgov.org." + (settings.loadError ? " (" + settings.loadError + ")" : "");
  }

  render();
})();
