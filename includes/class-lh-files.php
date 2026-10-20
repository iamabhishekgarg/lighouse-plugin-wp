<?php
/**
 * LH_Files — private storage for owner uploads (documents, photos, letters, death certificates).
 *
 * Files live in uploads/lhp-private-<random>/YYYY/MM. The folder has a deny-all .htaccess
 * (Apache/LiteSpeed) and an unguessable name (nginx, which ignores .htaccess). Browsers only
 * ever see download-handler URLs (LH_Record::lhp_download_file), which check record access.
 */
class LH_Files
{
    const DIR_OPTION  = 'lhp_private_dir';
    const PRIVATE_KEY = '_lhp_private';

    static function init()
    {
    add_filter('wp_get_attachment_url', [__CLASS__, 'filter_attachment_url'], 99, 2);
    add_action('template_redirect', [__CLASS__, 'block_attachment_page'], 1);
    add_filter('rest_prepare_attachment', [__CLASS__, 'filter_rest_attachment'], 99, 2);
    }

    /* Folder name inside uploads, e.g. "lhp-private-Ab12...". Created once and kept. */
    static function dir_name()
    {
    $name = get_option(self::DIR_OPTION);
    if (!$name || !preg_match('/^lhp-private-[A-Za-z0-9]{24}$/', $name)) {
        $name = 'lhp-private-' . wp_generate_password(24, false, false);
        update_option(self::DIR_OPTION, $name, true);
    }
    return $name;
    }

    static function base_path()
    {
    $u = wp_get_upload_dir();
    return trailingslashit($u['basedir']) . self::dir_name();
    }

    /* Create the folder plus its deny files (idempotent). */
    static function ensure_protected($dir = '')
    {
    $base = self::base_path();
    wp_mkdir_p($base);
    $htaccess = $base . '/.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess,
            "# Lighthouse Portal private uploads. Served only through the access-checked download handler.\n" .
            "Options -Indexes\n" .
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
    }
    foreach (array_unique(array_filter([$base, $dir])) as $d) {
        if (is_dir($d) && !file_exists($d . '/index.php')) {
            file_put_contents($d . '/index.php', "<?php\n// Silence is golden.\n");
        }
    }
    }

    /* upload_dir filter used only while saving our own uploads. */
    static function filter_upload_dir($u)
    {
    $sub = '/' . self::dir_name() . $u['subdir'];
    $u['path']   = $u['basedir'] . $sub;
    $u['url']    = $u['baseurl'] . $sub;
    $u['subdir'] = $sub;
    return $u;
    }

    /**
     * media_handle_upload() into the private folder, without thumbnails.
     * Returns the attachment ID or a WP_Error.
     */
    static function handle_upload($file_key, $post_id)
    {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    self::ensure_protected();
    add_filter('upload_dir', [__CLASS__, 'filter_upload_dir'], 99);
    add_filter('intermediate_image_sizes_advanced', '__return_empty_array', 99);
    add_filter('big_image_size_threshold', '__return_false', 99);
    $att_id = media_handle_upload($file_key, $post_id);
    remove_filter('big_image_size_threshold', '__return_false', 99);
    remove_filter('intermediate_image_sizes_advanced', '__return_empty_array', 99);
    remove_filter('upload_dir', [__CLASS__, 'filter_upload_dir'], 99);

    if (is_wp_error($att_id)) return $att_id;
    self::mark_private($att_id);
    $file = get_attached_file($att_id);
    if ($file) self::ensure_protected(dirname($file));
    return $att_id;
    }

    /* Flag the attachment and replace its guid so the private folder name never leaks. */
    static function mark_private($att_id)
    {
    global $wpdb;
    update_post_meta($att_id, self::PRIVATE_KEY, 1);
    $wpdb->update($wpdb->posts, ['guid' => self::base_handler_url($att_id)], ['ID' => $att_id]);
    clean_post_cache($att_id);
    }

    static function is_private($att_id)
    {
    if (!$att_id) return false;
    if (get_post_meta($att_id, self::PRIVATE_KEY, true)) return true;
    $rel = (string) get_post_meta($att_id, '_wp_attached_file', true);
    return strpos($rel, self::dir_name() . '/') === 0;
    }

    static function base_handler_url($att_id)
    {
    return add_query_arg([
        'action'        => 'lhp_download_file',
        'attachment_id' => (int) $att_id,
    ], admin_url('admin-ajax.php'));
    }

    /* Access-checked download URL for the current user (nonce is per user/session). */
    static function download_url($att_id, $record_id = 0, $filename = '')
    {
    if (!$record_id) $record_id = (int) wp_get_post_parent_id($att_id);
    $args = [
        'action'        => 'lhp_download_file',
        'attachment_id' => (int) $att_id,
        'record_id'     => (int) $record_id,
    ];
    if ($filename !== '') $args['filename'] = rawurlencode($filename);
    if (is_user_logged_in()) $args['nonce'] = wp_create_nonce('flp_nonce');
    return add_query_arg($args, admin_url('admin-ajax.php'));
    }

    /* Docs list for the front end: never stored URLs, always handler URLs. */
    static function docs_with_urls($docs, $record_id)
    {
    return array_map(function ($doc) use ($record_id) {
        if (is_array($doc) && !empty($doc['id'])) {
            $doc['url'] = self::download_url((int) $doc['id'], $record_id, $doc['name'] ?? '');
        }
        return $doc;
    }, is_array($docs) ? $docs : []);
    }

    static function filter_attachment_url($url, $att_id)
    {
    return self::is_private($att_id) ? self::download_url($att_id) : $url;
    }

    static function block_attachment_page()
    {
    if (is_attachment() && self::is_private(get_queried_object_id())) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
    }

    /* Hide private files from the public REST media endpoint for anyone without record access. */
    static function filter_rest_attachment($response, $post)
    {
    if (!self::is_private($post->ID)) return $response;
    $parent = (int) $post->post_parent;
    if ($parent && is_user_logged_in() && LH_Auth::verify_record_access($parent)) return $response;
    return new WP_REST_Response(['code' => 'rest_forbidden', 'message' => 'Not allowed.'], 403);
    }

    /* ── MIGRATION: move existing record attachments into the private folder ── */
    static function migrate_existing()
    {
    global $wpdb;
    $ids = $wpdb->get_col(
        "SELECT a.ID FROM {$wpdb->posts} a
         JOIN {$wpdb->posts} p ON p.ID = a.post_parent AND p.post_type = 'lh_record'
         WHERE a.post_type = 'attachment'"
    );
    $failed = 0;
    foreach ($ids as $id) {
        if (!self::move_to_private((int) $id)) $failed++;
    }

    // Drop direct file URLs that were saved into the docs meta at upload time.
    $records = $wpdb->get_col("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_flp_docs'");
    foreach ($records as $rid) {
        $docs = get_post_meta($rid, '_flp_docs', true);
        if (!is_array($docs)) continue;
        $changed = false;
        foreach ($docs as &$d) {
            if (is_array($d) && array_key_exists('url', $d)) { unset($d['url']); $changed = true; }
        }
        unset($d);
        if ($changed) update_post_meta($rid, '_flp_docs', $docs);
    }
    return ['total' => count($ids), 'failed' => $failed];
    }

    static function move_to_private($att_id)
    {
    $rel = (string) get_post_meta($att_id, '_wp_attached_file', true);
    if ($rel === '') return false;
    if (strpos($rel, self::dir_name() . '/') === 0) {
        self::mark_private($att_id);
        return true;
    }

    $u       = wp_get_upload_dir();
    $basedir = trailingslashit($u['basedir']);
    $new_rel = self::dir_name() . '/' . ltrim($rel, '/');
    $old_dir = dirname($basedir . $rel);
    $new_dir = dirname($basedir . $new_rel);
    if (!wp_mkdir_p($new_dir)) return false;
    self::ensure_protected($new_dir);

    // Main file plus any generated sizes and the pre-scaling original.
    $meta  = wp_get_attachment_metadata($att_id);
    $files = [basename($rel)];
    if (is_array($meta)) {
        foreach ((array) ($meta['sizes'] ?? []) as $s) {
            if (!empty($s['file'])) $files[] = $s['file'];
        }
        if (!empty($meta['original_image'])) $files[] = $meta['original_image'];
    }
    foreach (array_unique($files) as $f) {
        $from = $old_dir . '/' . $f;
        $to   = $new_dir . '/' . $f;
        if (!file_exists($from)) continue;
        if (file_exists($to)) return false; // never overwrite
        if (!@rename($from, $to)) return false;
    }

    update_post_meta($att_id, '_wp_attached_file', $new_rel);
    if (is_array($meta)) {
        $meta['file'] = $new_rel;
        wp_update_attachment_metadata($att_id, $meta);
    }
    self::mark_private($att_id);
    return true;
    }
}
