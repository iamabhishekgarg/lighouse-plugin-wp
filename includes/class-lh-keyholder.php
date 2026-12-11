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
        // (not on wp_set_password: WordPress also fires that when an account is created)
        add_action('after_password_reset', function ($user) { self::password_chosen($user->ID); });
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

    /**
     * The keyholder gets a normal account so they use the dashboard like everyone else.
     * Owners, planners and admins keep their own account and see it under "Shared with me".
     */
    static function ensure_account($post_id, $kh)
    {
        $u = get_user_by('email', $kh['email']);
        if (!$u) {
            $uid = wp_insert_user([
                'user_login' => sanitize_user($kh['email'], true), 'user_email' => $kh['email'],
                'user_pass' => wp_generate_password(24), 'display_name' => $kh['name'],
                'role' => 'lighthouse_delegated',
            ]);
            if (is_wp_error($uid)) return 0;
            $u = get_userdata($uid);
        }
        $uid = (int) $u->ID;
        $has_primary = (bool) array_intersect((array) $u->roles, ['lighthouse_parent', 'lighthouse_planner', 'administrator']);
        if (!$has_primary && !in_array('lighthouse_delegated', (array) $u->roles, true)) $u->add_role('lighthouse_delegated');
        $rec = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
        if (!in_array($post_id, $rec)) { $rec[] = $post_id; update_user_meta($uid, '_flp_delegated_record_ids', $rec); }
        return $uid;
    }

    /** True when this user is the current keyholder of the record. */
    static function is_keyholder($post_id, $uid)
    {
        $info = get_post_meta($post_id, self::META_INFO, true) ?: [];
        $u = get_userdata($uid);
        return $u && !empty($info['email']) && strtolower($u->user_email) === strtolower($info['email']);
    }

    /** Make a fresh key (old one stops working) and email it to the keyholder. */
    static function send_key($post_id, $kh = null)
    {
        $kh = $kh ?: self::keyholder($post_id);
        if (!$kh || !$kh['email']) return false;
        $uid  = self::ensure_account($post_id, $kh);
        $code = self::new_code();
        update_post_meta($post_id, self::META_HASH, self::hash_key($code));
        update_post_meta($post_id, self::META_INFO, [
            'name' => $kh['name'], 'email' => $kh['email'], 'uid' => $uid, 'sent_at' => current_time('mysql'),
        ]);

        $owner = self::owner_label($post_id);
        $login = lhp_page_url('login');
        $msg  = "Hello {$kh['name']},\r\n\r\n";
        $msg .= "{$owner} has chosen you as the KEYHOLDER for their Family Lighthouse.\r\n\r\n";
        $msg .= "The Family Lighthouse holds important information, wishes and messages for their family. ";
        $msg .= "When the time comes, you are the person who opens it for the beneficiaries. ";
        $msg .= "You do NOT need to do anything right now.\r\n\r\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n";
        $msg .= "YOUR KEY: {$code}\r\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n\r\n";
        $u = $uid ? get_userdata($uid) : null;
        $has_login = $u && (array_intersect((array) $u->roles, ['lighthouse_parent', 'lighthouse_planner', 'administrator']) || get_user_meta($uid, '_flp_password_chosen', true));
        $msg .= "Your key link:\r\n" . self::link($code) . "\r\n\r\n";
        $msg .= $has_login
            ? "The link opens the login page. Log in with your usual email ({$kh['email']}) and password, and you will see {$owner}'s Family Lighthouse on your Keyholder page.\r\n\r\n"
            : "The first time you open it, you will be asked to set up a password. It then takes you to your Keyholder page, where you will see {$owner}'s Family Lighthouse.\r\n\r\n";
        $msg .= "WHEN THE TIME COMES:\r\n";
        $msg .= "1. Open your key link, or log in at {$login} with this email ({$kh['email']}).\r\n";
        $msg .= "2. Press \"Unlock for all beneficiaries\", tick the box to confirm, and press \"Unlock\".\r\n";
        $msg .= "3. Each beneficiary gets an email invitation and view-only access.\r\n\r\n";
        $msg .= "No death certificate is needed. Please keep this email somewhere safe and do not share the key.\r\n";
        $msg .= "If you get a newer key email later, only the newest key works.\r\n\r\n";
        $msg .= "— Family Lighthouse";
        LH_Email::send_html($kh['email'], "You are the Keyholder for {$owner}'s Family Lighthouse", $msg, 'Open my Keyholder page', self::link($code));

        LH_Admin::log_activity('keyholder_key_sent', "Keyholder key sent to {$kh['email']} for record #{$post_id}.", $post_id);
        return true;
    }

    /* ── Activation ──────────────────────────────────────── */

    /**
     * Open the Family Lighthouse for every beneficiary allowed to see it after the owner passes
     * (privilege "view after I pass away", or a beneficiary with no access row yet).
     * Returns the number of beneficiaries emailed.
     */
    static function unlock($post_id, $by_name, $by_uid = 0)
    {
        if (self::is_unlocked($post_id)) return 0;
        // Show the name the owner gave the Keyholder, not the name on the Keyholder's own account
        if ($by_uid && self::is_keyholder($post_id, $by_uid)) {
            $kh_row = self::keyholder($post_id);
            if ($kh_row && trim($kh_row['name'] ?? '') !== '') $by_name = trim($kh_row['name']);
        }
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
        $emailed_names = []; $no_email_names = []; $already_names = []; $no_access_names = [];
        foreach ($people as &$p) {
            $priv_now = $p['privilege'] ?? 'view_after_death';
            if ($priv_now !== 'view_after_death') {
                if ($priv_now === 'no_access') $no_access_names[] = $p['full_name'] ?? '';
                else $already_names[] = $p['full_name'] ?? '';
                continue;
            }
            $p['status'] = 'active';
            $email = strtolower(trim($p['email'] ?? ''));
            if (!is_email($email)) $email = $child_email[strtolower(trim($p['full_name'] ?? ''))] ?? '';
            if (!is_email($email)) { $no_email_names[] = $p['full_name'] ?? ''; continue; }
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

            $btn_url = $login;
            $msg  = "Hello {$name},\r\n\r\n";
            $msg .= "{$by_name}, the Keyholder, has opened {$owner}'s Family Lighthouse for you.\r\n\r\n";
            $msg .= "As a beneficiary, you can now see the information, wishes, documents and messages left for the family.\r\n\r\n";
            if ($has_primary) {
                $msg .= "Log in with your usual email and password:\r\n{$login}\r\n";
                $msg .= "Then choose \"Shared with me\".\r\n\r\n";
            } else {
                // First entry: the link logs them in and they are asked to set up a password
                if ($is_new || !get_user_meta($uid, '_flp_password_chosen', true)) update_user_meta($uid, '_flp_needs_password', 1);
                $btn_url = LH_Email::generate_magic_link($uid, $login, 7 * 24);
                $msg .= "Click here to enter the Family Lighthouse (link works for 7 days):\r\n" . $btn_url . "\r\n\r\n";
                $msg .= "The first time you enter, you will be asked to set up a password. ";
                $msg .= "After that, log in at {$login} with this email ({$email}) and your password.\r\n";
                $msg .= "If the link has expired, use \"Forgot password\" on the login page.\r\n\r\n";
            }
            $msg .= "— Family Lighthouse";
            if (LH_Email::send_html($email, "You are invited into {$owner}'s Family Lighthouse", $msg, 'Open the Family Lighthouse', $btn_url)) { $notified++; $emailed_names[] = $name; }
        }
        unset($p);
        update_post_meta($post_id, '_flp_access_people', $people);

        // Tell the owners, so a mistaken activation can be undone quickly
        foreach ($owner_ids as $oid) {
            $o = get_userdata($oid);
            if (!$o || !is_email($o->user_email)) continue;
            $m  = "Hello {$o->display_name},\r\n\r\n";
            $m .= "{$by_name} used the Keyholder key to open your Family Lighthouse for your beneficiaries.\r\n";
            $m .= "{$notified} beneficiar" . ($notified === 1 ? 'y was' : 'ies were') . " emailed" . ($emailed_names ? ': ' . implode(', ', array_filter($emailed_names)) : '') . ".\r\n";
            $why = [];
            $no_email_names = array_filter($no_email_names); $already_names = array_filter($already_names); $no_access_names = array_filter($no_access_names);
            if ($no_email_names)  $why[] = implode(' and ', [implode(', ', $no_email_names)]) . ' ' . (count($no_email_names) === 1 ? 'has' : 'have') . ' no email address, so no invitation could be sent.';
            if ($already_names)   $why[] = implode(', ', $already_names) . ' ' . (count($already_names) === 1 ? 'already has' : 'already have') . ' access, so no invitation was needed.';
            if ($no_access_names) $why[] = implode(', ', $no_access_names) . ' ' . (count($no_access_names) === 1 ? 'is' : 'are') . ' set to "Do Not Grant Access" and was not invited.';
            if ($why) $m .= implode("\r\n", $why) . "\r\n";
            $m .= "\r\n";
            $m .= "If this was a mistake, log in and press \"Lock again\" in \"Who can open your Family Lighthouse after you pass away\":\r\n{$login}\r\n\r\n";
            $m .= "— Family Lighthouse";
            LH_Email::send_html($o->user_email, 'Your Family Lighthouse was opened by the Keyholder', $m, 'Open my Family Lighthouse', $login);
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

    /* ── Keyholder activates from the dashboard ──────────── */

    static function lhp_keyholder_activate()
    {
        LH_Ajax::verify();
        $post_id = intval($_POST['record_id'] ?? 0);
        $uid = get_current_user_id();
        if (!$post_id || !self::is_keyholder($post_id, $uid)) wp_send_json_error('Only the Keyholder can do this.');
        if (empty($_POST['confirm'])) wp_send_json_error('Please tick the box to confirm.');
        if (self::is_unlocked($post_id)) wp_send_json_success(['notified' => 0, 'already' => true]);
        $me = get_userdata($uid);
        $n = self::unlock($post_id, $me->display_name ?: 'The Keyholder', $uid);
        wp_send_json_success(['notified' => $n]);
    }

    /** Records where this user is the current keyholder (other people's Family Lighthouses only). */
    static function records_for($uid)
    {
        $u = get_userdata($uid);
        if (!$u) return [];
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s",
            self::META_INFO, '%' . $wpdb->esc_like(strtolower($u->user_email)) . '%'
        ));
        return array_values(array_filter(array_map('intval', $ids), function ($rid) use ($uid) {
            return self::is_keyholder($rid, $uid);
        }));
    }

    /* ── Key link (?lhp_key=CODE): takes the keyholder to their dashboard ── */

    static function handle_link()
    {
        if (!isset($_GET['lhp_key'])) return;
        nocache_headers();
        $code = strtoupper(sanitize_text_field(wp_unslash($_GET['lhp_key'])));

        // Slow down guessing: 10 wrong tries per hour per address
        $ip_key = 'lhp_key_try_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
        $tries  = (int) get_transient($ip_key);
        if ($tries >= 10) self::page('Please try again later', '<p>Too many attempts. Please wait an hour and try again.</p>', 429);

        $post_id = self::find_record($code);
        if (!$post_id) {
            set_transient($ip_key, $tries + 1, HOUR_IN_SECONDS);
            self::page('This key did not work',
                '<p>Please use the link in your newest Keyholder email. Only the newest key works.</p>' .
                '<p>You can also <a href="' . esc_url(lhp_page_url('login')) . '">log in</a> and open your dashboard.</p>', 404);
        }

        $info = get_post_meta($post_id, self::META_INFO, true) ?: [];
        $kh_user = get_user_by('email', $info['email'] ?? '');
        if (!$kh_user) $kh_user = get_userdata(self::ensure_account($post_id, ['name' => $info['name'] ?? '', 'email' => $info['email'] ?? '']));
        if (!$kh_user) self::page('Something went wrong', '<p>Please call us and we will help you.</p>', 500);
        $dest = self::dashboard_url($kh_user);

        if (is_user_logged_in()) {
            if (get_current_user_id() === (int) $kh_user->ID) { wp_safe_redirect($dest); exit; }
            self::page('Please log out first',
                '<p>You are logged in as a different person. Log out, then open your key link again.</p>' .
                '<p><a href="' . esc_url(wp_logout_url(self::link($code))) . '">Log out</a></p>');
        }

        // First visit: the key lets them in once so they can set up their password
        // (never for owner, planner or admin accounts, which already have a password)
        $has_primary = (bool) array_intersect((array) $kh_user->roles, ['lighthouse_parent', 'lighthouse_planner', 'administrator']);
        if (!$has_primary && !get_user_meta($kh_user->ID, '_flp_password_chosen', true)) {
            update_user_meta($kh_user->ID, '_flp_needs_password', 1);
            wp_set_current_user($kh_user->ID);
            wp_set_auth_cookie($kh_user->ID, false);
            wp_safe_redirect(add_query_arg('lhp_new_invite', '1', $dest));
            exit;
        }
        // After that they log in with their password
        wp_safe_redirect(add_query_arg('lhp_kh', '1', lhp_page_url('login')));
        exit;
    }

    static function dashboard_url($user)
    {
        $roles = (array) $user->roles;
        // Owners see other people's Family Lighthouses on the shared page too
        if (in_array('lighthouse_parent', $roles, true) || in_array('lighthouse_delegated', $roles, true)) return home_url('/delegated-dashboard/');
        return lhp_page_url('login');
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
