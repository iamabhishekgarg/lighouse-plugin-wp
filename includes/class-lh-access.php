<?php
class LH_Access
{
    /* ══════════════════════════════════════════════════════
     DELEGATED ACCESS MANAGEMENT
    ══════════════════════════════════════════════════════ */

    static function lhp_get_delegated_users()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];
    // Hydrate with user info
    foreach ($delegated as &$d) {
    $u = isset($d['user_id']) ? get_userdata((int) $d['user_id']) : null;
    $d['user_name'] = $u ? $u->display_name : ($d['name'] ?? '');
    $d['user_email'] = $u ? $u->user_email : ($d['email'] ?? '');
    $d['has_account'] = (bool) $u;
    }
    wp_send_json_success($delegated);
    }

    static function lhp_save_delegated_user()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    $name = sanitize_text_field($_POST['name'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $rel = sanitize_text_field($_POST['relationship'] ?? '');
    $cond = sanitize_key($_POST['condition_type'] ?? 'immediate');
    $cdate = sanitize_text_field($_POST['condition_date'] ?? '');
    $cevent = sanitize_text_field($_POST['condition_event'] ?? '');

    if (!$name || !is_email($email))
    wp_send_json_error('Name and valid email required.');

    // Find or create user account for delegated user
    $existing = get_user_by('email', $email);
    $user_id = 0;
    $temp_pass = '';
    if ($existing) {
    $user_id = $existing->ID;
    // Add delegated role without overriding existing role
    if (!in_array('lighthouse_delegated', (array) $existing->roles)) {
      $existing->add_role('lighthouse_delegated');
    }
    } else {
    // Create delegated user account
    $temp_pass = wp_generate_password(10, false);
    $user_id = wp_insert_user([
      'user_login' => $email,
      'user_email' => $email,
      'user_pass' => $temp_pass,
      'display_name' => $name,
      'role' => 'lighthouse_delegated',
    ]);
    if (is_wp_error($user_id))
      $user_id = 0;
    }

    $status = $cond === 'immediate' ? 'active' : 'pending';
    // If condition is a past date, activate
    if ($cond === 'date' && $cdate && strtotime($cdate) <= time())
    $status = 'active';

    $entry = [
    'id' => $entry_id ?: uniqid('del_'),
    'user_id' => $user_id,
    'name' => $name,
    'email' => $email,
    'relationship' => $rel,
    'condition_type' => $cond,
    'condition_date' => $cdate,
    'condition_event' => $cevent,
    'status' => $status,
    'added_date' => wp_date('M j, Y'),
    'added_by' => wp_get_current_user()->display_name,
    ];

    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];

    if ($entry_id) {
    // Update existing
    foreach ($delegated as &$d) {
      if (($d['id'] ?? '') === $entry_id) {
        $d = $entry;
        break;
      }
    }
    } else {
    $delegated[] = $entry;
    }
    update_post_meta($post_id, '_flp_delegated_users', $delegated);

    // Track this record on the delegated user
    if ($user_id) {
    $their_records = get_user_meta($user_id, '_flp_delegated_record_ids', true) ?: [];
    if (!in_array($post_id, $their_records)) {
      $their_records[] = $post_id;
      update_user_meta($user_id, '_flp_delegated_record_ids', $their_records);
    }
    }

    // Send invite email
    if ($temp_pass && $user_id) {
    $login_url = lhp_page_url('login');
    $owner = wp_get_current_user();
    $cond_text = $cond === 'immediate' ? 'You have immediate access.'
      : ($cond === 'date' ? "Your access will activate on: {$cdate}"
        : "Your access will be activated manually by the owner.");
    wp_mail(
      $email,
      "You've been granted Family Lighthouse access",
      "Hello {$name},\n\n{$owner->display_name} has shared their Family Lighthouse record with you.\n\n{$cond_text}\n\nLogin: {$login_url}\nEmail: {$email}\nTemp Password: {$temp_pass}\n\n— Family Lighthouse"
    );
    }

    LH_Admin::log_activity('delegated_added', "Delegated user {$name} added to record #{$post_id}.", $post_id, $user_id);
    wp_send_json_success(['entry' => $entry, 'temp_pass' => $temp_pass ?: '(existing account)']);
    }

    static function lhp_remove_delegated_user()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];
    $removed = null;
    $delegated = array_filter($delegated, function ($d) use ($entry_id, &$removed) {
    if (($d['id'] ?? '') === $entry_id) {
      $removed = $d;
      return false;
    }
    return true;
    });
    $delegated = array_values($delegated);
    update_post_meta($post_id, '_flp_delegated_users', $delegated);

    // Remove from user's record list
    if ($removed && !empty($removed['user_id'])) {
    $uid = (int) $removed['user_id'];
    $their = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
    $their = array_values(array_filter($their, function ($rid) use ($post_id) {
      return (int) $rid !== $post_id;
    }));
    update_user_meta($uid, '_flp_delegated_record_ids', $their);
    }
    LH_Admin::log_activity('delegated_removed', "Delegated user removed from record #{$post_id}.", $post_id);
    wp_send_json_success('Access revoked.');
    }

    static function lhp_activate_delegated_access()
    {
    LH_Ajax::verify();
    $post_id  = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    $doc_id   = intval($_POST['doc_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];
    foreach ($delegated as &$d) {
    if (($d['id'] ?? '') === $entry_id) {
      $d['status'] = 'active';
      $d['activated_at'] = current_time('mysql');
      $d['activated_by'] = get_current_user_id();
      if ($doc_id) {
        $d['death_doc_id']   = $doc_id;
        $d['death_doc_name'] = basename(get_attached_file($doc_id) ?: '');
      }
      break;
    }
    }
    update_post_meta($post_id, '_flp_delegated_users', $delegated);
    LH_Admin::log_activity('access_activated', "Delegated access activated on record #{$post_id}." . ($doc_id ? " Verification doc #{$doc_id} attached." : ''), $post_id);
    wp_send_json_success('Access activated.');
    }

    static function lhp_activate_access_person()
    {
    LH_Ajax::verify();
    $post_id  = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    $doc_id   = intval($_POST['doc_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $found  = false;
    foreach ($people as &$p) {
    if (($p['id'] ?? '') !== $entry_id) continue;
    $p['status']       = 'active';
    $p['activated_at'] = current_time('mysql');
    $p['activated_by'] = get_current_user_id();
    if ($doc_id) {
      $p['death_doc_id']   = $doc_id;
      $p['death_doc_name'] = basename(get_attached_file($doc_id) ?: '');
    }
    $found = true;
    break;
    }
    if (!$found) wp_send_json_error('Entry not found.');

    update_post_meta($post_id, '_flp_access_people', $people);
    LH_Admin::log_activity('access_person_activated', "Access person activated on record #{$post_id}." . ($doc_id ? " Verification doc #{$doc_id} attached." : ''), $post_id);
    wp_send_json_success('Access activated.');
    }

    static function lhp_send_access_otp()
    {
    LH_Ajax::verify();
    $uid     = get_current_user_id();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id) wp_send_json_error('Invalid record.');

    // Confirm user has a pending entry
    $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $found  = false;
    foreach ($people as $p) {
    if ((int)($p['user_id'] ?? 0) === $uid && ($p['status'] ?? '') === 'pending') { $found = true; break; }
    }
    if (!$found) wp_send_json_error('No pending access found for your account.');

    $user = get_userdata($uid);
    if (!$user) wp_send_json_error('User not found.');

    // Generate 6-digit OTP, store in transient (15 min TTL)
    $otp       = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $trans_key = 'lhp_access_otp_' . $uid . '_' . $post_id;
    set_transient($trans_key, wp_hash($otp), 15 * MINUTE_IN_SECONDS);

    $login_url = lhp_page_url('login');
    $subject   = 'Your Family Lighthouse Access Verification Code';
    $message   = "Hello {$user->display_name},\r\n\r\n";
    $message  .= "Your email verification code to activate Family Lighthouse access:\r\n\r\n";
    $message  .= "    {$otp}\r\n\r\n";
    $message  .= "This code expires in 15 minutes.\r\n";
    $message  .= "If you did not request this, ignore this email.\r\n\r\n";
    $message  .= "— Family Lighthouse";

    wp_mail($user->user_email, $subject, $message);
    wp_send_json_success('OTP sent.');
    }

    static function lhp_verify_access_otp()
    {
    LH_Ajax::verify();
    $uid     = get_current_user_id();
    $post_id = intval($_POST['record_id'] ?? 0);
    $otp     = sanitize_text_field($_POST['otp'] ?? '');
    $doc_id  = intval($_POST['doc_id'] ?? 0);
    if (!$post_id || !$otp) wp_send_json_error('Invalid request.');

    // Verify OTP
    $trans_key = 'lhp_access_otp_' . $uid . '_' . $post_id;
    $stored    = get_transient($trans_key);
    if (!$stored || !hash_equals($stored, wp_hash($otp)))
    wp_send_json_error('Invalid or expired code. Please request a new one.');

    delete_transient($trans_key); // one-time use

    // Find and activate the user's pending entry
    $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $activated = false;
    $person_name = '';
    foreach ($people as &$p) {
    if ((int)($p['user_id'] ?? 0) !== $uid || ($p['status'] ?? '') !== 'pending') continue;
    $p['status']             = 'pending_review'; // awaits planner approval
    $p['submitted_at']       = current_time('mysql');
    $p['self_activated']     = true;
    if ($doc_id) {
      $p['death_doc_id']   = $doc_id;
      $p['death_doc_name'] = basename(get_attached_file($doc_id) ?: '');
    }
    $person_name = $p['full_name'] ?? $p['name'] ?? '';
    $activated = true;
    break;
    }
    if (!$activated) wp_send_json_error('Could not find your pending access entry.');

    update_post_meta($post_id, '_flp_access_people', $people);
    LH_Admin::log_activity('self_access_activated', "User #{$uid} self-activated access on record #{$post_id} via OTP." . ($doc_id ? " Doc #{$doc_id}." : ''), $post_id, $uid);

    // Notify planner
    $planner_id = (int)get_post_meta($post_id, '_flp_planner_id', true);
    if ($planner_id) {
    $planner = get_userdata($planner_id);
    $user    = get_userdata($uid);
    if ($planner && $user) {
      $msg  = "Hello {$planner->display_name},\r\n\r\n";
      $msg .= "{$user->display_name} has self-activated their access to a Family Lighthouse record (#{$post_id}).\r\n";
      $msg .= "They uploaded a death verification document and confirmed via email OTP.\r\n\r\n";
      $msg .= "Please review the uploaded document in your planner dashboard.\r\n\r\n";
      $msg .= "— Family Lighthouse";
      wp_mail($planner->user_email, 'Family Lighthouse — Access Self-Activated', $msg);
    }
    }

    wp_send_json_success('Access activated.');
    }

    static function lhp_get_pending_reviews()
    {
    LH_Ajax::verify();
    $uid  = get_current_user_id();
    $role = LH_Auth::current_role();
    if (!in_array($role, ['lighthouse_planner','lhp_super_admin','administrator','lighthouse_law_firm']))
    wp_send_json_error('Access denied.');

    // Find all records where this planner has access and there are pending_review access_people
    $args = ['post_type' => 'lh_record', 'posts_per_page' => -1, 'fields' => 'ids'];
    if ($role === 'lighthouse_planner')
    $args['meta_query'] = [['key' => '_flp_planner_id', 'value' => $uid]];

    $record_ids = get_posts($args);
    $results = [];
    foreach ($record_ids as $rid) {
    $people = get_post_meta($rid, '_flp_access_people', true) ?: [];
    $owner_id = (int) get_post_meta($rid, '_flp_owner_id', true);
    $owner = $owner_id ? get_userdata($owner_id) : null;
    foreach ($people as $p) {
      if (($p['status'] ?? '') !== 'pending_review') continue;
      if (!($p['self_activated'] ?? false)) continue;
      $results[] = [
        'record_id'    => $rid,
        'record_title' => LH_Record::clean_title($rid),
        'owner_name'   => $owner ? $owner->display_name : '—',
        'entry_id'     => $p['id'] ?? '',
        'person_name'  => $p['full_name'] ?? $p['name'] ?? $p['email'] ?? '—',
        'person_email' => $p['email'] ?? '',
        'privilege'    => $p['privilege'] ?? '',
        'submitted_at' => $p['submitted_at'] ?? '',
        'death_doc_id'   => $p['death_doc_id'] ?? 0,
        'death_doc_name' => $p['death_doc_name'] ?? '',
        'death_doc_url'  => !empty($p['death_doc_id']) ? LH_Files::download_url((int)$p['death_doc_id'], $rid, $p['death_doc_name'] ?? '') : '',
      ];
    }
    }
    wp_send_json_success($results);
    }

    static function lhp_approve_access_person()
    {
    LH_Ajax::verify();
    $post_id  = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $approved_uid = 0; $person_name = '';
    foreach ($people as &$p) {
    if (($p['id'] ?? '') !== $entry_id) continue;
    $p['status']       = 'active';
    $p['activated_at'] = current_time('mysql');
    $p['activated_by'] = get_current_user_id();
    $approved_uid  = (int)($p['user_id'] ?? 0);
    $person_name   = $p['full_name'] ?? $p['name'] ?? '';
    break;
    }
    update_post_meta($post_id, '_flp_access_people', $people);
    LH_Admin::log_activity('access_approved', "Planner approved access for entry {$entry_id} on record #{$post_id}.", $post_id);

    // Notify the access person
    if ($approved_uid) {
    $user = get_userdata($approved_uid);
    if ($user) {
      $login_url = lhp_page_url('login');
      $msg  = "Hello {$user->display_name},\r\n\r\n";
      $msg .= "Great news! Your request to access the Family Lighthouse has been reviewed and approved.\r\n\r\n";
      $msg .= "You can now log in and view the Family Lighthouse:\r\n{$login_url}\r\n\r\n";
      $msg .= "— Family Lighthouse";
      wp_mail($user->user_email, 'Family Lighthouse — Access Approved', $msg);
    }
    }

    wp_send_json_success('Access approved.');
    }

    static function lhp_reject_access_person()
    {
    LH_Ajax::verify();
    $post_id  = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    $reason   = sanitize_textarea_field($_POST['reason'] ?? '');
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $rejected_uid = 0;
    $rejected_name = '';
    foreach ($people as &$p) {
    if (($p['id'] ?? '') !== $entry_id) continue;
    $rejected_uid  = (int)($p['user_id'] ?? 0);
    $rejected_name = $p['full_name'] ?? $p['name'] ?? '';
    $p['status']        = 'pending'; // revert to pending (allow re-submission)
    $p['rejected_at']   = current_time('mysql');
    $p['rejected_by']   = get_current_user_id();
    $p['reject_reason'] = $reason;
    unset($p['death_doc_id'], $p['death_doc_name'], $p['self_activated'], $p['activated_at']);
    break;
    }
    update_post_meta($post_id, '_flp_access_people', $people);
    LH_Admin::log_activity('access_rejected', "Access rejected for entry {$entry_id} on record #{$post_id}. Reason: {$reason}", $post_id);

    // Notify the access person
    if ($rejected_uid) {
    $user = get_userdata($rejected_uid);
    if ($user) {
      $msg  = "Hello {$user->display_name},\r\n\r\n";
      $msg .= "Your recent request to activate access to a Family Lighthouse record has been reviewed and could not be approved at this time.\r\n\r\n";
      if ($reason) $msg .= "Reason: {$reason}\r\n\r\n";
      $msg .= "If you believe this is in error, please reply to this email and the Family Lighthouse team will help.\r\n\r\n";
      $msg .= "— Family Lighthouse";
      wp_mail($user->user_email, 'Family Lighthouse — Access Request Not Approved', $msg);
    }
    }

    wp_send_json_success('Access rejected and user notified.');
    }

    static function lhp_unlock_all_beneficiaries()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    $uid     = get_current_user_id();
    if (!$post_id) wp_send_json_error('Invalid record.');

    // Caller must be a delegated user with unlock_all privilege on this record
    $access_people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $has_unlock = false;
    foreach ($access_people as $p) {
    if ((int)($p['user_id'] ?? 0) === $uid && ($p['privilege'] ?? '') === 'unlock_all' && ($p['status'] ?? '') === 'active') {
      $has_unlock = true; break;
    }
    }
    // Also check delegated_users — must be active AND have unlock_all privilege
    if (!$has_unlock) {
    $delegated = get_post_meta($post_id, '_flp_delegated_users', true) ?: [];
    foreach ($delegated as $d) {
      if ((int)($d['user_id'] ?? 0) === $uid
        && ($d['status'] ?? '') === 'active'
        && ($d['privilege'] ?? '') === 'unlock_all') {
        $has_unlock = true; break;
      }
    }
    }
    if (!$has_unlock) wp_send_json_error('You do not have unlock privilege on this record.');

    // Load beneficiaries (children)
    $children   = get_post_meta($post_id, '_flp_children', true) ?: [];
    $subject    = get_post_meta($post_id, '_flp_subject', true) ?: [];
    $subject_name = is_array($subject) ? ($subject['full_name'] ?? '') : '';
    $owner_id   = (int)get_post_meta($post_id, '_flp_owner_id', true);
    $owner      = $owner_id ? get_userdata($owner_id) : null;
    $owner_name = $owner ? $owner->display_name : 'The family';
    $login_url  = lhp_page_url('login');
    $unlocked_by = get_userdata($uid);
    $unlocked_name = $unlocked_by ? $unlocked_by->display_name : 'A trusted contact';

    $register_url = lhp_page_url('register');
    $notified = 0;
    foreach ($children as $c) {
    $email = trim($c['email'] ?? '');
    $name  = $c['full_name'] ?? '';
    if ($email === '__optout__' || !is_email($email)) continue;

    // Check if beneficiary already has a WP account
    $existing_user = get_user_by('email', $email);

    $mail_subject = "Family Lighthouse Unlocked — {$subject_name}";
    $msg  = "Hello {$name},\r\n\r\n";
    $msg .= "{$unlocked_name} has unlocked the Family Lighthouse for {$owner_name}.\r\n\r\n";
    $msg .= "As a listed beneficiary, you can now view important family information, final wishes, documents, and messages left for you.\r\n\r\n";

    if ($existing_user) {
      $msg .= "Login here to view the Family Lighthouse:\r\n{$login_url}\r\n";
      $msg .= "  Email: {$email}\r\n\r\n";
      $msg .= "If you don't have an account yet, visit {$login_url} and click \"Create one free\" to register.\r\n\r\n";
    } else {
      // Create account and send credentials
      $temp_pass = wp_generate_password(10, false);
      $new_uid = wp_insert_user([
        'user_login'   => sanitize_user($email, true),
        'user_email'   => $email,
        'user_pass'    => $temp_pass,
        'display_name' => $name,
        'role'         => 'lighthouse_delegated',
      ]);
      if (!is_wp_error($new_uid)) {
        // Give them read-only access to this record
        $rec_ids = get_user_meta($new_uid, '_flp_delegated_record_ids', true) ?: [];
        if (!in_array($post_id, $rec_ids)) {
          $rec_ids[] = $post_id;
          update_user_meta($new_uid, '_flp_delegated_record_ids', $rec_ids);
        }
        // Add them as an active access_people entry
        $people = get_post_meta($post_id, '_flp_access_people', true) ?: [];
        $already = false;
        foreach ($people as $p) { if (trim($p['email'] ?? '') === $email) { $already = true; break; } }
        if (!$already) {
          $people[] = [
            'id' => uniqid('ben_'), 'user_id' => $new_uid, 'full_name' => $name,
            'email' => $email, 'privilege' => 'view_anytime', 'status' => 'active',
            'email_sent' => true, 'added_date' => wp_date('M j, Y'),
          ];
          update_post_meta($post_id, '_flp_access_people', $people);
        }
        $msg .= "Your account has been created:\r\n";
        $msg .= "  Email:    {$email}\r\n";
        $msg .= "  Password: {$temp_pass}\r\n\r\n";
        $msg .= "Login here: {$login_url}\r\n";
        $msg .= "Please change your password after first login.\r\n\r\n";
      } else {
        $msg .= "If you don't have an account yet, visit {$login_url} and click \"Create one free\" to register.\r\n\r\n";
      }
    }

    $msg .= "— Family Lighthouse";
    wp_mail($email, $mail_subject, $msg);
    $notified++;
    }

    // Mark record as unlocked
    update_post_meta($post_id, '_flp_unlocked_at', current_time('mysql'));
    update_post_meta($post_id, '_flp_unlocked_by', $uid);
    LH_Admin::log_activity('lighthouse_unlocked', "Family Lighthouse unlocked by user #{$uid} — {$notified} beneficiaries notified.", $post_id, $uid);

    wp_send_json_success(['notified' => $notified]);
    }

    static function lhp_upload_death_doc()
    {
    LH_Ajax::verify();
    $post_id  = intval($_POST['record_id'] ?? 0);
    $entry_id = sanitize_key($_POST['entry_id'] ?? '');
    $uid      = get_current_user_id();
    $is_self  = ($entry_id === 'self');

    if (!$post_id) wp_send_json_error('Invalid record.');

    // Self-service: verify current user has a pending access_people entry for this record
    if ($is_self) {
    $people  = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $found   = false;
    $healed  = false;
    foreach ($people as &$p) {
      if ((int)($p['user_id'] ?? 0) !== $uid) continue;
      $priv   = $p['privilege'] ?? 'view_after_death';
      $status = $p['status']    ?? 'pending';
      // Accept genuinely pending OR stale-active view_after_death with no death doc yet
      if ($status === 'pending') { $found = true; break; }
      if ($priv === 'view_after_death' && $status === 'active' && empty($p['death_doc_id'])) {
        $p['status'] = 'pending';
        $healed = true;
        $found  = true;
        break;
      }
    }
    unset($p);
    if ($healed) update_post_meta($post_id, '_flp_access_people', $people);
    if (!$found) wp_send_json_error('No pending access found for your account on this record.');
    } else {
    if (!LH_Auth::verify_record_access($post_id)) wp_send_json_error('Access denied.');
    }

    if (empty($_FILES['file']['tmp_name']))
    wp_send_json_error('No file received.');

    $allowed_mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $file_info = wp_check_filetype_and_ext($_FILES['file']['tmp_name'], $_FILES['file']['name'], $allowed_mime);
    if (!$file_info['type'])
    wp_send_json_error('Invalid file type. PDF, JPG, PNG only.');

    if ($_FILES['file']['size'] > 10 * 1024 * 1024)
    wp_send_json_error('File exceeds 10 MB limit.');

    $attachment_id = LH_Files::handle_upload('file', $post_id);
    if (is_wp_error($attachment_id))
    wp_send_json_error($attachment_id->get_error_message());

    update_post_meta($attachment_id, '_lhp_death_verification', 1);
    update_post_meta($attachment_id, '_lhp_death_doc_entry', $entry_id);
    if (!empty($_POST['notes']))
    update_post_meta($attachment_id, '_lhp_death_doc_notes', sanitize_textarea_field($_POST['notes']));

    wp_send_json_success([
    'attachment_id' => $attachment_id,
    'file_name'     => basename(get_attached_file($attachment_id)),
    'url'           => LH_Files::download_url($attachment_id, $post_id),
    ]);
    }

    /** Number of other people's Lighthouses this user was added to (any privilege except "no access"). */
    static function shared_record_count($uid)
    {
    $user = get_userdata($uid);
    if (!$user) return 0;
    $email = strtolower(trim($user->user_email));
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
      "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_flp_access_people' AND meta_value LIKE %s",
      '%' . $wpdb->esc_like($email) . '%'
    ));
    $n = 0;
    foreach ($ids as $rid) {
      $rid = (int) $rid;
      if ((int) get_post_meta($rid, '_flp_owner_id', true) === $uid || (int) get_post_meta($rid, '_flp_owner2_id', true) === $uid) continue;
      foreach (get_post_meta($rid, '_flp_access_people', true) ?: [] as $p) {
        if (strtolower(trim($p['email'] ?? '')) !== $email) continue;
        if (($p['privilege'] ?? '') === 'no_access') continue;
        $n++; break;
      }
    }
    return $n;
    }

    static function lhp_get_my_delegated_records()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    $user = get_userdata($uid);
    if (!array_intersect(['lighthouse_delegated', 'lighthouse_parent'], (array) $user->roles) && !get_user_meta($uid, '_flp_delegated_record_ids', true))
    wp_send_json_error('Access denied.');
    $rec_ids = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];

    // Fallback: scan all records for this user's email in _flp_access_people
    // (catches cases where _flp_delegated_record_ids was never set, e.g. existing users added via Access Privileges)
    $email = strtolower(trim($user->user_email));
    if ($email) {
      global $wpdb;
      $found_ids = $wpdb->get_col($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta}
         WHERE meta_key = '_flp_access_people'
           AND meta_value LIKE %s",
        '%' . $wpdb->esc_like($email) . '%'
      ));
      foreach ($found_ids as $fid) {
        $fid = (int) $fid;
        if ($fid && !in_array($fid, $rec_ids)) {
          $rec_ids[] = $fid;
          // Backfill the user meta so future loads are fast
          $stored = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
          if (!in_array($fid, $stored)) {
            $stored[] = $fid;
            update_user_meta($uid, '_flp_delegated_record_ids', $stored);
          }
        }
      }
    }
    $data = [];
    foreach ($rec_ids as $rid) {
    if ((int) get_post_meta($rid, '_flp_owner_id', true) === $uid || (int) get_post_meta($rid, '_flp_owner2_id', true) === $uid) continue;
    $has_access = LH_Auth::verify_record_access($rid, $uid);

    // Find this user's entry — check both delegated_users and access_people
    $my_entry = null;
    $my_status = 'pending';

    $delegated = get_post_meta($rid, '_flp_delegated_users', true) ?: [];
    foreach ($delegated as $d) {
      if ((int) ($d['user_id'] ?? 0) === $uid) { $my_entry = $d; $my_status = $d['status'] ?? 'pending'; break; }
    }
    if (!$my_entry) {
      $access_people = get_post_meta($rid, '_flp_access_people', true) ?: [];
      foreach ($access_people as $ap) {
        if ((int) ($ap['user_id'] ?? 0) === $uid) { $my_entry = $ap; $my_status = $ap['status'] ?? 'pending'; break; }
      }
    }

    // Self-heal: view_after_death entries that were set active without a death cert
    // (caused by old buggy privilege-assignment code) must be treated as pending.
    if ( $my_entry
         && ($my_entry['privilege'] ?? '') === 'view_after_death'
         && $my_status === 'active'
         && empty($my_entry['death_doc_id']) ) {
      $my_status = 'pending';
      $has_access = false;
    }

    // Include record if user has access OR has a pending entry (so they know it exists)
    if (!$has_access && !in_array($my_status, ['pending', 'pending_review'])) continue;
    if (!$has_access && !$my_entry) continue;

    $subject = get_post_meta($rid, '_flp_subject', true) ?: [];
    $owner_id = (int) get_post_meta($rid, '_flp_owner_id', true);
    $planner_id = (int) get_post_meta($rid, '_flp_planner_id', true);
    $owner = $owner_id ? get_userdata($owner_id) : null;
    $planner = $planner_id ? get_userdata($planner_id) : null;
    $data[] = [
      'id' => $rid,
      'title' => LH_Record::clean_title($rid),
      'subject_name' => is_array($subject) ? ($subject['full_name'] ?? '') : '',
      'subject_dob' => is_array($subject) ? ($subject['dob'] ?? '') : '',
      'status' => get_post_meta($rid, '_flp_status', true) ?: 'draft',
      'completion' => (int) get_post_meta($rid, '_flp_completion', true),
      'owner_name' => $owner ? $owner->display_name : '—',
      'planner_name' => $planner ? $planner->display_name : '—',
      'my_condition'  => $my_entry ? ($my_entry['condition_type'] ?? '') : '',
      'my_privilege'  => $my_entry ? ($my_entry['privilege'] ?? '') : '',
      'my_status'     => $my_status,
      'relationship'  => $my_entry ? ($my_entry['relationship'] ?? '') : '',
      'access_since'  => $my_entry ? ($my_entry['added_date'] ?? '') : '',
      'unlocked_at'   => get_post_meta($rid, '_flp_unlocked_at', true) ?: '',
    ];
    }
    wp_send_json_success($data);
    }

    static function lhp_delegated_delete_account()
    {
    LH_Ajax::verify();
    $uid  = get_current_user_id();
    $user = get_userdata($uid);
    if (!$user || !in_array('lighthouse_delegated', (array) $user->roles))
        wp_send_json_error('Access denied.');
    if (in_array('lighthouse_parent', (array) $user->roles, true))
        wp_send_json_error('This account also owns a Family Lighthouse. Please delete it from My Profile on your own dashboard.');

    $email    = $user->user_email;
    $name     = $user->display_name;
    $rec_ids  = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
    $notified = [];

    // Remove user from access_people on every record they're in
    foreach ($rec_ids as $rid) {
        $people = get_post_meta($rid, '_flp_access_people', true) ?: [];
        $updated = array_filter($people, function($p) use ($email, $uid) {
            return strtolower(trim($p['email'] ?? '')) !== strtolower($email)
                && (int)($p['user_id'] ?? 0) !== $uid;
        });
        update_post_meta($rid, '_flp_access_people', array_values($updated));

        // Notify record owner
        $owner_id = (int) get_post_meta($rid, '_flp_owner_id', true);
        if ($owner_id && !in_array($owner_id, $notified)) {
            $notified[] = $owner_id;
            $owner = get_userdata($owner_id);
            if ($owner && $owner->user_email) {
                $login_url = lhp_page_url('login');
                $title     = LH_Record::clean_title($rid);
                $msg  = "Hello {$owner->display_name},\r\n\r\n";
                $msg .= "{$name} has deleted their delegated access account.\r\n";
                $msg .= "They have been removed from the Access Privileges list on: {$title}\r\n\r\n";
                $msg .= "If this was unexpected, log in to review your record:\r\n{$login_url}\r\n\r\n";
                $msg .= "— Family Lighthouse";
                wp_mail($owner->user_email, "Family Lighthouse — Access Contact Removed", $msg);
            }
        }
    }

    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($uid);

    wp_send_json_success(['message' => 'Your account has been deleted.']);
    }
}
