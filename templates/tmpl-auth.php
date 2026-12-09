<?php
// Redirects handled by class-lh-auth.php template_redirect hook before output.
// One page holds both Sign In and Create Account; $lhp_auth_start picks the first one shown.
if ( empty( $lhp_auth_start ) ) $lhp_auth_start = 'login';
$lhp_planner_signup = lhp_planner_signup_enabled();
?>
<!-- Login Page -->
<div class="lhp-root">
<div class="lhp-auth-center-wrap">
<div class="lhp-auth-split">

  <!-- LEFT PANEL -->
  <div class="lhp-auth-brand-panel">
    <div class="lhp-auth-brand-inner">
      <div class="lhp-brand-logo">
        <i class="bi bi-house-heart-fill"></i>
        <span>Family Lighthouse</span>
      </div>
      <h1 class="lhp-brand-headline">Your legacy,<br>protected &amp; organized.</h1>
      <p class="lhp-brand-sub">A secure place for families to store, manage, and pass on what matters most.</p>
      <ul class="lhp-brand-features">
        <li><i class="bi bi-shield-fill-check"></i> Bank-grade secure storage</li>
        <li><i class="bi bi-people-fill"></i> You choose who can see it, and when</li>
        <li><i class="bi bi-envelope-heart-fill"></i> Letters, wishes &amp; keepsakes</li>
        <li><i class="bi bi-lock-fill"></i> Controlled release on your terms</li>
      </ul>
    </div>
  </div>

  <!-- RIGHT PANEL: FORM -->
  <div class="lhp-auth-form-panel">
    <div class="lhp-auth-form-inner">

      <!-- ── LOGIN PANEL (default) ── -->
      <div id="lhp-login-panel"<?php echo $lhp_auth_start === 'register' ? ' style="display:none"' : ''; ?>>
        <nav class="lhp-auth-tabs" aria-label="Sign in or create an account">
          <a class="lhp-auth-tab is-active" data-lhp-tab="login" href="<?php echo esc_url( lhp_page_url( 'login' ) ); ?>" aria-current="page"><i class="bi bi-box-arrow-in-right"></i><span>Sign In</span></a>
          <a class="lhp-auth-tab" data-lhp-tab="register" href="<?php echo esc_url( lhp_page_url( 'register' ) ); ?>"><i class="bi bi-person-plus-fill"></i><span>Create Account</span></a>
        </nav>
        <div class="lhp-auth-form-header">
          <h2>Welcome back</h2>
          <p>Sign in to your Family Lighthouse portal</p>
        </div>

        <?php if (!empty($_GET['lhp_kh'])) : ?>
        <div class="alert alert-info d-flex align-items-center gap-2" role="status">
          <i class="bi bi-key-fill flex-shrink-0"></i>
          <span>Keyholder: please log in. Your dashboard shows the Family Lighthouse you hold the key for.</span>
        </div>
        <?php endif; ?>
        <!-- Alert area -->
        <div id="login-alert" class="alert alert-danger d-none align-items-center gap-2" role="alert">
          <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
          <span class="lhp-alert-msg"></span>
        </div>

        <!-- Email -->
        <div class="mb-3">
          <label class="form-label fw-semibold" for="login-email">Email Address</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" class="form-control" id="login-email"
                   placeholder="you@example.com" autocomplete="email">
          </div>
          <div class="invalid-feedback" id="login-email-err"></div>
        </div>

        <!-- Password -->
        <div class="mb-2">
          <label class="form-label fw-semibold" for="login-pass">Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="login-pass"
                   placeholder="Enter your password" autocomplete="current-password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="login-pass" tabindex="-1">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <!-- Forgot password link -->
        <div class="text-end mb-4">
          <a href="#" id="lhp-forgot-link" class="lhp-link" style="font-size:13px">Forgot your password?</a>
        </div>

        <!-- Submit -->
        <div class="d-grid mb-3">
          <button class="btn lhp-btn-primary-solid btn-lg" id="lhp-login-btn" type="button">
            <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
            <span class="btn-label">Sign In</span>
          </button>
        </div>

        <p class="text-center text-muted" style="font-size:14px">
          Don&#39;t have an account?
          <a href="<?php echo esc_url( lhp_page_url( 'register' ) ); ?>" class="lhp-link fw-semibold">Create one free</a>
        </p>

        <p class="lhp-legal-note text-center mt-4">
          <i class="bi bi-shield-lock text-muted"></i>
          This Family Lighthouse is not a will and is not a legal document.
        </p>
      </div><!-- /#lhp-login-panel -->

      <!-- ── FORGOT PASSWORD PANEL ── -->
      <div id="lhp-forgot-panel" style="display:none">
        <div class="lhp-auth-form-header">
          <h2>Reset Password</h2>
          <p>Enter your email address and we&#39;ll send you a link to reset your password.</p>
        </div>

        <!-- Alert area -->
        <div id="forgot-alert" class="alert alert-danger d-none align-items-center gap-2" role="alert">
          <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
          <span class="lhp-alert-msg"></span>
        </div>

        <!-- Email -->
        <div class="mb-4">
          <label class="form-label fw-semibold" for="forgot-email">Email Address</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" class="form-control" id="forgot-email"
                   placeholder="you@example.com" autocomplete="email">
          </div>
        </div>

        <!-- Submit -->
        <div class="d-grid mb-3">
          <button class="btn lhp-btn-primary-solid btn-lg" id="lhp-forgot-btn" type="button">
            <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
            <span class="btn-label"><i class="bi bi-send me-2"></i>Send Reset Link</span>
          </button>
        </div>

        <div class="d-grid mt-2">
          <a href="#" id="lhp-back-to-login" class="btn lhp-btn-primary-solid btn-lg">
            <i class="bi bi-arrow-left me-2"></i>Back to Sign In
          </a>
        </div>
      </div><!-- /#lhp-forgot-panel -->

      <!-- ── RESET PASSWORD PANEL ── -->
      <div id="lhp-reset-panel" style="display:none">
        <div class="lhp-auth-form-header">
          <h2>Set New Password</h2>
          <p>Enter a new password for your account.</p>
        </div>

        <div id="reset-alert" class="alert alert-danger d-none align-items-center gap-2" role="alert">
          <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
          <span class="lhp-alert-msg"></span>
        </div>

        <div class="mb-3">
          <label class="form-label fw-semibold" for="reset-pass">New Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="reset-pass"
                   placeholder="New password" autocomplete="new-password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="reset-pass" tabindex="-1">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label fw-semibold" for="reset-pass2">Confirm Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="reset-pass2"
                   placeholder="Confirm new password" autocomplete="new-password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="reset-pass2" tabindex="-1">
              <i class="bi bi-eye"></i>
            </button>
          </div>
        </div>

        <div class="d-grid mb-3">
          <button class="btn lhp-btn-primary-solid btn-lg" id="lhp-reset-btn" type="button">
            <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
            <span class="btn-label"><i class="bi bi-lock-fill me-2"></i>Set New Password</span>
          </button>
        </div>

        <div class="d-grid mt-2">
          <a href="#" id="lhp-back-to-login-reset" class="btn lhp-btn-primary-solid btn-lg">
            <i class="bi bi-arrow-left me-2"></i>Back to Sign In
          </a>
        </div>

        <input type="hidden" id="reset-key" value="">
        <input type="hidden" id="reset-login" value="">
      </div><!-- /#lhp-reset-panel -->

      <!-- ── RESET EMAIL SENT PANEL ── -->
      <div id="lhp-forgot-success" style="display:none">
        <div class="text-center py-4">
          <div style="width:72px;height:72px;border-radius:50%;background:#d1fae5;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;">
            <i class="bi bi-envelope-check-fill" style="font-size:32px;color:#059669;"></i>
          </div>
          <h2 class="fw-bold mb-2" style="font-size:24px">Check your email</h2>
          <p class="text-muted mb-4" style="font-size:15px;line-height:1.6">
            If an account exists with that email address, you&#39;ll receive a password reset link shortly.<br>
            <small class="text-muted">Don&#39;t see it? Check your spam folder.</small>
          </p>
          <a href="#" id="lhp-back-to-login-2" class="btn btn-lg lhp-btn-primary-solid">
            <i class="bi bi-arrow-left me-2"></i>Back to Sign In
          </a>
        </div>
      </div><!-- /#lhp-forgot-success -->

      <!-- ── CREATE ACCOUNT PANEL (same page, switched by the tabs) ── -->
      <div id="lhp-register-panel"<?php echo $lhp_auth_start === 'register' ? '' : ' style="display:none"'; ?>>
    <nav class="lhp-auth-tabs" aria-label="Sign in or create an account">
      <a class="lhp-auth-tab" data-lhp-tab="login" href="<?php echo esc_url( lhp_page_url( 'login' ) ); ?>"><i class="bi bi-box-arrow-in-right"></i><span>Sign In</span></a>
      <a class="lhp-auth-tab is-active" data-lhp-tab="register" href="<?php echo esc_url( lhp_page_url( 'register' ) ); ?>" aria-current="page"><i class="bi bi-person-plus-fill"></i><span>Create Account</span></a>
    </nav>

    <?php if ($lhp_planner_signup) : ?>
    <!-- STEP 0: Role selection -->
    <div class="lhp-reg-step active" id="reg-step-0">
      <div class="text-center mb-4">
        <h2 class="fw-bold">Create your Family Lighthouse</h2>
        <p class="text-muted">Choose how you'll be using our Family Lighthouse</p>
      </div>
      <div class="row g-3 mb-4">
        <div class="col-6">
          <div class="lhp-role-card h-100" data-role="lighthouse_planner">
            <div class="lhp-role-card-inner text-center p-4">
              <div class="lhp-role-icon-wrap mb-3"><i class="bi bi-briefcase-fill"></i></div>
              <h5 class="fw-bold mb-1">Estate Planner</h5>
              <p class="text-muted small mb-0">Manage multiple family records &amp; invite clients</p>
            </div>
          </div>
        </div>
        <div class="col-6">
          <div class="lhp-role-card h-100" data-role="lighthouse_parent">
            <div class="lhp-role-card-inner text-center p-4">
              <div class="lhp-role-icon-wrap mb-3"><i class="bi bi-people-fill"></i></div>
              <h5 class="fw-bold mb-1">Parent / Family</h5>
              <p class="text-muted small mb-0">Manage your own personal Family Lighthouse record</p>
            </div>
          </div>
        </div>
      </div>
      <p class="text-center text-muted" style="font-size:14px">
        Already have an account? <a href="<?php echo esc_url( lhp_page_url('login') ); ?>" class="lhp-link fw-semibold">Sign in</a>
      </p>
    </div>
    <?php endif; ?>

    <!-- STEP 1A: Planner form -->
    <div class="lhp-reg-step" id="reg-step-planner">
      <div class="mb-4">
        <button class="btn btn-link lhp-back-btn p-0 mb-2" data-target="reg-step-0">
          <i class="bi bi-arrow-left"></i> Back
        </button>
        <h2 class="fw-bold">Estate Planner Account</h2>
        <p class="text-muted">Set up your practice profile</p>
      </div>

      <div class="alert alert-danger d-none align-items-center gap-2" id="planner-alert" role="alert">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
        <span class="lhp-alert-msg"></span>
      </div>

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label fw-semibold" for="planner-name">Full Name *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="planner-name" placeholder="Estate Planner Full Name">
          </div>
        </div>
        <div class="col-12">
          <label class="form-label fw-semibold" for="planner-firm">Law Firm Name *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-building"></i></span>
            <input type="text" class="form-control" id="planner-firm" placeholder="Law Firm Name">
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="planner-email">Work Email *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" class="form-control" id="planner-email" placeholder="work@firm.com">
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="planner-phone">Phone Number *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
            <input type="tel" class="form-control" id="planner-phone" placeholder="XXX XXX XXXX" maxlength="10" inputmode="numeric" pattern="[0-9]{10}">
          </div>
        </div>
        <div class="col-12">
          <label class="form-label fw-semibold" for="planner-ref">Internal Reference ID <span class="text-muted fw-normal">(optional)</span></label>
          <input type="text" class="form-control" id="planner-ref" placeholder="e.g. BAR-12345">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="planner-pass">Password *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="planner-pass" placeholder="8+ characters, letters and numbers">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="planner-pass" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
          <div class="lhp-pass-strength mt-1" id="planner-pass-strength" style="display:none">
            <div class="lhp-pass-strength-bar"><div class="lhp-pass-strength-fill" id="planner-strength-fill"></div></div>
            <small id="planner-strength-label" class="text-muted" aria-live="polite"></small>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="planner-pass2">Confirm Password *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
            <input type="password" class="form-control" id="planner-pass2" placeholder="Repeat password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="planner-pass2" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
          <div class="invalid-feedback" id="planner-pass-match-err"></div>
        </div>
      </div>

      <div class="d-grid mt-4">
        <button class="btn lhp-btn-primary-solid btn-lg" id="lhp-reg-planner" type="button">
          <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
          <span class="btn-label"><i class="bi bi-check-circle me-2"></i>Create Estate Planner Account</span>
        </button>
      </div>
    </div>

    <input type="hidden" id="par-invite-token" value="">

    <!-- STEP 1B: Parent form (with inline co-owner toggle) -->
    <div class="lhp-reg-step<?php echo $lhp_planner_signup ? '' : ' active'; ?>" id="reg-step-parent">
      <div class="mb-4">
        <?php if ($lhp_planner_signup) : ?>
        <button class="btn btn-link lhp-back-btn p-0 mb-2" data-target="reg-step-0">
          <i class="bi bi-arrow-left"></i> Back
        </button>
        <h2 class="fw-bold">Parent / Family Account</h2>
        <p class="text-muted">Set up your personal Family Lighthouse</p>
        <?php else : ?>
        <h2 class="fw-bold">Create your Family Lighthouse</h2>
        <p class="text-muted">Set up your Family Lighthouse in a few minutes.</p>
        <?php endif; ?>
      </div>

      <div class="alert alert-danger d-none align-items-center gap-2" id="par-alert" role="alert">
        <i class="bi bi-exclamation-triangle-fill flex-shrink-0"></i>
        <span class="lhp-alert-msg"></span>
      </div>

      <div class="row g-3">
        <div class="col-12">
          <label class="form-label fw-semibold" for="par-name">Full Name *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="par-name" placeholder="Full Name">
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="par-email">Email Address *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" class="form-control" id="par-email" placeholder="your@email.com">
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="par-phone">Mobile Phone <span class="text-muted fw-normal small">(optional)</span></label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-telephone"></i></span>
            <input type="tel" class="form-control" id="par-phone" placeholder="10-digit mobile number" maxlength="10" inputmode="numeric" pattern="[0-9]{10}">
          </div>
          <div class="form-text text-muted">Only used to recover your account.</div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="par-pass">Password *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="par-pass" placeholder="8+ characters, letters and numbers">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="par-pass" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
          <div class="lhp-pass-strength mt-1" id="par-pass-strength" style="display:none">
            <div class="lhp-pass-strength-bar"><div class="lhp-pass-strength-fill" id="par-strength-fill"></div></div>
            <small id="par-strength-label" class="text-muted" aria-live="polite"></small>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold" for="par-pass2">Confirm Password *</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
            <input type="password" class="form-control" id="par-pass2" placeholder="Repeat password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="par-pass2" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
        </div>
      </div>

      <!-- Co-owner toggle -->
      <div class="lhp-coowner-toggle-row mt-4">
        <div class="form-check form-switch d-flex align-items-center gap-2 p-0">
          <input class="form-check-input lhp-coowner-toggle-input" type="checkbox" role="switch" id="par-coowner-toggle" style="width:2.5em;height:1.4em;margin:0;cursor:pointer;flex-shrink:0">
          <label class="form-check-label fw-semibold mb-0" for="par-coowner-toggle" style="cursor:pointer">
            <i class="bi bi-people-fill me-1 text-primary"></i> Add a co-owner <span class="text-muted fw-normal small">(spouse, partner, or shared account)</span>
          </label>
        </div>
        <div class="form-text text-muted mt-1">They get their own login and can see and edit everything.</div>
      </div>

      <!-- Co-owner fields (hidden until toggle ON) -->
      <div id="par-coowner-fields" class="lhp-coowner-fields-wrap d-none mt-3">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold" for="coowner-name">Co-Owner Full Name *</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-person"></i></span>
              <input type="text" class="form-control" id="coowner-name" placeholder="Spouse / Partner Full Name">
            </div>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold" for="coowner-email">Co-Owner Email Address *</label>
            <div class="input-group">
              <span class="input-group-text"><i class="bi bi-envelope"></i></span>
              <input type="email" class="form-control" id="coowner-email" placeholder="spouse@email.com">
            </div>
            <div class="form-text text-muted"><i class="bi bi-send me-1"></i>They'll receive an email invitation to join your Lighthouse.</div>
          </div>
        </div>
      </div>

      <div class="d-grid mt-4">
        <button class="btn lhp-btn-primary-solid btn-lg" id="lhp-reg-submit" type="button">
          <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
          <span class="btn-label"><i class="bi bi-check-circle me-2"></i>Create My Lighthouse</span>
        </button>
      </div>
    </div>

      </div><!-- /#lhp-register-panel -->

    </div><!-- /.lhp-auth-form-inner -->
  </div><!-- /.lhp-auth-form-panel -->

</div><!-- .lhp-auth-split -->
</div><!-- .lhp-auth-center-wrap -->
</div><!-- .lhp-root -->
