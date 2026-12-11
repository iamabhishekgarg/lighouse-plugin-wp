/* Billing pop-ups on the owner dashboard (see includes/class-lh-billing.php).
   Change plan, resume, renew, cancel, add / remove / default card – all in one pop-up,
   then the Billing view is refreshed in place from the HTML the server sends back. */
(function ($) {
  "use strict";

  var data = null, mode = "", stripe = null, cardEl = null, clientSecret = "", busy = false;

  function cfg() { return window.LHP || {}; }
  function esc(s) { return $("<div>").text(s == null ? "" : String(s)).html(); }
  function post(action, d) {
    return $.post(cfg().ajax_url, $.extend({ action: action, nonce: cfg().nonce }, d || {}));
  }
  function readData() {
    var raw = $("#view-my-billing").attr("data-ms");
    try { data = raw ? JSON.parse(raw) : null; } catch (e) { data = null; }
  }
  function modalEl() { return document.getElementById("lhp-ms-modal"); }
  function modal() { return bootstrap.Modal.getOrCreateInstance(modalEl()); }
  function setError(msg) { $(".lhp-ms-modal-error").text(msg || "").toggle(!!msg); }
  function setBusy(on, label) {
    busy = on;
    var $b = $("#lhp-ms-modal-go");
    if (on) { $b.data("label", $b.html()).prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2"></span>' + esc(label || "Working…")); }
    else { $b.prop("disabled", false).html($b.data("label") || $b.html()); }
  }

  /* ── Pieces of the pop-up ── */
  function cardsHtml(allowNew) {
    var h = '<div class="lhp-ms-sec"><div class="lhp-ms-sec-title">Pay with</div><div class="lhp-ms-radios">';
    (data.cards || []).forEach(function (c, i) {
      h += '<label class="lhp-ms-radio"><input type="radio" name="lhp-ms-pm" value="' + esc(c.id) + '"' + (c.active || (!data.cards.some(function (x) { return x.active; }) && i === 0) ? " checked" : "") + ">" +
        '<span class="lhp-ms-brand lhp-ms-brand-' + esc(c.brand.toLowerCase()) + '">' + esc(c.brand.toUpperCase()) + "</span>" +
        '<span class="lhp-ms-cardtxt"><strong>•••• ' + esc(c.last4) + "</strong><small>Expires " + esc(c.expires) + "</small></span>" +
        (c.active ? '<span class="lhp-ms-default">Default</span>' : "") + "</label>";
    });
    if (allowNew) {
      h += '<label class="lhp-ms-radio lhp-ms-radio-new"><input type="radio" name="lhp-ms-pm" value="new"><span class="lhp-ms-plus"><i class="bi bi-plus-lg"></i></span><span class="lhp-ms-cardtxt"><strong>Add new card</strong><small>Saved for next time</small></span></label>' +
        '<div class="lhp-ms-newcard" hidden><div id="lhp-ms-card-el" class="lhp-ms-card-el"></div></div>';
    }
    return h + "</div></div>";
  }

  function plansHtml() {
    var h = '<div class="lhp-ms-sec"><div class="lhp-ms-sec-title">Plan</div><div class="lhp-ms-planpick">';
    data.plans.forEach(function (p) {
      var cur = p.key === data.plan;
      h += '<label class="lhp-ms-planopt' + (cur ? " is-current" : "") + '"><input type="radio" name="lhp-ms-plan" value="' + esc(p.key) + '"' + (cur ? " disabled" : " checked") + ">" +
        '<span class="lhp-ms-planopt-name">' + esc(p.name) + (cur ? ' <em>Current</em>' : "") + "</span>" +
        '<span class="lhp-ms-planopt-price">' + esc(p.price) + "<small> / " + esc(p.per) + "</small></span></label>";
    });
    return h + "</div></div>";
  }

  function summary(text) { return '<p class="lhp-ms-summary-line"><i class="bi bi-info-circle me-2"></i><span>' + text + "</span></p>"; }

  function open(m, arg) {
    readData();
    if (!data || !modalEl()) return;
    // Keep the pop-up clear of animated containers, inside a .lhp-root so portal styles still apply
    if (!$(modalEl()).parent().hasClass("lhp-ms-modal-wrap")) {
      $(".lhp-ms-modal-wrap").remove();
      $('<div class="lhp-root lhp-ms-modal-wrap"></div>').appendTo(document.body).append(modalEl());
    }
    mode = m; cardEl = null; clientSecret = ""; setError("");
    var title = "", body = "", go = "Continue", danger = false;
    if (m === "plan") {
      title = "Change plan";
      body = plansHtml() + cardsHtml(true) +
        summary("Nothing is charged today. The new price is taken on <strong>" + esc(data.next || "your next payment date") + "</strong>" + (data.trialEnd ? ", after your free trial" : "") + ".");
      go = "Change plan";
    } else if (m === "resume") {
      title = "Resume plan";
      body = cardsHtml(true) + summary("Your " + esc(data.planName) + " plan carries on. Nothing is charged today. Next payment: <strong>" + esc(data.expires) + " · " + esc(data.amount) + "</strong>.");
      go = "Resume plan";
    } else if (m === "renew") {
      title = "Renew plan";
      body = cardsHtml(true) + summary("<strong>" + esc(data.amount) + "</strong> is charged today and your Family Lighthouse can be edited again straight away. Next payment in one " + esc(data.per) + ".");
      go = "Pay " + data.amount + " and renew";
    } else if (m === "cancel") {
      title = "Cancel plan"; danger = true;
      body = '<ul class="lhp-ms-points"><li><i class="bi bi-check2"></i>No more payments will be taken.</li>' +
        '<li><i class="bi bi-check2"></i>You keep full access until <strong>' + esc(data.next || "the end of the period you paid for") + "</strong>.</li>" +
        '<li><i class="bi bi-check2"></i>After that your Family Lighthouse becomes read-only until you resume. Nothing is deleted.</li></ul>';
      go = "Yes, cancel plan";
    } else if (m === "addcard") {
      title = "Add card";
      body = '<div class="lhp-ms-sec"><div id="lhp-ms-card-el" class="lhp-ms-card-el"></div></div>' +
        '<label class="lhp-ms-check"><input type="checkbox" id="lhp-ms-make-default" checked> Use this card for my plan</label>';
      go = "Save card";
    } else if (m === "delete") {
      var c = (data.cards || []).filter(function (x) { return x.id === arg; })[0];
      if (!c) return;
      title = "Remove card"; danger = true;
      body = "<p>Remove <strong>" + esc(c.brand) + " •••• " + esc(c.last4) + "</strong> from your saved cards?</p>";
      go = "Remove card";
    }
    $("#lhp-ms-modal-title").text(title);
    $("#lhp-ms-modal-body").html(body).data("arg", arg || "");
    $("#lhp-ms-modal-go").html(esc(go)).toggleClass("lhp-ms-go-danger", danger).prop("disabled", false);
    modal().show();
    if (m === "addcard") mountCard();
  }

  /* ── Stripe card field ── */
  function mountCard() {
    if (cardEl) return $.Deferred().resolve().promise();
    if (!window.Stripe) { setError("The card form could not load. Please refresh the page."); return $.Deferred().reject().promise(); }
    $("#lhp-ms-card-el").html('<span class="text-muted small"><span class="spinner-border spinner-border-sm me-2"></span>Loading card form…</span>');
    return post("lhp_ms_setup_intent").then(function (r) {
      if (!r || !r.success) { setError((r && r.data) || "The card form could not load."); return $.Deferred().reject().promise(); }
      clientSecret = r.data.client_secret;
      stripe = window.Stripe(r.data.pk, r.data.account ? { stripeAccount: r.data.account } : {});
      cardEl = stripe.elements().create("card", {
        hidePostalCode: true,
        style: { base: { fontSize: "15px", color: "#111827", fontFamily: "Inter, system-ui, sans-serif", "::placeholder": { color: "#9ca3af" } } }
      });
      $("#lhp-ms-card-el").empty();
      cardEl.mount("#lhp-ms-card-el");
    });
  }

  /* Confirm the new card with Stripe and save it on the customer; resolves with its id. */
  function saveNewCard(makeDefault) {
    var d = $.Deferred();
    if (!cardEl || !clientSecret) { setError("Enter your card details."); return d.reject().promise(); }
    stripe.confirmCardSetup(clientSecret, { payment_method: { card: cardEl } }).then(function (res) {
      if (res.error) { setError(res.error.message); d.reject(); return; }
      var pm = res.setupIntent.payment_method;
      post("lhp_ms_add_card", { pm: pm, make_default: makeDefault ? 1 : 0 }).done(function (r) {
        if (r && r.success) d.resolve(pm, r.data); else { setError((r && r.data) || "The card could not be saved."); d.reject(); }
      }).fail(function () { setError("The card could not be saved."); d.reject(); });
    });
    return d.promise();
  }

  /* ── Results ── */
  function refresh(html, message) {
    var el = modalEl();
    var swap = function () {
      $(".lhp-ms-modal-wrap").remove();
      var $new = $(html);
      $("#view-my-billing").replaceWith($new);
      $new.addClass("active");
      if (message) $new.find(".lhp-page-header").after('<div class="lhp-ms-notice" role="status"><i class="bi bi-check-circle-fill"></i><span>' + esc(message) + "</span></div>");
      readData();
      $(document).trigger("lhp-billing-refreshed");
      if (window.lhpPlanCards) window.lhpPlanCards();
    };
    if (el && $(el).hasClass("show")) { $(el).one("hidden.bs.modal", swap); modal().hide(); } else swap();
  }
  function done(r) {
    setBusy(false);
    if (r && r.success) refresh(r.data.html, r.data.message);
    else setError((r && r.data) || "Something went wrong. Please try again.");
  }
  function fail() { setBusy(false); setError("Could not reach the server. Please try again."); }

  function apply(doWhat, pm) {
    post("lhp_ms_apply", { do: doWhat, pm: pm || "" }).done(done).fail(fail);
  }

  function chosenCard() { return $("input[name=lhp-ms-pm]:checked").val() || ""; }

  $(document).on("click", "#lhp-ms-modal-go", function () {
    if (busy) return;
    setError("");
    var arg = $("#lhp-ms-modal-body").data("arg");
    var doWhat = { plan: "switch", resume: "resume", renew: "renew", cancel: "cancel" }[mode];
    if (doWhat) {
      var pm = doWhat === "cancel" ? "" : chosenCard();
      if (doWhat === "switch" && !$("input[name=lhp-ms-plan]:checked").length) { setError("Choose a plan."); return; }
      setBusy(true, doWhat === "renew" ? "Charging card…" : "Saving…");
      if (pm === "new") {
        saveNewCard(false).done(function (newPm) { apply(doWhat, newPm); }).fail(function () { setBusy(false); });
      } else apply(doWhat, pm);
    } else if (mode === "addcard") {
      setBusy(true, "Saving card…");
      saveNewCard($("#lhp-ms-make-default").is(":checked")).done(function (pm, d) { setBusy(false); refresh(d.html, d.message); }).fail(function () { setBusy(false); });
    } else if (mode === "delete") {
      setBusy(true, "Removing…");
      post("lhp_ms_delete_card", { pm: arg }).done(done).fail(fail);
    }
  });

  $(document).on("change", "input[name=lhp-ms-pm]", function () {
    var isNew = $(this).val() === "new";
    $(".lhp-ms-newcard").prop("hidden", !isNew);
    if (isNew) mountCard();
  });

  $(document).on("click", "[data-ms-open]", function (e) { e.preventDefault(); open($(this).data("ms-open")); });
  $(document).on("click", "[data-ms-delete]", function (e) { e.preventDefault(); open("delete", $(this).data("ms-delete")); });
  $(document).on("click", "[data-ms-default]", function (e) {
    e.preventDefault();
    var $b = $(this).prop("disabled", true).text("Saving…");
    post("lhp_ms_set_default", { pm: $b.data("ms-default") }).done(function (r) {
      if (r && r.success) refresh(r.data.html, r.data.message);
      else { $b.prop("disabled", false).text("Make default"); window.alert((r && r.data) || "Could not change the card."); }
    });
  });
})(jQuery);
