<?php
/**
 * What a beneficiary (view-only viewer) may see of someone else's Family Lighthouse.
 *
 * Owners, co-owners, planners and admins see everything. A viewer only sees the
 * letters, personal items and files addressed to them by name or to "Everyone".
 * Files with no recipient in Letters or Personal Items are owner-only.
 * Files in Documents & Photos with no recipient are for every beneficiary who can view;
 * a file addressed to someone is shown only to that person.
 * Files attached to the general sections (burial, bank, insurance...) stay visible.
 * The same rules guard the download handler, so a hidden file cannot be fetched by id.
 */
class LH_Viewer
{
    const PRIVATE_SECTIONS = ['letters', 'personal_items'];

    /** Lower-cased names this user goes by on the record (from Beneficiaries / Access Privileges). */
    static function names($post_id, $uid)
    {
        $u = get_userdata($uid);
        $email = $u ? strtolower(trim($u->user_email)) : '';
        $names = [];
        foreach (get_post_meta($post_id, '_flp_access_people', true) ?: [] as $p) {
            if ((int) ($p['user_id'] ?? 0) === (int) $uid || ($email && strtolower(trim($p['email'] ?? '')) === $email)) {
                $names[] = strtolower(trim($p['full_name'] ?? ''));
            }
        }
        foreach (get_post_meta($post_id, '_flp_children', true) ?: [] as $c) {
            if ($email && strtolower(trim($c['email'] ?? '')) === $email) $names[] = strtolower(trim($c['full_name'] ?? ''));
        }
        return array_values(array_unique(array_filter($names)));
    }

    /** True when a "Name A, Name B" / "Everyone" recipient value includes this viewer. */
    static function addressed_to($recipient, $names)
    {
        foreach (preg_split('/\s*,\s*/', strtolower(trim((string) $recipient))) as $r) {
            if ($r === '') continue;
            if ($r === 'everyone' || in_array($r, $names, true)) return true;
        }
        return false;
    }

    static function restricted($post_id, $uid = 0)
    {
        return !LH_Auth::can_edit_record($post_id, $uid ?: get_current_user_id());
    }

    private static function item_file_ids($item)
    {
        $ids = [];
        $files = $item['files'] ?? [];
        if (is_string($files)) $files = json_decode($files, true) ?: [];
        foreach ((array) $files as $f) if (is_array($f) && !empty($f['id'])) $ids[] = (int) $f['id'];
        if (!empty($item['file_id'])) $ids[] = (int) $item['file_id'];
        return $ids;
    }

    private static function doc_visible($doc, $names, $item_files)
    {
        $id = (int) ($doc['id'] ?? 0);
        if ($id && in_array($id, $item_files, true)) return true;
        $rec = trim((string) ($doc['recipient'] ?? ''));
        if ($rec !== '') return self::addressed_to($rec, $names);
        return !in_array($doc['_section'] ?? 'documents', self::PRIVATE_SECTIONS, true);
    }

    /** Trim the record data down to what this viewer may see. */
    static function filter_record_data($data, $post_id, $uid)
    {
        $names = self::names($post_id, $uid);
        $keep = function ($rows) use ($names) {
            return array_values(array_filter((array) $rows, function ($r) use ($names) {
                return is_array($r) && self::addressed_to($r['recipient'] ?? '', $names);
            }));
        };
        $data['letters']        = $keep($data['letters'] ?? []);
        $data['personal_items'] = $keep($data['personal_items'] ?? []);
        $item_files = [];
        foreach ($data['personal_items'] as $it) $item_files = array_merge($item_files, self::item_file_ids($it));
        $data['docs'] = array_values(array_filter((array) ($data['docs'] ?? []), function ($d) use ($names, $item_files) {
            return is_array($d) && self::doc_visible($d, $names, $item_files);
        }));
        $data['viewer_filtered'] = true;
        return $data;
    }

    /** May this viewer download this attachment? */
    static function can_download($post_id, $att_id, $uid)
    {
        if (!self::restricted($post_id, $uid)) return true;
        $names = self::names($post_id, $uid);
        $item_files = [];
        foreach (get_post_meta($post_id, '_flp_personal_items', true) ?: [] as $it) {
            if (is_array($it) && self::addressed_to($it['recipient'] ?? '', $names)) $item_files = array_merge($item_files, self::item_file_ids($it));
        }
        if (in_array((int) $att_id, $item_files, true)) return true;
        foreach (get_post_meta($post_id, '_flp_docs', true) ?: [] as $d) {
            if (is_array($d) && (int) ($d['id'] ?? 0) === (int) $att_id) return self::doc_visible($d, $names, $item_files);
        }
        return false;
    }
}
