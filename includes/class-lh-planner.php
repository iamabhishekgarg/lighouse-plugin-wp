<?php
class LH_Planner
{
    /* ══════════════════════════════════════════════════════
     ESTATE PLANNER PROFILE
    ══════════════════════════════════════════════════════ */

    static function lhp_save_ep_profile()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');
    wp_update_user(['ID' => $uid, 'display_name' => sanitize_text_field($_POST['name'] ?? '')]);
    update_user_meta($uid, '_flp_firm_name', sanitize_text_field($_POST['firm_name'] ?? ''));
    update_user_meta($uid, '_flp_phone', sanitize_text_field($_POST['phone'] ?? ''));
    update_user_meta($uid, '_flp_bio', sanitize_textarea_field($_POST['bio'] ?? ''));
    $logo_id = intval($_POST['logo_id'] ?? 0);
    if ($logo_id) update_user_meta($uid, '_flp_logo_id', $logo_id);
    $logo_bg = in_array($_POST['logo_bg'] ?? '', ['light','dark'], true) ? $_POST['logo_bg'] : 'light';
    update_user_meta($uid, '_flp_logo_bg', $logo_bg);
    wp_send_json_success('Profile saved.');
    }

    static function lhp_get_ep_profile()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');
    $user = get_userdata($uid);
    wp_send_json_success([
    'name' => $user->display_name,
    'email' => $user->user_email,
    'firm_name' => get_user_meta($uid, '_flp_firm_name', true),
    'phone' => get_user_meta($uid, '_flp_phone', true),
    'bio' => get_user_meta($uid, '_flp_bio', true),
    'logo_id'  => (int) get_user_meta($uid, '_flp_logo_id', true),
    'logo_url' => ($lid = (int) get_user_meta($uid, '_flp_logo_id', true)) ? wp_get_attachment_url($lid) : '',
    'logo_bg'  => get_user_meta($uid, '_flp_logo_bg', true) ?: 'light',
    ]);
    }

    /* ══════════════════════════════════════════════════════
     CLIENT MANAGEMENT
    ══════════════════════════════════════════════════════ */

    static function lhp_get_clients()
    {
    LH_Ajax::verify();
    $role = LH_Auth::current_role();
    $uid = get_current_user_id();
    if (!in_array($role, ['lighthouse_planner', 'lhp_super_admin', 'lighthouse_law_firm', 'administrator']))
    wp_send_json_error('Access denied.');

    $args = [
    'post_type' => 'lh_client',
    'posts_per_page' => -1,
    'orderby' => 'date',
    'order' => 'DESC',
    ];
    if ($role === 'lighthouse_planner')
    $args['meta_query'] = [['key' => '_flp_planner_id', 'value' => $uid]];

    $clients = get_posts($args);
    $data = [];
    foreach ($clients as $c) {
    $records = get_posts([
      'post_type' => 'lh_record',
      'posts_per_page' => -1,
      'fields' => 'ids',
      'meta_query' => [['key' => '_flp_client_id', 'value' => $c->ID]],
    ]);
    $owner_id = (int) get_post_meta($c->ID, '_flp_owner_id', true);
    $owner = $owner_id ? get_userdata($owner_id) : null;
    $data[] = [
      'id' => $c->ID,
      'name' => LH_Record::clean_title($c->ID),
      'email' => get_post_meta($c->ID, '_flp_email', true),
      'phone' => get_post_meta($c->ID, '_flp_phone', true),
      'relationship' => get_post_meta($c->ID, '_flp_relationship', true),
      'notes' => get_post_meta($c->ID, '_flp_notes', true),
      'record_count' => count($records),
      'record_ids' => $records,
      'owner_id' => $owner_id,
      'owner_email' => $owner ? $owner->user_email : '',
      'planner_id' => (int) get_post_meta($c->ID, '_flp_planner_id', true),
      'created' => get_the_date('M j, Y', $c->ID),
    ];
    }
    wp_send_json_success($data);
    }

    static function lhp_save_client()
    {
    LH_Ajax::verify();
    $role = LH_Auth::current_role();
    $uid = get_current_user_id();
    $client_id = intval($_POST['client_id'] ?? 0);
    if (!in_array($role, ['lighthouse_planner', 'lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');

    $name = sanitize_text_field($_POST['name'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $phone = sanitize_text_field($_POST['phone'] ?? '');
    if (!$name)
    wp_send_json_error('Full name is required.');
    if ($email && !is_email($email))
    wp_send_json_error('Invalid email address.');
    if ($phone && !LH_Profile::validate_phone($phone)) {
    wp_send_json_error('Phone number must be at least 10 digits.');
    }

    $rel = sanitize_text_field($_POST['relationship'] ?? '');
    $notes = sanitize_textarea_field($_POST['notes'] ?? '');

    if ($client_id) {
    // Update
    wp_update_post(['ID' => $client_id, 'post_title' => $name]);
    } else {
    // Create
    $client_id = wp_insert_post([
      'post_type' => 'lh_client',
      'post_title' => $name,
      'post_status' => 'publish',
      'post_author' => $uid,
    ]);
    if (is_wp_error($client_id))
      wp_send_json_error('Failed to create client.');
    update_post_meta($client_id, '_flp_planner_id', $uid);
    }

    update_post_meta($client_id, '_flp_email', $email);
    update_post_meta($client_id, '_flp_phone', $phone);
    update_post_meta($client_id, '_flp_relationship', $rel);
    update_post_meta($client_id, '_flp_notes', $notes);

    LH_Admin::log_activity('client_saved', "Client '{$name}' saved.", $client_id);
    wp_send_json_success(['client_id' => $client_id]);
    }

    static function lhp_delete_client()
    {
    LH_Ajax::verify();
    $cid = intval($_POST['client_id'] ?? 0);
    $role = LH_Auth::current_role();
    if (!in_array($role, ['lighthouse_planner', 'lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');
    // Delete all records for this client too
    $recs = get_posts(['post_type' => 'lh_record', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_query' => [['key' => '_flp_client_id', 'value' => $cid]]]);
    foreach ($recs as $rid)
    wp_delete_post($rid, true);
    wp_delete_post($cid, true);
    wp_send_json_success('Client deleted.');
    }

    static function lhp_get_client_records()
    {
    LH_Ajax::verify();
    $cid = intval($_POST['client_id'] ?? 0);
    $role = LH_Auth::current_role();
    $uid = get_current_user_id();
    if (!$cid)
    wp_send_json_error('Invalid client.');
    // Verify planner owns this client
    if ($role === 'lighthouse_planner') {
    $planner = (int) get_post_meta($cid, '_flp_planner_id', true);
    if ($planner !== $uid)
      wp_send_json_error('Access denied.');
    }
    $records = get_posts([
    'post_type' => 'lh_record',
    'posts_per_page' => -1,
    'orderby' => 'date',
    'order' => 'DESC',
    'meta_query' => [['key' => '_flp_client_id', 'value' => $cid]],
    ]);
    $data = [];
    foreach ($records as $r) {
    $subject = get_post_meta($r->ID, '_flp_subject', true);
    $data[] = [
      'id' => $r->ID,
      'title' => LH_Record::clean_title($r->ID),
      'subject_name' => is_array($subject) ? ($subject['full_name'] ?? '') : '',
      'subject_dob' => is_array($subject) ? ($subject['dob'] ?? '') : '',
      'status' => get_post_meta($r->ID, '_flp_status', true) ?: 'draft',
      'completion' => (int) get_post_meta($r->ID, '_flp_completion', true),
      'created' => get_the_date('M j, Y', $r->ID),
    ];
    }
    wp_send_json_success($data);
    }

    /* ══════════════════════════════════════════════════════
     CLIENT LINK GENERATION
    ══════════════════════════════════════════════════════ */

    static function lhp_generate_client_link()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');

    $email = sanitize_email($_POST['email'] ?? '');
    $name = sanitize_text_field($_POST['name'] ?? '');
    if (!is_email($email))
    wp_send_json_error('Invalid email address.');

    $links = get_user_meta($uid, '_flp_share_links', true) ?: [];
    // Block duplicate unclaimed links for the same email
    foreach ($links as $l) {
    if (isset($l['client_email']) && strtolower($l['client_email']) === strtolower($email) && empty($l['client_id']))
      wp_send_json_error('An unused invitation already exists for this email address. Delete the existing link first.');
    }
    $token = strtolower(wp_generate_password(16, false));
    $ep_slug = self::ep_slug_for($uid);
    $link = home_url('/' . $ep_slug . '/invite/' . $token);

    $entry = [
    'token' => $token,
    'client_email' => $email,
    'client_name' => $name,
    'created' => time(),
    'client_id' => 0,
    'link' => $link,
    ];
    $links[] = $entry;
    update_user_meta($uid, '_flp_share_links', $links);

    // Send email
    $ep_name = get_userdata($uid)->display_name;
    $site_name = get_bloginfo('name');
    $subject = "You're invited to create your Family Lighthouse";
    $message = "Hello {$name},\r\n\r\nYour estate planner, {$ep_name}, has invited you to create your personal Family Lighthouse.\r\n\r\n";
    $message .= "A Family Lighthouse is a secure place to store end-of-life wishes, documents, and instructions.\r\n\r\n";
    $message .= "Click here to get started:\r\n{$link}\r\n\r\n";
    $message .= "— The {$site_name} Team";
    wp_mail($email, $subject, $message);

    wp_send_json_success([
    'token' => $token,
    'link' => $link,
    ]);
    }

    static function lhp_resend_invite()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');

    $token = sanitize_key($_POST['token'] ?? '');
    if (!$token)
    wp_send_json_error('Invalid token.');

    $links = get_user_meta($uid, '_flp_share_links', true) ?: [];
    $entry = null;
    foreach ($links as $l) {
    if (($l['token'] ?? '') === $token) { $entry = $l; break; }
    }
    if (!$entry)
    wp_send_json_error('Invite not found.');
    if (!empty($entry['client_id']))
    wp_send_json_error('Client has already registered — resend is not needed.');

    $ep_slug  = self::ep_slug_for($uid);
    $ep_name  = get_userdata($uid)->display_name;
    $site_name = get_bloginfo('name');
    $link = (strpos($entry['link'] ?? '', '/invite/') !== false)
        ? $entry['link']
        : home_url('/' . $ep_slug . '/invite/' . $token);

    $email    = $entry['client_email'];
    $name     = $entry['client_name'] ?? '';
    $subject  = "Reminder: You're invited to create your Family Lighthouse";
    $message  = "Hello {$name},\r\n\r\nThis is a reminder that your estate planner, {$ep_name}, has invited you to create your personal Family Lighthouse.\r\n\r\n";
    $message .= "A Family Lighthouse is a secure place to store end-of-life wishes, documents, and instructions.\r\n\r\n";
    $message .= "Click here to get started:\r\n{$link}\r\n\r\n";
    $message .= "— The {$site_name} Team";

    if (!wp_mail($email, $subject, $message))
    wp_send_json_error('Failed to send email. Please try again.');

    wp_send_json_success('Invite resent.');
    }

    static function lhp_get_ep_links()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');

    $ep_slug = self::ep_slug_for($uid);
    $links = get_user_meta($uid, '_flp_share_links', true) ?: [];
    $data = [];
    foreach ($links as $l) {
    $cid = (int) ($l['client_id'] ?? 0);
    $has_record = false;
    if ($cid) {
      $rec_id = (int) get_user_meta($cid, '_flp_record_id', true);
      $has_record = $rec_id > 0;
    }
    // Use new URL format; fall back to legacy for links generated before upgrade
    $stored = $l['link'] ?? '';
    $invite_url = (strpos($stored, '/invite/') !== false)
        ? $stored
        : home_url('/' . $ep_slug . '/invite/' . $l['token']);
    $data[] = [
      'token' => $l['token'],
      'client_email' => $l['client_email'],
      'client_name' => $l['client_name'] ?? '',
      'client_id' => $cid,
      'has_record' => $has_record,
      'short_link' => $invite_url,
      'link' => $invite_url,
      'created' => wp_date('M j, Y', $l['created']),
    ];
    }
    wp_send_json_success(['links' => array_reverse($data)]);
    }

    static function lhp_upload_logo()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');

    if (empty($_FILES['file']))
    wp_send_json_error('No file received.');

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    // SVG excluded — contains embeddable JS (stored XSS risk). Use PNG/JPG/WEBP instead.
    $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
    $file_info = wp_check_filetype_and_ext(
        $_FILES['file']['tmp_name'],
        $_FILES['file']['name'],
        ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp']
    );
    if (!$file_info['type'] || !in_array($file_info['type'], $allowed_types))
    wp_send_json_error('File type not allowed. Allowed: JPG, PNG, WEBP.');

    if ($_FILES['file']['size'] > 2 * 1024 * 1024)
    wp_send_json_error('File too large. Maximum size is 2MB.');

    $attachment_id = media_handle_upload('file', 0);
    if (is_wp_error($attachment_id))
    wp_send_json_error($attachment_id->get_error_message());

    update_user_meta($uid, '_flp_logo_id', $attachment_id);

    wp_send_json_success([
    'attachment_id' => $attachment_id,
    'url' => wp_get_attachment_url($attachment_id),
    ]);
    }

    /* ══════════════════════════════════════════════════════
     DELETE SHARE LINK
    ══════════════════════════════════════════════════════ */

    static function lhp_delete_share_link()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
    wp_send_json_error('Access denied.');

    $token = sanitize_text_field($_POST['token'] ?? '');
    if (!$token) wp_send_json_error('Invalid token.');

    $links = get_user_meta($uid, '_flp_share_links', true) ?: [];

    // Find the link being deleted so we can clean up the associated client account.
    $deleted_link = null;
    foreach ($links as $l) {
      if (strtolower($l['token'] ?? '') === strtolower($token)) {
        $deleted_link = $l;
        break;
      }
    }

    $links = array_filter($links, function ($l) use ($token) {
    return strtolower($l['token'] ?? '') !== strtolower($token);
    });
    $links = array_values($links);
    update_user_meta($uid, '_flp_share_links', $links);

    // Delete the associated WP user account if one was created for this invite.
    if ($deleted_link) {
      $client_id = intval($deleted_link['client_id'] ?? 0);
      if ($client_id > 0) {
        // Delete any lh_record posts owned by this client.
        $client_records = get_posts([
          'post_type'      => 'lh_record',
          'posts_per_page' => -1,
          'meta_query'     => [['key' => '_flp_owner_id', 'value' => $client_id]],
        ]);
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($client_records as $cr) {
          wp_delete_post($cr->ID, true);
        }
        wp_delete_user($client_id);
      }
    }

    wp_send_json_success('Link deleted.');
    }

    /* ══════════════════════════════════════════════════════
     INVITE LINK: GET INVITE LINK + SET PASSWORD
    ══════════════════════════════════════════════════════ */

    /* ── GET INVITE LINK (magic-link flow) ───────────── */
    static function lhp_get_invite_link()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lighthouse_planner', 'lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');

    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::verify_record_access($post_id))
    wp_send_json_error('Access denied.');

    // Pick the first delegated user entry that has a real WP account
    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];
    $entry     = null;
    foreach ($delegated as $d) {
    if (!empty($d['user_id']) && !empty($d['email'])) {
      $entry = $d;
      break;
    }
    }

    if (!$entry)
    wp_send_json_error('No delegated access user on this record. Add one in Step 6 (Delegated Access) first.');

    $user_id  = (int) $entry['user_id'];
    $del_user = get_user_by('id', $user_id);
    if (!$del_user)
    wp_send_json_error('Delegated user account not found.');

    $inviter      = wp_get_current_user();
    $inviter_name = $inviter->display_name ?: $inviter->user_email;

    // Stamp invite metadata
    update_user_meta($user_id, '_flp_invited_by_name', $inviter_name);
    update_user_meta($user_id, '_flp_needs_password', 1);

    // One-time magic token (7 days)
    $token = wp_generate_password(40, false);
    update_user_meta($user_id, '_flp_magic_token', $token);
    update_user_meta($user_id, '_flp_magic_expiry', time() + 7 * DAY_IN_SECONDS);

    wp_send_json_success([
    'url' => add_query_arg(['magic' => $token], home_url('/delegated-dashboard')),
    ]);
    }

    /* ── SET INVITE PASSWORD ─────────────────────────── */
    static function lhp_set_invite_password()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lighthouse_parent', 'lighthouse_delegated']))
    wp_send_json_error('Access denied.');

    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password2'] ?? '';
    if (strlen($pass) < 8)
    wp_send_json_error('Password must be at least 8 characters.');
    if ($pass !== $pass2)
    wp_send_json_error('Passwords do not match.');

    $uid = get_current_user_id();
    wp_set_password($pass, $uid);
    delete_user_meta($uid, '_flp_needs_password');

    // wp_set_password logs out the user — re-issue cookie
    wp_set_auth_cookie($uid, true);

    wp_send_json_success('Password set.');
    }

    /* ══════════════════════════════════════════════════════
       ESTATE PLANNER PERMANENT WELCOME LINK
    ══════════════════════════════════════════════════════ */

    static function lhp_get_ep_token()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    if (LH_Auth::current_role() !== 'lighthouse_planner')
        wp_send_json_error('Access denied.');

    $slug = self::ep_slug_for($uid);
    wp_send_json_success([
        'token' => $slug,
        'url'   => home_url('/' . $slug . '/welcome/'),
        'count' => (int) get_user_meta($uid, '_flp_ep_reg_count', true),
    ]);
    }

    static function lhp_register_via_ep_link()
    {
    LH_Ajax::verify();
    $token = sanitize_text_field($_POST['ep_token'] ?? '');
    $name  = sanitize_text_field($_POST['full_name'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $phone = sanitize_text_field($_POST['phone'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if (!$token) wp_send_json_error('Invalid invitation link.');

    $users = get_users([
        'meta_key'   => '_flp_ep_token',
        'meta_value' => $token,
        'number'     => 1,
        'fields'     => ['ID'],
    ]);
    if (!$users) wp_send_json_error('Invalid or expired invitation link.');
    $ep_id = (int) $users[0]->ID;

    if (!$name)            wp_send_json_error('Full name is required.');
    if (!is_email($email)) wp_send_json_error('Invalid email address.');
    if (email_exists($email)) wp_send_json_error('An account with this email already exists. Please sign in.');
    if (strlen($pass) < 8) wp_send_json_error('Password must be at least 8 characters.');

    // Generate 6-digit OTP and store pending registration in transient (15 min)
    // Key prefixed with flow type to prevent collision with invite flow
    $otp = sprintf('%06d', random_int(0, 999999));
    $key = 'flp_otp_ep_' . md5(strtolower($email));
    set_transient($key, [
        'otp'        => $otp,
        'flow'       => 'ep_welcome',
        'ep_id'      => $ep_id,
        'name'       => $name,
        'email'      => $email,
        'phone'      => $phone,
        'password_hash' => wp_hash_password($pass), // never keep the plain password in the database
        'attempts'   => 0,
        'expires_at' => time() + 15 * MINUTE_IN_SECONDS,
    ], 15 * MINUTE_IN_SECONDS);

    // Email OTP to client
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

    // Mask email for safe display in UI (e.g. jo***@example.com)
    $at     = strpos($email, '@');
    $local  = substr($email, 0, $at);
    $domain = substr($email, $at);
    $masked = substr($local, 0, min(2, strlen($local))) . str_repeat('*', max(0, strlen($local) - 2)) . $domain;

    wp_send_json_success(['step' => 'verify_otp', 'masked_email' => $masked]);
    }

    static function lhp_verify_ep_otp()
    {
    LH_Ajax::verify();
    $email = sanitize_email($_POST['email'] ?? '');
    $otp   = sanitize_text_field($_POST['otp'] ?? '');
    $flow  = sanitize_key($_POST['flow'] ?? 'ep_welcome');

    if (!is_email($email) || !$otp) wp_send_json_error('Invalid request.');

    // Use flow-specific key to avoid collision between invite and welcome flows
    $key  = ($flow === 'invite' ? 'flp_otp_invite_' : 'flp_otp_ep_') . md5(strtolower($email));
    $data = get_transient($key);

    if (!$data) wp_send_json_error('Verification code has expired. Please go back and register again.');

    $attempts = (int) ($data['attempts'] ?? 0);
    if ($attempts >= 5) {
        delete_transient($key);
        wp_send_json_error('Too many incorrect attempts. Please go back and register again.');
    }

    if ($data['otp'] !== $otp) {
        $data['attempts'] = $attempts + 1;
        // Preserve original expiry — don't reset TTL on wrong attempt
        $remaining = max(60, (int) ($data['expires_at'] ?? time() + 60) - time());
        set_transient($key, $data, $remaining);
        $left = 5 - ($attempts + 1);
        wp_send_json_error('Incorrect code. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' remaining.');
    }

    // Valid — check email before deleting transient so user can recover if already exists
    if (email_exists($email)) wp_send_json_error('An account with this email already exists. Please sign in.');

    delete_transient($key);

    $flow  = $data['flow'] ?? 'ep_welcome';
    $ep_id = (int) $data['ep_id'];
    $name  = $data['name'];
    $phone = $data['phone'];
    // The transient holds a password hash, not the password. A plain 'password' is only
    // read for a verification started just before this version was installed.
    $pass_hash = $data['password_hash'] ?? '';

    $user_id = wp_insert_user([
        'user_login'   => $email,
        'user_email'   => $email,
        'user_pass'    => $pass_hash ? wp_generate_password(32) : ($data['password'] ?? wp_generate_password(32)),
        'display_name' => $name,
        'role'         => 'lighthouse_parent',
    ]);
    if (is_wp_error($user_id)) wp_send_json_error($user_id->get_error_message());
    if ($pass_hash) {
        global $wpdb;
        $wpdb->update($wpdb->users, ['user_pass' => $pass_hash], ['ID' => $user_id]);
        clean_user_cache($user_id);
    }

    if ($phone) update_user_meta($user_id, '_flp_phone', $phone);

    $record_id = wp_insert_post([
        'post_type'   => 'lh_record',
        'post_title'  => $name . "'s Family Lighthouse",
        'post_status' => 'publish',
        'post_author' => $user_id,
    ]);
    if (is_wp_error($record_id)) {
        // Account created but record failed — clean up and report
        wp_delete_user($user_id);
        wp_send_json_error('Failed to create your Family Lighthouse. Please try again.');
    }
    update_post_meta($record_id, '_flp_owner_id',   $user_id);
    update_post_meta($record_id, '_flp_planner_id', $ep_id);
    update_post_meta($record_id, '_flp_status',     'draft');
    update_post_meta($record_id, '_flp_completion', 0);
    update_user_meta($user_id, '_flp_record_id', $record_id);

    // Invite flow: mark link as claimed (single-use enforcement)
    if ($flow === 'invite') {
        $invite_token = strtolower($data['invite_token'] ?? '');
        $links = get_user_meta($ep_id, '_flp_share_links', true) ?: [];
        foreach ($links as &$l) {
            if (strtolower($l['token'] ?? '') === $invite_token) {
                $l['client_id'] = $user_id;
                break;
            }
        }
        update_user_meta($ep_id, '_flp_share_links', $links);
    }

    // Billing tracking — both flows
    global $wpdb;
    $updated = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->usermeta} SET meta_value = meta_value + 1 WHERE user_id = %d AND meta_key = '_flp_ep_reg_count'",
        $ep_id
    ));
    if (!$updated) {
        add_user_meta($ep_id, '_flp_ep_reg_count', 1, true);
    }
    $regs   = get_user_meta($ep_id, '_flp_ep_registrations', true) ?: [];
    $regs[] = ['user_id' => $user_id, 'name' => $name, 'email' => $email, 'date' => time(), 'flow' => $flow];
    update_user_meta($ep_id, '_flp_ep_registrations', $regs);

    wp_set_current_user($user_id);
    wp_set_auth_cookie($user_id, true);

    wp_send_json_success(['redirect' => home_url('/dashboard')]);
    }

    // Get (or generate) the URL-safe slug for an estate planner.
    // Derived from firm name → display name. Stored as _lhp_ep_token.
    public static function ep_slug_for($uid)
    {
    $firm = get_user_meta($uid, '_flp_firm_name', true);
    $name = get_userdata($uid)->display_name ?? '';
    $base = trim($firm ?: $name);
    $slug = $base ? trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-') : '';
    if (empty($slug)) $slug = 'planner-' . $uid;

    // Ensure unique across other planners
    $original = $slug; $i = 2;
    while (true) {
        $conflict = get_users([
            'meta_key'   => '_flp_ep_token',
            'meta_value' => $slug,
            'number'     => 1,
            'fields'     => ['ID'],
            'exclude'    => [(int) $uid],
        ]);
        if (!$conflict) break;
        $slug = $original . '-' . $i++;
    }
    update_user_meta($uid, '_flp_ep_token', $slug);
    return $slug;
    }
}
