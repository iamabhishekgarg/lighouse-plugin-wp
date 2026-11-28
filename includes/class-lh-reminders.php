<?php
/**
 * Gentle reminder emails for owners who haven't finished the three
 * "Start here" sections (Beneficiaries, Personal Items, Letters & Messages).
 *
 * A daily WP-Cron event checks every lighthouse_parent. A reminder goes out
 * once per interval (default 15 days), counted from signup or the last
 * reminder, and stops as soon as all three sections are filled or the owner
 * opts out.
 */
class LH_Reminders
{
    const CRON_HOOK      = 'lhp_daily_reminders';
    const INTERVAL_DAYS  = 15;
    const META_LAST_SENT = '_flp_reminder_last_sent';
    const META_OPT_OUT   = '_flp_reminders_off';
    const SUPPORT_PHONE  = '+1 508 205 9479';

    /** Section key => label shown to the owner (same names as the dashboard). */
    const SECTIONS = [
        'children'       => 'Beneficiaries',
        'personal_items' => 'Personal Items',
        'letters'        => 'Letters & Messages',
    ];

    static function init()
    {
        add_action(self::CRON_HOOK, [__CLASS__, 'run']);
        add_action('template_redirect', [__CLASS__, 'handle_stop_link'], 4);
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /** Interval in seconds. Filter: lhp_reminder_interval_days. */
    static function interval()
    {
        $days = (int) apply_filters('lhp_reminder_interval_days', self::INTERVAL_DAYS);
        return max(1, $days) * DAY_IN_SECONDS;
    }

    static function is_opted_out($uid)
    {
        return (bool) get_user_meta($uid, self::META_OPT_OUT, true);
    }

    static function set_opt_out($uid, $off)
    {
        if ($off) update_user_meta($uid, self::META_OPT_OUT, 1);
        else delete_user_meta($uid, self::META_OPT_OUT);
    }

    /* ── Cron callback ─────────────────────────────────── */
    static function run()
    {
        // Guard against overlapping runs (e.g. two page loads firing cron at once)
        if (get_transient('lhp_reminders_running')) return 0;
        set_transient('lhp_reminders_running', 1, 10 * MINUTE_IN_SECONDS);

        $sent  = 0;
        $now   = time();
        $owners = get_users(['role' => 'lighthouse_parent', 'fields' => ['ID']]);
        foreach ($owners as $o) {
            $uid = (int) $o->ID;
            if (self::is_opted_out($uid)) continue;

            $missing = self::missing_sections($uid);
            if (!$missing) continue;

            $user = get_userdata($uid);
            if (!$user || !is_email($user->user_email)) continue;

            $last  = (int) get_user_meta($uid, self::META_LAST_SENT, true);
            $start = $last ?: (int) strtotime($user->user_registered . ' UTC');
            if ($now - $start < self::interval()) continue;

            // Record first so a slow or failed mailer never causes a repeat send
            update_user_meta($uid, self::META_LAST_SENT, $now);
            if (self::send($user, $missing)) $sent++;
        }

        delete_transient('lhp_reminders_running');
        return $sent;
    }

    /**
     * Labels of "Start here" sections still empty on the owner's record.
     * An owner with no record yet has all three to do.
     */
    static function missing_sections($uid)
    {
        $records = get_posts([
            'post_type'      => 'lh_record',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => [
                'relation' => 'OR',
                ['key' => '_flp_owner_id',  'value' => $uid],
                ['key' => '_flp_owner2_id', 'value' => $uid],
            ],
        ]);
        if (!$records) return array_values(self::SECTIONS);

        $post_id = (int) $records[0];
        $data = [
            'children'       => get_post_meta($post_id, '_flp_children', true) ?: [],
            'personal_items' => get_post_meta($post_id, '_flp_personal_items', true) ?: [],
            'letters'        => get_post_meta($post_id, '_flp_letters', true) ?: [],
            'docs'           => get_post_meta($post_id, '_flp_docs', true) ?: [],
        ];

        $missing = [];
        foreach (self::SECTIONS as $key => $label) {
            if (!self::is_filled($key, $data)) $missing[] = $label;
        }
        return $missing;
    }

    /** PHP port of secPreview() in assets/js/portal.js (truthy preview = filled). */
    static function is_filled($key, $data)
    {
        if ($key === 'children')       return self::list_filled($data['children'], 'full_name');
        if ($key === 'personal_items') return self::list_filled($data['personal_items'], 'description');
        if ($key === 'letters') {
            if (is_array($data['letters']) && count($data['letters'])) return true;
            foreach ((array) $data['docs'] as $doc) {
                if (is_array($doc) && ($doc['_section'] ?? '') === 'letters') return true;
            }
        }
        return false;
    }

    /** Mirrors lst(): first three rows' field joined, plus "+N more" when over three. */
    private static function list_filled($arr, $field)
    {
        if (!is_array($arr) || !count($arr)) return false;
        if (count($arr) > 3) return true;
        foreach (array_slice(array_values($arr), 0, 3) as $row) {
            if (is_array($row) && !empty($row[$field])) return true;
        }
        return false;
    }

    /* ── Email ─────────────────────────────────────────── */
    static function send($user, $missing)
    {
        $uid        = (int) $user->ID;
        $first      = trim(strtok($user->display_name ?: '', ' ')) ?: 'there';
        $dash_url   = LH_Email::generate_magic_link($uid, lhp_page_url('login'));
        $stop_url   = self::stop_url($uid);
        $phone      = self::SUPPORT_PHONE;
        $count      = count($missing);
        $subject    = 'A gentle reminder about your Family Lighthouse';

        $items = '';
        foreach ($missing as $label) {
            $items .= '<li style="margin:0 0 6px">' . esc_html($label) . '</li>';
        }
        $intro = $count === 1
            ? 'You are almost there. There is just one part left to fill in:'
            : 'There are a few parts of your Family Lighthouse still waiting for you:';

        $body = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:18px;line-height:1.6;color:#222;max-width:560px">'
            . '<p>Hello ' . esc_html($first) . ',</p>'
            . '<p>' . $intro . '</p>'
            . '<ul style="padding-left:22px;margin:0 0 18px">' . $items . '</ul>'
            . '<p>Each one only takes a few minutes, and you can stop and come back any time. '
            . 'Your family will be glad you did.</p>'
            . '<p style="margin:26px 0">'
            . '<a href="' . esc_url($dash_url) . '" style="display:inline-block;background:#1f4e79;color:#ffffff;'
            . 'text-decoration:none;font-size:20px;font-weight:bold;padding:14px 28px;border-radius:8px">'
            . 'Open my Family Lighthouse</a></p>'
            . '<p style="font-size:16px;color:#555">This button signs you in for the next 3 days. '
            . 'After that, just sign in as usual.</p>'
            . '<p>Need a hand? Call us at <strong>' . esc_html($phone) . '</strong>. We are happy to help.</p>'
            . '<p>Warmly,<br>The Family Lighthouse team</p>'
            . '<hr style="border:none;border-top:1px solid #ddd;margin:26px 0 12px">'
            . '<p style="font-size:14px;color:#777">You get this note every few weeks until these parts are filled in. '
            . '<a href="' . esc_url($stop_url) . '" style="color:#555">Stop these reminders</a></p>'
            . '</div>';

        return wp_mail($user->user_email, $subject, $body, ['Content-Type: text/html; charset=UTF-8']);
    }

    /* ── One-click opt-out link ────────────────────────── */
    static function stop_key($uid)
    {
        return hash_hmac('sha256', 'lhp_stop_reminders|' . (int) $uid, wp_salt('auth'));
    }

    static function stop_url($uid)
    {
        return add_query_arg([
            'lhp_stop_reminders' => (int) $uid,
            'key'                => self::stop_key($uid),
        ], home_url('/'));
    }

    static function handle_stop_link()
    {
        if (empty($_GET['lhp_stop_reminders']) || empty($_GET['key'])) return;
        $uid = (int) $_GET['lhp_stop_reminders'];
        $key = sanitize_text_field(wp_unslash($_GET['key']));

        if (!$uid || !get_userdata($uid) || !hash_equals(self::stop_key($uid), $key)) {
            wp_die(
                '<p style="font-size:18px">Sorry, this link did not work. Please call us at '
                . esc_html(self::SUPPORT_PHONE) . ' and we will turn the reminders off for you.</p>',
                'Reminders',
                ['response' => 400]
            );
        }

        self::set_opt_out($uid, true);
        wp_die(
            '<p style="font-size:18px">Done. We will not send you any more reminder emails.</p>'
            . '<p style="font-size:18px">Changed your mind? You can turn them back on any time in '
            . '<strong>My Profile</strong> on your Family Lighthouse.</p>'
            . '<p style="font-size:18px"><a href="' . esc_url(lhp_page_url('login')) . '">Go to my Family Lighthouse</a></p>',
            'Reminders turned off',
            ['response' => 200]
        );
    }
}
