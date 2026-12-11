<?php
class LH_Profile
{
    const PARENT_RELATIONSHIPS = ['Parent', 'Spouse', 'Adult Child', 'Other'];

    /* ── GET PROFILE ───────────────────────────────────── */
    static function lhp_get_profile()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    $user = get_userdata($uid);
    $record_id = intval($_POST['record_id'] ?? 0);
    $is_primary = $record_id ? ((int) get_post_meta($record_id, '_flp_owner_id', true) === $uid) : true;

    // When owner2 is logged in, also return owner1's details for display
    $owner1_data = null;
    if (!$is_primary && $record_id) {
        $owner1_id = (int) get_post_meta($record_id, '_flp_owner_id', true);
        if ($owner1_id) {
            $o1 = get_userdata($owner1_id);
            if ($o1) {
                $owner1_data = [
                    'name'  => $o1->display_name,
                    'email' => $o1->user_email,
                    'phone' => get_user_meta($owner1_id, '_flp_phone', true) ?: '',
                ];
            }
        }
    }

    // For primary owners, include owner2 data to avoid a second AJAX round-trip
    $owner2_data = null;
    if ($is_primary && $record_id) {
        $owner2_id = (int) get_post_meta($record_id, '_flp_owner2_id', true);
        if ($owner2_id) {
            $o2 = get_userdata($owner2_id);
            $owner2_data = [
                'owner2_id' => $owner2_id,
                'full_name' => $o2 ? $o2->display_name : '',
                'email'     => $o2 ? $o2->user_email : '',
                'phone'     => get_user_meta($owner2_id, '_flp_phone', true) ?: '',
            ];
        } else {
            $legacy = get_post_meta($record_id, '_flp_owner2', true);
            if ($legacy && !empty($legacy['full_name'])) {
                $owner2_data = [
                    'owner2_id' => 0,
                    'full_name' => $legacy['full_name'],
                    'email'     => $legacy['email'] ?? '',
                    'phone'     => $legacy['phone'] ?? '',
                    'legacy'    => true,
                ];
            }
        }
    }

    wp_send_json_success([
    'name' => $user->display_name,
    'email' => $user->user_email,
    'phone' => get_user_meta($uid, '_flp_phone', true),
    'firm_name' => get_user_meta($uid, '_flp_firm_name', true),
    'internal_ref' => get_user_meta($uid, '_flp_internal_ref', true),
    'relationship' => get_user_meta($uid, '_flp_relationship', true),
    'reminders_on' => !LH_Reminders::is_opted_out($uid),
    'role' => LH_Auth::current_role(),
    'is_primary_owner' => $is_primary,
    'owner1' => $owner1_data,
    'owner2' => $owner2_data,
    ]);
    }

    /* ── SAVE PROFILE ──────────────────────────────────── */
    static function lhp_save_profile()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    $new_name = sanitize_text_field($_POST['name'] ?? '');
    wp_update_user(['ID' => $uid, 'display_name' => $new_name]);
    $fields = [
    'phone' => '_flp_phone',
    'firm_name' => '_flp_firm_name',
    'internal_ref' => '_flp_internal_ref'
    ];
    foreach ($fields as $post_key => $meta_key) {
    if (isset($_POST[$post_key]))
      update_user_meta($uid, $meta_key, sanitize_text_field($_POST[$post_key]));
    }
    // Reminder emails toggle (My Profile)
    if (isset($_POST['reminders_on']))
      LH_Reminders::set_opt_out($uid, $_POST['reminders_on'] !== '1');
    // Update lighthouse title on any record this user owns as primary owner
    if ($new_name) {
      $records = get_posts([
        'post_type'      => 'lh_record',
        'posts_per_page' => -1,
        'meta_key'       => '_flp_owner_id',
        'meta_value'     => $uid,
      ]);
      foreach ($records as $r) {
        $subject = get_post_meta($r->ID, '_flp_subject', true);
        $subject_name = is_array($subject) ? ($subject['full_name'] ?? '') : '';
        // Only update title when subject is the owner themselves (relationship = self)
        $relationship = is_array($subject) ? ($subject['relationship_to_owner'] ?? '') : '';
        if ($relationship === 'self' && $subject_name) {
          // Update subject name too so it stays in sync
          $subject['full_name'] = $new_name;
          update_post_meta($r->ID, '_flp_subject', $subject);
          wp_update_post(['ID' => $r->ID, 'post_title' => $new_name . "'s Family Lighthouse"]);
        } elseif (!$subject_name) {
          // No subject yet — update title based on owner name
          wp_update_post(['ID' => $r->ID, 'post_title' => $new_name . "'s Family Lighthouse"]);
        }
      }
    }
    wp_send_json_success('Profile saved.');
    }

    /* ── INVITE PARENT ─────────────────────────────────── */
    static function lhp_invite_parent()
    {
    LH_Ajax::verify();
    $role = LH_Auth::current_role();
    if (in_array($role, ['lighthouse_planner']))
    wp_send_json_error('Send an invite link from the Clients tab instead.');
    if (!in_array($role, ['administrator', 'lhp_super_admin']))
    wp_send_json_error('Access denied.');

    $post_id = intval($_POST['record_id'] ?? 0);
    $email = sanitize_email($_POST['email'] ?? '');
    $name = sanitize_text_field($_POST['name'] ?? '');
    $uid = get_current_user_id();

    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');
    if (!is_email($email))
    wp_send_json_error('Invalid email address.');

    $existing = get_user_by('email', $email);
    if ($existing) {
    update_post_meta($post_id, '_flp_owner_id', $existing->ID);
    update_user_meta($existing->ID, '_flp_record_id', $post_id);
    wp_send_json_success('Linked to existing account. No email sent.');
    return;
    }

    $temp_pass = wp_generate_password(12, false);
    $parent_id = wp_insert_user([
    'user_login' => $email,
    'user_email' => $email,
    'user_pass' => $temp_pass,
    'display_name' => $name,
    'role' => 'lighthouse_parent',
    ]);
    if (is_wp_error($parent_id))
    wp_send_json_error('Could not create parent account.');

    update_post_meta($post_id, '_flp_owner_id', $parent_id);
    update_user_meta($parent_id, '_flp_record_id', $post_id);

    $login_url = lhp_page_url('login');
    $planner = get_userdata($uid);
    $subject = 'Your Family Lighthouse Invitation';
    $message = "Hello {$name},\n\nYour planner, {$planner->display_name}, has set up a Family Lighthouse record for you.\n\nLogin here: {$login_url}\n\nEmail: {$email}\n\n" . LH_Email::set_password_text($parent_id) . "\nThis is not a will or legal document. — Family Lighthouse";
    wp_mail($email, $subject, $message);

    wp_send_json_success("Invitation sent to {$email}.");
    }

    /* ── CREATE PARENT RECORD ──────────────────────────── */
    static function lhp_create_parent_record()
    {
    LH_Ajax::verify();
    $role = LH_Auth::current_role();
    $uid = get_current_user_id();
    if (!in_array($role, ['lighthouse_parent', 'lighthouse_planner', 'administrator', 'lhp_super_admin']))
    wp_send_json_error('Access denied.');

    // One Family Lighthouse per user — transient lock prevents concurrent duplicate creation
    if (in_array($role, ['lighthouse_parent'])) {
    $lock_key = 'flp_create_lock_' . $uid;
    if (get_transient($lock_key))
      wp_send_json_error('A record is already being created. Please wait a moment and try again.');
    set_transient($lock_key, 1, 10);
    $existing = get_user_meta($uid, '_flp_record_id', true);
    if ($existing) {
      $check = get_post($existing);
      if ($check && $check->post_status === 'publish') {
        delete_transient($lock_key);
        wp_send_json_error('You already have a Family Lighthouse record. Only one per user is allowed.');
      }
    }
    $existing_records = get_posts(['post_type' => 'lh_record', 'posts_per_page' => 1, 'meta_query' => [['key' => '_flp_owner_id', 'value' => $uid]]]);
    if (!empty($existing_records)) {
      delete_transient($lock_key);
      wp_send_json_error('You already have a Family Lighthouse record. Only one per user is allowed.');
    }
    }

    $title = sanitize_text_field($_POST['title'] ?? '');
    if (!$title)
    wp_send_json_error('Title is required.');

    $record_id = wp_insert_post([
    'post_type' => 'lh_record',
    'post_title' => $title,
    'post_status' => 'publish',
    'post_author' => $uid,
    ]);
    if (is_wp_error($record_id))
    wp_send_json_error('Failed to create record.');

    update_post_meta($record_id, '_flp_owner_id', $role === 'lighthouse_parent' ? $uid : 0);
    update_post_meta($record_id, '_flp_planner_id', $role === 'lighthouse_planner' ? $uid : 0);
    update_post_meta($record_id, '_flp_status', 'draft');
    update_post_meta($record_id, '_flp_completion', 0);

    // Update user's primary record if first one
    if ($role === 'lighthouse_parent') {
    $existing_rid = get_user_meta($uid, '_flp_record_id', true);
    if (!$existing_rid)
      update_user_meta($uid, '_flp_record_id', $record_id);
    delete_transient('flp_create_lock_' . $uid);
    }
    LH_Admin::log_activity('record_created', "Record '{$title}' created.", $record_id);
    wp_send_json_success(['record_id' => $record_id, 'title' => $title]);
    }

    /* ── OWNER2 MANAGEMENT ─────────────────────────────── */
    static function lhp_save_owner2()
    {
    LH_Ajax::verify();
    $record_id = intval($_POST['record_id'] ?? 0);
    $uid = get_current_user_id();
    $role = LH_Auth::current_role();
    if (!in_array($role, ['lighthouse_parent', 'administrator', 'lhp_super_admin']))
    wp_send_json_error('Access denied.');
    if (!LH_Auth::can_edit_record($record_id))
    wp_send_json_error('Access denied.');

    $email = sanitize_email($_POST['email'] ?? '');
    $name  = sanitize_text_field($_POST['name'] ?? '');
    $phone = sanitize_text_field($_POST['phone'] ?? '');

    if (!$email || !is_email($email)) wp_send_json_error('Invalid email address.');
    if (!$name || strlen($name) < 2 || !preg_match('/^[A-Za-z\s]+$/', $name))
      wp_send_json_error('Full Name must contain only letters and spaces, at least 2 characters.');

    $owner2_id = (int) get_post_meta($record_id, '_flp_owner2_id', true);
    $existing  = get_user_by('email', $email);

    if ($existing) {
    // Block if target user already owns their own lighthouse
    $owns_record = get_posts(['post_type' => 'lh_record', 'posts_per_page' => 1,
        'meta_query' => [['key' => '_flp_owner_id', 'value' => $existing->ID]]]);
    if (!empty($owns_record))
        wp_send_json_error('This person already has their own Family Lighthouse account and cannot be added as a co-owner.');
    // Block if target is already co-owner on a different record
    $other_co = get_posts(['post_type' => 'lh_record', 'posts_per_page' => 1,
        'meta_query' => [['key' => '_flp_owner2_id', 'value' => $existing->ID]]]);
    if (!empty($other_co) && (int)$other_co[0]->ID !== $record_id)
        wp_send_json_error('This person is already a co-owner on another Family Lighthouse.');
    $owner2_id = $existing->ID;
    // Ensure correct role
    if (!in_array('lighthouse_parent', $existing->roles)) {
      $existing->set_role('lighthouse_parent');
    }
    } else {
    $pass = wp_generate_password(10, false);
    $owner2_id = wp_insert_user([
      'user_login'   => $email,
      'user_email'   => $email,
      'user_pass'    => $pass,
      'display_name' => $name,
      'role'         => 'lighthouse_parent',
    ]);
    if (is_wp_error($owner2_id))
      wp_send_json_error($owner2_id->get_error_message());

    if ($phone) update_user_meta($owner2_id, '_flp_phone', $phone);

    // Send welcome email
    self::send_owner2_invite($owner2_id, $uid);
    }

    // Update display name in case it changed
    if ($owner2_id && $name) {
    wp_update_user(['ID' => $owner2_id, 'display_name' => $name]);
    }
    if ($owner2_id && $phone) {
    update_user_meta($owner2_id, '_flp_phone', $phone);
    }

    update_post_meta($record_id, '_flp_owner2_id', $owner2_id);

    // Also update the owner2 JSON for backward compat with display
    $o2_user = get_userdata($owner2_id);
    update_post_meta($record_id, '_flp_owner2', [
    'full_name' => $o2_user ? $o2_user->display_name : $name,
    'email'     => $email,
    'phone'     => $phone,
    ]);

    wp_send_json_success([
    'owner2_id'  => $owner2_id,
    'full_name'  => $o2_user ? $o2_user->display_name : $name,
    'email'      => $email,
    'phone'      => $phone,
    ]);
    }

    /** Welcome email for a co-owner: sign-in address and a link to choose a password (valid 7 days). */
    static function send_owner2_invite($owner2_id, $owner_uid)
    {
    $co    = get_userdata($owner2_id);
    $owner = get_userdata($owner_uid);
    if (!$co || !$owner) return false;
    $login_url = lhp_page_url('login');
    return wp_mail($co->user_email, 'You\'ve been added as a Family Lighthouse co-owner',
      "Hello {$co->display_name},\r\n\r\n{$owner->display_name} has added you as a co-owner of their Family Lighthouse record.\r\n\r\n" .
      "Login: {$login_url}\r\nEmail: {$co->user_email}\r\n\r\n" .
      LH_Email::set_password_text($owner2_id) . "\r\n— Family Lighthouse");
    }

    /** Owner presses "Resend email": send the co-owner invitation again (limited to 5 per hour). */
    static function lhp_resend_owner2_invite()
    {
    LH_Ajax::verify();
    $record_id = intval($_POST['record_id'] ?? 0);
    $uid = get_current_user_id();
    if (!in_array(LH_Auth::current_role(), ['lighthouse_parent', 'administrator', 'lhp_super_admin'], true) || !LH_Auth::can_edit_record($record_id))
      wp_send_json_error('Access denied.');
    $owner2_id = (int) get_post_meta($record_id, '_flp_owner2_id', true);
    if (!$owner2_id || !get_userdata($owner2_id)) wp_send_json_error('There is no co-owner to email.');
    if ((int) get_post_meta($record_id, '_flp_owner_id', true) !== $uid && !current_user_can('manage_options'))
      wp_send_json_error('Only the primary owner can resend this email.');
    $k = 'lhp_o2resend_' . $record_id;
    $n = (int) get_transient($k);
    if ($n >= 5) wp_send_json_error('The email was already sent a few times. Please wait an hour and try again.');
    set_transient($k, $n + 1, HOUR_IN_SECONDS);
    if (!self::send_owner2_invite($owner2_id, $uid)) wp_send_json_error('We could not send the email. Please try again.');
    wp_send_json_success('Email sent to ' . get_userdata($owner2_id)->user_email . '.');
    }

    static function lhp_get_owner2()
    {
    LH_Ajax::verify();
    $record_id = intval($_POST['record_id'] ?? 0);
    if (!LH_Auth::can_edit_record($record_id))
    wp_send_json_error('Access denied.');

    $owner2_id = (int) get_post_meta($record_id, '_flp_owner2_id', true);
    if (!$owner2_id) {
    // Check legacy meta
    $legacy = get_post_meta($record_id, '_flp_owner2', true);
    if ($legacy && !empty($legacy['full_name'])) {
      wp_send_json_success([
        'owner2_id' => 0,
        'full_name' => $legacy['full_name'],
        'email'     => $legacy['email'] ?? '',
        'phone'     => $legacy['phone'] ?? '',
        'legacy'    => true,
      ]);
    }
    wp_send_json_success(null);
    }

    $user = get_userdata($owner2_id);
    if (!$user) wp_send_json_success(null); // co-owner account was deleted
    wp_send_json_success([
    'owner2_id' => $owner2_id,
    'full_name' => $user ? $user->display_name : '',
    'email'     => $user ? $user->user_email : '',
    'phone'     => get_user_meta($owner2_id, '_flp_phone', true),
    ]);
    }

    /** The co-owner becomes the one owner of the record. Their own details and End of Life choices stay. */
    static function hand_record_to_co_owner($rid, $co_id, $leaving_id)
    {
        $co = get_userdata($co_id);
        $old = get_userdata($leaving_id);
        update_post_meta($rid, '_flp_owner_id', $co_id);
        delete_post_meta($rid, '_flp_owner2_id');
        delete_post_meta($rid, '_flp_owner2');
        wp_update_post(['ID' => $rid, 'post_author' => $co_id]);
        update_user_meta($co_id, '_flp_record_id', $rid);

        // The co-owner's End of Life choices move to the owner slot; the leaving owner's are removed.
        $burial = get_post_meta($rid, '_flp_burial', true);
        if (is_array($burial)) {
            if (isset($burial['owner2'])) { $burial['owner1'] = $burial['owner2']; unset($burial['owner2']); }
            else unset($burial['owner1']);
            update_post_meta($rid, '_flp_burial', $burial);
        }
        // Items marked "Owner 2" or "Both" now simply belong to the one owner.
        foreach (['_flp_bank_accounts', '_flp_life_insurance', '_flp_docs', '_flp_personal_items', '_flp_letters'] as $mk) {
            $rows = get_post_meta($rid, $mk, true);
            if (!is_array($rows)) continue;
            $changed = false;
            foreach ($rows as &$row) {
                if (is_array($row) && isset($row['owner']) && in_array($row['owner'], ['owner2', 'both'], true)) { $row['owner'] = 'owner1'; $changed = true; }
            }
            unset($row);
            if ($changed) update_post_meta($rid, $mk, $rows);
        }
        // The Family Lighthouse carries the owner's name: show the remaining owner.
        $subject = get_post_meta($rid, '_flp_subject', true);
        if (is_array($subject) && $old && $co && strcasecmp(trim($subject['full_name'] ?? ''), trim($old->display_name)) === 0) {
            $subject['full_name'] = $co->display_name;
            update_post_meta($rid, '_flp_subject', $subject);
            wp_update_post(['ID' => $rid, 'post_title' => $co->display_name . "'s Family Lighthouse"]);
        }
    }

    /**
     * Remove a user from every household before their account is deleted.
     * Shared by the owner self-delete and the admin delete so both behave the same:
     * - as co-owner: removed from the record, their End of Life preferences cleared
     * - as primary owner: record handed to the co-owner if there is one, otherwise the
     *   record and its uploaded files are permanently deleted
     * Returns the record IDs where they were co-owner and the records handed over.
     */
    static function detach_user_from_records($target_id, $target_name)
    {
        // Remove owner2 from all records first
        $o2_records = new WP_Query([
            'post_type' => 'lh_record',
            'meta_key' => '_flp_owner2_id',
            'meta_value' => $target_id,
            'fields' => 'ids',
        ]);
        $o2_ids_q = $o2_records->posts;
        foreach ($o2_ids_q as $rid) {
            delete_post_meta($rid, '_flp_owner2_id');
            delete_post_meta($rid, '_flp_owner2');
            // #22 — clear owner2 burial prefs so new co-owner gets a blank form
            $burial = get_post_meta($rid, '_flp_burial', true) ?: [];
            if (isset($burial['owner2'])) {
                unset($burial['owner2']);
                update_post_meta($rid, '_flp_burial', $burial);
            }
        }

        // Records this user is the primary owner of:
        // - with a co-owner: the Family Lighthouse stays and is handed to the co-owner. Beneficiaries, access
        //   people, the Keyholder and everything else stay as they are. Only the leaving owner's own
        //   End of Life Preferences are removed.
        // - without a co-owner: the record and its uploaded files are permanently deleted.
        $o1_records = get_posts([
            'post_type' => 'lh_record',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => [['key' => '_flp_owner_id', 'value' => $target_id]],
        ]);
        $co_removed = [];
        foreach ($o1_records as $rid) {
            $co_id = (int) get_post_meta($rid, '_flp_owner2_id', true);
            if ($co_id && $co_id !== $target_id && get_userdata($co_id)) {
                self::hand_record_to_co_owner($rid, $co_id, $target_id);
                $co_removed[$co_id][] = $rid;
                LH_Admin::log_activity('record_handed_over', "Record #{$rid} handed to its co-owner (ID {$co_id}) when {$target_name} deleted their account.", $rid);
                continue;
            }
            LH_Record::purge_record($rid);
            LH_Admin::log_activity('record_deleted', "Record #{$rid} permanently deleted with its owner's account ({$target_name}).");
        }

        return ['o2_ids' => $o2_ids_q, 'co_removed' => $co_removed];
    }

    /**
     * Tell each co-owner that the Family Lighthouse they shared is now theirs alone after
     * the owner's account was deleted. $by_admin only changes who is said to have deleted it.
     */
    static function notify_co_owner_removed($co_removed, $target_name, $by_admin = false)
    {
        foreach ($co_removed as $co_id => $rids) {
            $co = get_userdata($co_id);
            if (!$co || !$co->user_email) continue;
            $message  = "Hello {$co->display_name},\r\n\r\n";
            $message .= $by_admin
                ? "{$target_name}'s account has been deleted by a Family Lighthouse administrator.\r\n\r\n"
                : "{$target_name} has deleted their account.\r\n\r\n";
            $message .= "The Family Lighthouse you shared is now yours alone. Everything in it, including the beneficiaries, the people with access and the Keyholder, has stayed exactly as it was. Only their login and their own End of Life Preferences were removed.\r\n\r\n";
            $message .= "Please sign in to check that everything is as you want it:\r\n";
            $message .= lhp_page_url('login') . "\r\n\r\n";
            $message .= "— The " . get_bloginfo('name') . " Team";
            wp_mail($co->user_email, "Your Family Lighthouse is now yours alone", $message);
        }
    }

    /* ── OWNER SELF / CO-OWNER DELETE PROFILE ──────────── */
    static function lhp_owner_delete_profile()
    {
        LH_Ajax::verify();
        $uid = get_current_user_id();
        $role = LH_Auth::current_role();
        if (!in_array($role, ['lighthouse_parent', 'administrator', 'lhp_super_admin']))
            wp_send_json_error('Access denied.');

        $target_id = intval($_POST['user_id'] ?? 0);
        if (!$target_id) $target_id = $uid;

        $is_self = ($target_id === $uid);

        // If deleting someone else, verify current user is owner1 of a record with this owner2
        if (!$is_self) {
            $records = new WP_Query([
                'post_type' => 'lh_record',
                'meta_query' => [
                    ['key' => '_flp_owner_id', 'value' => $uid],
                    ['key' => '_flp_owner2_id', 'value' => $target_id],
                ],
                'fields' => 'ids',
            ]);
            if (empty($records->posts))
                wp_send_json_error('Access denied. You are not the primary owner of a record with this co-owner.');
        }

        $target_user = get_userdata($target_id);
        if (!$target_user)
            wp_send_json_error('User not found.');

        $target_name = $target_user->display_name;

        require_once ABSPATH . 'wp-admin/includes/user.php';

        // Detach the user from every household (co-owner removal, purge of their own Family Lighthouse)
        $detached    = self::detach_user_from_records($target_id, $target_name);
        $o2_ids      = $detached['o2_ids'];
        $co_removed  = $detached['co_removed'];

        // Anything else the user authored (e.g. planner-created records) goes to the admin
        $admin_id = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
        $reassign = !empty($admin_id) ? (int) $admin_id[0] : 0;
        wp_delete_user($target_id, $reassign);

        // Let the co-owner know the shared Family Lighthouse is gone
        self::notify_co_owner_removed($co_removed, $target_name);

        LH_Admin::log_activity('user_deleted', "Profile deleted: {$target_name} (ID {$target_id})" . ($is_self ? ' [self]' : ' by ' . wp_get_current_user()->display_name));

        // Notify primary owner(s) when co-owner deletes their own account
        if ($is_self && !empty($o2_ids)) {
            $notified_owners = [];
            $login_url       = lhp_page_url('login');
            $dashboard_url   = lhp_page_url('parent_dashboard');
            $site            = get_bloginfo('name');
            foreach ($o2_ids as $rid) {
                $owner1_id = (int) get_post_meta($rid, '_flp_owner_id', true);
                if (!$owner1_id || in_array($owner1_id, $notified_owners)) continue;
                $notified_owners[] = $owner1_id;
                $owner1 = get_userdata($owner1_id);
                if (!$owner1 || !$owner1->user_email) continue;

                // Magic link — no password change, owner1 keeps their existing password
                $magic_url = LH_Email::generate_magic_link($owner1_id, $login_url);

                $message  = "Hello {$owner1->display_name},\r\n\r\n";
                $message .= "{$target_name} has deleted their co-owner account on your Family Lighthouse record.\r\n\r\n";
                $message .= "Their End of Life Preferences and account details have been removed from your record.\r\n\r\n";
                $message .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n";
                $message .= "Click to log in instantly and review your record (link valid 72 hours):\r\n";
                $message .= "{$magic_url}\r\n\r\n";
                $message .= "Or log in with your existing credentials:\r\n";
                $message .= "  Login page: {$login_url}\r\n";
                $message .= "  Email:      {$owner1->user_email}\r\n";
                $message .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\r\n\r\n";
                $message .= "If this was unexpected, you can add a new co-owner at any time from your Profile page.\r\n\r\n";
                $message .= "— The {$site} Team";

                wp_mail(
                    $owner1->user_email,
                    "Family Lighthouse — Co-owner Account Deleted",
                    $message
                );
            }
        }

        if ($is_self) {
            wp_logout();
            wp_send_json_success(['redirect' => add_query_arg('deleted', '1', lhp_page_url('login'))]);
        } else {
            wp_send_json_success('Co-owner deleted.');
        }
    }

    /* ── SET PASSWORD ──────────────────────────────────── */
    static function lhp_set_password()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    $pass = $_POST['password'] ?? '';
    if ($pw = lhp_password_problem($pass)) wp_send_json_error($pw);
    wp_set_password($pass, $uid);
    LH_Keyholder::password_chosen($uid);
    // Re-authenticate after wp_set_password logs out
    wp_set_current_user($uid);
    wp_set_auth_cookie($uid, true);
    wp_send_json_success('Password updated.');
    }

    /* ── HELPERS ───────────────────────────────────────── */
    public static function get_owner2_name($post_id)
    {
    $owner2_id = (int) get_post_meta($post_id, '_flp_owner2_id', true);
    if ($owner2_id) {
    $u = get_userdata($owner2_id);
    // Co-owner account was deleted: they are no longer a co-owner
    return $u ? $u->display_name : '';
    }
    $legacy = get_post_meta($post_id, '_flp_owner2', true);
    return $legacy['full_name'] ?? '';
    }

    /**
     * An owner account with no Family Lighthouse of its own (its record was removed, or the
     * account was first made for a beneficiary / keyholder) gets a fresh empty one, just like
     * at registration. Being a keyholder or beneficiary of other records doesn't matter.
     */
    public static function ensure_own_record($uid)
    {
    $u = get_userdata($uid);
    if (!$u || !in_array('lighthouse_parent', (array) $u->roles, true)) return 0;
    $lock = 'flp_create_lock_' . $uid;
    if (get_transient($lock)) return 0;
    set_transient($lock, 1, 10);
    $name = trim($u->display_name) ?: $u->user_email;
    $record_id = wp_insert_post([
        'post_type'   => 'lh_record',
        'post_title'  => $name . "'s Family Lighthouse",
        'post_status' => 'publish',
        'post_author' => $uid,
    ]);
    if (is_wp_error($record_id) || !$record_id) { delete_transient($lock); return 0; }
    update_post_meta($record_id, '_flp_owner_id', $uid);
    update_post_meta($record_id, '_flp_planner_id', 0);
    update_post_meta($record_id, '_flp_status', 'draft');
    update_post_meta($record_id, '_flp_completion', 0);
    update_user_meta($uid, '_flp_record_id', $record_id);
    delete_transient($lock);
    LH_Admin::log_activity('record_created', "Record '{$name}'s Family Lighthouse' created (owner had none).", $record_id);
    return (int) $record_id;
    }

    /** True when the record still points at a co-owner account that no longer exists. */
    public static function owner2_is_stale($post_id)
    {
    $owner2_id = (int) get_post_meta($post_id, '_flp_owner2_id', true);
    return $owner2_id && !get_userdata($owner2_id);
    }

    /** When an account is deleted, take it off every Family Lighthouse it co-owned. */
    public static function on_deleted_user($uid)
    {
    $ids = get_posts(['post_type' => 'lh_record', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids',
        'meta_key' => '_flp_owner2_id', 'meta_value' => (int) $uid]);
    foreach ($ids as $rid) {
        delete_post_meta($rid, '_flp_owner2_id');
        delete_post_meta($rid, '_flp_owner2');
    }
    }

    public static function validate_phone($phone)
    {
    return preg_match('/^\d{10}$/', $phone) === 1;
    }
}
