<?php
/**
 * Billing view on the owner dashboard. Included from tmpl-parent-dashboard.php with
 * $lhp_ms (LH_Membership::for_dashboard) and $user in scope.
 *
 * Switch / resume / renew use the card already saved on the plan (our own steps, see
 * LH_Membership::handle_saved_card_action). Cancel, a new card, or paying with a
 * different card open Paid Member Subscriptions' own step inside Billing.
 */
if (empty($lhp_ms) || $lhp_ms['state'] === 'off') return;
$ms       = $lhp_ms;
$plan_ids = implode(',', LH_Membership::plan_ids());
$is_mine  = !empty($ms['payer_id']) && (int) $ms['payer_id'] === (int) $user->ID;
$b        = $is_mine ? LH_Membership::billing_actions($ms) : [];
$sv       = $is_mine ? LH_Membership::saved_card_steps($ms) : [];
$card     = $is_mine ? LH_Membership::card($ms) : [];
$history  = $is_mine ? LH_Membership::payment_history($user->ID) : [];
$notices  = LH_Membership::notices();
$action   = $is_mine ? sanitize_key($_GET['pms-action'] ?? '') : '';
$own_step = $is_mine ? sanitize_key($_GET['lhp_ms'] ?? '') : '';
if (!isset($sv[$own_step])) $own_step = '';
// Messages after our own saved-card steps
$done_msgs = [
    'switched' => 'Your plan has been switched. The new price applies from your next payment date.',
    'resumed'  => 'Your plan is active again. Nothing was charged today.',
    'renewed'  => 'Payment received. Your plan is active again and you can edit your Family Lighthouse.',
];
$err_msgs = [
    'card_declined' => 'Your saved card was declined, so nothing changed. Try again with a different card.',
    'renew_failed'  => 'We could not renew the plan. Please try again.',
    'not_allowed'   => 'That change is not available for your plan right now.',
];
if (!empty($_GET['lhp_ms_done']) && isset($done_msgs[$_GET['lhp_ms_done']])) $notices[] = ['type' => 'success', 'text' => $done_msgs[$_GET['lhp_ms_done']]];
if (!empty($_GET['lhp_ms_err']) && isset($err_msgs[$_GET['lhp_ms_err']])) $notices[] = ['type' => 'error', 'text' => $err_msgs[$_GET['lhp_ms_err']]];
// Once PMS has carried out its step (e.g. "Your subscription has been cancelled"), show the plain Billing view again
if ($action && array_filter($notices, function ($n) { return $n['type'] === 'success'; })) $action = '';
$labels   = [
    'none'     => ['No plan yet', 'lhp-ms-chip-muted', 'bi-dash-circle'],
    'pending'  => ['Checkout not finished', 'lhp-ms-chip-warn', 'bi-hourglass-split'],
    'trial'    => ['Free trial', 'lhp-ms-chip-ok', 'bi-gift'],
    'active'   => ['Active', 'lhp-ms-chip-ok', 'bi-check-circle-fill'],
    'canceled' => ['Cancelled', 'lhp-ms-chip-warn', 'bi-x-circle'],
    'ended'    => ['Ended', 'lhp-ms-chip-bad', 'bi-lock-fill'],
];
[$chip_text, $chip_class, $chip_icon] = $labels[$ms['state']] ?? ['', '', ''];
$amount = isset($ms['amount']) ? LH_Membership::format_amount($ms['amount'], $ms['currency']) : '';
$per    = ($ms['plan_key'] ?? '') === 'yearly' ? 'year' : 'month';
$plain  = function ($html) { return wp_strip_all_tags(html_entity_decode((string) $html)); };
// "Back to Billing" lands on the Billing view again (lhp_view=billing is read by portal.js)
$back   = add_query_arg('lhp_view', 'billing', remove_query_arg(['pms-action', 'subscription_id', 'subscription_plan', 'subscription_target_plan', 'current_context', 'pmstkn', 'lhp_ms', 'lhp_ms_done', 'lhp_ms_err']));
$card_line = $card ? $card['brand'] . ' •••• ' . $card['last4'] : '';
$pms_steps = [
    'cancel_subscription'   => ['Cancel your plan', 'bi-x-circle', 'lhp-ms-step-danger'],
    'change_subscription'   => ['Switch plan', 'bi-arrow-left-right', ''],
    'update_payment_method' => ['Update your card', 'bi-credit-card', ''],
    'renew_subscription'    => ['Renew with a different card', 'bi-arrow-repeat', ''],
];
// Compact facts under the price
$facts = [];
if ($ms['state'] === 'trial' && LH_Membership::format_date($ms['trial_end'] ?? '')) $facts[] = ['Trial ends', LH_Membership::format_date($ms['trial_end'])];
if (in_array($ms['state'], ['trial', 'active'], true) && LH_Membership::format_date($ms['next_payment'] ?? '')) $facts[] = [$ms['state'] === 'trial' ? 'First payment' : 'Next payment', LH_Membership::format_date($ms['next_payment']) . ($amount ? ' · ' . $plain($amount) : '')];
if ($ms['state'] === 'canceled' && LH_Membership::format_date($ms['expires'] ?? '')) $facts[] = ['Full access until', LH_Membership::format_date($ms['expires'])];
if (!in_array($ms['state'], ['none', 'pending'], true)) $facts[] = ['Paid by', $is_mine ? 'You' : $ms['payer_name']];
$other = LH_Membership::other_plan($ms);
$cards = $is_mine && !in_array($ms['state'], ['none', 'pending'], true) ? LH_Billing::cards_for_view($ms) : [];
$popup = $is_mine && $cards; // pop-ups need a Stripe customer with at least one saved card
$plans_js = [];
foreach (LH_Membership::plans() as $k => $pid) {
    $pp = pms_get_subscription_plan($pid);
    if ($pp) $plans_js[] = ['key' => $k, 'name' => $pp->name, 'price' => $plain(LH_Membership::format_amount($pp->price, $ms['currency'] ?? 'USD')), 'per' => $pp->duration_unit === 'year' ? 'year' : 'month'];
}
$ms_js = $popup ? [
    'state'   => $ms['state'],
    'plan'    => $ms['plan_key'] ?? '',
    'planName'=> $ms['plan'] ?? '',
    'amount'  => $plain($amount),
    'per'     => $per,
    'next'    => LH_Membership::format_date($ms['next_payment'] ?? ''),
    'expires' => LH_Membership::format_date($ms['expires'] ?? ''),
    'trialEnd'=> $ms['state'] === 'trial' ? LH_Membership::format_date($ms['trial_end'] ?? '') : '',
    'plans'   => $plans_js,
    'cards'   => $cards,
] : null;
?>
<div class="lhp-view" id="view-my-billing"<?php echo $ms_js ? ' data-ms="' . esc_attr(wp_json_encode($ms_js)) . '"' : ''; ?>>
  <div class="lhp-page-header"><div>
    <h1 class="lhp-page-title">Billing</h1>
    <p class="lhp-page-sub">Your plan, card and payments</p>
  </div></div>

  <?php foreach ($notices as $n) : $err = $n['type'] === 'error'; ?>
    <div class="lhp-ms-notice <?php echo $err ? 'lhp-ms-notice-bad' : ''; ?>" role="<?php echo $err ? 'alert' : 'status'; ?>">
      <i class="bi <?php echo $err ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill'; ?>"></i><span><?php echo wp_kses_post($n['text']); ?></span>
    </div>
  <?php endforeach; ?>

  <?php if (in_array($ms['state'], ['none', 'pending'], true)) : ?>
    <div class="lhp-card lhp-ms-choose">
      <div class="lhp-card-section-title"><i class="bi bi-stars me-2"></i>Choose your plan</div>
      <p class="text-muted">Both plans start with a <strong>14-day free trial</strong>. Your card is charged only when the trial ends, and it is saved securely with Stripe for renewals and plan changes. You can cancel any time.</p>
      <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
    </div>

  <?php elseif ($own_step) : ?>
    <!-- Our own step: uses the saved card, one click -->
    <?php
      $t = [
        'switch' => ['Switch to ' . ($other ? $other->name : 'the other plan'), 'bi-arrow-left-right', 'Confirm switch'],
        'resume' => ['Keep your plan', 'bi-arrow-counterclockwise', 'Resume my plan'],
        'renew'  => ['Renew your plan', 'bi-arrow-repeat', 'Pay ' . $plain($amount) . ' and renew'],
      ][$own_step];
      $other_price = $other ? $plain(LH_Membership::format_amount($other->price, $ms['currency'])) . ' / ' . ($other->duration_unit === 'year' ? 'year' : 'month') : '';
    ?>
    <div class="lhp-card lhp-ms-step">
      <a class="lhp-ms-back" href="<?php echo esc_url($back); ?>"><i class="bi bi-arrow-left"></i>Back to Billing</a>
      <div class="lhp-ms-step-head">
        <span class="lhp-ms-step-icon"><i class="bi <?php echo esc_attr($t[1]); ?>"></i></span>
        <div>
          <h2 class="lhp-ms-step-title"><?php echo esc_html($t[0]); ?></h2>
          <p class="lhp-ms-step-sub">Now: <?php echo esc_html($ms['plan']); ?> · <?php echo esc_html($plain($amount)); ?> / <?php echo esc_html($per); ?></p>
        </div>
      </div>
      <ul class="lhp-ms-points">
        <?php if ($own_step === 'switch') : ?>
          <li><i class="bi bi-check2"></i>New plan: <strong><?php echo esc_html(($other ? $other->name : '') . ' · ' . $other_price); ?></strong></li>
          <li><i class="bi bi-check2"></i>Nothing is charged today. The new price is taken on <strong><?php echo esc_html(LH_Membership::format_date($ms['next_payment']) ?: 'your next payment date'); ?></strong>.</li>
          <?php if ($ms['state'] === 'trial') : ?><li><i class="bi bi-check2"></i>Your free trial carries on until <strong><?php echo esc_html(LH_Membership::format_date($ms['trial_end'])); ?></strong>.</li><?php endif; ?>
        <?php elseif ($own_step === 'resume') : ?>
          <li><i class="bi bi-check2"></i>Your <?php echo esc_html($ms['plan']); ?> plan carries on. Nothing is charged today.</li>
          <li><i class="bi bi-check2"></i>Next payment: <strong><?php echo esc_html(LH_Membership::format_date($ms['expires']) . ' · ' . $plain($amount)); ?></strong>.</li>
        <?php else : ?>
          <li><i class="bi bi-check2"></i><strong><?php echo esc_html($plain($amount)); ?></strong> is charged today.</li>
          <li><i class="bi bi-check2"></i>Your Family Lighthouse can be edited again straight away.</li>
          <li><i class="bi bi-check2"></i>Next payment in one <?php echo esc_html($per); ?>. You can cancel any time.</li>
        <?php endif; ?>
      </ul>
      <div class="lhp-ms-paywith">
        <i class="bi bi-credit-card-2-front"></i>
        <div><span>Paid with your saved card</span><strong><?php echo esc_html($card_line); ?><?php echo $card['expires'] ? ' · Expires ' . esc_html($card['expires']) : ''; ?></strong></div>
      </div>
      <form method="post" class="lhp-ms-confirm">
        <input type="hidden" name="lhp_ms_do" value="<?php echo esc_attr($own_step); ?>">
        <?php wp_nonce_field('lhp_ms_' . $own_step, 'lhp_ms_nonce'); ?>
        <button type="submit" class="btn lhp-btn-primary-solid lhp-ms-submit"><?php echo esc_html($t[2]); ?></button>
        <?php if ($own_step === 'renew' && !empty($b['renew'])) : ?>
          <a class="lhp-ms-alt" href="<?php echo esc_url($b['renew']); ?>">Use a different card</a>
        <?php elseif (!empty($b['card'])) : ?>
          <a class="lhp-ms-alt" href="<?php echo esc_url($b['card']); ?>">Change card first</a>
        <?php endif; ?>
      </form>
    </div>

  <?php elseif ($action && isset($pms_steps[$action])) : [$st_title, $st_icon, $st_class] = $pms_steps[$action]; ?>
    <!-- One PMS step: confirm cancel, enter a new card, or pay with a different card -->
    <div class="lhp-card lhp-ms-step <?php echo esc_attr($st_class); ?>">
      <a class="lhp-ms-back" href="<?php echo esc_url($back); ?>"><i class="bi bi-arrow-left"></i>Back to Billing</a>
      <div class="lhp-ms-step-head">
        <span class="lhp-ms-step-icon"><i class="bi <?php echo esc_attr($st_icon); ?>"></i></span>
        <div>
          <h2 class="lhp-ms-step-title"><?php echo esc_html($st_title); ?></h2>
          <p class="lhp-ms-step-sub"><?php echo esc_html($ms['plan']); ?> plan<?php echo $amount ? ' · ' . esc_html($plain($amount)) . ' / ' . esc_html($per) : ''; ?></p>
        </div>
      </div>
      <?php if ($action === 'cancel_subscription') : ?>
        <ul class="lhp-ms-points">
          <li><i class="bi bi-check2"></i>No more payments will be taken.</li>
          <li><i class="bi bi-check2"></i>You keep full access until <strong><?php echo esc_html(LH_Membership::format_date($ms['next_payment']) ?: 'the end of the period you paid for'); ?></strong>.</li>
          <li><i class="bi bi-check2"></i>After that your Family Lighthouse becomes read-only until you renew. Nothing is deleted.</li>
        </ul>
      <?php elseif ($action === 'update_payment_method') : ?>
        <p class="text-muted small mb-3">Enter the new card below. It replaces <?php echo esc_html($card_line ?: 'your saved card'); ?> for every payment from now on. Card details go straight to Stripe and are never stored on this website.</p>
      <?php endif; ?>
      <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-account show_tabs="no"]'); ?></div>
    </div>

  <?php else : ?>
    <div class="lhp-ms-grid">
      <div class="lhp-card lhp-ms-hero lhp-ms-hero-<?php echo esc_attr($ms['state']); ?>">
        <div class="lhp-ms-hero-top">
          <div>
            <span class="lhp-ms-eyebrow">Your plan</span>
            <div class="lhp-ms-hero-line">
              <span class="lhp-ms-hero-name"><?php echo esc_html($ms['plan'] ?: 'Plan'); ?></span>
              <?php if ($amount) : ?><span class="lhp-ms-hero-price"><?php echo wp_kses_post($amount); ?><small>/ <?php echo esc_html($per); ?></small></span><?php endif; ?>
            </div>
          </div>
          <span class="lhp-ms-chip <?php echo esc_attr($chip_class); ?>"><i class="bi <?php echo esc_attr($chip_icon); ?>"></i><?php echo esc_html($chip_text); ?></span>
        </div>

        <?php if ($ms['state'] === 'ended') : ?>
          <div class="lhp-ms-callout lhp-ms-callout-bad"><i class="bi bi-lock-fill"></i><span>Your Family Lighthouse is read-only. Renew to make changes again. Nothing has been deleted.</span></div>
        <?php elseif ($ms['state'] === 'canceled') : ?>
          <div class="lhp-ms-callout"><i class="bi bi-info-circle-fill"></i><span>No more payments will be taken. Resume any time before this date to keep your plan.</span></div>
        <?php endif; ?>

        <?php if ($facts) : ?>
          <dl class="lhp-ms-facts2">
            <?php foreach ($facts as $f) : ?><div><dt><?php echo esc_html($f[0]); ?></dt><dd><?php echo esc_html($f[1]); ?></dd></div><?php endforeach; ?>
          </dl>
        <?php endif; ?>

        <?php if ($popup) : ?>
          <div class="lhp-ms-actions">
            <?php if ($ms['state'] === 'canceled') : ?>
              <button type="button" class="btn lhp-btn-primary-solid" data-ms-open="resume"><i class="bi bi-arrow-counterclockwise me-1"></i>Resume plan</button>
            <?php elseif ($ms['state'] === 'ended' && !empty($sv['renew'])) : ?>
              <button type="button" class="btn lhp-btn-primary-solid" data-ms-open="renew"><i class="bi bi-arrow-repeat me-1"></i>Renew plan</button>
            <?php endif; ?>
            <?php if (in_array($ms['state'], ['trial', 'active'], true)) : ?>
              <button type="button" class="btn lhp-btn-primary-solid" data-ms-open="plan"><i class="bi bi-arrow-left-right me-1"></i>Change plan</button>
              <button type="button" class="btn lhp-ms-btn-link-danger" data-ms-open="cancel"><i class="bi bi-x-circle me-1"></i>Cancel plan</button>
            <?php endif; ?>
          </div>
        <?php elseif ($is_mine && ($b || $sv)) : ?>
          <div class="lhp-ms-actions">
            <?php if (!empty($sv['resume'])) : ?>
              <a class="btn lhp-btn-primary-solid" href="<?php echo esc_url($sv['resume']); ?>"><i class="bi bi-arrow-counterclockwise me-1"></i>Resume <?php echo esc_html($ms['plan']); ?></a>
            <?php elseif (!empty($sv['renew'])) : ?>
              <a class="btn lhp-btn-primary-solid" href="<?php echo esc_url($sv['renew']); ?>"><i class="bi bi-arrow-repeat me-1"></i>Renew <?php echo esc_html($ms['plan']); ?></a>
            <?php elseif (!empty($b['renew'])) : ?>
              <a class="btn lhp-btn-primary-solid" href="<?php echo esc_url($b['renew']); ?>"><i class="bi bi-arrow-repeat me-1"></i>Renew <?php echo esc_html($ms['plan']); ?></a>
            <?php endif; ?>
            <?php if (!empty($sv['switch']) || !empty($b['switch'])) : ?>
              <a class="btn lhp-ms-btn-soft" href="<?php echo esc_url($sv['switch'] ?? $b['switch']['url']); ?>"><i class="bi bi-arrow-left-right me-1"></i>Switch to <?php echo esc_html($other ? $other->name : $b['switch']['name']); ?></a>
            <?php endif; ?>
            <?php if (!empty($b['cancel'])) : ?>
              <a class="btn lhp-ms-btn-link-danger" href="<?php echo esc_url($b['cancel']); ?>"><i class="bi bi-x-circle me-1"></i>Cancel plan</a>
            <?php endif; ?>
          </div>
        <?php elseif (!$is_mine && in_array($ms['state'], ['trial', 'active', 'canceled'], true)) : ?>
          <div class="lhp-ms-callout"><i class="bi bi-info-circle-fill"></i><span>Only <?php echo esc_html($ms['payer_name']); ?> can change this plan or its card.</span></div>
        <?php endif; ?>
      </div>

      <?php if ($is_mine) : ?>
        <div class="lhp-card lhp-ms-cardbox">
          <div class="lhp-ms-section-head">
            <span class="lhp-ms-eyebrow">Payment methods</span>
            <?php if ($popup) : ?><button type="button" class="lhp-ms-linkbtn" data-ms-open="addcard"><i class="bi bi-plus-lg"></i>Add card</button><?php endif; ?>
          </div>
          <?php if ($cards) : ?>
            <ul class="lhp-ms-cards">
              <?php foreach ($cards as $c) : ?>
                <li class="lhp-ms-cardli<?php echo $c['active'] ? ' is-default' : ''; ?>">
                  <span class="lhp-ms-brand lhp-ms-brand-<?php echo esc_attr(strtolower($c['brand'])); ?>"><?php echo esc_html(strtoupper($c['brand'])); ?></span>
                  <span class="lhp-ms-cardtxt"><strong>•••• <?php echo esc_html($c['last4']); ?></strong><small>Expires <?php echo esc_html($c['expires']); ?></small></span>
                  <?php if ($c['active']) : ?>
                    <span class="lhp-ms-default">Default</span>
                  <?php else : ?>
                    <button type="button" class="lhp-ms-linkbtn" data-ms-default="<?php echo esc_attr($c['id']); ?>">Make default</button>
                    <button type="button" class="lhp-ms-iconbtn" data-ms-delete="<?php echo esc_attr($c['id']); ?>" title="Remove this card" aria-label="Remove card ending in <?php echo esc_attr($c['last4']); ?>"><i class="bi bi-trash3"></i></button>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
            <p class="lhp-ms-fine">Your plan is charged on the default card.<br><i class="bi bi-shield-lock me-1"></i>Cards are kept by Stripe, not on this website.</p>
          <?php elseif ($card) : ?>
            <div class="lhp-ms-cardrow">
              <div class="lhp-ms-cardinfo"><strong><?php echo esc_html($card['brand']); ?> ending in <?php echo esc_html($card['last4']); ?></strong><?php if ($card['expires']) : ?><span>Expires <?php echo esc_html($card['expires']); ?></span><?php endif; ?></div>
            </div>
            <?php if (!empty($b['card'])) : ?><a class="btn lhp-ms-btn-soft btn-sm mt-3" href="<?php echo esc_url($b['card']); ?>"><i class="bi bi-arrow-repeat me-1"></i>Replace card</a><?php endif; ?>
          <?php else : ?>
            <div class="lhp-ms-empty mt-2"><i class="bi bi-credit-card-2-front"></i><span>No card saved yet</span></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$is_mine && $ms['state'] === 'ended') : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-arrow-repeat me-2"></i>Renew</div>
        <p class="text-muted small mb-3">The plan was paid by <?php echo esc_html($ms['payer_name']); ?>. You can start a plan yourself below.</p>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
      </div>
    <?php elseif ($is_mine && $ms['state'] === 'ended' && empty($b['renew']) && empty($sv['renew'])) : ?>
      <div class="lhp-card mt-3">
        <div class="lhp-card-section-title"><i class="bi bi-arrow-repeat me-2"></i>Start a new plan</div>
        <div class="lhp-ms-pms"><?php echo do_shortcode('[pms-subscriptions subscription_plans="' . esc_attr($plan_ids) . '"]'); ?></div>
      </div>
    <?php endif; ?>

    <?php if ($is_mine) : ?>
      <div class="lhp-card mt-3 lhp-ms-historybox">
        <div class="lhp-ms-section-head">
          <span class="lhp-ms-eyebrow">Payment history</span>
          <?php if ($history) : ?><span class="lhp-ms-count"><?php echo count($history); ?> payment<?php echo count($history) === 1 ? '' : 's'; ?></span><?php endif; ?>
        </div>
        <?php if ($history) : ?>
          <div class="lhp-ms-history">
            <div class="lhp-ms-hrow lhp-ms-hhead"><span>Date</span><span>Plan</span><span>Amount</span><span>Status</span></div>
            <?php foreach ($history as $p) : ?>
              <div class="lhp-ms-hrow">
                <span data-label="Date"><?php echo esc_html($p['date']); ?></span>
                <span data-label="Plan"><?php echo esc_html($p['plan']); ?></span>
                <span data-label="Amount" class="lhp-ms-hamount"><?php echo wp_kses_post($p['amount']); ?></span>
                <span data-label="Status"><span class="lhp-ms-chip <?php echo esc_attr($p['chip']); ?>"><?php echo esc_html($p['status']); ?></span></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else : ?>
          <div class="lhp-ms-empty"><i class="bi bi-receipt"></i><span>No payments yet<?php echo $ms['state'] === 'trial' ? '. Your first payment is taken when the trial ends.' : '.'; ?></span></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>

  <?php if ($popup) : ?>
    <div class="modal fade lhp-ms-modal" id="lhp-ms-modal" tabindex="-1" aria-labelledby="lhp-ms-modal-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="lhp-ms-modal-title">Billing</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body" id="lhp-ms-modal-body"></div>
          <div class="modal-footer">
            <div class="lhp-ms-modal-error" role="alert"></div>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn lhp-btn-primary-solid" id="lhp-ms-modal-go">Continue</button>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
