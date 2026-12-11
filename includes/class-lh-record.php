<?php
class LH_Record
{
    /* ── Clean title: strips HTML entities WordPress adds via wptexturize ── */
    public static function clean_title($post_id)
    {
    return html_entity_decode(\get_the_title($post_id), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /* ── GET ALL RECORDS (planner) ────────────────────── */
    static function lhp_get_records()
    {
    LH_Ajax::verify();
    $role = LH_Auth::current_role();
    if (!in_array($role, ['administrator', 'lhp_super_admin', 'lighthouse_planner']))
    wp_send_json_error('Access denied.');

    $uid = get_current_user_id();
    $args = [
    'post_type' => 'lh_record',
    'posts_per_page' => -1,
    'orderby' => 'date',
    'order' => 'DESC',
    ];
    if ($role === 'lighthouse_planner') {
    $args['meta_query'] = [['key' => '_flp_planner_id', 'value' => $uid]];
    }

    $records = get_posts($args);
    $data = [];
    foreach ($records as $r) {
    $subject = get_post_meta($r->ID, '_flp_subject', true);
    $owner_id = (int) get_post_meta($r->ID, '_flp_owner_id', true);
    $owner = $owner_id ? get_userdata($owner_id) : null;
    $data[] = [
      'id' => $r->ID,
      'title' => self::clean_title($r->ID),
      'subject_name' => is_array($subject) ? ($subject['full_name'] ?? '') : '',
      'subject_dob' => is_array($subject) ? ($subject['dob'] ?? '') : '',
      'status' => get_post_meta($r->ID, '_flp_status', true) ?: 'draft',
      'completion' => (int) get_post_meta($r->ID, '_flp_completion', true),
      'created' => get_the_date('M j, Y', $r->ID),
      'owner_email' => $owner ? $owner->user_email : '',
      'owner_id' => $owner_id,
      'has_owner' => (bool) $owner_id,
    ];
    }
    wp_send_json_success($data);
    }

    /* ── GET SINGLE RECORD ─────────────────────────────── */
    /* Passwords are decrypted only on request: the person pressed Show on a record they may open. */
    static function lhp_reveal_social_passwords()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::verify_record_access($post_id))
    wp_send_json_error('Access denied.');
    // Slow down repeated requests (60 an hour per person)
    $k = 'lhp_pwrev_' . get_current_user_id();
    $n = (int) get_transient($k);
    if ($n >= 60) wp_send_json_error('Too many requests. Please try again later.');
    set_transient($k, $n + 1, HOUR_IN_SECONDS);
    nocache_headers();
    wp_send_json_success(['passwords' => self::pw_decrypt(get_post_meta($post_id, '_flp_social_media_passwords', true) ?: '')]);
    }

    static function lhp_get_record()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::verify_record_access($post_id))
    wp_send_json_error('Access denied.');
    $data = self::build_record_data($post_id);
    // Beneficiaries only see what is addressed to them (or to Everyone)
    if (LH_Viewer::restricted($post_id)) $data = LH_Viewer::filter_record_data($data, $post_id, get_current_user_id());
    wp_send_json_success($data);
    }

    static function build_record_data($post_id)
    {
    $data = [
    'id' => $post_id,
    'can_edit' => LH_Auth::can_edit_record($post_id),
    'title' => self::clean_title($post_id),
    'status' => get_post_meta($post_id, '_flp_status', true) ?: 'draft',
    'completion' => (int) get_post_meta($post_id, '_flp_completion', true),
    'subject' => get_post_meta($post_id, '_flp_subject', true) ?: [],
    'children' => get_post_meta($post_id, '_flp_children', true) ?: [],
    'access_people' => get_post_meta($post_id, '_flp_access_people', true) ?: [],
    'access_grant' => get_post_meta($post_id, '_flp_access_grant', true) ?: '',
    'personal_items' => get_post_meta($post_id, '_flp_personal_items', true) ?: [],
    'burial' => get_post_meta($post_id, '_flp_burial', true) ?: [],
    'bank_accounts' => get_post_meta($post_id, '_flp_bank_accounts', true) ?: [],
    'life_insurance' => get_post_meta($post_id, '_flp_life_insurance', true) ?: [],
    'letters' => get_post_meta($post_id, '_flp_letters', true) ?: [],
    'docs' => LH_Files::docs_with_urls(get_post_meta($post_id, '_flp_docs', true) ?: [], $post_id),
    'owner2' => LH_Profile::owner2_is_stale($post_id) ? [] : (get_post_meta($post_id, '_flp_owner2', true) ?: []),
    'unlock_person' => get_post_meta($post_id, '_flp_unlock_person', true) ?: [],
    'keyholder' => LH_Auth::can_edit_record($post_id) ? LH_Keyholder::status($post_id) : null,
    'owner2_id' => LH_Profile::owner2_is_stale($post_id) ? 0 : (int) get_post_meta($post_id, '_flp_owner2_id', true),
    'owner2_name' => LH_Profile::get_owner2_name($post_id),
    'delegated_users' => get_post_meta($post_id, '_flp_delegated_users', true) ?: [],
    'social_media' => get_post_meta($post_id, '_flp_social_media', true) ?: '',
    // The password text itself is never sent with the record. It is fetched only when someone presses Show.
    'social_media_passwords' => '',
    'social_media_passwords_set' => (get_post_meta($post_id, '_flp_social_media_passwords', true) ?: '') !== '',
    'additional_wishes' => get_post_meta($post_id, '_flp_additional_wishes', true) ?: '',
    'planner_id' => (int) get_post_meta($post_id, '_flp_planner_id', true),
    'owner_id' => (int) get_post_meta($post_id, '_flp_owner_id', true),
    ];
    $owner_id = (int) get_post_meta($post_id, '_flp_owner_id', true);
    if ($owner_id) {
    $o_user = get_userdata($owner_id);
    if ($o_user) {
      $data['owner_name'] = $o_user->display_name;
      $data['owner_email'] = $o_user->user_email;
      $data['owner_phone'] = get_user_meta($owner_id, '_flp_phone', true);
    }
    }
    if (empty($data['owner_name']))  $data['owner_name']  = '';
    if (empty($data['owner_email'])) $data['owner_email'] = '';
    if (empty($data['owner_phone'])) $data['owner_phone'] = '';
    return $data;
    }

    /* ── SAVE RECORD (create or update) ────────────────── */
    static function lhp_save_record()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    $is_new = !$post_id;
    $role = LH_Auth::current_role();
    $uid = get_current_user_id();

    if (!$is_new && !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    if (in_array($role, ['lighthouse_planner']))
    wp_send_json_error('Records cannot be created directly — send an invite link from the Clients tab.');

    if ($is_new) {
    if (!in_array($role, ['lighthouse_parent', 'administrator', 'lhp_super_admin']))
      wp_send_json_error('Access denied.');

    if ($role === 'lighthouse_parent') {
      $existing_records = get_posts(['post_type' => 'lh_record', 'posts_per_page' => 1, 'meta_query' => [['key' => '_flp_owner_id', 'value' => $uid]]]);
      if (!empty($existing_records))
        wp_send_json_error('You already have a Family Lighthouse record. Only one per user is allowed.');
    }

    $post_id = wp_insert_post([
      'post_type' => 'lh_record',
      'post_title' => 'New Family Lighthouse Record',
      'post_status' => 'publish',
      'post_author' => $uid,
    ]);
    if (is_wp_error($post_id))
      wp_send_json_error('Failed to create record.');

    // planner_id is the EP who owns this client relationship, not the parent creating their own record
    $planner_id = ($role === 'lighthouse_parent') ? (int) get_user_meta($uid, '_flp_planner_id', true) : $uid;
    update_post_meta($post_id, '_flp_planner_id', $planner_id);
    update_post_meta($post_id, '_flp_owner_id', ($role === 'lighthouse_parent') ? $uid : 0);
    update_post_meta($post_id, '_flp_status', 'draft');
    update_post_meta($post_id, '_flp_completion', 0);
    if (!empty($_POST['client_id'])) {
      update_post_meta($post_id, '_flp_client_id', intval($_POST['client_id']));
    }
    }

    // Concurrency guard — #14: serialize concurrent saves with a MySQL advisory
    // lock so two requests arriving within the same millisecond cannot both pass
    // the stale-timestamp check and overwrite each other.
    if (!$is_new) {
        global $wpdb;
        $lock_name = 'lhp_record_' . $post_id;
        $locked = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lock_name));
        if (!$locked) {
            wp_send_json_error('The record is currently being saved by another user. Please wait a moment and try again.');
        }
        // Release the lock on every exit, including the many validation errors below that end
        // the request early. Releasing twice is harmless.
        register_shutdown_function(function () use ($wpdb, $lock_name) {
            $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lock_name));
        });
        // Re-read timestamp inside the lock so the check is atomic with the write.
        if (isset($_POST['client_updated_at'])) {
            $client_ts = intval($_POST['client_updated_at']);
            $server_ts = (int) get_post_meta($post_id, '_flp_updated_at', true);
            if ($server_ts && $client_ts && $client_ts < $server_ts) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lock_name));
                wp_send_json_error('This record was updated by another user. Please refresh the page to see the latest changes before saving.');
            }
        }
    }

    // Pre-decode and validate subject before the save loop
    $decoded_sections = [];
    if (isset($_POST['subject'])) {
    $subj = json_decode(stripslashes($_POST['subject']), true);
    if (empty($subj['relationship_to_owner']))
      wp_send_json_error('Please select your relationship.');
    if (empty(trim($subj['full_name'] ?? '')))
      wp_send_json_error('Full legal name is required.');
    $subj_email = trim($subj['email'] ?? '');
    if ($subj_email && !is_email($subj_email))
      wp_send_json_error('Invalid email format for subject.');
    $decoded_sections['subject'] = $subj;
    }

    // Load pre-save data BEFORE any update_post_meta runs
    $pre_save_access   = get_post_meta($post_id, '_flp_access_people', true) ?: [];
    $pre_save_children = get_post_meta($post_id, '_flp_children', true) ?: [];

    // Build email lookup from beneficiaries to backfill missing emails in access_people
    $child_email_preload = [];
    foreach ($pre_save_children as $c) {
    $cn = strtolower(trim($c['full_name'] ?? ''));
    $ce = strtolower(trim($c['email'] ?? ''));
    if ($cn && $ce && is_email($ce)) $child_email_preload[$cn] = $ce;
    }

    $pre_save_map = [];
    foreach ($pre_save_access as &$ep) {
    $ep_email = strtolower(trim($ep['email'] ?? ''));
    if (!$ep_email) {
        $ep_name = strtolower(trim($ep['full_name'] ?? ''));
        if ($ep_name && isset($child_email_preload[$ep_name]))
            $ep['email'] = $ep_email = $child_email_preload[$ep_name];
    }
    if ($ep_email) $pre_save_map[$ep_email] = $ep;
    }
    unset($ep);
    $pre_save_child_map = []; // keyed by lowercased email
    foreach ($pre_save_children as $c) {
    $ce = strtolower(trim($c['email'] ?? ''));
    if ($ce) $pre_save_child_map[$ce] = $c;
    }

    // JSON sections — reuse already-decoded values to avoid double json_decode
    $json_sections = [
    'subject', 'children', 'access_people', 'personal_items',
    'burial', 'bank_accounts', 'life_insurance', 'letters', 'docs', 'owner2', 'unlock_person'
    ];
    foreach ($json_sections as $sec) {
    if (!isset($_POST[$sec])) continue;
    $val = $decoded_sections[$sec] ?? json_decode(wp_unslash($_POST[$sec]), true);
    if ($val !== null) {
      // Length limits: short fields 200 characters, free-text fields 5000
      if (!in_array($sec, ['docs', 'letters', 'burial'], true) && is_array($val)) {
        $long_ok = ['notes', 'content', 'message'];
        $walk = function ($node, $key = '') use (&$walk, $long_ok) {
          if (is_array($node)) { foreach ($node as $k => $v) { $walk($v, is_string($k) ? $k : $key); } return; }
          if (!is_string($node)) return;
          $max = in_array($key, $long_ok, true) ? 5000 : 200;
          if ($key === 'files') return;
          if (mb_strlen($node) > $max) wp_send_json_error('One of the entries is too long. Short fields can have up to 200 characters and notes up to 5000.');
        };
        $walk($val);
      }
      // Validate emails in children and access_people
      if (in_array($sec, ['children', 'access_people']) && is_array($val)) {
        foreach ($val as $row) {
          $row_email = trim($row['email'] ?? '');
          if ($row_email && $row_email !== '__optout__' && !is_email($row_email)) {
            $sec_label = $sec === 'children' ? 'Beneficiaries' : str_replace('_', ' ', $sec);
            wp_send_json_error('Invalid email in ' . $sec_label . '.');
          }
        }
      }
      // Validate bank accounts
      if ($sec === 'bank_accounts' && is_array($val)) {
        foreach ($val as $i => &$row) {
          $inst  = trim($row['institution'] ?? '');
          $type  = trim($row['account_type'] ?? '');
          $other = trim($row['account_type_other'] ?? '');
          $lf    = trim($row['last_four'] ?? '');
          $owner = trim($row['owner'] ?? '');
          $hasData = $inst !== '' || $type !== '' || $lf !== '' || $owner !== '';
          if (!$hasData) continue;
          if (!preg_match("/^(?=.*[A-Za-z])[A-Za-z0-9 .,&'\-]{1,60}$/", $inst))
            wp_send_json_error('Bank Name must have 1 to 60 characters, include a letter, and use only letters, numbers, spaces and . , & \' - for row ' . ($i + 1) . '.');
          if ($type === '')
            wp_send_json_error('Account Type is required for row ' . ($i + 1) . '.');
          if ($type === 'Other' && $other === '')
            wp_send_json_error('Please specify the account type for row ' . ($i + 1) . '.');
          if ($type === 'Other' && $other !== '')
            $row['account_type'] = $other;
          unset($row['account_type_other']);
          if ($lf !== '' && !preg_match('/^\d{4}$/', $lf))
            wp_send_json_error('Last 4 Digits must be exactly 4 numbers (or leave it empty) for row ' . ($i + 1) . '.');
          if ($owner === '')
            wp_send_json_error('Owner is required for row ' . ($i + 1) . '.');
        }
        unset($row);
      }
      // Validate life insurance
      if ($sec === 'life_insurance' && is_array($val)) {
        foreach ($val as $i => $row) {
          $prov  = trim($row['provider'] ?? '');
          $pol   = trim($row['policy'] ?? '');
          $owner = trim($row['owner'] ?? '');
          $hasData = $prov !== '' || $pol !== '' || $owner !== '';
          if (!$hasData) continue;
          if ($prov === '' || strlen($prov) < 2 || !preg_match('/[A-Za-z]/', $prov))
            wp_send_json_error('Provider must include at least 2 characters with at least one letter for row ' . ($i + 1) . '.');
          if ($pol === '' || !preg_match('/[A-Za-z0-9]/', $pol))
            wp_send_json_error('Policy # is required and must contain letters or numbers for row ' . ($i + 1) . '.');
          if ($owner === '')
            wp_send_json_error('Owner is required for row ' . ($i + 1) . '.');
        }
      }
      // Beneficiaries: names must be unique (gifts, messages and access are matched by name)
      if ($sec === 'children' && is_array($val)) {
        $seen_names = [];
        foreach ($val as $row) {
          $nm = strtolower(trim($row['full_name'] ?? ''));
          if ($nm === '') continue;
          if (isset($seen_names[$nm])) wp_send_json_error('Two beneficiaries are both called "' . trim($row['full_name']) . '". Please add something to tell them apart, for example "' . trim($row['full_name']) . ' (Jr)".');
          $seen_names[$nm] = true;
        }
      }
      // Access privileges: one row per person (the same person twice with opposite access is contradictory)
      if ($sec === 'access_people' && is_array($val)) {
        $seen_ap = [];
        foreach ($val as $row) {
          $nm = strtolower(trim($row['full_name'] ?? ''));
          if ($nm === '') continue;
          if (isset($seen_ap[$nm])) wp_send_json_error('"' . trim($row['full_name']) . '" is already in the list. Each person can have only one access privilege.');
          $seen_ap[$nm] = true;
        }
      }
      // Personal items: each item can have several photos/files; each must be a file uploaded to this record
      if ($sec === 'personal_items' && is_array($val)) {
        foreach ($val as &$row) {
          if (!is_array($row)) continue;
          $in = $row['files'] ?? [];
          if (is_string($in) && trim($in) !== '') {
            $decoded = json_decode($in, true);
            // Never treat an unreadable photo list as "no photos" - that would silently unlink files
            if (!is_array($decoded)) wp_send_json_error('Sorry, the photos for "' . sanitize_text_field($row['description'] ?? 'an item') . '" could not be read. Please reload the page and try again. Nothing was changed.');
            $in = $decoded;
          } elseif (is_string($in)) {
            $in = [];
          }
          if (!$in && !empty($row['file_id'])) $in = [['id' => $row['file_id'], 'name' => $row['file_name'] ?? '', 'type' => $row['file_type'] ?? '']];
          $files = []; $seen = [];
          foreach ((array) $in as $f) {
            $fid = intval(is_array($f) ? ($f['id'] ?? 0) : 0);
            if (!$fid || isset($seen[$fid]) || (int) wp_get_post_parent_id($fid) !== (int) $post_id) continue;
            $seen[$fid] = true;
            $files[] = ['id' => (string) $fid, 'name' => sanitize_text_field($f['name'] ?? ''), 'type' => sanitize_mime_type($f['type'] ?? '')];
          }
          $row['files'] = $files;
          unset($row['file_id'], $row['file_name'], $row['file_type']);
          $has_content = trim($row['description'] ?? '') !== '' || trim($row['recipient'] ?? '') !== '' || trim($row['notes'] ?? '') !== '' || $files;
          // Removing a beneficiary clears their items' recipients on purpose; that save must not be blocked.
          $recips_cleared = !empty($_POST['lhp_recipients_cleared']);
          if ($has_content && (trim($row['description'] ?? '') === '' || (!$recips_cleared && (trim($row['recipient'] ?? '') === '' || trim($row['recipient'] ?? '') === 'Select'))))
            wp_send_json_error('Each Personal Item needs a description and a recipient, including items where you only added photos or notes.');
        }
        unset($row);
      }
      // Validate letters
      if ($sec === 'letters' && is_array($val)) {
        // A Letters file saved with no recipient would be seen by nobody. Checked here, before anything is stored.
        if (isset($_POST['docs']) && empty($_POST['lhp_recipients_cleared'])) {
          $chk_docs = json_decode(wp_unslash($_POST['docs']), true);
          if (is_array($chk_docs)) {
            foreach ($chk_docs as $dd) {
              if (is_array($dd) && ($dd['_section'] ?? '') === 'letters' && trim((string) ($dd['recipient'] ?? '')) === '')
                wp_send_json_error('Please select at least one recipient for each message.');
            }
          }
        }
        foreach ($val as $i => &$row) {
          $recip   = trim($row['recipient'] ?? '');
          $content = trim($row['content'] ?? '');
          $hasData = $recip !== '' || $content !== '';
          if (!$hasData) continue;
          if ($recip === '' && empty($_POST['lhp_recipients_cleared']))
            wp_send_json_error('Please select a recipient for message row ' . ($i + 1) . '.');
          $clean = trim(strip_tags($content));
          if ($clean === '' || strlen($clean) < 3 || !preg_match('/[A-Za-z]/', $clean) ||
              preg_match('/\bOR\b.+\b1=1\b|\'--|\'.*OR|DROP\b|UNION\b|<script|onerror=|onclick=/i', $clean))
            wp_send_json_error('Message must be at least 3 characters, include at least one letter, and must not contain HTML or SQL injection patterns for row ' . ($i + 1) . '.');
          $row['content'] = $clean;
        }
        unset($row);
      }
      // Row ids tie each file to the Letters row it was added to: keep them to a safe short format
      if (in_array($sec, ['letters', 'docs'], true) && is_array($val)) {
        foreach ($val as &$rr) {
          if (is_array($rr) && isset($rr['row'])) $rr['row'] = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $rr['row']), 0, 40);
        }
        unset($rr);
      }
      if ($sec === 'unlock_person' && is_array($val)) {
        $kh_email = strtolower(trim($val['email'] ?? ''));
        $kh_phone = trim($val['phone'] ?? '');
        if ($kh_phone !== '' && !preg_match('/^[0-9+().\s-]{7,20}$/', $kh_phone) || ($kh_phone !== '' && strlen(preg_replace('/\D/', '', $kh_phone)) < 7))
          wp_send_json_error('Please enter a valid phone number for the Keyholder (digits, spaces, + ( ) - only).');
        if ($kh_email !== '' && !is_email($kh_email)) wp_send_json_error('Please enter a valid email address for the Keyholder.');
        foreach (['_flp_owner_id', '_flp_owner2_id'] as $ok) {
          $ou = get_userdata((int) get_post_meta($post_id, $ok, true));
          if ($kh_email !== '' && $ou && strtolower($ou->user_email) === $kh_email)
            wp_send_json_error('The Keyholder must be someone other than the owners of this Family Lighthouse.');
        }
        $val = [
          'type'  => ($val['type'] ?? '') === 'custom' ? 'custom' : 'beneficiary',
          'name'  => sanitize_text_field($val['name'] ?? ''),
          'email' => $kh_email,
          'role'  => sanitize_text_field($val['role'] ?? ''),
          'phone' => sanitize_text_field($val['phone'] ?? ''),
        ];
      }
      update_post_meta($post_id, "_flp_{$sec}", $val);
      // #19 — when beneficiaries saved, clear personal_items recipients no longer in the list
      if ($sec === 'children' && is_array($val)) {
        $valid_names = array_map(function($c){ return trim($c['full_name'] ?? ''); }, $val);
        $valid_names = array_filter($valid_names);
        $items = get_post_meta($post_id, '_flp_personal_items', true) ?: [];
        $updated = false;
        foreach ($items as &$item) {
          $r = trim($item['recipient'] ?? '');
          if ($r && !in_array('Everyone', [$r]) && !in_array($r, $valid_names)) {
            $item['recipient'] = '';
            $updated = true;
          }
        }
        unset($item);
        if ($updated) update_post_meta($post_id, '_flp_personal_items', $items);

        // Clear unlock_person if it references a now-deleted beneficiary.
        $unlock = get_post_meta($post_id, '_flp_unlock_person', true) ?: [];
        if (
            !empty($unlock['type']) && $unlock['type'] === 'beneficiary' &&
            !empty($unlock['name']) && !in_array(trim($unlock['name']), $valid_names)
        ) {
            update_post_meta($post_id, '_flp_unlock_person', []);
        }

        // Send emails for added / removed beneficiaries
        $send_beneficiary_emails = false; // email is the only way to deliver the account's temp password
        LH_Email::send_beneficiary_change_emails($val, $post_id, $pre_save_child_map, $send_beneficiary_emails);
      }
      if ($sec === 'access_people' && is_array($val)) {
        // Build a name→prev map as fallback (access rows only POST full_name+privilege, no email)
        $pre_save_name_map = [];
        foreach ($pre_save_map as $pe => $pd) {
          $n = strtolower(trim($pd['full_name'] ?? ''));
          if ($n) $pre_save_name_map[$n] = $pd;
        }

        // Build name→email lookup from saved beneficiaries so new access rows can get an email address
        $child_email_map = [];
        $saved_children  = get_post_meta($post_id, '_flp_children', true) ?: [];
        foreach ($saved_children as $child) {
          $cn = strtolower(trim($child['full_name'] ?? ''));
          $ce = strtolower(trim($child['email'] ?? ''));
          if ($cn && $ce && is_email($ce)) $child_email_map[$cn] = $ce;
        }

        // Merge pre-save fields (id, user_id, status, email_sent, email) into incoming rows
        foreach ($val as &$row) {
          $row_email = strtolower(trim($row['email'] ?? ''));
          $row_name  = strtolower(trim($row['full_name'] ?? ''));
          // Match by email first, fall back to full_name
          $prev = ($row_email ? ($pre_save_map[$row_email] ?? null) : null)
               ?? ($row_name  ? ($pre_save_name_map[$row_name] ?? null) : null);
          if ($prev) {
            $row['id']      = $row['id'] ?: ($prev['id'] ?? uniqid('ap_'));
            $row['user_id'] = $row['user_id'] ?: ($prev['user_id'] ?? 0);
            // Always carry email forward — access rows don't POST email field
            if (empty($row['email'])) $row['email'] = $prev['email'] ?? '';
            // Someone who had no access and is now given access gets the "granted" email again
            if (!empty($prev['email_sent']) && ($prev['privilege'] ?? '') !== 'no_access') {
              $row['email_sent'] = true;
            }
          } else {
            if (empty($row['id'])) $row['id'] = uniqid('ap_');
          }
          // Derive status from privilege — always recalculate so privilege changes take effect immediately
          $priv     = $row['privilege'] ?? 'view_after_death';
          $old_priv = $prev ? ($prev['privilege'] ?? '') : '';
          if ($priv === 'no_access') {
            $row['status'] = 'no_access';
          } elseif ($priv === 'view_after_death') {
            $prev_status = $prev ? ($prev['status'] ?? 'pending') : 'pending';
            // Only preserve active/approved status when the user was ALREADY on view_after_death
            // and the EP had previously verified their death certificate.
            // Any downgrade from a higher privilege (view_anytime/unlock_all) must reset to pending
            // so they are forced back through the death certificate verification flow.
            $was_same_pathway = in_array($old_priv, ['view_after_death', '']);
            $row['status'] = LH_Keyholder::is_unlocked($post_id) ? 'active'
              : (($was_same_pathway && in_array($prev_status, ['active', 'approved'])) ? $prev_status : 'pending');
          } else {
            // view_anytime or unlock_all — immediately active, no death certificate needed
            $row['status'] = 'active';
          }
          // Last resort: pull email from beneficiaries list if still missing
          if (empty($row['email']) && $row_name && isset($child_email_map[$row_name])) {
            $row['email'] = $child_email_map[$row_name];
          }
        }
        unset($row);
        update_post_meta($post_id, "_flp_{$sec}", $val);
        LH_Email::send_delegate_emails($val, $post_id, $pre_save_map);
        LH_Email::send_access_change_emails($val, $post_id, $pre_save_map);
      }
    }
    }

    // Keyholder: email a new key when the keyholder is new or was changed
    LH_Keyholder::sync($post_id);

    // Scalar fields
    if (isset($_POST['access_grant']))
    update_post_meta($post_id, '_flp_access_grant', sanitize_text_field($_POST['access_grant']));
    if (isset($_POST['social_media']))
    update_post_meta($post_id, '_flp_social_media', sanitize_textarea_field($_POST['social_media']));
    // Optional passwords box: kept exactly as typed (no tag stripping, so symbols like < > survive);
    // it is always escaped when shown
    if (isset($_POST['social_media_passwords'])) {
    $pw = wp_check_invalid_utf8(str_replace("\0", '', wp_unslash($_POST['social_media_passwords'])));
    update_post_meta($post_id, '_flp_social_media_passwords', wp_slash(self::pw_encrypt(mb_substr($pw, 0, 10000))));
    }
    if (isset($_POST['additional_wishes']))
    update_post_meta($post_id, '_flp_additional_wishes', sanitize_textarea_field($_POST['additional_wishes']));

    // Update title: from explicit title param OR from subject name
    $new_title = sanitize_text_field($_POST['record_title'] ?? '');
    if (!$new_title) {
    $subject = get_post_meta($post_id, '_flp_subject', true);
    $new_title = is_array($subject) && !empty($subject['full_name'])
      ? sanitize_text_field($subject['full_name']) . "'s Family Lighthouse"
      : '';
    }
    if ($new_title) {
    wp_update_post(['ID' => $post_id, 'post_title' => $new_title]);
    }

    // Recalculate completion
    $pct = self::calc_completion($post_id);
    update_post_meta($post_id, '_flp_completion', $pct);
    update_post_meta($post_id, '_flp_status', $pct >= 100 ? 'complete' : 'draft');
    $now = time();
    update_post_meta($post_id, '_flp_updated_at', $now);

    // Release the advisory lock acquired above (no-op for new records where lock was never taken).
    if (!$is_new) {
        $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", 'lhp_record_' . $post_id));
    }

    wp_send_json_success(['record_id' => $post_id, 'completion' => $pct, 'updated_at' => $now]);
    }

    /* ── DELETE RECORD ─────────────────────────────────── */
    static function lhp_delete_record()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');
    self::purge_record($post_id);
    wp_send_json_success('Record deleted.');
    }

    /* Permanently delete a record and every file uploaded to it. */
    static function purge_record($post_id)
    {
    $attachments = get_posts([
    'post_type' => 'attachment',
    'post_parent' => $post_id,
    'post_status' => 'any',
    'posts_per_page' => -1,
    'fields' => 'ids',
    ]);
    foreach ($attachments as $att_id) {
    wp_delete_attachment($att_id, true);
    }
    wp_delete_post($post_id, true);
    }

    /* ── HELPERS ───────────────────────────────────────── */
    static function calc_completion($post_id)
    {
    $weights = [
    '_flp_subject' => 20,
    '_flp_children' => 15,
    '_flp_access_people' => 10,
    '_flp_access_grant' => 5,
    '_flp_personal_items' => 10,
    '_flp_burial' => 10,
    '_flp_bank_accounts' => 10,
    '_flp_life_insurance' => 5,
    '_flp_letters' => 10,
    '_flp_delegated_users' => 5,
    ];
    $total = 0;
    foreach ($weights as $key => $w) {
    $val = get_post_meta($post_id, $key, true);
    if (empty($val)) continue;
    // For array-based sections, require at least one row with a non-empty required field
    if (is_array($val)) {
      $has_content = false;
      foreach ($val as $row) {
        if (is_array($row) && array_filter(array_values($row))) { $has_content = true; break; }
      }
      if (!$has_content) continue;
    }
    $total += $w;
    }
    return min(100, $total);
    }

    /* ── NOTES: SAVE NOTE ON RECORD ─────────────────────── */
    static function lhp_save_note()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $text = sanitize_textarea_field($_POST['note'] ?? '');
    if (!$text)
    wp_send_json_error('Note cannot be empty.');

    $user = wp_get_current_user();
    $notes = get_post_meta($post_id, '_flp_notes', true) ?: [];
    $notes[] = [
    'id' => uniqid(),
    'author' => $user->display_name,
    'role' => LH_Auth::current_role(),
    'text' => $text,
    'date' => wp_date('M j, Y g:i a'),
    'ts' => time(),
    ];
    update_post_meta($post_id, '_flp_notes', $notes);
    LH_Admin::log_activity('note_added', "Note added to record #{$post_id}.", $post_id);
    wp_send_json_success($notes);
    }

    /* ── NOTES: GET NOTES ───────────────────────────────── */
    static function lhp_get_notes()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::verify_record_access($post_id))
    wp_send_json_error('Access denied.');
    $notes = get_post_meta($post_id, '_flp_notes', true) ?: [];
    wp_send_json_success(array_reverse($notes));
    }

    /* ── PERSONAL ITEM PHOTO UPLOAD ─────────────────────── */
    static function lhp_upload_item_photo()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
        wp_send_json_error('Access denied.');
    if (empty($_FILES['photo']))
        wp_send_json_error('No file received.');
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $mime = $_FILES['photo']['type'] ?? '';
    if (!in_array($mime, $allowed_types))
        wp_send_json_error('Only image files (JPG, PNG, GIF, WebP) are allowed.');
    if ($_FILES['photo']['size'] > 5 * 1024 * 1024)
        wp_send_json_error('Image must be under 5 MB.');
    $_FILES['file'] = $_FILES['photo'];
    $att_id = LH_Files::handle_upload('file', $post_id);
    if (is_wp_error($att_id))
        wp_send_json_error($att_id->get_error_message());
    wp_send_json_success([
        'photo_id'  => $att_id,
        'photo_url' => LH_Files::download_url($att_id, $post_id),
    ]);
    }

    static function lhp_delete_item_photo()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    $att_id  = intval($_POST['photo_id']  ?? 0);
    if (!$post_id || !$att_id || !LH_Auth::can_edit_record($post_id))
        wp_send_json_error('Access denied.');
    wp_delete_attachment($att_id, true);
    wp_send_json_success();
    }

    /* ── FILE DOWNLOAD PROXY ────────────────────────────── */
    static function lhp_download_file()
    {
    LH_Ajax::verify();
    $att_id  = intval($_GET['attachment_id'] ?? 0);
    $post_id = intval($_GET['record_id'] ?? 0);
    if (!$att_id || !$post_id || !LH_Auth::verify_record_access($post_id))
        wp_send_json_error('Access denied.');

    $file_path = get_attached_file($att_id);
    if (!$file_path || !file_exists($file_path))
        wp_send_json_error('File not found.');

    // Confirm the attachment belongs to this exact record (prevents IDOR).
    $att_post = get_post($att_id);
    if (!$att_post || (int) $att_post->post_parent !== $post_id)
        wp_send_json_error('Access denied.');
    if (!LH_Viewer::can_download($post_id, $att_id, get_current_user_id()))
        wp_send_json_error('Access denied.');

    $raw_name  = isset($_GET['filename']) && $_GET['filename'] !== '' ? $_GET['filename'] : basename($file_path);
    $filename  = sanitize_file_name($raw_name);
    $mime_type = mime_content_type($file_path) ?: 'application/octet-stream';

    // Clear any buffered output from WP/plugins before streaming the file.
    while (ob_get_level()) ob_end_clean();

    nocache_headers();
    header('Content-Type: ' . $mime_type);
    // "View" opens safe file types in the browser; everything else (Word, Excel, ZIP, HTML...) is always a download.
    $viewable = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf', 'video/mp4', 'video/webm', 'video/quicktime', 'text/plain'];
    $inline   = !empty($_GET['inline']) && in_array($mime_type, $viewable, true);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($file_path));
    header('X-Content-Type-Options: nosniff');
    readfile($file_path);
    exit;
    }

    /* One-time: encrypt passwords that were saved in plain text before encryption existed. */
    static function migrate_passwords()
    {
    if (get_option('lhp_pw_encrypted_v1')) return;
    global $wpdb;
    $rows = $wpdb->get_results("SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_flp_social_media_passwords' AND meta_value <> '' AND meta_value NOT LIKE 'enc1:%'");
    foreach ($rows as $r) {
        $wpdb->update($wpdb->postmeta, ['meta_value' => self::pw_encrypt($r->meta_value)], ['meta_id' => $r->meta_id]);
    }
    wp_cache_flush();
    update_option('lhp_pw_encrypted_v1', 1, false);
    }

    /* ── Stored passwords: encrypted at rest (AES-256-GCM, key derived from the site's secret salts) ── */
    private static function pw_key()
    {
    return hash('sha256', wp_salt('auth') . '|lhp-passwords', true);
    }

    static function pw_encrypt($plain)
    {
    $plain = (string) $plain;
    if ($plain === '' || !function_exists('openssl_encrypt')) return $plain;
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($plain, 'aes-256-gcm', self::pw_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) return $plain;
    return 'enc1:' . base64_encode($iv . $tag . $ct);
    }

    /* Values saved before encryption existed (no prefix) are returned as they are and encrypted on the next save. */
    static function pw_decrypt($stored)
    {
    $stored = (string) $stored;
    if (strpos($stored, 'enc1:') !== 0) return $stored;
    $raw = base64_decode(substr($stored, 5), true);
    if ($raw === false || strlen($raw) < 29) return '';
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::pw_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
    }

    /* ── FILE UPLOAD ────────────────────────────────────── */
    static function lhp_upload_file()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    if (empty($_FILES['file']))
    wp_send_json_error('No file received.');

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $allowed_mime = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'txt'  => 'text/plain',
    'mp4'  => 'video/mp4',
    'mov'  => 'video/quicktime',
    'avi'  => 'video/x-msvideo',
    'webm' => 'video/webm',
    'zip'  => 'application/zip',
    ];
    $file_info = wp_check_filetype_and_ext($_FILES['file']['tmp_name'], $_FILES['file']['name'], $allowed_mime);
    if (!$file_info['type'])
    wp_send_json_error('File type not allowed. Allowed: images, PDF, Word, Excel, PowerPoint, video (MP4/MOV/AVI/WebM), TXT, ZIP.');

    if ($_FILES['file']['size'] > 10 * 1024 * 1024)
    wp_send_json_error('File too large. Maximum size is 10MB.');

    // #21 — validate file integrity (header, trailer and structure), not just the first bytes
    $tmp = $_FILES['file']['tmp_name'];
    $ext = $file_info['ext'];
    $bad = false;
    if ($ext === 'pdf') {
        $size = filesize($tmp);
        $head = (string) file_get_contents($tmp, false, null, 0, 1024);
        $tail = $size > 2048 ? (string) file_get_contents($tmp, false, null, $size - 2048) : (string) file_get_contents($tmp);
        if (strpos($head, '%PDF-') !== 0 || strpos($tail, '%%EOF') === false || strpos((string) file_get_contents($tmp), ' obj') === false)
            $bad = true;
    } elseif (in_array($ext, ['docx', 'xlsx', 'pptx', 'zip'], true) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true || $zip->numFiles < 1) $bad = true;
        else $zip->close();
    } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        if (@getimagesize($tmp) === false) $bad = true;
    }
    if ($bad)
        wp_send_json_error('The file appears to be corrupted or unreadable. Please check the file and try again.');

    // Private folder, no thumbnails — served only through lhp_download_file.
    $attachment_id = LH_Files::handle_upload('file', $post_id);
    if (is_wp_error($attachment_id))
    wp_send_json_error($attachment_id->get_error_message());

    $docs = get_post_meta($post_id, '_flp_docs', true) ?: [];
    $docs[] = [
    'id' => $attachment_id,
    'name' => sanitize_text_field($_FILES['file']['name']),
    'type' => $_FILES['file']['type'],
    'size' => size_format($_FILES['file']['size']),
    'uploaded' => wp_date('M j, Y'),
    'uploader' => wp_get_current_user()->display_name,
    '_section' => sanitize_key($_POST['section'] ?? 'documents'),
    ];
    update_post_meta($post_id, '_flp_docs', $docs);
    LH_Admin::log_activity('file_uploaded', "File uploaded to record #{$post_id}.", $post_id);
    wp_send_json_success(['docs' => LH_Files::docs_with_urls($docs, $post_id), 'attachment_id' => $attachment_id]);
    }

    /* ── FILE DELETE ────────────────────────────────────── */
    static function lhp_delete_file()
    {
    LH_Ajax::verify();
    $post_id = intval($_POST['record_id'] ?? 0);
    $att_id = intval($_POST['attachment_id'] ?? 0);
    if (!$post_id || !LH_Auth::can_edit_record($post_id))
    wp_send_json_error('Access denied.');

    $docs = get_post_meta($post_id, '_flp_docs', true) ?: [];
    $docs = array_filter($docs, function ($d) use ($att_id) {
    return (int) $d['id'] !== $att_id;
    });
    $docs = array_values($docs);
    update_post_meta($post_id, '_flp_docs', $docs);
    wp_delete_attachment($att_id, true);
    wp_send_json_success(LH_Files::docs_with_urls($docs, $post_id));
    }

    /* ── MULTIPLE RECORDS — parent creates additional records ── */
    static function lhp_get_my_records()
    {
    LH_Ajax::verify();
    $uid = get_current_user_id();
    $role = LH_Auth::current_role();
    // Parents get records where they are owner
    // Planners get records they manage (already have lhp_get_records)
    if (!in_array($role, ['lighthouse_parent', 'lighthouse_planner', 'administrator', 'lhp_super_admin']))
    wp_send_json_error('Access denied.');

    if ($role === 'lighthouse_parent') {
    $meta_query = [
      'relation' => 'OR',
      ['key' => '_flp_owner_id',  'value' => $uid],
      ['key' => '_flp_owner2_id', 'value' => $uid],
    ];
    } else {
    $meta_key   = $role === 'lighthouse_planner' ? '_flp_planner_id' : '_flp_owner_id';
    $meta_query = [['key' => $meta_key, 'value' => $uid]];
    }
    $records = get_posts([
    'post_type' => 'lh_record',
    'posts_per_page' => -1,
    'orderby' => 'date',
    'order' => 'DESC',
    'meta_query' => $meta_query,
    ]);
    $data = [];
    foreach ($records as $r) {
    $subject = get_post_meta($r->ID, '_flp_subject', true) ?: [];
    $data[] = [
      'id' => $r->ID,
      'title' => self::clean_title($r->ID),
      'subject_name' => is_array($subject) ? ($subject['full_name'] ?? '') : '',
      'subject_dob' => is_array($subject) ? ($subject['dob'] ?? '') : '',
      'status' => get_post_meta($r->ID, '_flp_status', true) ?: 'draft',
      'completion' => (int) get_post_meta($r->ID, '_flp_completion', true),
      'created' => get_the_date('M j, Y', $r->ID),
    ];
    }
    wp_send_json_success($data);
    }
}
