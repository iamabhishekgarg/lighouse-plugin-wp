<?php
$user      = wp_get_current_user();
$initials   = strtoupper(implode('', array_map(function($w){ return substr($w,0,1); }, preg_split('/\s+/', trim($user->display_name)))));
$first_name = get_user_meta($user->ID,'first_name',true) ?: explode(' ',trim($user->display_name))[0];
// Fetch record — check primary owner first, then co-owner (owner2)
$all_recs = get_posts([
    'post_type'      => 'lh_record',
    'posts_per_page' => -1,
    'orderby'        => 'meta_value_num',
    'meta_key'       => '_flp_owner_id',
    'order'          => 'DESC',
    'meta_query'     => [
        'relation' => 'OR',
        ['key' => '_flp_owner_id',  'value' => $user->ID],
        ['key' => '_flp_owner2_id', 'value' => $user->ID],
    ],
]);
// Prefer record where user is primary owner; fall back to co-owned record
$record_id = 0;
foreach ($all_recs as $rec) {
    if ((int)get_post_meta($rec->ID, '_flp_owner_id', true) === $user->ID) {
        $record_id = $rec->ID; break;
    }
}
if (!$record_id && !empty($all_recs)) $record_id = $all_recs[0]->ID;
// Fall back to legacy meta
if (!$record_id) {
    $legacy_rid = (int)get_user_meta($user->ID,'_flp_record_id',true);
    $legacy_rec = $legacy_rid ? get_post($legacy_rid) : null;
    if ($legacy_rec && $legacy_rec->post_type === 'lh_record' && $legacy_rec->post_status === 'publish') $record_id = $legacy_rid;
}
// An owner with no Family Lighthouse of their own gets a fresh empty one
if (!$record_id && in_array('lighthouse_parent', (array)$user->roles, true)) $record_id = LH_Profile::ensure_own_record($user->ID);

$lhp_invited_by   = esc_js( get_user_meta($user->ID,'_flp_invited_by_name',true) ?: '' );
$lhp_needs_pass   = (int) get_user_meta($user->ID,'_flp_needs_password',true);
$lhp_is_new_invite = isset($_GET['lhp_new_invite']) ? 1 : 0;
// Owner membership (Paid Member Subscriptions); state 'off' when billing is not set up
$lhp_ms = LH_Membership::for_dashboard($record_id, $user->ID);

// Planner co-branding
$planner_id       = $record_id ? (int) get_post_meta($record_id, '_flp_planner_id', true) : 0;
$planner_name     = '';
$planner_logo_url = '';
if ($planner_id) {
    $p_data       = get_userdata($planner_id);
    $planner_name = get_user_meta($planner_id, '_flp_firm_name', true)
                    ?: ($p_data ? $p_data->display_name : '');
    $logo_att_id  = (int) get_user_meta($planner_id, '_flp_logo_id', true);
    if ($logo_att_id) $planner_logo_url = wp_get_attachment_url($logo_att_id);
    $planner_logo_bg = get_user_meta($planner_id, '_flp_logo_bg', true) ?: 'light';
}
?>
<div class="lhp-root<?php echo $lhp_ms['can_write'] ? '' : ' lhp-readonly'; ?>" data-membership="<?php echo esc_attr($lhp_ms['state']); ?>">
<div class="lhp-toast-container position-fixed top-0 end-0 p-3" style="z-index:11000"></div>

<div class="lhp-portal-layout">
  <aside class="lhp-sidebar" id="lhp-sidebar">
    <div class="lhp-sidebar-header">
      <?php if ($planner_name): ?>
        <div class="lhp-sidebar-brand lhp-sidebar-brand-planner">
          <?php if ($planner_logo_url): ?>
            <img src="<?php echo esc_url($planner_logo_url); ?>"
                 alt="<?php echo esc_attr($planner_name); ?>"
                 class="lhp-sidebar-planner-logo lhp-logo-bg-<?php echo esc_attr($planner_logo_bg); ?>"
                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
            <span class="lhp-sidebar-planner-initials" style="display:none"><?php echo esc_html(strtoupper(substr($planner_name,0,1))); ?></span>
          <?php else: ?>
            <span class="lhp-sidebar-planner-initials"><?php echo esc_html(strtoupper(substr($planner_name,0,1))); ?></span>
          <?php endif; ?>
          <span><?php echo esc_html($planner_name); ?></span>
        </div>
      <?php else: ?>
        <div class="lhp-sidebar-brand"><i class="bi bi-house-heart-fill lhp-brand-icon-sm"></i><span>Family Lighthouse</span></div>
      <?php endif; ?>
      <button class="lhp-sidebar-toggle d-xl-none" id="lhp-sidebar-close" aria-label="Close sidebar"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="lhp-sidebar-user">
      <div class="lhp-sidebar-user-card">
        <div class="lhp-avatar-sm"><?php echo esc_html($initials); ?></div>
        <div class="lhp-sidebar-user-info">
          <div class="lhp-sidebar-user-name lhp-text-truncate"><?php echo esc_html($user->display_name); ?></div>
        </div>
      </div>
    </div>
    <nav class="lhp-sidebar-nav">
      <div class="lhp-sidebar-nav-label">Navigation</div>
      <a href="#" class="lhp-nav-item active" data-view="my-records"><i class="bi bi-collection-fill"></i><span>My Family Lighthouse</span></a>
      <a href="#" class="lhp-nav-item" data-view="my-profile"><i class="bi bi-person-circle"></i><span>My Profile</span></a>
      <?php if ($lhp_ms['state'] !== 'off') : ?>
        <a href="#" class="lhp-nav-item" data-view="my-billing"><i class="bi bi-credit-card-fill"></i><span>Billing</span></a>
      <?php endif; ?>
      <?php if (LH_Keyholder::records_for($user->ID)) : ?>
        <a href="<?php echo esc_url(add_query_arg('view', 'keyholder', home_url('/delegated-dashboard/'))); ?>" class="lhp-nav-item"><i class="bi bi-key-fill"></i><span>Keyholder</span></a>
      <?php endif; ?>
      <?php if (LH_Access::shared_record_count($user->ID, false)) : ?>
        <a href="<?php echo esc_url(add_query_arg('view', 'shared', home_url('/delegated-dashboard/'))); ?>" class="lhp-nav-item"><i class="bi bi-folder-symlink-fill"></i><span>Shared with me</span></a>
      <?php endif; ?>
    </nav>
    <div class="lhp-sidebar-footer">
      <button class="lhp-nav-item lhp-logout-btn w-100 border-0 bg-transparent text-start" id="lhp-logout">
        <i class="bi bi-box-arrow-left"></i><span>Sign Out</span>
      </button>
      <?php if ($planner_name): ?>
        <div class="lhp-sidebar-powered">
          <i class="bi bi-house-heart-fill me-1"></i>Powered by Family Lighthouse
        </div>
      <?php endif; ?>
    </div>
  </aside>
  <div class="lhp-sidebar-backdrop d-xl-none" id="lhp-sidebar-backdrop"></div>
  <div class="lhp-topbar d-xl-none">
    <button class="lhp-topbar-menu" id="lhp-sidebar-open"><i class="bi bi-list"></i></button>
    <div class="lhp-topbar-brand"><i class="bi bi-house-heart-fill"></i> My Family Lighthouse</div>
    <div class="lhp-avatar-sm"><?php echo esc_html($initials); ?></div>
  </div>

  <main class="lhp-main-content">
    <input type="hidden" id="lhp-my-record-id" value="<?php echo esc_attr($record_id); ?>">
    <?php if (get_user_meta($user->ID, '_flp_email_unverified', true)) : ?>
      <div class="lhp-ms-banner lhp-verify-banner" role="status" id="lhp-verify-banner">
        <i class="bi bi-envelope-check"></i>
        <div><strong>Please confirm your email address.</strong> We sent a link to <?php echo esc_html($user->user_email); ?>. Open it to confirm this is your address. You can keep using your Family Lighthouse in the meantime.</div>
        <button type="button" class="btn lhp-btn-primary-solid btn-sm" id="lhp-resend-verify">Send the email again</button>
      </div>
    <?php elseif (isset($_GET['lhp_verified']) && $_GET['lhp_verified'] === '1') : ?>
      <div class="lhp-ms-banner lhp-ms-banner-start" role="status"><i class="bi bi-check-circle-fill"></i><div><strong>Thank you. Your email address is confirmed.</strong></div></div>
    <?php endif; ?>
    <?php if ($lhp_ms['state'] === 'ended') : ?>
      <div class="lhp-ms-banner" role="status">
        <i class="bi bi-lock-fill"></i>
        <div><strong>Your membership has ended.</strong> Your Family Lighthouse is read-only. Renew to add or change anything. Nothing has been deleted.</div>
        <button type="button" class="btn lhp-btn-primary-solid btn-sm lhp-ms-go-billing">Renew</button>
      </div>
    <?php elseif (in_array($lhp_ms['state'], ['none', 'pending'], true)) : ?>
      <div class="lhp-ms-banner lhp-ms-banner-start" role="status">
        <i class="bi bi-stars"></i>
        <div><strong>Choose a plan to start your 14-day free trial.</strong> You can look around, but you can add or change things only once your trial has started.</div>
        <button type="button" class="btn lhp-btn-primary-solid btn-sm lhp-ms-go-billing">Choose plan</button>
      </div>
    <?php endif; ?>

    <!-- ── MY RECORDS LIST ───────────────────────────────── -->
    <div class="lhp-view active" id="view-my-records">
      <div class="lhp-page-header">
        <div><h1 class="lhp-page-title">My Family Lighthouse</h1></div>
      </div>
      <div id="my-records-grid" class="row g-3">
        <div class="col-12 text-center py-5 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</div>
      </div>
    </div>

    <!-- ── SINGLE RECORD DETAIL (section cards) ──────────── -->
    <div class="lhp-view" id="view-my-record">
      <div class="lhp-page-header">
        <div>
          <h1 class="lhp-page-title" id="active-record-title">My Family Lighthouse</h1>
          <p class="lhp-page-sub mb-0" id="active-record-created" style="display:none;align-items:center;gap:6px"><i class="bi bi-calendar2-check-fill" style="color:var(--lhp-primary);font-size:18px;line-height:1;flex-shrink:0"></i><span></span></p>
        </div>
        <div>
          <button class="btn lhp-btn-primary-solid" id="lhp-parent-review-btn" title="View a complete read-only summary of this Family Lighthouse">
            <i class="bi bi-clipboard2-check-fill me-2"></i>Review Full Family Lighthouse
          </button>
          <button type="button" class="btn btn-outline-primary ms-1" data-bs-toggle="modal" data-bs-target="#lhp-who-can-see-modal">
            <i class="bi bi-eye me-2"></i>Who can see what?
          </button>
        </div>
      </div>
      <div class="row g-3" id="lhp-sections-grid">
        <div class="col-12 text-center py-5 text-muted"><span class="spinner-border spinner-border-sm text-primary me-2"></span>Loading…</div>
      </div>
      <div class="lhp-legal-note mt-4"><i class="bi bi-info-circle-fill me-2 text-muted"></i>This Family Lighthouse is <strong>not a will</strong> and is not a legal document.</div>
    </div>

    <!-- ── PROFILE ────────────────────────────────────────── -->
    <div class="lhp-view" id="view-my-profile">
      <div class="lhp-page-header"><div><h1 class="lhp-page-title">My Profile</h1><p class="lhp-page-sub">Manage your account, password, and co-owner</p></div></div>
      <div class="row g-3">

        <!-- Left: Account Details (expands full-width for owner2 users) -->
        <div class="col-md-6" id="ppar-account-col">
          <div class="lhp-card h-100">
            <div class="lhp-card-section-title"><i class="bi bi-person-circle me-2"></i>Account</div>
            <div class="mb-3"><label class="form-label fw-semibold" for="ppar-name">Full Name</label><div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span><input type="text" class="form-control" id="ppar-name"></div></div>
            <div class="mb-3"><label class="form-label fw-semibold" for="ppar-email">Email <small class="text-muted">(read only)</small></label><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" class="form-control" id="ppar-email" readonly></div></div>
            <div class="mb-3"><label class="form-label fw-semibold" for="ppar-phone">Phone</label><div class="input-group"><span class="input-group-text"><i class="bi bi-telephone"></i></span><input type="tel" class="form-control" id="ppar-phone"></div></div>
            <div class="form-check form-switch lhp-big-switch mb-3">
              <input class="form-check-input" type="checkbox" role="switch" id="ppar-reminders" checked>
              <label class="form-check-label" for="ppar-reminders"><strong>Email reminders</strong><span>Send me a friendly reminder every 15 days until my first sections are filled in</span></label>
            </div>
            <div class="lhp-profile-actions">
              <button class="btn lhp-btn-primary-solid" id="lhp-save-pprofile"><i class="bi bi-check-circle me-2"></i>Save Profile</button>
              <button class="btn btn-outline-secondary" id="lhp-show-pass-form"><i class="bi bi-key-fill me-2"></i>Change Password</button>
            </div>
            <div id="ppar-pass-form" class="lhp-pass-panel" style="display:none">
              <div class="mb-3">
                <label class="form-label fw-semibold" for="ppar-new-pass">New Password</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi bi-lock"></i></span>
                  <input type="password" class="form-control" id="ppar-new-pass" placeholder="8+ characters, letters and numbers" autocomplete="new-password">
                  <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="ppar-new-pass" tabindex="-1"><i class="bi bi-eye"></i></button>
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold" for="ppar-confirm-pass">Confirm Password</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                  <input type="password" class="form-control" id="ppar-confirm-pass" placeholder="Repeat new password" autocomplete="new-password">
                  <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="ppar-confirm-pass" tabindex="-1"><i class="bi bi-eye"></i></button>
                </div>
              </div>
              <div class="alert alert-danger d-none py-2 small" id="ppar-pass-error" role="alert"></div>
              <div class="alert alert-success d-none py-2 small" id="ppar-pass-success" role="status"></div>
              <button class="btn lhp-btn-primary-solid btn-sm" id="lhp-change-pass"><i class="bi bi-lock-fill me-2"></i>Update Password</button>
              <button class="btn btn-outline-secondary btn-sm ms-1" id="lhp-cancel-pass"><i class="bi bi-x me-1"></i>Cancel</button>
            </div>
            <div class="lhp-profile-danger">
              <span>No longer need your account?</span>
              <button class="btn btn-link lhp-danger-link" id="lhp-delete-my-account"><i class="bi bi-trash me-1"></i>Delete Account</button>
            </div>

          </div>
        </div>

        <!-- Right: Co-Owner (hidden for owner2 users via JS) -->
        <div class="col-md-6" id="ppar-coowner-col">
          <div class="lhp-card h-100">
            <div class="lhp-card-section-title lhp-coowner-section-title"><i class="bi bi-person-plus-fill me-2"></i>Co-Owner <span class="text-muted fw-normal small">(optional)</span></div>
            <div id="ppar-owner2-status"></div>

            <!-- Shown when no co-owner set -->
            <div id="ppar-o2-empty" style="display:none">
              <p class="text-muted small mb-3 lhp-coowner-desc">No co-owner added yet. The co-owner will share full access to this Family Lighthouse with their own login (e.g. spouse, significant other, etc.).</p>
              <button class="btn lhp-btn-primary-solid btn-sm" id="ppar-o2-add-btn">
                <i class="bi bi-person-plus me-1"></i>Add Co-Owner
              </button>
            </div>

            <!-- Shown when co-owner is set (or being added) -->
            <div id="ppar-o2-fields" style="display:none">
              <div class="mb-2"><label class="form-label fw-semibold" for="ppar-o2-name">Full Name</label><div class="input-group"><span class="input-group-text"><i class="bi bi-person"></i></span><input type="text" class="form-control" id="ppar-o2-name"></div></div>
              <div class="mb-2"><label class="form-label fw-semibold" for="ppar-o2-email">Email</label><div class="input-group"><span class="input-group-text"><i class="bi bi-envelope"></i></span><input type="email" class="form-control" id="ppar-o2-email"></div></div>
              <div class="mb-2"><label class="form-label fw-semibold" for="ppar-o2-phone">Phone</label><div class="input-group"><span class="input-group-text"><i class="bi bi-telephone"></i></span><input type="tel" class="form-control" id="ppar-o2-phone"></div></div>
              <button class="btn lhp-btn-primary-solid btn-sm" id="lhp-save-o2-profile"><i class="bi bi-check-circle me-1"></i>Save Co-Owner</button>
              <button class="btn btn-outline-secondary btn-sm ms-1 d-none" id="lhp-resend-o2"><i class="bi bi-envelope-arrow-up me-1"></i>Resend Email</button>
              <button class="btn btn-outline-danger btn-sm ms-1 d-none" id="lhp-delete-o2"><i class="bi bi-trash me-1"></i>Delete Co-Owner</button>
              <button class="btn btn-outline-secondary btn-sm ms-1" id="ppar-o2-cancel-btn" style="display:none"><i class="bi bi-x me-1"></i>Cancel</button>
            </div>

            <div class="alert alert-success d-none mt-2 py-1 px-2 small" id="ppar-o2-success" role="status" aria-live="polite"></div>
            <div class="alert alert-danger d-none mt-2 py-1 px-2 small" id="ppar-o2-error" role="alert" aria-live="assertive"></div>
          </div>
        </div>

      </div>
    </div>

    <?php include LHP_DIR . 'templates/tmpl-billing.php'; ?>

  </main>
</div>

<!-- ═══ MODAL: Section Edit ═════════════════════════════ -->
<div class="modal fade" id="lhp-section-modal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <h5 class="modal-title" id="section-modal-title">Edit Section</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body lhp-modal-body" id="section-modal-body"></div>
      <div class="modal-footer">
        <div class="alert alert-danger d-none mb-0 py-2 flex-grow-1" id="section-save-error" role="alert" aria-live="assertive"></div>
        <div class="alert alert-success d-none mb-0 py-2 flex-grow-1" id="section-save-success" role="status" aria-live="polite"></div>
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn lhp-btn-primary-solid" id="lhp-save-section"><i class="bi bi-check-circle me-2"></i>Save Changes</button>
      </div>
    </div>
  </div>
</div>

<!-- ═══ MODAL: Confirm Delete ════════════════════════════ -->
<div class="modal fade" id="lhp-who-can-see-modal" tabindex="-1" aria-hidden="true" aria-labelledby="lhp-who-can-see-title">
  <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <h5 class="modal-title" id="lhp-who-can-see-title"><i class="bi bi-eye me-2"></i>Who can see what, and when</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body lhp-modal-body">
        <div class="table-responsive">
          <table class="table align-middle mb-3">
            <thead><tr><th>Who</th><th>Can see</th><th>When</th></tr></thead>
            <tbody>
              <tr><td class="fw-semibold">Co-owner</td><td>Everything in your Family Lighthouse. Has their own login and can edit.</td><td>As soon as they accept your invite</td></tr>
              <tr><td class="fw-semibold">Person set to &ldquo;view at any time&rdquo;</td><td>Your Family Lighthouse, view only.</td><td>As soon as you add them in Access Privileges</td></tr>
              <tr><td class="fw-semibold">Person set to &ldquo;view after I have passed away&rdquo;</td><td>Your Family Lighthouse, view only.</td><td>Only after your Keyholder unlocks access</td></tr>
              <tr><td class="fw-semibold">Keyholder</td><td>No details of your Family Lighthouse. Their only job is to open it for your beneficiaries by pressing &ldquo;Unlock&rdquo; when the time comes. No death certificate is needed.</td><td>Only to unlock it, and only when the time comes</td></tr>
              <tr><td class="fw-semibold">Person set to &ldquo;Do Not Grant Access&rdquo;</td><td>Nothing. They stay in your Beneficiaries list, so you can still leave them gifts and messages, but they cannot open your Family Lighthouse.</td><td>Never</td></tr>
              <tr><td class="fw-semibold">Everyone else</td><td>Nothing.</td><td>Never</td></tr>
            </tbody>
          </table>
        </div>
        <p class="text-muted small mb-0">You can change or remove anyone's access at any time in <strong>Access Privileges</strong>.</p>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="lhp-confirm-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <h5 class="modal-title"><i class="bi bi-exclamation-triangle me-2"></i>Confirm Delete</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body lhp-modal-body">
        <p id="confirm-modal-msg" class="mb-0"></p>
        <input type="hidden" id="confirm-delete-id">
        <input type="hidden" id="confirm-delete-type">
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-danger" id="lhp-confirm-ok">
          <span class="btn-label"><i class="bi bi-trash me-1"></i>Delete</span>
          <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ═══ MODAL: Create New Record ════════════════════════ -->

<!-- ═══ MODAL: Full Record Review (Parent) ════════════════════ -->
<div class="modal fade" id="lhp-record-detail-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <div>
          <h5 class="modal-title" id="rd-modal-title">Family Lighthouse Review</h5>
          <p class="text-white-50 small mb-0" id="rd-modal-sub">Everything you have added, in one place.</p>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body lhp-modal-body" id="rd-modal-body">
        <div class="text-center py-5"><div class="spinner-border text-primary"></div></div>
      </div>
    </div>
  </div>
</div>


<!-- ═══ MODAL: Death Verification (Access People) ══════════ -->
<div class="modal fade" id="lhp-death-verify-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <h5 class="modal-title"><i class="bi bi-file-earmark-medical me-2"></i>Verify &amp; Activate Access</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body lhp-modal-body">
        <div class="alert alert-warning d-flex gap-2 align-items-start mb-3">
          <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1"></i>
          <span>Activating access transfers this Family Lighthouse to the designated person. Upload a verification document (death certificate, obituary, or legal notice) to confirm the owner has passed.</span>
        </div>
        <input type="hidden" id="dv-entry-id">
        <input type="hidden" id="dv-entry-type" value="access_person">
        <input type="hidden" id="dv-record-id-dv" value="0">
        <div class="mb-3">
          <label class="form-label fw-semibold">Verification Document <span class="text-danger">*</span></label>
          <div class="lhp-upload-drop-zone" id="dv-drop-zone">
            <i class="bi bi-file-earmark-arrow-up fs-3 text-muted mb-2 d-block"></i>
            <div class="text-muted small">Drag &amp; drop or <span class="lhp-link" id="dv-browse-trigger">browse</span></div>
            <div class="text-muted" style="font-size:11px">PDF, JPG, PNG — max 10 MB</div>
            <input type="file" id="dv-file-input" accept=".pdf,.jpg,.jpeg,.png" class="d-none">
          </div>
          <div id="dv-file-preview" class="mt-2 d-none">
            <div class="d-flex align-items-center gap-2 p-2 border rounded">
              <i class="bi bi-file-earmark-check text-success"></i>
              <span id="dv-file-name" class="small fw-semibold text-truncate flex-grow-1"></span>
              <button type="button" class="btn btn-sm btn-link text-danger p-0" id="dv-file-clear" aria-label="Remove file"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            </div>
          </div>
          <div class="text-danger small mt-1 d-none" id="dv-file-error">Please attach a verification document before activating.</div>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold">Notes <span class="text-muted fw-normal">(optional)</span></label>
          <textarea class="form-control" id="dv-notes" rows="2" placeholder="e.g. Death certificate issued by County of LA, dated June 2026"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn lhp-btn-primary-solid" id="dv-confirm-btn" type="button">
          <span class="btn-label"><i class="bi bi-check-circle me-1"></i>Confirm &amp; Activate</span>
          <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ═══ MODAL: Welcome (Invite) ═══════════════════════ -->
<div class="modal fade" id="lhp-welcome-modal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog modal-dialog-centered" style="max-width:480px">
    <div class="modal-content lhp-modal-content">
      <div class="modal-header lhp-modal-header">
        <h5 class="modal-title"><i class="bi bi-house-heart-fill me-2"></i>Welcome to Our Family Lighthouse</h5>
      </div>
      <div class="modal-body lhp-modal-body">
        <div class="text-center mb-4">
          <div style="font-size:3rem;line-height:1;margin-bottom:12px">🏠</div>
          <h4 class="fw-bold mb-1" id="lhp-welcome-heading">You've been invited!</h4>
          <p class="text-muted mb-0" id="lhp-welcome-subtext"></p>
        </div>
        <hr class="my-3">
        <p class="fw-semibold mb-2">Create your password to secure your account:</p>
        <div class="mb-3">
          <label class="form-label fw-semibold" for="welcome-pass">New Password <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="welcome-pass" placeholder="8+ characters, letters and numbers">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="welcome-pass" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold" for="welcome-pass2">Confirm Password <span class="text-danger">*</span></label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
            <input type="password" class="form-control" id="welcome-pass2" placeholder="Repeat password">
            <button class="btn btn-outline-secondary lhp-toggle-pass" type="button" data-target="welcome-pass2" tabindex="-1"><i class="bi bi-eye"></i></button>
          </div>
        </div>
        <div class="alert alert-danger d-none" id="welcome-error" role="alert" aria-live="assertive"></div>
        <div class="alert alert-success d-none" id="welcome-success" role="status" aria-live="polite"></div>
      </div>
      <div class="modal-footer">
        <button class="btn lhp-btn-primary-solid w-100" id="lhp-welcome-save-pass">
          <span class="btn-label"><i class="bi bi-check-circle me-2"></i>Set Password &amp; Enter My Family Lighthouse</span>
          <span class="btn-loading d-none"><span class="spinner-border spinner-border-sm"></span></span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ═══ MODAL: Confirm Delete Account / Remove Co-Owner ═══ -->
<div class="modal fade lhp-danger-modal" id="lhp-confirm-del-profile-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <button type="button" class="btn-close lhp-danger-close" data-bs-dismiss="modal" aria-label="Close"></button>
      <div class="lhp-danger-body">
        <div class="lhp-danger-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
        <h5 class="lhp-danger-title" id="lhp-del-profile-title">Delete Account</h5>
        <p class="lhp-danger-lead">Delete <strong id="lhp-del-profile-name"></strong>?<br>This <strong>cannot be undone</strong>.</p>
        <div class="lhp-danger-detail"><i class="bi bi-info-circle-fill"></i><span id="lhp-del-profile-detail"></span></div>
        <input type="hidden" id="lhp-del-profile-id">
      </div>
      <div class="lhp-danger-actions">
        <button type="button" class="btn lhp-danger-cancel" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn lhp-danger-confirm" id="lhp-confirm-del-profile"><i class="bi bi-trash3 me-2"></i><span id="lhp-del-profile-btn">Delete Account</span></button>
      </div>
    </div>
  </div>
</div>

<script>
window.lhpInviteConfig = {
  isNewInvite:  <?php echo $lhp_is_new_invite; ?>,
  needsPassword:<?php echo $lhp_needs_pass; ?>,
  invitedBy:    "<?php echo $lhp_invited_by; ?>"
};
</script>

</div><!-- .lhp-root -->
