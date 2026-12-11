<?php
/**
 * Owner memberships, run by the Paid Member Subscriptions (PMS) plugin with Stripe.
 *
 * - Two plans, Monthly and Yearly, both with a 14-day trial. They are tagged with the
 *   post meta _lhp_plan = monthly|yearly so we can find them whatever their titles.
 * - A Family Lighthouse is paid for when its owner OR its co-owner has one of those plans.
 * - Without a plan the owner picks one first; when the plan has ended the owner can still
 *   read everything but cannot change anything (every write AJAX call is refused here).
 * - Beneficiaries, keyholders, planners and admins are never asked to pay.
 * - Everything switches off when PMS is not active or the plans are missing.
 */
class LH_Membership
{
    const ROLE = 'lhp_member';
    const INSTALL_VERSION = '1';

    /** AJAX actions that change a record. They all post the record as record_id. */
    const WRITE_ACTIONS = [
        'lhp_save_record', 'lhp_delete_record', 'lhp_save_note',
        'lhp_upload_file', 'lhp_delete_file', 'lhp_upload_item_photo', 'lhp_delete_item_photo',
        'lhp_save_delegated_user', 'lhp_remove_delegated_user', 'lhp_save_owner2', 'lhp_invite_parent',
        'lhp_keyholder_resend', 'lhp_unlock_all_beneficiaries',
        'lhp_activate_delegated_access', 'lhp_approve_access_person', 'lhp_reject_access_person',
    ];

    static function init()
    {
        if (!get_role(self::ROLE)) add_role(self::ROLE, 'Family Lighthouse Member', ['read' => true]);
        add_action('admin_init', [__CLASS__, 'install']);
        if (!self::available()) return;
        foreach (self::WRITE_ACTIONS as $a) add_action("wp_ajax_{$a}", [__CLASS__, 'guard'], 1);
        // Clearer button labels on PMS's own step forms
        add_filter('pms_cancel_subscription_button_value', function () { return 'Yes, cancel my plan'; });
        // Switch / resume / renew with the card already saved on the plan (no card form)
        add_action('init', [__CLASS__, 'handle_saved_card_action'], 20);
    }

    static function available()
    {
        return function_exists('pms_get_member_subscriptions') && function_exists('pms_get_subscription_plan');
    }

    static function enabled()
    {
        return self::available() && count(self::plan_ids()) > 0;
    }

    /** ['monthly' => id, 'yearly' => id] for the plans that exist and are active. */
    static function plans()
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = [];
        foreach (get_posts(['post_type' => 'pms-subscription', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_lhp_plan']) as $p) {
            if (get_post_meta($p->ID, 'pms_subscription_plan_status', true) !== 'active') continue;
            $cache[get_post_meta($p->ID, '_lhp_plan', true)] = (int) $p->ID;
        }
        return $cache;
    }

    static function plan_ids()
    {
        return array_values(self::plans());
    }

    /** User ids that may pay for this record: the owner and the co-owner. */
    static function payers($post_id)
    {
        $ids = [(int) get_post_meta($post_id, '_flp_owner_id', true)];
        if (!LH_Profile::owner2_is_stale($post_id)) $ids[] = (int) get_post_meta($post_id, '_flp_owner2_id', true);
        return array_values(array_unique(array_filter($ids)));
    }

    /** PMS writes "0000-00-00 00:00:00" for "no date"; treat that like empty. */
    static function real_date($d)
    {
        return $d && strpos((string) $d, '0000-00-00') !== 0 && strtotime($d) > 0 ? $d : '';
    }

    private static function sub_state($s)
    {
        $exp = self::real_date($s->expiration_date);
        $expired = $exp && strtotime($exp) < time();
        if ($s->status === 'active' && !$expired) return method_exists($s, 'is_trial_period') && $s->is_trial_period() ? 'trial' : 'active';
        // A cancelled plan stays usable until its paid period ends; with no end date it has ended
        if ($s->status === 'canceled' && !$expired && $exp) return 'canceled';
        if ($s->status === 'pending') return 'pending';
        return 'ended';
    }

    /**
     * Membership of a record.
     * state: off (no billing), none (never subscribed), pending (checkout not finished),
     *        trial, active, canceled (still paid up), ended.
     */
    static function status($post_id)
    {
        $out = ['state' => 'off', 'can_write' => true];
        if (!self::enabled() || !$post_id) return $out;
        $rank = ['trial' => 5, 'active' => 5, 'canceled' => 4, 'pending' => 2, 'ended' => 1];
        $best = null; $best_state = 'none'; $best_uid = 0;
        foreach (self::payers($post_id) as $uid) {
            foreach (pms_get_member_subscriptions(['user_id' => $uid]) as $s) {
                if (!in_array((int) $s->subscription_plan_id, self::plan_ids(), true)) continue;
                $st = self::sub_state($s);
                $better = !$best || $rank[$st] > $rank[$best_state] || ($rank[$st] === $rank[$best_state] && strtotime($s->start_date) > strtotime($best->start_date));
                if ($better) { $best = $s; $best_state = $st; $best_uid = $uid; }
            }
        }
        $out['state'] = $best_state;
        $out['can_write'] = in_array($best_state, ['trial', 'active', 'canceled'], true);
        if (!$best) return $out;
        $plan = pms_get_subscription_plan($best->subscription_plan_id);
        $payer = get_userdata($best_uid);
        $out += [
            'sub_id'       => (int) $best->id,
            'plan_id'      => (int) $best->subscription_plan_id,
            'plan'         => $plan ? $plan->name : '',
            'plan_key'     => get_post_meta($best->subscription_plan_id, '_lhp_plan', true),
            'payer_id'     => $best_uid,
            'payer_name'   => $payer ? $payer->display_name : '',
            'trial_end'    => $best->trial_end,
            'next_payment' => $best->billing_next_payment,
            'expires'      => $best->expiration_date,
            'amount'       => $best->billing_amount !== null && $best->billing_amount !== '' ? (float) $best->billing_amount : ($plan ? (float) $plan->price : 0),
            'currency'     => function_exists('pms_get_active_currency') ? pms_get_active_currency() : 'USD',
        ];
        return $out;
    }

    static function can_write($post_id)
    {
        return self::status($post_id)['can_write'];
    }

    /** True when $uid is the owner or co-owner of the record (planners, admins and viewers are never billed). */
    static function is_payer($post_id, $uid)
    {
        return in_array((int) $uid, self::payers($post_id), true);
    }

    /** Runs before every write AJAX handler; stops owners of a record whose plan has ended. */
    static function guard()
    {
        $rid = intval($_POST['record_id'] ?? 0);
        if (!$rid || !self::is_payer($rid, get_current_user_id())) return;
        if (self::can_write($rid)) return;
        LH_Ajax::verify();
        $st = self::status($rid)['state'];
        wp_send_json_error($st === 'ended'
            ? 'Your membership has ended, so this Family Lighthouse is read-only. Renew your plan in Billing to make changes.'
            : 'Choose a plan in Billing to start your 14-day free trial and make changes.');
    }

    /** What the dashboard needs to know, for the current user's record. */
    static function for_dashboard($post_id, $uid)
    {
        $st = self::status($post_id);
        if ($st['state'] === 'off' || !self::is_payer($post_id, $uid)) return ['state' => 'off', 'can_write' => true];
        return $st;
    }

    /* ── Billing view helpers (current user = the payer) ── */

    /** Links for our Billing buttons. Each opens PMS's own step for that action on the dashboard. */
    static function billing_actions($ms)
    {
        if (empty($ms['sub_id'])) return [];
        $sub = pms_get_member_subscription($ms['sub_id']);
        if (!$sub || (int) $sub->user_id !== get_current_user_id()) return [];
        $dash = lhp_page_url('parent');
        $base = ['subscription_id' => $sub->id];
        $out  = [];
        $live = in_array($ms['state'], ['trial', 'active'], true) && $sub->status === 'active';
        if ($live && $sub->is_auto_renewing()) {
            $out['cancel'] = wp_nonce_url(add_query_arg($base + ['pms-action' => 'cancel_subscription'], $dash), 'pms_member_nonce', 'pmstkn');
            if (function_exists('pms_payment_gateways_support') && pms_payment_gateways_support([$sub->payment_gateway], 'update_payment_method')) {
                $out['card'] = wp_nonce_url(add_query_arg($base + ['pms-action' => 'update_payment_method'], $dash), 'pms_update_payment_method', 'pmstkn');
            }
        }
        if ($live) {
            $plans = self::plans();
            $other = ($ms['plan_key'] ?? '') === 'yearly' ? 'monthly' : 'yearly';
            if (!empty($plans[$other])) {
                $p = pms_get_subscription_plan($plans[$other]);
                // Yearly is the top of the group, so Monthly → Yearly is an upgrade and Yearly → Monthly a downgrade
                $url = function_exists('pms_get_change_url') ? pms_get_change_url($plans[$other]) : false;
                if (!$url) $url = wp_nonce_url(add_query_arg($base + [
                    'pms-action'               => 'change_subscription',
                    'subscription_plan'        => $sub->subscription_plan_id,
                    'subscription_target_plan' => $plans[$other],
                    'current_context'          => $other === 'yearly' ? 'upgrade' : 'downgrade',
                ], $dash), 'pms_member_nonce', 'pmstkn');
                $out['switch'] = ['name' => $p ? $p->name : ucfirst($other), 'url' => $url];
            }
        }
        if (in_array($sub->status, ['canceled', 'expired'], true)) {
            $out['renew'] = wp_nonce_url(add_query_arg($base + ['pms-action' => 'renew_subscription', 'subscription_plan' => $sub->subscription_plan_id], $dash), 'pms_member_nonce', 'pmstkn');
        }
        return $out;
    }

    /** The Family Lighthouse this user owns or co-owns (0 when none). */
    static function record_for_user($uid)
    {
        $ids = get_posts(['post_type' => 'lh_record', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids',
            'meta_query' => ['relation' => 'OR', ['key' => '_flp_owner_id', 'value' => $uid], ['key' => '_flp_owner2_id', 'value' => $uid]]]);
        return $ids ? (int) $ids[0] : 0;
    }

    /** Our own one-click steps that use the saved card: switch, resume, renew. */
    static function saved_card_steps($ms)
    {
        if (empty($ms['sub_id']) || (int) ($ms['payer_id'] ?? 0) !== get_current_user_id() || !self::card($ms)) return [];
        $sub = pms_get_member_subscription($ms['sub_id']);
        if (!$sub || $sub->payment_gateway !== 'stripe_connect') return [];
        $dash = lhp_page_url('parent');
        $out = [];
        if (in_array($ms['state'], ['trial', 'active'], true)) $out['switch'] = add_query_arg('lhp_ms', 'switch', $dash);
        if ($ms['state'] === 'canceled') $out['resume'] = add_query_arg('lhp_ms', 'resume', $dash);
        if ($ms['state'] === 'ended' && in_array($sub->status, ['canceled', 'expired'], true)) $out['renew'] = add_query_arg('lhp_ms', 'renew', $dash);
        return $out;
    }

    /** The other plan (Monthly ↔ Yearly) as a PMS plan object. */
    static function other_plan($ms)
    {
        $plans = self::plans();
        $other = ($ms['plan_key'] ?? '') === 'yearly' ? 'monthly' : 'yearly';
        return !empty($plans[$other]) ? pms_get_subscription_plan($plans[$other]) : null;
    }

    /**
     * Form posts from our confirm steps. Each one works on the current user's own plan only:
     *  switch – Monthly ↔ Yearly; nothing is charged now, the new price applies from the next payment date
     *  resume – undo a cancellation while the paid period is still running; nothing is charged now
     *  renew  – the plan has ended; charge the saved card now through PMS's own renewal payment
     */
    static function handle_saved_card_action()
    {
        $do = sanitize_key($_POST['lhp_ms_do'] ?? '');
        if (!$do || !is_user_logged_in()) return;
        if (!wp_verify_nonce(sanitize_text_field($_POST['lhp_ms_nonce'] ?? ''), 'lhp_ms_' . $do)) return;
        $r = self::perform(get_current_user_id(), $do);
        $arg = strpos($r, 'err:') === 0 ? ['lhp_ms_err' => substr($r, 4)] : ['lhp_ms_done' => $r];
        wp_safe_redirect(add_query_arg(['lhp_view' => 'billing'] + $arg, lhp_page_url('parent')));
        exit;
    }

    /**
     * Carry out switch / resume / renew for this user's own plan with the card saved on it.
     * Returns 'switched' | 'resumed' | 'renewed', or 'err:<code>'. Used by the form post above
     * and by the Billing pop-ups (LH_Billing).
     */
    static function perform($uid, $do)
    {
        $ms = self::status(self::record_for_user($uid));
        $steps = self::saved_card_steps($ms);
        if (empty($steps[$do])) return 'err:not_allowed';
        $sub = pms_get_member_subscription($ms['sub_id']);

        if ($do === 'switch') {
            $p = self::other_plan($ms);
            if (!$p) return 'err:not_allowed';
            $sub->update([
                'subscription_plan_id'  => $p->id,
                'billing_amount'        => $p->price,
                'billing_duration'      => $p->duration,
                'billing_duration_unit' => $p->duration_unit,
            ]);
            return 'switched';
        }

        if ($do === 'resume') {
            $next = self::real_date($sub->expiration_date);
            $p = pms_get_subscription_plan($sub->subscription_plan_id);
            $sub->update([
                'status'                => 'active',
                'billing_next_payment'  => $next,
                'expiration_date'       => '0000-00-00 00:00:00',
                'billing_amount'        => $sub->billing_amount ?: $p->price,
                'billing_duration'      => $sub->billing_duration ?: $p->duration,
                'billing_duration_unit' => $sub->billing_duration_unit ?: $p->duration_unit,
            ]);
            pms_update_member_subscription_meta($sub->id, 'pms_retry_payment', 'inactive');
            return 'resumed';
        }

        if ($do === 'renew') {
            $p  = pms_get_subscription_plan($sub->subscription_plan_id);
            $gw = function_exists('pms_get_payment_gateway') ? pms_get_payment_gateway($sub->payment_gateway) : null;
            if (!$p || !$gw) return 'err:renew_failed';
            // Expired plans lose their billing terms in PMS; put the plan's back so the charge and next date are right
            $sub->update(['billing_amount' => $p->price, 'billing_duration' => $p->duration, 'billing_duration_unit' => $p->duration_unit]);
            $sub = pms_get_member_subscription($sub->id);
            $payment = new PMS_Payment();
            $payment->insert([
                'user_id' => $uid, 'subscription_plan_id' => $p->id, 'date' => date('Y-m-d H:i:s'), 'amount' => $p->price,
                'payment_gateway' => $sub->payment_gateway, 'currency' => pms_get_active_currency(), 'status' => 'pending',
                'type' => 'subscription_renewal_payment', 'member_subscription_id' => $sub->id,
            ]);
            $ok = $gw->process_payment($payment->id, $sub->id);
            if (!$ok) return 'err:card_declined';
            $sub->update([
                'status'               => 'active',
                'expiration_date'      => '0000-00-00 00:00:00',
                'trial_end'            => '',  // paid now, so no trial is left
                'billing_last_payment' => date('Y-m-d H:i:s'),
                'billing_next_payment' => date('Y-m-d H:i:s', strtotime('+' . $p->duration . ' ' . $p->duration_unit)),
            ]);
            pms_update_member_subscription_meta($sub->id, 'pms_retry_payment', 'inactive');
            return 'renewed';
        }
        return 'err:not_allowed';
    }

    /** The saved card on the plan: brand, last 4 digits, expiry. */
    static function card($ms)
    {
        if (empty($ms['sub_id']) || !function_exists('pms_get_member_subscription_payment_method_details')) return [];
        $d = pms_get_member_subscription_payment_method_details($ms['sub_id']);
        if (empty($d['pms_payment_method_number'])) return [];
        $m = $d['pms_payment_method_expiration_month'] ?? '';
        $y = $d['pms_payment_method_expiration_year'] ?? '';
        return [
            'brand'   => ucfirst($d['pms_payment_method_brand'] ?? ($d['pms_payment_method_type'] ?? 'Card')),
            'last4'   => substr(preg_replace('/\D/', '', $d['pms_payment_method_number']), -4),
            'expires' => $m && $y ? sprintf('%02d/%s', (int) $m, $y) : '',
        ];
    }

    /** This user's payments for our plans, newest first. */
    static function payment_history($uid, $limit = 24)
    {
        if (!function_exists('pms_get_payments')) return [];
        $chips = ['completed' => ['Paid', 'lhp-ms-chip-ok'], 'pending' => ['Pending', 'lhp-ms-chip-warn'], 'failed' => ['Failed', 'lhp-ms-chip-bad'], 'refunded' => ['Refunded', 'lhp-ms-chip-muted']];
        $out = [];
        foreach (pms_get_payments(['user_id' => $uid, 'number' => $limit]) as $p) {
            if (!in_array((int) $p->subscription_id, self::plan_ids(), true)) continue;
            $plan = pms_get_subscription_plan($p->subscription_id);
            [$label, $chip] = $chips[$p->status] ?? [ucfirst($p->status), 'lhp-ms-chip-muted'];
            $out[] = [
                'date'   => self::format_date($p->date),
                'plan'   => $plan ? $plan->name : '',
                'amount' => self::format_amount($p->amount, $p->currency ?: (function_exists('pms_get_active_currency') ? pms_get_active_currency() : 'USD')),
                'status' => $label,
                'chip'   => $chip,
            ];
        }
        return $out;
    }

    /** PMS success / error messages from the last action (cancel, change...). */
    static function notices()
    {
        $out = [];
        if (function_exists('pms_success')) foreach ((array) pms_success()->get_messages('subscription_plans') as $m) $out[] = ['type' => 'success', 'text' => $m];
        if (function_exists('pms_errors')) foreach ((array) pms_errors()->get_error_messages('subscription_plans') as $m) $out[] = ['type' => 'error', 'text' => $m];
        return $out;
    }

    static function format_date($d)
    {
        return $d && strtotime($d) > 0 ? date_i18n('j F Y', strtotime($d)) : '';
    }

    static function format_amount($amount, $currency)
    {
        return function_exists('pms_format_price') ? pms_format_price($amount, $currency) : $currency . ' ' . number_format((float) $amount, 2);
    }

    /**
     * Stop a user's Family Lighthouse plans so they are not charged again (used when the
     * Family Lighthouse they were paying for is deleted). PMS renews from its own scheduler,
     * so marking the subscription cancelled is enough to stop future payments.
     */
    static function cancel_user_plans($uid)
    {
        if (!self::enabled()) return;
        foreach (pms_get_member_subscriptions(['user_id' => (int) $uid]) as $s) {
            if (!in_array((int) $s->subscription_plan_id, self::plan_ids(), true)) continue;
            if (!in_array($s->status, ['active', 'pending'], true)) continue;
            $data = ['status' => 'canceled'];
            if (!empty($s->billing_next_payment)) { $data['expiration_date'] = $s->billing_next_payment; $data['billing_next_payment'] = ''; }
            $s->update($data);
            if (function_exists('pms_confirm_cancel_member_subscription')) pms_confirm_cancel_member_subscription($s);
            if (function_exists('pms_add_member_subscription_log')) pms_add_member_subscription_log($s->id, 'subscription_canceled_user_deletion', ['who' => get_current_user_id()]);
        }
    }

    /* ── One-time setup ─────────────────────────────────── */

    /**
     * Creates the two plans (14-day trial, auto-renew, placeholder prices to set in
     * Paid Member Subscriptions → Subscription Plans) and points PMS's account and
     * register pages at the owner dashboard. Safe to run again.
     */
    static function install()
    {
        if (!self::available() || !current_user_can('manage_options')) return;
        if (get_option('lhp_membership_installed') === self::INSTALL_VERSION) return;
        $plans = self::plans_any_status();
        $defs = [
            'yearly'  => ['Yearly',  '99',   'year',  0],
            'monthly' => ['Monthly', '9.99', 'month', 1],
        ];
        foreach ($defs as $key => $d) {
            if (!empty($plans[$key])) continue;
            $id = wp_insert_post([
                'post_type'   => 'pms-subscription',
                'post_title'  => $d[0],
                'post_status' => 'publish',
                'menu_order'  => $d[3],
                // Monthly sits under Yearly so owners can switch between them
                'post_parent' => $key === 'monthly' ? (int) ($plans['yearly'] ?? 0) : 0,
            ]);
            if (!$id || is_wp_error($id)) continue;
            $meta = [
                '_lhp_plan'                                  => $key,
                'pms_subscription_plan_description'          => $key === 'yearly' ? 'Billed once a year.' : 'Billed every month.',
                'pms_subscription_plan_price'                => $d[1],
                'pms_subscription_plan_duration'             => '1',
                'pms_subscription_plan_duration_unit'        => $d[2],
                'pms_subscription_plan_trial_duration'       => '14',
                'pms_subscription_plan_trial_duration_unit'  => 'day',
                'pms_subscription_plan_sign_up_fee'          => '0',
                'pms_subscription_plan_recurring'            => '2',
                'pms_subscription_plan_status'               => 'active',
                'pms_subscription_plan_type'                 => 'regular',
                'pms_subscription_plan_user_role'            => self::ROLE,
                'pms_subscription_plan_allow_renew'          => 'yes',
            ];
            foreach ($meta as $k => $v) update_post_meta($id, $k, $v);
            $plans[$key] = $id;
        }
        // Monthly and Yearly in one group so "Change plan" works
        if (!empty($plans['monthly']) && !empty($plans['yearly'])) {
            wp_update_post(['ID' => $plans['monthly'], 'post_parent' => $plans['yearly']]);
            update_post_meta($plans['yearly'], 'pms_subscription_plan_top_parent', $plans['yearly']);
            update_post_meta($plans['monthly'], 'pms_subscription_plan_top_parent', $plans['yearly']);
        }
        $dash = self::dashboard_page_id();
        if ($dash) {
            $gs = get_option('pms_general_settings', []) ?: [];
            $gs['account_page']  = $dash;
            $gs['register_page'] = $dash;
            update_option('pms_general_settings', $gs);
        }
        $ps = get_option('pms_payments_settings', []) ?: [];
        $ps['allow-change'] = 1;
        update_option('pms_payments_settings', $ps);
        update_option('lhp_membership_installed', self::INSTALL_VERSION);
    }

    private static function plans_any_status()
    {
        $out = [];
        foreach (get_posts(['post_type' => 'pms-subscription', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_lhp_plan']) as $p) {
            $out[get_post_meta($p->ID, '_lhp_plan', true)] = (int) $p->ID;
        }
        return $out;
    }

    static function dashboard_page_id()
    {
        $url = lhp_page_url('parent');
        return $url ? (int) url_to_postid($url) : 0;
    }
}
