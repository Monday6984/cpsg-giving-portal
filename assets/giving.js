/* CPSG Giving Portal — shared front-end settings and helpers.
   The server (private/config.php via api/settings.php) is the source of truth for
   minimums, exchange rates and bank details; the values below are fallbacks. */
window.GIVING = {
  defaultCurrency: "USD",
  defaultFrequency: "monthly",
  minNaira: 10000,          // smallest gift, in naira; other currencies use the naira equivalent
  maxNaira: 50000000,
  // rate = naira per 1 unit (CBN official, 30 Nov 2026). Update in private/config.php.
  currencies: {
    NGN: { symbol: "₦", name: "Nigerian naira", rate: 1 },
    USD: { symbol: "$", name: "US dollar", rate: 1367 },
    GBP: { symbol: "£", name: "British pound", rate: 1793 },
    EUR: { symbol: "€", name: "Euro", rate: 1497 },
    CAD: { symbol: "C$", name: "Canadian dollar", rate: 980 }
  },
  funds: {
    general: "Where it is needed most",
    training: "Training and capacity building",
    research: "Research and publications",
    events: "Events and convening",
    advisory: "Board advisory"
  },
  thanksLine: "Thank you. Your gift supports CPSG's training, research and advisory work."
};

window.cur = function (code) { return window.GIVING.currencies[code] || window.GIVING.currencies.NGN; };

window.money = function (n, code) {
  code = code || "NGN";
  return window.cur(code).symbol + Math.round(n || 0).toLocaleString("en-NG");
};
window.naira = function (n) { return window.money(n, "NGN"); };

/* Smallest gift in a currency: the naira minimum converted and rounded up. */
window.minFor = function (code) {
  var c = window.cur(code);
  if (c.min) return c.min;
  return code === "NGN" ? window.GIVING.minNaira : Math.ceil(window.GIVING.minNaira / c.rate);
};
window.maxFor = function (code) {
  return code === "NGN" ? window.GIVING.maxNaira : Math.floor(window.GIVING.maxNaira / window.cur(code).rate);
};

/* Paystack local fee: 1.5% + N100, N100 waived under N2,500, capped at N2,000.
   Returns the total a donor pays so that CPSG receives `net` in full (naira only). */
window.grossUp = function (net) {
  net = Math.round(net);
  if (!(net > 0)) return 0;
  var g = Math.ceil(net / 0.985);
  if (g >= 2500) g = Math.ceil((net + 100) / 0.985);
  if (g - net > 2000) g = net + 2000;
  return g;
};

/* Amount inputs: digits only, shown with thousands separators. Returns the number. */
window.bindAmount = function (input, onChange) {
  input.addEventListener("input", function () {
    var digits = input.value.replace(/\D/g, "").slice(0, 12);
    var n = parseInt(digits, 10) || 0;
    input.value = digits ? n.toLocaleString("en-NG") : "";
    onChange(n);
  });
};

/* Fill a <select> with the currencies. */
window.fillCurrencies = function (select, long) {
  select.innerHTML = "";
  Object.keys(window.GIVING.currencies).forEach(function (code) {
    var c = window.GIVING.currencies[code], o = document.createElement("option");
    o.value = code;
    o.textContent = c.symbol + " " + code + (long ? ", " + c.name : "");
    select.appendChild(o);
  });
};

/* Apply server settings (rates, minimums) once loaded. */
window.applyServerCurrencies = function (s) {
  if (!s || !s.currencies) return;
  Object.keys(s.currencies).forEach(function (code) {
    var sc = s.currencies[code], c = window.GIVING.currencies[code];
    if (!c) return;
    if (sc.rate) c.rate = sc.rate;
    if (sc.min) c.min = sc.min;
    c.hasAccount = !!sc.has_account;
  });
  if (s.min_amount) window.GIVING.minNaira = s.min_amount;
};

document.addEventListener("DOMContentLoaded", function () {
  /* Mobile menu + footer year */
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

  if (document.getElementById("gift-form")) return; // checkout.js handles the give page

  /* Landing page: hero gift box */
  var w = document.getElementById("hero-gift");
  var state = { freq: window.GIVING.defaultFrequency, currency: window.GIVING.defaultCurrency, amount: 0 };
  var curSel, amtInput, hint, go, freqBtns;

  function render() {
    if (!w) return;
    freqBtns.forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.freq === state.freq); });
    var min = window.minFor(state.currency);
    if (state.amount && state.amount < min) {
      hint.textContent = "The minimum gift is " + window.money(min, state.currency) + (state.currency !== "NGN" ? " (about " + window.naira(window.GIVING.minNaira) + ")" : "") + ".";
      hint.classList.add("is-warn");
    } else {
      hint.textContent = hint.dataset.default;
      hint.classList.remove("is-warn");
    }
    go.href = "give.html?freq=" + state.freq + "&currency=" + state.currency + (state.amount ? "&amount=" + state.amount : "");
  }

  if (w) {
    curSel = w.querySelector("#hero-currency");
    amtInput = w.querySelector("#hero-amount");
    hint = w.querySelector(".amount-hint");
    go = w.querySelector("#hero-donate");
    freqBtns = w.querySelectorAll("[data-freq]");
    hint.dataset.default = hint.textContent;
    window.fillCurrencies(curSel, false);
    curSel.value = state.currency;
    freqBtns.forEach(function (b) { b.addEventListener("click", function () { state.freq = b.dataset.freq; render(); }); });
    curSel.addEventListener("change", function () { state.currency = curSel.value; render(); });
    window.bindAmount(amtInput, function (v) { state.amount = v; render(); });
    amtInput.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); go.click(); } });
    render();
  }

  /* Server settings: payment mode and live rates */
  fetch("api/settings.php", { cache: "no-store" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (s) {
    if (!s || !s.ok) return;
    if (s.paystack === false) document.body.classList.add("transfer-mode");
    window.applyServerCurrencies(s);
    render();
  }).catch(function () {});
});
