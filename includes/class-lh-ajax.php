<?php
class LH_Ajax
{
    static function init()
    {
    $nopriv = ['lhp_register', 'lhp_login', 'lhp_forgot_password', 'lhp_reset_password', 'lhp_validate_reset_key', 'lhp_register_via_invite', 'lhp_register_via_ep_link', 'lhp_verify_ep_otp'];
    $priv = [
      'lhp_logout',
      'lhp_get_records',
      'lhp_save_record',
      'lhp_delete_record',
    'lhp_get_record',
    'lhp_reveal_social_passwords',
    'lhp_get_profile',
    'lhp_start_own_lighthouse',
    'lhp_save_profile',
      'lhp_admin_get_users',
    'lhp_admin_get_records',
    'lhp_admin_create_user',
    'lhp_admin_delete_user',
    'lhp_admin_toggle_user',
    'lhp_admin_stats',
    'lhp_save_note',
    'lhp_get_notes',
    'lhp_upload_file',
    'lhp_delete_file',
    'lhp_get_clients',
    'lhp_save_client',
    'lhp_delete_client',
    'lhp_get_client_records',
    'lhp_get_my_records',
    'lhp_get_delegated_users',
    'lhp_save_delegated_user',
    'lhp_remove_delegated_user',
    'lhp_activate_delegated_access',
    'lhp_upload_death_doc',
    'lhp_activate_access_person',
    'lhp_send_access_otp',
    'lhp_verify_access_otp',
    'lhp_get_pending_reviews',
    'lhp_approve_access_person',
    'lhp_reject_access_person',
    'lhp_unlock_all_beneficiaries',
    'lhp_keyholder_relock',
    'lhp_keyholder_resend',
    'lhp_keyholder_activate',
    'lhp_get_my_delegated_records',
    'lhp_invite_parent',
    'lhp_create_parent_record',
    'lhp_get_invite_link',
    'lhp_set_invite_password',
    'lhp_save_ep_profile',
    'lhp_get_ep_profile',
    'lhp_generate_client_link',
    'lhp_resend_invite',
    'lhp_get_ep_links',
    'lhp_upload_logo',
    'lhp_delete_share_link',
    'lhp_get_ep_token',
    'lhp_save_owner2',
    'lhp_resend_verification',
    'lhp_resend_owner2_invite',
    'lhp_get_owner2',
    'lhp_set_password',
    'lhp_owner_delete_profile',
    'lhp_refresh_nonce',
    'lhp_download_file',
    'lhp_upload_item_photo',
    'lhp_delete_item_photo',
    'lhp_delegated_delete_account'
    ];

    // Action → class routing map (actions not listed here stay on LH_Ajax itself)
    $routing = [
      // LH_Record
      'lhp_get_records'        => 'LH_Record',
      'lhp_get_record'         => 'LH_Record',
      'lhp_reveal_social_passwords' => 'LH_Record',
      'lhp_save_record'        => 'LH_Record',
      'lhp_delete_record'      => 'LH_Record',
      'lhp_save_note'          => 'LH_Record',
      'lhp_get_notes'          => 'LH_Record',
      'lhp_upload_file'        => 'LH_Record',
      'lhp_delete_file'        => 'LH_Record',
      'lhp_download_file'      => 'LH_Record',
      'lhp_upload_item_photo'  => 'LH_Record',
      'lhp_delete_item_photo'  => 'LH_Record',
      'lhp_get_my_records'     => 'LH_Record',
      // LH_Access
      'lhp_get_delegated_users'       => 'LH_Access',
      'lhp_save_delegated_user'       => 'LH_Access',
      'lhp_remove_delegated_user'     => 'LH_Access',
      'lhp_activate_delegated_access' => 'LH_Access',
      'lhp_activate_access_person'    => 'LH_Access',
      'lhp_send_access_otp'           => 'LH_Access',
      'lhp_verify_access_otp'         => 'LH_Access',
      'lhp_get_pending_reviews'       => 'LH_Access',
      'lhp_approve_access_person'     => 'LH_Access',
      'lhp_reject_access_person'      => 'LH_Access',
      'lhp_unlock_all_beneficiaries'  => 'LH_Access',
      'lhp_keyholder_relock'          => 'LH_Keyholder',
      'lhp_keyholder_resend'          => 'LH_Keyholder',
      'lhp_keyholder_activate'        => 'LH_Keyholder',
      'lhp_upload_death_doc'          => 'LH_Access',
      'lhp_get_my_delegated_records'   => 'LH_Access',
      'lhp_delegated_delete_account'   => 'LH_Access',
      // LH_Planner
      'lhp_get_ep_profile'        => 'LH_Planner',
      'lhp_save_ep_profile'       => 'LH_Planner',
      'lhp_get_invite_link'       => 'LH_Planner',
      'lhp_set_invite_password'   => 'LH_Planner',
      'lhp_generate_client_link'  => 'LH_Planner',
      'lhp_resend_invite'         => 'LH_Planner',
      'lhp_get_ep_links'          => 'LH_Planner',
      'lhp_upload_logo'           => 'LH_Planner',
      'lhp_delete_share_link'     => 'LH_Planner',
      'lhp_get_ep_token'          => 'LH_Planner',
      'lhp_register_via_ep_link'  => 'LH_Planner',
      'lhp_verify_ep_otp'         => 'LH_Planner',
      'lhp_get_clients'           => 'LH_Planner',
      'lhp_save_client'           => 'LH_Planner',
      'lhp_delete_client'         => 'LH_Planner',
      'lhp_get_client_records'    => 'LH_Planner',
      // LH_Admin
      'lhp_admin_get_users'    => 'LH_Admin',
      'lhp_admin_get_records'  => 'LH_Admin',
      'lhp_admin_create_user'  => 'LH_Admin',
      'lhp_admin_delete_user'  => 'LH_Admin',
      'lhp_admin_toggle_user'  => 'LH_Admin',
      'lhp_admin_stats'        => 'LH_Admin',
      // LH_Profile
      'lhp_get_profile'          => 'LH_Profile',
      'lhp_save_profile'         => 'LH_Profile',
      'lhp_invite_parent'        => 'LH_Profile',
      'lhp_create_parent_record' => 'LH_Profile',
      'lhp_save_owner2'          => 'LH_Profile',
      'lhp_resend_verification'  => 'LH_Ajax',
      'lhp_resend_owner2_invite' => 'LH_Profile',
      'lhp_get_owner2'           => 'LH_Profile',
      'lhp_owner_delete_profile' => 'LH_Profile',
      'lhp_set_password'         => 'LH_Profile',
    ];

    foreach ($nopriv as $a) {
      $class = $routing[$a] ?? __CLASS__;
      add_action("wp_ajax_{$a}",        [$class, $a]);
      add_action("wp_ajax_nopriv_{$a}", [$class, $a]);
    }
    foreach ($priv as $a) {
      $class = $routing[$a] ?? __CLASS__;
      add_action("wp_ajax_{$a}", [$class, $a]);
    }
    }

    static function verify()
    {
    if (!check_ajax_referer('flp_nonce', 'nonce', false)) {
    wp_send_json_error('Security check failed.');
    }
    }

    /* Invitation set-password links (see LH_Email::set_password_text) last 7 days instead of 24 hours.
       The longer window applies only while this one key is being checked. */
    static function check_reset_key($key, $login)
    {
    $u = $login ? get_user_by('login', $login) : false;
    $long = $u && get_user_meta($u->ID, '_flp_long_reset', true);
    $week = function () { return 7 * DAY_IN_SECONDS; };
    if ($long) add_filter('password_reset_expiration', $week);
    $result = check_password_reset_key($key, $login);
    if ($long) remove_filter('password_reset_expiration', $week);
    return $result;
    }

    /* ── NONCE REFRESH ─────────────────────────────────── */
    static function lhp_refresh_nonce()
    {
    if (!is_user_logged_in()) wp_send_json_error('Not logged in.');
    wp_send_json_success(['nonce' => wp_create_nonce('flp_nonce')]);
    }

    /* ── REGISTER ──────────────────────────────────────── */
    static function lhp_register()
    {
    self::verify();
    $role = sanitize_key($_POST['role'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $pass = $_POST['password'] ?? '';
    $name = sanitize_text_field($_POST['full_name'] ?? '');

    if (!in_array($role, ['lighthouse_planner', 'lighthouse_parent']))
    wp_send_json_error('Invalid role.');
    if ($role === 'lighthouse_planner' && !lhp_planner_signup_enabled())
    wp_send_json_error('Estate Planner sign-up is not available yet. Please contact us at +1 508 205 9479.');
    if (!$name)
    wp_send_json_error('Full Name is required.');
    if (!preg_match('/^[a-zA-ZÀ-ÖØ-öø-ÿ \'\-\.]+$/u', $name))
    wp_send_json_error('Full Name may only contain letters, spaces, hyphens, and periods.');
    if (!is_email($email))
    wp_send_json_error('Invalid email address.');
    if (email_exists($email))
    wp_send_json_error('An account with this email already exists.');
    if ($pw = lhp_password_problem($pass))
    wp_send_json_error($pw);

    $user_id = wp_insert_user([
    'user_login' => $email,
    'user_email' => $email,
    'user_pass' => $pass,
    'display_name' => $name,
    'role' => $role,
    ]);

    if (is_wp_error($user_id))
    wp_send_json_error($user_id->get_error_message());

    // Force display_name and split first/last name so initials render correctly on first login
    $name_parts = preg_split('/\s+/', trim($name), 2);
    wp_update_user([
      'ID'           => $user_id,
      'display_name' => $name,
      'first_name'   => $name_parts[0] ?? '',
      'last_name'    => $name_parts[1] ?? '',
    ]);

    if ($role === 'lighthouse_planner') {
    $planner_phone = sanitize_text_field($_POST['phone'] ?? '');
    if (!LH_Profile::validate_phone($planner_phone))
      wp_send_json_error('Phone number must be at least 10 digits.');
    update_user_meta($user_id, '_flp_firm_name', sanitize_text_field($_POST['firm_name'] ?? ''));
    update_user_meta($user_id, '_flp_phone', $planner_phone);
    update_user_meta($user_id, '_flp_internal_ref', sanitize_text_field($_POST['internal_ref'] ?? ''));
    } else {
    $phone = sanitize_text_field($_POST['phone'] ?? '');
    if ($phone !== '' && !LH_Profile::validate_phone($phone))
      wp_send_json_error('Mobile Phone must be exactly 10 digits.');
    update_user_meta($user_id, '_flp_phone', $phone);

    // If an invite token is present, link to the planner's existing record
    $invite_token = sanitize_text_field($_POST['invite_token'] ?? '');
    $linked = false;
    if ($invite_token) {
      $records = get_posts([
        'post_type'      => 'lh_record',
        'posts_per_page' => 1,
        'meta_query'     => [['key' => '_flp_invite_token', 'value' => $invite_token, 'compare' => '=']],
      ]);
      if ($records) {
        $record_id = $records[0]->ID;
        update_post_meta($record_id, '_flp_owner_id', $user_id);
        update_user_meta($user_id, '_flp_record_id', $record_id);
        delete_post_meta($record_id, '_flp_invite_token');
        $linked = true;
      }
    }

    if (!$linked) {
      // Auto-create draft record for parent
      $record_id = wp_insert_post([
        'post_type'   => 'lh_record',
        'post_title'  => $name . "'s Family Lighthouse",
        'post_status' => 'publish',
        'post_author' => $user_id,
      ]);
      update_post_meta($record_id, '_flp_owner_id', $user_id);
      update_post_meta($record_id, '_flp_planner_id', 0);
      update_post_meta($record_id, '_flp_status', 'draft');
      update_post_meta($record_id, '_flp_completion', 0);
      update_user_meta($user_id, '_flp_record_id', $record_id);
    }

    // Optional co-owner added during registration
    $co_name  = sanitize_text_field($_POST['coowner_name']  ?? '');
    $co_email = sanitize_email($_POST['coowner_email'] ?? '');
    if ($co_name && $co_email && is_email($co_email) && isset($record_id) && $record_id) {
      $co_existing = get_user_by('email', $co_email);
      $co_id = 0;
      if ($co_existing) {
        $co_id = $co_existing->ID;
        if (!in_array('lighthouse_parent', (array)$co_existing->roles)) {
          $co_existing->set_role('lighthouse_parent');
        }
      } else {
        $co_pass = wp_generate_password(10, false);
        $co_id   = wp_insert_user([
          'user_login'   => $co_email,
          'user_email'   => $co_email,
          'user_pass'    => $co_pass,
          'display_name' => $co_name,
          'role'         => 'lighthouse_parent',
        ]);
        if (!is_wp_error($co_id)) {
          $login_url = lhp_page_url('login');
          $owner_obj = get_userdata($user_id);
          wp_mail($co_email, 'You\'ve been added as a Family Lighthouse co-owner',
            "Hello {$co_name},\r\n\r\n{$owner_obj->display_name} has added you as a co-owner of their Family Lighthouse record.\r\n\r\n" .
            "Login: {$login_url}\r\nEmail: {$co_email}\r\n\r\n" .
            LH_Email::set_password_text($co_id) . "\r\n— Family Lighthouse");
        }
      }
      if ($co_id && !is_wp_error($co_id)) {
        update_post_meta($record_id, '_flp_owner2_id', $co_id);
        update_post_meta($record_id, '_flp_owner2', [
          'full_name' => $co_name,
          'email'     => $co_email,
          'phone'     => '',
        ]);
      }
    }
    }

    if ($role === 'lighthouse_parent') {
      // The account works straight away; a notice on the dashboard stays until the address is confirmed.
      update_user_meta($user_id, '_flp_email_unverified', 1);
      LH_Email::send_verification($user_id);
    }

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);

    if ($role === 'lighthouse_planner') {
        $redirect = home_url('/planner-dashboard');
    } elseif ($role === 'lighthouse_delegated') {
        $redirect = home_url('/delegated-dashboard');
    } else {
        $redirect = home_url('/dashboard');
    }

    wp_send_json_success(['redirect' => $redirect]);
    }

    /* ── REGISTER VIA INVITE LINK ──────────────────────── */
    static function lhp_register_via_invite()
    {
    self::verify();
    $token = sanitize_text_field($_POST['token'] ?? '');
    $name  = sanitize_text_field($_POST['full_name'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $phone = sanitize_text_field($_POST['phone'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if (!$token) wp_send_json_error('Invalid invitation.');
    if (!$name)  wp_send_json_error('Full name is required.');
    if (!is_email($email)) wp_send_json_error('Invalid email address.');
    if (email_exists($email)) wp_send_json_error('An account with this email already exists. Please log in.');
    if ($pw = lhp_password_problem($pass)) wp_send_json_error($pw);

    // Find EP who owns this token + check if already claimed
    $ep_id       = 0;
    $token_lower = strtolower($token);
    $users = get_users(['meta_key' => '_flp_share_links', 'number' => -1, 'fields' => ['ID']]);
    foreach ($users as $u) {
    $links = get_user_meta($u->ID, '_flp_share_links', true) ?: [];
    foreach ($links as $l) {
      if (strtolower($l['token'] ?? '') === $token_lower) {
        if (!empty($l['client_id']) && (int) $l['client_id'] > 0)
          wp_send_json_error('This invitation has already been used. Please sign in or contact your planner for a new link.');
        $ep_id = $u->ID;
        break 2;
      }
    }
    }
    if (!$ep_id) wp_send_json_error('Invalid or expired invitation.');

    // Generate 6-digit OTP and store pending registration in transient (15 min)
    // Key prefixed with flow type to prevent collision with ep_welcome flow
    $otp = sprintf('%06d', random_int(0, 999999));
    $key = 'flp_otp_invite_' . md5(strtolower($email));
    set_transient($key, [
        'otp'          => $otp,
        'flow'         => 'invite',
        'ep_id'        => $ep_id,
        'invite_token' => $token,
        'name'         => $name,
        'email'        => $email,
        'phone'        => $phone,
        'password_hash' => wp_hash_password($pass), // never keep the plain password in the database
        'attempts'     => 0,
        'expires_at'   => time() + 15 * MINUTE_IN_SECONDS,
    ], 15 * MINUTE_IN_SECONDS);

    // Email OTP
    $site = get_bloginfo('name');
    wp_mail(
        $email,
        "Your {$site} verification code",
        "Hello {$name},\r\n\r\n" .
        "Your email verification code is:\r\n\r\n" .
        "    {$otp}\r\n\r\n" .
        "This code expires in 15 minutes.\r\n\r\n" .
        "If you did not request this, please ignore this email.\r\n\r\n" .
        "— The {$site} Team"
    );

    $at     = strpos($email, '@');
    $local  = substr($email, 0, $at);
    $domain = substr($email, $at);
    $masked = substr($local, 0, min(2, strlen($local))) . str_repeat('*', max(0, strlen($local) - 2)) . $domain;

    wp_send_json_success(['step' => 'verify_otp', 'masked_email' => $masked]);
    }

    /* ── LOGIN ─────────────────────────────────────────── */
    static function lhp_login()
    {
    self::verify();

    // Brute-force protection: max 10 attempts per IP per 15 minutes.
    $ip       = preg_replace('/[^0-9a-fA-F:.,]/', '', $_SERVER['REMOTE_ADDR'] ?? '');
    $tkey     = 'lhp_login_attempts_' . md5($ip);
    $attempts = (int) get_transient($tkey);
    if ($attempts >= 10)
        wp_send_json_error('Too many login attempts. Please wait 15 minutes and try again.');

    $email = sanitize_email($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $user = wp_authenticate($email, $pass);
    if (is_wp_error($user)) {
        set_transient($tkey, $attempts + 1, 15 * MINUTE_IN_SECONDS);
        wp_send_json_error('Invalid email or password.');
    }

    // Clear attempt counter on successful login.
    delete_transient($tkey);

    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, true);

    $role = LH_Auth::current_role($user);
    if ($role === 'lighthouse_planner') {
        $redirect = home_url('/planner-dashboard');
    } elseif ($role === 'lighthouse_delegated') {
        $redirect = home_url('/delegated-dashboard');
    } else {
        $redirect = home_url('/dashboard');
    }
    // Came from a Keyholder key link: go straight to the Keyholder page
    if (!empty($_POST['keyholder']) && $role !== 'lighthouse_planner' && LH_Keyholder::records_for($user->ID)) {
        $redirect = home_url('/delegated-dashboard/');
    }

    wp_send_json_success(['redirect' => $redirect]);
    }

    /* ── A Keyholder / shared-access person starts a Family Lighthouse of their own ── */
    static function lhp_start_own_lighthouse()
    {
    self::verify();
    $user = wp_get_current_user();
    $uid  = (int) $user->ID;
    if (!$uid || array_intersect((array) $user->roles, ['lighthouse_planner', 'administrator', 'lhp_super_admin', 'lighthouse_law_firm']))
      wp_send_json_error('Access denied.');
    $existing = (int) get_user_meta($uid, '_flp_record_id', true);
    if (!$existing || !get_post($existing)) {
      $record_id = wp_insert_post([
        'post_type'   => 'lh_record',
        'post_title'  => $user->display_name . "'s Family Lighthouse",
        'post_status' => 'publish',
        'post_author' => $uid,
      ]);
      if (is_wp_error($record_id) || !$record_id) wp_send_json_error('Could not create your Family Lighthouse. Please try again.');
      update_post_meta($record_id, '_flp_owner_id', $uid);
      update_post_meta($record_id, '_flp_planner_id', 0);
      update_post_meta($record_id, '_flp_status', 'draft');
      update_post_meta($record_id, '_flp_completion', 0);
      update_user_meta($uid, '_flp_record_id', $record_id);
      LH_Admin::log_activity('record_created', "Own Family Lighthouse started by {$user->display_name}.", $record_id, $uid);
    }
    // Owner role comes first, so they land on their own dashboard. Keyholder and shared pages stay
    // available from its menu, because those are found by email, not by role.
    if (!in_array('lighthouse_parent', (array) $user->roles, true)) $user->add_role('lighthouse_parent');
    wp_send_json_success(['redirect' => home_url('/dashboard/')]);
    }

    /* ── FORGOT PASSWORD ────────────────────────────────── */
    static function lhp_forgot_password()
    {
    // No nonce: this form is used while signed out, often on a cached page whose nonce has expired.
    $email = sanitize_email($_POST['email'] ?? '');

    if (!is_email($email)) {
    wp_send_json_error('Invalid email address.');
    }

    $user = get_user_by('email', $email);

    // Always return success to prevent email enumeration
    if (!$user) {
    wp_send_json_success(['message' => "If an account exists with that email, you'll receive a reset link shortly."]);
    return;
    }

    delete_user_meta($user->ID, '_flp_long_reset'); // a normal reset request is back to 24 hours
    $key = get_password_reset_key($user);
    if (is_wp_error($key)) {
    wp_send_json_error('Unable to generate reset link. Please try again.');
    return;
    }

    $reset_url = add_query_arg(['action' => 'reset', 'key' => $key, 'login' => $user->user_login], lhp_page_url('login'));

    $subject = "Reset Password";
    $name    = esc_html($user->display_name);
    $url     = esc_url($reset_url);
    $message = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:1.6;color:#1f2937;max-width:560px">'
      . "<p>Dear {$name},</p>"
      . '<p>We received a request to reset the password associated with your Family Lighthouse account.</p>'
      . '<p>To choose a new password, please click the button below:</p>'
      . "<p style=\"margin:24px 0\"><a href=\"{$url}\" style=\"background:#4f46e5;color:#ffffff;text-decoration:none;padding:14px 28px;border-radius:8px;font-weight:bold;display:inline-block\">Reset Password</a></p>"
      . '<p>This link is valid for 24 hours.</p>'
      . "<p><strong>Didn't request a password reset?</strong><br>You can safely ignore this email. Your password will not change.</p>"
      . '<p>For your security, please do not share this password reset link with anyone.</p>'
      . '<p>Thank you for being part of Family Lighthouse.</p>'
      . '<p>Warm regards,<br>The Family Lighthouse Team<br><a href="https://familylighthouse.com/">https://familylighthouse.com/</a><br>Need help? Call us at +1 508 205 9479.</p>'
      . '<p style="font-size:14px;color:#6b7280">If the button does not work, copy this link into your browser:<br>' . $url . '</p></div>';

    wp_mail($user->user_email, $subject, $message, ['Content-Type: text/html; charset=UTF-8']);

    wp_send_json_success(['message' => "If an account exists with that email, you'll receive a reset link shortly."]);
    }

    /* ── RESET PASSWORD ────────────────────────────────── */
    static function lhp_reset_password()
    {
    // No nonce here: the single-use reset key in the link is the proof, and the page may be
    // opened by someone who was signed in as another user (stale nonce).
    $key   = sanitize_text_field($_POST['key']       ?? '');
    $login = sanitize_text_field($_POST['login']     ?? '');
    $pass  = $_POST['password']  ?? '';
    $pass2 = $_POST['password2'] ?? '';

    if (!$key || !$login) {
        wp_send_json_error('Invalid reset link. Please request a new one.');
    }
    if ($pw = lhp_password_problem($pass)) {
        wp_send_json_error($pw);
    }
    if ($pass !== $pass2) {
        wp_send_json_error('Passwords do not match.');
    }

    $user = self::check_reset_key($key, $login);
    if (is_wp_error($user)) {
        wp_send_json_error('This reset link has expired or is invalid. Please request a new one.');
    }

    reset_password($user, $pass);
    delete_user_meta($user->ID, '_flp_long_reset');
    wp_send_json_success([
        'message'  => 'Password updated! Redirecting to sign in…',
        'redirect' => lhp_page_url('login'),
    ]);
    }

    /* ── VALIDATE RESET KEY (page-load check) ──────────── */
    static function lhp_validate_reset_key()
    {
    $key   = sanitize_text_field($_POST['key']   ?? '');
    $login = sanitize_text_field($_POST['login'] ?? '');
    if (!$key || !$login) wp_send_json_error('Invalid reset link.');
    $user = self::check_reset_key($key, $login);
    if (is_wp_error($user)) wp_send_json_error('This reset link has expired or is invalid. Please request a new one.');
    wp_send_json_success();
    }

    /* ── LOGOUT ────────────────────────────────────────── */
    static function lhp_resend_verification()
    {
    self::verify();
    $uid = get_current_user_id();
    if (!get_user_meta($uid, '_flp_email_unverified', true)) wp_send_json_success('Your email is already confirmed.');
    $k = 'lhp_verifysend_' . $uid; $n = (int) get_transient($k);
    if ($n >= 5) wp_send_json_error('We sent this a few times already. Please check your inbox and spam folder, or try again in an hour.');
    set_transient($k, $n + 1, HOUR_IN_SECONDS);
    LH_Email::send_verification($uid);
    wp_send_json_success('We sent a new link to ' . wp_get_current_user()->user_email . '.');
    }

    /* ── LOGOUT ────────────────────────────────────────── */
    static function lhp_logout()
    {
    wp_logout();
    wp_send_json_success(['redirect' => lhp_page_url('login')]);
    }
}
