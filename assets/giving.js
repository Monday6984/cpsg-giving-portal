/* CPSG Giving Portal — shared front-end settings and helpers.
   Edit GIVING below to change preset amounts, impact lines and fund options.
   Keep these in step with private/config.php, which is what the server trusts. */
window.GIVING = {
  currency: "NGN",
  minAmount: 1000,               // naira; must match config.php
  heroAmounts: [5000, 10000, 25000],
  checkoutAmounts: [5000, 10000, 25000, 50000, 100000],
  defaultAmount: 25000,
  defaultFrequency: "monthly",
  // What each amount makes possible. CPSG to confirm real unit costs.
  // Verb phrases: shown as "Your gift ..." or "N25,000 a month ...".
  impact: [
    { min: 250000, once: "funds an advisory clinic for one agency's board.", monthly: "funds an advisory clinic for one agency's board every month." },
    { min: 100000, once: "supports a research brief on public sector boards.", monthly: "supports a research brief on public sector boards every month." },
    { min: 25000,  once: "sponsors one public servant's seat on a CPSG training.", monthly: "sponsors one public servant's training seat every month." },
    { min: 10000,  once: "puts a practical governance handbook in a director's hands.", monthly: "puts a governance handbook in a director's hands every month." },
    { min: 0,      once: "helps CPSG train, publish, advise and convene.", monthly: "helps CPSG train, publish, advise and convene all year." }
  ],
  funds: {
    general: "Where it is needed most",
    training: "Training and capacity building",
    research: "Research and publications",
    events: "Events and convening",
    advisory: "Board advisory"
  }
};

/* Paystack local fee: 1.5% + N100, N100 waived under N2,500, capped at N2,000.
   Returns the total a donor pays so that CPSG receives `net` in full. */
window.grossUp = function (net) {
  net = Math.round(net);
  if (!(net > 0)) return 0;
  var g = Math.ceil(net / 0.985);
  if (g >= 2500) g = Math.ceil((net + 100) / 0.985);
  if (g - net > 2000) g = net + 2000;
  return g;
};

window.naira = function (n) {
  return "₦" + Math.round(n).toLocaleString("en-NG");
};

window.impactFor = function (amount, freq) {
  var list = window.GIVING.impact;
  for (var i = 0; i < list.length; i++) {
    if (amount >= list[i].min) return list[i][freq === "monthly" ? "monthly" : "once"];
  }
  return "";
};

/* Mobile menu + footer year */
document.addEventListener("DOMContentLoaded", function () {
  var t = document.getElementById("menu-toggle"), n = document.getElementById("site-nav");
  if (t && n) {
    t.addEventListener("click", function () {
      var open = n.classList.toggle("is-open");
      t.setAttribute("aria-expanded", open);
    });
    n.addEventListener("click", function (e) {
      if (e.target.closest("a")) { n.classList.remove("is-open"); t.setAttribute("aria-expanded", "false"); }
    });
  }
  document.querySelectorAll("[data-year]").forEach(function (el) { el.textContent = new Date().getFullYear(); });

  /* Bank-transfer-only mode while Paystack is switched off in private/config.php */
  if (!document.getElementById("gift-form")) {
    fetch("api/settings.php").then(function (r) { return r.ok ? r.json() : null; }).then(function (s) {
      if (s && s.ok && s.paystack === false) document.body.classList.add("transfer-mode");
    }).catch(function () {});
  }

  /* Hero gift widget on the landing page */
  var w = document.getElementById("hero-gift");
  if (!w) return;
  var state = { freq: window.GIVING.defaultFrequency, amount: window.GIVING.defaultAmount };
  var freqBtns = w.querySelectorAll("[data-freq]");
  var amtBtns = w.querySelectorAll("[data-amount]");
  var other = w.querySelector(".other"), otherInput = w.querySelector("#hero-other");
  var line = w.querySelector(".impact-line"), go = w.querySelector("#hero-donate");

  function render() {
    freqBtns.forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.freq === state.freq); });
    amtBtns.forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.amount === String(state.isOther ? "other" : state.amount)); });
    other.classList.toggle("is-shown", !!state.isOther);
    var amt = state.amount || 0;
    line.textContent = amt >= window.GIVING.minAmount
      ? window.naira(amt) + (state.freq === "monthly" ? " a month " : " ") + window.impactFor(amt, state.freq)
      : "Enter at least " + window.naira(window.GIVING.minAmount) + ".";
    go.href = "give.html?freq=" + state.freq + (amt ? "&amount=" + amt : "");
  }
  freqBtns.forEach(function (b) { b.addEventListener("click", function () { state.freq = b.dataset.freq; render(); }); });
  amtBtns.forEach(function (b) {
    b.addEventListener("click", function () {
      if (b.dataset.amount === "other") { state.isOther = true; state.amount = parseInt(otherInput.value, 10) || 0; render(); otherInput.focus(); }
      else { state.isOther = false; state.amount = parseInt(b.dataset.amount, 10); render(); }
    });
  });
  otherInput.addEventListener("input", function () { state.amount = parseInt(otherInput.value.replace(/\D/g, ""), 10) || 0; render(); });
  render();
});
