/* ═══════════════════════════════════════════════════════════
  Family Lighthouse Portal — portal.js  v1.2
   Single IIFE — jQuery noConflict safe
═══════════════════════════════════════════════════════════ */
(function ($) {
  "use strict";
  var cfg = window.LHP || {};

  // ── Re-read LHP config in case wp_footer inline updated it ──
  cfg = window.LHP || cfg;

  // ── Early exit if LHP not configured ──
  if (!cfg.ajax_url) return;

  // ── Mark as loaded ──
  window._lhpBooted = false; // will be set true after $(function) runs

  /* ═══════════════════════════════════════════════════════
     CORE UTILITIES
  ═══════════════════════════════════════════════════════ */
  var _nonceRefreshing = false;
  var _nonceQueue = [];

  function refreshNonce(onDone) {
    if (_nonceRefreshing) { _nonceQueue.push(onDone); return; }
    _nonceRefreshing = true;
    $.post(cfg.ajax_url, { action: "lhp_refresh_nonce" })
      .done(function(r) {
        if (r && r.success && r.data && r.data.nonce) cfg.nonce = r.data.nonce;
      })
      .always(function() {
        _nonceRefreshing = false;
        if (onDone) onDone();
        var q = _nonceQueue.splice(0); q.forEach(function(fn){ if (fn) fn(); });
      });
  }

  function ajax(action, data, done, fail) {
    if (!cfg.ajax_url || !cfg.nonce) {
      console.error("[LHP] Missing ajax_url or nonce");
      if (fail) fail("Configuration error. Please refresh the page.");
      return;
    }
    function doPost(retried) {
      $.post(cfg.ajax_url, Object.assign({ action: action, nonce: cfg.nonce }, data))
        .done(function(r) {
          if (r && r.success) {
            if (done) done(r.data);
          } else {
            var msg = r && r.data ? r.data : "Request failed";
            if (!retried && msg === "Security check failed.") {
              refreshNonce(function() { doPost(true); });
              return;
            }
            if (fail) fail(msg);
          }
        })
        .fail(function(xhr) {
          var msg = "Server error (" + xhr.status + "). Please try again.";
          console.error("[LHP] HTTP error:", action, xhr.status, xhr.responseText);
          if (fail) fail(msg);
        });
    }
    doPost(false);
  }

  /* Bootstrap 5: always get existing instance, only create if none exists */
  function getModal(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    return bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el);
  }
  function showModal(id) {
    var m = getModal(id);
    if (m) m.show();
    else return;
  }
  function hideModal(id) {
    var el = document.getElementById(id);
    if (!el) return;
    var m = bootstrap.Modal.getInstance(el);
    if (m) m.hide();
  }

  function toast(msg, type) {
    if (typeof bootstrap === "undefined") {
      return;
    }
    type = type || "success";
    var icons = {
      success: "bi-check-circle-fill text-success",
      error: "bi-exclamation-triangle-fill text-danger",
      info: "bi-info-circle-fill text-primary",
    };
    var id = "toast-" + Date.now();
    var $ct = $(".lhp-toast-container");
    if (!$ct.length) {
      $ct = $(
        '<div class="lhp-toast-container position-fixed top-0 end-0 p-3" style="z-index:11000"></div>',
      );
      $("body").append($ct);
    }
    $ct.append(
      '<div id="' +
        id +
        '" class="toast align-items-center border-0 shadow" role="alert" style="min-width:280px">' +
        '<div class="d-flex align-items-center"><div class="toast-body d-flex align-items-center gap-2 flex-grow-1">' +
        '<i class="bi ' +
        (icons[type] || icons.info) +
        '"></i>' +
        esc(msg) +
        '</div><button type="button" class="flex-shrink-0 lhp-toast-close" data-bs-dismiss="toast"></button></div></div>',
    );
    var el = document.getElementById(id);
    if (el) {
      var t = new bootstrap.Toast(el, { delay: type === "error" ? 15000 : 5000 });
      t.show();
      if (type === "error") {
        // Take the person to the first box that needs fixing
        var bad = $(".modal.show .is-invalid:visible").first();
        if (bad.length) { try { bad[0].scrollIntoView({ block: "center", behavior: "smooth" }); bad.trigger("focus"); } catch (e) {} }
      }
      el.addEventListener("hidden.bs.toast", function () {
        $(this).remove();
        setTimeout(function () { if ($ct.is(':empty')) $ct.remove(); }, 0);
      });
    }
  }

  function showAlert(sel, msg) {
    var $el = $(sel);
    // Prefer inner .lhp-alert-msg span so icon is preserved; fall back to full text
    var $inner = $el.find(".lhp-alert-msg");
    if ($.isArray(msg)) {
      var htmlMsg = msg.map(function (m) { return $("<div>").text(m).html(); }).join("<br>");
      if ($inner.length) $inner.html(htmlMsg); else $el.html(htmlMsg);
    } else if ($inner.length) $inner.text(msg);
    else $el.text(msg);
    $el.removeClass("d-none").addClass("d-flex");
  }
  function hideAlert(sel) {
    var $el = $(sel);
    $el.find(".lhp-alert-msg").text("");
    $el.addClass("d-none").removeClass("d-flex");
  }

  function btnLoad($btn, loading) {
    $btn.prop("disabled", loading);
    if (loading) {
      $btn.find(".btn-loading").removeClass("d-none").css("display", "inline-flex");
    } else {
      $btn.find(".btn-loading").addClass("d-none").css("display", "");
    }
  }

  function isEmail(e) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(e).trim());
  }
  function isName(n) {
    return /^[a-zA-ZÀ-ÖØ-öø-ÿ '\-\.]{2,}$/.test(String(n).trim());
  }
  function esc(s) {
    return String(s || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function isPhone(p) {
    if (!p) return true;
    // Accepts 555 123 4567, (555) 123-4567, +1 555 123 4567, +44 20 7946 0958 ...
    var v = String(p).trim();
    if (!/^[+]?[0-9\s().-]+$/.test(v)) return false;
    var digits = v.replace(/\D/g, "").length;
    return digits >= 10 && digits <= 15;
  }

  // Shared: "Other" dropdown → input+▼, ▼ restores select
  function otherMakeInput($sel, placeholder) {
    // Read names from the select's own options — more reliable than currentBeneficiaries
    var names = [];
    $sel.find('option').each(function() {
      var v = $(this).val();
      if (v && v !== 'Other' && v !== 'Everyone') names.push(v);
    });
    var $wrap = $('<div class="input-group input-group-sm lhp-other-wrap"></div>');
    var $inp = $('<input type="text" class="form-control form-control-sm lhp-other-input" data-field="' + ($sel.data("field") || '') + '" placeholder="' + placeholder + '">');
    var $btn = $('<button type="button" class="btn btn-outline-secondary btn-sm lhp-revert-sel" tabindex="-1" data-names=\'' + JSON.stringify(names) + '\'>▼</button>');
    $wrap.append($inp).append($btn);
    $sel.replaceWith($wrap);
    $inp.focus();
  }
  // People added through "Other" wait here and are saved with the section when the user clicks Save Changes
  var pendingBeneficiaries = [];

  function showAddBeneficiaryPopup(onSave) {
    if (document.getElementById('lhp-add-benef-popup-wrap')) return;
    var wrap = document.createElement('div');
    wrap.id = 'lhp-add-benef-popup-wrap';
    // .form-control / .lhp-optout etc. are scoped to .lhp-root — required here
    // since this wrap lives directly on <body>, outside the plugin's root.
    wrap.className = 'lhp-root';
    /* position:fixed (not absolute) — the modal's own scroll height can be
       much taller than its visible box, and an absolutely-positioned
       overlay sized to that full height centers itself off-screen. Fixed
       sizes against the modal's visible viewport box instead (the modal's
       `will-change: transform` already makes it the containing block). */
    wrap.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;padding:20px;overflow-y:auto;';
    wrap.style.setProperty('z-index', '99999', 'important');

    /* Append to <body> directly, not inside .modal-content: the recipient
       picker's floating panel is also appended to <body> with z-index:10050,
       a sibling of #lhp-section-modal (z-index:10000). A node nested inside
       the modal can never out-rank that panel no matter its own z-index, since
       stacking contexts are compared as whole units at the level where they
       diverge — only escaping the modal's stacking context entirely works. */
    var modalContent = document.body;

    wrap.innerHTML = '<div style="background:#fff;border-radius:16px;padding:28px 32px;width:100%;max-width:420px;max-height:100%;overflow-y:auto;box-shadow:0 10px 40px rgba(0,0,0,0.18);font-family:\'Inter Tight\',Inter,system-ui,sans-serif;position:relative">' +
      '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px">' +
      '<h5 style="margin:0;font-size:17px;font-weight:700;color:#1e1b4b">Add New Beneficiary</h5>' +
      '<button id="lhp-add-benef-close" type="button" style="background:none;border:none;cursor:pointer;font-size:18px;color:#6b7280;padding:0;line-height:1"><i class="bi bi-x-lg"></i></button>' +
      '</div>' +
      '<p style="font-size:13px;color:#6b7280;margin-bottom:10px">Add a new person to your beneficiaries list. They will be available to select as a recipient.</p>' +
      '<div style="background:#fff4cf;border:1px solid #f0c040;color:#5c4400;border-radius:10px;padding:8px 12px;font-size:13px;line-height:1.4;margin-bottom:16px"><strong>Please note:</strong> this person joins your Beneficiaries list only when you click <strong>Save Changes</strong>. If you cancel or close without saving, they are not added.</div>' +
      '<div style="margin-bottom:12px"><label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px">Full Name <span style="color:#dc2626">*</span></label>' +
      '<input type="text" id="lhp-add-benef-name" class="form-control" placeholder="Full name" style="font-size:14px"></div>' +
      '<div style="margin-bottom:12px"><label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px">Relationship <span style="color:#dc2626">*</span></label>' +
      '<input type="text" id="lhp-add-benef-rel" class="form-control" placeholder="e.g. Spouse, Child, Friend" style="font-size:14px"></div>' +
      '<div style="margin-bottom:12px"><label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px">Email <span style="color:#dc2626">*</span></label>' +
      '<input type="email" id="lhp-add-benef-email" class="form-control" placeholder="email@example.com" style="font-size:14px">' +
      '<label class="lhp-optout" for="lhp-add-benef-email-oo"><input type="checkbox" class="lhp-optout-chk" id="lhp-add-benef-email-oo"><span>This person has no email, or I don\'t know it</span></label></div>' +
      '<div style="margin-bottom:20px"><label style="display:block;font-size:13px;font-weight:600;margin-bottom:4px">Phone <span style="color:#dc2626">*</span></label>' +
      '<input type="tel" id="lhp-add-benef-phone" class="form-control" placeholder="XXX XXX XXXX" style="font-size:14px">' +
      '<label class="lhp-optout" for="lhp-add-benef-phone-oo"><input type="checkbox" class="lhp-optout-chk" id="lhp-add-benef-phone-oo"><span>Prefer not to include</span></label>' +
      '</div>' +
      '<div style="display:flex;gap:10px">' +
      '<button id="lhp-add-benef-save" type="button" class="btn lhp-btn-primary-solid" style="flex:1;white-space:nowrap">Add Beneficiary</button>' +
      '<button id="lhp-add-benef-cancel" type="button" class="btn btn-outline-secondary" style="flex:1">Cancel</button>' +
      '</div>' +
      '<div id="lhp-add-benef-err" style="display:none;margin-top:10px;color:#dc2626;font-size:13px"></div>' +
      '</div>';

    modalContent.appendChild(wrap);

    // Bootstrap modal focus-trap intercepts focusin events on document and
    // redirects them back inside lhp-section-modal. Stopping propagation here
    // keeps focus inside this popup so inputs are typeable.
    wrap.addEventListener('focusin', function(e) { e.stopPropagation(); });

    function closePopup() {
      if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
    }

    document.getElementById('lhp-add-benef-close').addEventListener('click', closePopup);
    document.getElementById('lhp-add-benef-cancel').addEventListener('click', closePopup);
    wrap.addEventListener('click', function(e) { if (e.target === wrap) closePopup(); });

    var $emailInp = $('#lhp-add-benef-email');
    var $emailOo = $('#lhp-add-benef-email-oo');
    $emailOo.on('change', function() {
      $emailInp.prop('disabled', this.checked).toggleClass('is-valid is-invalid', false).attr('placeholder', this.checked ? 'No email. We will use the phone' : 'email@example.com');
      if (this.checked) $emailInp.val('');
    });
    var $phoneInp = $('#lhp-add-benef-phone');
    var $phoneOo = $('#lhp-add-benef-phone-oo');
    $phoneOo.on('change', function() {
      $phoneInp.prop('disabled', this.checked).toggleClass('is-valid is-invalid', false);
      if (this.checked) $phoneInp.val('');
    });

    document.getElementById('lhp-add-benef-save').addEventListener('click', function() {
      var btnSave = document.getElementById('lhp-add-benef-save');
      var name  = document.getElementById('lhp-add-benef-name').value.trim();
      var rel   = document.getElementById('lhp-add-benef-rel').value.trim();
      var emailOptedOut = $emailOo.is(':checked');
      var email = emailOptedOut ? '__optout__' : document.getElementById('lhp-add-benef-email').value.trim();
      var phoneOptedOut = $phoneOo.is(':checked');
      var phone = phoneOptedOut ? '__optout__' : document.getElementById('lhp-add-benef-phone').value.trim();
      var err   = document.getElementById('lhp-add-benef-err');
      err.style.display = 'none';
      if (!name) {
        err.textContent = 'Please enter a full name.';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-name').focus();
        return;
      }
      if (!rel) {
        err.textContent = 'Please enter a relationship.';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-rel').focus();
        return;
      }
      if (!emailOptedOut && !email) {
        err.textContent = 'Please enter an email address, or tick "This person has no email, or I don\'t know it".';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-email').focus();
        return;
      }
      if (!emailOptedOut && !isEmail(email)) {
        err.textContent = 'Please enter a valid email address.';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-email').focus();
        return;
      }
      if (!phoneOptedOut && !phone) {
        err.textContent = 'Please enter a phone number, or switch on "Prefer not to include".';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-phone').focus();
        return;
      }
      if (!phoneOptedOut && !isPhone(phone)) {
        err.textContent = 'Please enter a valid 10-digit phone number.';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-phone').focus();
        return;
      }
      var newEntry = { full_name: name, relationship: rel, email: email, phone: phone };
      var already = currentBeneficiaries.some(function(b){ return (b.full_name||'').trim().toLowerCase() === name.toLowerCase(); });
      if (already) {
        err.textContent = 'A beneficiary with this name already exists.';
        err.style.display = 'block';
        document.getElementById('lhp-add-benef-name').focus();
        return;
      }
      // Nothing is saved yet: the person joins the Beneficiaries list only when Save Changes is clicked
      pendingBeneficiaries.push(newEntry);
      currentBeneficiaries = (myData.children || []).concat(pendingBeneficiaries);
      rebuildBeneficiarySelects();
      closePopup();
      if (onSave) onSave(name);
    });

    requestAnimationFrame(function(){ document.getElementById('lhp-add-benef-name').focus(); });
  }

  function otherRestoreSelect($btn) {
    var $wrap = $btn.closest(".lhp-other-wrap");
    var raw = $btn.data("names") || [];
    var docId = $btn.data("doc-id");
    if (docId) {
      // Restore a doc-recipient-sel select
      var $sel = $('<select class="form-select form-select-sm doc-recipient-sel" data-doc-id="' + esc(String(docId)) + '" style="max-width:180px"></select>');
      $sel.append('<option value="">Select Recipient</option>');
      raw.forEach(function(n){ $sel.append('<option value="' + esc(n) + '">' + esc(n) + '</option>'); });
      $sel.append('<option value="Other">Other</option>');
      $wrap.replaceWith($sel);
      return;
    }
    var field = $wrap.find(".lhp-other-input").data("field") || '';
    var $sel = $('<select class="form-select form-select-sm" data-field="' + field + '"></select>');
    $sel.append('<option value="">— Select —</option>');
    raw.forEach(function(n){ $sel.append('<option value="' + esc(n) + '">' + esc(n) + '</option>'); });
    $sel.append('<option value="Other">Other</option>');
    $wrap.replaceWith($sel);
  }

  /* ── switchView: show a named view panel ─────────────── */
  /* Owner membership: the dashboard root carries lhp-readonly when the plan has ended
     (or none was chosen yet); the server refuses every change in that state too. */
  function lhpReadOnly() { return $(".lhp-root.lhp-readonly").length > 0; }
  var lhpBillingFirst = false;
  var lhpFirstView = "";   // "my-profile" / "my-billing" when the page was opened from the sidebar of another page
  function showFirstView() {
    switchView(lhpFirstView);
    $(".lhp-nav-item").removeClass("active");
    $('.lhp-nav-item[data-view="' + lhpFirstView + '"]').addClass("active");
  }
  function showBilling() {
    switchView("my-billing");
    $(".lhp-nav-item").removeClass("active");
    $('.lhp-nav-item[data-view="my-billing"]').addClass("active");
  }

  /* Plan picker: PMS prints one radio per plan; make each plan a clickable pricing card,
     mark the selected one, and show what the yearly plan saves against 12 monthly payments. */
  window.lhpPlanCards = function () { lhpPlanCards(); };
  function lhpPlanCards() {
    $(".lhp-ms-pms").each(function () {
      var $plans = $(this).find(".pms-subscription-plan");
      var month = $plans.find('input[data-duration_unit="month"][data-duration="1"]').data("price");
      $plans.each(function () {
        var $p = $(this), $in = $p.find('input[type="radio"]');
        if ($in.data("duration_unit") === "year" && month) {
          var yearly = parseFloat($in.data("price")), full = parseFloat(month) * 12;
          if (yearly > 0 && full > yearly) {
            var pct = Math.round((1 - yearly / full) * 100);
            if (pct > 0 && !$p.find(".lhp-plan-save").length) $p.prepend('<span class="lhp-plan-save">Save ' + pct + '%</span>');
            var cur = $.trim($p.find(".pms-subscription-plan-currency").first().text());
            if (!$p.find(".lhp-plan-equiv").length) $p.find(".pms-subscription-plan-price").after('<span class="lhp-plan-equiv">Works out to ' + (yearly / 12).toFixed(2) + cur + ' a month</span>');
          }
        }
        if ($in.data("duration_unit") === "month" && !$p.find(".lhp-plan-equiv").length) $p.find(".pms-subscription-plan-price").after('<span class="lhp-plan-equiv">Pay monthly, cancel any time</span>');
        var unit = $in.data("duration_unit"), dur = parseInt($in.data("duration"), 10);
        if (dur === 1 && (unit === "year" || unit === "month")) $p.find(".pms-subscription-plan-duration").text(unit);
        $p.find(".pms-subscription-plan-trial").text(function (i, t) { return $.trim(t).replace(/^with a /i, "").replace(/(\d+) days free trial/i, "$1-day free trial"); });
      });
      function mark() { $plans.each(function () { $(this).toggleClass("lhp-plan-selected", $(this).find('input[type="radio"]').is(":checked")); }); }
      $plans.off("click.lhpplan").on("click.lhpplan", function (e) {
        var $in = $(this).find('input[type="radio"]');
        if (!$in.is(":checked")) { $in.prop("checked", true).trigger("change").trigger("click"); }
        mark();
      });
      $plans.find('input[type="radio"]').off("change.lhpplan").on("change.lhpplan", mark);
      mark();
    });
  }

  function switchView(viewName) {
    $(".lhp-view").removeClass("active");
    $("#view-" + viewName).addClass("active");
    $("#lhp-sidebar").removeClass("open");
    $("#lhp-sidebar-backdrop").removeClass("active");
    try { localStorage.setItem('lhp_active_view', viewName); } catch(e) {}
  }

  /* ── debounce: delay fn execution until typing stops ── */
  function lhpCopyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text);
      return;
    }
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.style.cssText = "position:fixed;left:-9999px;top:-9999px;opacity:0";
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try { document.execCommand("copy"); } catch (e) {}
    document.body.removeChild(ta);
  }

  function debounce(fn, ms) {
    var timer;
    return function () {
      var args = arguments,
        ctx = this;
      clearTimeout(timer);
      timer = setTimeout(function () {
        fn.apply(ctx, args);
      }, ms || 300);
    };
  }

  /* ── Password toggle ──────────────────────────────────── */
  $(document).on("click", ".lhp-toggle-pass", function (e) {
    e.preventDefault();
    var $inp = $("#" + $(this).data("target"));
    var show = $inp.attr("type") === "password";
    $inp.attr("type", show ? "text" : "password");
    $(this)
      .find(".bi")
      .toggleClass("bi-eye", !show)
      .toggleClass("bi-eye-slash", show);
  });

  /* ── Password strength ────────────────────────────────── */
  $(document).on("input", "#planner-pass, #par-pass, #ppar-new-pass", function () {
    var id = $(this).attr("id");
    var pfx = id === "par-pass" ? "par" : id === "ppar-new-pass" ? "ppar" : "planner";
    var p = $(this).val();
    var $w = $("#" + pfx + "-pass-strength");
    if (!p) {
      $w.hide();
      return;
    }
    $w.show();
    var s = passStrength(p);
    $("#" + pfx + "-strength-fill")
      .css("width", s.w + "%")
      .attr("class", "lhp-pass-strength-fill " + s.cls);
    $("#" + pfx + "-strength-label").text(s.label);
  });
  function lhpPasswordProblem(p) {
    p = String(p || "");
    if (p.length < 8) return "Password must be at least 8 characters.";
    if (!/[A-Za-z]/.test(p) || !/\d/.test(p)) return "Password must include both letters and numbers.";
    return "";
  }
  function passStrength(p) {
    if (p.length >= 8 && (!/[A-Za-z]/.test(p) || !/\d/.test(p))) return { w: 40, cls: "bg-warning", label: "Weak. Please use both letters and numbers." };
    if (p.length < 6) return { w: 20, cls: "bg-danger", label: "Too weak" };
    if (p.length < 8) return { w: 40, cls: "bg-warning", label: "Weak" };
    var score = [/[A-Z]/, /[0-9]/, /[^A-Za-z0-9]/].filter(function (rx) {
      return rx.test(p);
    }).length;
    if (score === 0) return { w: 55, cls: "bg-warning", label: "Fair" };
    if (score === 1) return { w: 75, cls: "bg-info", label: "Good" };
    return { w: 100, cls: "bg-success", label: "Strong" };
  }

  /* ── Email live validation ───────────────────────────── */
  $(document).on("blur", "input[type=email]", function () {
    var v = $(this).val();
    var $oo = $(this).closest("td,div").find('[data-optout="email"], [data-optout="sec-email"]');
    if ($oo.length && $oo.is(":checked")) { $(this).removeClass("is-invalid is-valid"); return; }
    $(this).toggleClass("is-invalid", !!(v && !isEmail(v)));
    $(this).toggleClass("is-valid", !!(v && isEmail(v)));
  });

  /* ── Multi-recipient picker (Letters & Messages) ─────────
     Panels are detached to <body> on first open because the
     modal's `.lhp-modal-content { will-change: transform }`
     creates a new containing block for position:fixed, which
     would otherwise make the panel render in the wrong place. */
  $(document).on("click", ".lhp-recip-btn", function (e) {
    e.preventDefault();
    e.stopImmediatePropagation();
    var $btn = $(this);
    var uid = $btn.attr("data-recip-id");
    var $panel = $('.lhp-recip-panel[data-recip-id="' + uid + '"]');
    if (!$panel.data("lhp-moved")) {
      $panel.data("lhp-moved", true).appendTo(document.body);
    }
    var wasOpen = $panel.is(":visible");
    $(".lhp-recip-panel").hide();
    $(".lhp-recip-btn").removeClass("lhp-recip-open");
    if (wasOpen) return;
    var rect = this.getBoundingClientRect(), zf = lhpZoomFactor();
    $panel.css({ zoom: zf, top: (rect.bottom - 1) / zf + "px", left: rect.left / zf + "px", width: rect.width / zf + "px" }).show();
    $btn.addClass("lhp-recip-open");
  });
  $(document).on("click", ".lhp-recip-panel", function (e) { e.stopImmediatePropagation(); });
  $(document).on("click", function () { $(".lhp-recip-panel").hide(); $(".lhp-recip-btn").removeClass("lhp-recip-open"); });
  $(window).on("scroll resize", function () { $(".lhp-recip-panel").hide(); $(".lhp-recip-btn").removeClass("lhp-recip-open"); });
  $(document).on("change", ".lhp-recip-chk", function () {
    var $chk = $(this);
    var $panel = $chk.closest(".lhp-recip-panel");
    var uid = $panel.attr("data-recip-id");
    if ($chk.val() === "Other") {
      // "Other" isn't a real recipient — uncheck it and collect a real
      // person instead, then drop them straight into the beneficiaries list.
      $chk.prop("checked", false);
      $panel.hide();
      $('.lhp-recip-btn[data-recip-id="' + uid + '"]').removeClass("lhp-recip-open");
      showAddBeneficiaryPopup(function (name) {
        refreshRecipPickers(uid, name);
      });
      return;
    }
    var $everyone = $panel.find('.lhp-recip-chk[value="Everyone"]');
    if ($chk.val() === "Everyone" && $chk.is(":checked")) {
      // Check all non-Other options when Everyone is selected
      $panel.find(".lhp-recip-chk").not('[value="Other"]').prop("checked", true);
    } else if ($chk.val() !== "Everyone" && !$chk.is(":checked")) {
      // Uncheck Everyone if any individual option is unchecked
      $everyone.prop("checked", false);
    }
    // Ticking individual people never ticks "Everyone" on its own; only choosing "Everyone" does.
    syncRecipPanel($panel, uid);
  });

  function syncRecipPanel($panel, uid) {
    var names = $panel.find(".lhp-recip-chk:checked").map(function () { return $(this).val(); }).get();
    var $picker = $('.lhp-recip-picker[data-recip-id="' + uid + '"]');
    var $btn = $picker.find(".lhp-recip-btn");
    $picker.find(".lhp-recip-value").val(names.join(", "));
    $btn.find(".lhp-recip-btn-label").text(recipLabel(names));
    if ($picker.closest(".lhp-docgrp").length) lhpSyncDocGroups();
    if ($panel.is(":visible")) {
      var rect = $btn[0].getBoundingClientRect();
      $panel.css({ top: rect.bottom - 1 + "px", left: rect.left + "px", width: rect.width + "px" });
    }
  }

  function buildRecipChecksHtml(names, saved) {
    return names.map(function (n) {
      var checked = saved.indexOf(n) > -1;
      return '<label class="lhp-recip-check">' +
        '<input type="checkbox" class="lhp-recip-chk" value="' + esc(n) + '"' + (checked ? ' checked' : '') + '>' +
        '<span class="lhp-recip-box"></span>' +
        '<span>' + esc(n) + '</span>' +
        '</label>';
    }).join('');
  }

  // Rebuilds every recipient panel's checkbox list against the latest
  // beneficiaries list. If triggerUid/addedName are given, that picker
  // also gets the newly-added person checked.
  function refreshRecipPickers(triggerUid, addedName) {
    var seen = {};
    var bNames = currentBeneficiaries.map(function (b) { return b.full_name || ''; }).filter(function (n) {
      if (!n || seen[n.toLowerCase()]) return false;
      seen[n.toLowerCase()] = true; return true;
    });
    $(".lhp-recip-panel[data-recip-id]").each(function () {
      var $panel = $(this);
      var uid = $panel.attr("data-recip-id");
      var $picker = $('.lhp-recip-picker[data-recip-id="' + uid + '"]');
      var saved = ($picker.find(".lhp-recip-value").val() || "").split(",").map(function (s) { return s.trim(); }).filter(Boolean);
      if (uid === triggerUid && addedName && saved.indexOf(addedName) === -1) saved.push(addedName);
      saved = saved.filter(function (n) { return n !== "Other"; });
      var names = bNames.slice();
      saved.forEach(function (n) { if (names.indexOf(n) === -1) names.push(n); });
      names = names.concat(["Other"]);
      $panel.html(buildRecipChecksHtml(names, saved));
      syncRecipPanel($panel, uid);
    });
  }

  // "Jane Doe +2 others" instead of a long comma-joined list.
  function recipLabel(names) {
    if (!names.length) return "Select recipients";
    if (names.indexOf("Everyone") > -1) return "Everyone";
    if (names.length === 1) return names[0];
    return names[0] + " and " + (names.length - 1) + " other" + (names.length - 1 > 1 ? "s" : "");
  }

  // Closing Personal Items with photos that haven't been saved: ask first, so they aren't lost silently
  document.addEventListener("hide.bs.modal", function (e) {
    if (!e.target || e.target.id !== "lhp-section-modal") return;
    if (typeof itemUploadsUnsaved === "undefined" || !itemUploadsUnsaved.length || itemCloseConfirmed) return;
    var n = itemUploadsUnsaved.length;
    e.preventDefault();
    lhpConfirm({
      id: "lhp-photos-unsaved-wrap", tone: "warn",
      title: "Files not saved yet",
      message: "You added " + n + (n === 1 ? " photo or file" : " photos or files") + " that " + (n === 1 ? "has" : "have") + " not been saved yet. If you close now, " + (n === 1 ? "it" : "they") + " will be removed.",
      noLabel: "No, go back", yesLabel: "Yes, close anyway", yesIcon: "bi-x-circle-fill"
    }, function () {
      itemCloseConfirmed = true;
      var rid = parseInt($("#lhp-my-record-id").val()) || 0;
      var gone = itemUploadsUnsaved.slice();
      gone.forEach(function (id) { ajax("lhp_delete_file", { record_id: rid, attachment_id: id }, function () {}); });
      if (myData && myData.docs) myData.docs = myData.docs.filter(function (d) { return gone.indexOf(String(d.id)) < 0; });
      itemUploadsUnsaved = [];
      hideModal("lhp-section-modal");
    });
    return;
  });

  /* ── Closing a section with unsaved changes: ask whether to save ── */
  function sectionSignature() {
    return $("#section-modal-body").find("input, select, textarea").not('[type=file], .lhp-recip-chk, .lhp-chip input').map(function () {
      return this.tagName + (this.type || "") + "|" + (this.getAttribute("data-field") || this.id || "") + "|" + (this.type === "checkbox" || this.type === "radio" ? (this.checked ? "1" : "0") : $(this).val());
    }).get().sort().join("\u241f"); // sorted: opening a dropdown moves its list in the page but changes nothing
  }

  document.addEventListener("shown.bs.modal", function (e) {
    if (e.target && e.target.id === "lhp-section-modal") sectionBaseline = sectionSignature();
  });
  document.addEventListener("hidden.bs.modal", function (e) {
    if (e.target && e.target.id === "lhp-section-modal" && pendingBeneficiaries.length) {
      pendingBeneficiaries = [];
      currentBeneficiaries = (myData.children || []).filter(function (b) { return (b.full_name || "").trim() !== ""; });
    }
  });

  /* Shared alert: icon on top, centred text, clear buttons with icons */
  function lhpDialog(o) {
    var id = o.id || "lhp-dlg-wrap";
    var old = document.getElementById(id);
    if (old && old.parentNode) old.parentNode.removeChild(old);
    var wrap = document.createElement("div");
    wrap.id = id;
    wrap.className = "lhp-dlg-wrap";
    wrap.setAttribute("role", "dialog");
    wrap.setAttribute("aria-modal", "true");
    wrap.setAttribute("aria-labelledby", id + "-title");
    var btns = o.buttons.map(function (b, i) {
      return '<button type="button" class="lhp-dlg-btn lhp-dlg-' + (b.kind || "ghost") + '" data-i="' + i + '"' + (b.id ? ' id="' + b.id + '"' : "") + '>' +
        (b.icon ? '<i class="bi ' + b.icon + '"></i>' : "") + '<span>' + esc(b.label) + '</span></button>';
    }).join("");
    wrap.innerHTML =
      '<div class="lhp-dlg lhp-dlg-tone-' + (o.tone || "warn") + '">' +
      '<button type="button" class="lhp-dlg-x" aria-label="Close"><i class="bi bi-x-lg"></i></button>' +
      '<div class="lhp-dlg-ico"><i class="bi ' + (o.icon || "bi-exclamation-triangle-fill") + '"></i></div>' +
      '<h5 class="lhp-dlg-title" id="' + id + '-title">' + esc(o.title) + '</h5>' +
      '<p class="lhp-dlg-msg"></p>' +
      '<div class="lhp-dlg-actions lhp-dlg-n' + o.buttons.length + '">' + btns + '</div></div>';
    wrap.querySelector(".lhp-dlg-msg").textContent = o.message;
    wrap.addEventListener("focusin", function (ev) { ev.stopPropagation(); });
    document.body.appendChild(wrap);
    function close() {
      document.removeEventListener("keydown", onKey, true);
      if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
    }
    function onKey(e) { if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); close(); if (o.onDismiss) o.onDismiss(); } }
    document.addEventListener("keydown", onKey, true);
    wrap.addEventListener("click", function (e) { if (e.target === wrap) { close(); if (o.onDismiss) o.onDismiss(); } });
    wrap.querySelector(".lhp-dlg-x").addEventListener("click", function () { close(); if (o.onDismiss) o.onDismiss(); });
    Array.prototype.forEach.call(wrap.querySelectorAll(".lhp-dlg-btn"), function (el) {
      el.addEventListener("click", function () {
        var b = o.buttons[parseInt(el.getAttribute("data-i"), 10)];
        close();
        if (b && b.onClick) b.onClick();
      });
    });
    var first = wrap.querySelector(".lhp-dlg-primary, .lhp-dlg-danger, .lhp-dlg-btn");
    if (first) first.focus();
    return { close: close };
  }

  // Every yes/no question in the portal uses this same alert
  function lhpConfirm(o, onYes) {
    lhpDialog({
      id: o.id || "lhp-confirm-wrap", tone: o.tone || "danger", icon: o.icon || "bi-exclamation-triangle-fill",
      title: o.title, message: o.message,
      buttons: [
        { kind: "ghost", icon: "bi-arrow-left-circle", label: o.noLabel || "No, keep it", onClick: o.onNo },
        { kind: o.yesKind || "danger", icon: o.yesIcon || "bi-check-lg", label: o.yesLabel || "Yes", onClick: onYes }
      ]
    });
  }

  function showUnsavedDialog() {
    if (document.getElementById("lhp-unsaved-wrap")) return;
    lhpDialog({
      id: "lhp-unsaved-wrap", tone: "warn", icon: "bi-exclamation-triangle-fill",
      title: "Save your changes?",
      message: "You have information that has not been saved yet. If you close now, it will be lost.",
      buttons: [
        { id: "lhp-unsaved-save", kind: "primary", icon: "bi-check-circle-fill", label: "Yes, save my changes", onClick: function () { $("#lhp-save-section").trigger("click"); } },
        { id: "lhp-unsaved-discard", kind: "danger", icon: "bi-x-circle-fill", label: "No, close without saving", onClick: function () { sectionCloseBypass = true; hideModal("lhp-section-modal"); } },
        { id: "lhp-unsaved-keep", kind: "ghost", icon: "bi-pencil-square", label: "Keep editing" }
      ]
    });
  }

  document.addEventListener("hide.bs.modal", function (e) {
    if (!e.target || e.target.id !== "lhp-section-modal") return;
    if (sectionCloseBypass || sectionBaseline === null || itemCloseConfirmed) return;
    if (typeof itemUploadsUnsaved !== "undefined" && itemUploadsUnsaved.length) return; // that prompt handles unsaved photos
    if (sectionSignature() === sectionBaseline) return;
    e.preventDefault();
    showUnsavedDialog();
  });

  // Also drop the leftover popup the moment the section modal closes
  // (Esc, backdrop click, etc.) — not just on next-open.
  document.addEventListener("hidden.bs.modal", function (e) {
    if (e.target && e.target.id === "lhp-section-modal") {
      var w = document.getElementById('lhp-add-benef-popup-wrap');
      if (w && w.parentNode) w.parentNode.removeChild(w);
      // Collapse any open recipient picker panels so they don't float over the dashboard.
      $(".lhp-recip-panel").hide();
      $(".lhp-recip-btn").removeClass("lhp-recip-open");
    }
  });

  // Picker panels get detached to <body> on open, so removing a row
  // doesn't remove them — clean those up explicitly before $row.remove().
  function removeRecipPanels($row) {
    $row.find(".lhp-recip-picker[data-recip-id]").each(function () {
      var uid = $(this).attr("data-recip-id");
      $('.lhp-recip-panel[data-recip-id="' + uid + '"]').remove();
    });
  }

  /* ── Last-4-digits live validation ──────────────────────── */
  $(document).on("input blur", ".lhp-last-four", function () {
    var v = $(this).val().replace(/\D/g, ""); // strip non-digits
    $(this).val(v); // auto-strip non-numeric input
    if (v && v.length !== 4) {
      $(this).addClass("is-invalid").attr("title", "Must be exactly 4 digits");
    } else {
      $(this).removeClass("is-invalid");
    }
  });

  /* ── atty-phone / par-phone: digits-only, max 10 ────── */
  $(document).on("input", "#planner-phone, #par-phone", function () {
    var cleaned = $(this).val().replace(/\D/g, "").slice(0, 10);
    $(this).val(cleaned);
  });

  /* ── Phone live validation ───────────────────────────── */
  // Targets IDs from tmpl-register.php and tmpl-planner-dashboard.php
  $(document).on(
    "blur",
    "#planner-phone, #par-phone, #cm-phone, #prof-phone, #ppar-phone, #icu-phone",
    function () {
      var v = $(this).val();
      if (v) {
        var valid = isPhone(v);
        $(this)
          .toggleClass("is-invalid", !valid)
          .toggleClass("is-valid", valid);
      } else {
        $(this).removeClass("is-invalid is-valid");
      }
    },
  );

  /* ── Sidebar ──────────────────────────────────────────── */
  function initSidebar() {
    $("#lhp-sidebar-open").on("click", function () {
      $("#lhp-sidebar").addClass("open");
      $("#lhp-sidebar-backdrop").addClass("active");
    });
    $("#lhp-sidebar-close, #lhp-sidebar-backdrop").on("click", function () {
      $("#lhp-sidebar").removeClass("open");
      $("#lhp-sidebar-backdrop").removeClass("active");
    });
    $(document).on("click", ".lhp-nav-item[data-view]", function (e) {
      e.preventDefault();
      var v = $(this).data("view");
      switchView(v);
      $(".lhp-nav-item").removeClass("active");
      $(this).addClass("active");
    });
  }

  /* ── Logout ───────────────────────────────────────────── */
  function doLogout() {
    ajax("lhp_logout", {}, function (d) {
      window.location.href = d.redirect;
    });
  }
  $(document).on("click", "#lhp-logout", doLogout);

  /* ═══════════════════════════════════════════════════════
     LOGIN
  ═══════════════════════════════════════════════════════ */
  function initLogin() {
    var _loginInFlight = false;
    function doLogin() {
      if (_loginInFlight) return;
      hideAlert("#login-alert");
      var email = $("#login-email").val().trim();
      var pass = $("#login-pass").val();
      if (!email || !isEmail(email)) {
        showAlert("#login-alert", "Please enter a valid email address.");
        $("#login-email").addClass("is-invalid").trigger("focus");
        return;
      }
      if (!pass) {
        showAlert("#login-alert", "Please enter your password.");
        return;
      }
      _loginInFlight = true;
      var $btn = $("#lhp-login-btn");
      btnLoad($btn, true);
      ajax(
        "lhp_login",
        { email: email, password: pass, keyholder: /[?&]lhp_kh=1/.test(window.location.search) ? 1 : 0 },
        function (data) {
          _loginInFlight = false;
          toast("Signed in. Redirecting…");
          setTimeout(function () {
            window.location.href = data.redirect;
          }, 700);
        },
        function (msg) {
          _loginInFlight = false;
          btnLoad($btn, false);
          showAlert("#login-alert", msg);
          $("#login-pass").val("").trigger("focus");
        },
      );
    }
    $("#lhp-login-btn").off("click").on("click", doLogin);
    $(document).on("keydown", "#login-email, #login-pass", function (e) {
      if (e.key === "Enter") doLogin();
    });
    // bfcache: if logged-in user hits Back to login page, reload so PHP redirects them to dashboard
    window.addEventListener("pageshow", function (e) {
      if (e.persisted) {
        window.location.reload();
      } else {
        // Always reset button state on page load in case of stuck loading state
        _loginInFlight = false;
        btnLoad($("#lhp-login-btn"), false);
      }
    });
  }

  /* ═══════════════════════════════════════════════════════
     FORGOT PASSWORD
  ═══════════════════════════════════════════════════════ */
  /* Cap field length everywhere so absurdly long values are stopped as people type */
  /* Passwords stay hidden until the person clicks Show */
  function initPasswordToggles() {
    $(document).on("input", "#sec-social-passwords", function () { $(this).attr("data-loaded", "1"); });
    $(document).on("click", ".lhp-pw-toggle", function () {
      var $b = $(this);
      var id = $b.attr("data-target");
      var $t = id ? $("#" + id) : $b.prevAll(".lhp-pw-review").first();
      var hidden = $t.hasClass("lhp-pw-mask");
      var show = function () {
        $t.toggleClass("lhp-pw-mask", !hidden);
        $b.html(hidden ? '<i class="bi bi-eye-slash me-1"></i>Hide' : '<i class="bi bi-eye me-1"></i>Show');
      };
      var rid = $t.attr("data-rid");
      var needsFetch = hidden && rid && $t.attr("data-fetched") !== "1" && ($t.attr("data-saved") === "1" || $t.hasClass("lhp-pw-review"));
      if (!needsFetch) { show(); return; }
      $b.prop("disabled", true);
      ajax("lhp_reveal_social_passwords", { record_id: rid }, function (d) {
        $b.prop("disabled", false);
        $t.attr("data-fetched", "1");
        if ($t.is("textarea")) $t.val(d.passwords || "").attr("data-loaded", "1"); else $t.text(d.passwords || "");
        show();
      }, function (m) { $b.prop("disabled", false); toast(m || "Could not open the passwords.", "error"); });
    });
  }

  function initFieldLimits() {
    $(document).on("focusin", "input[type=text], input[type=email], input[type=tel], textarea", function () {
      var $f = $(this);
      if ($f.attr("maxlength") || $f.closest(".lhp-no-limit").length) return;
      var isArea = this.tagName === "TEXTAREA";
      var f = $f.attr("data-field") || $f.attr("id") || "";
      $f.attr("maxlength", isArea || /notes|content|message|wishes|sec-social/i.test(f) ? 5000 : 200);
    });
  }

  function initForgotPassword() {
    // Show forgot password panel
    $(document).on("click", "#lhp-forgot-link", function (e) {
      e.preventDefault();
      $("#lhp-login-panel").hide();
      $("#lhp-forgot-success").hide();
      $("#lhp-forgot-panel").show();
      hideAlert("#forgot-alert");
      $("#forgot-email").val("").trigger("focus");
    });

    if (/[?&]lhp_forgot=1/.test(window.location.search)) $("#lhp-forgot-link").trigger("click");

    // Back to login from forgot panel
    $(document).on("click", "#lhp-back-to-login", function (e) {
      e.preventDefault();
      $("#lhp-forgot-panel").hide();
      $("#lhp-forgot-success").hide();
      $("#lhp-login-panel").show();
    });

    // Back to login from success panel
    $(document).on("click", "#lhp-back-to-login-2", function (e) {
      e.preventDefault();
      $("#lhp-forgot-success").hide();
      $("#lhp-forgot-panel").hide();
      $("#lhp-login-panel").show();
    });

    // Submit forgot password request
    function doForgotPassword() {
      var email = $("#forgot-email").val().trim();
      hideAlert("#forgot-alert");
      if (!email || !isEmail(email)) {
        showAlert("#forgot-alert", "Please enter a valid email address.");
        $("#forgot-email").addClass("is-invalid").trigger("focus");
        return;
      }
      $("#forgot-email").removeClass("is-invalid");
      var $btn = $("#lhp-forgot-btn");
      btnLoad($btn, true);
      ajax(
        "lhp_forgot_password",
        { email: email },
        function () {
          btnLoad($btn, false);
          $("#lhp-forgot-panel").hide();
          $("#lhp-forgot-success").show();
        },
        function (msg) {
          btnLoad($btn, false);
          showAlert("#forgot-alert", msg);
        }
      );
    }

    $("#lhp-forgot-btn").on("click", doForgotPassword);
    $(document).on("keydown", "#forgot-email", function (e) {
      if (e.key === "Enter") doForgotPassword();
    });
  }

  /* ═══════════════════════════════════════════════════════
     RESET PASSWORD  (arrives via email link: /login?action=reset&key=...&login=...)
  ═══════════════════════════════════════════════════════ */
  function initResetPassword() {
    var params = new URLSearchParams(window.location.search);
    var _key   = params.get("key")   || '';
    var _login = params.get("login") || '';

    function validateResetToken() {
      if (params.get("action") !== "reset" || !_key || !_login) return;
      $("#lhp-login-panel, #lhp-forgot-panel, #lhp-forgot-success").hide();
      // Show spinner while validating — prevents any flash of the form
      $("#lhp-reset-panel").html(
        '<div class="text-center py-4"><span class="spinner-border text-primary"></span></div>'
      ).show();
      ajax("lhp_validate_reset_key", { key: _key, login: _login },
        function () {
          // Token valid — restore full form HTML then populate hidden fields
          $("#lhp-reset-panel").html(
            '<div class="lhp-auth-form-header"><h2>Set New Password</h2><p>Enter a new password for your account.</p></div>' +
            '<div id="reset-alert" class="alert alert-danger d-none align-items-center gap-2" role="alert"><i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i><span class="lhp-alert-msg"></span></div>' +
            '<div class="mb-3"><label class="form-label fw-semibold" for="reset-pass">New Password</label><div class="input-group"><span class="input-group-text"><i class="bi bi-lock"></i></span><input type="password" class="form-control" id="reset-pass" placeholder="New password" autocomplete="new-password"><button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="reset-pass" tabindex="-1"><i class="bi bi-eye"></i></button></div></div>' +
            '<div class="mb-4"><label class="form-label fw-semibold" for="reset-pass2">Confirm Password</label><div class="input-group"><span class="input-group-text"><i class="bi bi-lock-fill"></i></span><input type="password" class="form-control" id="reset-pass2" placeholder="Confirm new password" autocomplete="new-password"><button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="reset-pass2" tabindex="-1"><i class="bi bi-eye"></i></button></div></div>' +
            '<div class="d-grid mb-3"><button class="btn lhp-btn-primary-solid btn-lg" id="lhp-reset-btn" type="button"><span class="btn-label"><i class="bi bi-lock-fill me-2"></i>Set New Password</span><span class="btn-loading d-none"><span class="spinner-border spinner-border-sm me-2"></span>Saving…</span></button></div>' +
            '<div class="d-grid mt-2"><a href="#" id="lhp-back-to-login-reset" class="btn lhp-btn-primary-solid btn-lg"><i class="bi bi-arrow-left me-2"></i>Back to Sign In</a></div>' +
            '<input type="hidden" id="reset-key" value="' + esc(_key) + '"><input type="hidden" id="reset-login" value="' + esc(_login) + '">'
          );
          $("#reset-pass").trigger("focus");
        },
        function (msg) {
          // Token invalid/expired — show error only, no form
          $("#lhp-reset-panel").html(
            '<div class="lhp-auth-form-header"><h2>Link Expired</h2></div>' +
            '<div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>' + esc(msg) + '</div>' +
            '<div class="text-center mt-3"><a href="' + esc(cfg.login_url || '#') + '" class="btn lhp-btn-primary-solid">Back to Login</a></div>'
          );
        }
      );
    }

    // bfcache: re-validate on back/forward nav so an expired token can't be used from cache
    window.addEventListener("pageshow", function (e) {
      if (e.persisted && params.get("action") === "reset") {
        validateResetToken();
      }
    });

    validateResetToken();

    function doReset() {
      var pass  = $("#reset-pass").val();
      var pass2 = $("#reset-pass2").val();
      var key   = $("#reset-key").val();
      var login = $("#reset-login").val();
      hideAlert("#reset-alert");
      if (lhpPasswordProblem(pass)) {
        showAlert("#reset-alert", lhpPasswordProblem(pass));
        return;
      }
      if (pass !== pass2) {
        showAlert("#reset-alert", "Passwords do not match.");
        return;
      }
      var $btn = $("#lhp-reset-btn");
      btnLoad($btn, true);
      ajax("lhp_reset_password", { key: key, login: login, password: pass, password2: pass2 },
        function (data) {
          btnLoad($btn, false);
          toast("Password updated! Redirecting…");
          setTimeout(function () {
            window.location.href = data.redirect || cfg.login_url;
          }, 1200);
        },
        function (msg) {
          btnLoad($btn, false);
          showAlert("#reset-alert", msg);
        }
      );
    }

    $(document).on("click", "#lhp-reset-btn", doReset);
    $(document).on("keydown", "#reset-pass, #reset-pass2", function (e) {
      if (e.key === "Enter") doReset();
    });

    $(document).on("click", "#lhp-back-to-login-reset", function (e) {
      e.preventDefault();
      $("#lhp-reset-panel").hide();
      $("#lhp-login-panel").show();
      if (window.history && window.history.replaceState) {
        window.history.replaceState({}, document.title, window.location.pathname);
      }
    });
  }

  /* ═══════════════════════════════════════════════════════
     REGISTER
  ═══════════════════════════════════════════════════════ */
  /* Sign In / Create Account tabs: one page, no reload, URL changes quietly */
  function lhpAuthShow(which, push) {
    if (!$("#lhp-register-panel").length) return false;
    $("#lhp-login-panel, #lhp-forgot-panel, #lhp-reset-panel, #lhp-forgot-success, #lhp-register-panel").hide();
    $(which === "register" ? "#lhp-register-panel" : "#lhp-login-panel").show();
    if (push) {
      var url = $('.lhp-auth-tab[data-lhp-tab="' + which + '"]').first().attr("href");
      if (url && window.history && history.pushState) history.pushState({ lhpAuth: which }, "", url);
    }
    document.title = document.title.replace(/^(Login|Create Account)/, which === "register" ? "Create Account" : "Login");
    return true;
  }
  $(document).on("click", ".lhp-auth-split a[href]", function (e) {
    var $a = $(this);
    var tab = $a.data("lhp-tab");
    if (!tab) {
      var h = ($a.attr("href") || "").replace(/[?#].*$/, "").replace(/\/+$/, "");
      if (/\/register$/.test(h)) tab = "register";
      else if (/\/login$/.test(h)) tab = "login";
    }
    if (!tab) return;
    if (lhpAuthShow(tab, true)) e.preventDefault();
  });
  window.addEventListener("popstate", function () {
    if (!$("#lhp-register-panel").length) return;
    lhpAuthShow(/\/register\/?$/.test(location.pathname) ? "register" : "login", false);
  });

  function initRegister() {
    // Auto-navigate to parent form if invite token in URL
    var inviteToken = (new URLSearchParams(window.location.search)).get("invite") || "";
    if (inviteToken) {
      $("#par-invite-token").val(inviteToken);
      $(".lhp-reg-step").removeClass("active");
      $("#reg-step-parent").addClass("active");
    }

    $(document).on("click", ".lhp-role-card", function () {
      var role = $(this).data("role");
      if (!role) return;
      $(".lhp-reg-step").removeClass("active");
      $(
        "#reg-step-" + (role === "lighthouse_planner" ? "planner" : "parent"),
      ).addClass("active");
    });
    $(document).on("click", ".lhp-back-btn", function () {
      $(".lhp-reg-step").removeClass("active");
      $("#" + $(this).data("target")).addClass("active");
    });

    $("#lhp-reg-planner").on("click", function () {
      var $btn = $(this);
      hideAlert("#planner-alert");
      var d = {
        role: "lighthouse_planner",
        full_name: $("#planner-name").val().trim(),
        firm_name: $("#planner-firm").val().trim(),
        email: $("#planner-email").val().trim(),
        phone: $("#planner-phone").val().trim(),
        internal_ref: $("#planner-ref").val().trim(),
        password: $("#planner-pass").val(),
      };
      if (!d.full_name || !d.firm_name || !d.email || !d.phone || !d.password) {
        showAlert("#planner-alert", "Please fill in all required fields.");
        return;
      }
      if (!isName(d.full_name)) {
        showAlert("#planner-alert", "Full Name must contain only letters");
        $("#planner-name").addClass("is-invalid").focus();
        return;
      }
      if (!isEmail(d.email)) {
        showAlert("#planner-alert", "Please enter a valid email.");
        return;
      }
      if (!/^\d{10}$/.test(d.phone)) {
        showAlert("#planner-alert", "Phone number must be at least 10 digits.");
        return;
      }
      if (lhpPasswordProblem(d.password)) {
        showAlert("#planner-alert", lhpPasswordProblem(d.password));
        return;
      }
      if (d.password !== $("#planner-pass2").val()) {
        showAlert("#planner-alert", "Passwords do not match.");
        return;
      }
      btnLoad($btn, true);
      ajax(
        "lhp_register",
        d,
        function (r) {
          toast("Account created.");
          setTimeout(function () {
            window.location.href = r.redirect;
          }, 700);
        },
        function (m) {
          btnLoad($btn, false);
          showAlert("#planner-alert", m);
        },
      );
    });

    $(document).on("input change", "#par-name,#par-email,#par-phone,#par-pass,#par-pass2", function () {
      $(this).removeClass("is-invalid");
    });

    // Co-owner toggle: show/hide fields
    $("#par-coowner-toggle").on("change", function () {
      if ($(this).is(":checked")) {
        $("#par-coowner-fields").removeClass("d-none");
        $("#coowner-name").focus();
      } else {
        $("#par-coowner-fields").addClass("d-none");
        $("#coowner-name,#coowner-email").val("").removeClass("is-invalid");
      }
    });

    // Single submit button — validates and registers
    $("#lhp-reg-submit").on("click", function () {
      var $btn = $(this);
      hideAlert("#par-alert");
      $("#par-name,#par-email,#par-phone,#par-pass,#par-pass2,#coowner-name,#coowner-email").removeClass("is-invalid");

      var d = {
        role: "lighthouse_parent",
        full_name: $("#par-name").val().trim(),
        email: $("#par-email").val().trim(),
        phone: $("#par-phone").val().trim(),
        password: $("#par-pass").val(),
        invite_token: $("#par-invite-token").val() || "",
      };

      var regErrs = [], missing = false;
      var bad = function (sel, msg) { $(sel).addClass("is-invalid"); if (msg) regErrs.push(msg); else missing = true; };
      if (!d.full_name) bad("#par-name");
      else if (!isName(d.full_name)) bad("#par-name", "Full Name must contain only letters.");
      if (!d.email) bad("#par-email");
      else if (!isEmail(d.email)) bad("#par-email", "Please enter a valid email.");
      if (d.phone && !/^\d{10}$/.test(d.phone)) bad("#par-phone", "Mobile Phone must be exactly 10 digits.");
      if (!d.password) bad("#par-pass");
      else if (lhpPasswordProblem(d.password)) bad("#par-pass", lhpPasswordProblem(d.password));
      if (!$("#par-pass2").val()) bad("#par-pass2");
      else if (d.password !== $("#par-pass2").val()) bad("#par-pass2", "Passwords do not match.");
      if ($("#par-coowner-toggle").is(":checked")) {
        var coN = $("#coowner-name").val().trim(), coE = $("#coowner-email").val().trim();
        if (!coN) bad("#coowner-name");
        else if (!isName(coN)) bad("#coowner-name", "Co-owner name must contain only letters.");
        if (!coE) bad("#coowner-email");
        else if (!isEmail(coE)) bad("#coowner-email", "Please enter a valid co-owner email.");
      }
      if (missing) regErrs.unshift("Please fill in all the required fields marked *.");
      if (regErrs.length) { showAlert("#par-alert", regErrs); $("#par-alert").closest("form,div").find(".is-invalid").first().focus(); return; }

      // Co-owner fields (only if toggle is on)
      if ($("#par-coowner-toggle").is(":checked")) {
        var coName  = $("#coowner-name").val().trim();
        var coEmail = $("#coowner-email").val().trim();
        if (!coName) { showAlert("#par-alert", "Co-owner full name is required."); $("#coowner-name").addClass("is-invalid").focus(); return; }
        if (!isName(coName)) { showAlert("#par-alert", "Co-owner name must contain only letters."); $("#coowner-name").addClass("is-invalid").focus(); return; }
        if (!coEmail || !isEmail(coEmail)) { showAlert("#par-alert", "Please enter a valid co-owner email."); $("#coowner-email").addClass("is-invalid").focus(); return; }
        d.coowner_name  = coName;
        d.coowner_email = coEmail;
      }

      btnLoad($btn, true);
      ajax(
        "lhp_register",
        d,
        function (r) {
          toast("Account created.");
          setTimeout(function () { window.location.href = r.redirect; }, 700);
        },
        function (m) {
          btnLoad($btn, false);
          showAlert("#par-alert", m);
          if (/already exists/i.test(m)) {
            var $t = $("#par-alert").find(".lhp-alert-msg");
            if (!$t.length) $t = $("#par-alert");
            var lu = esc(cfg.login_url || "#");
            $t.append(' <a href="' + lu + '" class="fw-semibold">Sign In</a> &middot; <a href="' + lu + (lu.indexOf("?") > -1 ? "&" : "?") + 'lhp_forgot=1" class="fw-semibold">Forgot Password?</a>');
          }
        },
      );
    });
  }

  /* ═══════════════════════════════════════════════════════
     PLANNER DASHBOARD
  ═══════════════════════════════════════════════════════ */
  var allRecords = [];

  function loadEPPendingReviews() {
    var $list = $("#ep-reviews-list");
    $list.html('<div class="text-center py-5 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</div>');
    ajax("lhp_get_pending_reviews", {}, function(items) {
      var badge = $("#ep-reviews-badge");
      if (!items.length) {
        badge.addClass("d-none");
        $list.html('<div class="lhp-empty-state"><i class="bi bi-shield-check"></i><h3>No Pending Reviews</h3><p class="text-muted">When clients submit death verification documents, they appear here for your approval.</p></div>');
        return;
      }
      badge.text(items.length).removeClass("d-none");
      var html = items.map(function(item) {
        var isImg = item.death_doc_url && /\.(jpg|jpeg|png|gif|webp)(\?|$)/i.test(item.death_doc_url);
        return '<div class="lhp-review-card mb-3">' +
          '<div class="lhp-review-card-body">' +
            '<div class="lhp-review-card-info">' +
              '<div class="lhp-review-person">' +
                '<div class="lhp-avatar-sm-del me-2">' + esc((item.person_name||'?').charAt(0).toUpperCase()) + '</div>' +
                '<div>' +
                  '<div class="fw-semibold">' + esc(item.person_name) + '</div>' +
                  '<div class="text-muted small">' + esc(item.record_title) + ' &middot; Owner: ' + esc(item.owner_name) + '</div>' +
                '</div>' +
              '</div>' +
              (item.submitted_at ? '<div class="text-muted small mt-1"><i class="bi bi-clock me-1"></i>Submitted: ' + esc(item.submitted_at.replace('T',' ').split('.')[0]) + '</div>' : '') +
              (item.death_doc_name && item.death_doc_url
                ? '<a href="' + esc(item.death_doc_url) + '" target="_blank" rel="noopener noreferrer" class="lhp-doc-chip mt-2" data-elementor-open-lightbox="no" data-no-lightbox onclick="event.stopPropagation()">' +
                  '<i class="bi bi-file-earmark-arrow-down me-1"></i>' + esc(item.death_doc_name) +
                  '<i class="bi bi-box-arrow-up-right ms-2 opacity-50" style="font-size:10px"></i>' +
                  '</a>'
                : '') +
            '</div>' +
            '<div class="lhp-review-card-actions">' +
              '<button class="btn lhp-btn-primary-solid btn-sm ep-approve-btn" data-id="' + esc(item.entry_id) + '" data-rid="' + esc(String(item.record_id)) + '" data-name="' + esc(item.person_name) + '">' +
                '<i class="bi bi-check-circle me-1"></i>Approve</button>' +
              '<button class="btn btn-outline-danger btn-sm ep-reject-btn" data-id="' + esc(item.entry_id) + '" data-rid="' + esc(String(item.record_id)) + '" data-name="' + esc(item.person_name) + '">' +
                '<i class="bi bi-x-circle me-1"></i>Reject</button>' +
            '</div>' +
          '</div>' +
        '</div>';
      }).join('');
      $list.html(html);
    }, function() {
      $list.html('<div class="alert alert-danger">Failed to load pending reviews.</div>');
    });
  }

  function initEPDashboard() {
    try {
    initSidebar();
    loadEPProfile();
    loadEPLinks();
    loadEPUniqueLink();
    loadEPPendingReviews();

    // Pending review approve
    $(document).on("click", ".ep-approve-btn", function () {
      var $btn = $(this), id = $btn.data("id"), rid = parseInt($btn.data("rid")), name = $btn.data("name");
      lhpConfirm({ id: "lhp-approve-wrap", tone: "info", icon: "bi-person-check-fill", title: "Approve access?",
        message: "Approve access for " + name + "? They will receive an email and can view the Family Lighthouse immediately.",
        noLabel: "No, not now", yesLabel: "Yes, approve", yesKind: "primary", yesIcon: "bi-check-circle-fill" }, function () {
        $btn.prop("disabled", true);
        ajax("lhp_approve_access_person", { record_id: rid, entry_id: id },
          function () { toast(name + " approved — access granted.", "success"); loadEPPendingReviews(); },
          function (m) { toast(m, "error"); $btn.prop("disabled", false); }
        );
      });
    });

    // Pending review reject
    $(document).on("click", ".ep-reject-btn", function () {
      var $btn = $(this), id = $btn.data("id"), rid = parseInt($btn.data("rid")), name = $btn.data("name");
      var reason = prompt("Reason for rejecting " + name + "'s request (sent to them by email):");
      if (reason === null) return;
      $btn.prop("disabled", true);
      ajax("lhp_reject_access_person", { record_id: rid, entry_id: id, reason: reason },
        function () { toast(name + " rejected — document not accepted.", "info"); loadEPPendingReviews(); },
        function (m) { toast(m, "error"); $btn.prop("disabled", false); }
      );
    });

    // Copy permanent welcome link
    $(document).off("click","#ep-copy-unique-link").on("click","#ep-copy-unique-link", function() {
      var url = $("#ep-unique-link-url").val();
      if (!url || url === "Loading…") return;
      if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function() { toast("Link copied to clipboard."); });
      } else {
        var el = document.getElementById("ep-unique-link-url");
        el.select(); document.execCommand("copy");
        toast("Link copied to clipboard.");
      }
    });
    $("#lhp-save-ep-profile").off("click").on("click", saveEPProfile);

    // Logo bg toggle → update preview background live
    $(document).off("change", 'input[name="ep-logo-bg"]').on("change", 'input[name="ep-logo-bg"]', function () {
      applyLogoBgPreview($(this).val());
    });

    // Logo upload
    $(document).off("click", "#ep-upload-logo").on("click", "#ep-upload-logo", function () {
      $("#ep-logo-input").trigger("click");
    });
    $(document).off("change", "#ep-logo-input").on("change", "#ep-logo-input", function () {
      var file = this.files[0];
      if (!file) return;
      if (file.size > 2 * 1024 * 1024) { toast("Logo must be under 2 MB.", "error"); return; }
      var fd = new FormData();
      fd.append("action", "lhp_upload_logo");
      fd.append("nonce", cfg.nonce);
      fd.append("file", file);
      $.ajax({ url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false })
        .done(function (r) {
          if (r.success) {
            var url = r.data.url;
            epLogoId = r.data.attachment_id;
            $("#ep-logo-preview").html('<img src="' + url + '" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain">');
            var $sidebarAvatarWrap = $(".lhp-sidebar-user .lhp-avatar-lg");
            var imgTag = '<img src="' + url + '" alt="Logo" class="lhp-sidebar-avatar-img">';
            $sidebarAvatarWrap.addClass("lhp-avatar-logo").html(imgTag);
            toast("Logo uploaded.");
          } else { toast(r.data || "Upload failed.", "error"); }
        })
        .fail(function () { toast("Network error. Please try again.", "error"); });
    });

    // Generate link modal
    $(document).off("click", "#ep-generate-link").on("click", "#ep-generate-link", function () {
      $("#ep-link-error,#ep-link-success").addClass("d-none").text("");
      $("#ep-link-name").val("");
      $("#ep-link-email").val("");
      showModal("ep-link-modal");
    });
    $(document).off("click", "#ep-do-generate-link").on("click", "#ep-do-generate-link", function () {
      var $btn = $(this);
      var name = $("#ep-link-name").val().trim();
      var email = $("#ep-link-email").val().trim();
      $("#ep-link-error,#ep-link-success").addClass("d-none").text("");
      if (!email || !isEmail(email)) {
        $("#ep-link-error").text("Valid email required.").removeClass("d-none");
        return;
      }
      btnLoad($btn, true);
      ajax("lhp_generate_client_link", { name: name, email: email },
        function () {
          btnLoad($btn, false);
          toast("Invitation sent to " + esc(email) + ".");
          loadEPLinks();
          setTimeout(function () { hideModal("ep-link-modal"); }, 800);
        },
        function (m) {
          btnLoad($btn, false);
          $("#ep-link-error").text(m).removeClass("d-none");
        }
      );
    });

    // Delete share link
    $(document).off("click", ".lhp-del-link-btn").on("click", ".lhp-del-link-btn", function () {
      var token = $(this).data("token");
      var $btn = $(this);
      var $cell = $btn.closest("td");
      var orig = $cell.html();
      $cell.html(
        '<span class="small me-2">Delete this link?</span>' +
        '<button class="btn btn-xs btn-danger me-1 lhp-del-link-yes">Delete</button>' +
        '<button class="btn btn-xs btn-outline-secondary lhp-del-link-no">Cancel</button>'
      );
      $cell.find(".lhp-del-link-no").one("click", function () { $cell.html(orig); });
      $cell.find(".lhp-del-link-yes").one("click", function () {
        ajax("lhp_delete_share_link", { token: token },
          function () { toast("Link deleted."); loadEPLinks(); },
          function (m) { $cell.html(orig); toast(m, "error"); }
        );
      });
    });
    } catch(e) { console.error("[LHP EP Dashboard] Init error:", e); }
  }

  var epLogoId = 0;

  function loadEPProfile() {
    ajax("lhp_get_ep_profile", {}, function (d) {
      $("#ep-name").val(d.name);
      $("#ep-email").val(d.email);
      $("#ep-firm").val(d.firm_name);
      $("#ep-phone").val(d.phone);
      $("#ep-bio").val(d.bio || "");
      epLogoId = d.logo_id || 0;
      var bg = d.logo_bg || 'light';
      $('input[name="ep-logo-bg"][value="' + bg + '"]').prop('checked', true);
      applyLogoBgPreview(bg);
      if (d.logo_url) {
        $("#ep-logo-preview").html('<img src="' + esc(d.logo_url) + '" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain">');
        var $av = $(".lhp-sidebar-user .lhp-avatar-lg");
        if (!$av.hasClass("lhp-avatar-logo")) {
          $av.addClass("lhp-avatar-logo").html('<img src="' + esc(d.logo_url) + '" alt="Logo" class="lhp-sidebar-avatar-img">');
        }
      }
    });
  }

  function applyLogoBgPreview(bg) {
    var $prev = $("#ep-logo-preview");
    if (bg === 'dark') {
      $prev.css({ background: 'rgba(15,10,40,0.85)', border: '1px solid rgba(255,255,255,0.15)' });
    } else {
      $prev.css({ background: '#f8fafc', border: '2px dashed var(--lhp-border)' });
    }
  }

  function saveEPProfile() {
    var firm = $("#ep-firm").val().trim();
    if (!firm) { toast("Firm Name is required.", "error"); return; }
    var epPhoneVal = $("#ep-phone").val().trim();
    if (epPhoneVal && !isPhone(epPhoneVal)) {
      toast("Please enter a valid phone number (10+ digits).", "error");
      $("#ep-phone").addClass("is-invalid").trigger("focus");
      return;
    }
    var $btn = $("#lhp-save-ep-profile");
    btnLoad($btn, true);
    ajax("lhp_save_ep_profile", {
      name: $("#ep-name").val(),
      firm_name: firm,
      phone: epPhoneVal,
      bio: $("#ep-bio").val(),
      logo_id: epLogoId,
      logo_bg: $('input[name="ep-logo-bg"]:checked').val() || 'light',
    }, function () {
      btnLoad($btn, false);
      toast("Profile saved.");
      loadEPUniqueLink();
      var newName = $("#ep-name").val().trim();
      var newFirm = $("#ep-firm").val().trim();
      $(".lhp-sidebar-user .lhp-sidebar-user-info .fw-semibold").text(newName);
      var $firm = $(".lhp-sidebar-user .lhp-sidebar-firm");
      if (newFirm) {
        if ($firm.length) { $firm.text(newFirm); }
        else { $(".lhp-sidebar-user .lhp-sidebar-user-info").append('<div class="lhp-sidebar-firm">' + esc(newFirm) + '</div>'); }
      } else { $firm.remove(); }
      // Update large avatar initials from new name (BUG #5)
      if (newName) {
        var _epParts = newName.split(/\s+/);
        var _epAv = _epParts.map(function(w){ return w.charAt(0).toUpperCase(); }).join('');
        var $epAvLg = $(".lhp-sidebar-user .lhp-avatar-lg");
        if (!$epAvLg.hasClass("lhp-avatar-logo")) $epAvLg.text(_epAv);
        $(".lhp-avatar-sm").text(_epAv);
      }
    }, function (m) {
      btnLoad($btn, false);
      toast(m, "error");
    });
  }

  function loadEPUniqueLink() {
    ajax("lhp_get_ep_token", {}, function(d) {
      $("#ep-unique-link-url").val(d.url);
      $("#ep-unique-link-count").text(d.count);
      $("#ep-preview-unique-link").attr("href", d.url).show();
    }, function() {
      $("#ep-unique-link-url").val("Error loading link. Please refresh.");
    });
  }

  function loadEPLinks() {
    ajax("lhp_get_ep_links", {}, function (d) {
      var links = d.links || [];
      $("#ep-stat-total-links").text(links.length);
      var created = links.filter(function (l) { return l.client_id; }).length;
      $("#ep-stat-clients-created").text(created);
      var withLH = links.filter(function (l) { return l.has_record; }).length;
      $("#ep-stat-active").text(withLH);
      if (!links.length) {
        $("#ep-links-body").html('<tr><td colspan="5" class="text-center py-5 text-muted"><i class="bi bi-link-45deg fs-1 d-block mb-2 opacity-25"></i>No links generated yet. Click "Invite Specific Client" to send one.</td></tr>');
        return;
      }
      $("#ep-links-body").html(links.map(function (l) {
        var status = l.client_id
          ? '<span class="lhp-badge-complete"><i class="bi bi-check-circle me-1"></i>Registered</span>'
          : '<span class="lhp-badge-draft"><i class="bi bi-clock me-1"></i>Pending</span>';
        var lhStatus = l.has_record
          ? '<span class="text-success small"><i class="bi bi-folder2-open me-1"></i>Family Lighthouse Created</span>'
          : '<span class="text-muted small">—</span>';
        var resendBtn = l.client_id
          ? ''
          : '<button class="btn btn-sm btn-outline-secondary lhp-resend-invite-btn" data-token="' + esc(l.token) + '" title="Resend invite email"><i class="bi bi-send me-1"></i>Resend</button>';
        return '<tr><td><div class="fw-semibold">' + esc(l.client_email) + '</div><div class="text-muted small">' + esc(l.client_name || "") + '</div></td>' +
          '<td>' + status + '<br>' + lhStatus + '</td>' +
          '<td class="text-muted small">' + esc(l.created) + '</td>' +
          '<td><div class="d-flex gap-1">' +
          resendBtn +
          '<button class="btn btn-sm btn-outline-danger lhp-del-link-btn" data-token="' + esc(l.token) + '" title="Delete invite link"><i class="bi bi-trash"></i></button>' +
          '</div></td></tr>';
      }).join(""));
    });
  }
  function loadRecords() {
    $("#lhp-records-body").html(
      '<tr><td colspan="7" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</td></tr>',
    );
    ajax(
      "lhp_get_records",
      {},
      function (records) {
        allRecords = records;
        renderStats(records);
        renderTable(records);
      },
      function (m) {
        toast(m, "error");
      },
    );
  }
  function renderStats(records) {
    var complete = records.filter(function (r) {
      return r.status === "complete";
    }).length;
    var draft = records.length - complete;
    $("#stat-total, #stat-total-records").text(records.length);
    $("#stat-complete, #stat-complete-records").text(complete);
    $("#stat-draft-records").text(draft);
    $("#all-records-count").text(records.length);
  }
  function renderTable(records) {
    if (!records.length) {
      $("#lhp-empty").show();
      $("#lhp-table-card").hide();
      return;
    }
    $("#lhp-empty").hide();
    $("#lhp-table-card").show();
    $("#lhp-records-body").html(
      records
        .map(function (r) {
          var badge =
            r.status === "complete"
              ? '<span class="lhp-badge-complete"><i class="bi bi-check-circle me-1"></i>Complete</span>'
              : '<span class="lhp-badge-draft"><i class="bi bi-clock me-1"></i>In Progress</span>';
          return (
            '<tr data-name="' +
            (r.subject_name || "").toLowerCase() +
            '" data-status="' +
            r.status +
            '">' +
            '<td><div class="fw-semibold">' +
            (esc(r.subject_name) ||
              '<span class="text-muted fst-italic">No name yet</span>') +
            "</div></td>" +
            '<td class="text-muted">' +
            (esc(r.subject_dob) || "—") +
            "</td>" +
            '<td><div class="lhp-progress-wrap"><div class="lhp-prog"><div class="lhp-prog-fill" style="width:' +
            r.completion +
            '%"></div></div><span class="lhp-prog-pct">' +
            r.completion +
            "%</span></div></td>" +
            "<td>" +
            badge +
            "</td>" +
            '<td class="text-muted small">' +
            esc(r.created) +
            "</td>" +
            '<td><div class="d-flex gap-2">' +
            '<button class="btn btn-sm btn-outline-secondary lhp-view-btn" data-id="' +
            r.id +
            '" title="View full record"><i class="bi bi-eye me-1"></i>View</button>' +
            '<button class="btn btn-sm lhp-btn-outline-primary lhp-edit-btn" data-id="' +
            r.id +
            '"><i class="bi bi-pencil-square me-1"></i>Edit</button>' +
            '<button class="btn btn-sm btn-outline-danger lhp-delete-btn" data-id="' +
            r.id +
            '" data-name="' + esc(r.subject_name || '') + '" data-completion="' + (r.completion || 0) + '"><i class="bi bi-trash"></i></button>' +
            "</div></td></tr>"
          );
        })
        .join(""),
    );
  }
  function filterRecords(q) {
    var status = $("#lhp-filter-status").val();
    renderTable(
      allRecords.filter(function (r) {
        return (
          (!q || (r.subject_name || "").toLowerCase().includes(q)) &&
          (!status || r.status === status)
        );
      }),
    );
  }

  /* ═══════════════════════════════════════════════════════
     MULTI-STEP FORM MODAL
  ═══════════════════════════════════════════════════════ */
  var msStep = 1,
    msTotalSteps = 7,
    formPendingFiles = [];

  function initFormModal() {
    var el = document.getElementById("lhp-form-modal");
    if (!el) return;

    el.addEventListener("hidden.bs.modal", function () {
      msStep = 1;
      formPendingFiles = [];
      renderMs5PendingList();
    });
    // Off first to prevent double-binding if called twice
    $("#ms-next").off("click").on("click", msNext);
    $("#ms-prev")
      .off("click")
      .on("click", function () {
        if (msStep > 1) {
          msStep--;
          updateStep();
        }
      });
    // Delegated — safe to call multiple times
    $(document)
      .off("click", ".lhp-add-row")
      .on("click", ".lhp-add-row", function () {
        addRow($(this).data("table"));
      });
    $(document)
      .off("click", ".lhp-remove-row")
      .on("click", ".lhp-remove-row", function () {
        var $tbody = $(this).closest("tbody");
        if ($tbody.attr("id") === "children-body" && $tbody.find("tr").length <= 1) {
          toast("At least one row is required and cannot be removed.", "error");
          return;
        }
        $(this).closest("tr").remove();
      });
    $(document)
      .off("input", "#letters-body textarea")
      .on("input", "#letters-body textarea", function () {
        this.style.height = "auto";
        this.style.height = this.scrollHeight + "px";
      });
    $(document)
      .off("mousedown", "#letters-body textarea")
      .on("mousedown", "#letters-body textarea", function () {
        var ta = this;
        $(document).one("mouseup.letresize", function () {
          var h = parseInt(ta.style.height);
          if (h && !isNaN(h)) {
            ta.style.setProperty("height", h + "px", "important");
          }
        });
      });
    $(document)
      .off("change", 'input[name^="burial_pref_"]')
      .on("change", 'input[name^="burial_pref_"]', syncChoice);

    initDelegatedStep();
    initFormUploads();

    $(document).off("click",".ms5-del-file").on("click",".ms5-del-file",function(){
      var attId = $(this).data("att");
      var rid = parseInt($("#lhp-record-id").val()) || 0;
      if (!rid) return;
      ajax("lhp_delete_file", { record_id: rid, attachment_id: attId }, function(docs){
        renderMs5UploadedDocs(docs, rid);
        toast("File removed.", "info");
      });
    });
  }

  /* ── Form wizard: step-5 file staging ── */
  function initFormUploads() {
    var ALLOWED_TYPES = ["application/pdf","application/msword",
      "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
      "image/jpeg","image/png"];
    var MAX_BYTES = 10 * 1024 * 1024;

    $(document).off("click","#ms5-upload-zone").on("click","#ms5-upload-zone",function(){
      $("#ms5-file-input").trigger("click");
    });

    $(document).off("change","#ms5-file-input").on("change","#ms5-file-input",function(){
      var files = Array.from(this.files || []);
      var errors = [];
      files.forEach(function(f){
        if (!ALLOWED_TYPES.includes(f.type)) {
          errors.push(esc(f.name) + ": unsupported file type.");
          return;
        }
        if (f.size > MAX_BYTES) {
          errors.push(esc(f.name) + ": exceeds 10 MB limit.");
          return;
        }
        // Prevent duplicates by name
        var dup = formPendingFiles.some(function(p){ return p.name === f.name && p.size === f.size; });
        if (!dup) formPendingFiles.push(f);
      });
      if (errors.length) toast(errors.join(" "), "error");
      renderMs5PendingList();
      $(this).val("");
    });

    $(document).off("click",".ms5-remove-pending").on("click",".ms5-remove-pending",function(){
      var idx = parseInt($(this).data("idx"));
      formPendingFiles.splice(idx, 1);
      renderMs5PendingList();
    });
  }

  function renderMs5PendingList() {
    if (!formPendingFiles.length) {
      $("#ms5-pending-list").html("");
      return;
    }
    var html = formPendingFiles.map(function(f, i){
      var sizeStr = f.size >= 1048576
        ? (f.size/1048576).toFixed(1)+" MB"
        : Math.round(f.size/1024)+" KB";
      return '<div class="lhp-pending-file-item">' +
        '<i class="bi bi-file-earmark-fill text-warning"></i>' +
        '<span class="lhp-pf-name" title="'+esc(f.name)+'">'+esc(f.name)+'</span>' +
        '<span class="lhp-pf-size">'+sizeStr+'</span>' +
        '<span class="lhp-pending-file-badge">pending</span>' +
        '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 ms5-remove-pending" data-idx="'+i+'" title="Remove"><i class="bi bi-x-circle"></i></button>' +
        '</div>';
    }).join("");
    $("#ms5-pending-list").html(html);
  }

  function renderMs5UploadedDocs(docs, recordId) {
    if (!docs || !docs.length) { $("#ms5-uploaded-list").html(""); return; }
    var html = '<div class="mb-1 text-muted small fw-semibold">Already uploaded:</div>' +
      docs.map(function(d){
        var icon = d.type && d.type.includes("pdf")
          ? "bi-file-earmark-pdf-fill text-danger"
          : d.type && d.type.includes("image")
            ? "bi-file-image-fill text-success"
            : "bi-file-earmark-text-fill text-primary";
        return '<div class="lhp-file-item">' +
          '<i class="bi '+icon+' lhp-file-icon"></i>' +
          '<div><div class="lhp-file-name">'+esc(d.name)+'</div>' +
          '<div class="lhp-file-meta">'+esc(d.size)+' &middot; '+esc(d.uploaded)+'</div></div>' +
          '<div class="lhp-file-actions ms-auto">' +
          '<a href="'+cfg.ajax_url+'?action=lhp_download_file&attachment_id='+encodeURIComponent(d.id)+'&record_id='+encodeURIComponent(recordId)+'&filename='+encodeURIComponent(d.name)+'&nonce='+encodeURIComponent(cfg.nonce)+'" class="btn btn-sm btn-outline-secondary" title="Download" download><i class="bi bi-download"></i></a>' +
          (recordId ? '<button class="btn btn-sm btn-outline-danger ms5-del-file" data-att="'+d.id+'" title="Delete"><i class="bi bi-trash"></i></button>' : '') +
          '</div></div>';
      }).join("");
    $("#ms5-uploaded-list").html(html);
  }

  function uploadPendingFiles(recordId, files, onDone) {
    if (!files.length) { if (onDone) onDone(); return; }
    var file = files.shift();
    var fd = new FormData();
    fd.append("action", "lhp_upload_file");
    fd.append("nonce", cfg.nonce);
    fd.append("record_id", recordId);
    fd.append("file", file);
    $.ajax({ url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false })
      .done(function(r) {
        if (r && !r.success && r.data === "Security check failed.") {
          refreshNonce(null);
        }
      })
      .always(function(){ uploadPendingFiles(recordId, files, onDone); });
  }

  function syncChoice() {
    $(this)
      .closest(".lhp-choice-cards")
      .find(".lhp-choice-inner")
      .each(function () {
        var checked = $(this).prev("input").is(":checked");
        $(this).toggleClass("lhp-choice-selected", checked);
      });
    var name = $(this).attr("name");
    if (name && name.indexOf("burial_pref") === 0) {
      var prefix = name.replace("burial_pref", "").replace(/^_/, "");
      var $ashes = prefix ? $('.burial-ashes[data-owner="' + prefix + '"]') : $("#burial-ashes").closest(".burial-ashes");
      if ($(this).val() === "cremation" && $(this).is(":checked")) {
        $ashes.show();
      } else {
        $ashes.hide();
      }
    }
  }

  function openFormModal(recordId, clientId) {
    resetForm();
    $("#lhp-record-id").val(recordId || 0);
    $("#lhp-record-client-id").val(clientId || currentClientId || 0);
    msStep = 1;
    if (recordId) {
      ajax(
        "lhp_get_record",
        { record_id: recordId },
        function (data) {
          populateForm(data);
          updateStep();
          showModal("lhp-form-modal");
        },
        function (m) {
          toast(m, "error");
        },
      );
    } else {
      updateStep();
      showModal("lhp-form-modal");
    }
  }

  function resetForm() {
    $(
      "#lhp-form-modal input[type=text],#lhp-form-modal input[type=email],#lhp-form-modal input[type=tel],#lhp-form-modal input[type=date],#lhp-form-modal textarea",
    ).val("");
    $(
      "#lhp-form-modal input[type=radio],#lhp-form-modal input[type=checkbox]",
    ).prop("checked", false);
    $("#lhp-form-modal .lhp-choice-inner").removeClass("lhp-choice-selected");
    $(
      "#children-body,#access-body,#items-body,#bank-body,#insurance-body,#letters-body",
    ).html("");
    $("#form-error,#form-success").addClass("d-none").text("");
    ["children", "access", "items", "bank", "insurance", "letters"].forEach(
      function (t) {
        addRow(t);
      },
    );
    delegatedEntries = [];
    renderDelegatedList();
    formPendingFiles = [];
    $("#ms5-pending-list,#ms5-uploaded-list").html("");
  }

  function populateForm(data) {
    computeOwnerLabels(data);
    var s = data.subject || {};
    $("#s-full-name").val(s.full_name || "");
    $("#s-pref-name").val(s.preferred_name || "");
    $("#s-dob").val(s.dob || "");
    $("#s-phone").val(s.phone || "");
    $("#s-email").val(s.email || "");
    $("#s-address").val(s.address || "");
    // ── NEW: relationship ──
    $("#s-relationship-to-owner").val(s.relationship_to_owner || "");
    var b = data.burial || {};
    var bo1 = b.owner1 || {}, bo2 = b.owner2 || {};
    if (bo1.preference) $('input[name="burial_pref_owner1"][value="' + bo1.preference + '"]').prop("checked", true).trigger("change");
    if (bo2.preference) $('input[name="burial_pref_owner2"][value="' + bo2.preference + '"]').prop("checked", true).trigger("change");
    if (bo1.preference) $('input[name="burial_pref"][value="' + bo1.preference + '"]').prop("checked", true).trigger("change");
    $("#burial-requests-o1").val(bo1.requests || "");
    $("#burial-home-o1").val(bo1.funeral_home || "");
    $("#burial-requests-o2").val(bo2.requests || "");
    $("#burial-home-o2").val(bo2.funeral_home || "");
    $("#burial-ashes").val(bo1.ashes || bo2.ashes || "");
    $("#burial-donation").val(bo1.donation || bo2.donation || "");
    $("#burial-other").val(bo1.other || bo2.other || "");
    function fill(bodyId, table, arr) {
      $("#" + bodyId).html("");
      (arr && arr.length ? arr : [null]).forEach(function (r) {
        addRow(table, r || undefined);
      });
    }
    // Deduplicate on load to fix any previously double-saved entries
    // Show every saved beneficiary as-is; duplicates are only pointed out when saving
    currentBeneficiaries = (data.children || []).filter(function(b) { return (b.full_name || '').trim() !== ''; });
    data.children = currentBeneficiaries;
    fill("children-body", "children", data.children || []);
    fill("access-body", "access", data.access_people || []);
    fill("items-body", "items", data.personal_items || []);
    fill("bank-body", "bank", data.bank_accounts || []);
    fill("insurance-body", "insurance", data.life_insurance || []);
    fill("letters-body", "letters", data.letters || []);
    renderMs5UploadedDocs(data.docs || [], data.id || parseInt($("#lhp-record-id").val()) || 0);
    // Load delegated users for step 6
    if (data.delegated_users) {
      delegatedEntries = data.delegated_users;
    } else {
      delegatedEntries = [];
    }
    renderDelegatedList();

    // Render pending access_people activation panel in Step 3 for planner
    renderPendingAccessPanel(data.access_people || [], data.id || parseInt($("#lhp-record-id").val()) || 0);
  }

  function renderPendingAccessPanel(accessPeople, recordId) {
    // Death-certificate review is no longer used: the Keyholder opens the Family Lighthouse
    $("#ms-3-pending-panel").hide().html('');
    return;
    var pending = accessPeople.filter(function(p) {
      return p.privilege === 'view_after_death' && p.status !== 'active' && p.user_id;
    });
    var selfActivated = accessPeople.filter(function(p) {
      return p.self_activated && p.status === 'active' && p.death_doc_id;
    });
    var $panel = $("#ms-3-pending-panel");
    if (!pending.length && !selfActivated.length) { $panel.hide().html(''); return; }

    var html = '';

    // Pending: planner can activate
    if (pending.length) {
      html += '<div class="alert alert-warning mt-3" role="alert">' +
        '<div class="fw-semibold mb-2"><i class="bi bi-hourglass-split me-2"></i>Pending death verification — ' + pending.length + ' person' + (pending.length > 1 ? 's' : '') + '</div>' +
        '<p class="small mb-2">These people need death verification before their access activates:</p>' +
        '<div class="d-flex flex-wrap gap-2">' +
        pending.map(function(p) {
          return '<button class="btn btn-sm btn-warning acc-activate-btn" data-id="' + esc(p.id || '') + '" data-rid="' + esc(String(recordId)) + '">' +
            '<i class="bi bi-file-earmark-medical me-1"></i>Activate: ' + esc(p.full_name || p.name || p.email) + '</button>';
        }).join('') +
        '</div></div>';
    }

    // pending_review: planner must approve or reject
    var pendingReview = accessPeople.filter(function(p) {
      return p.status === 'pending_review' && p.self_activated;
    });
    if (pendingReview.length) {
      html += '<div class="alert alert-warning mt-3 border-warning" role="alert">' +
        '<div class="fw-semibold mb-2"><i class="bi bi-eye me-2"></i>Awaiting your review — ' + pendingReview.length + ' document' + (pendingReview.length > 1 ? 's' : '') + ' submitted</div>' +
        '<p class="small mb-3">These people uploaded a death certificate and verified via OTP. Review the document and approve or reject:</p>' +
        '<div class="d-flex flex-column gap-2">' +
        pendingReview.map(function(p) {
          var docUrl = p.death_doc_id ? '' : '';
          return '<div class="d-flex align-items-center gap-2 p-2 border rounded bg-white flex-wrap">' +
            '<div class="flex-grow-1"><span class="fw-semibold small">' + esc(p.full_name || p.name || p.email) + '</span>' +
            (p.death_doc_name ? '<span class="text-muted small ms-2"><i class="bi bi-paperclip me-1"></i>' + esc(p.death_doc_name) + '</span>' : '') +
            (p.submitted_at ? '<span class="text-muted small ms-2">Submitted: ' + esc(p.submitted_at.split(' ')[0]) + '</span>' : '') +
            '</div>' +
            '<div class="d-flex gap-2">' +
            '<button class="btn btn-sm btn-success acc-approve-btn" data-id="' + esc(p.id || '') + '" data-rid="' + esc(String(recordId)) + '" data-name="' + esc(p.full_name || p.name || '') + '">' +
            '<i class="bi bi-check-circle me-1"></i>Approve</button>' +
            '<button class="btn btn-sm btn-outline-danger acc-reject-btn" data-id="' + esc(p.id || '') + '" data-rid="' + esc(String(recordId)) + '" data-name="' + esc(p.full_name || p.name || '') + '">' +
            '<i class="bi bi-x-circle me-1"></i>Reject</button>' +
            '</div></div>';
        }).join('') +
        '</div></div>';
    }

    $panel.html(html).show();
  }

  function updateStep() {
    $(".lhp-modal-step").removeClass("active");
    $("#ms-" + msStep).addClass("active");
    $(".lhp-step-item").each(function () {
      var s = parseInt($(this).data("step"));
      $(this).removeClass("active done");
      if (s === msStep) $(this).addClass("active");
      else if (s < msStep) {
        $(this).addClass("done");
        $(this).find(".lhp-step-num").html('<i class="bi bi-check2"></i>');
      } else $(this).find(".lhp-step-num").text(s);
    });
    $("#ms-prev").css("visibility", msStep > 1 ? "visible" : "hidden");
    $("#ms-next").html(
      msStep === msTotalSteps
        ? '<i class="bi bi-cloud-check-fill me-2"></i>Save Record'
        : 'Continue <i class="bi bi-arrow-right ms-1"></i>',
    );
    $("#ms-progress-text").text("Step " + msStep + " of 7");
    if (msStep === msTotalSteps) buildReview();
  }

  function msNext() {
    // ── Step 1: Subject info validation ───────────────────
    if (msStep === 1) {
      var errs = [];

      // Relationship required
      if (!$("#s-relationship-to-owner").val()) {
        $("#s-relationship-to-owner").addClass("is-invalid");
        errs.push("Please select the relationship to the Family Lighthouse subject.");
      } else {
        $("#s-relationship-to-owner").removeClass("is-invalid");
      }

      // Full name required
      if (!$("#s-full-name").val().trim()) {
        $("#s-full-name").addClass("is-invalid");
        errs.push("Full legal name is required.");
      } else {
        $("#s-full-name").removeClass("is-invalid");
      }

      // Date of birth required
      if (!$("#s-dob").val()) {
        $("#s-dob").addClass("is-invalid");
        errs.push("Date of birth is required.");
      } else {
        $("#s-dob").removeClass("is-invalid");
      }

      // Email validation
      var sEmail = $("#s-email").val().trim();
      if (sEmail && !isEmail(sEmail)) {
        $("#s-email").addClass("is-invalid");
        errs.push("Please enter a valid email address.");
      } else {
        $("#s-email").removeClass("is-invalid");
      }

      // Phone validation (only if provided, skip if optout checked)
      var phone = $("#s-phone").val().trim();
      var phoneOo = $("#oo-s-phone").is(":checked");
      if (phone && !phoneOo && !isPhone(phone)) {
        $("#s-phone").addClass("is-invalid");
        errs.push("Please enter a valid phone number (10+ digits, e.g. +1 555 000 0000).");
      } else {
        $("#s-phone").removeClass("is-invalid");
      }

      // Address required
      if (!$("#s-address").val().trim()) {
        $("#s-address").addClass("is-invalid");
        errs.push("Primary address is required.");
      } else {
        $("#s-address").removeClass("is-invalid");
      }

      if (errs.length) {
        toast(errs[0], "error");
        // Focus first invalid field
        $("#ms-1 .is-invalid").first().trigger("focus");
        return;
      }
    }

    // ── Step 2: Beneficiaries validation ──
    if (msStep === 2) {
      var hasEmptyRows = false;
      $("#children-body tr").each(function () {
        var hasInput = $(this).find("[data-field]").filter(function () { return $(this).val().trim() !== ""; }).length > 0
                    || $(this).find('[data-optout]').is(":checked");
        if (!hasInput) hasEmptyRows = true;
      });
      if (hasEmptyRows) {
        toast("Please fill in or remove the empty beneficiary row before saving.", "error");
        return;
      }
      var childValid = true;
      var childErrMsgs = [];
      $("#children-body tr").each(function () {
        var $fn = $(this).find('[data-field="full_name"]');
        var $rel = $(this).find('[data-field="relationship"]');
        var $email = $(this).find('[data-field="email"]');
        var $phone = $(this).find('[data-field="phone"]');
        var phoneOo = $(this).find('[data-optout="phone"]');
        var rowHasData = $(this).find("[data-field]").filter(function () {
          return $(this).val().trim() !== "";
        }).length > 0;
        if (rowHasData) {
          if (!$fn.val().trim()) {
            $fn.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("Full Name is required for each beneficiary.");
          } else { $fn.removeClass("is-invalid"); }
          if (!$rel.val().trim()) {
            $rel.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("Relationship is required for each beneficiary.");
          } else { $rel.removeClass("is-invalid"); }
          // Email is required, unless "This person has no email, or I don't know it" is ticked
          var emailOo = $(this).find('[data-optout="email"]').is(":checked");
          if (emailOo) {
            $email.removeClass("is-invalid");
          } else if (!$email.val().trim()) {
            $email.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("Please add an email for each beneficiary, or tick \"This person has no email, or I don't know it\".");
          } else if (!isEmail($email.val().trim())) {
            $email.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("Invalid email address in Beneficiaries. Please enter a valid email.");
          } else { $email.removeClass("is-invalid"); }
          // Phone is required unless "Prefer not to include" is switched on
          if (!phoneOo.is(":checked") && !$phone.val().trim()) {
            $phone.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("Please add a phone number for each beneficiary, or switch on \"Prefer not to include\".");
          } else if ($phone.val().trim() && !phoneOo.is(":checked") && !isPhone($phone.val().trim())) {
            $phone.addClass("is-invalid"); childValid = false;
            childErrMsgs.push("That phone number does not look right. Please type at least 10 digits, for example 555 123 4567.");
          } else { $phone.removeClass("is-invalid"); }
        }
      });
      if (!childValid) {
        var uniqueChildErrs = childErrMsgs.filter(function(v, i, a) { return a.indexOf(v) === i; });
        toast(uniqueChildErrs.length === 1 ? uniqueChildErrs[0] : "Some beneficiaries have missing or invalid fields. Please review the highlighted fields.", "error");
        return;
      }
    }

    // ── Step 3: Access & Unlock validation ──
    if (msStep === 3) {
      var accessStepCheck = validateAccessRows("access-body");
      if (!accessStepCheck.valid) {
        toast(accessStepCheck.messages[0] || "Please complete all required Access fields.", "error");
        return;
      }
    }

    // ── Step 4: Personal items — if any row has data, both description + recipient required ──
    if (msStep === 4) {
      var itemsStepValid = true;
      $("#items-body tr").each(function () {
        var $desc  = $(this).find('[data-field="description"]');
        var $recip = $(this).find('[data-field="recipient"]');
        var descVal  = $desc.length  ? $desc.val().trim()  : '';
        var recipVal = $recip.length ? $recip.val().trim() : '';
        if (descVal || (recipVal && recipVal !== 'Select')) {
          if (!descVal)  { $desc.addClass("is-invalid");  itemsStepValid = false; }
          else            $desc.removeClass("is-invalid");
          if (!recipVal || recipVal === 'Select') { $recip.addClass("is-invalid"); itemsStepValid = false; }
          else            $recip.removeClass("is-invalid");
        }
      });
      if (!itemsStepValid) {
        toast("Each Personal Item requires both a Description and a Recipient.", "error");
        return;
      }
    }

    // ── Step 5: Bank account validation ──────
    if (msStep === 5) {
      var bankValid = true;
      var firstErr = ""; var _bankMsgs = [];
      $("#bank-body tr").each(function () {
        var $inst = $(this).find('[data-field="institution"]');
        var $type = $(this).find('[data-field="account_type"]');
        var $otherType = $(this).find('[data-field="account_type_other"]');
        var $lf = $(this).find('[data-field="last_four"]');
        var $owner = $(this).find('[data-field="owner"]');
        var instVal = $inst.val().trim();
        var typeVal = $type.val();
        var otherVal = $otherType.val().trim();
        var lfVal = $lf.val().trim();
        var ownerVal = $owner.val();
        var rowHasAny = instVal !== "" || typeVal !== "" || lfVal !== "" || (ownerVal !== "" && ownerVal !== null);
        if (!rowHasAny) { $inst.removeClass("is-invalid"); $type.removeClass("is-invalid"); $otherType.removeClass("is-invalid"); $lf.removeClass("is-invalid"); $owner.removeClass("is-invalid"); return; }
        if (!instVal || !/^(?=.*[A-Za-z])[A-Za-z0-9 .,&'\-]{1,60}$/.test(instVal)) {
          $inst.addClass("is-invalid"); bankValid = false;
          _bankMsgs.indexOf("Bank Name must be 1 to 60 characters and include a letter (numbers, spaces and . , & ' - are fine).") < 0 && _bankMsgs.push("Bank Name must be 1 to 60 characters and include a letter (numbers, spaces and . , & ' - are fine).");
        } else {
          $inst.removeClass("is-invalid");
        }
        if (typeVal === "") {
          $type.addClass("is-invalid"); bankValid = false;
          _bankMsgs.indexOf("Account Type is required.") < 0 && _bankMsgs.push("Account Type is required.");
        } else {
          $type.removeClass("is-invalid");
        }
        if (typeVal === "Other" && otherVal === "") {
          $otherType.addClass("is-invalid"); bankValid = false;
          _bankMsgs.indexOf("Please specify the account type.") < 0 && _bankMsgs.push("Please specify the account type.");
        } else {
          $otherType.removeClass("is-invalid");
        }
        if (lfVal !== "" && !/^\d{4}$/.test(lfVal)) {
          $lf.addClass("is-invalid"); bankValid = false;
          _bankMsgs.indexOf("Last 4 Digits must be exactly 4 numbers, or leave it empty.") < 0 && _bankMsgs.push("Last 4 Digits must be exactly 4 numbers, or leave it empty.");
        } else {
          $lf.removeClass("is-invalid");
        }
        if (ownerVal === "" || ownerVal === null) {
          $owner.addClass("is-invalid"); bankValid = false;
          _bankMsgs.indexOf("Owner is required.") < 0 && _bankMsgs.push("Owner is required.");
        } else {
          $owner.removeClass("is-invalid");
        }
      });
      if (!bankValid) {
        toast(_bankMsgs.join(" ") || "Please fix the highlighted bank account fields.", "error");
        return;
      }
      var insValid = true;
      var insErr = ""; var _insMsgs = [];
      $("#insurance-body tr").each(function () {
        var $prov = $(this).find('[data-field="provider"]');
        var $pol = $(this).find('[data-field="policy"]');
        var $owner = $(this).find('[data-field="owner"]');
        var provVal = $prov.val().trim();
        var polVal = $pol.val().trim();
        var ownerVal = $owner.val();
        var rowHasAny = provVal !== "" || polVal !== "" || (ownerVal !== "" && ownerVal !== null);
        if (!rowHasAny) { $prov.removeClass("is-invalid"); $pol.removeClass("is-invalid"); $owner.removeClass("is-invalid"); return; }
        if (!provVal || provVal.length < 2 || !/[A-Za-z]/.test(provVal)) {
          $prov.addClass("is-invalid"); insValid = false;
          _insMsgs.indexOf("Provider must include at least 2 characters with at least one letter.") < 0 && _insMsgs.push("Provider must include at least 2 characters with at least one letter.");
        } else {
          $prov.removeClass("is-invalid");
        }
        if (!polVal || !/[A-Za-z0-9]/.test(polVal)) {
          $pol.addClass("is-invalid"); insValid = false;
          _insMsgs.indexOf("Policy # is required and must contain letters or numbers.") < 0 && _insMsgs.push("Policy # is required and must contain letters or numbers.");
        } else {
          $pol.removeClass("is-invalid");
        }
        if (ownerVal === "" || ownerVal === null) {
          $owner.addClass("is-invalid"); insValid = false;
          _insMsgs.indexOf("Owner is required.") < 0 && _insMsgs.push("Owner is required.");
        } else {
          $owner.removeClass("is-invalid");
        }
      });
      if (!insValid) {
        toast(_insMsgs.join(" "), "error");
        return;
      }
      var letterValid = true;
      var letterErr = "";
      $("#letters-body tr").each(function () {
        var $recip = $(this).find('[data-field="recipient"]');
        var $content = $(this).find('[data-field="content"]');
        var recipVal = $recip.val();
        var contentVal = $content.val().trim();
        var rowHasAny = (recipVal !== "" && recipVal !== null) || contentVal !== "";
        if (!rowHasAny) { $recip.removeClass("is-invalid"); $content.removeClass("is-invalid"); return; }
        if (recipVal === "" || recipVal === null) {
          $recip.addClass("is-invalid"); letterValid = false;
          if (!letterErr) letterErr = "Please select a recipient for each message.";
        } else {
          $recip.removeClass("is-invalid");
        }
        if (/<[^>]*>|onerror\s*=|onclick\s*=/i.test(contentVal)) {
          $content.addClass("is-invalid"); letterValid = false;
          if (!letterErr) letterErr = "Message must not contain HTML or script tags.";
        } else {
          contentVal = contentVal.replace(/<[^>]*>/g, "");
          if (!contentVal || contentVal.length < 3 || !/[A-Za-z]/.test(contentVal)) {
            $content.addClass("is-invalid"); letterValid = false;
            if (!letterErr) letterErr = "Message must be at least 3 characters and include at least one letter.";
          } else {
            $content.removeClass("is-invalid");
          }
        }
      });
      if (!letterValid) {
        toast(letterErr, "error");
        return;
      }
    }

    if (msStep === 2) {
      currentBeneficiaries = getTableData("children-body").filter(function(r) { return r.full_name; });
      rebuildBeneficiarySelects();
    }
    if (msStep < msTotalSteps) {
      msStep++;
      updateStep();
    } else submitForm();
  }

  function getTableData(bodyId) {
    var rows = [];
    $("#" + bodyId + " tr").each(function () {
      var row = {};
      var $tr = $(this);
      $tr
        .find("[data-field]")
        .each(function () {
          var val = $(this).val();
          row[$(this).data("field")] = Array.isArray(val) ? val.join(", ") : val;
        });
      $tr.find("[data-optout]:checked").each(function () {
        var target = $(this).data("optout");
        row[target] = '__optout__';
      });
      if (
        Object.values(row).some(function (v) {
          return v && String(v).trim();
        })
      )
        rows.push(row);
    });
    return rows;
  }

  function applyAccessBeneficiaryDetails($row, nameVal) {
    if (!$row || !$row.length || !nameVal) return;
    var $email = $row.find('input[data-field="email"]');
    var $phone = $row.find('input[data-field="phone"]');
    for (var i = 0; i < currentBeneficiaries.length; i++) {
      if (currentBeneficiaries[i].full_name === nameVal) {
        var emailVal = currentBeneficiaries[i].email || "";
        var phoneVal = currentBeneficiaries[i].phone || "";
        var emailOo = emailVal === '__optout__';
        var phoneOo = phoneVal === '__optout__';
        if ($email.length) $email.val(emailOo ? "" : emailVal);
        if ($phone.length) $phone.val(phoneOo ? "" : phoneVal);
        $row.find('[data-optout="email"]').prop("checked", emailOo).closest(".lhp-optout").toggleClass("is-checked", emailOo);
        $row.find('[data-optout="phone"]').prop("checked", phoneOo).closest(".lhp-optout").toggleClass("is-checked", phoneOo);
        break;
      }
    }
  }

  function validateAccessRows(bodyId) {
    var valid = true;
    var messages = [];
    var fieldLabels = {
      full_name: "Name",
      privilege: "Access Privilege",
    };
    $("#" + bodyId + " tr").each(function(idx) {
      var $row = $(this);
      var rowData = {};
      $row.find("[data-field]").each(function() {
        var key = $(this).data("field");
        rowData[key] = ($(this).val() || "").trim();
      });
      var rowHasData = Object.keys(fieldLabels).some(function(key) {
        return (rowData[key] || "") !== "";
      });
      if (!rowHasData) {
        $row.find("[data-field]").removeClass("is-invalid");
        return;
      }
      Object.keys(fieldLabels).forEach(function(key) {
        var $field = $row.find('[data-field="' + key + '"]');
        var $oo = $row.find('[data-optout="' + key + '"]');
        if ($oo.is(":checked")) { $field.removeClass("is-invalid"); return; }
        if (!rowData[key]) {
          $field.addClass("is-invalid");
          messages.push("Row " + (idx + 1) + ": " + fieldLabels[key] + " is required.");
          valid = false;
        } else if (key === "email" && !isEmail(rowData[key])) {
          $field.addClass("is-invalid");
          messages.push("Row " + (idx + 1) + ": Invalid email format.");
          valid = false;
        } else if (key === "phone" && !isPhone(rowData[key])) {
          $field.addClass("is-invalid");
          messages.push("Row " + (idx + 1) + ": That phone number does not look right. Please type at least 10 digits.");
          valid = false;
        } else {
          $field.removeClass("is-invalid");
        }
      });
    });
    return { valid: valid, messages: messages };
  }

  function collectPayload() {
    return {
      record_id: parseInt($("#lhp-record-id").val()) || 0,
      client_id: parseInt($("#lhp-record-client-id").val()) || 0,
      subject: JSON.stringify({
        full_name: $("#s-full-name").val(),
        preferred_name: $("#s-pref-name").val(),
        dob: $("#s-dob").val(),
        address: $("#s-address").val(),
        email: $("#s-email").val(),
        phone: $("#oo-s-phone").is(":checked") ? "" : $("#s-phone").val(),
        relationship_to_owner: $("#s-relationship-to-owner").val(),
      }),
      children: JSON.stringify(getTableData("children-body")),
      access_people: JSON.stringify(getTableData("access-body")),
      personal_items: JSON.stringify(getTableData("items-body")),
      burial: JSON.stringify({
        owner1: {
          preference: $('input[name="burial_pref_owner1"]:checked').val() || $('input[name="burial_pref"]:checked').val() || '',
          requests: $('#burial-requests-o1').val() || $('#burial-requests').val() || '',
          funeral_home: $('#burial-home-o1').val() || $('#funeral-home').val() || '',
          ashes: $('#burial-ashes').val() || '',
          donation: $('#burial-donation').val() || '',
          other: $('#burial-other').val() || '',
        },
        owner2: {
          preference: $('input[name="burial_pref_owner2"]:checked').val() || '',
          requests: $('#burial-requests-o2').val() || '',
          funeral_home: $('#burial-home-o2').val() || '',
          ashes: '',
          donation: '',
          other: '',
        },
      }),
      bank_accounts: JSON.stringify(getTableData("bank-body").map(function (r) {
        if (r.account_type === "Other" && r.account_type_other) r.account_type = r.account_type_other;
        delete r.account_type_other;
        return r;
      })),
      life_insurance: JSON.stringify(getTableData("insurance-body")),
      letters: JSON.stringify(getTableData("letters-body")),
    };
  }

  function buildReview() {
    var s = {
      full_name: $("#s-full-name").val(),
      dob: $("#s-dob").val(),
      address: $("#s-address").val(),
      phone: $("#s-phone").val(),
      email: $("#s-email").val(),
      relationship: $("#s-relationship-to-owner").val() || "—",
    };

    // Relationship label map
    var relMap = {
      self: "Myself", parent: "Parent / Guardian", spouse: "Spouse / Partner",
      child: "Adult Child", sibling: "Sibling", grandparent: "Grandparent",
      "in-law": "In-Law", friend: "Close Friend", other: "Other"
    };
    var relLabel = relMap[s.relationship] || s.relationship;

    var bankRows = getTableData("bank-body");
    var childRows = getTableData("children-body");
    var accessRows = getTableData("access-body");
    var itemRows = getTableData("items-body");
    var insRows = getTableData("insurance-body");
    var letterRows = getTableData("letters-body");

    // Build bank display (mask to "•••• XXXX")
    var bankDisplay = bankRows.length
      ? bankRows.map(function(b){ return esc((b.institution||"?") + " — " + (b.account_type||"") + " •••• " + (b.last_four||"????") ); }).join("<br>")
      : "None";

    var ol = getOwnerLabels();
    var burialO1 = $('input[name="burial_pref_owner1"]:checked').val();
    var burialO2 = $('input[name="burial_pref_owner2"]:checked').val();
    var burialVal = burialO1 ? ol.o1 + ': ' + burialO1 : '';
    burialVal += burialO2 ? (burialVal ? ' | ' : '') + ol.o2 + ': ' + burialO2 : '';

    var items = [
      { icon: "bi-diagram-2", label: "Relationship to You", value: relLabel, highlight: true },
      { icon: "bi-person-vcard", label: "Subject Name", value: (s.full_name || "—") + (s.dob ? " · DOB: " + s.dob : "") },
      { icon: "bi-telephone", label: "Phone", value: $("#oo-s-phone").is(":checked") ? "Prefer not to include" : (s.phone || "—") },
      { icon: "bi-envelope", label: "Email", value: s.email || "—" },
      { icon: "bi-geo-alt", label: "Address", value: s.address || "—" },
      { icon: "bi-people", label: "Children / Heirs", value: childRows.length ? childRows.length + (childRows.length === 1 ? " person: " : " people: ") + childRows.map(function(c){return c.full_name||"?";}).join(", ") : "None added" },
      { icon: "bi-shield-lock", label: "Access Contacts", value: accessRows.length ? accessRows.length + (accessRows.length === 1 ? " person: " : " people: ") + accessRows.map(function(a){return a.full_name||"?";}).join(", ") : "None added" },

      { icon: "bi-flower1", label: "Burial Preference", value: burialVal || "—" },
      { icon: "bi-gift", label: "Personal Items", value: itemRows.length ? itemRows.length + (itemRows.length === 1 ? " item" : " items") : "None added" },
      { icon: "bi-bank", label: "Bank Accounts", value: bankRows.length ? bankRows.length + (bankRows.length === 1 ? " account" : " accounts") : "None added" },
      { icon: "bi-file-earmark-text", label: "Life Insurance", value: insRows.length ? insRows.length + (insRows.length === 1 ? " policy" : " policies") : "None added" },
      { icon: "bi-envelope-heart", label: "Letters & Messages", value: letterRows.length ? letterRows.length + (letterRows.length === 1 ? " letter" : " letters") : "None added" },
      { icon: "bi-people-fill", label: "Delegated Users", value: delegatedEntries.length ? delegatedEntries.length + (delegatedEntries.length === 1 ? " person" : " people") : "None added" },
    ];
    $("#lhp-review-summary").html(
      items
        .map(function (i) {
          var highlightStyle = i.highlight ? "background:var(--lhp-primary-light,#eff6ff);border-left:4px solid var(--lhp-primary);" : "";
          return (
            '<div class="lhp-review-item" style="' + highlightStyle + '">' +
            '<div class="lhp-review-item-label"><i class="bi ' + i.icon + ' me-1"></i>' + i.label + "</div>" +
            '<div class="lhp-review-item-value">' + (i.raw ? i.value : esc(i.value)) + "</div></div>"
          );
        })
        .join(""),
    );
  }

  function submitForm() {
    if (!$("#lhp-acknowledge").is(":checked")) {
      toast("Please check the acknowledgement box.", "error");
      return;
    }
    var $btn = $("#ms-next");
    $btn
      .prop("disabled", true)
      .html(
        '<span class="spinner-border spinner-border-sm me-2"></span>Saving Record…',
      );
    ajax(
      "lhp_save_record",
      collectPayload(),
      function (data) {
        $("#form-success")
          .text("Saved! " + data.completion + "% complete.")
          .removeClass("d-none");
        toast("Record saved.");
        $("#lhp-record-id").val(data.record_id);
        $btn.prop("disabled", false).html('<i class="bi bi-cloud-check-fill me-2"></i>Save Record');
        loadRecords();
        // Flush buffered delegated entries for newly-created records
        var tempEntries = delegatedEntries.filter(function(d) { return String(d.id).indexOf('temp_') === 0; });
        tempEntries.forEach(function(d) {
          ajax('lhp_save_delegated_user', {
            record_id: data.record_id, name: d.name, email: d.email,
            relationship: d.relationship, condition_type: d.condition_type,
            condition_date: d.condition_date, condition_event: d.condition_event,
          }, function(res) {
            delegatedEntries = delegatedEntries.filter(function(x) { return x.id !== d.id; });
            delegatedEntries.push(res.entry);
          });
        });
        if (formPendingFiles.length) {
          uploadPendingFiles(data.record_id, formPendingFiles.slice(), function () {
            formPendingFiles = [];
            renderMs5PendingList();
            setTimeout(function () { hideModal("lhp-form-modal"); }, 800);
          });
        } else {
          setTimeout(function () { hideModal("lhp-form-modal"); }, 1800);
        }
      },
      function (msg) {
        $btn
          .prop("disabled", false)
          .html('<i class="bi bi-cloud-check-fill me-2"></i>Save Record');
        $("#form-error").text(msg).removeClass("d-none");
        toast(msg, "error");
      },
    );
  }

  /* ── addRow: append a new row to an existing tbody in DOM ── */
  function addRow(table, d) {
    var bodyId = {
      children: "children-body",
      access: "access-body",
      items: "items-body",
      bank: "bank-body",
      insurance: "insurance-body",
      letters: "letters-body",
    }[table];
    var html = buildRowHtml(table, d || {});
    if (!bodyId || !html) return;
    $("#" + bodyId).append(html);
  }

  // The last row can't disappear (the form needs one empty row), so deleting it clears it instead
  var ROW_TABLES = { "children-body": "children", "access-body": "access", "items-body": "items", "bank-body": "bank", "insurance-body": "insurance", "letters-body": "letters" };
  function removeOrClearRow($row) {
    var $tb = $row.closest("tbody");
    if ($tb.find("tr").length > 1) { $row.remove(); return; }
    var table = ROW_TABLES[$tb.attr("id")];
    var html = table ? buildRowHtml(table, {}) : "";
    if (!html) { $row.find("input:not([type=checkbox]),textarea").val(""); return; }
    $row.replaceWith(html);
    toast("Row cleared. Type new details, or click Save Changes to finish.", "success");
  }

  /* ═══════════════════════════════════════════════════════
     PARENT DASHBOARD
  ═══════════════════════════════════════════════════════ */
  var myData = {},
    currentSection = "",
    currentBeneficiaries = [];

  function lhTitleText(o1First, o2First) {
    if (!o1First) return "My Family Lighthouse";
    return o2First
      ? "Welcome to " + o1First + " and " + o2First + "'s Family Lighthouse"
      : "Welcome to " + o1First + "'s Family Lighthouse";
  }

  function initWelcomeModal() {
    var cfg = window.lhpInviteConfig || {};
    if (!cfg.isNewInvite && !cfg.needsPassword) return;

    var heading = cfg.invitedBy
      ? "You've been invited by " + cfg.invitedBy + "!"
      : "Welcome to Our Family Lighthouse!";
    var sub = cfg.invitedBy
      ? "A Family Lighthouse record has been set up for you. Create a password to access it."
      : "Please create a password to secure your account.";
    $("#lhp-welcome-heading").text(heading);
    $("#lhp-welcome-subtext").text(sub);
    getModal("lhp-welcome-modal").show();

    $(document).on("click", "#lhp-welcome-save-pass", function () {
      var $btn = $(this);
      var pass  = $("#welcome-pass").val();
      var pass2 = $("#welcome-pass2").val();
      $("#welcome-error").addClass("d-none").text("");
      if (lhpPasswordProblem(pass)) {
        $("#welcome-error").removeClass("d-none").text(lhpPasswordProblem(pass));
        return;
      }
      if (pass !== pass2) {
        $("#welcome-error").removeClass("d-none").text("Passwords do not match.");
        return;
      }
      btnLoad($btn, true);
      ajax("lhp_set_invite_password", { password: pass, password2: pass2 }, function () {
        $("#welcome-success").removeClass("d-none").text("Password saved! Welcome to your Family Lighthouse.");
        btnLoad($btn, false);
        setTimeout(function () {
          var modal = bootstrap.Modal.getInstance(document.getElementById("lhp-welcome-modal"));
          if (modal) modal.hide();
          if (window.history && window.history.replaceState) {
            var url = window.location.href.replace(/[?&]lhp_new_invite=1/, "");
            window.history.replaceState({}, document.title, url);
          }
        }, 1500);
      }, function (msg) {
        btnLoad($btn, false);
        $("#welcome-error").removeClass("d-none").text(msg);
      });
    });
  }

  function initParentDashboard() {
    initSidebar();
    var qv = new URLSearchParams(window.location.search).get("view");
    lhpFirstView = qv === "profile" ? "my-profile" : (qv === "billing" ? "my-billing" : "");
    if (lhpFirstView && !$("#view-" + lhpFirstView).length) lhpFirstView = "";
    if (lhpFirstView) showFirstView();   // open it at once, no flash of the dashboard first
    var msState = $(".lhp-root").attr("data-membership") || "off";
    if ($("#view-my-billing").length && (msState === "none" || msState === "pending" ||
        /[?&](pms-action|pmsscscd|pms_gateway_payment_id|pms-subscription-id|subscription_id|pmsrfr|lhp_view|lhp_ms)=/.test(location.search))) {
      lhpBillingFirst = true;
    }
    $(document).on("click", ".lhp-ms-go-billing", function (e) { e.preventDefault(); showBilling(); });
    lhpPlanCards();
    // After a billing step is done, drop its one-time link from the address bar so a refresh doesn't reopen it
    if (/[?&](pms-action|lhp_view)=/.test(location.search) && !$("#view-my-billing .lhp-ms-step").length && window.history.replaceState) {
      try { history.replaceState(null, "", location.pathname); } catch (e) {}
    }
    initParentMultiRecords();
    loadParentProfile();
    // Also init delegated step for parent forms
    initDelegatedStep();
    $("#lhp-save-pprofile").on("click", saveParentProfile);
    $(document).off("click", "#lhp-save-o2-profile").on("click", "#lhp-save-o2-profile", saveParentOwner2);
    $(document).off("click", "#lhp-resend-verify").on("click", "#lhp-resend-verify", function () {
      var $b = $(this);
      if ($b.prop("disabled")) return;
      $b.prop("disabled", true);
      ajax("lhp_resend_verification", {}, function (m) {
        $b.prop("disabled", false);
        toast(typeof m === "string" ? m : "Email sent.");
      }, function (m) { $b.prop("disabled", false); toast(m, "error"); });
    });
    $(document).off("click", "#lhp-resend-o2").on("click", "#lhp-resend-o2", function () {
      var $b = $(this), rid = parseInt($("#lhp-my-record-id").val()) || 0;
      if (!rid || $b.prop("disabled")) return;
      $b.prop("disabled", true);
      ajax("lhp_resend_owner2_invite", { record_id: rid }, function (m) {
        $b.prop("disabled", false);
        $("#ppar-o2-error").addClass("d-none");
        $("#ppar-o2-success").text(typeof m === "string" ? m : "Email sent.").removeClass("d-none");
        toast("Email sent again to the co-owner.");
      }, function (m) {
        $b.prop("disabled", false);
        $("#ppar-o2-success").addClass("d-none");
        $("#ppar-o2-error").text(m).removeClass("d-none");
      });
    });
    // Add Co-Owner button → show form
    $(document).off("click", "#ppar-o2-add-btn").on("click", "#ppar-o2-add-btn", function() {
      $("#ppar-o2-empty").hide();
      $("#ppar-o2-fields").show();
      $("#ppar-o2-cancel-btn").show();
      $("#ppar-o2-name").trigger("focus");
    });
    // Cancel → hide form, show empty state
    $(document).off("click", "#ppar-o2-cancel-btn").on("click", "#ppar-o2-cancel-btn", function() {
      $("#ppar-o2-fields").hide();
      $("#ppar-o2-cancel-btn").hide();
      $("#ppar-o2-empty").show();
      $("#ppar-o2-name,#ppar-o2-email,#ppar-o2-phone").val("");
      $("#ppar-o2-error,#ppar-o2-success").addClass("d-none");
    });
    $(document).off("click", "#lhp-show-pass-form").on("click", "#lhp-show-pass-form", function () {
      $("#ppar-pass-form").slideDown(180);
      $(this).hide();
    });
    $(document).off("click", "#lhp-cancel-pass").on("click", "#lhp-cancel-pass", function () {
      $("#ppar-pass-form").slideUp(180);
      $("#lhp-show-pass-form").show();
      $("#ppar-new-pass,#ppar-confirm-pass").val("");
      $("#ppar-pass-success,#ppar-pass-error").addClass("d-none");
    });
    $(document).off("click", "#lhp-change-pass").on("click", "#lhp-change-pass", changeParentPassword);

    $(document).off("click", ".lhp-open-section").on("click", ".lhp-open-section", function () {
      openSectionModal($(this).data("section"));
    });
    $(document).off("click", ".lhp-add-row").on("click", ".lhp-add-row", function () {
      addRow($(this).data("table"));
    });
    $(document).off("change", ".lhp-acct-type-sel").on("change", ".lhp-acct-type-sel", function () {
      var $otherInput = $(this).closest(".lhp-acct-type-wrap").find(".lhp-acct-type-other");
      if ($(this).val() === "Other") {
        $otherInput.show();
      } else {
        $otherInput.hide().val("");
      }
    });
    $(document).off("click", ".lhp-remove-row").on("click", ".lhp-remove-row", function () {
      var $tbody = $(this).closest("tbody");
      var $row = $(this).closest("tr");
      var isLast = $tbody.find("tr").length <= 1;
      function doRemove() { removeRecipPanels($row); removeOrClearRow($row); }
      var rowHasData = $row.find("input:not([type=checkbox]):not([type=hidden]),textarea,select").filter(function () { return ($(this).val() || "").trim() !== ""; }).length > 0 ||
        $row.find(".lhp-recip-value").filter(function () { return ($(this).val() || "") !== ""; }).length > 0;
      if (isLast && !rowHasData && $tbody.attr("id") !== "children-body") {
        lhpDialog({
          id: "lhp-empty-row-wrap", tone: "info", icon: "bi-info-circle-fill", title: "This row is empty",
          message: "There is nothing to delete here. Fill in the boxes, or use Add another to make more rows.",
          buttons: [{ kind: "primary", icon: "bi-check-lg", label: "OK" }]
        });
        return;
      }
      var yesLabel = isLast ? "Yes, clear it" : "Yes, remove";

      if ($tbody.attr("id") === "children-body") {
        var bName = ($row.find('[data-field="full_name"]').val() || "").trim();
        var lowerName = bName.toLowerCase();
        function has(list) { return String(list || "").split(",").map(function (x) { return x.trim(); }).indexOf(bName) > -1; }
        var assignedItems = bName && myData ? (myData.personal_items || []).filter(function (x) { return (x.recipient || "").trim() === bName; }) : [];
        var assignedLetters = bName && myData ? (myData.letters || []).filter(function (x) { return has(x.recipient || ""); }) : [];
        var assignedDocs = bName && myData ? (myData.docs || []).filter(function (x) { return has(x.recipient || ""); }) : [];
        var details = [];
        if (assignedItems.length) details.push(assignedItems.length + " Personal Item" + (assignedItems.length > 1 ? "s" : ""));
        if (assignedLetters.length) details.push(assignedLetters.length + " Letter" + (assignedLetters.length > 1 ? "s" : ""));
        if (assignedDocs.length) details.push(assignedDocs.length + " Document" + (assignedDocs.length > 1 ? "s" : ""));
        var title, msg, icon = "bi-exclamation-triangle-fill";
        if (details.length) {
          title = "Beneficiary In Use";
          msg = '"' + bName + '" is currently assigned to ' + details.join(", ") + ". If you " + (isLast ? "clear" : "remove") + " them, they will also be taken off " + (details.length > 1 ? "these" : "this") + " when you save, and you can choose someone else afterwards. Do you want to continue?";
        } else {
          var assignedUnlock = myData && myData.unlock_person && !Array.isArray(myData.unlock_person) &&
            (myData.unlock_person.type === "beneficiary") && (myData.unlock_person.name || "").trim() === bName;
          var assignedAccess = bName && myData ? (myData.access_people || []).filter(function (p) { return (p.full_name || "").trim() === bName; }) : [];
          if (assignedUnlock) details.push("Unlock Person");
          if (assignedAccess.length) details.push("Access & Unlock contact");
          var nm = bName || "this beneficiary";
          title = isLast ? "Clear this row?" : "Remove Beneficiary";
          msg = details.length
            ? '"' + nm + '" is currently used as: ' + details.join(", ") + ". " + (isLast ? "Clearing" : "Removing") + " this beneficiary will clear those references. This cannot be undone."
            : (isLast ? 'Clear all the details of "' + nm + '"? This cannot be undone.' : 'Remove "' + nm + '" from your beneficiaries? This cannot be undone.');
        }
        lhpDialog({
          id: "lhp-benef-confirm-wrap", tone: "danger", icon: icon, title: title, message: msg,
          buttons: [
            { id: "lhp-benef-confirm-cancel", kind: "ghost", icon: "bi-arrow-left-circle", label: "No, keep it" },
            { id: "lhp-benef-confirm-yes", kind: "danger", icon: "bi-trash3-fill", label: yesLabel, onClick: doRemove }
          ]
        });
        return;
      }
      if (isLast) {
        lhpDialog({
          id: "lhp-clear-row-wrap", tone: "danger", icon: "bi-eraser-fill", title: "Clear this row?",
          message: "Do you want to clear all the information in this row? This cannot be undone.",
          buttons: [
            { kind: "ghost", icon: "bi-arrow-left-circle", label: "No, keep it" },
            { kind: "danger", icon: "bi-trash3-fill", label: "Yes, clear it", onClick: doRemove }
          ]
        });
        return;
      }
      if (!rowHasData) { doRemove(); return; }
      lhpDialog({
        id: "lhp-clear-row-wrap", tone: "danger", icon: "bi-trash3-fill", title: "Delete this row?",
        message: "All the information in this row will be removed. This cannot be undone.",
        buttons: [
          { kind: "ghost", icon: "bi-arrow-left-circle", label: "No, keep it" },
          { kind: "danger", icon: "bi-trash3-fill", label: "Yes, delete row", onClick: doRemove }
        ]
      });
    });
    $(document).on(
      "change",
      'input[name^="burial_pref_"]',
      syncChoice,
    );

    // Init existing "Other" selects on page load
    setTimeout(function() {
      $('#items-body select[data-field="recipient"], #letters-body select[data-field="recipient"]').each(function() {
        if ($(this).val() === 'Other') otherMakeInput($(this), 'Enter name');
      });
    }, 100);

    // Section modal save - use delegated to avoid double-binding
    $(document)
      .off("click", "#lhp-save-section")
      .on("click", "#lhp-save-section", saveSection);

    // Unlock radio toggle — one delegated handler, never re-registered
    $(document)
      .off("change.unlocktype")
      .on("change.unlocktype", 'input[name="unlock-type"]', function() {
        if ($(this).val() === 'custom') {
          $('#unlock-benef-panel').hide();
          $('#unlock-custom-panel').show();
        } else {
          $('#unlock-benef-panel').show();
          $('#unlock-custom-panel').hide();
        }
      });
    $(document)
      .off("change.unlockbenef")
      .on("change.unlockbenef", '#unlock-beneficiary-name', function() {
        $('#unlock-benef-email').val($(this).find('option:selected').data('email') || '');
      });
    $(document)
      .off("click.khrelock")
      .on("click.khrelock", '.lhp-kh-relock', function() {
        var $b = $(this);
        lhpConfirm({ id: "lhp-relock-wrap", tone: "warn", icon: "bi-lock-fill", title: "Lock it again?",
          message: "Beneficiaries set to \"after I pass away\" will no longer be able to see your Family Lighthouse.",
          noLabel: "No, keep it open", yesLabel: "Yes, lock it", yesIcon: "bi-lock-fill" }, function () {
          $b.prop('disabled', true);
          ajax("lhp_keyholder_relock", { record_id: $b.data('rid') }, function () {
            toast("Your Family Lighthouse is locked again.", "success");
            if (myData && myData.keyholder) myData.keyholder.unlocked_at = "";
            $b.closest('.alert').replaceWith('<div class="alert alert-secondary py-2 mb-3"><i class="bi bi-lock-fill me-1"></i>Locked again.</div>');
            $(".lhp-kh-opened-banner").remove();
          }, function (m) { $b.prop('disabled', false); toast(m, "error"); });
        });
      });
    $(document)
      .off("click.khresend")
      .on("click.khresend", '.lhp-kh-resend', function() {
        var $b = $(this);
        lhpConfirm({ id: "lhp-resend-wrap", tone: "warn", icon: "bi-envelope-fill", title: "Send a new key?",
          message: "We will email the Keyholder a new key. The old key will stop working.",
          noLabel: "No, keep the old key", yesLabel: "Yes, send it", yesKind: "primary", yesIcon: "bi-envelope-check-fill" }, function () {
          $b.prop('disabled', true);
          ajax("lhp_keyholder_resend", { record_id: $b.data('rid') }, function (st) {
            toast("A new key was emailed to " + (st.key_sent_to || "the Keyholder") + ".", "success");
            $b.prop('disabled', false);
          }, function (m) { $b.prop('disabled', false); toast(m, "error"); });
        });
      });

    // ── NEW: "Review Full Family Lighthouse" button (parent) ──────
    $(document).on("click", "#lhp-parent-review-btn", function () {
      var recordId = parseInt($("#lhp-my-record-id").val()) || 0;
      if (!recordId) {
        toast("Please open a Family Lighthouse record first.", "info");
        return;
      }
      openRecordDetail(recordId);
    });

    // ── Welcome / invite modal ──────────────────────────
    initWelcomeModal();
  }

  function loadMyRecord(recordId, cb) {
    ajax(
      "lhp_get_record",
      { record_id: recordId },
      function (data) {
        myData = data;
        if (data.updated_at) myData._updated_at = data.updated_at;
        // Deduplicate on load to fix any previously double-saved entries
    // Show every saved beneficiary as-is; duplicates are only pointed out when saving
    currentBeneficiaries = (data.children || []).filter(function(b) { return (b.full_name || '').trim() !== ''; });
    data.children = currentBeneficiaries;
        computeOwnerLabels(data);
        updateRings(data.completion);
        renderSectionCards(data);
        if (typeof cb === 'function') cb();
      },
      function (m) {
        toast(m, "error");
      },
    );
  }
  function updateRings(pct) {
    pct = parseInt(pct) || 0;
    $("#header-pct,#sidebar-pct").text(pct + "%");
    $("#header-arc,#sidebar-arc").attr("stroke-dasharray", pct + ",100");
    // Dynamic arc stroke colour: red→yellow→green
    var colour = pct < 40 ? "#ef4444" : pct < 80 ? "#f59e0b" : "#10b981";
    $("#header-arc").attr("stroke", colour);
    // Update subtitle text
    var sub =
      pct >= 100
        ? "Profile complete!"
        : pct > 0
          ? "Keep filling in sections"
          : "Start filling in sections";
    $("#header-completion-pill .lhp-pill-sub").text(sub);
  }

  var sectionDefs = [
    { key: "children", icon: "bi-people", title: "Beneficiaries" },
    { key: "unlock", icon: "bi-key-fill", title: "Who can open your Family Lighthouse after you pass away" },
    { key: "access", icon: "bi-shield-lock", title: "Access Privileges" },
    { key: "personal_items", icon: "bi-gift", title: "Personal Items" },
    { key: "burial", icon: "bi-flower2", title: "End of Life Preferences" },
    { key: "bank_accounts", icon: "bi-bank", title: "Bank Accounts" },
    {
      key: "life_insurance",
      icon: "bi-file-earmark-text",
      title: "Life Insurance",
    },
    { key: "letters", icon: "bi-envelope-heart", title: "Letters & Messages" },
    { key: "documents", icon: "bi-paperclip", title: "Documents & Photos" },
    { key: "social_media", icon: "bi-phone-fill", title: "Social Media" },
    { key: "additional_wishes", icon: "bi-journal-text", title: "Additional Instructions & Wishes" },
  ];

  function secPreview(key, data) {
    var d = data[key] || {};
    function lst(arr, f) {
      return arr && arr.length
        ? arr
            .slice(0, 3)
            .map(function (i) {
              return i[f] || "";
            })
            .filter(Boolean)
            .join(", ") +
            (arr.length > 3 ? " +" + (arr.length - 3) + " more" : "")
        : null;
    }
    if (key === "children") return lst(data.children, "full_name");
    if (key === "access") return lst(data.access_people, "full_name");
    if (key === "unlock") return data.unlock_person && data.unlock_person.name ? data.unlock_person.name : null;
    if (key === "personal_items")
      return lst(data.personal_items, "description");
    if (key === "burial") {
      var b1 = d.owner1 || {};
      var b2 = d.owner2 || {};
      return (b1.preference || b2.preference) ? "Completed" : null;
    }
    if (key === "bank_accounts") return lst(data.bank_accounts, "institution");
    if (key === "life_insurance") return lst(data.life_insurance, "provider");
    if (key === "documents") {
      var docFiles = (data.docs||[]).filter(function(f){ return f._section !== 'letters' && f._section !== 'personal_items'; });
      if (!docFiles.length) return null;
      var withRecip = docFiles.filter(function(doc){ return doc.recipient; });
      return docFiles.length + " file(s)" + (withRecip.length ? ", " + withRecip.length + " assigned" : "");
    }
    if (key === "letters") {
      var letFiles = (data.docs||[]).filter(function(d){ return d._section === 'letters'; });
      var letAssigned = letFiles.filter(function(d){ return d.recipient; });
      var letterCount = (data.letters||[]).length;
      var parts = [];
      if (letterCount) parts.push(letterCount + (letterCount === 1 ? ' message' : ' messages'));
      if (letFiles.length) parts.push(letFiles.length + (letFiles.length === 1 ? ' file' : ' files') + (letAssigned.length ? ', ' + letAssigned.length + ' assigned' : ''));
      return parts.length ? parts.join(', ') : null;
    }
    if (key === "social_media") return data.social_media ? data.social_media.slice(0, 60) + (data.social_media.length > 60 ? "…" : "") : (data.social_media_passwords_set ? "Passwords added" : null);
    if (key === "additional_wishes") return data.additional_wishes ? data.additional_wishes.slice(0, 60) + (data.additional_wishes.length > 60 ? "…" : "") : null;
    return null;
  }

  // The three steps everyone does first
  var startHereKeys = ["children", "access", "unlock"];

  // Progress = share of sections that have at least one entry filled in
  // "2026-12-10 14:03:00" -> "Dec 10, 2026"
  function lhpNiceDate(d) {
    var m = String(d || "").match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return String(d || "");
    var mo = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"][parseInt(m[2], 10) - 1];
    return mo + " " + parseInt(m[3], 10) + ", " + m[1];
  }

  function renderProgress(data) {
    var filled = sectionDefs.filter(function (def) { return !!secPreview(def.key, data); }).length;
    var total = sectionDefs.length;
    var pct = Math.round((filled / total) * 100);
    var msg = pct >= 100 ? "Every section has something in it. Wonderful work!"
      : pct === 0 ? "Let's get started. Each section you fill in moves this bar forward."
      : "Keep going. You can add more to any section at any time.";
    var khx = data.keyholder || {};
    var openedBanner = (khx.unlocked_at && !lhpReadOnly()) ? '<div class="alert alert-success d-flex flex-wrap align-items-center gap-2 py-2 mb-3 lhp-kh-opened-banner">' +
      '<div class="flex-grow-1"><i class="bi bi-unlock-fill me-1"></i><strong>Your Keyholder' + (khx.unlocked_by ? ' (' + esc(khx.unlocked_by) + ')' : '') + ' opened your Family Lighthouse on ' + esc(lhpNiceDate(khx.unlocked_at)) + '.</strong> Your beneficiaries can now see it.</div>' +
      '<button type="button" class="btn btn-sm btn-outline-danger lhp-kh-relock" data-rid="' + esc(String(data.id || '')) + '"><i class="bi bi-lock-fill me-1"></i>Lock again</button></div>' : '';
    return openedBanner + '<div class="lhp-progress" role="group" aria-label="How much of your Family Lighthouse is filled in">' +
      '<div class="lhp-progress-head"><span class="lhp-progress-title">Your progress</span>' +
      '<span class="lhp-progress-pct">' + pct + '% filled</span></div>' +
      '<div class="lhp-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '">' +
      '<div class="lhp-progress-fill' + (pct >= 100 ? ' is-complete' : '') + '" style="width:' + pct + '%"></div></div>' +
      '<div class="lhp-progress-foot"><span>' + filled + ' of ' + total + ' sections filled in</span><span>' + msg + '</span></div></div>';
  }

  // One short line under each card title
  var cardTaglines = {
    children: "Who will receive your things",
    unlock: "Who may open it when you are gone",
    access: "Who may open your Family Lighthouse now",
    personal_items: "Rings, keepsakes and heirlooms",
    burial: "Your wishes for your final care",
    bank_accounts: "Where your money is kept",
    life_insurance: "Your policies and who to call",
    letters: "Words for the people you love",
    documents: "Photos and papers to pass on",
    social_media: "What happens to your accounts",
    additional_wishes: "Anything else you want known"
  };

  // Beneficiaries saved without an email (they can add it later)
  function beneficiariesNeedingEmail(data) {
    return (data.children || []).filter(function (c) {
      return c && c.full_name && (!c.email || c.email === "__optout__");
    }).length;
  }

  function stepCard(def, data, stepNo, locked, readOnly, isNext) {
    var preview = secPreview(def.key, data);
    var filled = !!preview;
    var sub = cardTaglines[def.key] || "";
    // The card always shows its own description; the green colour and FILLED badge say it is done
    var note = "";
    if (def.key === "children" && filled) {
      var need = beneficiariesNeedingEmail(data);
      if (need) note = '<div class="lhp-email-note"><i class="bi bi-envelope-exclamation me-1"></i><strong>' + need + (need === 1 ? " person needs an email." : " people need an email.") + '</strong> You can add it later.</div>';
    }
    var btn;
    if (locked) {
      btn = '<button type="button" class="lhp-locked-btn" disabled aria-disabled="true"><i class="bi bi-lock-fill me-1"></i>Locked</button>';
    } else {
      var icon = readOnly ? "bi-eye" : (filled ? "bi-pencil-square" : "bi-plus-circle-fill");
      var lbl = readOnly ? "View" : (filled ? "Edit" : "Add Info");
      btn = '<button type="button" class="btn lhp-btn-primary-solid lhp-open-section lhp-step-btn" data-section="' + def.key + '"><i class="bi ' + icon + ' me-1"></i>' + lbl + '</button>';
    }
    var cls = "lhp-step-card h-100" + (filled ? " is-filled" : "") + (locked ? " is-locked" : "") + (stepNo ? " is-step" : "") + (isNext ? " is-next" : "");
    return '<div class="' + (stepNo ? "col-12 col-md-4" : "col-6 col-lg-3") + '"><div class="' + cls + '"' +
      (locked ? ' title="Finish Steps 1, 2 and 3 first"' : '') + '>' +
      (filled ? '<span class="lhp-filled-badge"><i class="bi bi-check-lg me-1"></i>FILLED</span>' : '') +
      (isNext ? '<span class="lhp-next-badge"><i class="bi bi-arrow-right-circle-fill me-1"></i>DO THIS NEXT</span>' : '') +
      '<div class="lhp-step-icon"><i class="bi ' + (locked ? "bi-lock-fill" : def.icon) + '"></i></div>' +
      '<div class="lhp-step-title">' + (stepNo ? "Step " + stepNo + ": " : "") + def.title + '</div>' +
      '<div class="lhp-step-sub">' + esc(sub) + '</div>' +
      note + '<div class="lhp-step-foot">' + btn + '</div></div></div>';
  }

  function renderSectionCards(data) {
    var readOnly = lhpReadOnly();
    var steps = startHereKeys.map(function (k) { return sectionDefs.find(function (def) { return def.key === k; }); }).filter(Boolean);
    var rest = sectionDefs.filter(function (def) { return startHereKeys.indexOf(def.key) === -1; });
    var stepsDone = steps.every(function (def) { return !!secPreview(def.key, data); });
    var nextIdx = readOnly ? -1 : steps.findIndex(function (def) { return !secPreview(def.key, data); });
    var stepsHtml = steps.map(function (def, i) { return stepCard(def, data, i + 1, false, readOnly, i === nextIdx); }).join("");
    var restHtml = rest.map(function (def) {
      // Steps 1, 2 and 3 come first: until all three are done every other section stays locked, filled or not (nothing is deleted)
      var locked = !readOnly && !stepsDone;
      return stepCard(def, data, 0, locked, readOnly);
    }).join("");
    var restNote = (readOnly || stepsDone) ? "" : '<p class="lhp-rest-note"><i class="bi bi-lock-fill me-1"></i>These open after you finish Steps 1, 2 and 3.</p>';
    $("#lhp-sections-grid").html(
      renderProgress(data) +
      '<h2 class="lhp-step-heading">Start here: 3 short steps</h2>' +
      '<div class="row g-3 mb-4">' + stepsHtml + '</div>' +
      '<h2 class="lhp-step-heading">Then add the rest</h2>' + restNote +
      '<div class="row g-3">' + restHtml + '</div>'
    );
  }

  /* ── Step-by-step guidance shown at the top of each section ── */
  var sectionGuides = {
    children: {
      what: "List the people you love and may want to leave things or messages to: children, grandchildren, other family, close friends.",
      steps: ["Type the person's full name.", "Say how they are related to you (pick from the list or type your own).", "Add their email. If they have none, or you don't know it, tick the box under it. You can add it later.", "Add their phone number. If you would rather not, switch on <strong>Prefer not to include</strong>."],
      example: "Mary Smith &middot; Daughter &middot; mary@email.com",
    },
    access: {
      what: "Choose which of your beneficiaries can open your Family Lighthouse, and when.",
      steps: ["Pick a person from your Beneficiaries list. If they are not in the list, select &ldquo;Other&rdquo; and add them to the list.", "Choose when they can see it: at any time, or only after you have passed away.", "Not sure? Choose &ldquo;after I have passed away&rdquo;. You can change this later."],
      example: "Mary Smith &middot; Can view after I have passed away",
    },
    unlock: {
      what: "Name your KEYHOLDER: one trusted person who opens your Family Lighthouse for your beneficiaries after you pass away. No death certificate is needed.",
      steps: ["Choose one of your beneficiaries, or pick &ldquo;Enter a different person&rdquo; and type their details.", "Check their email address. When you save, we email them a private key link.", "When the time comes, they press Unlock and each beneficiary gets an email invitation. The Keyholder cannot see what is inside unless you also made them a beneficiary.", "Good choices are an adult child, a close friend or your attorney. You can change the Keyholder at any time; the old key then stops working."],
      example: "John Smith &middot; Son &middot; john@example.com",
    },
    personal_items: {
      what: "Special belongings and who you would like to have them. Things with a story are just as important as things with value.",
      steps: ["Describe the item so it is easy to recognise.", "Choose who should receive it. If they are not in the list, select &ldquo;Other&rdquo; and add them to the list.", "Add where it is kept, or why it matters to you.", "Add a photo or file of the item in the last box on the same line."],
      example: "Grandma's gold ring &middot; Mary Smith &middot; &ldquo;In the jewellery box, top drawer&rdquo;",
    },
    burial: {
      what: "How you would like your life to be celebrated. Every detail you add here is one less decision for your family.",
      steps: ["Choose burial or cremation.", "Add any music, readings, flowers or places that matter to you.", "Leave anything you are unsure about blank."],
      example: "Cremation &middot; Ashes scattered at Lake Tahoe &middot; &ldquo;Play Moon River&rdquo;",
    },
    bank_accounts: {
      what: "Where your accounts are, so your family knows where to look. Never type full account numbers or passwords.",
      steps: ["Type the bank's name.", "Choose the type of account.", "Add only the last 4 digits, if you wish."],
      example: "Chase Bank &middot; Savings &middot; 5678",
    },
    life_insurance: {
      what: "Any life insurance policies, so your family knows to make a claim.",
      steps: ["Type the insurance company's name.", "Add the policy number, or where the papers are kept."],
      example: "MetLife &middot; Policy papers in the blue folder in the study",
    },
    letters: {
      what: "Personal words for the people you love. Write a message here, or upload a letter, photo or video.",
      steps: ["Choose who the message is for. If they are not in the list, select &ldquo;Other&rdquo; and add them to the list.", "Write as much or as little as you like. A few sentences is plenty.", "You can come back and add more at any time."],
      example: "For Sam: &ldquo;I want you to know how proud I am of you&hellip;&rdquo;",
    },
    documents: {
      what: "Copies of important papers and photos, such as your will, deeds or a list of contacts.",
      steps: ["Click the upload box and choose a file from your computer.", "Say who each file is for, if it is meant for someone in particular. If they are not in the list, select &ldquo;Other&rdquo; and add them to the list."],
      example: "Will.pdf &middot; House deed.pdf &middot; Family photo.jpg",
    },
    social_media: {
      what: "What should happen to your Facebook, email and other online accounts.",
      steps: ["List each account.", "Say whether it should be closed, kept as a memorial, or handed to someone.", "Optional: add logins and passwords in the Passwords box. You can skip it."],
      example: "Facebook: turn into a memorial page. Gmail: close the account.",
    },
    additional_wishes: {
      what: "Anything else your family should know that does not fit anywhere else.",
      steps: ["Write it in your own words. There is no wrong answer."],
      example: "Please look after my dog, Max. He likes two walks a day.",
    },
  };

  function sectionGuideHtml(section) {
    var g = sectionGuides[section];
    if (!g) return "";
    return '<details class="lhp-guide">' +
      '<summary><i class="bi bi-lightbulb me-2"></i>Need help? Click here to see how to fill this in</summary>' +
      '<div class="lhp-guide-body">' +
      '<p class="lhp-guide-what">' + g.what + '</p>' +
      '<ol class="lhp-guide-steps">' + g.steps.map(function (t) { return "<li>" + t + "</li>"; }).join("") + '</ol>' +
      (["children", "access", "personal_items", "bank_accounts", "life_insurance"].indexOf(section) > -1 ? '' : '<div class="lhp-guide-example"><span>Example</span>' + g.example + '</div>') +
      '<p class="lhp-guide-save"><i class="bi bi-check2-circle me-1"></i>Nothing has to be perfect. Click <strong>Save Changes</strong> when you are done, and come back any time to add more.</p>' +
      '</div></details>';
  }

  // Short explanations for column headings, shown with a (?) button
  var fieldHelp = {
    "Full Name": "Their full name, as it appears on official papers. For example: Mary Ann Smith.",
    "Relationship": "How this person is related to you. For example: Son, Daughter, Grandchild, Brother, Niece or Friend.",
    "Email": "Optional. Used only if you decide to give this person access.",
    "Phone": "Required. A number your family could use to reach them. If you would rather not add one, switch on \"Prefer not to include\" below the box.",
    "Access Privilege": "When this person may open your Family Lighthouse: at any time, or only after you have passed away.",
    "Item Description": "What the item is, described so anyone could recognise it. For example: Grandpa's pocket watch.",
    "Who Should Receive It": "The person you would like to have this item. Pick one or more of your beneficiaries.",
    "Add any thoughts or wishes": "Where the item is kept, or why it matters. For example: It was a gift from my mother.",
    "Photo or file": "Optional. Add one or more photos or files so your family can tell exactly which item you mean. For example, pictures of the ring.",
    "Institution": "The name of the bank or company. For example: Chase Bank.",
    "Account Type": "What kind of account it is, such as Checking or Savings.",
    "Last 4 Digits": "Optional. Only the last 4 digits, so your family can tell accounts apart. Never the full number.",
    "Owner": "Whose name the account or policy is in.",
    "Provider": "The insurance company's name. For example: MetLife.",
    "Policy #": "The policy number, or where the policy papers are kept.",
    "Notes": "Anything that would help your family. For example: Papers are in the blue folder.",
    "Recipient": "Who this message is for.",
    "Message": "Your message, in your own words. A few sentences is plenty.",
  };
  var relationshipOptions = ["Son", "Daughter", "Spouse", "Partner", "Grandson", "Granddaughter", "Brother", "Sister",
    "Mother", "Father", "Nephew", "Niece", "Cousin", "Son-in-law", "Daughter-in-law", "Stepson", "Stepdaughter", "Friend", "Attorney", "Caregiver"];

  function addFieldHelp($root) {
    $root.find("th").each(function () {
      var $th = $(this);
      if ($th.find(".lhp-help").length) return;
      var label = $.trim($th.clone().children().remove().end().text()).replace(/\s*\*$/, "");
      var tip = fieldHelp[label];
      if (!tip) return;
      $th.append(' <button type="button" class="lhp-help" aria-label="What goes in ' + esc(label) + '?" aria-expanded="false" data-label="' + esc(label) + '" title="' + esc(tip) + '"><i class="bi bi-question-circle"></i></button>');
    });
    if (!document.getElementById("lhp-rel-list")) {
      $("body").append('<datalist id="lhp-rel-list">' + relationshipOptions.map(function (o) { return '<option value="' + o + '">'; }).join("") + "</datalist>");
    }
    $root.find('input[data-field="relationship"]').attr("list", "lhp-rel-list");
  }
  // Clicking (?) shows the explanation in a box above that table (works on touch screens too)
  $(document).on("click", "#section-modal-body .lhp-help", function (e) {
    e.preventDefault();
    var $btn = $(this);
    if ($btn.hasClass("lhp-kh-q")) return;   // Step 3 has its own help box (below)
    var label = $btn.data("label");
    var $wrap = $btn.closest(".lhp-repeater");
    var $box = $wrap.prev(".lhp-field-help");
    var isOpen = $btn.attr("aria-expanded") === "true";
    $("#section-modal-body .lhp-help").attr("aria-expanded", "false");
    $box.remove();
    if (isOpen) return;
    $btn.attr("aria-expanded", "true");
    $('<div class="lhp-field-help" role="status"><i class="bi bi-info-circle-fill me-2"></i><strong>' + esc(label) + ':</strong> ' + esc(fieldHelp[label] || "") + '</div>').insertBefore($wrap);
  });
  // Step 3 (Keyholder): the same (?) help marks as the other pop-ups
  var khHelp = {
    "Email": "The email address the key is sent to. For example: mary@email.com.",
    "Full Name": "The Keyholder's full name, as you know them. For example: Mary Ann Smith.",
    "Role / Relationship": "Optional. How this person is connected to you. For example: Sibling or Estate Attorney.",
    "Phone": "Optional. A number your family could use to reach the Keyholder."
  };
  function khHelpMark(label) {
    return ' <button type="button" class="lhp-help lhp-kh-q" aria-label="What goes in ' + esc(label) + '?" aria-expanded="false" data-label="' + esc(label) + '" title="' + esc(khHelp[label] || "") + '"><i class="bi bi-question-circle"></i></button>';
  }
  $(document).on("click", "#section-modal-body .lhp-kh-q", function (e) {
    e.preventDefault();
    var $btn = $(this), label = $btn.data("label"), isOpen = $btn.attr("aria-expanded") === "true";
    $("#section-modal-body .lhp-kh-q").attr("aria-expanded", "false");
    $("#section-modal-body .lhp-field-help").remove();
    if (isOpen) return;
    $btn.attr("aria-expanded", "true");
    $('<div class="lhp-field-help mt-2" role="status"><i class="bi bi-info-circle-fill me-2"></i><strong>' + esc(label) + ':</strong> ' + esc(khHelp[label] || "") + '</div>').insertAfter($btn.closest("label"));
  });
  // Rows added later get the relationship list too
  $(document).on("focusin", '#section-modal-body input[data-field="relationship"]', function () {
    if (!this.getAttribute("list")) this.setAttribute("list", "lhp-rel-list");
  });

  /* ── Personal Items: one photo or file per item ── */
  function itemFileUrl(id, name) {
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    return cfg.ajax_url + "?action=lhp_download_file&attachment_id=" + encodeURIComponent(id) + "&record_id=" + encodeURIComponent(rid) +
      "&filename=" + encodeURIComponent(name || "file") + "&nonce=" + encodeURIComponent(cfg.nonce);
  }
  // Files attached to one item: [{id, name, type}, ...]. Older items stored one file in file_id/file_name/file_type.
  function itemFilesOf(d) {
    var list = [];
    if (Array.isArray(d.files)) list = d.files;
    else if (typeof d.files === "string" && d.files) { try { list = JSON.parse(d.files) || []; } catch (e) { list = []; } }
    if (!list.length && d.file_id) list = [{ id: d.file_id, name: d.file_name || "", type: d.file_type || "" }];
    return list.filter(function (f) { return f && f.id; });
  }
  function itemFileChip(f) {
    var isImg = (f.type || "").indexOf("image") === 0;
    var url = itemFileUrl(f.id, f.name);
    var icon = (f.type || "").indexOf("pdf") > -1 ? "bi-file-earmark-pdf-fill text-danger" : "bi-file-earmark-text-fill text-primary";
    var thumb = isImg ? '<img src="' + esc(url) + '" alt="">' : '<i class="bi ' + icon + '"></i>';
    return '<div class="lhp-item-file-chip lhp-tile" data-file-id="' + esc(f.id) + '">' +
      '<button type="button" class="lhp-tile-view" data-url="' + esc(url + "&inline=1") + '" data-dl="' + esc(url) + '" data-name="' + esc(f.name || "File") + '" data-type="' + esc(f.type || "") + '" title="' + esc(f.name || "File") + '" aria-label="Open ' + esc(f.name || "file") + '">' +
      '<span class="lhp-tile-thumb">' + thumb + '<span class="lhp-tile-zoom"><i class="bi bi-zoom-in"></i></span></span>' +
      '<span class="lhp-tile-name">' + esc(f.name || "File") + '</span></button>' +
      '<button type="button" class="lhp-item-file-remove lhp-tile-del" aria-label="Delete this file" title="Delete"><i class="bi bi-trash3-fill"></i></button></div>';
  }
  function itemFileInner(list) {
    var chips = list.map(itemFileChip).join("");
    return '<button type="button" class="lhp-item-file-drop" aria-label="Add photos or files for this item">' +
      '<i class="bi bi-cloud-arrow-up-fill"></i><span>' + (list.length ? "Add more" : "Add photos") + '</span></button>' + chips;
  }
  function itemFileCellHtml(d) {
    d = d || {};
    var list = itemFilesOf(d);
    return '<div class="lhp-item-file' + (list.length ? " has-file" : "") + '">' +
      '<input type="hidden" data-field="files" value="' + (list.length ? esc(JSON.stringify(list)) : "") + '">' +
      '<input type="file" class="lhp-item-file-input" accept="image/*,.pdf,.doc,.docx,.mp4,.mov,.webm" multiple hidden>' +
      '<div class="lhp-item-file-body">' + itemFileInner(list) + '</div></div>';
  }
  function getItemFiles($cell) {
    try { return JSON.parse($cell.find('[data-field="files"]').val() || "[]") || []; } catch (e) { return []; }
  }
  function setItemFiles($cell, list) {
    $cell.find('[data-field="files"]').val(list.length ? JSON.stringify(list) : "");
    $cell.toggleClass("has-file", list.length > 0).find(".lhp-item-file-body").html(itemFileInner(list));
  }
  var ITEM_FILE_MAX = 10 * 1024 * 1024;
  var itemUploadsUnsaved = [];   // ids uploaded in this panel session that aren't saved to an item yet
  var itemCloseConfirmed = false;
  var sectionBaseline = null;    // form snapshot taken when a section panel finishes opening
  var sectionCloseBypass = false; // true while closing after a save or "Don't save"
  function uploadItemFiles($cell, files) {
    var queue = Array.from(files || []);
    if (!queue.length) return;
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    var added = 0;
    function next() {
      if (!queue.length) {
        setItemFiles($cell, getItemFiles($cell));
        if (added) toast(added === 1 ? "File added. Click Save Changes to keep it with this item." : added + " files added. Click Save Changes to keep them with this item.");
        return;
      }
      var file = queue.shift();
      if (file.size > ITEM_FILE_MAX) { toast(file.name + ": exceeds the 10 MB limit.", "error"); next(); return; }
      var before = {};
      (myData.docs || []).forEach(function (x) { before[String(x.id)] = true; });
      $cell.find(".lhp-item-file-drop").replaceWith('<div class="lhp-item-file-busy"><span class="spinner-border spinner-border-sm me-2"></span>Uploading ' + esc(file.name) + '…</div>');
      var fd = new FormData();
      fd.append("action", "lhp_upload_file"); fd.append("nonce", cfg.nonce);
      fd.append("record_id", rid); fd.append("section", "personal_items"); fd.append("file", file);
      $.ajax({ url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false })
        .done(function (r) {
          if (!r || !r.success) { toast((r && r.data) || (file.name + ": upload failed."), "error"); return; }
          var docs = r.data.docs || [];
          myData.docs = docs;
          var doc = docs.filter(function (x) { return !before[String(x.id)]; }).pop();
          if (!doc) { toast(file.name + ": upload failed.", "error"); return; }
          var list = getItemFiles($cell);
          list.push({ id: String(doc.id), name: doc.name || file.name, type: doc.type || file.type });
          itemUploadsUnsaved.push(String(doc.id));
          $cell.find('[data-field="files"]').val(JSON.stringify(list));
          setItemFiles($cell, list);
          added++;
        })
        .fail(function () { toast(file.name + ": upload failed. Please try again.", "error"); })
        .always(next);
    }
    next();
  }
  $(document).on("click", "#section-modal-body .lhp-item-file-drop", function () {
    $(this).closest(".lhp-item-file").find(".lhp-item-file-input").trigger("click");
  });
  $(document).on("change", "#section-modal-body .lhp-item-file-input", function () {
    var fs = Array.from(this.files || []); $(this).val("");
    uploadItemFiles($(this).closest(".lhp-item-file"), fs);
  });
  $(document).on("dragover", "#section-modal-body .lhp-item-file", function (e) { e.preventDefault(); $(this).addClass("is-over"); });
  $(document).on("dragleave", "#section-modal-body .lhp-item-file", function () { $(this).removeClass("is-over"); });
  $(document).on("drop", "#section-modal-body .lhp-item-file", function (e) {
    e.preventDefault(); $(this).removeClass("is-over");
    uploadItemFiles($(this), ((e.originalEvent.dataTransfer || {}).files || []));
  });
  $(document).on("click", "#section-modal-body .lhp-item-file-remove", function () {
    var $cell = $(this).closest(".lhp-item-file");
    var id = String($(this).closest(".lhp-item-file-chip").data("file-id"));
    if (!id) return;
    lhpConfirm({ id: "lhp-del-file-wrap", icon: "bi-trash3-fill", title: "Delete this file?",
      message: "This file will be removed from the item. This cannot be undone.",
      yesLabel: "Yes, delete it", yesIcon: "bi-trash3-fill" }, function () {
      var rid = parseInt($("#lhp-my-record-id").val()) || 0;
      ajax("lhp_delete_file", { record_id: rid, attachment_id: id }, function (docs) {
        myData.docs = docs || [];
        setItemFiles($cell, getItemFiles($cell).filter(function (f) { return String(f.id) !== id; }));
        itemUploadsUnsaved = itemUploadsUnsaved.filter(function (x) { return x !== id; });
        toast("File removed. Click Save Changes to update the item.", "info");
      });
    });
  });

  function openSectionModal(section) {
    if (lhpReadOnly()) {
      $("#lhp-parent-review-btn").trigger("click");
      return;
    }
    // #lhp-section-modal is reused across sections — drop any leftover
    // "Add New Beneficiary" popup from a previous section before reopening.
    var stalePopup = document.getElementById('lhp-add-benef-popup-wrap');
    if (stalePopup && stalePopup.parentNode) stalePopup.parentNode.removeChild(stalePopup);
    currentSection = section;
    itemUploadsUnsaved = []; itemCloseConfirmed = false;
    sectionBaseline = null; sectionCloseBypass = false;
    computeOwnerLabels(myData);
    var def =
      sectionDefs.find(function (d) {
        return d.key === section;
      }) || {};
    $("#section-modal-title").html(
      '<i class="bi ' +
        (def.icon || "bi-pencil") +
        ' me-2"></i>' +
        (def.title || section),
    );
    $("#section-modal-body").html(sectionGuideHtml(section) + buildSectionForm(section, myData));
    // The section's own "information" line goes first, above "How to fill this in"
    var $intro = $("#section-modal-body").children("p").filter(function () { return $(this).find(".bi-info-circle").length > 0; }).first();
    if ($intro.length) $intro.removeClass("text-muted small mb-3").addClass("lhp-section-intro").prependTo("#section-modal-body");
    addFieldHelp($("#section-modal-body"));
    $("#section-save-error,#section-save-success").addClass("d-none").text("");
    if (section === "burial" && myData.burial) {
      ['owner1','owner2'].forEach(function(prefix) {
        var pref = (myData.burial[prefix] || {}).preference;
        if (pref) $('input[name="burial_pref_' + prefix + '"][value="' + pref + '"]').prop('checked', true).trigger('change');
      });
    }
    var SEC_MAX = 10 * 1024 * 1024;
    var SEC_TYPES = [
      "application/pdf",
      "application/msword",
      "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
      "application/vnd.ms-excel",
      "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      "application/vnd.ms-powerpoint",
      "application/vnd.openxmlformats-officedocument.presentationml.presentation",
      "text/plain",
      "application/zip",
      "image/jpeg","image/png","image/gif","image/webp",
      "video/mp4","video/quicktime","video/x-msvideo","video/webm",
    ];
    var SEC_ZONE_MAP = {
      "pi-files-list":  "pi-upload-zone",
      "sec-docs-list":  "sec-docs-upload-zone",
      "let-docs-list":  "let-docs-upload-zone",
    };
    var SEC_SECTION_MAP = {
      "sec-docs-list":  "documents",
      "let-docs-list":  "letters",
      "pi-files-list":  "personal_items",
    };

    function bindFileUpload(uploadZoneId, inputId, listId) {
      var secRidU = parseInt($("#lhp-my-record-id").val()) || 0;
      $(document).off("click","#" + uploadZoneId).on("click","#" + uploadZoneId, function(){
        $("#" + inputId).trigger("click");
      });
      $(document).off("dragover","#" + uploadZoneId).on("dragover","#" + uploadZoneId, function(e){
        e.preventDefault(); $(this).addClass("lhp-upload-zone-hover");
      });
      $(document).off("dragleave","#" + uploadZoneId).on("dragleave","#" + uploadZoneId, function(){
        $(this).removeClass("lhp-upload-zone-hover");
      });
      $(document).off("drop","#" + uploadZoneId).on("drop","#" + uploadZoneId, function(e){
        e.preventDefault(); $(this).removeClass("lhp-upload-zone-hover");
        uploadFiles(Array.from(e.originalEvent.dataTransfer.files || []), secRidU, listId);
      });
      $(document).off("change","#" + inputId).on("change","#" + inputId, function(){
        var files = Array.from(this.files || []);
        $(this).val("");
        uploadFiles(files, secRidU, listId);
      });
    }

    function bindGroupUploads(listId) {
      var secRidU = parseInt($("#lhp-my-record-id").val()) || 0;
      var ns = ".lhpgrp" + listId.replace(/[^a-z]/gi, "");
      var sel = "#" + listId + " .lhp-docgrp-drop";
      $(document).off("click" + ns).on("click" + ns, sel, function (e) {
        if ($(e.target).is("input")) return;
        $(this).find("input[type=file]").trigger("click");
      });
      $(document).off("keydown" + ns).on("keydown" + ns, sel, function (e) {
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); $(this).find("input[type=file]").trigger("click"); }
      });
      $(document).off("dragover" + ns).on("dragover" + ns, sel, function (e) { e.preventDefault(); $(this).addClass("is-over"); });
      $(document).off("dragleave" + ns).on("dragleave" + ns, sel, function () { $(this).removeClass("is-over"); });
      $(document).off("drop" + ns).on("drop" + ns, sel, function (e) {
        e.preventDefault(); $(this).removeClass("is-over");
        uploadFiles(Array.from(e.originalEvent.dataTransfer.files || []), secRidU, listId, $(this).closest(".lhp-docgrp"));
      });
      $(document).off("change" + ns).on("change" + ns, "#" + listId + " .lhp-docgrp-input", function () {
        var files = Array.from(this.files || []);
        $(this).val("");
        uploadFiles(files, secRidU, listId, $(this).closest(".lhp-docgrp"));
      });
    }

    function uploadFiles(files, secRidU, listId, $grp) {
      var section = SEC_SECTION_MAP[listId] || "documents";
      var zoneId = SEC_ZONE_MAP[listId] || listId.replace("-list", "-upload-zone");
      var $zone = ($grp && $grp.length) ? $grp.find(".lhp-docgrp-drop") : $("#" + zoneId);
      var zoneOrigHtml = $zone.html();
      var pending = Array.from(files);
      var uploadedAny = false;
      // Files dropped into a row get that row's recipient and sender
      var assign = ($grp && $grp.length) ? {
        recipient: $grp.find(".lhp-docgrp-bar .lhp-recip-value").val() || "",
        owner: $grp.find(".doc-grp-owner").val() || "",
        row: $grp.attr("data-row") || ""
      } : null;

      function rerenderDocLists() {
        var merged = myData.docs || [];
        if ($("#sec-docs-list").length) {
          var docDocs = merged.filter(function(d){ return d._section !== 'letters' && d._section !== 'personal_items'; });
          $("#sec-docs-list").html(renderDocsEditable(docDocs, false, true));
        }
        if ($("#let-docs-list").length) {
          var letDocs = merged.filter(function(d){ return d._section === 'letters'; });
          $("#let-docs-list").html(renderDocsEditable(letDocs, true, true));
        }
        if ($("#pi-files-list").length) {
          var piDocs = merged.filter(function(d){ return d._section === 'personal_items'; });
          $("#pi-files-list").html(renderPiFiles(piDocs));
        }
        renderSectionCards(myData);
      }

      function showZoneProgress(fileName, pct) {
        if ($grp && $grp.length) {
          $zone.html('<i class="bi bi-arrow-repeat lhp-spin"></i><span class="lhp-docgrp-prog">' + esc(fileName.length > 18 ? fileName.slice(0, 16) + "..." : fileName) + " " + pct + "%</span>");
          return;
        }
        $zone.html(
          '<div class="lhp-upload-progress-wrap">' +
          '<i class="bi bi-cloud-arrow-up-fill"></i>' +
          '<div class="fw-semibold mb-2">' + esc(fileName) + '</div>' +
          '<div class="lhp-upload-progress-track"><div class="lhp-upload-progress-bar" style="width:' + pct + '%"></div></div>' +
          '<small class="text-muted mt-1 d-block">' + pct + '%</small>' +
          '</div>'
        );
      }

      function uploadNext() {
        if (!pending.length) { $zone.html(zoneOrigHtml); if (uploadedAny) rerenderDocLists(); return; }
        var file = pending.shift();
        if ($grp && $grp.length && $grp.find(".lhp-chip .lhp-tile-view").filter(function () { return $(this).attr("data-name") === file.name; }).length) {
          toast(file.name + " is already added in this row.", "info"); uploadNext(); return;
        }
        if (!SEC_TYPES.includes(file.type)) { toast(file.name + ": unsupported file type.", "error"); uploadNext(); return; }
        if (file.size > SEC_MAX) { toast(file.name + ": exceeds 10 MB limit.", "error"); uploadNext(); return; }
        showZoneProgress(file.name, 0);
        var fd = new FormData();
        fd.append("action","lhp_upload_file");
        fd.append("nonce",cfg.nonce);
        fd.append("record_id",secRidU);
        fd.append("section", section);
        fd.append("file",file);
        $.ajax({
          url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false,
          xhr: function() {
            var xhrObj = $.ajaxSettings.xhr();
            if (xhrObj.upload) {
              xhrObj.upload.addEventListener("progress", function(e) {
                if (e.lengthComputable) showZoneProgress(file.name, Math.round(e.loaded / e.total * 100));
              });
            }
            return xhrObj;
          }
        })
          .done(function(r){
            if (r.success) {
              lhpSyncDocGroups();
              var curRecip = {};
              var curOwner = {};
              $(".lhp-recip-value[data-doc-id]").each(function() {
                curRecip[$(this).data("doc-id")] = $(this).val();
              });
              $(".doc-owner-sel").each(function() {
                curOwner[$(this).data("doc-id")] = $(this).val();
              });
              var knownIds = (myData.docs || []).map(function(d){ return String(d.id); });
              var chipRows = lhpChipRows();
              var merged = (r.data.docs || []).map(function(d) {
                var patch = {};
                if (chipRows[String(d.id)]) patch.row = chipRows[String(d.id)];
                if (curRecip[d.id]) patch.recipient = curRecip[d.id];
                if (curOwner[d.id]) patch.owner = curOwner[d.id];
                if (assign && knownIds.indexOf(String(d.id)) < 0) {
                  if (assign.recipient) patch.recipient = assign.recipient;
                  if (assign.owner) patch.owner = assign.owner;
                  if (assign.row) patch.row = assign.row;
                }
                if (knownIds.indexOf(String(d.id)) < 0) itemUploadsUnsaved.push(String(d.id)); // removed again if the panel is closed without saving
                return Object.keys(patch).length ? Object.assign({}, d, patch) : d;
              });
              myData.docs = merged;
              uploadedAny = true;
              if (!pending.length) toast("All files uploaded.");
            } else {
              if (r.data === "Security check failed.") {
                refreshNonce(function() { toast("Session refreshed — please try uploading again.", "info"); });
              } else {
                toast(r.data, "error");
              }
            }
          })
          .fail(function() { toast(file.name + ': upload failed. Please try again.', 'error'); })
          .always(uploadNext);
      }
      uploadNext();
    }

    $(document).off("click",".rd-del-file").on("click",".rd-del-file", function(){
      var $delBtn = $(this);
      var fname = ($delBtn.closest(".lhp-file-item, .lhp-chip").find(".lhp-file-name, .lhp-chip-name").first().text() || "this file").trim();
      lhpDialog({
        id: "lhp-del-file-wrap", tone: "danger", icon: "bi-trash3-fill", title: "Delete this file?",
        message: '"' + fname + '" will be removed. This cannot be undone.',
        buttons: [
          { kind: "ghost", icon: "bi-arrow-left-circle", label: "No, keep it" },
          { kind: "danger", icon: "bi-trash3-fill", label: "Yes, delete it", onClick: function () { lhpDeleteDocFile($delBtn); } }
        ]
      });
    });
    function lhpDeleteDocFile($btn) {
      var delRid = parseInt($("#lhp-my-record-id").val()) || 0;
      ajax("lhp_delete_file", { record_id: delRid, attachment_id: $btn.data("att") }, function(docs){
        itemUploadsUnsaved = itemUploadsUnsaved.filter(function (x) { return (docs || []).some(function (d) { return String(d.id) === x; }); });
        lhpSyncDocGroups();
        var curRecip = {};
        var curOwner = {};
        $(".lhp-recip-value[data-doc-id]").each(function() {
          curRecip[$(this).data("doc-id")] = $(this).val();
        });
        $(".doc-owner-sel").each(function() {
          curOwner[$(this).data("doc-id")] = $(this).val();
        });
        var chipRows2 = lhpChipRows();
        var merged = (docs || []).map(function(d) {
          var patch = {};
          if (chipRows2[String(d.id)]) patch.row = chipRows2[String(d.id)];
          if (curRecip[d.id]) patch.recipient = curRecip[d.id];
          if (curOwner[d.id]) patch.owner = curOwner[d.id];
          return Object.keys(patch).length ? Object.assign({}, d, patch) : d;
        });
        myData.docs = merged;
        if ($("#sec-docs-list").length) {
          var docDocsDel = merged.filter(function(d){ return d._section !== 'letters' && d._section !== 'personal_items'; });
          $("#sec-docs-list").html(renderDocsEditable(docDocsDel, false, true));
        }
        if ($("#let-docs-list").length) {
          var letDocsDel = merged.filter(function(d){ return d._section === 'letters'; });
          $("#let-docs-list").html(renderDocsEditable(letDocsDel, true, true));
        }
        if ($("#pi-files-list").length) {
          var piDocsDel = merged.filter(function(d){ return d._section === 'personal_items'; });
          $("#pi-files-list").html(renderPiFiles(piDocsDel));
        }
        renderSectionCards(myData);
        toast("File removed.", "info");
      });
    }

    if (section === "documents") {
      $("#lhp-save-section").html('<i class="bi bi-check-circle me-2"></i>Save Changes');
      bindGroupUploads("sec-docs-list");
    } else if (section === "letters") {
      $("#lhp-save-section").html('<i class="bi bi-check-circle me-2"></i>Save Changes');
      bindGroupUploads("let-docs-list");
    } else if (section === "personal_items") {
      $("#lhp-save-section").html('<i class="bi bi-check-circle me-2"></i>Save Changes');
      // Personal Items: each item row has its own photo/file box (see itemFileCellHtml)
    } else {
      $("#lhp-save-section").html('<i class="bi bi-check-circle me-2"></i>Save Changes');
    }
    // "Add another ..." sits in the footer bar next to Cancel / Save so it is always in view
    $("#lhp-footer-add").remove();
    $("#lhp-section-modal .modal-footer .lhp-kh-remove").remove();
    var $khRm = $("#section-modal-body .lhp-kh-remove").first();
    if ($khRm.length) { $khRm.addClass("me-auto"); $("#lhp-save-section").closest(".modal-footer").prepend($khRm); }
    var $addBtn = $("#section-modal-body .lhp-add-row, #section-modal-body .lhp-docgrp-add").first();
    if ($addBtn.length) {
      $addBtn.removeClass("mt-2").addClass("me-auto").attr("id", "lhp-footer-add");
      $("#lhp-save-section").closest(".modal-footer").prepend($addBtn);
    }
    showModal("lhp-section-modal");
  }

  function buildSectionForm(section, data) {
    var fc = "form-control",
      fs = "form-select",
      s = data.subject || {},
      b = data.burial || {};
    function inp(id, type, val, ph) {
      return (
        '<input type="' +
        type +
        '" class="' +
        fc +
        '" id="' +
        id +
        '" value="' +
        esc(val) +
        '" placeholder="' +
        ph +
        '">'
      );
    }
    switch (section) {
      case "subject":
        return (
          '<div class="row g-3">' +
          '<div class="col-12"><label class="form-label fw-semibold">Relationship to You <span class="text-danger">*</span></label>' +
          '<select class="form-select" id="sec-relationship-to-owner">' +
          '<option value="">— Select Relationship —</option>' +
          ['self:Myself','parent:Parent / Guardian','spouse:Spouse / Partner','child:Adult Child',
           'sibling:Sibling','grandparent:Grandparent','in-law:In-Law','friend:Close Friend',
           'other:Other'].map(function(o){
             var parts = o.split(':'); var val = parts[0]; var lbl = parts[1];
             return '<option value="' + val + '"' + ((s.relationship_to_owner||'') === val ? ' selected' : '') + '>' + lbl + '</option>';
           }).join('') +
          '</select>' +
          '<div class="form-text text-muted"><i class="bi bi-info-circle me-1"></i>Who is this Family Lighthouse for?</div></div>' +
          '<div class="col-md-6"><label class="form-label fw-semibold">Full Legal Name *</label>' +
          inp("sec-full-name", "text", s.full_name || "", "Full Legal Name") +
          "</div>" +
          '<div class="col-md-6"><label class="form-label fw-semibold">Preferred Name</label>' +
          inp("sec-pref-name", "text", s.preferred_name || "", "Nickname") +
          "</div>" +
          '<div class="col-md-4"><label class="form-label fw-semibold">Date of Birth</label>' +
          inp("sec-dob", "date", s.dob || "", "") +
          "</div>" +
           '<div class="col-md-4"><label class="form-label fw-semibold">Phone</label>' +
           '<input type="tel" class="form-control lhp-phone-field" id="sec-phone" value="' + esc(s.phone||'') + '" placeholder="XXX XXX XXXX">' +
           '<label class="lhp-optout" for="oo-sec-phone"><input type="checkbox" class="lhp-optout-chk" data-optout="sec-phone" id="oo-sec-phone"><span>Prefer not to include</span></label>' +
           '<div class="invalid-feedback">Enter a valid phone number.</div></div>' +
           '<div class="col-md-4"><label class="form-label fw-semibold">Email</label>' +
           inp("sec-email", "email", s.email || "", "Optional") +
           '</div>' +
          '<div class="col-12"><label class="form-label fw-semibold">Primary Address</label>' +
          inp("sec-address", "text", s.address || "", "Street, City, State, ZIP") +
          "</div></div>"
        );
      case "burial": {
        var b1 = (b.owner1 || {});
        var b2 = (b.owner2 || {});
        var ol = getOwnerLabels();
        function burialPanel(prefix, ownerLabel, saved) {
          var ashesHidden = saved.preference !== 'cremation' ? ' style="display:none"' : '';
          return '<div class="lhp-card mb-3 p-3">' +
            '<h6 class="fw-bold mb-3"><i class="bi bi-person-fill me-1"></i>' + esc(ownerLabel) + '</h6>' +
            '<div class="lhp-choice-cards mb-3">' +
            '<label class="lhp-choice-card"><input type="radio" name="burial_pref_' + prefix + '" value="burial"' + (saved.preference === 'burial' ? ' checked' : '') + '><div class="lhp-choice-inner"><i class="bi bi-flower1"></i><span>Burial</span></div></label>' +
            '<label class="lhp-choice-card"><input type="radio" name="burial_pref_' + prefix + '" value="cremation"' + (saved.preference === 'cremation' ? ' checked' : '') + '><div class="lhp-choice-inner"><i class="bi bi-wind"></i><span>Cremation</span></div></label></div>' +
            '<div class="mb-2 burial-ashes" data-owner="' + prefix + '"' + ashesHidden + '><label class="form-label fw-semibold">Ashes Management</label><input type="text" class="form-control burial-ashes-input" data-owner="' + prefix + '" value="' + esc(saved.ashes || '') + '" placeholder="e.g. Scatter at sea, kept in urn, etc."></div>' +
            '<div class="mb-2"><label class="form-label fw-semibold">Specific Requests</label><textarea class="form-control burial-req" data-owner="' + prefix + '" rows="3" placeholder="e.g. Music, flowers, dress code, readings…">' + esc(saved.requests || '') + '</textarea></div>' +
            '<div class="mb-2"><label class="form-label fw-semibold">Preferred Funeral Home (if any)</label><input type="text" class="form-control burial-home" data-owner="' + prefix + '" value="' + esc(saved.funeral_home || '') + '" placeholder="e.g. Smith &amp; Sons Funeral Home"></div>' +
            '<div class="mb-2"><label class="form-label fw-semibold">Charitable Donations</label><input type="text" class="form-control burial-donation" data-owner="' + prefix + '" value="' + esc(saved.donation || '') + '" placeholder="e.g. Red Cross, local food bank"></div>' +
            '<div class="mb-2"><label class="form-label fw-semibold">Other Wishes</label><input type="text" class="form-control burial-other" data-owner="' + prefix + '" value="' + esc(saved.other || '') + '" placeholder="e.g. No black clothing, celebrate outdoors"></div>' +
            '</div>';
        }
        return '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>This is a place where you can pass along your wishes and preferences for how you would like to have your life celebrated. Adding details here can remove a great source of stress for your loved ones.</p>' +
          burialPanel('owner1', ol.o1, b1) + (_noOwner2 ? '' : burialPanel('owner2', ol.o2, b2));
      }
      case "children":
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>These are your loved ones and people you want to receive things or messages in the future.</p>' +
          repForm(
            "children",
            "children-body",
            data.children || [],
            ["full_name", "relationship", "email", "phone"],
            ['Full Name <span class="text-danger">*</span>', 'Relationship <span class="text-danger">*</span>', 'Email <span class="text-danger">*</span>', 'Phone <span class="text-danger">*</span>'],
          )
        );
      case "access": {
        var accRows = (data.access_people && data.access_people.length ? data.access_people : [{}]).map(function(d) {
          return buildRowHtml("access", d);
        }).join("");
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>Each of your <strong>BENEFICIARIES</strong> can be given access to enter the Family Lighthouse according to your wishes. Select the <strong>ACCESS PRIVILEGE</strong> you would like for each beneficiary.</p>' +
          '<div class="lhp-repeater"><table class="table lhp-repeater-table mb-0">' +
          '<thead><tr><th>Full Name <span class="text-danger">*</span></th><th>Access Privilege <span class="text-danger">*</span></th><th style="width:44px"></th></tr>' + exampleRowsHtml("access") + '</thead>' +
          '<tbody id="access-body">' + accRows + '</tbody>' +
          '</table>' +
          '<button class="btn btn-sm btn-outline-primary mt-2 lhp-add-row" data-table="access">' +
          '<i class="bi bi-plus-circle me-1"></i>Add another person</button></div>'
        );
      }
      case "unlock": {
        var up = (data.unlock_person && !Array.isArray(data.unlock_person)) ? data.unlock_person : {};
        var unlockType = up.type || 'beneficiary';
        var benefOpts = currentBeneficiaries.map(function(b) { return b.full_name || ''; }).filter(Boolean);
        var benefEmail = function (n) {
          var b = currentBeneficiaries.find(function (x) { return (x.full_name || '').trim() === n; });
          var e = b && b.email && b.email !== '__optout__' ? b.email : '';
          return e;
        };
        var khEmail = unlockType === 'beneficiary' ? (up.email || benefEmail(up.name || '')) : '';
        var kh = data.keyholder || {};
        var khStatus = '';
        if (kh.unlocked_at) {
          khStatus = '<div class="alert alert-success d-flex flex-wrap align-items-center gap-2 py-2 mb-3">' +
            '<div class="flex-grow-1"><i class="bi bi-unlock-fill me-1"></i><strong>Opened</strong> by ' + esc(kh.unlocked_by || 'the Keyholder') +
            ' on ' + esc(lhpNiceDate(kh.unlocked_at)) + '. Your beneficiaries can see your Family Lighthouse.</div>' +
            '<button type="button" class="btn btn-sm btn-outline-danger lhp-kh-relock" data-rid="' + esc(String(data.id || '')) + '"><i class="bi bi-lock-fill me-1"></i>Lock again</button></div>';
        } else if (kh.key_sent_to) {
          khStatus = '<div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2 mb-3">' +
            '<div class="flex-grow-1"><i class="bi bi-envelope-check-fill me-1"></i>The key was emailed to <strong>' + esc(kh.key_sent_to) + '</strong>' +
            (kh.key_sent_at ? ' on ' + esc(lhpNiceDate(kh.key_sent_at)) : '') + '.</div>' +
            '<button type="button" class="btn btn-sm btn-outline-primary lhp-kh-resend" data-rid="' + esc(String(data.id || '')) + '"><i class="bi bi-arrow-repeat me-1"></i>Send a new key</button></div>';
        }
        var benefSel = '<select class="form-select" id="unlock-beneficiary-name">' +
          '<option value="">— Select a beneficiary —</option>' +
          benefOpts.map(function(n) {
            return '<option value="' + esc(n) + '" data-email="' + esc(benefEmail(n)) + '"' + ((unlockType === 'beneficiary' && up.name === n) ? ' selected' : '') + '>' + esc(n) + '</option>';
          }).join('') +
          '</select>';
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>This is the <strong>KEYHOLDER</strong>: the person entrusted with the KEY to your Family Lighthouse.</p>' +
          khStatus + (function () {
            var noMail = currentBeneficiaries.filter(function (b) { return !b.email || b.email === '__optout__'; }).map(function (b) { return b.full_name; });
            return noMail.length ? '<div class="alert alert-warning py-2 mb-3 small"><i class="bi bi-envelope-exclamation me-1"></i>' +
              'No email address for: <strong>' + esc(noMail.join(', ')) + '</strong>. The invitation is sent by email, so add their email in Beneficiaries if they should be invited when the Keyholder opens your Family Lighthouse.</div>' : '';
          })() +
          '<div class="lhp-kh-example" aria-hidden="true"><i class="bi bi-lock-fill me-1"></i>Example, for reference only: John Smith &middot; Son &middot; john@example.com</div>' +
          '<div class="mb-3">' +
          '<div class="d-flex gap-3 mb-3">' +
          '<label class="d-flex align-items-center gap-2 cursor-pointer">' +
          '<input type="radio" name="unlock-type" value="beneficiary" id="unlock-type-benef"' + (unlockType !== 'custom' ? ' checked' : '') + '> Choose from my beneficiaries</label>' +
          '<label class="d-flex align-items-center gap-2 cursor-pointer">' +
          '<input type="radio" name="unlock-type" value="custom" id="unlock-type-custom"' + (unlockType === 'custom' ? ' checked' : '') + '> Enter a different person</label>' +
          '</div>' +
          '<div id="unlock-benef-panel"' + (unlockType === 'custom' ? ' style="display:none"' : '') + '>' +
          benefSel +
          '<label class="form-label lhp-kh-label mt-3"><i class="bi bi-envelope lhp-th-icon"></i>Email <span class="text-danger">*</span>' + khHelpMark('Email') + '</label>' +
          '<input type="email" class="form-control" id="unlock-benef-email" value="' + esc(khEmail) + '" placeholder="email@example.com">' +
          '<div class="form-text">The key is sent to this email.</div>' +
          '</div>' +
          '<div id="unlock-custom-panel"' + (unlockType !== 'custom' ? ' style="display:none"' : '') + '>' +
          '<div class="row g-3">' +
          '<div class="col-md-6"><label class="form-label lhp-kh-label"><i class="bi bi-person lhp-th-icon"></i>Full Name <span class="text-danger">*</span>' + khHelpMark('Full Name') + '</label>' +
          '<input type="text" class="form-control" id="unlock-custom-name" value="' + esc(up.name || '') + '" placeholder="Full name"></div>' +
          '<div class="col-md-6"><label class="form-label lhp-kh-label"><i class="bi bi-envelope lhp-th-icon"></i>Email <span class="text-danger">*</span>' + khHelpMark('Email') + '</label>' +
          '<input type="email" class="form-control" id="unlock-custom-email" value="' + esc(up.email || '') + '" placeholder="email@example.com"></div>' +
          '<div class="col-md-6"><label class="form-label lhp-kh-label"><i class="bi bi-people lhp-th-icon"></i>Role / Relationship' + khHelpMark('Role / Relationship') + '</label>' +
          '<input type="text" class="form-control" id="unlock-custom-role" value="' + esc(up.role || '') + '" placeholder="e.g. Estate Attorney, Sibling"></div>' +
          '<div class="col-md-6"><label class="form-label lhp-kh-label"><i class="bi bi-telephone lhp-th-icon"></i>Phone' + khHelpMark('Phone') + '</label>' +
          '<input type="tel" class="form-control lhp-phone-field" id="unlock-custom-phone" value="' + esc(up.phone || '') + '" placeholder="XXX XXX XXXX"></div>' +
          '</div></div></div>' +
          (up.name ? '<button type="button" class="btn btn-sm lhp-kh-remove" data-rid="' + esc(String(data.id || '')) + '"><i class="bi bi-person-x-fill me-1"></i>Remove Keyholder</button>' : '')
        );
      }
      case "personal_items": {
        var piLinked = {};
        (data.personal_items || []).forEach(function (it) { itemFilesOf(it).forEach(function (f) { piLinked[String(f.id)] = true; }); });
        var piExistingDocs = (data.docs || []).filter(function(d){ return d._section === 'personal_items' && !piLinked[String(d.id)]; });
        var piFilesHtml = piExistingDocs.length
          ? renderPiFiles(piExistingDocs)
          : '<p class="text-muted small text-center py-3">No files uploaded yet. Use the zone above to add files.</p>';
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>This is where you can specify items that you would like to pass along to your loved ones. You can add as many items as you would like.</p>' +
          repForm(
            "items",
            "items-body",
            data.personal_items || [],
            ["description", "recipient", "notes", "file"],
            ["Item Description <span class='text-danger'>*</span>", "Who Should Receive It <span class='text-danger'>*</span>", "Add any thoughts or wishes", "Photo or file"],
          )
        );
      }
      case "bank_accounts": {
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>Adding information about your bank accounts can make life easier for your beneficiaries. It is important, however, to note that you should <strong>NOT</strong> include full bank account numbers here. Only the last four digits are needed to direct your beneficiaries to work with the banks and ensure that none of your assets are lost.</p>' +
          repForm(
            "bank",
            "bank-body",
            data.bank_accounts || [],
            ["institution", "account_type", "last_four", "owner"],
            ["Institution <span class='text-danger'>*</span>", "Account Type <span class='text-danger'>*</span>", "Last 4 Digits", "Owner <span class='text-danger'>*</span>"],
          )
        );
      }
      case "life_insurance": {
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>This information ensures that your beneficiaries are aware of any life insurance policies you may own.</p>' +
          repForm(
            "insurance",
            "insurance-body",
            data.life_insurance || [],
            ["provider", "policy", "notes", "owner"],
            ["Provider <span class='text-danger'>*</span>", "Policy # <span class='text-danger'>*</span>", "Notes", "Owner <span class='text-danger'>*</span>"],
          )
        );
      }
      case "letters": {
        var letterDocs = (data.docs||[]).filter(function(d){ return d._section === 'letters'; });
        var letExistingDocs = renderDocsEditable(letterDocs, true, false, data.letters || []);
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>This is where you can store letters and messages to your loved ones.</p>' +
          '<p class="text-muted small mb-2">Pick who it is for, write your message, and add any files in the same row. You can add many files for one person.</p>' +
          '<div id="let-docs-list" class="mt-2">' + letExistingDocs + '</div>' +
          '<button type="button" class="btn btn-sm btn-outline-primary lhp-docgrp-add" data-list="let-docs-list"><i class="bi bi-plus-circle me-1"></i>Add another message</button>'
        );
      }
      case "documents": {
        var docDocs = (data.docs||[]).filter(function(d){ return d._section !== 'letters' && d._section !== 'personal_items'; });
        var existingDocsHtml = renderDocsEditable(docDocs);
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>Add any documents or photos that you would like to share.</p>' +
          '<p class="text-muted small mb-2">Pick who the files are for and who they are from, then add the files in the same row. You can add many files for one person. If you do not pick anyone, every beneficiary who can view your Family Lighthouse will see the file.</p>' +
          '<div id="sec-docs-list" class="mt-2">' + existingDocsHtml + '</div>' +
          '<button type="button" class="btn btn-sm btn-outline-primary lhp-docgrp-add" data-list="sec-docs-list"><i class="bi bi-plus-circle me-1"></i>Add files for another person</button>'
        );
      }
      case "social_media":
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>Provide instructions on how your social media accounts should be managed after you pass. For example: delete accounts, memorialize, or leave as-is.</p>' +
          '<div class="mb-3"><label class="form-label fw-semibold">Social Media Instructions</label>' +
          '<textarea class="form-control" id="sec-social-media" rows="6" placeholder="e.g. Delete all accounts. / Memorialize my Facebook profile. / Leave accounts as-is.">' +
          esc(data.social_media || "") + '</textarea></div>' +
          '<div class="mb-3"><label class="form-label fw-semibold" for="sec-social-passwords">Passwords <span class="text-muted fw-normal">(optional)</span></label>' +
          '<p class="text-muted small mb-2">Only if you want to. Add the login and password for any account your family may need. If you would rather not store passwords here, leave this blank.</p>' +
          '<textarea class="form-control lhp-pw-mask" id="sec-social-passwords" rows="5" autocomplete="off" spellcheck="false" data-rid="' + esc(String(data.id || "")) + '" data-saved="' + (data.social_media_passwords_set ? "1" : "0") + '" placeholder="' + (data.social_media_passwords_set ? "Saved and hidden. Press Show to see or change it." : "e.g. Facebook: mary@email.com / password") + '"></textarea>' +
          '<button type="button" class="btn btn-link btn-sm px-0 mt-1 lhp-pw-toggle" data-target="sec-social-passwords"><i class="bi bi-eye me-1"></i>Show</button>' +
          '<div class="form-text"><i class="bi bi-lock-fill me-1"></i>Stored encrypted and hidden by default.</div></div>'
        );
      case "additional_wishes":
        return (
          '<p class="text-muted mb-3 small"><i class="bi bi-info-circle me-1"></i>Use this space for any additional instructions, wishes, or information that does not fit in other sections.</p>' +
          '<div class="mb-3"><label class="form-label fw-semibold">Additional Instructions &amp; Wishes</label>' +
          '<textarea class="form-control" id="sec-additional-wishes" rows="8" placeholder="Enter any additional wishes, instructions, or information here…">' +
          esc(data.additional_wishes || "") + '</textarea></div>'
        );
    }
    return "";
  }

  var _ownerLabels = { o1: 'Owner 1', o2: 'Owner 2', both: 'Owner 1 & 2' };
  var _noOwner2 = true;

  function computeOwnerLabels(data) {
    if (!data) data = typeof myData !== 'undefined' ? myData : null;
    if (!data) { _ownerLabels = { o1: 'Owner 1', o2: 'Owner 2', both: 'Owner 1 & 2' }; _noOwner2 = true; return; }
    var o1 = data.owner_name || (data.subject && data.subject.full_name) || '';
    var o2 = data.owner2_name || (data.owner2 && data.owner2.full_name) || '';
    var f1 = o1.split(' ')[0] || 'Owner 1';
    var f2 = o2.split(' ')[0] || 'Owner 2';
    _ownerLabels = { o1: f1, o2: f2, both: f1 + ' & ' + f2 };
    _noOwner2 = !o2;
  }

  function getOwnerLabels() { return _ownerLabels; }

  /* ── Build a single repeater row as HTML string (no DOM needed) ── */
  function buildRowHtml(table, d) {
    d = d || {};
    var fc = "form-control form-control-sm",
      fs = "form-select form-select-sm";
    var rm =
      '<td><button type="button" class="lhp-remove-row" title="Remove"><i class="bi bi-trash3"></i></button></td>';
    function v(k) {
      var val = d[k];
      return esc(val === '__optout__' ? '' : (val || ''));
    }
    function inp(field, type, ph) {
      return (
        '<input type="' +
        type +
        '" class="' +
        fc +
        '" data-field="' +
        field +
        '" value="' +
        v(field) +
        '" placeholder="' +
        ph +
        '">'
      );
    }
    function optout(field, label) {
      var id = 'oo-' + field + '-' + Math.random().toString(36).slice(2, 8);
      var isOo = d[field] === '__optout__';
      return '<label class="lhp-optout' + (isOo ? ' is-checked' : '') + '" for="' + id + '"><input type="checkbox" class="lhp-oo lhp-optout-chk" data-optout="' + field + '" id="' + id + '"' + (isOo ? ' checked' : '') + '><span>' + (label || 'Prefer not to include') + '</span></label>';
    }
    // Beneficiary email: required, unless the owner says there is none or they don't know it
    function emailOptout() {
      var oo = d.email === '__optout__';
      return '<div><input type="email" class="' + fc + '" data-field="email" value="' + v('email') + '" placeholder="' +
        (oo ? 'No email. We will use the phone' : 'e.g. mary@email.com') + '"' + (oo ? ' disabled' : '') + '>' +
        optout('email', "This person has no email, or I don't know it") + '</div>';
    }
    function inpOptout(field, type, ph) {
      return '<div>' + inp(field, type, ph) + optout(field) + '</div>';
    }
    function ta(field, ph, rows) {
      rows = rows || 3;
      return (
        '<textarea class="' +
        fc +
        '" data-field="' +
        field +
        '" rows="' + rows + '" placeholder="' +
        ph +
        '">' +
        v(field) +
        "</textarea>"
      );
    }
    function sel(field, opts) {
      var os = opts
        .map(function (o) {
          return (
            '<option value="' +
            esc(o) +
            '"' +
            ((d[field] || "") === o ? " selected" : "") +
            ">" +
            (o || "Select Type") +
            "</option>"
          );
        })
        .join("");
      return (
        '<select class="' +
        fs +
        '" data-field="' +
        field +
        '">' +
        os +
        "</select>"
      );
    }
    function selPairs(field, pairs) {
      var os = pairs.map(function(p) {
        return '<option value="' + esc(p[0]) + '"' + ((d[field]||'') === p[0] ? ' selected' : '') + '>' + esc(p[1]) + '</option>';
      }).join('');
      return '<select class="' + fs + '" data-field="' + field + '">' + os + '</select>';
    }
    function selBeneficiary(field, extraOpts) {
      var seen = {};
      var bNames = currentBeneficiaries.map(function(b) { return b.full_name || ''; }).filter(function(n) {
        if (!n || seen[n.toLowerCase()]) return false;
        seen[n.toLowerCase()] = true; return true;
      });
      var opts = [['', 'Select']].concat(bNames.map(function(n) { return [n, n]; }));
      if (extraOpts) extraOpts.forEach(function(o) { opts.push(o); });
      opts.push(['Other', 'Other']);
      // If saved value doesn't match any option, add it as a custom entry
      var saved = d[field] || '';
      if (saved && saved !== 'Other' && !bNames.some(function(n) { return n === saved; })) {
        opts.push([saved, saved]);
      }
      return selPairs(field, opts);
    }
    function multiRecipientPicker(field) {
      var seen = {};
      var bNames = currentBeneficiaries.map(function(b) { return b.full_name || ''; }).filter(function(n) {
        if (!n || seen[n.toLowerCase()]) return false;
        seen[n.toLowerCase()] = true; return true;
      });
      var saved = (d[field] || '').split(',').map(function(s) { return s.trim(); }).filter(Boolean);
      saved.forEach(function(n) {
        if (n !== 'Other' && bNames.indexOf(n) === -1) bNames.push(n);
      });
      var names = ['Everyone'].concat(bNames).concat(['Other']);
      var uid = 'recip-' + Math.random().toString(36).slice(2, 8);
      var checks = buildRecipChecksHtml(names, saved);
      var label = esc(recipLabel(saved));
      return (
        '<div class="lhp-recip-picker" data-recip-id="' + uid + '" style="position:relative">' +
        '<button type="button" class="' + fs + ' text-start lhp-recip-btn" data-recip-id="' + uid + '" style="width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' +
        '<span class="lhp-recip-btn-label">' + label + '</span>' +
        '</button>' +
        '<div class="lhp-recip-panel" data-recip-id="' + uid + '" style="display:none;position:fixed;z-index:10050;background:#fff;border:1px solid var(--lhp-primary);border-top:none;border-radius:0 0 8px 8px;box-shadow:0 6px 16px rgba(0,0,0,.18);max-height:240px;overflow-y:auto;">' +
        checks +
        '</div>' +
        '<input type="hidden" class="lhp-recip-value" data-field="' + field + '" value="' + esc(saved.join(', ')) + '">' +
        '</div>'
      );
    }
    switch (table) {
      case "children":
        return (
          "<tr><td>" +
          inp("full_name", "text", "e.g. Mary Smith") +
          "</td><td>" +
          inp("relationship", "text", "e.g. Daughter") +
          "</td><td>" +
          emailOptout() +
          "</td><td>" +
          inpOptout("phone", "tel", "Phone") +
          "</td>" +
          rm +
          "</tr>"
        );
      case "access":
        return (
          "<tr>" +
          "<td>" + selBeneficiary("full_name") + "</td>" +
          "<td>" + selPairs("privilege", [
            ['', 'Select Access Privilege'],
            ['view_anytime', 'Can view the Family Lighthouse at any time'],
            ['view_after_death', 'Can view the Family Lighthouse after I (or we) have passed away'],
            ['no_access', 'Do Not Grant Access'],
          ]) + "</td>" +
          rm +
          "</tr>"
        );
      case "items":
        return (
          "<tr><td>" +
          inp("description", "text", "e.g. Grandma's gold ring") +
          "</td><td>" +
          multiRecipientPicker("recipient") +
          "</td><td>" +
          inp("notes", "text", "e.g. I want her to wear it at her wedding") +
          "</td><td>" +
          itemFileCellHtml(d) +
          "</td>" +
          rm +
          "</tr>"
        );
      case "bank":
      case "insurance": {
        var olBI = getOwnerLabels();
        // Normalize stored owner value (old = display name, new = o1/o2/both key)
        var storedOwner = (d.owner || '').trim();
        var ownerKey = storedOwner;
        if (storedOwner && storedOwner !== 'o1' && storedOwner !== 'o2' && storedOwner !== 'both') {
          if (storedOwner === olBI.o1 || /^owner\s*1$/i.test(storedOwner)) ownerKey = 'o1';
          else if (storedOwner === olBI.o2 || /^owner\s*2$/i.test(storedOwner)) ownerKey = 'o2';
          else if (storedOwner === olBI.both || storedOwner.indexOf(' & ') > -1) ownerKey = 'both';
          else ownerKey = 'o1'; // stale display name (owner was renamed) — default to owner 1
        }
        var ownerPairsBI = [['', 'Select Owner'], ['o1', olBI.o1]];
        if (!_noOwner2) ownerPairsBI.push(['o2', olBI.o2], ['both', olBI.both]);
        var ownerSelBI = '<select class="' + fs + '" data-field="owner">' +
          ownerPairsBI.map(function (p) {
            return '<option value="' + esc(p[0]) + '"' + (ownerKey === p[0] ? ' selected' : '') + '>' + esc(p[1]) + '</option>';
          }).join('') + '</select>';
        if (table === "bank") {
          var stdTypes = ["", "Checking", "Savings", "Investment", "Retirement", "Other"];
          var rawType = (d.account_type || "").trim();
          var isCustom = rawType !== "" && stdTypes.indexOf(rawType) === -1;
          var selType = isCustom ? "Other" : rawType;
          return (
            "<tr><td>" +
            inp("institution", "text", "e.g. Chase Bank") +
            "</td><td>" +
            '<div class="lhp-acct-type-wrap">' +
            '<select class="' + fs + ' lhp-acct-type-sel" data-field="account_type">' +
            stdTypes.map(function (o) {
              return '<option value="' + esc(o) + '"' + (selType === o ? " selected" : "") + ">" + (o || "Select Type") + "</option>";
            }).join("") +
            '</select>' +
            '<input type="text" class="' + fc + ' lhp-acct-type-other mt-1" data-field="account_type_other" value="' +
            esc(isCustom ? rawType : "") +
            '" placeholder="Specify account type" style="display:' + (isCustom ? "block" : "none") + '">' +
            "</div>" +
            "</td><td>" +
            '<input type="text" class="' + fc + ' lhp-last-four" data-field="last_four" value="' +
            v("last_four") + '" placeholder="e.g. 5678" maxlength="4" pattern="\\d{4}" ' +
            'inputmode="numeric" title="Enter exactly 4 digits" style="max-width:90px">' +
            "</td><td>" + ownerSelBI + "</td>" + rm + "</tr>"
          );
        }
        return (
          "<tr><td>" +
          inp("provider", "text", "e.g. MetLife") +
          "</td><td>" +
          inp("policy", "text", "Policy number, or where to find it") +
          "</td><td>" +
          inp("notes", "text", "e.g. Papers are in the blue folder") +
          "</td><td>" + ownerSelBI + "</td>" + rm + "</tr>"
        );
      }
      case "letters":
        return (
          '<tr>' +
          '<td style="vertical-align:top">' + multiRecipientPicker("recipient") + '</td>' +
          '<td style="vertical-align:top">' + ta("content", "e.g. Dear Sam, I want you to know how proud I am of you…", 3) + '</td>' +
          rm +
          '</tr>'
        );
    }
    return "";
  }

  function rebuildBeneficiarySelects() {
    var fs = "form-select form-select-sm";
    function makeSel(field, currentVal) {
      var seen = {};
      var bNames = currentBeneficiaries.map(function(b) { return b.full_name || ''; }).filter(function(n) {
        if (!n || seen[n.toLowerCase()]) return false;
        seen[n.toLowerCase()] = true; return true;
      });
      var opts = [['', 'Select']].concat(bNames.map(function(n) { return [n, n]; }));
      opts.push(['Other', 'Other']);
      var os = opts.map(function(p) {
        return '<option value="' + esc(p[0]) + '"' + (currentVal === p[0] ? ' selected' : '') + '>' + esc(p[1]) + '</option>';
      }).join('');
      return '<select class="' + fs + '" data-field="' + field + '">' + os + '</select>';
    }
    [['access-body','full_name'],['letters-body','recipient']].forEach(function(pair) {
      $('#' + pair[0] + ' tr').each(function() {
        var $sel = $(this).find('select[data-field="' + pair[1] + '"]');
        if ($sel.length) $sel.replaceWith(makeSel(pair[1], $sel.val() || ''));
      });
    });
    // Documents & Photos, Personal Items, and Written Messages use multi-select pickers —
    // rebuild checkboxes when beneficiaries change so newly-added names appear immediately.
    var seenDoc = {};
    var docBenefNames = currentBeneficiaries.map(function(b){ return b.full_name||''; }).filter(function(n){
      if (!n || seenDoc[n.toLowerCase()]) return false; seenDoc[n.toLowerCase()] = true; return true;
    });
    $('.doc-recip-picker, #items-body .lhp-recip-picker, #letters-body .lhp-recip-picker').each(function() {
      var uid = $(this).data('recip-id');
      var $panel = $('.lhp-recip-panel[data-recip-id="' + uid + '"]');
      var $valInp = $(this).find('.lhp-recip-value');
      var saved = ($valInp.val() || '').split(',').map(function(s){ return s.trim(); }).filter(Boolean);
      var names = ['Everyone'].concat(docBenefNames).concat(['Other']);
      saved.forEach(function(n){ if (n !== 'Other' && n !== 'Everyone' && names.indexOf(n) === -1) names.push(n); });
      $panel.html(buildRecipChecksHtml(names, saved));
    });
  }

  // A greyed, non-editable sample row shown under the column headings (never saved, never typed into)
  var exampleRowData = {
    children: ["Mary Smith", "Daughter", "mary@email.com", "555 123 4567"],
    access: ["Mary Smith", "Can view the Family Lighthouse at any time"],
    items: ["Grandma's gold ring", "Mary Smith", "I want her to wear it at her wedding"],
    bank: ["Chase Bank", "Savings", "5678", "Mary"],
    insurance: ["MetLife", "123456", "Policy papers are in the desk", "Mary"]
  };
  function exampleRowsHtml(table) {
    var cells = exampleRowData[table];
    if (!cells) return "";
    var colCount = { children: 5, access: 3, items: 4, bank: 5, insurance: 5 }[table] || (cells.length + 1);
    var span = colCount;
    // Same boxes as the row below, but greyed out and disabled: nothing here can be clicked or typed in
    return '<tr class="lhp-example-banner" aria-hidden="true"><td colspan="' + span + '"><i class="bi bi-lock-fill me-1"></i>Example, for reference only. Fill in the white boxes below.</td></tr>' +
      '<tr class="lhp-example-row" aria-hidden="true">' +
      cells.map(function (c, i) { return '<td><input type="text" class="form-control form-control-sm lhp-ex-input' + (table === "bank" && i === 2 ? " lhp-last-four" : "") + '" value="' + esc(c) + '" disabled readonly tabindex="-1"></td>'; }).join("") +
      new Array(colCount - cells.length + 1).join('<td class="lhp-ex-empty"></td>') + '</tr>';
  }

  var thIcons = [
    [/full name/, "bi-person"], [/relationship/, "bi-people"], [/e-?mail/, "bi-envelope"], [/phone/, "bi-telephone"],
    [/access privilege/, "bi-shield-check"], [/item description/, "bi-gift"], [/who should receive/, "bi-person-check"],
    [/thoughts|wishes/, "bi-chat-heart"], [/institution/, "bi-bank"], [/account type/, "bi-credit-card-2-front"],
    [/last 4|last four/, "bi-hash"], [/owner/, "bi-person-badge"], [/provider|company/, "bi-building"],
    [/policy/, "bi-file-earmark-text"], [/notes/, "bi-pencil"], [/recipient|who is it for|message for/, "bi-person-check"]
  ];
  function thIcon(label) {
    var t = String(label).replace(/<[^>]*>/g, "").toLowerCase();
    for (var i = 0; i < thIcons.length; i++) if (thIcons[i][0].test(t)) return '<i class="bi ' + thIcons[i][1] + ' lhp-th-icon"></i>';
    return "";
  }

  function repForm(table, bodyId, arr, fields, labels) {
    var addLabels = { children: "Add another beneficiary", items: "Add another item", bank: "Add another account", insurance: "Add another policy" };
    var addLabel = addLabels[table] || "Add another row";
    var ths =
      fields
        .map(function (f, i) {
          return "<th>" + thIcon(labels[i]) + labels[i] + "</th>";
        })
        .join("") + '<th style="width:44px"></th>';
    // Build row HTML directly as strings — DOM doesn't exist yet
    var rows = (arr && arr.length ? arr : [{}])
      .map(function (d) {
        return buildRowHtml(table, d);
      })
      .join("");
    return (
      '<div class="lhp-repeater"><table class="table lhp-repeater-table mb-0">' +
      "<thead><tr>" +
      ths +
      "</tr>" + exampleRowsHtml(table) + "</thead>" +
      '<tbody id="' +
      bodyId +
      '">' +
      rows +
      "</tbody>" +
      "</table>" +
      '<button class="btn btn-sm btn-outline-primary mt-2 lhp-add-row" data-table="' +
      table +
      '">' +
      '<i class="bi bi-plus-circle me-1"></i>' + addLabel + '</button></div>'
    );
  }

  function saveSection() {
    var recordId = parseInt($("#lhp-my-record-id").val()) || 0;
    if (!recordId) {
      toast("No record found.", "error");
      return;
    }
    var $btn = $("#lhp-save-section"); // ← moved before switch
    var p = { record_id: recordId };
    if (myData && myData._updated_at) p.client_updated_at = myData._updated_at;
    if (lhpSpaceOnlyBlock()) return;
    switch (currentSection) {
      case "subject":
        // Relationship required
        if (!$("#sec-relationship-to-owner").val()) {
          $("#sec-relationship-to-owner").addClass("is-invalid");
          toast("Please select your relationship.", "error");
          return;
        }
        // Full name required
        if (!$("#sec-full-name").val().trim()) {
          $("#sec-full-name").addClass("is-invalid");
          toast("Full legal name is required.", "error");
          return;
        }
        // Email validation
        var secEmail = $("#sec-email").val().trim();
        if (secEmail && !isEmail(secEmail)) {
          $("#sec-email").addClass("is-invalid");
          toast("Please enter a valid email address.", "error");
          return;
        }
        // Phone validation
        var secPhone = $("#sec-phone").val().trim();
        var secPhoneOo = $("#oo-sec-phone").is(":checked");
        if (secPhone && !secPhoneOo && !isPhone(secPhone)) {
          $("#sec-phone").addClass("is-invalid");
          toast("Please enter a valid phone number (10+ digits).", "error");
          return;
        }
        $("#sec-relationship-to-owner,#sec-full-name,#sec-email,#sec-phone").removeClass("is-invalid");
        p.subject = JSON.stringify({
          full_name: $("#sec-full-name").val(),
          preferred_name: $("#sec-pref-name").val(),
          dob: $("#sec-dob").val(),
          address: $("#sec-address").val(),
          email: secEmail,
          phone: secPhoneOo ? "" : secPhone,
          relationship_to_owner: $("#sec-relationship-to-owner").val(),
        });
        break;
      case "children":
        if (lhpEmptyRowBlock("children-body")) return;
        var anyRowFilled = false;
        $("#children-body tr").each(function () {
          if ($(this).find("[data-field]").filter(function () { return $(this).val().trim() !== ""; }).length > 0 ||
              $(this).find('[data-optout]').is(":checked")) {
            anyRowFilled = true;
          }
        });
        if (!anyRowFilled) {
          toast("Please add at least one beneficiary before saving.", "error");
          return;
        }
        var hasEmptyRows = false;
        $("#children-body tr").each(function () {
          var hasInput = $(this).find("[data-field]").filter(function () { return $(this).val().trim() !== ""; }).length > 0
                      || $(this).find('[data-optout]').is(":checked");
          if (!hasInput) hasEmptyRows = true;
        });
        if (hasEmptyRows) {
          toast("Please fill in or remove the empty beneficiary row before saving.", "error");
          return;
        }
        var childValid = true;
        var childErrMsgs = [];
        $("#children-body tr").each(function () {
          var $fn = $(this).find('[data-field="full_name"]');
          var $rel = $(this).find('[data-field="relationship"]');
          var $email = $(this).find('[data-field="email"]');
          var $phone = $(this).find('[data-field="phone"]');
          var phoneOo = $(this).find('[data-optout="phone"]');
          var rowHasData = $(this).find("[data-field]").filter(function () {
            return $(this).val().trim() !== "";
          }).length > 0 || phoneOo.is(":checked");
          if (rowHasData) {
            if (!$fn.val().trim()) {
              $fn.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("Full Name is required for each beneficiary.");
            } else { $fn.removeClass("is-invalid"); }
            if (!$rel.val().trim()) {
              $rel.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("Relationship is required for each beneficiary.");
            } else { $rel.removeClass("is-invalid"); }
            // Email is required, unless "This person has no email, or I don't know it" is ticked
            var emailOo = $(this).find('[data-optout="email"]').is(":checked");
            if (emailOo) {
              $email.removeClass("is-invalid");
            } else if (!$email.val().trim()) {
              $email.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("Please add an email for each beneficiary, or tick \"This person has no email, or I don't know it\".");
            } else if (!isEmail($email.val().trim())) {
              $email.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("Invalid email address in Beneficiaries. Please enter a valid email.");
            } else { $email.removeClass("is-invalid"); }
            // Phone is required unless "Prefer not to include" is switched on
            if (!phoneOo.is(":checked") && !$phone.val().trim()) {
              $phone.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("Please add a phone number for each beneficiary, or switch on \"Prefer not to include\".");
            } else if ($phone.val().trim() && !phoneOo.is(":checked") && !isPhone($phone.val().trim())) {
              $phone.addClass("is-invalid"); childValid = false;
              childErrMsgs.push("That phone number does not look right. Please type at least 10 digits, for example 555 123 4567.");
            } else { $phone.removeClass("is-invalid"); }
          }
        });
        if (!childValid) {
          var uniqueChildErrs = childErrMsgs.filter(function(v, i, a) { return a.indexOf(v) === i; });
          toast(uniqueChildErrs.length === 1 ? uniqueChildErrs[0] : "Some beneficiaries have missing or invalid fields. Please review the highlighted fields.", "error");
          return;
        }
        var savedChildren = getTableData("children-body").filter(function(r) { return r.full_name; });
        // Check for duplicate email or phone (#17)
        var seenEmails = {}, seenPhones = {};
        var dupMsg = null;
        savedChildren.forEach(function(c) {
          var em = (c.email || '').trim().toLowerCase();
          var ph = (c.phone || '').trim();
          if (em && em !== '__optout__') {
            if (seenEmails[em]) { dupMsg = 'Two or more beneficiaries share the same email address.'; }
            seenEmails[em] = true;
          }
          if (ph && ph !== '__optout__') {
            if (seenPhones[ph]) { dupMsg = dupMsg || 'Two or more beneficiaries share the same phone number.'; }
            seenPhones[ph] = true;
          }
        });
        // Gifts, messages and access are matched by name, so two people can't share exactly the same name
        var seenNames = {}, dupName = null;
        savedChildren.forEach(function(c) {
          var nm = (c.full_name || '').trim().toLowerCase();
          if (nm && seenNames[nm]) dupName = dupName || (c.full_name || '').trim();
          seenNames[nm] = true;
        });
        if (dupName) {
          $("#children-body [data-field='full_name']").filter(function () { return $(this).val().trim().toLowerCase() === dupName.toLowerCase(); }).addClass("is-invalid");
          dupMsg = 'Two beneficiaries are both called "' + dupName + '". Please add something to tell them apart, for example "' + dupName + ' (Jr)".';
        }
        if (dupMsg) { toast(dupMsg, "error"); return; }
        p.children = JSON.stringify(savedChildren);
        // Sync Access & Unlock: remove entries for deleted beneficiaries, update email/phone for kept ones
        if (myData.access_people && myData.access_people.length) {
          var savedNames = savedChildren.map(function(c) { return c.full_name; });
          var syncedAccess = myData.access_people
            .filter(function(ap) { return savedNames.indexOf(ap.full_name) !== -1; })
            .map(function(ap) {
              var match = savedChildren.filter(function(c) { return c.full_name === ap.full_name; })[0];
              return match ? Object.assign({}, ap, { email: match.email || ap.email, phone: match.phone || ap.phone }) : ap;
            });
          p.access_people = JSON.stringify(syncedAccess);
        }
        // Sync Personal Items: clear recipient when their beneficiary is removed (#19)
        if (myData.personal_items && myData.personal_items.length) {
          var keptNames = savedChildren.map(function(c) { return c.full_name; });
          var syncedItems = myData.personal_items.map(function(item) {
            if (item.recipient && keptNames.indexOf(item.recipient) === -1) {
              return Object.assign({}, item, { recipient: '' });
            }
            return item;
          });
          var itemsChanged = syncedItems.some(function(it, i) { return it.recipient !== myData.personal_items[i].recipient; });
          if (itemsChanged) {
            p.personal_items = JSON.stringify(syncedItems);
            p.lhp_recipients_cleared = 1;
            toast("Some personal item recipients were cleared because a beneficiary was removed.", "warning");
          }
        }
        // Same for Letters & Messages: a removed person must not stay as a recipient
        var keptAll = savedChildren.map(function(c) { return (c.full_name || '').trim(); });
        var dropGone = function (list) {
          var changed = false;
          var out = (list || []).map(function (row) {
            var parts = String(row.recipient || "").split(",").map(function (x) { return x.trim(); }).filter(Boolean);
            var kept = parts.filter(function (n) { return n === "Everyone" || n === "Other" || keptAll.indexOf(n) !== -1; });
            if (kept.length === parts.length) return row;
            changed = true;
            return Object.assign({}, row, { recipient: kept.join(", ") });
          });
          return changed ? out : null;
        };
        var syncedLetters = dropGone(myData.letters);
        if (syncedLetters) {
          p.letters = JSON.stringify(syncedLetters);
          p.lhp_recipients_cleared = 1;
          toast("Some letter recipients were cleared because a beneficiary was removed.", "warning");
        }
        break;
      case "access":
        if (lhpEmptyRowBlock("access-body")) return;
        var accessCheck = validateAccessRows("access-body");
        if (!accessCheck.valid) {
          toast(accessCheck.messages[0] || "Please complete all required Access fields.", "error");
          return;
        }
        var savedAccess = getTableData("access-body").filter(function(r) { return r.full_name && r.full_name.trim(); });
        // One row per person: the same person twice (even with different access) is contradictory
        var seenAccess = {};
        var dupAccessName = "";
        savedAccess.forEach(function(row) {
          var key = (row.full_name || '').trim().toLowerCase();
          if (seenAccess[key] && !dupAccessName) { dupAccessName = row.full_name.trim(); }
          seenAccess[key] = true;
        });
        if (dupAccessName) {
          toast('"' + dupAccessName + '" is already in the list. Each person can have only one access privilege.', "error");
          return;
        }
        if (!savedAccess.length) {
          if (myData.access_people && myData.access_people.length) {
            if (!window.lhpAccessClearOk) {
              lhpConfirm({ id: "lhp-access-clear-wrap", icon: "bi-person-x-fill", title: "Remove everyone's access?",
                message: "This will remove access for everyone currently listed. The sections below Step 3 (Personal Items, End of Life Preferences, Bank Accounts and the rest) will lock again until Step 2 has at least one person. What you already entered is kept. Do you want to continue?",
                noLabel: "No, keep them", yesLabel: "Yes, remove all", yesIcon: "bi-person-x-fill" }, function () {
                window.lhpAccessClearOk = true;
                $("#lhp-save-section").trigger("click");
              });
              return;
            }
            window.lhpAccessClearOk = false;
          } else {
            toast("Please select a person and an access privilege.", "error");
            return;
          }
        }
        p.access_people = JSON.stringify(savedAccess);
        // A person with no email cannot be invited, so tell the owner (the save still goes ahead)
        var noMailAccess = savedAccess.filter(function (ap) {
          var kid = (myData.children || []).filter(function (c) { return c.full_name === ap.full_name; })[0] || {};
          var em = (ap.email && ap.email !== '__optout__') ? ap.email : (kid.email && kid.email !== '__optout__' ? kid.email : '');
          return !em;
        }).map(function (ap) { return ap.full_name; });
        if (noMailAccess.length) {
          toast(noMailAccess.join(", ") + (noMailAccess.length === 1 ? " has" : " have") + " no email address, so we cannot invite " + (noMailAccess.length === 1 ? "them" : "them") + " yet. Please add an email in Beneficiaries.", "warning");
        }
        // Sync matching names in Beneficiaries (email + phone only)
        if (myData.children && myData.children.length) {
          var syncedChildren = myData.children.map(function(c) {
            var match = savedAccess.filter(function(ap) { return ap.full_name && ap.full_name === c.full_name; })[0];
            return match ? Object.assign({}, c, { email: match.email || c.email, phone: match.phone || c.phone }) : c;
          });
          p.children = JSON.stringify(syncedChildren);
        }
        break;
      case "unlock": {
        var unlockType = $('input[name="unlock-type"]:checked').val() || 'beneficiary';
        var unlockPerson = { type: unlockType };
        if (unlockType === 'beneficiary') {
          unlockPerson.name = $('#unlock-beneficiary-name').val() || '';
          unlockPerson.email = ($('#unlock-benef-email').val() || '').trim();
        } else {
          unlockPerson.name  = $('#unlock-custom-name').val().trim();
          unlockPerson.role  = $('#unlock-custom-role').val().trim();
          unlockPerson.phone = $('#unlock-custom-phone').val().trim();
          unlockPerson.email = $('#unlock-custom-email').val().trim();
        }
        if (!unlockPerson.name) {
          if (unlockType === 'beneficiary') {
            toast("Please choose the Keyholder from your beneficiaries.", "error");
            $('#unlock-beneficiary-name').addClass('is-invalid').focus();
          } else {
            toast("Please enter the Keyholder's full name.", "error");
            $('#unlock-custom-name').addClass('is-invalid').focus();
          }
          return;
        }
        var $khEmail = unlockType === 'custom' ? $('#unlock-custom-email') : $('#unlock-benef-email');
        if (!unlockPerson.email) {
          toast("Please enter the Keyholder's email address. We send the key there.", "error");
          $khEmail.addClass('is-invalid').focus();
          return;
        }
        if (!isEmail(unlockPerson.email)) {
          toast("Please enter a valid email address for the Keyholder.", "error");
          $khEmail.addClass('is-invalid').focus();
          return;
        }
        if (unlockPerson.phone && (!/^[0-9+().\s-]{7,20}$/.test(unlockPerson.phone) || unlockPerson.phone.replace(/\D/g, '').length < 7)) {
          toast("Please enter a valid phone number for the Keyholder (digits, spaces, + ( ) - only).", "error");
          $('#unlock-custom-phone').addClass('is-invalid').focus();
          return;
        }
        $('#unlock-beneficiary-name, #unlock-custom-name, #unlock-custom-email, #unlock-benef-email, #unlock-custom-phone').removeClass('is-invalid');
        p.unlock_person = JSON.stringify(unlockPerson);
        break;
      }
      case "personal_items": {
        if (lhpEmptyRowBlock("items-body")) return;
        var itemsValid = true; var itemMsgs = [];
        $("#items-body tr").each(function () {
          var $desc = $(this).find('[data-field="description"]');
          var $recip = $(this).find('[data-field="recipient"]');
          var descVal = $desc.val ? $desc.val().trim() : '';
          var recipVal = $recip.val ? $recip.val().trim() : '';
          var notesVal = ($(this).find('[data-field="notes"]').val() || '').trim();
          var filesVal = ($(this).find('[data-field="files"]').val() || '').trim();
          // An item with notes or photos still needs a description and a recipient
          var rowHasAnyData = descVal || recipVal || notesVal || filesVal;
          if (rowHasAnyData) {
            if (!descVal) { $desc.addClass("is-invalid"); itemsValid = false; if (itemMsgs.indexOf("Item Description is required.") < 0) itemMsgs.push("Item Description is required."); }
            else { $desc.removeClass("is-invalid"); }
            if (!recipVal || recipVal === 'Select') { $recip.addClass("is-invalid"); itemsValid = false; if (itemMsgs.indexOf("Who Should Receive It is required.") < 0) itemMsgs.push("Who Should Receive It is required."); }
            else { $recip.removeClass("is-invalid"); }
          }
        });
        if (!itemsValid) {
          toast(itemMsgs.join(" ") + " This also applies to items where you only added photos or notes.", "error");
          return;
        }
        p.personal_items = JSON.stringify(getTableData("items-body"));
        break;
      }
      case "burial": {
        function getOwnerBurial(prefix) {
          return {
            preference: $('input[name="burial_pref_' + prefix + '"]:checked').val() || '',
            requests: $('.burial-req[data-owner="' + prefix + '"]').val() || '',
            funeral_home: $('.burial-home[data-owner="' + prefix + '"]').val() || '',
            ashes: $('.burial-ashes-input[data-owner="' + prefix + '"]').val() || '',
            donation: $('.burial-donation[data-owner="' + prefix + '"]').val() || '',
            other: $('.burial-other[data-owner="' + prefix + '"]').val() || '',
          };
        }
        var burialData = { owner1: getOwnerBurial('owner1') };
        if (!_noOwner2) burialData.owner2 = getOwnerBurial('owner2');
        p.burial = JSON.stringify(burialData);
        break;
      }
      case "bank_accounts":
        if (lhpEmptyRowBlock("bank-body")) return;
        var bankValid = true;
        var firstErrorMsg = ""; var _bankMsgs2 = [];
        $("#bank-body tr").each(function () {
          var $inst = $(this).find('[data-field="institution"]');
          var $type = $(this).find('[data-field="account_type"]');
          var $otherType = $(this).find('[data-field="account_type_other"]');
          var $lf = $(this).find('[data-field="last_four"]');
          var $owner = $(this).find('[data-field="owner"]');
          var instVal = $inst.val().trim();
          var typeVal = $type.val();
          var otherVal = $otherType.val().trim();
          var lv = $lf.val().replace(/\D/g, "");
          $lf.val(lv);
          var ownerVal = $owner.val();
          var rowHasAny = instVal !== "" || typeVal !== "" || lv !== "" || (ownerVal !== "" && ownerVal !== null);
          if (!rowHasAny) { $inst.removeClass("is-invalid"); $type.removeClass("is-invalid"); $otherType.removeClass("is-invalid"); $lf.removeClass("is-invalid"); $owner.removeClass("is-invalid"); return; }
          if (!instVal || !/^(?=.*[A-Za-z])[A-Za-z0-9 .,&'\-]{1,60}$/.test(instVal)) {
            $inst.addClass("is-invalid"); bankValid = false;
            _bankMsgs2.indexOf("Bank Name must be 1 to 60 characters and include a letter (numbers, spaces and . , & ' - are fine).") < 0 && _bankMsgs2.push("Bank Name must be 1 to 60 characters and include a letter (numbers, spaces and . , & ' - are fine).");
          } else {
            $inst.removeClass("is-invalid");
          }
          if (typeVal === "") {
            $type.addClass("is-invalid"); bankValid = false;
            _bankMsgs2.indexOf("Account Type is required.") < 0 && _bankMsgs2.push("Account Type is required.");
          } else {
            $type.removeClass("is-invalid");
          }
          if (typeVal === "Other" && otherVal === "") {
            $otherType.addClass("is-invalid"); bankValid = false;
            _bankMsgs2.indexOf("Please specify the account type.") < 0 && _bankMsgs2.push("Please specify the account type.");
          } else {
            $otherType.removeClass("is-invalid");
          }
          if (lv !== "" && !/^\d{4}$/.test(lv)) {
            $lf.addClass("is-invalid"); bankValid = false;
            _bankMsgs2.indexOf("Last 4 Digits must be exactly 4 numbers, or leave it empty.") < 0 && _bankMsgs2.push("Last 4 Digits must be exactly 4 numbers, or leave it empty.");
          } else {
            $lf.removeClass("is-invalid");
          }
          if (ownerVal === "" || ownerVal === null) {
            $owner.addClass("is-invalid"); bankValid = false;
            _bankMsgs2.indexOf("Owner is required.") < 0 && _bankMsgs2.push("Owner is required.");
          } else {
            $owner.removeClass("is-invalid");
          }
        });
        if (!bankValid) {
          toast(_bankMsgs2.join(" ") || "Please fix the highlighted bank account fields.", "error");
          return;
        }
        p.bank_accounts = JSON.stringify(getTableData("bank-body").filter(function (r) {
          if (r.account_type === "Other" && r.account_type_other) r.account_type = r.account_type_other;
          delete r.account_type_other;
          return r.institution && r.institution.trim();
        }));
        break;
      case "life_insurance":
        if (lhpEmptyRowBlock("insurance-body")) return;
        var insValid = true;
        var insErr = ""; var _insMsgs = [];
        $("#insurance-body tr").each(function () {
          var $prov = $(this).find('[data-field="provider"]');
          var $pol = $(this).find('[data-field="policy"]');
          var $owner = $(this).find('[data-field="owner"]');
          var provVal = $prov.val().trim();
          var polVal = $pol.val().trim();
          var ownerVal = $owner.val();
          var rowHasAny = provVal !== "" || polVal !== "" || (ownerVal !== "" && ownerVal !== null);
          if (!rowHasAny) { $prov.removeClass("is-invalid"); $pol.removeClass("is-invalid"); $owner.removeClass("is-invalid"); return; }
          if (!provVal || provVal.length < 2 || !/[A-Za-z]/.test(provVal)) {
            $prov.addClass("is-invalid"); insValid = false;
            _insMsgs.indexOf("Provider must include at least 2 characters with at least one letter.") < 0 && _insMsgs.push("Provider must include at least 2 characters with at least one letter.");
          } else {
            $prov.removeClass("is-invalid");
          }
          if (!polVal || !/[A-Za-z0-9]/.test(polVal)) {
            $pol.addClass("is-invalid"); insValid = false;
            _insMsgs.indexOf("Policy # is required and must contain letters or numbers.") < 0 && _insMsgs.push("Policy # is required and must contain letters or numbers.");
          } else {
            $pol.removeClass("is-invalid");
          }
          if (ownerVal === "" || ownerVal === null) {
            $owner.addClass("is-invalid"); insValid = false;
            _insMsgs.indexOf("Owner is required.") < 0 && _insMsgs.push("Owner is required.");
          } else {
            $owner.removeClass("is-invalid");
          }
        });
        if (!insValid) {
          toast(_insMsgs.join(" "), "error");
          return;
        }
        p.life_insurance = JSON.stringify(getTableData("insurance-body").filter(function (r) {
          return r.provider && r.provider.trim();
        }));
        break;
      case "letters":
        if (lhpEmptyGroupBlock("let-docs-list")) return;
        var letterValid = true;
        var letterErr = "";
        lhpSyncDocGroups();
        var letterRows = [];
        $("#let-docs-list .lhp-docgrp").each(function () {
          var $g = $(this);
          var $recip = $g.find(".lhp-docgrp-bar .lhp-recip-value");
          var $recipBtn = $g.find(".lhp-recip-btn");
          var $content = $g.find(".lhp-docgrp-msg");
          var recipVal = ($recip.val() || "").trim();
          var contentVal = ($content.val() || "").trim();
          $recipBtn.removeClass("is-invalid"); $content.removeClass("is-invalid");
          if (recipVal === "" && $g.find(".lhp-chip").length) { // files without a recipient would be saved for nobody
            $recipBtn.addClass("is-invalid"); letterValid = false;
            if (!letterErr) letterErr = "Please select at least one recipient for each message.";
          }
          if (contentVal === "") return; // files only: nothing more to check, they are saved with the files
          if (recipVal === "") {
            $recipBtn.addClass("is-invalid"); letterValid = false;
            if (!letterErr) letterErr = "Please select at least one recipient for each message.";
          }
          if (/<[^>]*>|onerror\s*=|onclick\s*=/i.test(contentVal)) {
            $content.addClass("is-invalid"); letterValid = false;
            if (!letterErr) letterErr = "Message must not contain HTML or script tags.";
          } else if (contentVal.length < 3 || !/[A-Za-z]/.test(contentVal)) {
            $content.addClass("is-invalid"); letterValid = false;
            if (!letterErr) letterErr = "Message must be at least 3 characters and include at least one letter.";
          }
          letterRows.push({ recipient: recipVal, content: contentVal.replace(/<[^>]*>/g, "").trim(), row: $g.attr("data-row") || "" });
        });
        if (!letterValid) {
          toast(letterErr, "error");
          return;
        }
        p.letters = JSON.stringify(letterRows);
        lhpSyncDocGroups();
        var updatedDocs = (myData.docs || []).map(function(doc) {
          var $recipInp = $(".lhp-recip-value[data-doc-id='" + doc.id + "']");
          var ownerSel = $(".doc-owner-sel[data-doc-id='" + doc.id + "']");
          var rowOfDoc = $recipInp.length ? ($recipInp.closest(".lhp-docgrp").attr("data-row") || "") : (doc.row || "");
          return Object.assign({}, doc, {
            recipient: $recipInp.length ? $recipInp.val() : (doc.recipient || ''),
            owner: ownerSel.length ? ownerSel.val() : (doc.owner || ''),
            row: rowOfDoc,
          });
        });
        p.docs = JSON.stringify(updatedDocs);
        break;
      case "documents": {
        if (lhpEmptyGroupBlock("sec-docs-list")) return;
        lhpSyncDocGroups();
        var updatedDocs = (myData.docs || []).map(function(doc) {
          var $recipInp = $(".lhp-recip-value[data-doc-id='" + doc.id + "']");
          var ownerSel = $(".doc-owner-sel[data-doc-id='" + doc.id + "']");
          return Object.assign({}, doc, {
            recipient: $recipInp.length ? $recipInp.val() : (doc.recipient || ''),
            owner: ownerSel.length ? ownerSel.val() : (doc.owner || ''),
          });
        });
        p.docs = JSON.stringify(updatedDocs);
        break;
      }
      case "social_media":
        p.social_media = $("#sec-social-media").val();
        var $pw = $("#sec-social-passwords");
        // Saved passwords stay untouched unless they were opened or retyped
        if ($pw.attr("data-saved") !== "1" || $pw.attr("data-loaded") === "1") p.social_media_passwords = $pw.val() || "";
        break;
      case "additional_wishes":
        p.additional_wishes = $("#sec-additional-wishes").val();
        break;
    }
    // People added through "Other" are saved together with this section
    if (pendingBeneficiaries.length && currentSection !== "children") {
      p.children = JSON.stringify((myData.children || []).concat(pendingBeneficiaries));
    }
    $btn
      .addClass('lhp-btn-saving')
      .html('<span class="spinner-border spinner-border-sm me-2"></span>Saving Record…');
    ajax(
      "lhp_save_record",
      p,
      function (data) {
        $btn.removeClass('lhp-btn-saving').html('<i class="bi bi-check-circle me-2"></i>Save Changes');
        toast("Section saved.");
        pendingBeneficiaries = [];
        itemUploadsUnsaved = [];
        updateRings(data.completion);
        if (data.updated_at && myData) myData._updated_at = data.updated_at;
        loadMyRecord(recordId, function () {
          sectionCloseBypass = true;
          hideModal("lhp-section-modal");
        });
      },
      function (m) {
        $btn.removeClass('lhp-btn-saving').html('<i class="bi bi-check-circle me-2"></i>Save Changes');
        $("#section-save-error").text(m).removeClass("d-none");
      },
    );
  }

  function saveParentOwner2() {
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    if (!rid) { toast("No record found.", "error"); return; }
    var name = $("#ppar-o2-name").val().trim();
    var email = $("#ppar-o2-email").val().trim();
    if (!name && !email) { toast("Please enter the co-owner's full name and email address.", "error"); return; }
    if (!name || name.length < 2 || !/^[A-Za-z\s]+$/.test(name)) { toast("Full Name must contain only letters and spaces, at least 2 characters.", "error"); return; }
    if (!email) { toast("Please add an email address — we need this to make sure the co-owner is kept updated regarding any changes to your Family Lighthouse.", "error"); return; }
    if (!isEmail(email)) { toast("That doesn't look like a valid email address. Please double-check and try again.", "error"); return; }
    ajax("lhp_save_owner2", {
      record_id: rid, name: name, email: email, phone: $("#ppar-o2-phone").val().trim(),
    }, function () {
      $("#ppar-o2-success").text("Co-owner saved! They will receive login instructions via email.").removeClass("d-none");
      $("#ppar-o2-error").addClass("d-none");
      $("#ppar-o2-cancel-btn").hide();
      toast("Co-owner updated.");
      loadParentProfile();
    }, function (m) {
      $("#ppar-o2-error").text(m).removeClass("d-none");
      $("#ppar-o2-success").addClass("d-none");
    });
  }
  function changeParentPassword() {
    var pass = $("#ppar-new-pass").val();
    var confirm = $("#ppar-confirm-pass").val();
    $("#ppar-pass-success,#ppar-pass-error").addClass("d-none");
    if (!pass) { $("#ppar-pass-error").text("Enter a new password.").removeClass("d-none"); return; }
    if (lhpPasswordProblem(pass)) { $("#ppar-pass-error").text(lhpPasswordProblem(pass)).removeClass("d-none"); return; }
    if (pass !== confirm) { $("#ppar-pass-error").text("Passwords do not match.").removeClass("d-none"); return; }
    ajax("lhp_set_password", { password: pass }, function () {
      $("#ppar-pass-success").text("Password updated!").removeClass("d-none");
      $("#ppar-pass-error").addClass("d-none");
      $("#ppar-new-pass,#ppar-confirm-pass").val("");
    }, function (m) {
      $("#ppar-pass-error").text(m).removeClass("d-none");
    });
  }
  function loadParentProfile() {
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    ajax("lhp_get_profile", { record_id: rid || undefined }, function (d) {
      $("#ppar-name").val(d.name);
      $("#ppar-email").val(d.email);
      $("#ppar-phone").val(d.phone);
      $("#ppar-reminders").prop("checked", d.reminders_on !== false);
      window._lhpIsPrimaryOwner = d.is_primary_owner !== false;

      if (!window._lhpIsPrimaryOwner) {
        // ── OWNER 2 VIEW ────────────────────────────────────
        // Right panel: show owner1 details read-only
        // lhp_get_owner2 is NOT called — owner2 cannot manage co-owners
        $(".lhp-coowner-section-title").html('<i class="bi bi-person-fill me-2"></i>Primary Account Holder');
        $("#ppar-o2-name,#ppar-o2-email,#ppar-o2-phone").prop("readonly", true);
        $("#lhp-save-o2-profile, #lhp-delete-o2, #lhp-resend-o2, #ppar-o2-cancel-btn, #ppar-o2-add-btn").hide();
        if (d.owner1) {
          $("#ppar-o2-fields").show();
          $("#ppar-o2-empty").hide();
          $("#ppar-o2-name").val(d.owner1.name);
          $("#ppar-o2-email").val(d.owner1.email);
          $("#ppar-o2-phone").val(d.owner1.phone);
          $("#ppar-owner2-status").html('<div class="alert alert-info py-2 small"><i class="bi bi-info-circle me-1"></i>You are a co-owner of this Family Lighthouse.</div>');
        } else {
          $("#ppar-o2-fields").hide();
          $("#ppar-o2-empty").hide();
          $("#ppar-owner2-status").html('');
        }

      } else {
        // ── PRIMARY OWNER VIEW ──────────────────────────────
        // Reset panel to normal editable co-owner form
        $(".lhp-coowner-section-title").html('<i class="bi bi-person-plus-fill me-2"></i>Co-Owner <span class="text-muted fw-normal small">(optional)</span>');
        $("#ppar-o2-name,#ppar-o2-email,#ppar-o2-phone").prop("readonly", false);
        $("#lhp-save-o2-profile").show();

        // Owner2 data is now bundled in lhp_get_profile response — no extra AJAX call needed
        var o2 = d.owner2 || null;
        if (o2 && o2.owner2_id) {
          $("#ppar-o2-name").val(o2.full_name || '');
          $("#ppar-o2-email").val(o2.email || '');
          $("#ppar-o2-phone").val(o2.phone || '');
          $("#ppar-owner2-status").html('<div class="alert alert-info py-2 small"><i class="bi bi-check-circle me-1"></i>Co-owner has login access. They can sign in with their own credentials.</div>');
          $("#ppar-o2-fields").show();
          $("#ppar-o2-empty").hide();
          $("#lhp-delete-o2").removeClass("d-none").data("o2id", o2.owner2_id);
          $("#lhp-resend-o2").removeClass("d-none");
        } else {
          $("#ppar-o2-name,#ppar-o2-email,#ppar-o2-phone").val('');
          $("#ppar-owner2-status").html('');
          $("#lhp-delete-o2").addClass("d-none").removeData("o2id");
          $("#lhp-resend-o2").addClass("d-none");
          $("#ppar-o2-fields").hide();
          $("#ppar-o2-empty").show();
        }
      }
    });
  }
  function saveParentProfile() {
    var phoneVal = $("#ppar-phone").val().trim();
    if (phoneVal && !isPhone(phoneVal)) {
      toast("Please enter a valid phone number (10+ digits).", "error");
      $("#ppar-phone").addClass("is-invalid").trigger("focus");
      return;
    }
    ajax(
      "lhp_save_profile",
      {
        name: $("#ppar-name").val(),
        phone: phoneVal,
        reminders_on: $("#ppar-reminders").is(":checked") ? "1" : "0",
      },
      function () {
        toast("Profile saved.");
        var newName = $("#ppar-name").val().trim();
        if (newName) {
          var _parts = newName.trim().split(/\s+/);
          var _av = _parts.map(function(w){ return w.charAt(0).toUpperCase(); }).join('');
          $(".lhp-sidebar-user-name").text(newName);
          var _o2Name = (myData && (myData.owner2_name || (myData.owner2 && myData.owner2.full_name))) || '';
          $("#active-record-title").text(lhTitleText(newName.trim().split(/\s+/)[0], _o2Name.trim().split(/\s+/)[0]));
          var $avLg = $(".lhp-sidebar-user .lhp-avatar-lg");
          if (!$avLg.hasClass("lhp-avatar-logo")) $avLg.text(_av);
          $(".lhp-avatar-sm").text(_av);
        }
        // Reload record (section cards) + records list (card titles)
        var rid = parseInt($("#lhp-my-record-id").val()) || 0;
        if (rid) loadMyRecord(rid);
        if (typeof loadMyRecords === 'function') loadMyRecords();
      },
      function (m) {
        toast(m, "error");
      },
    );
  }

  /* ═══════════════════════════════════════════════════════
     SUPER ADMIN DASHBOARD
  ═══════════════════════════════════════════════════════ */
  var adminAllRecords = [];

  function initAdminDashboard() {
    initSidebar();
    loadAdminStats();

    $(document).on("click", ".lhp-nav-item[data-view]", function (e) {
      e.preventDefault();
      var v = $(this).data("view");
      if (v === "records") loadAdminRecords();
      else if (v === "planners")
        loadAdminUsers("lighthouse_planner", "planners");
      else if (v === "parents") loadAdminUsers("lighthouse_parent", "parents");
      else if (v === "firms") loadAdminUsers("lighthouse_law_firm", "firms");
      else if (v === "activity") loadFullActivityLog();
    });

    $(document).on("input", ".lhp-user-search", function () {
      var view = $(this).data("view");
      var roleMap = {
        planners: "lighthouse_planner",
        parents: "lighthouse_parent",
        firms: "lighthouse_law_firm",
      };
      loadAdminUsers(roleMap[view], view, $(this).val().toLowerCase());
    });
    $(document).on(
      "input",
      "#admin-rec-search",
      debounce(function () {
        filterAdminRecords($(this).val().toLowerCase());
      }, 250),
    );
    $(document).on("change", "#admin-rec-filter", function () {
      filterAdminRecords($("#admin-rec-search").val().toLowerCase());
    });
    $(document).on("click", ".lhp-admin-view-record", function () {
      openRecordDetail($(this).data("id"));
    });

    $(document).off("click", ".lhp-admin-del-user").on("click", ".lhp-admin-del-user", function () {
      $("#del-user-id").val($(this).data("id"));
      $("#del-user-name").text($(this).data("name"));
      showModal("lhp-confirm-user-modal");
    });
    $("#lhp-confirm-del-user").off("click").on("click", function () {
      ajax(
        "lhp_admin_delete_user",
        { user_id: $("#del-user-id").val() },
        function () {
          hideModal("lhp-confirm-user-modal");
          toast("User deleted.", "success");
          loadAdminStats();
        },
        function (m) {
          toast(m, "error");
        },
      );
    });
    $(document).off("click", ".lhp-toggle-status").on("click", ".lhp-toggle-status", function () {
      var status = $(this).data("status") === "active" ? "suspended" : "active";
      ajax(
        "lhp_admin_toggle_user",
        { user_id: $(this).data("id"), status: status },
        function () {
          toast("Status updated.");
          $(document).find(".lhp-nav-item.active").trigger("click");
        },
        function (m) {
          toast(m, "error");
        },
      );
    });

    $("#lhp-do-create-user").on("click", function () {
      doCreateUser(
        "#cu-name",
        "#cu-email",
        "#cu-role",
        "#cu-firm",
        "#cu-phone",
        "#cu-error",
        $(this),
        "lhp-create-user-modal",
      );
    });
    $("#lhp-inline-create-user").on("click", function () {
      doCreateUser(
        "#icu-name",
        "#icu-email",
        "#icu-role",
        "#icu-firm",
        "#icu-phone",
        "#inline-cu-error",
        $(this),
        null,
        "#inline-cu-success",
      );
    });
    $(document).on("show.bs.modal", "#lhp-create-user-modal", function (e) {
      var preset = e.relatedTarget
        ? $(e.relatedTarget).data("preset-role")
        : null;
      if (preset) $("#cu-role").val(preset);
    });
  }

  function loadAdminStats() {
    ajax("lhp_admin_stats", {}, function (data) {
      $("#as-records").text(data.total_records);
      $("#as-complete").text(data.complete_records);
      $("#as-planners").text(data.total_planners);
      $("#as-parents").text(data.total_parents);
      $("#ph-complete").text(data.complete_records);
      $("#ph-draft").text(data.draft_records);
      $("#admin-avg-pct").text(data.avg_completion + "%");
      $("#admin-arc").attr("stroke-dasharray", data.avg_completion + ",100");
      renderActivityFeed(data.activity_log, "#admin-activity-feed");
    });
  }

  function loadAdminRecords() {
    $("#admin-records-body").html(
      '<tr><td colspan="8" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</td></tr>',
    );
    ajax(
      "lhp_admin_get_records",
      {},
      function (records) {
        adminAllRecords = records;
        renderAdminRecords(records);
      },
      function (m) {
        toast(m, "error");
      },
    );
  }
  function renderAdminRecords(records) {
    if (!records.length) {
      $("#admin-records-body").html(
        '<tr><td colspan="8" class="text-center py-5 text-muted">No records found.</td></tr>',
      );
      return;
    }
    $("#admin-records-body").html(
      records
        .map(function (r) {
          var badge =
            r.status === "complete"
              ? '<span class="lhp-badge-complete"><i class="bi bi-check-circle me-1"></i>Complete</span>'
              : '<span class="lhp-badge-draft"><i class="bi bi-clock me-1"></i>In Progress</span>';
          return (
            "<tr><td><strong>" +
            esc(r.subject_name || "(No name)") +
            "</strong></td>" +
            '<td class="text-muted small">' +
            esc(r.subject_dob || "—") +
            "</td>" +
            '<td><div class="lhp-progress-wrap"><div class="lhp-prog"><div class="lhp-prog-fill" style="width:' +
            r.completion +
            '%"></div></div><span class="lhp-prog-pct">' +
            r.completion +
            "%</span></div></td>" +
            "<td>" +
            badge +
            "</td>" +
            '<td class="small">' +
            esc(r.planner_name) +
            "</td>" +
            '<td class="small">' +
            esc(r.owner_name) +
            "</td>" +
            '<td class="text-muted small">' +
            esc(r.created) +
            "</td>" +
            '<td><button class="btn btn-sm lhp-btn-outline-primary lhp-admin-view-record" data-id="' +
            r.id +
            '"><i class="bi bi-eye me-1"></i>View</button></td></tr>'
          );
        })
        .join(""),
    );
  }
  function filterAdminRecords(q) {
    var status = $("#admin-rec-filter").val();
    renderAdminRecords(
      adminAllRecords.filter(function (r) {
        return (
          (!q ||
            (r.subject_name || "").toLowerCase().includes(q) ||
            (r.planner_name || "").toLowerCase().includes(q) ||
            (r.owner_name || "").toLowerCase().includes(q)) &&
          (!status || r.status === status)
        );
      }),
    );
  }
  function loadAdminUsers(role, view, search) {
    $("#tbody-" + view).html(
      '<tr><td colspan="8" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</td></tr>',
    );
    ajax(
      "lhp_admin_get_users",
      { role: role, search: search || "" },
      function (users) {
        if (!users.length) {
          $("#tbody-" + view).html(
            '<tr><td colspan="8" class="text-center py-5 text-muted">No users found.</td></tr>',
          );
          return;
        }
        $("#tbody-" + view).html(
          users
            .map(function (u) {
              var rp = roleHtml(u.role);
              var st =
                '<span class="lhp-status-' +
                (u.status || "active") +
                '">' +
                (u.status === "inactive" ? "Inactive" : "Active") +
                "</span>";
              return (
                "<tr><td><strong>" +
                esc(u.name) +
                '</strong></td><td class="small">' +
                esc(u.email) +
                "</td><td>" +
                rp +
                "</td>" +
                '<td class="small text-muted">' +
                esc(u.firm || "—") +
                "</td>" +
                '<td><span class="badge bg-light text-dark border">' +
                u.record_count +
                "</span></td>" +
                '<td class="small text-muted">' +
                esc(u.registered) +
                "</td><td>" +
                st +
                "</td>" +
                '<td><div class="d-flex gap-1">' +
                '<button class="btn btn-sm btn-outline-secondary lhp-toggle-status" data-id="' +
                u.id +
                '" data-status="' +
                (u.status || "active") +
                '" title="Toggle"><i class="bi bi-toggle-on"></i></button>' +
                '<button class="btn btn-sm btn-outline-danger lhp-admin-del-user" data-id="' +
                u.id +
                '" data-name="' +
                esc(u.name) +
                '" title="Delete"><i class="bi bi-trash"></i></button>' +
                "</div></td></tr>"
              );
            })
            .join(""),
        );
      },
      function (m) {
        toast(m, "error");
      },
    );
  }
  function roleHtml(role) {
    var map = {
      lhp_super_admin:
        '<span class="lhp-role-pill lhp-role-super"><i class="bi bi-shield-fill-check me-1"></i>Super Admin</span>',
      lighthouse_law_firm:
        '<span class="lhp-role-pill lhp-role-firm"><i class="bi bi-building me-1"></i>Law Firm</span>',
      lighthouse_planner:
        '<span class="lhp-role-pill lhp-role-planner"><i class="bi bi-briefcase me-1"></i>Estate Planner</span>',
      lighthouse_parent:
        '<span class="lhp-role-pill lhp-role-parent"><i class="bi bi-people me-1"></i>Parent</span>',
    };
    return map[role] || '<span class="badge bg-secondary">' + role + "</span>";
  }
  function renderActivityFeed(log, target) {
    if (!log || !log.length) {
      $(target).html(
        '<p class="text-muted small text-center py-3">No activity yet.</p>',
      );
      return;
    }
    var icons = {
      user_created: "bi-person-plus",
      user_deleted: "bi-person-x",
      user_status: "bi-toggle-on",
      note_added: "bi-chat-dots",
      file_uploaded: "bi-paperclip",
    };
    $(target).html(
      log
        .map(function (item) {
          var icon = icons[item.type] || "bi-info-circle";
          var cls = "lhp-act-" + (icons[item.type] ? item.type : "default");
          return (
            '<div class="lhp-activity-item"><div class="lhp-activity-icon ' +
            cls +
            '"><i class="bi ' +
            icon +
            '"></i></div>' +
            '<div class="lhp-activity-body"><div class="lhp-activity-msg">' +
            esc(item.message) +
            "</div>" +
            '<div class="lhp-activity-meta">' +
            esc(item.actor_name) +
            " &middot; " +
            esc(item.date) +
            "</div></div></div>"
          );
        })
        .join(""),
    );
  }
  function loadFullActivityLog() {
    ajax("lhp_admin_stats", { activity_limit: 200 }, function (data) {
      renderActivityFeed(data.activity_log, "#activity-log-full");
    });
  }

  function openRecordDetail(recordId) {
    showModal("lhp-record-detail-modal");
    $("#rd-modal-body").html(
      '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>',
    );
    ajax("lhp_get_record", { record_id: recordId }, function (data) {
      var ownReview = String(recordId) === String($("#lhp-my-record-id").val() || "");
      $("#rd-modal-title").text(
        ownReview ? "Review Full Family Lighthouse" :
        (data.subject && data.subject.full_name ? data.subject.full_name : "Record") + " — Review",
      );
      $("#rd-modal-sub").text(ownReview ? "Everything you have added, in one place." : "View, upload and manage this Family Lighthouse record");
      $("#rd-modal-body").html(
        '<ul class="nav nav-tabs lhp-record-tabs mb-4" id="rd-tabs">' +
          '<li class="nav-item"><a class="nav-link active" href="#rd-info"  data-bs-toggle="tab"><i class="bi bi-info-circle me-1"></i>Info</a></li>' +
          '<li class="nav-item"><a class="nav-link"        href="#rd-notes" data-bs-toggle="tab"><i class="bi bi-chat-dots me-1"></i>Notes</a></li>' +
          '<li class="nav-item"><a class="nav-link"        href="#rd-docs"  data-bs-toggle="tab"><i class="bi bi-paperclip me-1"></i>Documents</a></li>' +
          "</ul>" +
          '<div class="tab-content">' +
          '<div class="tab-pane fade show active" id="rd-info">' +
          buildRDInfo(data) +
          "</div>" +
          '<div class="tab-pane fade" id="rd-notes">' +
          buildRDNotes(recordId, data.can_edit !== false) +
          "</div>" +
          '<div class="tab-pane fade" id="rd-docs">' +
          buildRDDocs(data, recordId) +
          "</div>" +
          "</div>",
      );
      // Load notes
      ajax("lhp_get_notes", { record_id: recordId }, function (notes) {
        $("#rd-notes-list").html(renderNotes(notes));
      });
      // Note submit
      $(document)
        .off("click", "#rd-submit-note")
        .on("click", "#rd-submit-note", function () {
          var text = $("#rd-note-input").val().trim();
          if (!text) return;
          ajax(
            "lhp_save_note",
            { record_id: recordId, note: text },
            function (notes) {
              $("#rd-notes-list").html(renderNotes(notes));
              $("#rd-note-input").val("");
              toast("Note saved.");
            },
          );
        });
    });
  }
  function buildRDInfo(d) {
    var s = d.subject || {};

    /* ── helpers ── */
    function field(icon, label, val) {
      return (
        '<div class="lhp-rd-field">' +
        '<div class="lhp-rd-label"><i class="bi ' +
        icon +
        '"></i>' +
        label +
        "</div>" +
        '<div class="lhp-rd-value">' +
        esc(val || "—") +
        "</div>" +
        "</div>"
      );
    }
    function section(icon, title, colour, body) {
      return (
        '<div class="lhp-rd-section">' +
        '<div class="lhp-rd-section-head" style="border-left-color:' +
        colour +
        '">' +
        '<i class="bi ' +
        icon +
        '" style="color:' +
        colour +
        '"></i> <strong>' +
        title +
        "</strong>" +
        "</div>" +
        '<div class="lhp-rd-section-body">' +
        body +
        "</div>" +
        "</div>"
      );
    }
    function table(headers, rows) {
      if (!rows || !rows.length)
        return '<p class="text-muted small mb-0">None recorded.</p>';
      var ths = headers
        .map(function (h) {
          return "<th>" + h + "</th>";
        })
        .join("");
      var trs = rows
        .map(function (r) {
          return (
            "<tr>" +
            r
              .map(function (c) {
                if (c && typeof c === 'object' && c.raw) return "<td>" + c.raw + "</td>";
              return "<td>" + (c === '__optout__' ? '<em class="text-muted small">Prefer not to include</em>' : esc(c || "—")) + "</td>";
              })
              .join("") +
            "</tr>"
          );
        })
        .join("");
      return (
        '<div class="table-responsive"><table class="table table-sm lhp-rd-table mb-0"><thead><tr>' +
        ths +
        "</tr></thead><tbody>" +
        trs +
        "</tbody></table></div>"
      );
    }
    function badge(val) {
      var ok = val === "complete";
      return (
        '<span class="' +
        (ok ? "lhp-badge-complete" : "lhp-badge-draft") +
        '">' +
        (ok ? "✓ Complete" : "⏳ In Progress") +
        "</span>"
      );
    }

    /* ── 1. Subject overview ── */
    var relMap = {
      self:"Myself", parent:"Parent / Guardian", spouse:"Spouse / Partner",
      child:"Adult Child", sibling:"Sibling", grandparent:"Grandparent",
      "in-law":"In-Law", friend:"Close Friend", other:"Other"
    };
    var relLabel = s.relationship_to_owner ? (relMap[s.relationship_to_owner] || s.relationship_to_owner) : "—";
    var subjectBlock =
      '<div class="row g-3">' +
      '<div class="col-sm-4">' +
      field("bi-diagram-2", "Relationship to Creator", relLabel) +
      "</div>" +
      '<div class="col-sm-4">' +
      field("bi-person", "Full Name", s.full_name) +
      "</div>" +
      '<div class="col-sm-4">' +
      field("bi-calendar", "Date of Birth", s.dob) +
      "</div>" +
      '<div class="col-sm-4">' +
      field("bi-geo-alt", "Address", s.address) +
      "</div>" +
      '<div class="col-sm-4">' +
      field("bi-telephone", "Phone", s.phone) +
      "</div>" +
      '<div class="col-sm-4">' +
      field("bi-envelope", "Email", s.email) +
      "</div>" +
      '<div class="col-sm-2"><div class="lhp-rd-field"><div class="lhp-rd-label"><i class="bi bi-flag"></i>Status</div><div class="lhp-rd-value">' +
      badge(d.status) +
      "</div></div></div>" +
      "</div>";

    /* ── 2. Children & Heirs ── */
    var children = (d.children || []).filter(function(c) { return c.full_name && c.full_name.trim(); });
    var childrenBlock = table(
      ["Full Name", "Relationship", "Email", "Phone"],
      children.map(function (c) {
        return [c.full_name, c.relationship, c.email === '__optout__' || !c.email ? { raw: '<em class="text-muted small">No email</em>' } : c.email, c.phone];
      }),
    );

    /* ── 3. Access Contacts ── */
    var privilegeLabels = {
      unlock_all: 'May unlock Family Lighthouse for all beneficiaries',
      view_anytime: 'Can view the Family Lighthouse at any time',
      view_after_death: 'Can view the Family Lighthouse after I (or we) have passed away',
    };
    var accessBlock = table(
        ["Name", "Privilege", "Status", "Email", "Phone"],
        (d.access_people || []).filter(function(a) { return a.full_name && a.full_name.trim(); }).map(function (a) {
          var kid = (d.children || []).filter(function (c) { return c.full_name === a.full_name; })[0] || {};
          var em = a.email && a.email !== '__optout__' ? a.email : (kid.email && kid.email !== '__optout__' ? kid.email : '');
          var ph = a.phone && a.phone !== '__optout__' ? a.phone : (kid.phone && kid.phone !== '__optout__' ? kid.phone : '');
          var statusBadge = !em
            ? '<span class="badge bg-secondary">Needs email</span>'
            : (a.status === 'active'
              ? '<span class="badge bg-success">Active</span>'
              : '<span class="badge bg-warning text-dark">Pending</span>');
          return [a.full_name, privilegeLabels[a.privilege] || a.privilege || '—', { raw: statusBadge }, em ? em : { raw: '<em class="text-muted small">No email</em>' }, ph];
        }),
      );

    /* ── 4. Personal Items ── */
    var personalBlock = table(
      ["Item", "Who Should Receive It", "Notes", "Photo or file"],
      (d.personal_items || []).filter(function(p) { return p.description && p.description.trim(); }).map(function (p) {
        var fl = itemFilesOf(p);
        return [p.description, p.recipient, p.notes, fl.length ? { raw: fl.map(function (f) { return '<a href="' + itemFileUrl(f.id, f.name) + '" download class="d-block"><i class="bi bi-paperclip me-1"></i>' + esc(f.name || 'View file') + '</a>'; }).join('') } : ''];
      }),
    );

    /* ── 5. End of Life Preferences ── */
    var burial = d.burial || {};
    var _rdO2Name = d.owner2_name || (d.owner2 && d.owner2.full_name) || '';
    var olrd = { o1: (d.owner_name || '').split(' ')[0] || 'Owner 1', o2: _rdO2Name.split(' ')[0] || 'Owner 2' };
    function burialOwnerHtml(ownerLabel, bOwner) {
      if (!bOwner || !bOwner.preference) return '';
      var rows = '<div class="col-12 mb-1"><span class="fw-semibold small text-uppercase text-muted lhp-owner-tag"><i class="bi bi-person-fill me-1"></i>' + esc(ownerLabel) + '</span></div>' +
        '<div class="col-sm-3">' + field("bi-flower1", "Method", String(bOwner.preference).charAt(0).toUpperCase() + String(bOwner.preference).slice(1)) + '</div>';
      if (bOwner.preference === 'cremation' && bOwner.ashes) rows += '<div class="col-sm-3">' + field("bi-wind", "Ashes", bOwner.ashes) + '</div>';
      if (bOwner.funeral_home) rows += '<div class="col-sm-3">' + field("bi-building", "Funeral Home", bOwner.funeral_home) + '</div>';
      if (bOwner.donation) rows += '<div class="col-sm-3">' + field("bi-heart", "Donations", bOwner.donation) + '</div>';
      if (bOwner.requests) rows += '<div class="col-12">' + field("bi-chat-text", "Requests", bOwner.requests) + '</div>';
      if (bOwner.other) rows += '<div class="col-12">' + field("bi-three-dots", "Other Wishes", bOwner.other) + '</div>';
      return rows;
    }
    var b1src = burial.owner1 || (burial.preference ? burial : null);
    var b2src = burial.owner2 || null;
    var b1html = burialOwnerHtml(olrd.o1, b1src);
    var b2html = burialOwnerHtml(olrd.o2, b2src);
    var burialBlock = (b1html || b2html)
      ? '<div class="row g-2">' + b1html + (b1html && b2html ? '<div class="col-12"><hr class="my-1"></div>' : '') + b2html + '</div>'
      : '<p class="text-muted small mb-0">Not filled in yet.</p>';

    /* ── 6. Bank Accounts ── */
    var o2rd = d.owner2 || {};
    // Resolve stored owner value to current actual names
    var resolveOwner = function(val) {
      if (!val) return '—';
      var v = val.trim();
      // Stable keys (new format)
      if (v === 'o1') return olrd.o1;
      if (v === 'o2') return _noOwner2 ? olrd.o1 : olrd.o2;
      if (v === 'both') return _noOwner2 ? olrd.o1 : olrd.o1 + ' & ' + olrd.o2;
      // Legacy patterns
      if (/^owner\s*2$/i.test(v)) return olrd.o2;
      if (/^owner\s*1$/i.test(v)) return olrd.o1;
      if (v.indexOf(' & ') > -1) return olrd.o1 + ' & ' + olrd.o2;
      // Legacy stored name — try to match current names
      if (v === olrd.o1) return olrd.o1;
      if (v === olrd.o2) return olrd.o2;
      return v;
    };
    var ownerSummary = '<div class="row g-2 mb-3">' +
      '<div class="col-sm-6">' + field("bi-person-fill", olrd.o1, s.full_name || '—') + '</div>' +
      (!_noOwner2 ? '<div class="col-sm-6">' + field("bi-person-plus-fill", olrd.o2, o2rd.full_name || '—') + '</div>' : '') +
      '</div>';
    var bankBlock = table(
      ["Institution", "Account Type", "Last 4 Digits", "Owner"],
      (d.bank_accounts || []).filter(function(b) { return b.institution && b.institution.trim(); }).map(function (b) {
        return [b.institution, b.account_type, b.last_four, resolveOwner(b.owner)];
      }),
    );

    /* ── 7. Life Insurance ── */
    var insuranceBlock = table(
      ["Provider", "Policy #", "Notes", "Owner"],
      (d.life_insurance || []).filter(function(i) { return i.provider && i.provider.trim(); }).map(function (i) {
        return [i.provider, i.policy, i.notes, resolveOwner(i.owner)];
      }),
    );

    /* ── 8. Letters ── */
    var allDocs = d.docs || [];
    var docOnlyFiles = allDocs.filter(function(doc) { return doc._section !== 'letters' && doc._section !== 'personal_items'; });
    var letDocFiles  = allDocs.filter(function(doc) { return doc._section === 'letters'; });
    function docListHtml(docs) {
      var olDoc = getOwnerLabels();
      return '<ul class="list-unstyled mb-0 lhp-doc-list">' + docs.map(function(doc) {
        var ownerLabel = doc.owner === "both" ? olDoc.both : (doc.owner === "owner1" ? olDoc.o1 : (doc.owner === "owner2" ? olDoc.o2 : (doc.owner || '')));
        return '<li class="lhp-doc-list-item">' +
          '<i class="bi bi-paperclip lhp-doc-list-icon"></i>' +
          '<span class="lhp-doc-list-name">' + esc(doc.name) + '</span>' +
          '<span class="lhp-doc-list-meta">' +
          (doc.recipient ? '<span class="lhp-role-tag lhp-role-tag-to"><i class="bi bi-person-fill me-1"></i>Recipient: ' + esc(doc.recipient) + '</span>' : '') +
          (ownerLabel ? '<span class="lhp-role-tag lhp-role-tag-from"><i class="bi bi-pencil-fill me-1"></i>From: ' + esc(ownerLabel) + '</span>' : '') +
          '</span>' +
          '</li>';
      }).join('') + '</ul>';
    }
    var olL = { o1: (d.owner_name || '').split(' ')[0] || 'Owner 1', o2: (d.owner2_name || '').split(' ')[0] || 'Owner 2' };
    olL.both = olL.o1 + ' & ' + olL.o2;
    var textLettersHtml = (d.letters && d.letters.length)
      ? (d.letters || []).map(function (l) {
            var ownerName = l.owner === 'both' ? olL.o1 + ' & ' + olL.o2 : (olL[l.owner] || l.owner || '');
            return (
              '<div class="lhp-letter-item">' +
              '<div class="lhp-letter-roles">' +
              '<div class="lhp-letter-role-row">' +
              '<span class="lhp-role-tag lhp-role-tag-to"><i class="bi bi-person-fill me-1"></i>Recipient</span>' +
              '<span class="lhp-letter-role-name">' + esc(l.recipient || '—') + '</span>' +
              '</div>' +
              (ownerName ? '<div class="lhp-letter-role-row">' +
              '<span class="lhp-role-tag lhp-role-tag-from"><i class="bi bi-pencil-fill me-1"></i>Written by</span>' +
              '<span class="lhp-letter-role-name">' + esc(ownerName) + '</span>' +
              '</div>' : '') +
              '</div>' +
              '<div class="lhp-letter-body">' +
              esc(l.content || "(no content)") +
              "</div>" +
              "</div>"
            );
          }).join("")
      : '';
    var lettersHtml = (textLettersHtml || letDocFiles.length)
      ? textLettersHtml + (letDocFiles.length ? (textLettersHtml ? '<hr class="my-2">' : '') + docListHtml(letDocFiles) : '')
      : '<p class="text-muted small mb-0">No letters recorded.</p>';

    /* ── 9. Documents ── */
    var docsBlock = docOnlyFiles.length
      ? docListHtml(docOnlyFiles)
      : '<p class="text-muted small mb-0">No documents uploaded.</p>';

    /* ── 10. Social Media ── */
    var socialMediaBlock = (d.social_media
      ? '<p class="small mb-0" style="white-space:pre-wrap">' + esc(d.social_media) + '</p>'
      : '<p class="text-muted small mb-0">Not filled in yet.</p>') +
      (d.social_media_passwords_set
        ? '<div class="small fw-semibold mt-3 mb-1">Passwords <i class="bi bi-lock-fill text-muted"></i></div><p class="small mb-1 lhp-pw-mask lhp-pw-review" data-rid="' + esc(String(d.id || "")) + '" style="white-space:pre-wrap">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</p>' +
          '<button type="button" class="btn btn-link btn-sm px-0 lhp-pw-toggle"><i class="bi bi-eye me-1"></i>Show</button>'
        : '');

    /* ── 11. Additional Wishes ── */
    var additionalWishesBlock = d.additional_wishes
      ? '<p class="small mb-0" style="white-space:pre-wrap">' + esc(d.additional_wishes) + '</p>'
      : '<p class="text-muted small mb-0">Not filled in yet.</p>';

    /* ── Assemble ── */
    var otherOwnerBlock = o2rd.full_name
      ? '<div class="row g-2">' +
        '<div class="col-sm-4">' + field("bi-person-fill", "Name", o2rd.full_name) + '</div>' +
        '<div class="col-sm-4">' + field("bi-envelope", "Email", o2rd.email) + '</div>' +
        '<div class="col-sm-4">' + field("bi-telephone", "Phone", o2rd.phone) + '</div>' +
        '</div>'
      : '<p class="text-muted small mb-0">Not filled in yet.</p>';

    /* ── Unlock Person ── */
    var up = (d.unlock_person && !Array.isArray(d.unlock_person)) ? d.unlock_person : {};
    var unlockBlock = up.name
      ? '<div class="row g-2">' +
        '<div class="col-sm-4">' + field("bi-key-fill", "Keyholder", up.name) + '</div>' +
        (up.role ? '<div class="col-sm-4">' + field("bi-briefcase", "Role", up.role) + '</div>' : '') +
        (up.email ? '<div class="col-sm-4">' + field("bi-envelope", "Email", up.email) + '</div>' : '') +
        (up.phone ? '<div class="col-sm-4">' + field("bi-telephone", "Phone", up.phone) + '</div>' : '') +
        '</div>'
      : '<p class="text-muted small mb-0">Not specified yet.</p>';

    return (
      section("bi-people", "Beneficiaries", "#0891b2", childrenBlock) +
      section("bi-shield-lock", "Access Privileges", "#7c3aed", accessBlock) +
      section("bi-key-fill", "Who can open your Family Lighthouse after you pass away", "#6d28d9", unlockBlock) +
      section("bi-gift", "Personal Items", "#db2777", personalBlock) +
      section("bi-flower2", "End of Life Preferences", "#059669", burialBlock) +
      section("bi-bank", "Bank Accounts", "#d97706", bankBlock) +
      section(
        "bi-file-earmark-text",
        "Life Insurance",
        "#dc2626",
        insuranceBlock,
      ) +
      section(
        "bi-envelope-heart",
        "Letters & Messages",
        "#be185d",
        lettersHtml,
      ) +
      section("bi-paperclip", "Documents & Photos", "#0369a1", docsBlock) +
      section("bi-phone-fill", "Social Media", "#7c3aed", socialMediaBlock) +
      section("bi-journal-text", "Additional Instructions & Wishes", "#059669", additionalWishesBlock)
    );
  }
  function buildRDNotes(recordId, canEdit) {
    var list = '<div id="rd-notes-list" class="mb-3"><div class="text-muted small text-center">Loading…</div></div>';
    if (!canEdit) return list; // view-only access: read notes, can't add them
    return (
      list +
      '<div class="d-flex gap-2 mt-3"><textarea class="form-control form-control-sm" id="rd-note-input" rows="2" placeholder="Write a note…"></textarea>' +
      '<button class="btn lhp-btn-primary-solid btn-sm px-3" id="rd-submit-note" aria-label="Add note" style="align-self:flex-end;white-space:nowrap"><i class="bi bi-send-fill" aria-hidden="true"></i></button></div>'
    );
  }
  function buildRDDocs(data, recordId) {
    return (
      '<div id="rd-docs-list">' +
      renderDocs(data.docs || [], recordId) +
      '</div>'
    );
  }
  function renderNotes(notes) {
    if (!notes || !notes.length)
      return '<p class="text-muted small text-center py-2">No notes yet.</p>';
    return notes
      .map(function (n) {
        return (
          '<div class="lhp-note-item"><div class="lhp-note-header">' +
          '<span class="lhp-note-author">' +
          esc(n.author) +
          "</span>" +
          '<span class="lhp-note-date ms-auto">' +
          esc(n.date) +
          "</span></div>" +
          '<div class="lhp-note-text">' +
          esc(n.text) +
          "</div></div>"
        );
      })
      .join("");
  }
  function renderDocs(docs, recordId) {
    if (!docs || !docs.length)
      return '<p class="text-muted small text-center py-2">No documents uploaded yet.</p>';
    return docs
      .map(function (d) {
        var icon =
          d.type && d.type.includes("pdf")
            ? "bi-file-earmark-pdf-fill text-danger"
            : d.type && d.type.includes("image")
              ? "bi-file-image-fill text-success"
              : "bi-file-earmark-text-fill text-primary";
        return (
          '<div class="lhp-file-item"><i class="bi ' +
          icon +
          ' lhp-file-icon"></i>' +
          '<div><div class="lhp-file-name">' +
          esc(d.name) +
          '</div><div class="lhp-file-meta">' +
          esc(d.size) +
          " &middot; " +
          esc(d.uploaded) +
          " by " +
          esc(d.uploader) +
          "</div></div>" +
          '<div class="lhp-file-actions ms-auto">' +
          '<a href="' + cfg.ajax_url + '?action=lhp_download_file&attachment_id=' + encodeURIComponent(d.id) + '&record_id=' + encodeURIComponent(recordId) + '&filename=' + encodeURIComponent(d.name) + '&nonce=' + encodeURIComponent(cfg.nonce) + '" class="btn btn-sm btn-outline-secondary" title="Download" download><i class="bi bi-download"></i></a>' +
          "</div></div>"
        );
      })
      .join("");
  }

  function renderPiFiles(docs) {
    if (!docs || !docs.length)
      return '<p class="text-muted small text-center py-3">No files uploaded yet. Use the zone above to add files.</p>';
    var seen = {};
    var benefNames = currentBeneficiaries.map(function(b){ return b.full_name||''; }).filter(function(n){
      if (!n || seen[n.toLowerCase()]) return false; seen[n.toLowerCase()] = true; return true;
    });
    var rid = parseInt($('#lhp-my-record-id').val()) || 0;
    var ol = getOwnerLabels();
    var ownerOpts = [["", "This is from..."], ["owner1", ol.o1]];
    if (!_noOwner2) ownerOpts.push(["owner2", ol.o2], ["both", ol.both]);
    return docs.map(function(d) {
      var icon = d.type && d.type.startsWith('image')
        ? 'bi-file-image-fill text-success'
        : d.type && d.type.startsWith('video')
          ? 'bi-camera-video-fill text-info'
          : d.type && d.type.includes('pdf')
            ? 'bi-file-earmark-pdf-fill text-danger'
            : 'bi-file-earmark-text-fill text-primary';
      var dlUrl = cfg.ajax_url + '?action=lhp_download_file&attachment_id=' + encodeURIComponent(d.id) + '&record_id=' + encodeURIComponent(rid) + '&filename=' + encodeURIComponent(d.name) + '&nonce=' + encodeURIComponent(cfg.nonce);
      var saved = (d.recipient || '').split(',').map(function(s){ return s.trim(); }).filter(Boolean);
      var names = ['Everyone'].concat(benefNames).concat(['Other']);
      saved.forEach(function(n){ if (n !== 'Other' && n !== 'Everyone' && names.indexOf(n) === -1) names.push(n); });
      var uid = 'pirecip-' + Math.random().toString(36).slice(2, 8);
      var label = esc(recipLabel(saved) || 'Select Recipient');
      var recipSel =
        '<div class="lhp-recip-picker doc-recip-picker" data-recip-id="' + uid + '" data-doc-id="' + esc(String(d.id)) + '" style="position:relative;min-width:220px">' +
        '<button type="button" class="form-select form-select-sm text-start lhp-recip-btn" data-recip-id="' + uid + '" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' +
        '<span class="lhp-recip-btn-label">' + label + '</span></button>' +
        '<div class="lhp-recip-panel" data-recip-id="' + uid + '" style="display:none;position:fixed;z-index:10050;background:#fff;border:1px solid var(--lhp-primary);border-top:none;border-radius:0 0 8px 8px;box-shadow:0 6px 16px rgba(0,0,0,.18);max-height:240px;overflow-y:auto;">' +
        buildRecipChecksHtml(names, saved) + '</div>' +
        '<input type="hidden" class="lhp-recip-value" data-field="recipient" data-doc-id="' + esc(String(d.id)) + '" value="' + esc(saved.join(', ')) + '">' +
        '</div>';
      var ownerSel = '<select class="form-select form-select-sm doc-owner-sel" data-doc-id="' + esc(String(d.id)) + '" style="max-width:200px">' +
        ownerOpts.map(function(o){
          return '<option value="' + esc(o[0]) + '"' + ((d.owner || '') === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
        }).join('') + '</select>';
      return '<div class="lhp-file-item">' +
        '<i class="bi ' + icon + ' lhp-file-icon"></i>' +
        '<div class="flex-grow-1 min-w-0">' +
        '<div class="lhp-file-name">' + esc(d.name) + '</div>' +
        '<div class="lhp-file-meta">' + esc(d.size) + ' &middot; ' + esc(d.uploaded) + '</div>' +
        '</div>' +
        '<div class="lhp-file-actions ms-auto d-flex align-items-center gap-2">' +
        recipSel +
        ownerSel +
        '<a href="' + dlUrl + '" class="btn btn-sm btn-outline-secondary" title="Download" download><i class="bi bi-download"></i></a>' +
        '<button class="btn btn-sm btn-outline-danger rd-del-file" data-att="' + esc(String(d.id)) + '" title="Remove"><i class="bi bi-trash"></i></button>' +
        '</div></div>';
    }).join('');
  }

  /* ── Documents & Letters files: one row per person, many files per row ── */
  var DOC_ACCEPT = ".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.jpg,.jpeg,.png,.gif,.webp,.mp4,.mov,.avi,.webm";
  var docGroupExtras = { "sec-docs-list": [], "let-docs-list": [] };

  // Which row each file chip currently sits in (the server does not know rows until the section is saved)
  function lhpChipRows() {
    var m = {};
    $(".lhp-docgrp").each(function () {
      var r = $(this).attr("data-row") || "";
      $(this).find(".lhp-chip").each(function () { if (r) m[String($(this).attr("data-att"))] = r; });
    });
    return m;
  }

  function lhpSyncDocGroups() {
    $(".lhp-docgrp").each(function () {
      var $g = $(this);
      var rec = $g.find(".lhp-docgrp-bar .lhp-recip-value").val() || "";
      var $own = $g.find(".doc-grp-owner");
      $g.find(".lhp-chip").each(function () {
        $(this).find(".lhp-recip-value").val(rec);
        if ($own.length) $(this).find(".doc-owner-sel").val($own.val() || "");
      });
    });
  }

  function captureDocGroupExtras(listId) {
    lhpSyncDocGroups();
    var out = [];
    $("#" + listId + " .lhp-docgrp").each(function () {
      var $g = $(this);
      if (!$g.find(".lhp-chip").length) {
        out.push({ recipient: $g.find(".lhp-docgrp-bar .lhp-recip-value").val() || "", owner: $g.find(".doc-grp-owner").val() || "" });
      }
    });
    docGroupExtras[listId] = out;
  }

  function docChipHtml(d, hideOwner, rid) {
    var t = d.type || "";
    var isImg = t.indexOf("image") === 0;
    var icon = t.indexOf("pdf") > -1 ? "bi-file-earmark-pdf-fill text-danger"
      : isImg ? "bi-file-image-fill text-success"
      : t.indexOf("video") === 0 ? "bi-camera-video-fill text-info"
      : "bi-file-earmark-text-fill text-primary";
    var url = cfg.ajax_url + "?action=lhp_download_file&attachment_id=" + encodeURIComponent(d.id) + "&record_id=" + encodeURIComponent(rid) +
      "&filename=" + encodeURIComponent(d.name) + "&nonce=" + encodeURIComponent(cfg.nonce);
    var thumb = isImg
      ? '<img src="' + esc(url) + '" alt="" loading="lazy" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'inline-flex\'"><i class="bi ' + icon + '" style="display:none"></i>'
      : '<i class="bi ' + icon + '"></i>';
    return '<div class="lhp-chip lhp-tile" data-att="' + esc(String(d.id)) + '">' +
      '<input type="hidden" class="lhp-recip-value" data-field="recipient" data-doc-id="' + esc(String(d.id)) + '" value="' + esc(d.recipient || "") + '">' +
      (hideOwner ? "" : '<input type="hidden" class="doc-owner-sel" data-doc-id="' + esc(String(d.id)) + '" value="' + esc(d.owner || "") + '">') +
      '<button type="button" class="lhp-tile-view" data-url="' + esc(url + "&inline=1") + '" data-dl="' + esc(url) + '" data-name="' + esc(d.name) + '" data-type="' + esc(t) + '" title="' + esc(d.name) + '" aria-label="Open ' + esc(d.name) + '">' +
      '<span class="lhp-tile-thumb">' + thumb + '<span class="lhp-tile-zoom"><i class="bi bi-zoom-in"></i></span></span>' +
      '<span class="lhp-tile-name lhp-chip-name lhp-file-name">' + esc(d.name) + '</span>' +
      '</button>' +
      '<button type="button" class="lhp-tile-del rd-del-file" data-att="' + esc(String(d.id)) + '" title="Delete" aria-label="Delete ' + esc(d.name) + '"><i class="bi bi-trash3-fill"></i></button>' +
      '</div>';
  }

  function docGroupHtml(g, files, hideOwner, rid, benefNames, ownerOpts) {
    var saved = (g.recipient || "").split(",").map(function (x) { return x.trim(); }).filter(Boolean);
    var names = ["Everyone"].concat(benefNames).concat(["Other"]);
    saved.forEach(function (n) { if (n !== "Other" && n !== "Everyone" && names.indexOf(n) === -1) names.push(n); });
    var uid = "docrecip-" + Math.random().toString(36).slice(2, 8);
    var recipSel =
      '<div class="lhp-recip-picker doc-recip-picker" data-recip-id="' + uid + '" style="position:relative">' +
      '<button type="button" class="form-select form-select-sm text-start lhp-recip-btn" data-recip-id="' + uid + '" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' +
      '<span class="lhp-recip-btn-label">' + esc(recipLabel(saved) || "Select recipients") + '</span></button>' +
      '<div class="lhp-recip-panel" data-recip-id="' + uid + '" style="display:none;position:fixed;z-index:10050;background:#fff;border:1px solid var(--lhp-primary);border-top:none;border-radius:0 0 8px 8px;box-shadow:0 6px 16px rgba(0,0,0,.18);max-height:240px;overflow-y:auto;">' +
      buildRecipChecksHtml(names, saved) + '</div>' +
      '<input type="hidden" class="lhp-recip-value" data-field="recipient" value="' + esc(saved.join(", ")) + '">' +
      '</div>';
    var ownerSel = hideOwner ? "" : '<div class="lhp-docgrp-col"><select class="form-select form-select-sm doc-grp-owner">' +
      ownerOpts.map(function (o) { return '<option value="' + esc(o[0]) + '"' + ((g.owner || "") === o[0] ? " selected" : "") + ">" + esc(o[1]) + "</option>"; }).join("") + "</select></div>";
    var chips = files.map(function (d) { return docChipHtml(d, hideOwner, rid); }).join("");
    var msgBox = hideOwner ? '<div class="lhp-docgrp-msgwrap">' +
      '<textarea class="form-control lhp-docgrp-msg" rows="1" aria-label="Your message (optional)" placeholder="Write your message here (optional)">' + esc(g.message || "") + '</textarea></div>' : "";
    var rowId = g.row || ("row-" + Math.random().toString(36).slice(2, 10));
    return '<div class="lhp-docgrp' + (hideOwner ? " no-owner" : "") + '" data-row="' + esc(rowId) + '">' +
      '<div class="lhp-docgrp-bar">' +
      '<div class="lhp-docgrp-drop" role="button" tabindex="0" aria-label="Add files to this row"><i class="bi bi-cloud-arrow-up-fill"></i><span>Add files</span>' +
      '<input type="file" class="lhp-docgrp-input" multiple accept="' + DOC_ACCEPT + '" style="display:none"></div>' +
      '<div class="lhp-docgrp-col">' + recipSel + '</div>' + ownerSel + msgBox +
      '<button type="button" class="lhp-docgrp-del" title="Remove this row" aria-label="Remove this row"><i class="bi bi-trash3"></i></button>' +
      '</div>' +
      '<div class="lhp-docgrp-files">' + (chips || '<span class="lhp-docgrp-empty"><i class="bi bi-info-circle me-1"></i>No files yet. Click <strong>Add files</strong> or drop them here.</span>') + '</div>' +
      '</div>';
  }

  function renderDocsEditable(docs, hideOwner, keepExtras, lettersRows) {
    var listId = hideOwner ? "let-docs-list" : "sec-docs-list";
    if (keepExtras && !hideOwner) captureDocGroupExtras(listId); else docGroupExtras[listId] = [];
    docs = docs || [];
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    var seen = {};
    var benefNames = currentBeneficiaries.map(function (b) { return b.full_name || ""; }).filter(function (n) {
      if (!n || seen[n.toLowerCase()]) return false; seen[n.toLowerCase()] = true; return true;
    });
    var ol = getOwnerLabels();
    var ownerOpts = [["", "Who is it from?"], ["owner1", ol.o1]];
    if (!_noOwner2) ownerOpts.push(["owner2", ol.o2], ["both", ol.both]);
    if (hideOwner) {
      // Letters: each row = recipient + message + files
      var rows = [];
      if (keepExtras) {
        lhpSyncDocGroups();
        $("#" + listId + " .lhp-docgrp").each(function () {
          rows.push({ recipient: $(this).find(".lhp-docgrp-bar .lhp-recip-value").val() || "", content: $(this).find(".lhp-docgrp-msg").val() || "", row: $(this).attr("data-row") || "" });
        });
      } else {
        rows = (lettersRows || []).map(function (r) { return { recipient: r.recipient || "", content: r.content || "", row: r.row || "" }; });
      }
      var lgroups = rows.map(function (r) { return { recipient: r.recipient, owner: "", message: r.content, files: [], row: r.row || ("row-" + Math.random().toString(36).slice(2, 10)) }; });
      docs.forEach(function (d) {
        // A file belongs to the row it was added to (its row id). Older files without a row id go to the first row with the same recipient.
        var g = d.row ? lgroups.filter(function (x) { return x.row === d.row; })[0] : lgroups.filter(function (x) { return x.recipient === (d.recipient || ""); })[0];
        if (!g) { g = { recipient: d.recipient || "", owner: "", message: "", files: [], row: d.row || "" }; lgroups.push(g); }
        g.files.push(d);
      });
      if (!lgroups.length) lgroups.push({ recipient: "", owner: "", message: "", files: [] });
      var lhead = '<div class="lhp-docgrp-head no-owner" aria-hidden="true"><span><i class="bi bi-cloud-arrow-up-fill"></i>Files</span><span><i class="bi bi-person-check"></i>Who should receive them</span><span><i class="bi bi-chat-heart"></i>Your message (optional)</span><span></span></div>';
      return lhead + lgroups.map(function (g) { return docGroupHtml(g, g.files, true, rid, benefNames, ownerOpts); }).join("");
    }
    var order = [], map = {};
    docs.forEach(function (d) {
      var key = (d.recipient || "") + "|" + (hideOwner ? "" : (d.owner || ""));
      if (!map[key]) { map[key] = { recipient: d.recipient || "", owner: hideOwner ? "" : (d.owner || ""), files: [] }; order.push(key); }
      map[key].files.push(d);
    });
    (docGroupExtras[listId] || []).forEach(function (x) {
      var key = (x.recipient || "") + "|" + (hideOwner ? "" : (x.owner || ""));
      if (!map[key]) { map[key] = { recipient: x.recipient || "", owner: hideOwner ? "" : (x.owner || ""), files: [] }; order.push(key); }
    });
    if (!order.length) { map["|"] = { recipient: "", owner: "", files: [] }; order.push("|"); }
    var head = '<div class="lhp-docgrp-head' + (hideOwner ? " no-owner" : "") + '" aria-hidden="true">' +
      '<span><i class="bi bi-cloud-arrow-up-fill"></i>Files</span>' +
      '<span><i class="bi bi-person-check"></i>Who should receive them</span>' +
      (hideOwner ? "" : '<span><i class="bi bi-person-badge"></i>Who they are from</span>') + '<span></span></div>';
    return head + order.map(function (k) {
      return docGroupHtml(map[k], map[k].files, hideOwner, rid, benefNames, ownerOpts);
    }).join("");
  }

  function newEmptyGroupHtml(listId) {
    var hideOwner = listId === "let-docs-list";
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    var seen = {};
    var benefNames = currentBeneficiaries.map(function (b) { return b.full_name || ""; }).filter(function (n) {
      if (!n || seen[n.toLowerCase()]) return false; seen[n.toLowerCase()] = true; return true;
    });
    var ol = getOwnerLabels();
    var ownerOpts = [["", "Who is it from?"], ["owner1", ol.o1]];
    if (!_noOwner2) ownerOpts.push(["owner2", ol.o2], ["both", ol.both]);
    return docGroupHtml({ recipient: "", owner: "", message: "" }, [], hideOwner, rid, benefNames, ownerOpts);
  }

  /* Click a thumbnail: it opens big in a popup (image, PDF, video); other types offer Download */
  function lhpViewer(o) {
    var old = document.getElementById("lhp-viewer-wrap");
    if (old && old.parentNode) old.parentNode.removeChild(old);
    var t = o.type || "";
    var body;
    if (t.indexOf("image") === 0) body = '<img src="' + esc(o.url) + '" alt="' + esc(o.name) + '">';
    else if (t.indexOf("pdf") > -1 || t === "text/plain") body = '<iframe src="' + esc(o.url) + '" title="' + esc(o.name) + '"></iframe>';
    else if (t.indexOf("video") === 0) body = '<video controls src="' + esc(o.url) + '"></video>';
    else body = '<div class="lhp-viewer-none"><i class="bi bi-file-earmark-text-fill"></i><p>This type of file cannot be shown here.</p><a class="lhp-viewer-btn lhp-viewer-primary" href="' + esc(o.dl) + '" download><i class="bi bi-download"></i>Download to open it</a></div>';
    var wrap = document.createElement("div");
    wrap.id = "lhp-viewer-wrap";
    wrap.className = "lhp-viewer-wrap";
    wrap.setAttribute("role", "dialog");
    wrap.setAttribute("aria-modal", "true");
    wrap.innerHTML = '<div class="lhp-viewer"><div class="lhp-viewer-bar"><span class="lhp-viewer-title">' + esc(o.name) + '</span>' +
      '<a class="lhp-viewer-btn" href="' + esc(o.dl) + '" download><i class="bi bi-download"></i>Download</a>' +
      '<button type="button" class="lhp-viewer-btn lhp-viewer-close"><i class="bi bi-x-lg"></i>Close</button></div>' +
      '<div class="lhp-viewer-body">' + body + '</div></div>';
    wrap.addEventListener("focusin", function (ev) { ev.stopPropagation(); });
    document.body.appendChild(wrap);
    function close() { document.removeEventListener("keydown", onKey, true); if (wrap.parentNode) wrap.parentNode.removeChild(wrap); }
    function onKey(e) { if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); close(); } }
    document.addEventListener("keydown", onKey, true);
    wrap.addEventListener("click", function (e) { if (e.target === wrap) close(); });
    wrap.querySelector(".lhp-viewer-close").addEventListener("click", close);
    wrap.querySelector(".lhp-viewer-close").focus();
  }
  $(document).on("click", ".lhp-tile-view", function (e) {
    e.preventDefault();
    lhpViewer({ url: $(this).attr("data-url"), dl: $(this).attr("data-dl"), name: $(this).attr("data-name"), type: $(this).attr("data-type") });
  });

  function lhpRerenderDocLists() {
    var merged = myData.docs || [];
    if ($("#sec-docs-list").length) {
      $("#sec-docs-list").html(renderDocsEditable(merged.filter(function (d) { return d._section !== "letters" && d._section !== "personal_items"; }), false, true));
    }
    if ($("#let-docs-list").length) {
      $("#let-docs-list").html(renderDocsEditable(merged.filter(function (d) { return d._section === "letters"; }), true, true));
    }
    renderSectionCards(myData);
  }

  // Delete a whole row: its files (on the server) and its message
  function lhpDeleteGroup($g) {
    lhpSyncDocGroups();
    var rowsBefore = lhpChipRows();
    var listId = $g.parent().attr("id");
    var rid = parseInt($("#lhp-my-record-id").val()) || 0;
    var ids = $g.find(".lhp-chip").map(function () { return $(this).attr("data-att"); }).get();
    var onlyOne = $g.parent().find(".lhp-docgrp").length <= 1;
    if (onlyOne) $g.replaceWith(newEmptyGroupHtml(listId)); else $g.remove();
    function finish(docs) {
      if (docs) {
        itemUploadsUnsaved = itemUploadsUnsaved.filter(function (x) { return docs.some(function (d) { return String(d.id) === x; }); });
        var curRecip = {}, curOwner = {};
        $(".lhp-recip-value[data-doc-id]").each(function () { curRecip[$(this).data("doc-id")] = $(this).val(); });
        $(".doc-owner-sel").each(function () { curOwner[$(this).data("doc-id")] = $(this).val(); });
        var chipRows3 = rowsBefore;
        myData.docs = (docs || []).map(function (d) {
          var patch = {};
          if (chipRows3[String(d.id)]) patch.row = chipRows3[String(d.id)];
          if (curRecip[d.id]) patch.recipient = curRecip[d.id];
          if (curOwner[d.id]) patch.owner = curOwner[d.id];
          return Object.keys(patch).length ? Object.assign({}, d, patch) : d;
        });
      }
      lhpRerenderDocLists();
      toast(listId === "let-docs-list" ? "Row deleted. Click Save Changes to finish." : "Row deleted.", "info");
    }
    function next(i, last) {
      if (i >= ids.length) { finish(last); return; }
      ajax("lhp_delete_file", { record_id: rid, attachment_id: ids[i] }, function (docs) { next(i + 1, docs); }, function (m) { toast(m || "Could not delete a file.", "error"); finish(last); });
    }
    if (ids.length) next(0, null); else finish(null);
  }

  $(document).on("change", ".doc-grp-owner", lhpSyncDocGroups);
  $(document).on("click", ".lhp-docgrp-add", function () {
    var listId = $(this).attr("data-list");
    $("#" + listId).append(newEmptyGroupHtml(listId));
    var $last = $("#" + listId + " .lhp-docgrp").last();
    try { $last[0].scrollIntoView({ block: "nearest", behavior: "smooth" }); } catch (e) {}
  });
  $(document).on("click", ".lhp-docgrp-del", function () {
    var $g = $(this).closest(".lhp-docgrp");
    var listId = $g.parent().attr("id");
    var isLetters = listId === "let-docs-list";
    var nFiles = $g.find(".lhp-chip").length;
    var hasMsg = isLetters && ($g.find(".lhp-docgrp-msg").val() || "").trim() !== "";
    var hasRecip = ($g.find(".lhp-docgrp-bar .lhp-recip-value").val() || "") !== "";
    var onlyOne = $g.parent().find(".lhp-docgrp").length <= 1;
    if (!nFiles && !hasMsg && !hasRecip && onlyOne) {
      lhpDialog({
        id: "lhp-empty-row-wrap", tone: "info", icon: "bi-info-circle-fill", title: "This row is empty",
        message: "There is nothing to delete here. Fill it in, or use the Add button to make more rows.",
        buttons: [{ kind: "primary", icon: "bi-check-lg", label: "OK" }]
      });
      return;
    }
    if (!nFiles && !hasMsg) { if (onlyOne) $g.replaceWith(newEmptyGroupHtml(listId)); else $g.remove(); return; }
    var parts = [];
    if (nFiles) parts.push(nFiles + (nFiles === 1 ? " file" : " files"));
    if (hasMsg) parts.push("the message");
    lhpDialog({
      id: "lhp-del-row-wrap", tone: "danger", icon: "bi-trash3-fill", title: onlyOne ? "Clear this whole row?" : "Delete this whole row?",
      message: "This will erase " + parts.join(" and ") + " in this row. This cannot be undone.",
      buttons: [
        { kind: "ghost", icon: "bi-arrow-left-circle", label: "No, keep it" },
        { kind: "danger", icon: "bi-trash3-fill", label: onlyOne ? "Yes, clear it" : "Yes, delete row", onClick: function () { lhpDeleteGroup($g); } }
      ]
    });
  });

  function doCreateUser(nf, ef, rf, ff, phf, errf, $btn, modalId, successSel) {
    $(errf).addClass("d-none").text("");
    var name = $(nf).val().trim(),
      email = $(ef).val().trim(),
      role = $(rf).val();
    if (!name || !email || !role) {
      $(errf).text("Name, email and role are required.").removeClass("d-none");
      return;
    }
    if (!isEmail(email)) {
      $(errf).text("Please enter a valid email.").removeClass("d-none");
      return;
    }
    btnLoad($btn, true);
    ajax(
      "lhp_admin_create_user",
      {
        name: name,
        email: email,
        role: role,
        firm_name: $(ff).val().trim(),
        phone: $(phf).val().trim(),
      },
      function () {
        btnLoad($btn, false);
        toast("User created and invite sent.");
        if (successSel)
          $(successSel)
            .text("User created. Invite sent to " + esc(email) + ".")
            .removeClass("d-none");
        $(nf).val("");
        $(ef).val("");
        $(ff).val("");
        $(phf).val("");
        if (modalId) hideModal(modalId);
        loadAdminStats();
      },
      function (m) {
        btnLoad($btn, false);
        $(errf).text(m).removeClass("d-none");
      },
    );
  }

  /* ═══════════════════════════════════════════════════════
     CLIENT MANAGEMENT (Planner)
  ═══════════════════════════════════════════════════════ */
  var allClients = [],
    currentClientId = 0;

  function loadClients() {
    $("#clients-tbody").html(
      '<tr><td colspan="7" class="text-center py-5 text-muted">' +
        '<span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading clients…' +
        "</td></tr>",
    );
    $("#clients-empty").hide();

    ajax(
      "lhp_get_clients",
      {},
      function (clients) {
        allClients = clients;
        var totalRec = clients.reduce(function (s, c) {
          return s + (c.record_count || 0);
        }, 0);
        $("#stat-clients").text(clients.length);
        $("#stat-total-records").text(totalRec);
        $("#clients-count").text(clients.length);

        if (!clients.length) {
          // Clear spinner, show empty state
          $("#clients-tbody").html(
            '<tr><td colspan="7" class="text-center py-5">' +
              '<div class="lhp-tab-empty" style="display:block;padding:40px 20px">' +
              '<i class="bi bi-people fs-1 text-primary opacity-25 d-block mb-3"></i>' +
              "<h5>No Clients Yet</h5>" +
              '<p class="text-muted mb-3">Add your first client to start managing Family Lighthouse records.</p>' +
              '<button class="btn lhp-btn-primary-solid" id="lhp-add-client-inline">' +
              '<i class="bi bi-person-plus-fill me-2"></i>Add First Client</button>' +
              "</div></td></tr>",
          );
          return;
        }
        filterClientTable("");
      },
      function (m) {
        $("#clients-tbody").html(
          '<tr><td colspan="7" class="text-center py-4 text-danger">' +
            '<i class="bi bi-exclamation-triangle me-2"></i>' +
            esc(m) +
            "</td></tr>",
        );
        toast(m, "error");
      },
    );
  }

  function filterClientTable(q) {
    var filtered = q
      ? allClients.filter(function (c) {
          return (
            (c.name || "").toLowerCase().includes(q) ||
            (c.email || "").toLowerCase().includes(q)
          );
        })
      : allClients;

    if (!filtered.length) {
      $("#clients-tbody").html(
        '<tr><td colspan="7" class="text-center py-3 text-muted">No clients match your search.</td></tr>',
      );
      return;
    }
    $("#clients-tbody").html(
      filtered
        .map(function (c) {
          return (
            "<tr>" +
            '<td><div class="d-flex align-items-center gap-2">' +
            '<div class="lhp-avatar-sm">' +
            esc(c.name.charAt(0).toUpperCase()) +
            "</div>" +
            "<strong>" +
            esc(c.name) +
            "</strong></div></td>" +
            '<td class="small text-muted">' +
            (c.email
              ? '<a href="mailto:' + esc(c.email) + '">' + esc(c.email) + "</a>"
              : "—") +
            "</td>" +
            '<td class="small text-muted">' +
            (esc(c.phone) || "—") +
            "</td>" +
            '<td><span class="badge bg-light text-dark border">' +
            c.record_count +
            " record" +
            (c.record_count !== 1 ? "s" : "") +
            "</span></td>" +
            '<td class="small text-muted">' +
            esc(c.created) +
            "</td>" +
            '<td><div class="d-flex gap-1">' +
            '<button class="btn btn-sm lhp-btn-outline-primary lhp-view-client-records" data-id="' +
            c.id +
            '" data-name="' +
            esc(c.name) +
            '" title="View Records"><i class="bi bi-folder2-open me-1"></i>Records</button>' +
            '<button class="btn btn-sm btn-outline-secondary lhp-edit-client" data-id="' +
            c.id +
            '" title="Edit"><i class="bi bi-pencil"></i></button>' +
            '<button class="btn btn-sm btn-outline-danger lhp-delete-client" data-id="' +
            c.id +
            '" data-name="' +
            esc(c.name) +
            '" title="Delete"><i class="bi bi-trash"></i></button>' +
            "</div></td></tr>"
          );
        })
        .join(""),
    );
  }

  function openClientDetail(clientId, clientName) {
    currentClientId = clientId;
    $("#current-client-id").val(clientId);
    $("#client-detail-name").text(clientName);

    var client =
      allClients.find(function (c) {
        return c.id === clientId;
      }) || {};
    var meta = [client.email, client.phone]
      .filter(Boolean)
      .join(" · ");
    $("#client-detail-meta").text(meta);

    // Highlight the active row
    $("#clients-tbody tr").removeClass("lhp-row-active");
    $("#clients-tbody tr")
      .filter(function () {
        return $(this).find(".lhp-view-client-records").data("id") === clientId;
      })
      .addClass("lhp-row-active");

    // Show detail panel below table
    $("#client-detail-panel").slideDown(200);
    loadClientRecords(clientId);
  }

  function loadClientRecords(clientId) {
    var $body = $("#client-records-body");
    $body.html(
      '<tr><td colspan="6" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</td></tr>',
    );
    ajax(
      "lhp_get_client_records",
      { client_id: clientId },
      function (records) {
        if (!records.length) {
          $body.html(
            '<tr><td colspan="6" class="text-center py-5 text-muted">No records yet. <button class="btn btn-link p-0 lhp-add-record-for-client-inline">Add the first Family Lighthouse.</button></td></tr>',
          );
          return;
        }
        $body.html(
          records
            .map(function (r) {
              var badge =
                r.status === "complete"
                  ? '<span class="lhp-badge-complete"><i class="bi bi-check-circle me-1"></i>Complete</span>'
                  : '<span class="lhp-badge-draft"><i class="bi bi-clock me-1"></i>In Progress</span>';
              return (
                "<tr>" +
                "<td><strong>" +
                esc(r.subject_name || "(No name yet)") +
                "</strong></td>" +
                '<td class="text-muted small">' +
                (r.subject_dob || "—") +
                "</td>" +
                '<td><div class="lhp-progress-wrap"><div class="lhp-prog"><div class="lhp-prog-fill" style="width:' +
                r.completion +
                '%"></div></div><span class="lhp-prog-pct">' +
                r.completion +
                "%</span></div></td>" +
                "<td>" +
                badge +
                "</td>" +
                '<td class="text-muted small">' +
                esc(r.created) +
                "</td>" +
                '<td><div class="d-flex gap-2">' +
                '<button class="btn btn-sm btn-outline-secondary lhp-view-btn" data-id="' +
                r.id +
                '"><i class="bi bi-eye me-1"></i>View</button>' +
                '<button class="btn btn-sm lhp-btn-outline-primary lhp-edit-btn" data-id="' +
                r.id +
                '"><i class="bi bi-pencil-square me-1"></i>Edit</button>' +
                '<button class="btn btn-sm btn-outline-danger lhp-delete-btn" data-id="' +
                r.id +
                '"><i class="bi bi-trash"></i></button>' +
                "</div></td></tr>"
              );
            })
            .join(""),
        );
      },
      function (m) {
        toast(m, "error");
      },
    );
  }

  /* ── Client modal ─────────────────────────────────────── */
  function openClientModal(clientId) {
    var el = document.getElementById("lhp-client-modal");
    if (!el) {
      toast("Could not open the form. Please refresh.", "error");
      return;
    }
    $("#edit-client-id").val(clientId || 0);
    $("#client-modal-title").html(
      clientId
        ? '<i class="bi bi-pencil-square me-2"></i>Edit Client'
        : '<i class="bi bi-person-plus me-2"></i>Add Client',
    );
    $("#cm-name,#cm-email,#cm-phone,#cm-notes").val("");
    $("#client-modal-error").addClass("d-none").text("");
    if (clientId) {
      var c =
        allClients.find(function (x) {
          return x.id === clientId;
        }) || {};
      $("#cm-name").val(c.name || "");
      $("#cm-email").val(c.email || "");
      $("#cm-phone").val(c.phone || "");
    }
    showModal("lhp-client-modal");
  }

  /* ═══════════════════════════════════════════════════════
     DELEGATED ACCESS UI (inside form modal step 6)
  ═══════════════════════════════════════════════════════ */
  var delegatedEntries = []; // in-memory for the current open record

  function initDelegatedStep() {
    // Condition type change
    $(document).on("change", "#del-condition-type", function () {
      var v = $(this).val();
      $(".del-date-row").toggle(v === "date");
      $(".del-event-row").toggle(v === "manual");
    });
    // Show add form
    $(document).on("click", "#lhp-add-delegated", function () {
      $("#del-add-form").show();
      $("#del-name,#del-email,#del-condition-event").val("");
      $("#del-condition-date").val("");
      $("#del-condition-type").val("immediate").trigger("change");
      $("#del-error").addClass("d-none");
    });
    $(document).on("click", "#del-cancel-btn", function () {
      $("#del-add-form").hide();
    });
    // Save delegated entry
    $(document).on("click", "#del-save-btn", function () {
      var $btn = $(this);
      var name = $("#del-name").val().trim();
      var email = $("#del-email").val().trim();
      var rel = $("#del-relationship").val();
      var cond = $("#del-condition-type").val();
      var cdate = $("#del-condition-date").val();
      var cevent = $("#del-condition-event").val().trim();
      var rid = parseInt($("#lhp-record-id").val()) || 0;
      $("#del-error").addClass("d-none");
      if (!name || !email) {
        $("#del-error")
          .text("Name and email are required.")
          .removeClass("d-none");
        return;
      }
      if (!isEmail(email)) {
        $("#del-error")
          .text("Please enter a valid email.")
          .removeClass("d-none");
        return;
      }

      btnLoad($btn, true);
      var payload = {
        record_id: rid,
        name: name,
        email: email,
        relationship: rel,
        condition_type: cond,
        condition_date: cdate,
        condition_event: cevent,
      };
      if (rid) {
        // Save to server immediately if record exists
        ajax(
          "lhp_save_delegated_user",
          payload,
          function (data) {
            btnLoad($btn, false);
            delegatedEntries.push(data.entry);
            renderDelegatedList();
            $("#del-add-form").hide();
            toast("Access granted to " + esc(name) + ".");
          },
          function (m) {
            btnLoad($btn, false);
            $("#del-error").text(m).removeClass("d-none");
          },
        );
      } else {
        // Buffer until record is created
        delegatedEntries.push({
          id: "temp_" + Date.now(),
          name: name,
          email: email,
          relationship: rel,
          condition_type: cond,
          condition_date: cdate,
          condition_event: cevent,
          status: cond === "immediate" ? "active" : "pending",
        });
        btnLoad($btn, false);
        renderDelegatedList();
        $("#del-add-form").hide();
        toast("Added. Save the record to confirm.");
      }
    });
    // Remove entry
    $(document).on("click", ".del-remove-btn", function () {
      var id = $(this).data("id");
      var rid = parseInt($("#lhp-record-id").val()) || 0;
      if (rid && !String(id).startsWith("temp_")) {
        ajax(
          "lhp_remove_delegated_user",
          { record_id: rid, entry_id: id },
          function () {
            delegatedEntries = delegatedEntries.filter(function (d) {
              return d.id !== id;
            });
            renderDelegatedList();
            toast("Access revoked.", "info");
          },
        );
      } else {
        delegatedEntries = delegatedEntries.filter(function (d) {
          return d.id !== id;
        });
        renderDelegatedList();
      }
    });
    // Shared helper — open death verify modal for either delegated or access_person entry
    function openDeathVerifyModal(entryId, recordId, entryType) {
      $("#dv-entry-id").val(entryId);
      $("#dv-entry-type").val(entryType || "delegated");
      $("#dv-record-id-dv").val(recordId);
      $("#dv-file-input").val("").data("file", null);
      $("#dv-file-preview").addClass("d-none");
      $("#dv-file-error").addClass("d-none");
      $("#dv-notes").val("");
      showModal("lhp-death-verify-modal");
    }

    // Activate access — delegated users (Step 6)
    $(document).on("click", ".del-activate-btn", function () {
      var id = $(this).data("id");
      var rid = parseInt($("#lhp-record-id").val()) || 0;
      if (!rid) { toast("Save the record first.", "info"); return; }
      openDeathVerifyModal(id, rid, "delegated");
    });

    // Approve pending_review access
    $(document).on("click", ".acc-approve-btn", function () {
      var id   = $(this).data("id");
      var rid  = parseInt($(this).data("rid")) || 0;
      var name = $(this).data("name") || "this person";
      lhpConfirm({ id: "lhp-approve-wrap", tone: "info", icon: "bi-person-check-fill", title: "Approve access?",
        message: "Approve access for " + name + "? They will be able to view the Family Lighthouse immediately.",
        noLabel: "No, not now", yesLabel: "Yes, approve", yesKind: "primary", yesIcon: "bi-check-circle-fill" }, function () {
        ajax("lhp_approve_access_person", { record_id: rid, entry_id: id },
          function () {
            toast(name + "'s access approved. They can now view the Family Lighthouse.", "success");
            ajax("lhp_get_record", { record_id: rid }, function(data) {
              renderPendingAccessPanel(data.access_people || [], rid);
            });
          },
          function (m) { toast(m, "error"); }
        );
      });
    });

    // Reject self-activated access
    $(document).on("click", ".acc-reject-btn", function () {
      var id   = $(this).data("id");
      var rid  = parseInt($(this).data("rid")) || 0;
      var name = $(this).data("name") || "this person";
      var reason = prompt("Reject access for " + name + "?\n\nOptional — enter reason (will be emailed to them):");
      if (reason === null) return; // cancelled
      ajax("lhp_reject_access_person", { record_id: rid, entry_id: id, reason: reason },
        function () {
          toast(name + "'s access rejected and they have been notified.", "info");
          // Refresh panel
          ajax("lhp_get_record", { record_id: rid }, function(data) {
            renderPendingAccessPanel(data.access_people || [], rid);
          });
        },
        function (m) { toast(m, "error"); }
      );
    });

    // Activate access — access people (section modal)
    $(document).on("click", ".acc-activate-btn", function () {
      var id = $(this).data("id");
      var rid = parseInt($(this).data("rid")) || 0;
      if (!rid) { toast("Record ID not found.", "error"); return; }
      openDeathVerifyModal(id, rid, "access_person");
    });

    // Death verify modal — browse + drag & drop
    $(document).on("click", "#dv-drop-zone", function (e) {
      if ($(e.target).is("#dv-file-input") || $(e.target).is("#dv-browse-trigger") || $(e.target).closest("#dv-browse-trigger").length) return;
      document.getElementById("dv-file-input").click();
    });
    $(document).on("click", "#dv-browse-trigger", function (e) {
      e.stopPropagation();
      document.getElementById("dv-file-input").click();
    });
    function dvHandleFile(f) {
      if (!f) return;
      var allowed = ["application/pdf","image/jpeg","image/jpg","image/png"];
      if (allowed.indexOf(f.type) === -1) { toast("Only PDF, JPG or PNG accepted.", "error"); return; }
      if (f.size > 10 * 1024 * 1024) { toast("File must be under 10 MB.", "error"); return; }
      $("#dv-file-input").data("file", f);
      $("#dv-file-name").text(f.name);
      $("#dv-file-preview").removeClass("d-none");
      $("#dv-file-error").addClass("d-none");
      $("#dv-drop-zone").removeClass("lhp-drop-hover");
    }
    $(document).on("change", "#dv-file-input", function () { dvHandleFile(this.files[0]); });
    $(document).on("dragover dragenter", "#dv-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation(); $(this).addClass("lhp-drop-hover");
    });
    $(document).on("dragleave dragend", "#dv-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation(); $(this).removeClass("lhp-drop-hover");
    });
    $(document).on("drop", "#dv-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation(); $(this).removeClass("lhp-drop-hover");
      var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
      if (files && files.length) dvHandleFile(files[0]);
    });
    $(document).on("click", "#dv-file-clear", function () {
      $("#dv-file-input").val("").data("file", null);
      $("#dv-file-preview").addClass("d-none");
    });

    // Death verify — confirm & activate (handles both delegated users and access people)
    $(document).on("click", "#dv-confirm-btn", function () {
      var $btn = $(this);
      var id        = $("#dv-entry-id").val();
      var entryType = $("#dv-entry-type").val() || "delegated";
      var rid       = parseInt($("#dv-record-id-dv").val()) || parseInt($("#lhp-record-id").val()) || 0;
      var file      = $("#dv-file-input").data("file");
      if (!file) { $("#dv-file-error").removeClass("d-none"); return; }
      btnLoad($btn, true);
      var fd = new FormData();
      fd.append("action", "lhp_upload_death_doc");
      fd.append("nonce", cfg.nonce);
      fd.append("record_id", rid);
      fd.append("entry_id", id);
      fd.append("notes", $("#dv-notes").val().trim());
      fd.append("file", file);
      $.ajax({ url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false })
        .done(function (r) {
          if (!r.success) { btnLoad($btn, false); toast(r.data || "Upload failed.", "error"); return; }
          var activateAction = entryType === "access_person"
            ? "lhp_activate_access_person"
            : "lhp_activate_delegated_access";
          ajax(activateAction, { record_id: rid, entry_id: id, doc_id: r.data.attachment_id },
            function () {
              if (entryType === "delegated") {
                var entry = delegatedEntries.find(function (d) { return d.id === id; });
                if (entry) { entry.status = "active"; entry.death_doc_id = r.data.attachment_id; entry.death_doc_name = r.data.file_name; }
                renderDelegatedList();
              } else {
                // Refresh the Access & Unlock section modal view
                if (myData && myData.access_people) {
                  var ap = myData.access_people.find(function(p){ return (p.id || '') === id; });
                  if (ap) { ap.status = "active"; ap.death_doc_id = r.data.attachment_id; ap.death_doc_name = r.data.file_name; }
                }
                $(".acc-activate-btn[data-id='" + id + "']").closest(".d-flex").remove();
              }
              hideModal("lhp-death-verify-modal");
              btnLoad($btn, false);
              toast("Access activated. Verification document saved.");
            },
            function (m) { btnLoad($btn, false); toast(m, "error"); }
          );
        })
        .fail(function () { btnLoad($btn, false); toast("Upload failed. Try again.", "error"); });
    });
  }

  function renderDelegatedList() {
    var $list = $("#delegated-list");
    if (!delegatedEntries.length) {
      $list.html(
        '<p class="text-muted small">No delegated users yet. Use the button below to add trusted people.</p>',
      );
      return;
    }
    var condIcons = {
      immediate: "bi-lightning-fill text-success",
      date: "bi-calendar-check text-warning",
      manual: "bi-hand-index-fill text-info",
    };
    var html = delegatedEntries
      .map(function (d) {
        var statusBadge =
          d.status === "active"
            ? '<span class="badge bg-success">Active</span>'
            : '<span class="badge bg-warning text-dark">Pending</span>';
        var condText =
          d.condition_type === "immediate"
            ? "Immediate access"
            : d.condition_type === "date"
              ? "From " + esc(d.condition_date)
              : "Manual activation — " + esc(d.condition_event || "event");
        var activateBtn =
          d.status !== "active" && d.condition_type === "manual"
            ? '<button class="btn btn-sm btn-outline-success del-activate-btn" data-id="' +
              d.id +
              '"><i class="bi bi-file-earmark-medical me-1"></i>Verify &amp; Activate</button>'
            : "";
        var deathDocBadge = d.death_doc_id
          ? '<div class="small mt-1 text-success"><i class="bi bi-patch-check-fill me-1"></i>Verified — <span class="text-muted">' + esc(d.death_doc_name || "document uploaded") + '</span></div>'
          : "";
        return (
          '<div class="lhp-delegated-item">' +
          '<div class="d-flex align-items-center gap-3">' +
          '<div class="lhp-avatar-sm-del">' +
          esc((d.user_name || d.name || "?").charAt(0).toUpperCase()) +
          "</div>" +
          '<div class="flex-grow-1">' +
          '<div class="fw-semibold">' +
          esc(d.user_name || d.name) +
          "</div>" +
          '<div class="text-muted small">' +
          esc(d.user_email || d.email) +
          (d.relationship ? " · " + esc(d.relationship) : "") +
          "</div>" +
          '<div class="small mt-1"><i class="bi ' +
          (condIcons[d.condition_type] || "bi-clock") +
          ' me-1"></i>' +
          condText +
          "</div>" +
          deathDocBadge +
          "</div>" +
          '<div class="d-flex gap-2 align-items-center">' +
          statusBadge +
          activateBtn +
          '<button class="btn btn-sm btn-outline-danger del-remove-btn" data-id="' +
          d.id +
          '"><i class="bi bi-x"></i></button>' +
          "</div>" +
          "</div>" +
          "</div>"
        );
      })
      .join("");
    $list.html(html);
  }

  function loadDelegatedForRecord(recordId) {
    if (!recordId) {
      delegatedEntries = [];
      renderDelegatedList();
      return;
    }
    ajax("lhp_get_delegated_users", { record_id: recordId }, function (data) {
      delegatedEntries = data;
      renderDelegatedList();
    });
  }

  /* ═══════════════════════════════════════════════════════
     PARENT: MULTIPLE RECORDS
  ═══════════════════════════════════════════════════════ */
  var _singleRecord = null; // cached after first load

  function initParentMultiRecords() {
    // Override "My Family Lighthouses" sidebar nav for single-record parents:
    // instead of switching to the empty list view, re-open the cached record.
    $(document).on("click", ".lhp-nav-item[data-view='my-records']", function (e) {
      if (_singleRecord) {
        e.stopImmediatePropagation();
        openMyRecord(_singleRecord.id, _singleRecord.title, _singleRecord.created);
        $(".lhp-nav-item").removeClass("active");
        $(this).addClass("active");
      }
      // If _singleRecord is null (multiple records), let the default handler run
    });

    // Immediately show record view with loading skeleton (or Billing, see initParentDashboard)
    if (lhpBillingFirst) showBilling(); else if (lhpFirstView) showFirstView(); else switchView("my-record");
    $("#lhp-sections-grid").html(
      '<div class="col-12 text-center py-5 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</div>'
    );
    loadMyRecords();
  }

  function loadMyRecords() {
    ajax(
      "lhp_get_my_records",
      {},
      function (records) {
        if (!records.length) {
          _singleRecord = null;
          if (lhpFirstView) { showFirstView(); lhpFirstView = ""; } else switchView("my-records");
          $("#my-records-grid").html(
            '<div class="col-12"><div class="lhp-empty-state"><i class="bi bi-house-heart"></i><h3>No Family Lighthouse Yet</h3><p class="text-muted">Your Family Lighthouse record will be created when a family member sets it up and adds you.</p></div></div>'
          );
          return;
        }
        if (records.length === 1) {
          var r = records[0];
          _singleRecord = { id: r.id, title: r.title, created: r.created };
          openMyRecord(r.id, r.title, r.created);
          return;
        }
        // Multiple records — show the list grid
        _singleRecord = null;
        if (lhpFirstView) { showFirstView(); lhpFirstView = ""; } else switchView("my-records");
        var $grid = $("#my-records-grid");
        var html = records
          .map(function (r) {
            return (
              '<div class="col-sm-6 col-lg-4">' +
              '<div class="lhp-record-card h-100">' +
              '<div class="lhp-record-card-head"><div class="flex-grow-1">' +
              '<div class="fw-bold">' + esc(r.title || "My Family Lighthouse") + "</div>" +
              (r.subject_name ? '<div class="text-muted small">' + esc(r.subject_name) + "</div>" : "") +
              '<div class="mt-1">' +
              (r.status === "complete"
                ? '<span class="lhp-badge-complete"><i class="bi bi-check-circle me-1"></i>Complete</span>'
                : '<span class="lhp-badge-draft"><i class="bi bi-clock me-1"></i>In Progress</span>') +
              "</div></div></div>" +
              '<div class="text-muted small mb-3"><i class="bi bi-calendar2-check-fill me-1" style="color:var(--lhp-primary)"></i>Created ' + esc(r.created) + "</div>" +
              '<button class="btn w-100 lhp-btn-primary-solid lhp-open-my-record" data-id="' + r.id + '" data-title="' + esc(r.title) + '" data-created="' + esc(r.created) + '">' +
              '<i class="bi bi-pencil-fill me-2"></i>Open My Family Lighthouse</button>' +
              "</div></div>"
            );
          })
          .join("");
        $grid.html('<div class="row g-3">' + html + "</div>");
      },
      function (m) {
        toast(m, "error");
      },
    );
  }

  function openMyRecord(id, title, created) {
    $("#lhp-my-record-id").val(id);
    $("#active-record-title").text(title || "My Family Lighthouse");
    if (created) {
      $("#active-record-created span").text("Created " + created);
      $("#active-record-created").css("display", "flex");
    } else {
      $("#active-record-created").hide();
    }
    if (lhpBillingFirst) { lhpBillingFirst = false; showBilling(); } else if (lhpFirstView) { showFirstView(); lhpFirstView = ""; } else switchView("my-record");
    loadMyRecord(id, function () {
      if (myData) {
        var o1First = (myData.owner_name || '').split(' ')[0];
        var o2Name  = myData.owner2_name || (myData.owner2 && myData.owner2.full_name) || '';
        var o2First = o2Name.split(' ')[0];
        var displayTitle = o1First ? lhTitleText(o1First, o2First) : (title || 'My Family Lighthouse');
        $("#active-record-title").text(displayTitle);
      }
    });
  }

  /* ═══════════════════════════════════════════════════════
     DELEGATED USER DASHBOARD
  ═══════════════════════════════════════════════════════ */
  function initDelegatedDashboard() {
    initSidebar();
    loadDelegatedRecords();
    loadDelegatedProfile();
    initWelcomeModal();
    initSelfActivation();
    $("#lhp-save-del-profile").on("click", function () {
      ajax(
        "lhp_save_profile",
        { name: $("#del-prof-name").val() },
        function () { toast("Profile saved."); },
        function (m) { toast(m, "error"); },
      );
    });

    // Change password — toggle form (same pattern as parent dashboard)
    $("#lhp-show-del-pass-form").on("click", function () {
      $("#del-pass-form").slideDown(180);
      $("#lhp-show-del-pass-form").hide();
      $("#del-pass-error,#del-pass-success").addClass("d-none");
    });
    $("#lhp-del-cancel-pass").on("click", function () {
      $("#del-pass-form").slideUp(180);
      $("#lhp-show-del-pass-form").show();
      $("#del-new-pass,#del-confirm-pass").val("");
      $("#del-pass-error,#del-pass-success").addClass("d-none");
    });
    $("#lhp-del-change-pass").on("click", function () {
      var $btn    = $(this);
      var pass    = $("#del-new-pass").val();
      var confirm = $("#del-confirm-pass").val();
      $("#del-pass-error").addClass("d-none");
      $("#del-pass-success").addClass("d-none");
      if (!pass) { $("#del-pass-error").text("Enter a new password.").removeClass("d-none"); return; }
      if (lhpPasswordProblem(pass)) { $("#del-pass-error").text(lhpPasswordProblem(pass)).removeClass("d-none"); return; }
      if (pass !== confirm) { $("#del-pass-error").text("Passwords do not match.").removeClass("d-none"); return; }
      btnLoad($btn, true);
      ajax("lhp_set_password", { password: pass }, function () {
        btnLoad($btn, false);
        $("#del-pass-success").text("Password updated successfully.").removeClass("d-none");
        $("#del-new-pass,#del-confirm-pass").val("");
      }, function (m) {
        btnLoad($btn, false);
        $("#del-pass-error").text(m).removeClass("d-none");
      });
    });

    // Delete account
    $("#lhp-del-account-btn").on("click", function () {
      $("#del-account-error").addClass("d-none");
      showModal("lhp-del-account-modal");
    });
    $("#lhp-confirm-del-account").on("click", function () {
      var $btn = $(this);
      btnLoad($btn, true);
      ajax("lhp_delegated_delete_account", {}, function () {
        btnLoad($btn, false);
        hideModal("lhp-del-account-modal");
        toast("Your account has been deleted. Redirecting…");
        setTimeout(function () { window.location.href = cfg.login_url || "/login"; }, 2000);
      }, function (m) {
        btnLoad($btn, false);
        $("#del-account-error").text(m).removeClass("d-none");
      });
    });
    $(document).on("click", ".lhp-view-delegated-record", function () {
      openRecordDetail(parseInt($(this).data("id")));
    });

    // Keyholder / shared person starts a Family Lighthouse of their own
    $(document).off("click.startown").on("click.startown", "#lhp-start-own", function (e) {
      e.preventDefault();
      lhpConfirm({ id: "lhp-start-own-wrap", tone: "warn", icon: "bi-plus-circle-fill", title: "Create your own Family Lighthouse?",
        message: "This gives you a Family Lighthouse of your own to fill in. You will still be able to open the ones shared with you, and the one you hold the key for.",
        noLabel: "Not now", yesLabel: "Yes, create it", yesIcon: "bi-plus-circle-fill" }, function () {
        ajax("lhp_start_own_lighthouse", {}, function (d) { window.location.href = d.redirect; }, function (m) { toast(m, "error"); });
      });
    });

    // Unlock all beneficiaries
    $(document).off("click.khopen").on("click.khopen", ".lhp-kh-open", function () {
      var $b = $(this);
      $("#lhp-kh-modal-title").text($b.data("owner"));
      $("#lhp-kh-modal-owner").text($b.data("owner"));
      $("#lhp-kh-modal-check").prop("checked", false);
      $("#lhp-kh-modal-error").addClass("d-none");
      $("#lhp-kh-modal-unlock").prop("disabled", true).data("id", $b.data("id"));
      showModal("lhp-kh-modal");
    });
    $(document).off("change.khchk").on("change.khchk", "#lhp-kh-modal-check", function () {
      $("#lhp-kh-modal-unlock").prop("disabled", !this.checked);
      $("#lhp-kh-modal-error").addClass("d-none");
    });
    $(document).off("click.khunlock").on("click.khunlock", "#lhp-kh-modal-unlock", function () {
      var $btn = $(this);
      if (!$("#lhp-kh-modal-check").is(":checked")) { $("#lhp-kh-modal-error").removeClass("d-none"); return; }
      btnLoad($btn, true);
      ajax("lhp_keyholder_activate", { record_id: $btn.data("id"), confirm: 1 }, function (d) {
        btnLoad($btn, false);
        hideModal("lhp-kh-modal");
        toast(d.already ? "It was already unlocked." : "Unlocked. " + (d.notified || 0) + " beneficiar" + (d.notified === 1 ? "y was" : "ies were") + " emailed an invitation.", "success");
        loadDelegatedRecords();
      }, function (m) { btnLoad($btn, false); toast(m, "error"); });
    });
    $(document).on("click", ".lhp-unlock-all-btn", function () {
      var $btn = $(this);
      var rid  = parseInt($btn.data("id")) || 0;
      lhpConfirm({ id: "lhp-unlock-all-wrap", tone: "warn", icon: "bi-unlock-fill", title: "Unlock for everyone?",
        message: "This will email every listed beneficiary to say the Family Lighthouse has been unlocked. Are you sure?",
        noLabel: "No, not yet", yesLabel: "Yes, unlock it", yesIcon: "bi-unlock-fill" }, function () {
      $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2"></span>Unlocking…');
      ajax("lhp_unlock_all_beneficiaries", { record_id: rid },
        function (d) {
          toast("Family Lighthouse unlocked. " + (d.notified || 0) + " beneficiar" + (d.notified === 1 ? "y" : "ies") + " notified by email.");
          loadDelegatedRecords();
        },
        function (m) {
          $btn.prop("disabled", false).html('<i class="bi bi-unlock-fill me-2"></i>Unlock for All Beneficiaries');
          toast(m, "error");
        }
      );
      });
    });
  }

  function initSelfActivation() {
    var saDocId = 0;

    // Open modal
    $(document).on("click", ".lhp-self-activate-btn", function () {
      var rid = $(this).data("rid");
      $("#sa-record-id").val(rid);
      saDocId = 0;
      $("#sa-file-input").val("").data("file", null);
      $("#sa-file-preview").addClass("d-none");
      $("#sa-file-error,#sa-step1-error,#sa-step2-error,#sa-declaration-error").addClass("d-none");
      $("#sa-declaration").prop("checked", false);
      $("#sa-notes").val("");
      $("#sa-otp-input").val("");
      $("#sa-step-1").show();
      $("#sa-step-2").hide();
      showModal("lhp-self-activate-modal");
    });

    // File browse — use native .click() to avoid jQuery bubble loop
    // (#sa-file-input is inside #sa-drop-zone; trigger() would bubble back up infinitely)
    $(document).on("click", "#sa-drop-zone", function (e) {
      if ($(e.target).is("#sa-file-input") || $(e.target).is("#sa-browse-trigger") || $(e.target).closest("#sa-browse-trigger").length) return;
      document.getElementById("sa-file-input").click();
    });
    $(document).on("click", "#sa-browse-trigger", function (e) {
      e.stopPropagation();
      document.getElementById("sa-file-input").click();
    });

    function saHandleFile(f) {
      if (!f) return;
      var allowed = ["application/pdf","image/jpeg","image/jpg","image/png"];
      if (allowed.indexOf(f.type) === -1) { toast("Only PDF, JPG or PNG accepted.", "error"); return; }
      if (f.size > 10 * 1024 * 1024) { toast("File must be under 10 MB.", "error"); return; }
      $("#sa-file-input").data("file", f);
      $("#sa-file-name").text(f.name);
      $("#sa-file-preview").removeClass("d-none");
      $("#sa-file-error").addClass("d-none");
      $("#sa-drop-zone").removeClass("lhp-drop-hover");
    }

    $(document).on("change", "#sa-file-input", function () {
      saHandleFile(this.files[0]);
    });

    // Drag & drop
    $(document).on("dragover dragenter", "#sa-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation();
      $(this).addClass("lhp-drop-hover");
    });
    $(document).on("dragleave dragend", "#sa-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation();
      $(this).removeClass("lhp-drop-hover");
    });
    $(document).on("drop", "#sa-drop-zone", function (e) {
      e.preventDefault(); e.stopPropagation();
      $(this).removeClass("lhp-drop-hover");
      var files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
      if (files && files.length) saHandleFile(files[0]);
    });

    $(document).on("click", "#sa-file-clear", function () {
      $("#sa-file-input").val("").data("file", null);
      $("#sa-file-preview").addClass("d-none");
    });

    // Step 1: upload doc + send OTP
    $(document).on("click", "#sa-upload-btn", function () {
      var $btn = $(this);
      var file = $("#sa-file-input").data("file");
      var rid  = parseInt($("#sa-record-id").val()) || 0;
      if (!file) { $("#sa-file-error").removeClass("d-none"); return; }
      if (!rid)  { toast("Record ID missing.", "error"); return; }
      if (!$("#sa-declaration").is(":checked")) {
        $("#sa-declaration-error").removeClass("d-none"); return;
      }
      $("#sa-declaration-error").addClass("d-none");
      $("#sa-step1-error").addClass("d-none");
      btnLoad($btn, true);
      var fd = new FormData();
      fd.append("action", "lhp_upload_death_doc");
      fd.append("nonce", cfg.nonce);
      fd.append("record_id", rid);
      fd.append("entry_id", "self");
      fd.append("notes", $("#sa-notes").val().trim());
      fd.append("file", file);
      $.ajax({ url: cfg.ajax_url, type: "POST", data: fd, processData: false, contentType: false })
        .done(function (r) {
          btnLoad($btn, false);
          if (!r.success) { $("#sa-step1-error").text(r.data || "Upload failed.").removeClass("d-none"); return; }
          saDocId = r.data.attachment_id;
          // Send OTP
          ajax("lhp_send_access_otp", { record_id: rid },
            function () {
              $("#sa-step-1").hide();
              $("#sa-step-2").show();
              $("#sa-otp-input").trigger("focus");
            },
            function (m) { $("#sa-step1-error").text(m).removeClass("d-none"); }
          );
        })
        .fail(function () { btnLoad($btn, false); $("#sa-step1-error").text("Upload failed. Try again.").removeClass("d-none"); });
    });

    // Resend OTP
    $(document).on("click", "#sa-resend-otp", function () {
      var rid = parseInt($("#sa-record-id").val()) || 0;
      ajax("lhp_send_access_otp", { record_id: rid },
        function () { toast("New code sent to your email.", "info"); },
        function (m) { toast(m, "error"); }
      );
    });

    // Step 2: verify OTP + activate
    $(document).on("click", "#sa-verify-btn", function () {
      var $btn = $(this);
      var otp = $("#sa-otp-input").val().trim();
      var rid = parseInt($("#sa-record-id").val()) || 0;
      if (!otp || otp.length < 6) { $("#sa-step2-error").text("Enter the 6-digit code from your email.").removeClass("d-none"); return; }
      $("#sa-step2-error").addClass("d-none");
      btnLoad($btn, true);
      ajax("lhp_verify_access_otp", { record_id: rid, otp: otp, doc_id: saDocId },
        function () {
          hideModal("lhp-self-activate-modal");
          btnLoad($btn, false);
          toast("Access activated! You can now view the Family Lighthouse.", "success");
          loadDelegatedRecords();
        },
        function (m) { btnLoad($btn, false); $("#sa-step2-error").text(m).removeClass("d-none"); }
      );
    });

    // OTP — allow only digits
    $(document).on("input", "#sa-otp-input", function () {
      this.value = this.value.replace(/[^0-9]/g, "").slice(0, 6);
    });

    // Declaration checkbox — JS visual fallback for browsers without :has()
    $(document).on("change", "#sa-declaration", function () {
      $("#sa-declaration-error").addClass("d-none");
    });
  }

  function renderKeyholderRecords(list) {
    var $box = $("#keyholder-records");
    if (!$box.length) return;
    if (!list.length) {
      $box.html('<div class="lhp-empty-state"><i class="bi bi-key"></i><h3>No Family Lighthouse</h3><p class="text-muted">You are not the Keyholder for any Family Lighthouse right now.</p></div>');
      return;
    }
    $box.html(list.map(function (r) {
      var opened = !!r.unlocked_at;
      return '<div class="lhp-kh-card">' +
        '<div class="lhp-kh-card-head mb-3">' +
        '<div class="lhp-kh-house"><i class="bi bi-house-heart-fill"></i></div>' +
        '<div class="flex-grow-1 min-w-0"><div class="lhp-kh-title">' + esc(r.title || r.subject_name) + "</div>" +
        '<div class="lhp-kh-owner">Owner: ' + esc(r.owner_name) + "</div></div>" +
        (opened ? '<span class="badge bg-success"><i class="bi bi-unlock-fill me-1"></i>Unlocked</span>' : '<span class="badge text-white" style="background:#6d28d9"><i class="bi bi-lock-fill me-1"></i>Locked</span>') +
        "</div>" +
        (opened
          ? '<p class="text-success mb-0"><i class="bi bi-check-circle-fill me-1"></i>Unlocked on ' + esc(String(r.unlocked_at).split(" ")[0]) +
            (r.unlocked_by ? " by " + esc(r.unlocked_by) : "") + ". The beneficiaries have view-only access.</p>"
          : '<button class="btn btn-lg lhp-btn-primary-solid fw-semibold lhp-kh-open" data-id="' + r.id + '" data-title="' + esc(r.title || r.subject_name) + '" data-owner="' + esc(r.owner_name || "the owner") + '">' +
            '<i class="bi bi-unlock-fill me-2"></i>Unlock for all beneficiaries</button>') +
        "</div>";
    }).join(""));
  }

  function loadDelegatedRecords() {
    var $grid = $("#delegated-records-grid");
    $grid.html(
      '<div class="col-12 text-center py-5 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</div>',
    );
    ajax(
      "lhp_get_my_delegated_records",
      {},
      function (allRecords) {
        renderKeyholderRecords(allRecords.filter(function (r) { return r.is_keyholder; }));
        var records = allRecords.filter(function (r) { return r.my_status !== 'keyholder'; });
        if (!records.length) {
          $grid.html(
            '<div class="col-12"><div class="lhp-empty-state"><i class="bi bi-folder-symlink"></i><h3>No Shared Records</h3><p class="text-muted">You have not been granted access to any Family Lighthouse records yet.</p></div></div>',
          );
          return;
        }
        var html = records
          .map(function (r) {
            var isKHOnly        = r.my_status === 'keyholder';
            var isPending       = r.my_status === 'pending';
            var isPendingReview = r.my_status === 'pending_review';
            var isActive        = !isPending && !isPendingReview && !isKHOnly;
            var isUnlockAll   = r.my_privilege === 'unlock_all';
            var isViewAnytime = r.my_privilege === 'view_anytime';
            var isUnlocked    = !!r.unlocked_at;

            var privBadge = isUnlockAll
              ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-unlock-fill me-1"></i>Can Unlock for All</span>'
              : isViewAnytime
                ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="bi bi-eye-fill me-1"></i>View Anytime</span>'
                : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle"><i class="bi bi-clock me-1"></i>After the owner passes</span>';

            var statusBadge = isKHOnly
              ? '<span class="badge text-white" style="background:#6d28d9"><i class="bi bi-key-fill me-1"></i>Keyholder</span>'
              : isPending
              ? '<span class="badge bg-warning text-dark"><i class="bi bi-key me-1"></i>Waiting for the Keyholder</span>'
              : isPendingReview
                ? '<span class="badge bg-info text-dark"><i class="bi bi-clock-history me-1"></i>Under Planner Review</span>'
                : '<span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1"></i>Access Active</span>';

            var actionBtn = isKHOnly ? '' : isPending
              ? '<div class="lhp-self-activate-wrap" data-rid="' + esc(String(r.id)) + '">' +
                '<p class="text-muted small mb-0"><i class="bi bi-key-fill me-1"></i>This Family Lighthouse opens for you when the owner\'s <strong>Keyholder</strong> activates it. You will get an email when that happens. You do not need to do anything now.</p>' +
                '</div>'
              : isPendingReview
                ? '<div class="alert alert-info py-2 px-3 small mb-0"><i class="bi bi-shield-check me-1"></i><strong>Document submitted.</strong> Awaiting review. You will be notified when access is approved.</div>'
                : '<button class="btn w-100 btn-outline-primary lhp-view-delegated-record mb-2" data-id="' + r.id + '">' +
                  '<i class="bi bi-eye me-2"></i>View Family Lighthouse</button>' +
                  (isUnlockAll
                    ? isUnlocked
                      ? '<div class="alert alert-success py-2 px-3 small mt-2 mb-0"><i class="bi bi-check-circle-fill me-1"></i><strong>Family Lighthouse unlocked.</strong> All beneficiaries have been notified by email.</div>'
                      : '<button class="btn w-100 btn-danger lhp-unlock-all-btn fw-semibold mt-2" data-id="' + r.id + '">' +
                        '<i class="bi bi-unlock-fill me-2"></i>Unlock for All Beneficiaries</button>'
                    : isViewAnytime
                      ? '<div class="alert alert-primary py-2 px-3 small mt-2 mb-0"><i class="bi bi-eye-fill me-1"></i>You have permanent view access to this  Family Lighthouse.</div>'
                      : '');
            return (
              '<div class="col-sm-6 col-lg-4">' +
              '<div class="lhp-record-card h-100' + ((isPending || isPendingReview) ? ' lhp-record-card-pending' : '') + '">' +
              '<div class="lhp-record-card-head">' +
              '<div class="lhp-section-icon-wrap" style="width:48px;height:48px;font-size:22px"><i class="bi bi-house-heart-fill"></i></div>' +
              '<div class="flex-grow-1">' +
              '<div class="fw-bold">' + esc(r.subject_name || r.title) + "</div>" +
              '<div class="text-muted small">Owner: ' + esc(r.owner_name) + "</div>" +
              "</div></div>" +
              '<div class="d-flex gap-2 mb-3 flex-wrap">' +
              statusBadge +
              (isKHOnly ? '' : privBadge) +
              (r.is_keyholder && !isKHOnly ? '<span class="badge text-white" style="background:#6d28d9"><i class="bi bi-key-fill me-1"></i>Keyholder</span>' : '') +
              (r.relationship ? '<span class="badge bg-light text-dark border">' + esc(r.relationship) + "</span>" : "") +
              "</div>" +
              (!isPending && !isKHOnly
                ? '<div class="lhp-progress-wrap mb-3"><div class="lhp-prog"><div class="lhp-prog-fill" style="width:' + r.completion + '%"></div></div><span class="lhp-prog-pct">' + r.completion + "%</span></div>"
                : "") +
              actionBtn +
              "</div></div>"
            );
          })
          .join("");
        $grid.html('<div class="row g-3">' + html + "</div>");
      },
      function (m) {
        toast(m, "error");
      },
    );
  }

  function loadDelegatedProfile() {
    ajax("lhp_get_profile", {}, function (d) {
      $("#del-prof-name").val(d.name);
      $("#del-prof-email").val(d.email);
    });
  }

  /* ═══════════════════════════════════════════════════════
     INIT
  ═══════════════════════════════════════════════════════ */
  // ── Listen for retry trigger from inline script ──
  $(document).on("lhp:retryinit", function () {
    if (!window._lhpBooted) jQuery(function () {});
  });

  $(function () {
    // ── Global error handler ─────────────────────────
    window.onerror = function (msg, src, line, col, err) {
      console.error("[LHP GLOBAL ERROR]", msg, "Line:" + line, err);
    };


    try {
      initFieldLimits();
      initPasswordToggles();
      // ── INIT per page ────────────────────────────────────
      if ($(".lhp-auth-split").length || $(".lhp-auth-form-inner").length) {
        initLogin();
        initForgotPassword();
        initResetPassword();
      }
      if ($("#lhp-register-panel").length || $(".lhp-auth-center-card").length) {
        initRegister();
      }
      if ($("#view-ep-profile").length || $("#view-clients").length) {
        initEPDashboard();
        var savedView = null;
        try { savedView = localStorage.getItem('lhp_active_view'); } catch(e) {}
        if (savedView && savedView !== 'ep-profile' && $("#view-" + savedView).length) {
          $(".lhp-nav-item").removeClass("active");
          $('.lhp-nav-item[data-view="' + savedView + '"]').addClass("active");
          switchView(savedView);
        }
      }
      if ($("#view-my-records").length) {
        initParentDashboard();
      }
      if ($("#view-overview").length) {
        initAdminDashboard();
      }
      if ($("#view-shared").length) {
        initDelegatedDashboard();
      }

      // ════════════════════════════════════════════════════
      // TOP-LEVEL DELEGATED HANDLERS
      // These are bound here — NOT inside init functions —
      // so they ALWAYS work regardless of any init errors.
      // ════════════════════════════════════════════════════

      // ── Optout toggle — JS fallback for browsers without :has() ──
      $(document).on("change", ".lhp-optout-chk", function () {
        $(this).closest(".lhp-optout").toggleClass("is-checked", this.checked);
        if ($(this).attr("data-optout") === "email") {
          var $em = $(this).closest("td,div").find('input[data-field="email"]').first();
          if (this.checked) { $em.val("").removeClass("is-invalid is-valid").prop("disabled", true).attr("placeholder", "No email. We will use the phone"); }
          else { $em.prop("disabled", false).attr("placeholder", "e.g. mary@email.com"); }
        }
      });

      // ── Add / Edit / Delete Client ─────────────────────
      $(document).on(
        "click",
        "#lhp-add-client, #lhp-add-client-empty, #lhp-add-client-inline",
        function (e) {
          e.stopPropagation();
          openClientModal(0);
        },
      );
      $(document).on(
        "click",
        ".lhp-edit-client, .lhp-edit-client-btn",
        function (e) {
          e.stopPropagation();
          openClientModal(parseInt($(this).data("id")) || 0);
        },
      );
      $(document).on("click", ".lhp-delete-client", function (e) {
        e.stopPropagation();
        $("#confirm-delete-id").val($(this).data("id"));
        $("#confirm-delete-type").val("client");
        $("#confirm-modal-msg").text(
          'Delete client "' +
            esc($(this).data("name")) +
            '"? All their records will also be deleted.',
        );
        showModal("lhp-confirm-modal");
      });

      // ── View Client Records (expand inline) ────────────
      $(document).on("click", ".lhp-view-client-records", function (e) {
        e.stopPropagation();
        openClientDetail(parseInt($(this).data("id")), $(this).data("name"));
      });
      $(document).on("click", ".lhp-close-detail", function () {
        $("#client-detail-panel").slideUp(180);
        $("#clients-tbody tr").removeClass("lhp-row-active");
        currentClientId = 0;
      });
      $(document).on("click", "#lhp-add-record-for-client", function () {
        openFormModal(0, currentClientId);
      });

      // ── All Records tab ─────────────────────────────────
      $(document).on(
        "click",
        "#lhp-add-record, #lhp-add-record-empty",
        function () {
          openFormModal(0, 0);
        },
      );
      $(document).on("click", ".lhp-view-btn", function () {
        openRecordDetail(parseInt($(this).data("id")));
      });
      $(document).on("click", ".lhp-edit-btn", function () {
        openFormModal(parseInt($(this).data("id")), 0);
      });
      $(document).on("click", ".lhp-resend-invite-btn", function () {
        var $btn = $(this);
        var token = $(this).data("token");
        $btn.prop("disabled", true).html('<i class="bi bi-hourglass-split me-1"></i>Sending…');
        ajax("lhp_resend_invite", { token: token }, function () {
          if ($.contains(document, $btn[0])) {
            $btn.html('<i class="bi bi-check-circle me-1"></i>Sent!');
            setTimeout(function () {
              if ($.contains(document, $btn[0])) {
                $btn.prop("disabled", false).html('<i class="bi bi-send me-1"></i>Resend');
              }
            }, 2500);
          }
          toast("Invite email resent successfully.");
        }, function (m) {
          if ($.contains(document, $btn[0])) $btn.prop("disabled", false).html('<i class="bi bi-send me-1"></i>Resend');
          toast(m, "error");
        });
      });
      $(document).on("click", ".lhp-delete-btn", function () {
        var recName = $(this).data("name");
        var recPct  = parseInt($(this).data("completion")) || 0;
        var recLabel = recName ? '"' + recName + '"' : 'this record';
        var pctNote = recPct > 0 ? ' The record is ' + recPct + '% complete and contains personal data.' : '';
        $("#confirm-delete-id").val($(this).data("id"));
        $("#confirm-delete-type").val("record");
        $("#confirm-modal-msg").text(
          "Delete the Family Lighthouse for " + recLabel + "?" + pctNote + " All beneficiaries, documents, personal items, and messages will be permanently deleted. This cannot be undone."
        );
        showModal("lhp-confirm-modal");
      });

      // ── Confirm delete modal OK button ──────────────────
      $(document).on("click", "#lhp-confirm-ok", function () {
        var $btn = $(this);
        var id   = parseInt($("#confirm-delete-id").val()) || 0;
        var type = $("#confirm-delete-type").val();
        if (!id || !type) return;
        btnLoad($btn, true);
        if (type === "client") {
          ajax("lhp_delete_client", { client_id: id }, function () {
            btnLoad($btn, false);
            hideModal("lhp-confirm-modal");
            toast("Client deleted.");
            loadClients();
          }, function (m) { btnLoad($btn, false); toast(m, "error"); });
        } else if (type === "record") {
          ajax("lhp_delete_record", { record_id: id }, function () {
            btnLoad($btn, false);
            hideModal("lhp-confirm-modal");
            toast("Record deleted.");
            if ($("#view-my-record").hasClass("active")) {
              switchView("my-records");
              loadMyRecords();
            } else {
              loadRecords();
            }
          }, function (m) { btnLoad($btn, false); toast(m, "error"); });
        }
      });

      // ── Sidebar logout ──────────────────────────────────
      $(document).on("click", "#lhp-logout", doLogout);

      // ── Admin: view record detail ───────────────────────
      $(document).on("click", ".lhp-admin-view-record", function () {
        openRecordDetail(parseInt($(this).data("id")));
      });
      // Admin del/toggle handlers live in initAdminDashboard() with .off().on() guards.

      // ── Admin: create user ──────────────────────────────
      $(document).on("show.bs.modal", "#lhp-create-user-modal", function (e) {
        var preset = e.relatedTarget
          ? $(e.relatedTarget).data("preset-role")
          : null;
        if (preset) $("#cu-role").val(preset);
      });
      $("#lhp-do-create-user").on("click", function () {
        doCreateUser(
          "#cu-name",
          "#cu-email",
          "#cu-role",
          "#cu-firm",
          "#cu-phone",
          "#cu-error",
          $(this),
          "lhp-create-user-modal",
          null,
        );
      });
      $("#lhp-inline-create-user").on("click", function () {
        doCreateUser(
          "#icu-name",
          "#icu-email",
          "#icu-role",
          "#icu-firm",
          "#icu-phone",
          "#inline-cu-error",
          $(this),
          null,
          "#inline-cu-success",
        );
      });

      // ── Parent: open section modal ──────────────────────
      $(document).on("click", ".lhp-open-section", function () {
        openSectionModal($(this).data("section"));
      });
      $(document).on("click", ".lhp-back-to-records", function () {
        switchView("my-records");
      });
      $(document).on("click", ".lhp-open-my-record", function () {
        openMyRecord(
          parseInt($(this).data("id")),
          $(this).data("title"),
          $(this).data("created") || ""
        );
      });

      // ── Delegated dashboard ─────────────────────────────
      $(document).on("click", ".lhp-view-delegated-record", function () {
        openRecordDetail(parseInt($(this).data("id")));
      });

      // rd-upload-zone click is bound with .off().on() inside openRecordDetail().

      // ── "Other" dropdown → input+▼, ▼ restores select (global) ──
      $(document).on("mousedown", ".lhp-revert-sel", function(e) { e.preventDefault(); otherRestoreSelect($(this)); });
      $(document).on("change", "#items-body select[data-field='recipient']", function() {
        if ($(this).val() !== 'Other') return;
        $(this).val(''); // reset to blank while popup is open
        // rebuildBeneficiarySelects inside popup handles the refresh — no onSave needed
        showAddBeneficiaryPopup(null);
      });
      $(document).on("change", "#letters-body select[data-field='recipient']", function() {
        if ($(this).val() === 'Other') { otherMakeInput($(this), 'Enter name'); }
      });
      // doc-recipient-sel replaced by multi-select picker — "Other" is now a checkbox option.
      $(document).on("change", "#access-body select[data-field='full_name']", function() {
        var val = $(this).val();
        if (val === "Other") {
          var $row = $(this).closest("tr");
          $(this).val('');
          showAddBeneficiaryPopup(function(name) {
            $row.find('select[data-field="full_name"]').val(name);
            applyAccessBeneficiaryDetails($row, name);
          });
          return;
        }
        applyAccessBeneficiaryDetails($(this).closest("tr"), val);
      });
      // privilege change no longer disables name dropdown
      // ── Delete profile buttons (owner self / co-owner) ──
      $(document).on("click", "#lhp-delete-my-account", function() {
        var name = $("#ppar-name").val() || "your account";
        $("#lhp-del-profile-title, #lhp-del-profile-btn").text("Delete Account");
        $("#lhp-del-profile-name").text("the account for " + name);
        $("#lhp-del-profile-id").val("0");
        var hasCo = !$("#lhp-delete-o2").hasClass("d-none") && !!$("#lhp-delete-o2").data("o2id");
        $("#lhp-del-profile-detail").text(hasCo
          ? "Your login and your own End of Life Preferences are removed. Your Family Lighthouse stays with your co-owner, and everything in it (beneficiaries, access and your Keyholder) stays as it is. You cannot undo this."
          : "You are the only owner, so your Family Lighthouse and every file uploaded to it are permanently deleted, together with your plan. You cannot undo this. " +
            "(If you are the co-owner of someone else's Family Lighthouse, only your login and your End of Life Preferences are removed.)"
        );
        showModal("lhp-confirm-del-profile-modal");
      });
      $(document).on("click", "#lhp-delete-o2", function() {
        var name = $("#ppar-o2-name").val() || "co-owner";
        $("#lhp-del-profile-title, #lhp-del-profile-btn").text("Remove Co-Owner");
        $("#lhp-del-profile-name").text(name);
        var o2Id = $(this).data("o2id") || 0;
        $("#lhp-del-profile-id").val(o2Id);
        $("#lhp-del-profile-detail").text("Their login and their End of Life Preferences will be removed. Your Family Lighthouse stays with you.");
        showModal("lhp-confirm-del-profile-modal");
      });
      $(document).on("click", "#lhp-confirm-del-profile", function() {
        var $btn = $(this);
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2"></span>Deleting…');
        var targetId = parseInt($("#lhp-del-profile-id").val()) || 0;
        ajax("lhp_owner_delete_profile", { user_id: targetId || undefined }, function(r) {
          $btn.prop("disabled", false).html('<i class="bi bi-trash3 me-2"></i><span id="lhp-del-profile-btn">' + (targetId ? "Remove Co-Owner" : "Delete Account") + '</span>');
          hideModal("lhp-confirm-del-profile-modal");
          if (r && r.redirect) { window.location.href = r.redirect; return; }
          if (targetId === 0) {
            // Own account deleted — server should have provided a redirect
            window.location.reload();
            return;
          }
          // Co-owner deleted — clear form, show empty state
          toast("Co-owner deleted.");
          $("#ppar-o2-name,#ppar-o2-email,#ppar-o2-phone").val('');
          $("#ppar-owner2-status").empty();
          $("#lhp-delete-o2").addClass("d-none").removeData("o2id");
          $("#ppar-o2-fields").hide();
          $("#ppar-o2-cancel-btn").hide();
          $("#ppar-o2-empty").show();
          loadParentProfile();
          var rid = parseInt($("#lhp-my-record-id").val()) || 0;
          if (rid) loadMyRecord(rid);
        }, function(m) {
          $btn.prop("disabled", false).html('<i class="bi bi-trash3 me-2"></i><span id="lhp-del-profile-btn">' + (targetId ? "Remove Co-Owner" : "Delete Account") + '</span>');
          toast(m, "error");
        });
      });

      window._lhpBooted = true;
    } catch (err) {
      console.error("[LHP INIT ERROR]", err.message || err, err.stack || "");
    }
  });

  // ── Auth page: offset .lhp-auth-center-wrap below the visible theme header ──
  if (document.body.classList.contains("lhp-auth-page")) {
    function lhpApplyHeaderOffset() {
      // If the site header overlaps the page content (as it does on some screen sizes), push the card down.
      var wrap = document.querySelector(".lhp-auth-center-wrap");
      var hdr = document.querySelector("#site-header") || document.querySelector(".elementor-location-header");
      if (!wrap || !hdr) return;
      wrap.style.paddingTop = "";
      var overlap = hdr.getBoundingClientRect().bottom - wrap.getBoundingClientRect().top;
      if (overlap > 0) wrap.style.paddingTop = Math.ceil(overlap + 28) + "px";
    }
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", lhpApplyHeaderOffset);
    } else {
      lhpApplyHeaderOffset();
    }
    window.addEventListener("resize", lhpApplyHeaderOffset);
    window.addEventListener("load", function () { setTimeout(lhpApplyHeaderOffset, 300); setTimeout(lhpApplyHeaderOffset, 1500); });
  }

  // ── Portal footer ──
  (function injectFooter() {
    function doInject() {
      if (document.querySelector('.lhp-portal-footer')) return;
      if (!document.querySelector('.lhp-root')) return;
      // Pages that already show the site footer (login, register) don't need a second one
      var siteFooter = document.querySelector('.elementor-location-footer, [data-elementor-type="footer"], #footer');
      if (siteFooter && siteFooter.offsetHeight > 0) return;
      var footer = document.createElement('div');
      footer.className = 'lhp-portal-footer';
      footer.innerHTML = 'Questions or support: <a class="lhp-footer-link" href="tel:+15082059479">+1 508 205 9479</a>';
      document.body.appendChild(footer);
    }
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', doInject);
    } else {
      doInject();
    }
  })();


  /* ══ Text size (A / A+ / A++) and custom dropdowns (v1.12.7) ══ */
  var TS_FACTORS = [1, 1.15, 1.3];
  function lhpTextLevel() {
    var v = 0;
    try { v = parseInt(localStorage.getItem("lhp_text_size"), 10) || 0; } catch (e) {}
    return v >= 0 && v <= 2 ? v : 0;
  }
  function lhpZoomFactor() { return TS_FACTORS[lhpTextLevel()] || 1; }
  function applyTextLevel(n) {
    var h = document.documentElement;
    h.classList.remove("lhp-ts-1", "lhp-ts-2");
    if (n > 0) h.classList.add("lhp-ts-" + n);
    $(".lhp-ts-btn").each(function () {
      var on = parseInt($(this).attr("data-level"), 10) === n;
      $(this).toggleClass("is-on", on).attr("aria-pressed", on ? "true" : "false");
    });
  }
  applyTextLevel(lhpTextLevel());
  function ensureTextSizeControl() {
    if ($(".lhp-ts-ctrl").length || !$(".lhp-sidebar-footer, .lhp-topbar").length) return;
    var html = '<div class="lhp-ts-ctrl" role="group" aria-label="Text size"><span class="lhp-ts-label"><i class="bi bi-fonts me-1"></i>Text size</span>' +
      '<button type="button" class="lhp-ts-btn" data-level="0" aria-label="Normal text size" data-tip="Normal text size">A</button>' +
      '<button type="button" class="lhp-ts-btn" data-level="1" aria-label="Larger text" data-tip="Larger text">A+</button>' +
      '<button type="button" class="lhp-ts-btn" data-level="2" aria-label="Largest text" data-tip="Largest text">A++</button></div>';
    $(".lhp-sidebar-footer").first().prepend(html);
    var $top = $(".lhp-topbar").first();
    if ($top.length) $top.append(html.replace("lhp-ts-ctrl", "lhp-ts-ctrl lhp-ts-ctrl-top"));
    applyTextLevel(lhpTextLevel());
  }
  $(document).on("click", ".lhp-ts-btn", function () {
    var n = parseInt($(this).attr("data-level"), 10) || 0;
    try { localStorage.setItem("lhp_text_size", String(n)); } catch (e) {}
    applyTextLevel(n);
  });
  $(ensureTextSizeControl);

  // Custom dropdown that replaces the browser's own <select> list (big, readable, same width as its box)
  var CSEL_SCOPE = "#lhp-section-modal select, .lhp-ms-modal select";
  var $cselPanel = null, cselBtn = null;
  function cselLabel(sel) { var o = sel.options[sel.selectedIndex]; return o ? o.text : ""; }
  function cselSync(btn) {
    var sel = btn._sel;
    btn.querySelector(".lhp-csel-label").textContent = cselLabel(sel);
    btn.classList.toggle("is-placeholder", !sel.value);
    btn.disabled = !!sel.disabled;
  }
  function cselEnhance(sel) {
    if (sel.getAttribute("data-csel") || sel.multiple) return;
    sel.setAttribute("data-csel", "1");
    var btn = document.createElement("button");
    btn.type = "button";
    btn.className = "lhp-csel-btn";
    btn.setAttribute("aria-haspopup", "listbox");
    btn.innerHTML = '<span class="lhp-csel-label"></span><i class="bi bi-chevron-down lhp-csel-chev"></i>';
    btn._sel = sel;
    sel.style.display = "none";
    sel.parentNode.insertBefore(btn, sel.nextSibling);
    cselSync(btn);
  }
  // Letters / Documents: a completely empty row next to other rows is not silently ignored
  function lhpEmptyGroupBlock(listId) {
    var $g = $("#" + listId + " .lhp-docgrp");
    if ($g.length < 2) return false;
    lhpSyncDocGroups();
    var bad = null;
    $g.each(function () {
      var $r = $(this);
      var rec = $r.find(".lhp-docgrp-bar .lhp-recip-value").val() || "";
      var own = $r.find(".doc-grp-owner").val() || "";
      var msg = ($r.find(".lhp-docgrp-msg").val() || "").trim();
      if (!rec && !own && !msg && !$r.find(".lhp-chip").length) { bad = $r; return false; }
    });
    if (!bad) return false;
    bad.find(".lhp-recip-btn, .lhp-docgrp-drop, .lhp-docgrp-msg").addClass("is-invalid");
    toast("Row " + ($g.index(bad) + 1) + " is empty. Fill it in, or press its bin button to delete it.", "error");
    try { bad[0].scrollIntoView({ block: "center", behavior: "smooth" }); } catch (e) {}
    return true;
  }

  // A box that holds only spaces is not accepted (it would save as "empty")
  function lhpSpaceOnlyBlock() {
    var bad = null;
    $("#section-modal-body").find("input[type=text], input[type=tel], input[type=email], input:not([type]), textarea").each(function () {
      if (this.disabled || this.readOnly || !this.offsetParent) return;
      var v = this.value;
      if (v !== "" && v.trim() === "") { bad = this; return false; }
    });
    if (!bad) return false;
    $(bad).addClass("is-invalid");
    toast("A box has only spaces in it. Please type something, or clear the box.", "error");
    try { bad.focus(); bad.scrollIntoView({ block: "center", behavior: "smooth" }); } catch (e) {}
    return true;
  }

  // A row left completely empty next to other rows is not silently ignored: ask to fill it or delete it
  function lhpEmptyRowBlock(bodyId) {
    var $rows = $("#" + bodyId + " tr");
    if ($rows.length < 2) return false;
    var bad = null;
    $rows.each(function () {
      var $r = $(this), any = false;
      $r.find("[data-field]").each(function () { var v = String($(this).val() || "").trim(); if (v && v !== "[]") any = true; });
      if ($r.find("[data-optout]:checked").length) any = true;
      if (!any) { bad = $r; return false; }
    });
    if (!bad) return false;
    var idx = $rows.index(bad) + 1;
    bad.find("input.form-control, .lhp-csel-btn, .lhp-recip-btn").addClass("is-invalid");
    toast("Row " + idx + " is empty. Fill it in, or press its bin button to delete it.", "error");
    try { bad[0].scrollIntoView({ block: "center", behavior: "smooth" }); } catch (e) {}
    return true;
  }

  // Message boxes in the Letters rows grow with the text (up to 5 lines)
  function lhpFitMsg(el) {
    el.style.setProperty("--lhp-msg-h", "46px");
    var h = Math.max(46, Math.min(el.scrollHeight + 2, 150));
    el.style.setProperty("--lhp-msg-h", h + "px");
  }
  $(document).on("input", ".lhp-docgrp-msg", function () { lhpFitMsg(this); });
  function cselScan() {
    document.querySelectorAll("textarea.lhp-docgrp-msg").forEach(function (t) {
      if (t.offsetParent && t.getAttribute("data-fit") !== String(t.clientWidth)) { t.setAttribute("data-fit", String(t.clientWidth)); lhpFitMsg(t); }
    });
    document.querySelectorAll("#lhp-section-modal thead th").forEach(function (th) {
      if (th.getAttribute("data-ic")) return;
      th.setAttribute("data-ic", "1");
      if (th.querySelector(".lhp-th-icon")) return;
      var ic = thIcon(th.textContent || "");
      if (ic) th.insertAdjacentHTML("afterbegin", ic);
    });
    document.querySelectorAll(CSEL_SCOPE).forEach(cselEnhance);
    document.querySelectorAll(".lhp-csel-btn").forEach(function (b) {
      if (!b._sel.isConnected) { b.remove(); return; }
      cselSync(b);
    });
  }
  function cselClose() {
    if ($cselPanel) $cselPanel.hide();
    if (cselBtn) { cselBtn.classList.remove("is-open"); cselBtn = null; }
  }
  function cselOpen(btn) {
    var sel = btn._sel, z = lhpZoomFactor();
    if (!$cselPanel) { $cselPanel = $('<div class="lhp-csel-panel" role="listbox"></div>').appendTo(document.body); }
    var wasThis = cselBtn === btn;
    cselClose();
    if (wasThis) return;
    var html = "";
    Array.prototype.forEach.call(sel.options, function (o, i) {
      var on = i === sel.selectedIndex;
      html += '<div class="lhp-csel-opt' + (on ? " is-selected" : "") + (o.value === "" ? " is-empty" : "") + '" role="option" tabindex="-1" data-i="' + i + '"' + (on ? ' aria-selected="true"' : "") + '>' +
        '<span>' + esc(o.text) + '</span>' + (on ? '<i class="bi bi-check-lg"></i>' : "") + '</div>';
    });
    var r = btn.getBoundingClientRect();
    $cselPanel.html(html).css({ zoom: z, width: (r.width / z) + "px", left: (r.left / z) + "px", top: "0px", bottom: "auto", maxHeight: "none" }).show();
    var ph = $cselPanel[0].getBoundingClientRect().height;
    var room = window.innerHeight - r.bottom - 12;
    var up = room < Math.min(ph, 220) && r.top > room;
    var maxH = Math.max(160, (up ? r.top - 12 : room));
    $cselPanel.css({ maxHeight: (maxH / z) + "px" });
    ph = $cselPanel[0].getBoundingClientRect().height;
    $cselPanel.css({ top: ((up ? r.top - ph + 1 : r.bottom - 1) / z) + "px" }).toggleClass("is-up", up);
    btn.classList.add("is-open");
    cselBtn = btn;
    var cur = $cselPanel.find(".is-selected")[0];
    if (cur) cur.scrollIntoView({ block: "nearest" });
  }
  $(document).on("click", ".lhp-csel-btn", function (e) { e.preventDefault(); e.stopPropagation(); cselOpen(this); });
  $(document).on("click", ".lhp-csel-opt", function (e) {
    e.stopPropagation();
    if (!cselBtn) return;
    var sel = cselBtn._sel, i = parseInt($(this).attr("data-i"), 10), btn = cselBtn;
    cselClose();
    if (sel.selectedIndex !== i) {
      sel.selectedIndex = i;
      sel.dispatchEvent(new Event("input", { bubbles: true }));
      sel.dispatchEvent(new Event("change", { bubbles: true }));
    }
    cselSync(btn);
    btn.focus();
  });
  $(document).on("click", function (e) { if (cselBtn && !$(e.target).closest(".lhp-csel-panel").length) cselClose(); });
  document.addEventListener("scroll", function (e) { if (cselBtn && !(e.target && e.target.classList && e.target.classList.contains("lhp-csel-panel"))) cselClose(); }, true);
  $(window).on("resize", cselClose);
  document.addEventListener("keydown", function (e) {
    if (!cselBtn) return;
    var $o = $cselPanel.find(".lhp-csel-opt"), idx = $o.index($cselPanel.find(".lhp-csel-opt.is-active")[0] || $cselPanel.find(".is-selected")[0]);
    if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); var b = cselBtn; cselClose(); b.focus(); return; }
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      idx = e.key === "ArrowDown" ? Math.min(idx + 1, $o.length - 1) : Math.max(idx - 1, 0);
      $o.removeClass("is-active").eq(idx).addClass("is-active")[0].scrollIntoView({ block: "nearest" });
    } else if (e.key === "Enter" || e.key === " ") {
      var a = $cselPanel.find(".lhp-csel-opt.is-active")[0];
      if (a) { e.preventDefault(); $(a).trigger("click"); }
    }
  }, true);
  if (window.MutationObserver) {
    var cselQueued = false;
    new MutationObserver(function () {
      if (cselQueued) return;
      cselQueued = true;
      requestAnimationFrame(function () { cselQueued = false; cselScan(); });
    }).observe(document.body, { childList: true, subtree: true });
  }
  setInterval(function () {
    document.querySelectorAll(".lhp-csel-btn").forEach(cselSync);
    document.querySelectorAll("textarea.lhp-docgrp-msg").forEach(function (t) {
      if (t.offsetParent && t.getAttribute("data-fit") !== String(t.clientWidth)) { t.setAttribute("data-fit", String(t.clientWidth)); lhpFitMsg(t); }
    });
  }, 400);
  $(cselScan);

  /* Remove the Keyholder: clears "Who can open your Family Lighthouse after you pass away"; the old key stops working */
  $(document).on("click", ".lhp-kh-remove", function () {
    var recordId = parseInt($("#lhp-my-record-id").val()) || 0;
    if (!recordId) return;
    lhpConfirm({
      id: "lhp-kh-remove-wrap", icon: "bi-person-x-fill", title: "Remove the Keyholder?",
      message: "The key we emailed will stop working. Nobody will be able to open your Family Lighthouse for your beneficiaries until you choose a new Keyholder.",
      noLabel: "No, keep them", yesLabel: "Yes, remove", yesIcon: "bi-person-x-fill"
    }, function () {
      var p = { record_id: recordId, unlock_person: JSON.stringify({ type: "beneficiary", name: "", email: "", role: "", phone: "" }) };
      if (myData && myData._updated_at) p.client_updated_at = myData._updated_at;
      ajax("lhp_save_record", p, function (data) {
        toast("Keyholder removed. The old key no longer works.", "success");
        if (data && data.updated_at && myData) myData._updated_at = data.updated_at;
        loadMyRecord(recordId, function () {
          sectionCloseBypass = true;
          hideModal("lhp-section-modal");
        });
      }, function (m) { toast(m || "Could not remove the Keyholder.", "error"); });
    });
  });

  // An old "log in instantly" link: say so, instead of showing the plain login form
  $(function () {
    if (/[?&]lhp_al_err=expired/.test(location.search) && $("#login-alert").length) {
      $("#login-alert").removeClass("alert-danger").addClass("alert-warning");
      showAlert("#login-alert", "This login link has expired. Please use the link in your newest email, or sign in with your password.");
    }
  });

  // ── Global function exports (fallback for onclick attributes) ──
  window.lhpOpenClientModal = function (id) {
    openClientModal(id || 0);
  };
  window.lhpOpenFormModal = function (id) {
    openFormModal(id || 0, 0);
  };
})(jQuery);

/* v1.12.32 — label table cells so rows can stack as cards on phones */
(function () {
  function label(table) {
    var heads = [].map.call(table.querySelectorAll("thead tr:not(.lhp-example-banner):not(.lhp-example-row) th"), function (th) {
      return (th.textContent || "").replace(/\s+/g, " ").replace(/\*/g, "").trim();
    });
    if (!heads.length) return;
    [].forEach.call(table.querySelectorAll("tbody tr"), function (tr) {
      [].forEach.call(tr.children, function (td, i) {
        if (td.tagName === "TD" && heads[i] && td.getAttribute("data-label") !== heads[i]) td.setAttribute("data-label", heads[i]);
      });
    });
  }
  function run() {
    [].forEach.call(document.querySelectorAll("table.lhp-repeater-table"), label);
  }
  var t = null;
  function later() { clearTimeout(t); t = setTimeout(run, 60); }
  if (window.MutationObserver) {
    new MutationObserver(later).observe(document.documentElement, { childList: true, subtree: true });
  }
  document.addEventListener("DOMContentLoaded", run);
})();
