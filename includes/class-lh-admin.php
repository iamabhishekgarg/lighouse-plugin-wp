<?php
class LH_Admin
{
    /* ── SUPER ADMIN: GET ALL USERS ────────────────────── */
    static function lhp_admin_get_users()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'lighthouse_law_firm', 'administrator']))
    wp_send_json_error('Access denied.');

    $roles = isset($_POST['role']) && $_POST['role'] ? [sanitize_key($_POST['role'])] : ['lighthouse_planner', 'lighthouse_parent', 'lighthouse_law_firm'];
    $search = sanitize_text_field($_POST['search'] ?? '');

    $args = ['role__in' => $roles, 'number' => 200, 'orderby' => 'registered', 'order' => 'DESC'];
    if ($search)
    $args['search'] = '*' . $search . '*';

    $users = get_users($args);
    $data = [];
    foreach ($users as $u) {
    $role = LH_Auth::current_role($u);
    $record_count = 0;
    if ($role === 'lighthouse_planner') {
      $record_count = count(get_posts([
        'post_type' => 'lh_record',
        'posts_per_page' => -1,
        'meta_query' => [['key' => '_flp_planner_id', 'value' => $u->ID]]
      ]));
    } elseif ($role === 'lighthouse_parent') {
      $record_count = get_user_meta($u->ID, '_flp_record_id', true) ? 1 : 0;
    }
    $data[] = [
      'id' => $u->ID,
      'name' => $u->display_name,
      'email' => $u->user_email,
      'role' => $role,
      'role_label' => self::role_label($role),
      'firm' => get_user_meta($u->ID, '_flp_firm_name', true),
      'phone' => get_user_meta($u->ID, '_flp_phone', true),
      'registered' => wp_date('M j, Y', strtotime($u->user_registered)),
      'record_count' => $record_count,
      'status' => get_user_meta($u->ID, '_flp_status', true) ?: 'active',
    ];
    }
    wp_send_json_success($data);
    }

    /* ── SUPER ADMIN: GET ALL RECORDS ──────────────────── */
    static function lhp_admin_get_records()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'lighthouse_law_firm', 'administrator']))
    wp_send_json_error('Access denied.');

    $records = get_posts(['post_type' => 'lh_record', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    $data = [];
    foreach ($records as $r) {
    $subject = get_post_meta($r->ID, '_flp_subject', true);
    $planner_id = (int) get_post_meta($r->ID, '_flp_planner_id', true);
    $owner_id = (int) get_post_meta($r->ID, '_flp_owner_id', true);
    $planner = $planner_id ? get_userdata($planner_id) : null;
    $owner = $owner_id ? get_userdata($owner_id) : null;
    $data[] = [
      'id' => $r->ID,
      'title' => LH_Record::clean_title($r->ID),
      'subject_name' => is_array($subject) ? ($subject['full_name'] ?? '') : '',
      'subject_dob' => is_array($subject) ? ($subject['dob'] ?? '') : '',
      'status' => get_post_meta($r->ID, '_flp_status', true) ?: 'draft',
      'completion' => (int) get_post_meta($r->ID, '_flp_completion', true),
      'created' => get_the_date('M j, Y', $r->ID),
      'planner_name' => $planner ? $planner->display_name : '—',
      'owner_name' => $owner ? $owner->display_name : '—',
      'owner_email' => $owner ? $owner->user_email : '—',
    ];
    }
    wp_send_json_success($data);
    }

    /* ── SUPER ADMIN: CREATE USER ──────────────────────── */
    static function lhp_admin_create_user()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');

    $role = sanitize_key($_POST['role'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $name = sanitize_text_field($_POST['name'] ?? '');
    $valid_roles = ['lighthouse_planner', 'lighthouse_parent', 'lighthouse_law_firm', 'lhp_super_admin'];

    if (!in_array($role, $valid_roles))
    wp_send_json_error('Invalid role.');
    if (!is_email($email))
    wp_send_json_error('Invalid email address.');
    if (email_exists($email))
    wp_send_json_error('Email already exists.');

    $pass = wp_generate_password(12, false);
    $uid = wp_insert_user(['user_login' => $email, 'user_email' => $email, 'user_pass' => $pass, 'display_name' => $name, 'role' => $role]);
    if (is_wp_error($uid))
    wp_send_json_error($uid->get_error_message());

    if (isset($_POST['firm_name']))
    update_user_meta($uid, '_flp_firm_name', sanitize_text_field($_POST['firm_name']));
    if (isset($_POST['phone']))
    update_user_meta($uid, '_flp_phone', sanitize_text_field($_POST['phone']));

    // If parent: auto-create draft record
    if ($role === 'lighthouse_parent') {
    $record_id = wp_insert_post(['post_type' => 'lh_record', 'post_title' => $name . "'s Family Lighthouse", 'post_status' => 'publish', 'post_author' => $uid]);
    update_post_meta($record_id, '_flp_owner_id', $uid);
    update_post_meta($record_id, '_flp_status', 'draft');
    update_post_meta($record_id, '_flp_completion', 0);
    update_user_meta($uid, '_flp_record_id', $record_id);
    }

    // Send welcome email
    $login_url = lhp_page_url('login');
    wp_mail($email, 'Your Family Lighthouse Account', "Hello {$name},\r\n\r\nYour account has been created.\r\n\r\nLogin: {$login_url}\r\nEmail: {$email}\r\n\r\n" . LH_Email::set_password_text($uid) . "\r\n— Family Lighthouse");

    self::log_activity('user_created', "User {$name} ({$role}) created.", 0, $uid);
    wp_send_json_success(['user_id' => $uid, 'temp_pass' => $pass]);
    }

    /* ── SUPER ADMIN: DELETE USER ──────────────────────── */
    static function lhp_admin_delete_user()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');
    $uid = intval($_POST['user_id'] ?? 0);
    if (!$uid)
    wp_send_json_error('Invalid user.');
    if ($uid === get_current_user_id())
    wp_send_json_error('You cannot delete your own account here.');
    $target = get_userdata($uid);
    if (!$target)
    wp_send_json_error('User not found.');
    require_once ABSPATH . 'wp-admin/includes/user.php';
    // Same clean-up as an owner deleting their own account: hand a household to its co-owner,
    // purge it (with its private files) when there is none, and never delete other people's
    // records just because this user authored them.
    $detached = LH_Profile::detach_user_from_records($uid, $target->display_name);
    wp_delete_user($uid, get_current_user_id());
    // A co-owner who inherits a household is told, exactly as when an owner deletes themselves
    LH_Profile::notify_handed_over($detached['handed_over'], $target->display_name, true);
    self::log_activity('user_deleted', "User {$target->display_name} (ID {$uid}) deleted.");
    wp_send_json_success('User deleted.');
    }

    /* ── SUPER ADMIN: TOGGLE USER STATUS ───────────────── */
    static function lhp_admin_toggle_user()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'administrator']))
    wp_send_json_error('Access denied.');
    $uid = intval($_POST['user_id'] ?? 0);
    if (!$uid) wp_send_json_error('Invalid user ID.');
    $status = sanitize_key($_POST['status'] ?? 'active');
    if (!in_array($status, ['active', 'suspended', 'disabled']))
    wp_send_json_error('Invalid status value.');
    update_user_meta($uid, '_flp_status', $status);
    self::log_activity('user_status', "User ID {$uid} set to {$status}.");
    wp_send_json_success("User status updated to {$status}.");
    }

    /* ── SUPER ADMIN: PLATFORM STATS ───────────────────── */
    static function lhp_admin_stats()
    {
    LH_Ajax::verify();
    if (!in_array(LH_Auth::current_role(), ['lhp_super_admin', 'lighthouse_law_firm', 'administrator']))
    wp_send_json_error('Access denied.');

    $total_records = wp_count_posts('lh_record')->publish;
    $total_planners = count(get_users(['role' => 'lighthouse_planner', 'count_total' => true, 'fields' => 'ID']));
    $total_parents = count(get_users(['role' => 'lighthouse_parent', 'count_total' => true, 'fields' => 'ID']));
    $total_firms = count(get_users(['role' => 'lighthouse_law_firm', 'count_total' => true, 'fields' => 'ID']));

    $records = get_posts(['post_type' => 'lh_record', 'posts_per_page' => -1, 'fields' => 'ids']);
    $complete = 0;
    $avg = 0;
    foreach ($records as $rid) {
    $s = get_post_meta($rid, '_flp_status', true);
    $c = (int) get_post_meta($rid, '_flp_completion', true);
    if ($s === 'complete')
      $complete++;
    $avg += $c;
    }
    $avg_completion = count($records) ? round($avg / count($records)) : 0;

    wp_send_json_success([
    'total_records' => $total_records,
    'complete_records' => $complete,
    'draft_records' => $total_records - $complete,
    'total_planners' => $total_planners,
    'total_parents' => $total_parents,
    'total_firms' => $total_firms,
    'avg_completion' => $avg_completion,
    'activity_log' => self::get_activity_log(intval($_POST['activity_limit'] ?? 10)),
    ]);
    }

    /* ── ACTIVITY LOG HELPERS ───────────────────────────── */
    static function log_activity($type, $message, $record_id = 0, $target_user = 0)
    {
    $log = get_option('_flp_activity_log', []);
    $log[] = [
    'type' => $type,
    'message' => $message,
    'record_id' => $record_id,
    'target_user' => $target_user,
    'actor_id' => get_current_user_id(),
    'actor_name' => is_user_logged_in() ? wp_get_current_user()->display_name : 'System',
    'timestamp' => time(),
    'date' => wp_date('M j, Y g:i a'),
    ];
    // Keep last 500 entries
    if (count($log) > 500)
    $log = array_slice($log, -500);
    update_option('_flp_activity_log', $log);
    }

    static function get_activity_log($limit = 50)
    {
    $log = get_option('_flp_activity_log', []);
    return array_slice(array_reverse($log), 0, $limit);
    }

    static function role_label($role)
    {
    $map = [
    'lhp_super_admin' => 'Super Admin',
    'lighthouse_law_firm' => 'Law Firm',
    'lighthouse_planner' => 'Estate Planner',
    'lighthouse_parent' => 'Parent / Family',
    'administrator' => 'Administrator',
    ];
    return $map[$role] ?? ucfirst($role);
    }
}
