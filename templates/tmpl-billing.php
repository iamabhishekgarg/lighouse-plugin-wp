<?php
/**
 * Billing view on the owner dashboard. Included from tmpl-parent-dashboard.php with
 * $lhp_ms (LH_Membership::for_dashboard) and $user in scope.
 *
 * The buttons are ours; each one opens Paid Member Subscriptions' own confirm / checkout
 * form (cancel, switch plan, update card, renew), which PMS processes on submit.
 */
if (empty($lhp_ms) || $lhp_ms['state'] === 'off') return;
$ms       = $lhp_ms;
$plan_ids = implode(',', LH_Membership::plan_ids());
$is_mine  = !empty($ms['payer_id']) && (int) $ms['payer_id'] === (int) $user->ID;
$b        = $is_mine ? LH_Membership::billing_actions($ms) : [];
$action   = $is_mine ? sanitize_key($_GET['pms-action'] ?? '') : '';
$card     = $is_mine ? LH_Membership::card($ms) : [];
$history  = $is_mine ? LH_Membership::payment_history($user->ID) : [];
$notices  = LH_Membership::notices();
// Once PMS has carried out the step (e.g. "Your subscription has been cancelled"), show the plain Billing view again
if ($action && array_filter($notices, function ($n) { return $n['type'] === 'success'; })) $action = '';
$labels   = [
    'none'     => ['No plan yet', 'lhp-ms-chip-muted'],
    'pending'  => ['Checkout not finished', 'lhp-ms-chip-warn'],
    'trial'    => ['Free trial', 'lhp-ms-chip-ok'],
    'active'   => ['Active', 'lhp-ms-chip-ok'],
    'canceled' => ['Cancelled', 'lhp-ms-chip-warn'],
    'ended'    => ['Ended', 'lhp-ms-chip-bad'],
];
[$chip_text, $chip_class] = $labels[$ms['state']] ?? ['', ''];
$amount = isset($ms['amount']) ? LH_Membership::format_amount($ms['amount'], $ms['currency']) : '';
$per    = ($ms['plan_key'] ?? '') === 'yearly' ? 'year' : 'month';
$back   = remove_query_arg(['pms-action', 'subscription_id', 'subscription_plan', 'subscription_target_plan', 'current_context', 'pmstkn']);
$action_titles = [
    'cancel_subscription'   => 'Cancel your plan',
    'change_subscription'   => 'Switch plan',
    'update_payment_method' => 'Update your card',
    'renew_subscription'    => 'Renew your plan',
];
?>
<div class="lhp-view" id="view-my-billing">
  <div class="lhp-page-header"><div>
    <h1 class="lhp-page-title">Billing</h1>
    <p class="lhp-page-sub">Your plan, card and payments</p>
  </div></div>

  <?php foreach ($notices as $n) : ?>
    <div class="alert alert-<?php echo $n['type'] === 'error' ? 'danger' : 'success'; ?> py-2" role="<?php echo $n['type'] === 'error' ? 'alert' : 'status'; ?>"><?php echo wp_kses_post($n['text']); ?></div>
  <?php endforeach; ?>

  <?php if (in_array($ms['state'], ['none', 'pending'], true)) : ?>
    <div class="lhp-card lhp-ms-choose">
      <div class="lhp-card-section-title"><i class="bi bi-stars me-2"></i>Choose your plan</div>
      <p class="text-muted mb-3">Both plans start with a <strong>14-day free trial</strong>. Your card is added now and charged only when the trial ends. You can cancel any time before that.</p>
      <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
    </div>

  <?php elseif ($action && isset($action_titles[$action])) : ?>
    <!-- One PMS step: confirm cancel, pick the new plan, enter a new card, or pay to renew -->
    <div class="lhp-card lhp-ms-step">
      <div class="lhp-card-section-title"><i class="bi bi-credit-card-2-front me-2"></i><?php echo esc_html($action_titles[$action]); ?></div>
      <?php if ($action === 'cancel_subscription') : ?>
        <p class="text-muted small mb-3">No more payments will be taken. You keep full access until <?php echo esc_html(LH_Membership::format_date($ms['state'] === 'trial' ? $ms['trial_end'] : $ms['next_payment']) ?: 'the end of the period you paid for'); ?>. After that your Lighthouse becomes read-only until you renew. Nothing is deleted.</p>
      <?php endif; ?>
      <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-account show_tabs="no"]'); ?></div>
      <a class="btn btn-link px-0 mt-2" href="<?php echo esc_url($back); ?>"><i class="bi bi-arrow-left me-1"></i>Back to Billing</a>
    </div>

  <?php else : ?>
    <div class="row g-3">
      <div class="col-lg-7">
        <div class="lhp-card lhp-ms-summary h-100">
          <div class="lhp-ms-summary-head">
            <div>
              <div class="lhp-ms-plan"><?php echo esc_html($ms['plan'] ?: 'Plan'); ?> plan</div>
              <?php if ($amount) : ?><div class="lhp-ms-price"><?php echo wp_kses_post($amount); ?> / <?php echo esc_html($per); ?></div><?php endif; ?>
            </div>
            <span class="lhp-ms-chip <?php echo esc_attr($chip_class); ?>"><?php echo esc_html($chip_text); ?></span>
          </div>
          <dl class="lhp-ms-facts">
            <?php if ($ms['state'] === 'trial' && LH_Membership::format_date($ms['trial_end'])) : ?>
              <dt>Trial ends</dt><dd><?php echo esc_html(LH_Membership::format_date($ms['trial_end'])); ?></dd>
            <?php endif; ?>
            <?php if (in_array($ms['state'], ['trial', 'active'], true) && LH_Membership::format_date($ms['next_payment'])) : ?>
              <dt><?php echo $ms['state'] === 'trial' ? 'First payment' : 'Next payment'; ?></dt><dd><?php echo esc_html(LH_Membership::format_date($ms['next_payment'])); ?><?php echo $amount ? ' · ' . wp_kses_post($amount) : ''; ?></dd>
            <?php endif; ?>
            <?php if ($ms['state'] === 'canceled' && LH_Membership::format_date($ms['expires'])) : ?>
              <dt>Access until</dt><dd><?php echo esc_html(LH_Membership::format_date($ms['expires'])); ?>. No more payments will be taken.</dd>
            <?php endif; ?>
            <?php if ($ms['state'] === 'ended') : ?>
              <dt>Status</dt><dd>Your Lighthouse is read-only. Renew to make changes again. Nothing has been deleted.</dd>
            <?php endif; ?>
            <dt>Paid by</dt><dd><?php echo $is_mine ? 'You' : esc_html($ms['payer_name']); ?></dd>
          </dl>

          <?php if ($is_mine && $b) : ?>
            <div class="lhp-ms-actions">
              <?php if (!empty($b['renew'])) : ?>
                <a class="btn lhp-btn-primary-solid" href="<?php echo esc_url($b['renew']); ?>"><i class="bi bi-arrow-repeat me-1"></i>Renew <?php echo esc_html($ms['plan']); ?></a>
              <?php endif; ?>
              <?php if (!empty($b['switch'])) : ?>
                <a class="btn btn-outline-primary" href="<?php echo esc_url($b['switch']['url']); ?>"><i class="bi bi-arrow-left-right me-1"></i>Switch to <?php echo esc_html($b['switch']['name']); ?></a>
              <?php endif; ?>
              <?php if (!empty($b['cancel'])) : ?>
                <a class="btn btn-outline-danger" href="<?php echo esc_url($b['cancel']); ?>"><i class="bi bi-x-circle me-1"></i>Cancel plan</a>
              <?php endif; ?>
            </div>
          <?php elseif (!$is_mine && in_array($ms['state'], ['trial', 'active', 'canceled'], true)) : ?>
            <p class="text-muted small mt-3 mb-0"><i class="bi bi-info-circle me-1"></i>Only <?php echo esc_html($ms['payer_name']); ?> can change this plan or its card.</p>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($is_mine) : ?>
        <div class="col-lg-5">
          <div class="lhp-card h-100">
            <div class="lhp-card-section-title"><i class="bi bi-credit-card me-2"></i>Card</div>
            <?php if ($card) : ?>
              <div class="lhp-ms-card">
                <i class="bi bi-credit-card-2-back"></i>
                <div>
                  <div class="fw-semibold"><?php echo esc_html($card['brand']); ?> ending in <?php echo esc_html($card['last4']); ?></div>
                  <?php if ($card['expires']) : ?><div class="text-muted small">Expires <?php echo esc_html($card['expires']); ?></div><?php endif; ?>
                </div>
              </div>
            <?php else : ?>
              <p class="text-muted small mb-3">No card details saved yet.</p>
            <?php endif; ?>
            <?php if (!empty($b['card'])) : ?>
              <a class="btn btn-outline-primary btn-sm mt-3" href="<?php echo esc_url($b['card']); ?>"><i class="bi bi-pencil me-1"></i>Update card</a>
            <?php endif; ?>
            <p class="text-muted small mt-3 mb-0">Card details are kept by Stripe, not on this website.</p>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$is_mine && $ms['state'] === 'ended') : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-arrow-repeat me-2"></i>Renew</div>
        <p class="text-muted small mb-3">The plan was paid by <?php echo esc_html($ms['payer_name']); ?>. You can start a plan yourself below.</p>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
      </div>
    <?php elseif ($is_mine && $ms['state'] === 'ended' && empty($b['renew'])) : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-arrow-repeat me-2"></i>Start a new plan</div>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
      </div>
    <?php endif; ?>

    <?php if ($is_mine) : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-receipt me-2"></i>Payment history</div>
        <?php if ($history) : ?>
          <div class="table-responsive">
            <table class="table lhp-ms-history mb-0">
              <thead><tr><th>Date</th><th>Plan</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
              <tbody>
                <?php foreach ($history as $p) : ?>
                  <tr>
                    <td><?php echo esc_html($p['date']); ?></td>
                    <td><?php echo esc_html($p['plan']); ?></td>
                    <td class="text-end"><?php echo wp_kses_post($p['amount']); ?></td>
                    <td><span class="lhp-ms-chip <?php echo esc_attr($p['chip']); ?>"><?php echo esc_html($p['status']); ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else : ?>
          <p class="text-muted small mb-0">No payments yet<?php echo $ms['state'] === 'trial' ? '. Your first payment is taken when the trial ends.' : '.'; ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
