<?php
class LH_Email
{
    /**
     * Ready-to-paste email paragraph that lets a new user choose their own password.
     * Replaces emailing a generated password. Falls back to the Forgot password hint.
     */
    public static function set_password_text($uid)
    {
        $hint = "To choose your password, use 'Forgot password' on the login page.\r\n";
        $user = $uid ? get_userdata($uid) : false;
        if (!$user) return $hint;
        $key = get_password_reset_key($user);
        if (is_wp_error($key)) return $hint;
        // Invitation links last 7 days (people open these emails late). The flag makes the
        // reset handlers allow the longer window for this key only; a normal Forgot password
        // request clears it, so ordinary reset links stay at 24 hours.
        update_user_meta($uid, '_flp_long_reset', 1);
        $url = add_query_arg(['action' => 'reset', 'key' => $key, 'login' => $user->user_login], lhp_page_url('login'));
        return "Choose your password here (link valid 7 days; afterwards use 'Forgot password' on the login page):\r\n{$url}\r\n";
    }

    /**
     * Generate a magic login token for a user, store it, and return the magic URL.
     */
    public static function generate_magic_link($uid, $login_url, $hours = 72)
    {
        $magic_token = wp_generate_password(40, false, false);
        update_user_meta($uid, '_flp_magic_token', [
            'token'   => hash('sha256', $magic_token),
            'expires' => time() + (int) $hours * 3600,
        ]);
        return add_query_arg(['lhp_al' => $magic_token, 'uid' => $uid], $login_url);
    }

    public static function send_delegate_emails($people, $post_id, $pre_save_map = [])
    {
    $subject_meta = get_post_meta($post_id, '_flp_subject', true);
    $subject_name = is_array($subject_meta) ? ($subject_meta['full_name'] ?? '') : '';
    $owner_id   = (int) get_post_meta($post_id, '_flp_owner_id', true);
    $owner_user = $owner_id ? get_userdata($owner_id) : false;
    $owner_name = $owner_user ? $owner_user->display_name : 'The Family Lighthouse owner';
    $login_url  = lhp_page_url('login');

    $priv_labels = [
    'unlock_all'     => 'May unlock Family Lighthouse for all beneficiaries',
    'view_anytime'   => 'Can view the Family Lighthouse at any time',
    'view_after_death' => 'Can view the Family Lighthouse after the owner has passed away',
    ];

    // People who already got the "granted access" email (kept per record, so saving again never repeats it)
    $notified = get_post_meta($post_id, '_flp_access_notified', true);
    if (!is_array($notified)) $notified = [];

    $updated_people = [];
    foreach ($people as $p) {
    $email     = strtolower(trim($p['email'] ?? ''));
    $name      = $p['full_name'] ?? '';
    $privilege = $p['privilege'] ?? 'view_after_death';

    if (!is_email($email)) { $updated_people[] = $p; continue; }

    // no_access = informational only, no email or account
    if ($privilege === 'no_access') { unset($notified[$email]); $updated_people[] = $p; continue; }

    $priv_text  = $priv_labels[$privilege] ?? $privilege;
    $is_pending = ($privilege === 'view_after_death');

    // Skip email if already notified for this email+privilege combo
    // Use the row-level flag set during the pre-save merge above
    if (!empty($p['email_sent']) || isset($notified[$email])) {
      $p['email_sent'] = true;
      $notified[$email] = $notified[$email] ?? time();
      $updated_people[] = $p;
      continue;
    }

    // Find or create WP account — only set temp password for brand-new accounts
    $existing  = get_user_by('email', $email);
    $temp_pass = '';
    $is_new    = false;
    $has_primary = false;
    if ($existing) {
      $uid            = $existing->ID;
      $existing_roles = (array) $existing->roles;
      // Users with a primary role (owner, planner, admin) already have their own account and
      // dashboard. Do NOT add lighthouse_delegated on top — it pollutes their role and causes
      // magic links to land them on the wrong page. They can log in normally.
      $has_primary = (bool) array_intersect($existing_roles, ['lighthouse_parent', 'lighthouse_planner', 'administrator']);
      if (!$has_primary && !in_array('lighthouse_delegated', $existing_roles))
        $existing->add_role('lighthouse_delegated');
      // Do NOT reset an existing user's password
    } else {
      $is_new    = true;
      $temp_pass = wp_generate_password(10, false);
      $uid = wp_insert_user([
        'user_login'   => sanitize_user($email, true),
        'user_email'   => $email,
        'user_pass'    => $temp_pass,
        'display_name' => $name,
        'role'         => 'lighthouse_delegated',
      ]);
      if (is_wp_error($uid)) { $uid = 0; }
    }

    // Track record on this user (skip for conflicting primary-role accounts)
    if ($uid && !$has_primary) {
      $rec_ids = get_user_meta($uid, '_flp_delegated_record_ids', true) ?: [];
      if (!in_array($post_id, $rec_ids)) {
        $rec_ids[] = $post_id;
        update_user_meta($uid, '_flp_delegated_record_ids', $rec_ids);
      }
    }

    // Store user_id, status, and email_sent flag
    $p['user_id']    = $uid;
    $p['status']     = $is_pending ? 'pending' : 'active';
    $p['email_sent'] = true;
    $updated_people[] = $p;

    // Primary-role accounts (owner/planner/admin) already have their own login;
    // send a simple notification without a magic link so they log in their own way.
    $mail_subject = "You've been granted Family Lighthouse access";
    $message  = "Hello {$name},\r\n\r\n";
    $message .= "{$owner_name} has added you as an access contact";
    if ($subject_name) $message .= " for their Family Lighthouse record ({$subject_name})";
    $message .= ".\r\n\r\nYour privilege: {$priv_text}\r\n\r\n";

    if ($has_primary) {
      $message .= "You already have an account on this system. Log in with your existing credentials:\r\n";
      $message .= "  Login page: {$login_url}\r\n";
      $message .= "  Email:      {$email}\r\n\r\n";
    } else {
      // Generate a one-time magic login token (valid 72 hours) for delegated-only accounts
      $magic_url = $uid ? self::generate_magic_link($uid, $login_url) : '';
      $message .= "Click to log in instantly (link valid 72 hours):\r\n{$magic_url}\r\n\r\n";
      $message .= "Or log in manually:\r\n";
      $message .= "  Login page: {$login_url}\r\n";
      $message .= "  Email:      {$email}\r\n";
      if ($is_new && $uid)
        $message .= "\r\n" . self::set_password_text($uid);
      $message .= "\r\n";
    }

    // Privilege-specific instructions
    if ($privilege === 'unlock_all') {
      $message .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n";
      $message .= "WHAT THIS MEANS FOR YOU:\r\n";
      $message .= "You have been trusted to unlock this Family Lighthouse for all beneficiaries.\r\n\r\n";
      $message .= "WHEN THE OWNER PASSES AWAY:\r\n";
      $message .= "1. Log in to your account at: {$login_url}\r\n";
      $message .= "2. Go to 'Shared Family Lighthouses'\r\n";
      $message .= "3. Click 'Unlock for All Beneficiaries'\r\n";
      $message .= "4. All listed beneficiaries will be automatically notified by email\r\n\r\n";
      $message .= "Until then, you can view the Family Lighthouse contents at any time.\r\n";
      $message .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n\r\n";
    } elseif ($privilege === 'view_anytime') {
      $message .= "You have permanent view access. Log in at any time to view this Family Lighthouse:\r\n{$login_url}\r\n\r\n";
    } elseif ($is_pending) {
      $message .= "IMPORTANT: Your access is currently pending.\r\n";
      $message .= "It opens when the owner's Keyholder activates the Family Lighthouse. You will get an email when that happens.\r\n";
      $message .= "No death certificate is needed. You do NOT need to do anything right now.\r\n\r\n";
    }
    $message .= "— Family Lighthouse";

    wp_mail($email, $mail_subject, $message);
    $notified[$email] = time();
    }

    // Forget people who were removed, so adding them again sends the email again
    $still_listed = [];
    foreach ($people as $pp) { $pe = strtolower(trim($pp['email'] ?? '')); if ($pe) $still_listed[$pe] = true; }
    $notified = array_intersect_key($notified, $still_listed);
    update_post_meta($post_id, '_flp_access_notified', $notified);

    // Persist updated user_id + status back to meta
    if (!empty($updated_people))
    update_post_meta($post_id, '_flp_access_people', $updated_people);
    }

    public static function send_access_change_emails($new_people, $post_id, $pre_save_map)
    {
    if (empty($pre_save_map)) return;

    $subject_meta = get_post_meta($post_id, '_flp_subject', true);
    $subject_name = is_array($subject_meta) ? ($subject_meta['full_name'] ?? '') : '';
    $owner_id     = (int) get_post_meta($post_id, '_flp_owner_id', true);
    $owner_user   = $owner_id ? get_userdata($owner_id) : false;
    $owner_name   = $owner_user ? $owner_user->display_name : 'The Family Lighthouse owner';
    $login_url    = lhp_page_url('login');

    $priv_labels = [
      'unlock_all'       => 'May unlock Family Lighthouse for all beneficiaries',
      'view_anytime'     => 'Can view the Family Lighthouse at any time',
      'view_after_death' => 'Can view the Family Lighthouse after the owner has passed away',
      'no_access'        => 'No access',
    ];

    // Key new_map by both email AND full_name (access rows don't always carry email in POST)
    $new_map_email = [];
    $new_map_name  = [];
    foreach ($new_people as $p) {
      $e = strtolower(trim($p['email'] ?? ''));
      $n = strtolower(trim($p['full_name'] ?? ''));
      if ($e) $new_map_email[$e] = $p;
      if ($n) $new_map_name[$n]  = $p;
    }

    foreach ($pre_save_map as $email => $old) {
      $name      = $old['full_name'] ?? '';
      $old_priv  = $old['privilege'] ?? '';
      $name_key  = strtolower(trim($name));

      // Skip if no_access previously (they never had access, nothing to notify)
      if ($old_priv === 'no_access') continue;

      // Match new entry by email first, fall back to full_name
      $new_entry = ($email ? ($new_map_email[$email] ?? null) : null)
                ?? ($name_key ? ($new_map_name[$name_key] ?? null) : null);

      $record_ref = $subject_name ? " for the Family Lighthouse record ({$subject_name})" : '';

      // ── DELETED ──
      if (!$new_entry) {
        $message  = "Hello {$name},\r\n\r\n";
        $message .= "This is to inform you that {$owner_name} has removed your access{$record_ref}.\r\n\r\n";
        $message .= "You no longer have access to this Family Lighthouse.\r\n\r\n";
        $message .= "If you believe this is a mistake, please contact the record owner or the Family Lighthouse team.\r\n\r\n";
        $message .= "— Family Lighthouse";
        wp_mail($email, "Your Family Lighthouse access has been removed", $message);
        continue;
      }

      // ── PRIVILEGE CHANGED ──
      $new_priv = $new_entry['privilege'] ?? '';
      if ($new_priv === $old_priv) continue;

      $old_label = $priv_labels[$old_priv] ?? $old_priv;
      $new_label = $priv_labels[$new_priv] ?? $new_priv;

      $uid = (int) ($new_entry['user_id'] ?? $old['user_id'] ?? 0);
      $magic_url = $uid ? self::generate_magic_link($uid, $login_url) : '';

      // Never reset the recipient's password here: it would lock them out of the one they chose.

      $message  = "Hello {$name},\r\n\r\n";
      $message .= "{$owner_name} has updated your access privilege{$record_ref}.\r\n\r\n";
      $message .= "Previous privilege: {$old_label}\r\n";
      $message .= "New privilege:      {$new_label}\r\n\r\n";

      if ($new_priv === 'no_access') {
        $message .= "You no longer have access to this Family Lighthouse.\r\n\r\n";
        $message .= "If you believe this is a mistake, please contact the record owner or the Family Lighthouse team.\r\n\r\n";
      } else {
        if ($magic_url) {
          $message .= "Click to log in instantly (link valid 72 hours):\r\n{$magic_url}\r\n\r\n";
        }
        $message .= "Or log in manually:\r\n";
        $message .= "  Login page: {$login_url}\r\n";
        $message .= "  Email:      {$email}\r\n";
        $message .= "\r\n";
        if ($new_priv === 'view_after_death') {
          $message .= "IMPORTANT: Your access is currently pending.\r\n";
          $message .= "It opens when the owner's Keyholder activates the Family Lighthouse. You will get an email when that happens.\r\n\r\n";
        } elseif ($new_priv === 'view_anytime') {
          $message .= "You now have permanent view access. Log in at any time to view this Family Lighthouse.\r\n\r\n";
        } elseif ($new_priv === 'unlock_all') {
          $message .= "You have been trusted to unlock this Family Lighthouse for all beneficiaries when the owner passes.\r\n\r\n";
        }
      }

      $message .= "— Family Lighthouse";
      wp_mail($email, "Your Family Lighthouse access privilege has been updated", $message);
    }
    }

    public static function send_beneficiary_change_emails($new_children, $post_id, $pre_save_child_map, $send_emails = true)
    {
    $subject_meta = get_post_meta($post_id, '_flp_subject', true);
    $subject_name = is_array($subject_meta) ? ($subject_meta['full_name'] ?? '') : '';
    $owner_id     = (int) get_post_meta($post_id, '_flp_owner_id', true);
    $owner_user   = $owner_id ? get_userdata($owner_id) : false;
    $owner_name   = $owner_user ? $owner_user->display_name : 'The Family Lighthouse owner';
    $login_url    = lhp_page_url('login');
    $record_ref   = $subject_name ? " ({$subject_name})" : '';

    // Build new children map keyed by lowercased email
    $new_map = [];
    foreach ($new_children as $c) {
      $e = strtolower(trim($c['email'] ?? ''));
      if ($e) $new_map[$e] = $c;
    }

    // ── ADDED beneficiaries ──
    foreach ($new_map as $email => $child) {
      if (isset($pre_save_child_map[$email])) continue; // already existed
      $name = $child['full_name'] ?? '';
      if (!$name || !is_email($email)) continue;

      // Create or update WP account
      $existing  = get_user_by('email', $email);
      $temp_pass = wp_generate_password(10, false);
      if ($existing) {
        // Never reset an existing account's password: it belongs to its owner (it may be an
        // owner, planner or admin who was simply added as a beneficiary).
        $uid = $existing->ID;
      } else {
        $uid = wp_insert_user([
          'user_login'   => sanitize_user($email, true),
          'user_email'   => $email,
          'user_pass'    => $temp_pass,
          'display_name' => $name,
          'role'         => 'lighthouse_delegated',
        ]);
        if (is_wp_error($uid)) continue;
      }

      // Magic login link
      $magic_url = self::generate_magic_link($uid, $login_url);

      if ($send_emails) {
        $message  = "Hello {$name},\r\n\r\n";
        $message .= "{$owner_name} has added you as a beneficiary to their Family Lighthouse{$record_ref}.\r\n\r\n";
        $message .= "This means important information, final wishes, and personal messages may be stored for you there.\r\n\r\n";
        $message .= "Click to log in instantly (link valid 72 hours):\r\n{$magic_url}\r\n\r\n";
        $message .= "Or log in manually:\r\n";
        $message .= "  Login page: {$login_url}\r\n";
        $message .= "  Email:      {$email}\r\n\r\n";
        $message .= self::set_password_text($uid) . "\r\n";
        $message .= "— Family Lighthouse";
        wp_mail($email, "You've been added as a Family Lighthouse beneficiary", $message);
      }
    }

    // ── REMOVED beneficiaries ──
    foreach ($pre_save_child_map as $email => $old_child) {
      if (isset($new_map[$email])) continue; // still exists
      $name = $old_child['full_name'] ?? '';
      if (!$name || !is_email($email)) continue;

      $message  = "Hello {$name},\r\n\r\n";
      $message .= "This is to inform you that {$owner_name} has removed you as a beneficiary from their Family Lighthouse{$record_ref}.\r\n\r\n";
      $message .= "If you believe this is a mistake, please contact the record owner.\r\n\r\n";
      $message .= "— Family Lighthouse";
      wp_mail($email, "You've been removed as a Family Lighthouse beneficiary", $message);
    }
    }
}
