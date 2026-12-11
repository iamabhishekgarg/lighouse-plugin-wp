<?php
class LH_Auth {

    static function init() {
        add_action( 'template_redirect', [ __CLASS__, 'staging_gate' ], -1 ); // runs first — before magic login & redirects
        add_action( 'template_redirect', [ __CLASS__, 'handle_magic_login' ], 0 );
        add_action( 'template_redirect', [ __CLASS__, 'handle_email_verify' ], 0 );
        add_action( 'template_redirect', [ __CLASS__, 'handle_redirects' ], 1 );
        add_filter( 'login_redirect',    [ __CLASS__, 'login_redirect' ], 10, 3 );
        add_filter( 'show_admin_bar',    [ __CLASS__, 'hide_admin_bar' ] );
        add_action( 'admin_init',        [ __CLASS__, 'block_admin' ] );
    }

    /**
     * Staging password gate.
     * Set LHP_STAGING_PASSWORD in wp-config.php to your chosen password.
     * Anyone who doesn't have the valid cookie sees the gate page.
     * To disable before launch: set LHP_STAGING_ENABLED to false.
     */
    static function staging_gate() {
        if ( !defined('LHP_STAGING_ENABLED') || !LHP_STAGING_ENABLED ) return;
        if ( wp_doing_ajax() || wp_doing_cron() ) return;

        // Bypass staging gate for logged-in users with editing rights or during Elementor preview
        if ( current_user_can( 'edit_posts' ) ) return;
        if ( ! empty( $_GET['elementor-preview'] ) || ( isset( $_GET['action'] ) && $_GET['action'] === 'elementor' ) ) return;

        // No built-in default: the password comes only from wp-config.php. With the gate on
        // and no password set, visitors stay locked out (logged-in editors still pass above).
        $password   = defined('LHP_STAGING_PASSWORD') ? (string) LHP_STAGING_PASSWORD : '';
        if ( $password === '' ) { self::render_staging_gate( true ); exit; }
        $cookie_key = 'lhp_staging';
        $token      = hash( 'sha256', $password . wp_salt('auth') );

        // If user submits the password form
        if ( isset($_POST['lhp_staging_pass']) ) {
            if ( hash_equals( $token, hash('sha256', sanitize_text_field($_POST['lhp_staging_pass']) . wp_salt('auth')) ) ) {
                setcookie( $cookie_key, $token, time() + ( 7 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
                wp_safe_redirect( esc_url_raw( $_POST['lhp_staging_redirect'] ?? home_url('/') ) );
                exit;
            }
            // Wrong password — fall through to gate with error
            self::render_staging_gate( true );
            exit;
        }

        // Check cookie
        if ( isset($_COOKIE[$cookie_key]) && hash_equals($token, $_COOKIE[$cookie_key]) ) return;

        // No valid cookie — show gate
        self::render_staging_gate( false );
        exit;
    }

    static function render_staging_gate( $error = false ) {
        $redirect = esc_url( ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] );
        status_header(200);
        nocache_headers();
        ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Family Lighthouse — Staging</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{min-height:100vh;display:flex;align-items:center;justify-content:center;
    background:linear-gradient(135deg,#1e1b4b 0%,#4f46e5 100%);font-family:"Inter",system-ui,sans-serif}
  .gate{background:#fff;border-radius:18px;box-shadow:0 24px 64px rgba(0,0,0,0.25);
    padding:48px 40px;width:100%;max-width:420px;text-align:center}
  .gate-icon{width:64px;height:64px;background:#eef2ff;border-radius:50%;display:flex;
    align-items:center;justify-content:center;margin:0 auto 20px;font-size:28px}
  h1{font-size:22px;font-weight:700;color:#1e1b4b;margin-bottom:8px}
  p{font-size:14px;color:#6b7280;margin-bottom:28px;line-height:1.6}
  .field{position:relative;margin-bottom:16px}
  .field input{width:100%;padding:12px 16px;border:1px solid #e5e7eb;border-radius:10px;
    font-size:15px;outline:none;transition:border-color .15s}
  .field input:focus{border-color:#4f46e5;box-shadow:0 0 0 3px rgba(79,70,229,.12)}
  .btn{width:100%;padding:13px;background:linear-gradient(135deg,#4f46e5,#7c3aed);
    color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;
    transition:opacity .15s}
  .btn:hover{opacity:.9}
  .error{background:#fef2f2;color:#dc2626;border:1px solid #fecaca;border-radius:8px;
    padding:10px 14px;font-size:13px;margin-bottom:16px}
  .lock{font-size:13px;color:#9ca3af;margin-top:20px}
</style>
</head>
<body>
<div class="gate">
  <div class="gate-icon">🏠</div>
  <h1>Family Lighthouse</h1>
  <p>This site is in private preview. Please enter the access password to continue.</p>
  <?php if ($error): ?>
  <div class="error">Incorrect password. Please try again.</div>
  <?php endif; ?>
  <form method="post" action="">
    <input type="hidden" name="lhp_staging_redirect" value="<?php echo esc_attr($redirect); ?>">
    <div class="field">
      <input type="password" name="lhp_staging_pass" placeholder="Enter access password" autofocus required>
    </div>
    <button type="submit" class="btn">Enter Site</button>
  </form>
  <p class="lock">🔒 Private staging environment</p>
</div>
</body>
</html><?php
    }

    /** Link in the "Please confirm your email" mail. */
    static function handle_email_verify() {
        $token = sanitize_text_field( $_GET['lhp_verify'] ?? '' );
        $uid   = (int) ( $_GET['u'] ?? 0 );
        if ( ! $token || ! $uid ) return;
        $stored = (string) get_user_meta( $uid, '_flp_verify_token', true );
        $ok = $stored && hash_equals( $stored, hash( 'sha256', $token ) );
        if ( $ok ) {
            delete_user_meta( $uid, '_flp_verify_token' );
            delete_user_meta( $uid, '_flp_email_unverified' );
        }
        $dest = is_user_logged_in() ? home_url('/dashboard/') : lhp_page_url('login');
        wp_safe_redirect( add_query_arg( 'lhp_verified', $ok ? '1' : '0', $dest ) );
        exit;
    }

    static function handle_magic_login() {
        $token = sanitize_text_field( $_GET['magic'] ?? '' );
        if ( !$token ) return;

        $users = get_users([
            'meta_key'   => '_flp_magic_token',
            'meta_value' => $token,
            'number'     => 1,
        ]);
        if ( empty($users) ) return;

        $user   = $users[0];
        $expiry = (int) get_user_meta( $user->ID, '_flp_magic_expiry', true );

        // Delete token regardless (one-time use)
        delete_user_meta( $user->ID, '_flp_magic_token' );
        delete_user_meta( $user->ID, '_flp_magic_expiry' );

        if ( $expiry < time() ) return; // expired — just show page normally

        wp_set_current_user( $user->ID );
        wp_set_auth_cookie( $user->ID, true );

        $role = self::current_role( $user );
        if ( $role === 'lighthouse_delegated' )
            $dest = home_url('/delegated-dashboard');
        elseif ( $role === 'lighthouse_planner' )
            $dest = home_url('/planner-dashboard');
        else
            $dest = home_url('/dashboard');

        wp_safe_redirect( add_query_arg( 'lhp_new_invite', '1', $dest ) );
        exit;
    }

    static function hide_admin_bar( $show ) {
        return self::is_portal_user() ? false : $show;
    }

    static function block_admin() {
        if ( is_admin() && !wp_doing_ajax() ) {
            if ( self::is_portal_user() ) { wp_safe_redirect(lhp_page_url('login')); exit; }
        }
    }

    static function login_redirect( $redirect_to, $request, $user ) {
        if ( is_wp_error($user) ) return $redirect_to;
        $role = self::current_role($user);
        if ( $role === 'lhp_super_admin'       ) return home_url('/fml-admin');
        if ( $role === 'lighthouse_law_firm'   ) return home_url('/fml-admin');
        if ( $role === 'lighthouse_planner'   ) return home_url('/planner-dashboard');
        if ( $role === 'lighthouse_parent'     ) return home_url('/dashboard');
        if ( $role === 'lighthouse_delegated'  ) return home_url('/delegated-dashboard');
        return $redirect_to;
    }

    static function handle_redirects() {
        // Do not redirect while in Elementor editor or preview
        if ( ! empty( $_GET['elementor-preview'] ) || ( isset( $_GET['action'] ) && $_GET['action'] === 'elementor' ) ) return;
        if ( !is_page() ) return;
        $slug = get_post_field('post_name', get_queried_object_id());
        $role = self::current_role();

        // A "Choose your password" / reset link opened while someone else is signed in (for example the
        // owner opening the co-owner's email on the same computer): sign that person out first so the
        // link always shows its Set New Password page.
        if ( $slug === 'login' && is_user_logged_in() && ( $_GET['action'] ?? '' ) === 'reset' && ! empty( $_GET['key'] ) ) {
            wp_logout();
            wp_set_current_user( 0 );
            // wp_logout() clears the cookies in the browser only; drop them from this request too,
            // otherwise the nonce created on this page is tied to the old user and fails later.
            foreach ( [ LOGGED_IN_COOKIE, AUTH_COOKIE, SECURE_AUTH_COOKIE ] as $ck ) unset( $_COOKIE[ $ck ] );
            $role = '';
        }

        $auth_pages      = ['login','register'];
        $admin_pages     = ['fml-admin'];
        $planner_pages  = ['planner-dashboard'];
        $parent_pages    = ['dashboard'];
        $delegated_pages = ['delegated-dashboard'];

        if ( in_array($slug,$auth_pages) && is_user_logged_in() ) {
            if ( $role === 'lhp_super_admin'      || $role === 'lighthouse_law_firm' ) { wp_safe_redirect(home_url('/fml-admin'));            exit; }
            if ( $role === 'lighthouse_planner'  ) { wp_safe_redirect(home_url('/planner-dashboard')); exit; }
            if ( $role === 'lighthouse_parent'    ) { wp_safe_redirect(home_url('/dashboard'));      exit; }
            if ( $role === 'lighthouse_delegated' ) { wp_safe_redirect(home_url('/delegated-dashboard'));      exit; }
            return;
        }
        if ( in_array($slug,$admin_pages) ) {
            if ( !is_user_logged_in() ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            if ( !in_array($role,['lhp_super_admin','lighthouse_law_firm','administrator']) ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            return;
        }
        if ( in_array($slug,$planner_pages) ) {
            if ( !is_user_logged_in() ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            if ( $role === 'lighthouse_parent'    ) { wp_safe_redirect(home_url('/dashboard'));  exit; }
            if ( $role === 'lighthouse_delegated' ) { wp_safe_redirect(home_url('/delegated-dashboard')); exit; }
            return;
        }
        if ( in_array($slug,$parent_pages) ) {
            if ( !is_user_logged_in() ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            if ( $role === 'lighthouse_planner'  ) { wp_safe_redirect(home_url('/planner-dashboard')); exit; }
            if ( $role === 'lighthouse_delegated' ) { wp_safe_redirect(home_url('/delegated-dashboard'));      exit; }
            if ( in_array($role,['lhp_super_admin','lighthouse_law_firm']) ) { wp_safe_redirect(home_url('/fml-admin')); exit; }
            return;
        }
        if ( in_array($slug,$delegated_pages) ) {
            if ( !is_user_logged_in() ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            if ( $role === 'lighthouse_parent' ) return; // owners can view Family Lighthouses shared with them
            if ( $role !== 'lighthouse_delegated' && $role !== 'administrator' ) { wp_safe_redirect(lhp_page_url('login')); exit; }
            return;
        }
    }

    static function current_role( $user = null ) {
        if ( !$user ) {
            if ( !is_user_logged_in() ) return '';
            $user = wp_get_current_user();
        }
        $roles = (array)$user->roles;
        if ( in_array('lhp_super_admin',      $roles) ) return 'lhp_super_admin';
        if ( in_array('lighthouse_law_firm',  $roles) ) return 'lighthouse_law_firm';
        if ( in_array('lighthouse_planner',  $roles) ) return 'lighthouse_planner';
        if ( in_array('lighthouse_parent',    $roles) ) return 'lighthouse_parent';
        if ( in_array('lighthouse_delegated', $roles) ) return 'lighthouse_delegated';
        if ( in_array('administrator',        $roles) ) return 'administrator';
        return '';
    }

    /**
     * Centralized role-group checks. Use instead of hardcoding role arrays.
     */
    static function is_role( $roles, $user = null ) {
        return in_array( self::current_role( $user ), (array) $roles );
    }
    static function is_admin_user( $user = null ) {
        return self::is_role( ['administrator','lhp_super_admin','lighthouse_law_firm'], $user );
    }
    static function is_platform_admin( $user = null ) {
        return self::is_role( ['administrator','lhp_super_admin'], $user );
    }
    static function is_portal_user( $user = null ) {
        return self::is_role( ['lighthouse_planner','lighthouse_parent','lighthouse_law_firm','lhp_super_admin','lighthouse_delegated'], $user );
    }

    /**
     * Can the current user change a record? Only its owners, its planner and
     * admins. Beneficiaries with view access can read it but never change it.
     */
    static function can_edit_record( $post_id, $user_id = null ) {
        if ( !$user_id ) $user_id = get_current_user_id();
        if ( !$post_id || !$user_id ) return false;
        if ( self::is_admin_user() ) return true;
        $role = self::current_role();
        if ( $role === 'lighthouse_planner' ) return (int)get_post_meta($post_id,'_flp_planner_id',true) === $user_id;
        if ( $role === 'lighthouse_parent' ) {
            return (int)get_post_meta($post_id,'_flp_owner_id',true) === $user_id
                || (int)get_post_meta($post_id,'_flp_owner2_id',true) === $user_id;
        }
        return false;
    }

    /**
     * Verify a user can access a record.
     * Delegated users: check _lhp_delegated_users meta AND access condition.
     */
    static function verify_record_access( $post_id, $user_id = null ) {
        if ( !$user_id ) $user_id = get_current_user_id();
        $role = self::current_role();

        // Admins always have access
        if ( self::is_admin_user() ) return true;

        $owner     = (int)get_post_meta($post_id,'_flp_owner_id',    true);
        $owner2_id = (int)get_post_meta($post_id,'_flp_owner2_id',   true);
        $planner  = (int)get_post_meta($post_id,'_flp_planner_id', true);

        if ( $role === 'lighthouse_planner' && $planner === $user_id ) return true;
        if ( $role === 'lighthouse_parent'   && ( $owner === $user_id || $owner2_id === $user_id ) ) return true;

        // Shared (view-only) access — delegated users, and owners of their own
        // Family Lighthouse who were also added as a beneficiary on someone else's
        if ( in_array( $role, ['lighthouse_delegated','lighthouse_parent'], true ) ) {
            $delegated = get_post_meta($post_id,'_flp_delegated_users',true) ?: [];
            foreach ( $delegated as $d ) {
                if ( (int)($d['user_id'] ?? 0) !== $user_id ) continue;
                if ( ($d['status'] ?? '') !== 'active' ) {
                    $cond  = $d['condition_type'] ?? 'immediate';
                    $cdate = $d['condition_date'] ?? '';
                    if ( $cond === 'immediate' ) return true;
                    if ( $cond === 'date' && $cdate && strtotime($cdate) <= time() ) return true;
                    if ( $cond === 'manual' ) return false;
                    continue;
                }
                return true;
            }

            // Also check access_people entries (users added via Access & Unlock section)
            $access_people = get_post_meta($post_id,'_flp_access_people',true) ?: [];
            foreach ( $access_people as &$p ) {
                if ( (int)($p['user_id'] ?? 0) !== $user_id ) continue;
                $priv   = $p['privilege'] ?? 'view_after_death';
                $status = $p['status']    ?? 'pending';

                if ( $priv === 'view_after_death' ) {
                    // Opens when the Keyholder activates the Family Lighthouse (no death certificate).
                    // Older records approved through the death-certificate review still work.
                    if ( LH_Keyholder::is_unlocked($post_id) ) return true;
                    return $status === 'active' && !empty($p['death_doc_id']);
                }

                // view_anytime or unlock_all — active means immediate access
                return $status === 'active';
            }
            unset($p);

            return false;
        }
        return false;
    }
}
