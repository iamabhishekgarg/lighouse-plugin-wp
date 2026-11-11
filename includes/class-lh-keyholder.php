<?php
/**
 * KEYHOLDER — the trusted person who opens the Family Lighthouse for the
 * beneficiaries after the owner passes away. No death certificate is needed.
 *
 * - The owner names the keyholder in "Access after you pass away" (_flp_unlock_person).
 * - On save, the keyholder gets an email with a private key (a code and a link).
 * - Opening the link shows a confirm page; confirming (a POST, so email scanners that
 *   open links can never activate it) unlocks the record for every beneficiary whose
 *   privilege is "view after I pass away", and emails each of them.
 * - Changing the keyholder makes a new key; the old one stops working at once.
 * - The owners are told when it is activated and can lock it again from their dashboard.
 */
class LH_Keyholder
{
    const META_HASH = '_flp_keyholder_hash';   // hmac of the current key, used to find the record
    const META_INFO = '_flp_keyholder_info';   // ['name','email','sent_at']
    const ALPHABET  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I

    static function init()
    {
        add_action('template_redirect', [__CLASS__, 'handle_link'], 4);
        // Someone who has chosen a password (or logged in with one) is never asked again
        add_action('wp_set_password', function ($pw, $uid) { self::password_chosen($uid); }, 10, 2);
        add_action('wp_login', function ($login, $user) { self::password_chosen($user->ID); }, 10, 2);
    }

    static function password_chosen($uid)
    {
        update_user_meta($uid, '_flp_password_chosen', 1);
        delete_user_meta($uid, '_flp_needs_password');
    }

    /* ── Key helpers ─────────────────────────────────────── */

    static function hash_key($code)
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
        return hash_hmac('sha256', $code, wp_salt('auth'));
    }

    static function new_code()
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < 12; $i++) $out .= self::ALPHABET[random_int(0, $max)];
        return implode('-', str_split($out, 4));
    }

    static function link($code)
    {
        return add_query_arg('lhp_key', rawurlencode($code), home_url('/'));
    }

    static function find_record($code)
    {
        if (strlen(preg_replace('/[^A-Za-z0-9]/', '', (string) $code)) < 12) return 0;
        $ids = get_posts([
            'post_type'      => 'lh_record',
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_key'       => self::META_HASH,
            'meta_value'     => self::hash_key($code),
        ]);
        return $ids ? (int) $ids[0] : 0;
    }

    /** The keyholder the owner picked: ['name','email'] (email may be empty). */
    static function keyholder($post_id)
    {
        $up = get_post_meta($post_id, '_flp_unlock_person', true);
        if (!is_array($up) || empty($up['name'])) return null;
        $name  = trim($up['name']);
        $email = strtolower(trim($up['email'] ?? ''));
        if (!is_email($email) && ($up['type'] ?? '') !== 'custom') {
            foreach (get_post_meta($post_id, '_flp_children', true) ?: [] as $c) {
                if (strcasecmp(trim($c['full_name'] ?? ''), $name) === 0) {
                    $ce = strtolower(trim($c['email'] ?? ''));
                    if (is_email($ce)) $email = $ce;
                    break;
                }
            }
        }
        return ['name' => $name, 'email' => is_email($email) ? $email : ''];
    }

    static function owner_label($post_id)
    {
        $subject = get_post_meta($post_id, '_flp_subject', true);
        $name = is_array($subject) ? trim($subject['full_name'] ?? '') : '';
        if ($name) return $name;
        $o = get_userdata((int) get_post_meta($post_id, '_flp_owner_id', true));
        return $o ? $o->display_name : 'the owner';
    }

    static function is_unlocked($post_id)
    {
        return (bool) get_post_meta($post_id, '_flp_unlocked_at', true);
    }

    /** Called after every record save: send a new key when the keyholder is new or changed. */
    static function sync($post_id)
    {
        $kh   = self::keyholder($post_id);
        $info = get_post_meta($post_id, self::META_INFO, true) ?: [];
        if (!$kh || !$kh['email']) {
            // No keyholder (or no email to send to) — no key may stay valid
            if ($info || get_post_meta($post_id, self::META_HASH, true)) {
                delete_post_meta($post_id, self::META_HASH);
                delete_post_meta($post_id, self::META_INFO);
            }
            return;
        }
        if (($info['email'] ?? '') === $kh['email'] && get_post_meta($post_id, self::META_HASH, true)) {
            // Same person — just keep the shown name current
            if (($info['name'] ?? '') !== $kh['name']) {
                $info['name'] = $kh['name'];
                update_post_meta($post_id, self::META_INFO, $info);
            }
            return;
        }
        self::send_key($post_id, $kh);
    }

    /** Make a fresh key (old one stops working) and email it to the keyholder. */
    static function send_key($post_id, $kh = null)
    {
        $kh = $kh ?: self::keyholder($post_id);
        if (!$kh || !$kh['email']) return false;
        $code = self::new_code();
        update_post_meta($post_id, self::META_HASH, self::hash_key($code));
        update_post_meta($post_id, self::META_INFO, [
            'name' => $kh['name'], 'email' => $kh['email'], 'sent_at' => current_time('mysql'),
        ]);

        $owner = self::owner_label($post_id);
        $msg  = "Hello {$kh['name']},\r\n\r\n";
        $msg .= "{$owner} has chosen you as the KEYHOLDER for their Family Lighthouse.\r\n\r\n";
        $msg .= "The Family Lighthouse holds important information, wishes and messages for their family. ";
        $msg .= "When the time comes, you are the person who opens it for the beneficiaries. ";
        $msg .= "You do NOT need to do anything right now.\r\n\r\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n";
        $msg .= "YOUR KEY: {$code}\r\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n\r\n";
        $msg .= "WHEN THE TIME COMES:\r\n";
        $msg .= "1. Open this link:\r\n   " . self::link($code) . "\r\n";
        $msg .= "2. Check the name shown and press \"Activate\".\r\n";
        $msg .= "3. Each beneficiary gets an email inviting them into the Family Lighthouse.\r\n\r\n";
        $msg .= "No death certificate is needed. Please keep this email somewhere safe and do not share the key.\r\n";
        $msg .= "If you get a newer key email later, only the newest key works.\r\n\r\n";
        $msg .= "— Family Lighthouse";
        wp_mail($kh['email'], "You are the Keyholder for {$owner}'s Family Lighthouse", $msg);

        LH_Admin::log_activity('keyholder_key_sent', "Keyholder key sent to {$kh['email']} for record #{$post_id}.", $post_id);
        return true;
    }

    /* ── Activation ──────────────────────────────────────── */

    /**
     * Open the Lighthouse for every beneficiary allowed to see it after the owner passes
     * (privilege "view after I pass away", or a beneficiary with no access row yet).
     * Returns the number of beneficiaries emailed.
     */
    static function unlock($post_id, $by_name, $by_uid = 0)
    {
        if (self::is_unlocked($post_id)) return 0;
        update_post_meta($post_id, '_flp_unlocked_at', current_time('mysql'));
        update_post_meta($post_id, '_flp_unlocked_by', (int) $by_uid);
        update_post_meta($post_id, '_flp_unlocked_by_name', sanitize_text_field($by_name));

        $people   = get_post_meta($post_id, '_flp_access_people', true) ?: [];
        $children = get_post_meta($post_id, '_flp_children', true) ?: [];
        $owner    = self::owner_label($post_id);
        $login    = lhp_page_url('login');
        $owner_ids = array_filter([(int) get_post_meta($post_id, '_flp_owner_id', true), (int) get_post_meta($post_id, '_flp_owner2_id', true)]);

        // Who gets it: access rows on "after I pass away", plus beneficiaries with no row
        $by_name_row = [];
        foreach ($people as $i => $p) $by_name_row[strtolower(trim($p['full_name'] ?? ''))] = $i;
        foreach ($children as $c) {
            $n = strtolower(trim($c['full_name'] ?? ''));
            if ($n === '' || isset($by_name_row[$n])) continue;
            $people[] = ['id' => uniqid('ap_'), 'full_name' => trim($c['full_name']), 'email' => strtolower(trim($c['email'] ?? '')), 'privilege' => 'view_after_death', 'status' => 'pending', 'user_id' => 0];
            $by_name_row[$n] = count($people) - 1;
        }
        $child_email = [];
        foreach ($children as $c) {
            $ce = strtolower(trim($c['email'] ?? ''));
            if (is_email($ce)) $child_email[strtolower(trim($c['full_name'] ?? ''))] = $ce;
        }

        $notified = 0;
        foreach ($people as &$p) {
            if (($p['privilege'] ?? 'view_after_death') !== 'view_after_death') continue;
            $p['status'] = 'active';
            $email = strtolower(trim($p['email'] ?? ''));
            if (!is_email($email)) $email = $child_email[strtolower(trim($p['full_name'] ?? ''))] ?? '';
            if (!is_email($email)) continue;
            $p['email'] = $email;
            $name = $p['full_name'] ?? '';

            $u = get_user_by('email', $email);
            $is_new = false;
            if (!$u) {
                $uid = wp_insert_user([
                    'user_login' => sanitize_user($email, true), 'user_email' => $email,
                    'user_pass' => wp_generate_password(24), 'display_name' => $name,
                    'role' => 'lighthouse_delegated',
                ]);
                if (is_wp_error($uid)) continue;
                $u = get_userdata($uid);
                $is_new = true;
            }
            $uid = (int) $u->ID;
            if (in_array($uid, $owner_ids, true)) continue;
            $p['user_id'] = $uid;
            $has_primary = (bool) array_intersect((array) $u->roles, ['lighthouse_parent', 'lighthouse_planner', 'administrator']);
            if (!$has_primary && !in_array('lighthouse_delegated', (array) $u->roles, true)) $u->add_role('lighthouse_delegated');
            $rec = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
            if (!in_array($post_id, $rec)) { $rec[] = $post_id; update_user_meta($uid, '_flp_delegated_record_ids', $rec); }

            $msg  = "Hello {$name},\r\n\r\n";
            $msg .= "{$by_name}, the Keyholder, has opened {$owner}'s Family Lighthouse for you.\r\n\r\n";
            $msg .= "As a beneficiary, you can now see the information, wishes, documents and messages left for the family.\r\n\r\n";
            if ($has_primary) {
                $msg .= "Log in with your usual email and password:\r\n{$login}\r\n";
                $msg .= "Then choose \"Shared with me\".\r\n\r\n";
            } else {
                // First entry: the link logs them in and they are asked to set up a password
                if ($is_new || !get_user_meta($uid, '_flp_password_chosen', true)) update_user_meta($uid, '_flp_needs_password', 1);
                $msg .= "Click here to enter the Family Lighthouse (link works for 7 days):\r\n" . LH_Email::generate_magic_link($uid, $login, 7 * 24) . "\r\n\r\n";
                $msg .= "The first time you enter, you will be asked to set up a password. ";
                $msg .= "After that, log in at {$login} with this email ({$email}) and your password.\r\n";
                $msg .= "If the link has expired, use \"Forgot password\" on the login page.\r\n\r\n";
            }
            $msg .= "— Family Lighthouse";
            if (wp_mail($email, "You are invited into {$owner}'s Family Lighthouse", $msg)) $notified++;
        }
        unset($p);
        update_post_meta($post_id, '_flp_access_people', $people);

        // Tell the owners, so a mistaken activation can be undone quickly
        foreach ($owner_ids as $oid) {
            $o = get_userdata($oid);
            if (!$o || !is_email($o->user_email)) continue;
            $m  = "Hello {$o->display_name},\r\n\r\n";
            $m .= "{$by_name} used the Keyholder key to open your Family Lighthouse for your beneficiaries.\r\n";
            $m .= "{$notified} beneficiar" . ($notified === 1 ? 'y was' : 'ies were') . " emailed.\r\n\r\n";
            $m .= "If this was a mistake, log in and press \"Lock again\" in \"Access after you pass away\":\r\n{$login}\r\n\r\n";
            $m .= "— Family Lighthouse";
            wp_mail($o->user_email, 'Your Family Lighthouse was opened by the Keyholder', $m);
        }

        LH_Admin::log_activity('lighthouse_unlocked', "Family Lighthouse activated by {$by_name} — {$notified} beneficiaries emailed.", $post_id, $by_uid);
        return $notified;
    }

    /** Owner undoes an activation: "after I pass away" beneficiaries lose access again. */
    static function lhp_keyholder_relock()
    {
        LH_Ajax::verify();
        $post_id = intval($_POST['record_id'] ?? 0);
        if (!$post_id || !LH_Auth::can_edit_record($post_id)) wp_send_json_error('Access denied.');
        delete_post_meta($post_id, '_flp_unlocked_at');
        delete_post_meta($post_id, '_flp_unlocked_by');
        delete_post_meta($post_id, '_flp_unlocked_by_name');
        $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
        foreach ($people as &$p) {
            if (($p['privilege'] ?? '') === 'view_after_death' && empty($p['death_doc_id'])) $p['status'] = 'pending';
        }
        unset($p);
        update_post_meta($post_id, '_flp_access_people', $people);
        LH_Admin::log_activity('lighthouse_relocked', "Family Lighthouse locked again by the owner.", $post_id, get_current_user_id());
        wp_send_json_success(['locked' => true]);
    }

    /** Owner sends the keyholder a fresh key (the old key stops working). */
    static function lhp_keyholder_resend()
    {
        LH_Ajax::verify();
        $post_id = intval($_POST['record_id'] ?? 0);
        if (!$post_id || !LH_Auth::can_edit_record($post_id)) wp_send_json_error('Access denied.');
        $kh = self::keyholder($post_id);
        if (!$kh || !$kh['email']) wp_send_json_error('Please add the Keyholder\'s email address first and save.');
        self::send_key($post_id, $kh);
        wp_send_json_success(self::status($post_id));
    }

    /** What the owner's dashboard shows. */
    static function status($post_id)
    {
        $info = get_post_meta($post_id, self::META_INFO, true) ?: [];
        return [
            'key_sent_to'     => $info['email'] ?? '',
            'key_sent_at'     => $info['sent_at'] ?? '',
            'unlocked_at'     => get_post_meta($post_id, '_flp_unlocked_at', true) ?: '',
            'unlocked_by'     => get_post_meta($post_id, '_flp_unlocked_by_name', true) ?: '',
        ];
    }

    /* ── Public key page (?lhp_key=CODE) ─────────────────── */

    static function handle_link()
    {
        if (!isset($_GET['lhp_key'])) return;
        nocache_headers();
        $code = strtoupper(sanitize_text_field(wp_unslash($_POST['lhp_key_code'] ?? $_GET['lhp_key'])));

        // Slow down guessing: 10 wrong tries per hour per address
        $ip_key = 'lhp_key_try_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
        $tries  = (int) get_transient($ip_key);
        if ($tries >= 10) self::page('Please try again later', '<p>Too many attempts. Please wait an hour and try again.</p>', 429);

        $post_id = $code !== '' ? self::find_record($code) : 0;
        if ($code !== '' && !$post_id) set_transient($ip_key, $tries + 1, HOUR_IN_SECONDS);

        if (!$post_id) {
            $err = $code !== '' ? '<p style="color:#b91c1c">That key did not work. Please check it and try again. Only the newest key from your emails works.</p>' : '';
            self::page('Enter your key', $err .
                '<p>Type the key from your Keyholder email.</p>' . self::form('', 'Continue', false));
        }

        $owner = esc_html(self::owner_label($post_id));
        if (self::is_unlocked($post_id)) {
            self::page('Already open', "<p>{$owner}'s Family Lighthouse is already open. The beneficiaries were emailed an invitation.</p>");
        }

        $info = get_post_meta($post_id, self::META_INFO, true) ?: [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['lhp_key_confirm'])) {
            $n = self::unlock($post_id, $info['name'] ?? 'The Keyholder');
            self::page('Done — thank you',
                "<p>{$owner}'s Family Lighthouse is now open for the beneficiaries.</p>" .
                '<p>' . (int) $n . ' beneficiar' . ($n === 1 ? 'y has' : 'ies have') . ' been emailed an invitation to come in.</p>');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $err = !empty($_POST['lhp_key_code']) && empty($_POST['lhp_key_confirm']) && isset($_POST['lhp_key_step'])
                ? '<p style="color:#b91c1c">Please tick the box to confirm.</p>' : '';
        } else {
            $err = '';
        }

        self::page('Open the Family Lighthouse',
            '<p>Hello ' . esc_html($info['name'] ?? '') . ',</p>' .
            "<p>You are the Keyholder for <strong>{$owner}'s Family Lighthouse</strong>.</p>" .
            '<p>Pressing <strong>Activate</strong> opens it for every beneficiary the owner chose, and each of them gets an email invitation. No death certificate is needed.</p>' .
            $err . self::form($code, 'Activate', true));
    }

    private static function form($code, $button, $confirm)
    {
        $h  = '<form method="post" action="' . esc_url(add_query_arg('lhp_key', '', home_url('/'))) . '">';
        $h .= $confirm
            ? '<input type="hidden" name="lhp_key_code" value="' . esc_attr($code) . '"><input type="hidden" name="lhp_key_step" value="1">'
            : '<input type="text" name="lhp_key_code" autocomplete="off" placeholder="XXXX-XXXX-XXXX" style="width:100%;font-size:20px;padding:12px;border:1px solid #cbd5e1;border-radius:8px;letter-spacing:2px;box-sizing:border-box">';
        if ($confirm) {
            $h .= '<label style="display:flex;gap:10px;align-items:flex-start;margin:18px 0;font-size:17px">'
                . '<input type="checkbox" name="lhp_key_confirm" value="1" style="width:22px;height:22px;margin-top:2px">'
                . '<span>I confirm the owner has passed away (or asked me to open it now).</span></label>';
        }
        $h .= '<button type="submit" style="margin-top:16px;background:#1e3a8a;color:#fff;border:0;border-radius:8px;padding:14px 26px;font-size:18px;font-weight:600;cursor:pointer">' . esc_html($button) . '</button>';
        return $h . '</form>';
    }

    private static function page($title, $body, $code = 200)
    {
        status_header($code);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow"><title>' . esc_html($title) . ' — Family Lighthouse</title></head>'
            . '<body style="margin:0;background:#f1f5f9;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1e293b">'
            . '<div style="max-width:560px;margin:48px auto;padding:0 16px">'
            . '<div style="font-size:22px;font-weight:700;color:#1e3a8a;margin-bottom:16px">&#128273; Family Lighthouse</div>'
            . '<div style="background:#fff;border-radius:14px;padding:28px;box-shadow:0 4px 18px rgba(15,23,42,.08);font-size:17px;line-height:1.6">'
            . '<h1 style="font-size:24px;margin:0 0 14px">' . esc_html($title) . '</h1>' . $body
            . '</div></div></body></html>';
        exit;
    }
}
