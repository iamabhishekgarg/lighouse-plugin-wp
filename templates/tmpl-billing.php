<?php
/**
 * Billing view on the owner dashboard. Included from tmpl-parent-dashboard.php with
 * $lhp_ms (LH_Membership::for_dashboard) and $user in scope.
 * The plan picker, cancel / renew / change / card forms are Paid Member Subscriptions' own.
 */
if (empty($lhp_ms) || $lhp_ms['state'] === 'off') return;
$ms        = $lhp_ms;
$plan_ids  = implode(',', LH_Membership::plan_ids());
$is_mine   = !empty($ms['payer_id']) && (int) $ms['payer_id'] === (int) $user->ID;
$labels    = [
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
?>
<div class="lhp-view" id="view-my-billing">
  <div class="lhp-page-header"><div>
    <h1 class="lhp-page-title">Billing</h1>
    <p class="lhp-page-sub">Your plan, payments and card</p>
  </div></div>

  <?php if (in_array($ms['state'], ['none', 'pending'], true)) : ?>
    <div class="lhp-card lhp-ms-choose">
      <div class="lhp-card-section-title"><i class="bi bi-stars me-2"></i>Choose your plan</div>
      <p class="text-muted mb-3">Both plans start with a <strong>14-day free trial</strong>. Your card is added now and charged only when the trial ends. You can cancel any time before that.</p>
      <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
    </div>

  <?php else : ?>
    <div class="lhp-card lhp-ms-summary">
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
          <dt>Next payment</dt><dd><?php echo esc_html(LH_Membership::format_date($ms['next_payment'])); ?><?php echo $amount ? ' · ' . wp_kses_post($amount) : ''; ?></dd>
        <?php endif; ?>
        <?php if ($ms['state'] === 'canceled' && LH_Membership::format_date($ms['expires'])) : ?>
          <dt>Access until</dt><dd><?php echo esc_html(LH_Membership::format_date($ms['expires'])); ?> (no more payments)</dd>
        <?php endif; ?>
        <?php if ($ms['state'] === 'ended') : ?>
          <dt>Status</dt><dd>Your Lighthouse is read-only. Renew to make changes again. Nothing has been deleted.</dd>
        <?php endif; ?>
        <dt>Paid by</dt><dd><?php echo $is_mine ? 'You' : esc_html($ms['payer_name']); ?></dd>
      </dl>
    </div>

    <?php if ($is_mine) : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-credit-card-2-front me-2"></i>Manage plan</div>
        <p class="text-muted small mb-3">Switch between Monthly and Yearly, update your card, cancel, or renew.</p>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-account show_tabs="no"]'); ?></div>
      </div>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-receipt me-2"></i>Payment history</div>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-payment-history]'); ?></div>
      </div>
    <?php elseif ($ms['state'] === 'ended') : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-arrow-repeat me-2"></i>Renew</div>
        <p class="text-muted small mb-3">The plan was paid by <?php echo esc_html($ms['payer_name']); ?>. You can renew it yourself by choosing a plan below.</p>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
      </div>
    <?php else : ?>
      <p class="text-muted small mt-3"><i class="bi bi-info-circle me-1"></i>This plan is paid by <?php echo esc_html($ms['payer_name']); ?>. Only they can change the plan or card.</p>
    <?php endif; ?>
  <?php endif; ?>
</div>
