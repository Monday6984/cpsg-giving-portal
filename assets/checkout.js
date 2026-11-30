/* CPSG Giving Portal — checkout (give.html) */
(function () {
  var G = window.GIVING;
  var form = document.getElementById("gift-form");
  var $ = function (id) { return document.getElementById(id); };
  var params = new URLSearchParams(location.search);

  var state = {
    step: 1,
    freq: params.get("freq") === "once" ? "once" : (params.get("freq") === "monthly" ? "monthly" : G.defaultFrequency),
    amount: parseInt(params.get("amount"), 10) || G.defaultAmount,
    isOther: false,
    reference: null
  };
  if (G.checkoutAmounts.indexOf(state.amount) === -1) state.isOther = true;

  var settings = { bank: null, minAmount: G.minAmount, live: false, paystack: true };

  /* Build amount buttons and fund options */
  var amountsEl = $("amounts");
  G.checkoutAmounts.concat(["other"]).forEach(function (a) {
    var b = document.createElement("button");
    b.type = "button"; b.dataset.amount = a;
    b.textContent = a === "other" ? "Other" : window.naira(a);
    amountsEl.appendChild(b);
  });
  var fundSel = $("fund");
  Object.keys(G.funds).forEach(function (k) {
    var o = document.createElement("option"); o.value = k; o.textContent = G.funds[k]; fundSel.appendChild(o);
  });
  if (params.get("fund") && G.funds[params.get("fund")]) fundSel.value = params.get("fund");
  if (params.get("honour") === "1") { $("in-honour").checked = true; }
  if (state.isOther) $("other-amount").value = state.amount;

  function total() { return $("cover-fee").checked ? window.grossUp(state.amount) : state.amount; }

  function render() {
    document.querySelectorAll("[data-freq]").forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.freq === state.freq); });
    amountsEl.querySelectorAll("button").forEach(function (b) {
      b.setAttribute("aria-pressed", state.isOther ? b.dataset.amount === "other" : b.dataset.amount === String(state.amount));
    });
    $("other-wrap").classList.toggle("is-shown", state.isOther);
    $("honour-fields").hidden = !$("in-honour").checked;

    var amt = state.amount, monthly = state.freq === "monthly", t = total();
    var ok = amt >= settings.minAmount;
    $("impact").textContent = ok ? window.naira(amt) + (monthly ? " a month " : " ") + window.impactFor(amt, state.freq) : "The minimum gift is " + window.naira(settings.minAmount) + ".";
    $("sum-total").textContent = window.naira(ok ? t : 0);
    var feeTxt = $("cover-fee").checked && ok ? ", including the processing fee" : "";
    $("sum-sub").textContent = (monthly ? "every month" : "one-off gift") + feeTxt;
    $("sum-year").textContent = monthly && ok ? "That is " + window.naira(t * 12) + " over a year." : "";
    $("sum-impact").textContent = ok ? "Your gift " + window.impactFor(amt, state.freq) : "";
    $("sum-circle").textContent = monthly ? "You will join the Stewards' Circle." : "";
    $("sum-cancel").hidden = !monthly;
    $("pay-btn").textContent = "Pay " + window.naira(t) + (monthly ? " monthly" : "") + " securely";
    if (!settings.paystack) $("sum-sub").textContent = monthly ? "every month, by standing order" : "one-off gift by bank transfer";
  }

  function data() {
    return {
      frequency: state.freq,
      amount: state.amount,
      cover_fee: $("cover-fee").checked,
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
      if (!(d.amount >= settings.minAmount)) { showErr(1, "Choose an amount of at least " + window.naira(settings.minAmount) + "."); return false; }
      if (d.amount > 50000000) { showErr(1, "For gifts above " + window.naira(50000000) + ", please contact the giving desk."); return false; }
      if (d.in_honour && !d.honour_name) { mark($("honour-name"), true); showErr(1, "Add the name of the person you are honouring."); return false; }
      if (d.honour_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.honour_email)) { mark($("honour-email"), true); showErr(1, "Check their email address."); return false; }
    }
    if (step === 2) {
      var bad = [];
      [["first-name", d.first_name], ["last-name", d.last_name]].forEach(function (f) { var b = !f[1]; mark($(f[0]), b); if (b) bad.push(f[0]); });
      var em = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email); mark($("email"), !em);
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
    row(dl, "Gift", window.naira(total()) + (d.frequency === "monthly" ? " every month" : " once"));
    if (d.cover_fee) row(dl, "Includes fee", window.naira(total() - d.amount));
    row(dl, "Directed to", G.funds[d.fund]);
    row(dl, "Name", d.first_name + " " + d.last_name);
    row(dl, "Email", d.email);
    if (d.in_honour) row(dl, "In honour of", d.honour_name);
    buildTransfer();
  }

  function makeRef() {
    var n = new Date(), p = function (x) { return String(x).padStart(2, "0"); };
    var rnd = Math.floor(Math.random() * 9000 + 1000);
    return "CPSG-" + String(n.getFullYear()).slice(2) + p(n.getMonth() + 1) + p(n.getDate()) + "-" + rnd;
  }
  function buildTransfer() {
    var box = $("transfer-box");
    if (!settings.bank) { box.hidden = true; return; }
    box.hidden = false;
    if (!state.reference) state.reference = makeRef();
    var dl = $("bank"); dl.innerHTML = "";
    [["Bank", settings.bank.bank_name], ["Account name", settings.bank.account_name], ["Account number", settings.bank.account_number], ["Reference", state.reference], ["Amount", window.naira(state.amount)]].forEach(function (r) {
      var div = document.createElement("div"), dt = document.createElement("dt"), dd = document.createElement("dd"), b = document.createElement("button");
      dt.textContent = r[0]; dd.textContent = r[1]; b.type = "button"; b.className = "copy"; b.textContent = "Copy";
      b.addEventListener("click", function () { copy(r[1].replace(/^₦/, "").replace(/,/g, r[0] === "Amount" ? "" : ","), b); });
      div.appendChild(dt); div.appendChild(dd); div.appendChild(b); dl.appendChild(div);
    });
    $("transfer-note").textContent = "Transfer " + window.naira(state.amount) + " (no processing fee applies) and use the reference exactly so we can match your gift." +
      (state.freq === "monthly" ? " For monthly gifts, set up a standing order with your bank using the same reference." : "");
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
  amountsEl.addEventListener("click", function (e) {
    var b = e.target.closest("button"); if (!b) return;
    if (b.dataset.amount === "other") { state.isOther = true; state.amount = parseInt($("other-amount").value.replace(/\D/g, ""), 10) || 0; render(); $("other-amount").focus(); }
    else { state.isOther = false; state.amount = parseInt(b.dataset.amount, 10); render(); }
  });
  $("other-amount").addEventListener("input", function (e) {
    var v = e.target.value.replace(/\D/g, ""); e.target.value = v; state.amount = parseInt(v, 10) || 0; render();
  });
  ["cover-fee", "in-honour"].forEach(function (id) { $(id).addEventListener("change", render); });
  form.addEventListener("input", function (e) { if (e.target.getAttribute("aria-invalid") === "true") mark(e.target, false); });
  document.querySelectorAll("[data-next]").forEach(function (b) {
    b.addEventListener("click", function () { var n = parseInt(b.dataset.next, 10); if (validate(n - 1)) go(n); });
  });
  document.querySelectorAll("[data-back]").forEach(function (b) { b.addEventListener("click", function () { go(parseInt(b.dataset.back, 10)); }); });

  form.addEventListener("submit", async function (e) {
    e.preventDefault();
    if (!validate(1)) return go(1);
    if (!validate(2)) return go(2);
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

  /* Load server settings (bank details, minimum). Falls back to defaults in a static preview. */
  var isPreview = /claude\.ai|claudeusercontent|^file:/.test(location.href) || location.hostname === "";
  fetch("api/settings.php", { cache: "no-store" }).then(function (r) {
    return r.json().catch(function () { return { ok: false, error: "The payment server returned an error (HTTP " + r.status + ")." }; });
  }).then(function (s) {
    if (!s || !s.ok) { settings.loadError = (s && s.error) || "The payment server could not be reached."; return; }
    settings.live = true;
    settings.minAmount = s.min_amount || settings.minAmount;
    settings.bank = s.bank || null;
    settings.paystack = s.paystack !== false;
    if (!settings.paystack) {
      document.body.classList.add("transfer-mode");
      $("cover-fee").checked = false;          // no processing fee on a direct transfer
      $("transfer-box").open = true;
      $("transfer-box").querySelector("summary").textContent = "Pay by bank transfer";
    }
    render(); if (state.step === 3) buildTransfer();
  }).catch(function () { settings.loadError = "The payment server could not be reached."; });

  function offlineMessage() {
    if (isPreview) return "Payments are not connected in this preview. Once the portal is on the CPSG server, this button opens Paystack's secure checkout.";
    return "We could not start your payment just now. Please try again in a few minutes, or contact info@publicsecgov.org." + (settings.loadError ? " (" + settings.loadError + ")" : "");
  }

  render();
})();
