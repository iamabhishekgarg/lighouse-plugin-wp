<?php
/**
 * Billing pop-ups on the owner dashboard: saved cards, add / delete card, change plan,
 * cancel, resume and renew without leaving the page.
 *
 * Cards live in Stripe on the account connected through Paid Member Subscriptions
 * (its Stripe Connect keys). The card a plan is charged on is PMS's own subscription
 * meta _stripe_card_id, so PMS's automatic renewals use whatever card is chosen here.
 * Every call works only on the current user's own plan.
 */
class LH_Billing
{
    const ACTIONS = ['lhp_ms_cards', 'lhp_ms_setup_intent', 'lhp_ms_add_card', 'lhp_ms_set_default', 'lhp_ms_delete_card', 'lhp_ms_apply'];

    static function init()
    {
        foreach (self::ACTIONS as $a) add_action("wp_ajax_{$a}", [__CLASS__, $a]);
    }

    /* ── Stripe ─────────────────────────────────────────── */

    private static function env()
    {
        return function_exists('pms_is_payment_test_mode') && pms_is_payment_test_mode() ? 'test' : 'live';
    }

    static function keys()
    {
        $e = self::env();
        return [
            'pk'      => get_option("pms_stripe_connect_{$e}_publishable_key", ''),
            'sk'      => get_option("pms_stripe_connect_{$e}_secret_key", ''),
            'account' => get_option("pms_stripe_connect_{$e}_account_id", ''),
        ];
    }

    /** Small Stripe REST call; returns the decoded body or a WP_Error. */
    private static function stripe($method, $path, $body = [])
    {
        $k = self::keys();
        if (!$k['sk']) return new WP_Error('no_stripe', 'Stripe is not connected.');
        $r = wp_remote_request('https://api.stripe.com/v1/' . $path, [
            'method'  => $method,
            'timeout' => 30,
            'headers' => ['Authorization' => 'Bearer ' . $k['sk']],
            'body'    => $method === 'GET' ? null : $body,
        ]);
        if (is_wp_error($r)) return $r;
        $b = json_decode(wp_remote_retrieve_body($r), true);
        if (!empty($b['error'])) return new WP_Error('stripe', $b['error']['message'] ?? 'Stripe error.');
        return $b;
    }

    /* ── Helpers ────────────────────────────────────────── */

    /** The current user's plan, or an AJAX error when they are not the one paying for it. */
    private static function my_plan()
    {
        LH_Ajax::verify();
        $uid = get_current_user_id();
        if (!LH_Membership::enabled()) wp_send_json_error('Billing is not set up.');
        $ms = LH_Membership::status(LH_Membership::record_for_user($uid));
        if (empty($ms['sub_id']) || (int) $ms['payer_id'] !== $uid) wp_send_json_error('Only the person who pays for this plan can change it.');
        $sub = pms_get_member_subscription($ms['sub_id']);
        if (!$sub || $sub->payment_gateway !== 'stripe_connect') wp_send_json_error('This plan is not paid by card.');
        return [$uid, $ms, $sub];
    }

    private static function customer_id($sub, $uid)
    {
        return pms_get_member_subscription_meta($sub->id, '_stripe_customer_id', true) ?: get_user_meta($uid, 'pms_stripe_customer_id', true);
    }

    /** Cards saved on the customer, the plan's card first. */
    private static function list_cards($sub, $uid)
    {
        $cus = self::customer_id($sub, $uid);
        if (!$cus) return [];
        $r = self::stripe('GET', 'payment_methods?type=card&limit=20&customer=' . rawurlencode($cus));
        if (is_wp_error($r)) return [];
        $active = pms_get_member_subscription_meta($sub->id, '_stripe_card_id', true);
        $out = [];
        foreach ($r['data'] ?? [] as $pm) {
            $c = $pm['card'] ?? [];
            $out[] = [
                'id'      => $pm['id'],
                'brand'   => ucfirst($c['brand'] ?? 'card'),
                'last4'   => $c['last4'] ?? '',
                'expires' => !empty($c['exp_month']) ? sprintf('%02d/%d', $c['exp_month'], $c['exp_year']) : '',
                'active'  => $pm['id'] === $active,
            ];
        }
        usort($out, function ($a, $b) { return $b['active'] <=> $a['active']; });
        return $out;
    }

    /** Saved cards for the Billing view (current user must be the payer). */
    static function cards_for_view($ms)
    {
        if (empty($ms['sub_id']) || (int) ($ms['payer_id'] ?? 0) !== get_current_user_id()) return [];
        $sub = pms_get_member_subscription($ms['sub_id']);
        if (!$sub || $sub->payment_gateway !== 'stripe_connect') return [];
        return self::list_cards($sub, get_current_user_id());
    }

    /** Card ids on this customer (to make sure a posted card is really theirs). */
    private static function owns_card($sub, $uid, $pm)
    {
        foreach (self::list_cards($sub, $uid) as $c) if ($c['id'] === $pm) return true;
        return false;
    }

    /** Make $pm the card the plan is charged on, and copy its details for display. */
    private static function use_card($sub, $pm)
    {
        $r = self::stripe('GET', 'payment_methods/' . rawurlencode($pm));
        if (is_wp_error($r)) return $r;
        pms_update_member_subscription_meta($sub->id, '_stripe_card_id', $pm);
        $c = $r['card'] ?? [];
        pms_update_member_subscription_meta($sub->id, 'pms_payment_method_type', $r['type'] ?? 'card');
        pms_update_member_subscription_meta($sub->id, 'pms_payment_method_number', $c['last4'] ?? '');
        pms_update_member_subscription_meta($sub->id, 'pms_payment_method_brand', $c['brand'] ?? '');
        pms_update_member_subscription_meta($sub->id, 'pms_payment_method_expiration_month', $c['exp_month'] ?? '');
        pms_update_member_subscription_meta($sub->id, 'pms_payment_method_expiration_year', $c['exp_year'] ?? '');
        return true;
    }

    /** The Billing view as HTML for the current user, so the page can refresh it in place. */
    static function render($uid)
    {
        $user = get_userdata($uid);
        $lhp_ms = LH_Membership::for_dashboard(LH_Membership::record_for_user($uid), $uid);
        ob_start();
        include LHP_DIR . 'templates/tmpl-billing.php';
        return ob_get_clean();
    }

    /* ── AJAX ───────────────────────────────────────────── */

    static function lhp_ms_cards()
    {
        [$uid, , $sub] = self::my_plan();
        wp_send_json_success(['cards' => self::list_cards($sub, $uid)]);
    }

    /** Start adding a card: a SetupIntent the browser confirms with Stripe.js. */
    static function lhp_ms_setup_intent()
    {
        [$uid, , $sub] = self::my_plan();
        $cus = self::customer_id($sub, $uid);
        if (!$cus) wp_send_json_error('No Stripe customer for this plan.');
        $r = self::stripe('POST', 'setup_intents', ['customer' => $cus, 'usage' => 'off_session', 'payment_method_types[]' => 'card']);
        if (is_wp_error($r)) wp_send_json_error($r->get_error_message());
        $k = self::keys();
        wp_send_json_success(['client_secret' => $r['client_secret'], 'pk' => $k['pk'], 'account' => $k['account']]);
    }

    /** After Stripe.js confirmed the new card: it is saved; optionally make it the plan's card. */
    static function lhp_ms_add_card()
    {
        [$uid, , $sub] = self::my_plan();
        $pm = sanitize_text_field($_POST['pm'] ?? '');
        if (!$pm || !self::owns_card($sub, $uid, $pm)) wp_send_json_error('That card could not be saved.');
        if (!empty($_POST['make_default'])) {
            $r = self::use_card($sub, $pm);
            if (is_wp_error($r)) wp_send_json_error($r->get_error_message());
        }
        wp_send_json_success(['cards' => self::list_cards($sub, $uid), 'html' => self::render($uid), 'message' => 'Card saved.']);
    }

    static function lhp_ms_set_default()
    {
        [$uid, , $sub] = self::my_plan();
        $pm = sanitize_text_field($_POST['pm'] ?? '');
        if (!$pm || !self::owns_card($sub, $uid, $pm)) wp_send_json_error('That card was not found.');
        $r = self::use_card($sub, $pm);
        if (is_wp_error($r)) wp_send_json_error($r->get_error_message());
        wp_send_json_success(['html' => self::render($uid), 'message' => 'Your plan will now be charged on this card.']);
    }

    /** Remove a saved card. The card the plan is charged on cannot be removed. */
    static function lhp_ms_delete_card()
    {
        [$uid, , $sub] = self::my_plan();
        $pm = sanitize_text_field($_POST['pm'] ?? '');
        if (!$pm || !self::owns_card($sub, $uid, $pm)) wp_send_json_error('That card was not found.');
        if ($pm === pms_get_member_subscription_meta($sub->id, '_stripe_card_id', true)) wp_send_json_error('This card pays for your plan. Make another card the default first.');
        $r = self::stripe('POST', 'payment_methods/' . rawurlencode($pm) . '/detach');
        if (is_wp_error($r)) wp_send_json_error($r->get_error_message());
        wp_send_json_success(['html' => self::render($uid), 'message' => 'Card removed.']);
    }

    /**
     * Change plan / resume / renew / cancel. An optional card (pm) becomes the plan's card first,
     * so "pay with this card" works for every step.
     */
    static function lhp_ms_apply()
    {
        [$uid, $ms, $sub] = self::my_plan();
        $do = sanitize_key($_POST['do'] ?? '');
        $pm = sanitize_text_field($_POST['pm'] ?? '');
        if ($pm && $pm !== pms_get_member_subscription_meta($sub->id, '_stripe_card_id', true)) {
            if (!self::owns_card($sub, $uid, $pm)) wp_send_json_error('That card was not found.');
            $r = self::use_card($sub, $pm);
            if (is_wp_error($r)) wp_send_json_error($r->get_error_message());
        }
        if ($do === 'cancel') {
            if (!in_array($ms['state'], ['trial', 'active'], true)) wp_send_json_error('This plan is not active.');
            // PMS's own cancel, so its emails and logs run as usual
            $_POST['subscription_id'] = $sub->id;
            $_POST['pmstkn'] = wp_create_nonce('pms_cancel_subscription');
            $_POST['pms_confirm_cancel_subscription'] = 1;
            PMS_Form_Handler::cancel_subscription();
            $s = pms_get_member_subscription($sub->id);
            if ($s->status !== 'canceled') wp_send_json_error('We could not cancel the plan. Please try again.');
            wp_send_json_success(['html' => self::render($uid), 'message' => 'Your plan is cancelled. You keep full access until ' . LH_Membership::format_date($s->expiration_date) . '.']);
        }
        if (!in_array($do, ['switch', 'resume', 'renew'], true)) wp_send_json_error('Unknown action.');
        $r = LH_Membership::perform($uid, $do);
        $msgs = [
            'switched'          => 'Plan changed. The new price applies from your next payment date.',
            'resumed'           => 'Your plan is active again. Nothing was charged today.',
            'renewed'           => 'Payment received. Your plan is active again.',
            'err:card_declined' => 'The card was declined, so nothing changed. Try another card.',
            'err:renew_failed'  => 'We could not renew the plan. Please try again.',
            'err:not_allowed'   => 'That change is not available for your plan right now.',
        ];
        $msg = $msgs[$r] ?? 'Something went wrong. Please try again.';
        if (strpos($r, 'err:') === 0) wp_send_json_error($msg);
        wp_send_json_success(['html' => self::render($uid), 'message' => $msg]);
    }
}
