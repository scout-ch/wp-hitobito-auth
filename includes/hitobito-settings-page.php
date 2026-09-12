<?php
/**
 * Plugin Admin settings page class.
 *
 * @package   MiData Auth
 * @category  Settings
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Tab trait files ───────────────────────────────────────────────────────────
// Each file contains one trait with the methods for that settings tab.
require_once __DIR__ . '/hitobito-settings-page-connection.php';
require_once __DIR__ . '/hitobito-settings-page-users.php';

/**
 * Hitobito_Settings_Page class.
 *
 * Tabbed admin settings page for the Hitobito Auth plugin.
 * Tab-specific logic lives in traits:
 *   Hitobito_Settings_Page_Connection  — Connection tab (endpoint URL helpers, do_select_custom)
 *   Hitobito_Settings_Page_Users       — Users tab (format group, role-mappings table)
 */
class Hitobito_Settings_Page extends OpenID_Connect_Generic_Settings_Page {

    use Hitobito_Settings_Page_Connection;
    use Hitobito_Settings_Page_Users;

    // ── Properties ────────────────────────────────────────────────────────────

    /**
     * Fields hidden when "Simple settings" is on. Must match the advancedFields
     * array in includes/js/hitobito-settings-page.js.
     *
     * @var array<string>
     */
    protected $advanced_settings = array(
        // Connection tab: OAuth/OpenID endpoints (auto-configured from Hitobito URL)
        'login_type',
        'endpoint_login',
        'endpoint_userinfo',
        'endpoint_token',
        'endpoint_end_session',
        'endpoint_jwks',
        'issuer',
        'jwks_cache_ttl',
        'allow_internal_idp',

        // Connection tab: scope is fixed for Hitobito - always "openid with_roles"
        // Advanced users can override it, but it is hidden in simple mode.
        'scope',

        // Connection tab: advanced authentication settings
        'acr_values',
        // NOTE: identity_key is NOT in this list - it's completely hidden
        // because Hitobito uses username_format instead.
        // Subject identity is always 'sub' from the ID token (hard-coded in upstream).
        'nickname_key',

        // Connection tab: technical settings
        'no_sslverify',
        'http_request_timeout',

        // Connection tab: state management
        'state_time_limit',

        // Connection tab: token management
        'token_refresh_enable',

        // Users tab
        'role_mapping_bypass_users',
        'user_identity_manager',
        'redirect_user_back',
        'redirect_on_logout',

        // Deliberately NOT hidden in simple mode: alternate_redirect_uri (admins
        // need the callback URL), link_existing_users, create_if_does_not_exist,
        // hitobito_role_mappings, enforce_privacy.
    );

    /**
     * Whole tabs hidden when "Simple settings" is on, by tab id (see
     * $settings_tabs).
     *
     * @var array<string>
     */
    protected $advanced_tabs = array( 'logging', 'authorization' );

    /**
     * Map of selectable endpoint URL identifiers to their base URLs.
     * Used by Hitobito_Settings_Page_Connection trait.
     * 
     * ← Note: Endpoint paths (oauth/authorize, oauth/token, etc.) are no longer 
     *   hardcoded here. They are auto-discovered via .well-known/openid-configuration
     *   when admin clicks "Auto-configure" button.
     *
     * @var array<string,string>
     */
    protected $endpoint_url_base_map = array(
        'pbs_prod'   => 'https://db.scout.ch/',
        'pbs_test'   => 'https://pbs.puzzle.ch/',
        'jubla_prod' => 'https://db.jubla.ch/',
        'jubla_test' => 'https://jubla.puzzle.ch/',
    );

    /**
     * Settings page tabs definition.
     * Maps tab ID to tab label.
     *
     * @var array<string,string>
     */
    protected $settings_tabs = array(
        'connection'    => 'Connection',
        'users'         => 'Users',
        'authorization' => 'Authorization',
        'logging'       => 'Logging',
    );

    // ── Registration & Asset Enqueuing ────────────────────────────────────────

    /**
     * Register the settings page and enqueue assets.
     *
     * ← Hitobito: Override to add CSS/JS enqueuing for iOS toggle and auto-config.
     *
     * @param OpenID_Connect_Generic_Option_Settings $settings Settings instance.
     * @param OpenID_Connect_Generic_Option_Logger   $logger   Logger instance.
     *
     * @return Hitobito_Settings_Page
     */
    public static function register( OpenID_Connect_Generic_Option_Settings $settings, OpenID_Connect_Generic_Option_Logger $logger ) {
        // Create instance and register (parent register doesn't return)
        $settings_page = new static( $settings, $logger );

        // Add our options page to the admin menu.
        add_action( 'admin_menu', array( $settings_page, 'admin_menu' ) );

        // Register our settings.
        add_action( 'admin_init', array( $settings_page, 'admin_init' ) );

        // AJAX: per-user Hitobito ID link/unlink from the Users tab.
        add_action( 'wp_ajax_hitobito_save_user_identity', array( $settings_page, 'ajax_save_user_identity' ) );

        // Add asset enqueuing hook
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_settings_assets' ) );

        return $settings_page;
    }

    /**
     * Enqueue scripts and styles for Hitobito settings page.
     *
     * ← Hitobito: Load CSS for iOS toggle and connection tab improvements.
     *
     * @param string $hook The current admin page hook.
     *
     * @return void
     */
    public static function enqueue_settings_assets( $hook ) {
        // Only enqueue on our settings page
        if ( 'settings_page_openid-connect-generic-settings' !== $hook ) {
            return;
        }

        $css_file = __DIR__ . '/../css/hitobito-settings.css';
        $js_file = __DIR__ . '/js/hitobito-settings-page.js';

        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'hitobito-settings',
                plugins_url( 'css/hitobito-settings.css', dirname( __FILE__ ) ),
                array(),
                filemtime( $css_file )
            );
        }

        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'hitobito-settings-page',
                plugins_url( 'includes/js/hitobito-settings-page.js', dirname( __FILE__ ) ),
                array(),
                filemtime( $js_file ),
                true
            );
        }
    }

    /**
     * Override admin_init to properly handle ios_toggle field type.
     *
     * ← Hitobito: Handle custom ios_toggle field type routing to do_ios_toggle() callback.
     *
     * @return void
     */
    public function admin_init() {
        register_setting(
            $this->settings_field_group,
            $this->settings->get_option_name(),
            array(
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
            )
        );

        $this->settings_fields = $this->get_settings_fields();

        // Add settings sections
        foreach ( $this->settings_tabs as $tab_key => $tab_caption ) {
            add_settings_section(
                $tab_key,
                $tab_caption,
                array( $this, $tab_key . '_description' ),
                $this->options_page_name
            );
        }

        // Process and add all fields
        foreach ( $this->settings_fields as $key => $field ) {
            // Make sure each key exists in the settings array
            if ( ! isset( $this->settings->{ $key } ) ) {
                $this->settings->{ $key } = null;
            }

            // Store the key in the field array for reference
            $field['key'] = $key;
            $field['name'] = $this->settings->get_option_name() . '[' . $key . ']';

            // ← Hitobito: Determine callback with ios_toggle support
            switch ( $field['type'] ) {
                case 'checkbox':
                    $callback = 'do_checkbox';
                    break;

                case 'ios_toggle':
                    // ← Hitobito: iOS-style toggle for simple_settings
                    $callback = 'do_ios_toggle';
                    break;

                case 'select':
                    $callback = 'do_select';
                    break;

                case 'select_custom':
                    // ← Hitobito: Custom select with text input
                    $callback = 'do_select_custom';
                    break;

                case 'role_mappings':
                    // ← Hitobito: Role mappings table
                    $callback = 'do_role_mappings';
                    break;

                case 'user_format_group':
                    // ← Hitobito: User format group
                    $callback = 'do_user_format_group';
                    break;

                case 'bypass_users':
                    // ← Hitobito: Bypass users selector
                    $callback = 'do_bypass_users';
                    break;

                case 'user_identity_manager':
                    // ← Hitobito: User identity manager
                    $callback = 'do_user_identity_manager';
                    break;

                case 'text':
                case 'number':
                case 'email':
                default:
                    $callback = 'do_text_field';
                    break;
            }

            // Skip hidden fields
            if ( ! empty( $field['hidden'] ) ) {
                continue;
            }

            // Add the field
            add_settings_field(
                $key,
                $field['title'],
                array( $this, $callback ),
                $this->options_page_name,
                $field['section'],
                $field
            );
        }
    }

    // ── Field definitions ──────────────────────────────────────────────────────

    /**
     * Build the full settings-field definition array.
     *
     * @return array<string,array<string,mixed>>
     */
    protected function get_settings_fields() {
        $original_fields = parent::get_settings_fields();

        // ← Hitobito: Field visibility is now controlled entirely by JavaScript
        // No server-side hiding based on simple_settings value
        // JavaScript will show/hide fields instantly when toggle is clicked
        // This allows immediate UI response without requiring a save

        // Always-hidden upstream fields replaced by our own equivalents.
        foreach ( array( 'nickname_key', 'identify_with_username', 'email_format', 'displayname_format', 'enable_logging', 'link_existing_users' ) as $key ) {
            if ( isset( $original_fields[ $key ] ) ) {
                $original_fields[ $key ]['hidden'] = true;
            }
        }

        // Shared hint shown once below the user-format group.
        $claim_hint = implode( '<br>', array(
            __( '<strong>Placeholders:</strong> <code>{id}</code> <code>{sub}</code> (same value) <code>{email}</code> <code>{first_name}</code> <code>{last_name}</code> <code>{nickname}</code> <code>{primary_group_id}</code> <code>{language}</code>', 'daggerhart-openid-connect-generic' ),
            __( '<strong>Fallback with <code>|</code>:</strong> Separate alternatives with a pipe — the first one that produces a non-empty result is used.<br>Example: <code>{nickname}|{first_name} {last_name}</code> → uses nickname if set, otherwise falls back to first + last name.', 'daggerhart-openid-connect-generic' ),
        ) );

        // ── Hitobito-specific fields ──────────────────────────────────────────
        $new_fields = array(

            // Rendered manually in settings_page(), to the left of the tab
            // nav, so it reads as a page-wide mode switch rather than a
            // Connection-tab-only field — the goal is for Simple/Advanced to
            // eventually affect every tab, not just Connection. 'hidden' keeps
            // it out of admin_init()'s normal add_settings_field() loop so it
            // does not also render a second time inside a tab's field table.
            'simple_settings' => array(
                'title'       => __( 'Simple settings', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'Toggle to show only simplified settings', 'daggerhart-openid-connect-generic' ),
                'type'        => 'ios_toggle',
                'section'     => 'client_settings',
                'hidden'      => true,
            ),
            'endpoint_url' => array(
                'title'              => __( 'Hitobito URL', 'daggerhart-openid-connect-generic' ),
                'description'        => __( 'For testing please use: XXX.puzzle.ch/ and for production please use e.g. db.scout.ch', 'daggerhart-openid-connect-generic' ),
                'type'               => 'select_custom',
                'options'            => $this->get_endpoint_url_field_choices(),
                'custom_key'         => 'endpoint_url_custom',
                'custom_value'       => 'custom',
                'custom_label'       => __( 'Custom URL', 'daggerhart-openid-connect-generic' ),
                'custom_placeholder' => __( 'https://example.com/', 'daggerhart-openid-connect-generic' ),
                'disabled'           => defined( 'OIDC_ENDPOINT_URL' ),
                'section'            => 'client_settings',
                // Visibility controlled by JavaScript based on toggle state
            ),

            // Users tab
            'hitobito_role_mappings' => array(
                'title'       => __( 'Role mappings', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'Each row is a rule: if a Hitobito user\'s group and role class both match, they get the selected WordPress role. Enter one or more Group IDs (e.g. <code>1558, 1559</code>) and one or more Role classes (e.g. <code>Group::Pfadi::Einheitsleitung, Group::Pfadi::Mitleitung</code>) separated by commas, or use <code>*</code> to match anything. Rules are checked top to bottom, and the first matching row wins – so put more specific rules above general ones.', 'daggerhart-openid-connect-generic' ),
                'type'        => 'role_mappings',
                'section'     => 'user_settings',
            ),
            'user_format_group' => array(
                'title'       => __( 'User Field Formatting', 'daggerhart-openid-connect-generic' ),
                'description' => $claim_hint,
                'type'        => 'user_format_group',
                'section'     => 'user_settings',
                'fields'      => array(
                    'username_format'    => __( 'Username',     'daggerhart-openid-connect-generic' ),
                    'firstname_format'   => __( 'First Name',   'daggerhart-openid-connect-generic' ),
                    'lastname_format'    => __( 'Last Name',    'daggerhart-openid-connect-generic' ),
                    'nickname_format'    => __( 'Nickname',     'daggerhart-openid-connect-generic' ),
                    'displayname_format' => __( 'Display Name', 'daggerhart-openid-connect-generic' ),
                    'email_format'       => __( 'Email',        'daggerhart-openid-connect-generic' ),
                ),
            ),
            'role_mapping_bypass_users' => array(
                'title'       => __( 'Role Mapping Bypass', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'Users selected here are <strong>excluded from automatic role mapping</strong> on every login. Their WordPress roles are left exactly as-is and must be managed manually by an administrator. This is intended for site admins and other privileged accounts that should not be overwritten by Hitobito group/role mappings.<br>Profile fields (name, email, …) are still updated normally from Hitobito data.', 'daggerhart-openid-connect-generic' ),
                'type'        => 'bypass_users',
                'section'     => 'user_settings',
            ),
            'user_identity_manager' => array(
                'title'       => __( 'Link / Update Existing Users', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'Manually link a WordPress account to a specific Hitobito person by entering their Hitobito ID. On the next login that person will be recognised as this WordPress account and their Hitobito data will be applied to it. Leave the field empty and save to remove a link.', 'daggerhart-openid-connect-generic' ),
                'type'        => 'user_identity_manager',
                'section'     => 'user_settings',
            ),

            // Logging tab
            'log_level' => array(
                'title'       => __( 'Logging Level', 'daggerhart-openid-connect-generic' ),
                'description' => __( '<strong>Off</strong> — nothing is ever written to the database.<br><strong>Basic</strong> — one structured entry per login: who logged in, which roles were assigned or changed, which profile fields were updated.<br><strong>Verbose</strong> — everything: all OAuth endpoint calls, full token and claim strings (for debugging).', 'daggerhart-openid-connect-generic' ),
                'type'        => 'select',
                'options'     => array(
                    '0' => __( 'Off',     'daggerhart-openid-connect-generic' ),
                    '1' => __( 'Basic',   'daggerhart-openid-connect-generic' ),
                    '2' => __( 'Verbose', 'daggerhart-openid-connect-generic' ),
                ),
                'section'     => 'log_settings',
            ),
        );

        // ← Hitobito: Hide identity_key completely - we use username_format instead.
        // Subject identity is always 'sub' from ID token (hard-coded in upstream client).
        // The identity_key setting only affects username generation, which we override
        // via username_format + our filter_alter_user_claim() injection.
        if ( isset( $original_fields['identity_key'] ) ) {
            $original_fields['identity_key']['hidden'] = true;
        }

        return apply_filters( 'openid-connect-generic-settings-fields', array_merge( $new_fields, $original_fields ) );
    }

    // ── Sanitization ──────────────────────────────────────────────────────────

    /**
     * @param array<string,mixed> $input Submitted settings.
     * @return array<string,mixed>
     */
    public function sanitize_settings( $input ) {
        $custom_endpoint_input = isset( $input['endpoint_url_custom'] )
            ? sanitize_text_field( trim( $input['endpoint_url_custom'] ) )
            : '';

        $role_mapping_input = null;
        if ( isset( $input['hitobito_role_mappings'] ) && is_array( $input['hitobito_role_mappings'] ) ) {
            $role_mapping_input = $input['hitobito_role_mappings'];
            unset( $input['hitobito_role_mappings'] );
        }

        $options        = parent::sanitize_settings( $input );
        $current_values = $this->settings->get_values();
        $simple_after   = ! empty( $options['simple_settings'] );

        // ── Preserve user-format fields ───────────────────────────────────────
        // These fields are rendered inside the 'user_format_group' pseudo-entry
        // and are therefore NOT top-level keys in $this->settings_fields.
        // parent::sanitize_settings() never sees them, so we copy them here
        // explicitly — otherwise every save resets them to the defaults.
        $format_keys = array(
            // Format strings
            'username_format',
            'firstname_format',
            'lastname_format',
            'nickname_format',
            'displayname_format',
            'email_format',
            // Update-on-login toggles (no toggle for username)
            'firstname_format_update',
            'lastname_format_update',
            'nickname_format_update',
            'displayname_format_update',
            'email_format_update',
        );
        foreach ( $format_keys as $fk ) {
            $is_toggle = substr( $fk, -7 ) === '_update';
            if ( isset( $input[ $fk ] ) ) {
                $options[ $fk ] = $is_toggle
                    ? intval( $input[ $fk ] )
                    : sanitize_text_field( trim( $input[ $fk ] ) );
            } elseif ( isset( $current_values[ $fk ] ) ) {
                $options[ $fk ] = $current_values[ $fk ];
            }
        }

        // Sync log_level → enable_logging so the upstream logger and log-table
        // visibility check ($this->settings->enable_logging) stay consistent.
        if ( isset( $options['log_level'] ) ) {
            $options['enable_logging'] = intval( $options['log_level'] ) > 0 ? 1 : 0;
        }

        if ( null !== $role_mapping_input ) {
            $options['hitobito_role_mappings'] = $this->sanitize_role_mapping_entries( $role_mapping_input );
        }

        // ── Bypass users — write to wp_usermeta, not to the settings option ──
        // The form submits bypass_user_ids_submitted=1 always, and
        // bypass_user_ids[] only for checked rows.  We compare against every
        // Hitobito-linked user and set/delete the meta accordingly.
        if ( ! empty( $input['bypass_user_ids_submitted'] ) ) {
            $checked_ids = isset( $input['bypass_user_ids'] ) && is_array( $input['bypass_user_ids'] )
                ? array_map( 'intval', $input['bypass_user_ids'] )
                : array();

            $all_hitobito_users = get_users( array(
                'meta_key' => 'openid-connect-generic-subject-identity',
                'number'   => -1,
                'fields'   => 'ids',
            ) );

            foreach ( $all_hitobito_users as $uid ) {
                $uid = intval( $uid );
                if ( in_array( $uid, $checked_ids, true ) ) {
                    update_user_meta( $uid, 'hitobito_bypass_role_mapping', '1' );
                } else {
                    delete_user_meta( $uid, 'hitobito_bypass_role_mapping' );
                }
            }
        }

        // Remove the old settings-array key if it exists (migration).
        unset( $options['role_mapping_bypass_users'] );

        if ( isset( $options['endpoint_url'] ) && 'custom' === $options['endpoint_url'] ) {
            $options['endpoint_url'] = $custom_endpoint_input;
        }
        if ( isset( $options['endpoint_url'] ) && ! $this->is_valid_endpoint_url_choice( $options['endpoint_url'] ) ) {
            $options['endpoint_url'] = '';
        }
        if ( $simple_after ) {
            foreach ( $this->advanced_settings as $field_key ) {
                if ( ! isset( $input[ $field_key ] ) && isset( $current_values[ $field_key ] ) ) {
                    $options[ $field_key ] = $current_values[ $field_key ];
                }
            }
            // ← Note: apply_endpoint_url_mapping() removed - endpoints are now auto-discovered via button
            // ← Note: sync_endpoint_url_selection() removed - no longer needed with auto-discover
        } else {
            if ( ! isset( $input['endpoint_url'] ) && isset( $current_values['endpoint_url'] ) ) {
                $options['endpoint_url'] = $current_values['endpoint_url'];
            }
        }

        return $options;
    }

    // ── WordPress admin hooks ─────────────────────────────────────────────────

    // ── Section helpers (admin_init already defined above) ────────────────────

    /**
     * Register the settings page in the WordPress admin menu.
     *
     * @return void
     */
    public function admin_menu() {
        add_options_page(
            __( 'Hitobito Auth - Settings', 'daggerhart-openid-connect-generic' ),
            __( 'Hitobito Auth',            'daggerhart-openid-connect-generic' ),
            'manage_options',
            $this->options_page_name,
            array( $this, 'settings_page' )
        );
    }

    // ── AJAX: per-user Hitobito ID management ─────────────────────────────────

    /**
     * AJAX handler: save or remove a Hitobito subject identity for a single user.
     *
     * POST params: nonce, user_id, hitobito_id (empty string = remove link).
     *
     * @return void  Sends JSON and exits.
     */
    public function ajax_save_user_identity() {
        check_ajax_referer( 'hitobito_save_user_identity', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'daggerhart-openid-connect-generic' ) );
        }

        $user_id     = intval( isset( $_POST['user_id'] )     ? $_POST['user_id']     : 0 );
        $hitobito_id = sanitize_text_field( trim( isset( $_POST['hitobito_id'] ) ? $_POST['hitobito_id'] : '' ) );

        if ( ! $user_id || ! get_user_by( 'id', $user_id ) ) {
            wp_send_json_error( __( 'Invalid user.', 'daggerhart-openid-connect-generic' ) );
        }

        $meta_key = 'openid-connect-generic-subject-identity';

        if ( '' === $hitobito_id ) {
            delete_user_meta( $user_id, $meta_key );
            wp_send_json_success( array( 'message' => __( 'Link removed.', 'daggerhart-openid-connect-generic' ) ) );
        } else {
            // Warn if another user already has this Hitobito ID.
            $existing = get_users( array(
                'meta_key'   => $meta_key,
                'meta_value' => $hitobito_id,
                'exclude'    => array( $user_id ),
                'number'     => 1,
                'fields'     => array( 'ID', 'user_login' ),
            ) );
            if ( ! empty( $existing ) ) {
                wp_send_json_error( sprintf(
                    /* translators: %s: username */
                    __( 'Hitobito ID %s is already linked to user "%s". Remove that link first.', 'daggerhart-openid-connect-generic' ),
                    esc_html( $hitobito_id ),
                    esc_html( $existing[0]->user_login )
                ) );
            }

            update_user_meta( $user_id, $meta_key, $hitobito_id );
            wp_send_json_success( array( 'message' => __( 'Saved.', 'daggerhart-openid-connect-generic' ) ) );
        }
    }



    /**
     * Output the full tabbed settings page.
     *
     * @return void
     */
    public function settings_page() {
        wp_enqueue_style(
            'daggerhart-openid-connect-generic-admin',
            plugin_dir_url( __DIR__ ) . 'css/styles-admin.css',
            array(),
            OpenID_Connect_Generic::VERSION,
            'all'
        );

        $redirect_uri = admin_url( 'admin-ajax.php?action=openid-connect-authorize' );
        if ( $this->settings->alternate_redirect_uri ) {
            $redirect_uri = site_url( '/openid-connect-authorize' );
        }

        $tabs = array(
            'connection'    => __( 'Connection',    'daggerhart-openid-connect-generic' ),
            'users'         => __( 'Users',         'daggerhart-openid-connect-generic' ),
            'authorization' => __( 'Authorization', 'daggerhart-openid-connect-generic' ),
            'logging'       => __( 'Logging',       'daggerhart-openid-connect-generic' ),
        );

        $section_map = array(
            'connection'    => 'client_settings',
            'users'         => 'user_settings',
            'authorization' => 'authorization_settings',
            'logging'       => 'log_settings',
        );
        ?>
        <div class="wrap">
            <style>
                #hitobito-settings-form .form-table th { padding-left: 16px; padding-right: 16px; }
                #hitobito-settings-form .form-table td { padding-right: 16px; }
                .hitobito-tab-panel > h2                    { padding-left: 16px; }
                .hitobito-tab-panel .hitobito-format-group  { padding-left: 16px; }
                #hitobito-settings-footer                   { padding-left: 16px; padding-right: 16px; }
            </style>
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div id="hitobito-warning-banner"
                 class="hitobito-warning-banner notice notice-warning is-dismissible"
                 style="display:none;"
                 role="alert"
                 aria-live="polite">
                <p>
                    <strong class="hwb-title"><?php esc_html_e( 'Are you sure? The following role mapping settings may be risky:', 'daggerhart-openid-connect-generic' ); ?></strong>
                </p>
                <ul id="hitobito-warning-list"></ul>
                <button type="button" class="notice-dismiss" id="hitobito-warning-close">
                    <span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'daggerhart-openid-connect-generic' ); ?></span>
                </button>
            </div>

            <form method="post" action="options.php" id="hitobito-settings-form">
                <?php settings_fields( $this->settings_field_group ); ?>

                <?php
                // The toggle's checkbox/hidden inputs (from do_ios_toggle())
                // must be descendants of the form to be submitted at all —
                // this block used to sit above <form>, so simple_settings was
                // silently dropped from every save and always came back off.
                ?>
                <div id="hitobito-tab-bar" style="display:flex;align-items:flex-end;gap:24px;flex-wrap:wrap;">
                    <div id="hitobito-simple-toggle-wrap" style="padding-bottom:8px;">
                        <?php
                        // Rendered here (rather than inside a tab's field table) so
                        // the toggle reads as a page-wide mode switch. See the
                        // 'hidden' note on the simple_settings field definition.
                        $simple_field         = $this->settings_fields['simple_settings'];
                        $simple_field['key']  = 'simple_settings';
                        $simple_field['name'] = $this->settings->get_option_name() . '[simple_settings]';
                        $this->do_ios_toggle( $simple_field );
                        ?>
                    </div>

                    <?php // Keeps its native WP core border-bottom (border touches the tabs, as before). ?>
                    <nav class="nav-tab-wrapper wp-clearfix" id="hitobito-tab-nav" style="flex:1;">
                        <?php foreach ( $tabs as $id => $label ) : ?>
                            <a href="#hitobito-tab-<?php echo esc_attr( $id ); ?>"
                               class="nav-tab hitobito-tab-link"
                               data-tab="<?php echo esc_attr( $id ); ?>"
                               <?php echo in_array( $id, $this->advanced_tabs, true ) ? 'data-advanced-tab="1"' : ''; ?>>
                                <?php echo esc_html( $label ); ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>

                <?php foreach ( $tabs as $id => $label ) : ?>
                    <div id="hitobito-tab-<?php echo esc_attr( $id ); ?>"
                         class="hitobito-tab-panel"
                         style="display:none;">

                        <?php if ( 'connection' === $id ) : ?>
                            <?php
                            // A real empty-<th> row rather than a margin guess, so
                            // it lines up with the field column below and keeps
                            // doing so if core changes its <th> width.
                            ?>
                            <table class="form-table" role="presentation" style="margin-bottom:0;">
                                <tr>
                                    <th scope="row"></th>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                                            <button type="button"
                                                    class="button button-secondary"
                                                    id="hitobito-test-connection-btn"
                                                    data-nonce="<?php echo esc_attr( wp_create_nonce( Hitobito_Connection_Test::NONCE_ACTION ) ); ?>">
                                                <?php esc_html_e( 'Test Connection', 'daggerhart-openid-connect-generic' ); ?>
                                            </button>
                                            <span id="hitobito-test-connection-result"></span>
                                        </div>
                                        <p class="description">
                                            <?php esc_html_e( 'Tests the currently saved Client ID, Client Secret and endpoints against Hitobito in a popup — save any changes first.', 'daggerhart-openid-connect-generic' ); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                            <script>
                            (function(){
                                var btn    = document.getElementById('hitobito-test-connection-btn');
                                var result = document.getElementById('hitobito-test-connection-result');
                                if ( ! btn || ! result ) { return; }

                                var testingLabel = <?php echo wp_json_encode( __( 'Testing…', 'daggerhart-openid-connect-generic' ) ); ?>;
                                var blockedLabel = <?php echo wp_json_encode( __( 'Could not open the test window — check your popup blocker.', 'daggerhart-openid-connect-generic' ) ); ?>;

                                var popup = null;
                                var pollTimer = null;

                                function setResult( color, message ) {
                                    result.textContent = message;
                                    result.style.color = color;
                                }

                                function stopPolling() {
                                    if ( pollTimer ) {
                                        clearInterval( pollTimer );
                                        pollTimer = null;
                                    }
                                }

                                window.addEventListener( 'message', function( event ) {
                                    if ( event.origin !== window.location.origin || ! event.data || ! event.data.hitobitoConnectionTest ) {
                                        return;
                                    }
                                    setResult( event.data.success ? '#00a32a' : '#d63638', event.data.message );
                                    stopPolling();
                                    if ( popup && ! popup.closed ) {
                                        popup.close();
                                    }
                                    btn.disabled = false;
                                } );

                                btn.addEventListener( 'click', function(){
                                    var nonce = btn.getAttribute( 'data-nonce' );
                                    var url = ( window.ajaxurl || 'admin-ajax.php' ) + '?action=hitobito_test_connection&nonce=' + encodeURIComponent( nonce );

                                    btn.disabled = true;
                                    setResult( '#646970', testingLabel );

                                    popup = window.open( url, 'hitobito_connection_test', 'width=500,height=650' );

                                    if ( ! popup ) {
                                        setResult( '#d63638', blockedLabel );
                                        btn.disabled = false;
                                        return;
                                    }

                                    stopPolling();
                                    pollTimer = setInterval( function(){
                                        if ( popup.closed ) {
                                            stopPolling();
                                            btn.disabled = false;
                                        }
                                    }, 500 );
                                } );
                            })();
                            </script>
                        <?php endif; ?>

                        <?php if ( isset( $section_map[ $id ] ) && null !== $section_map[ $id ] ) : ?>
                            <table class="form-table" role="presentation">
                                <?php do_settings_fields( $this->options_page_name, $section_map[ $id ] ); ?>
                            </table>
                        <?php endif; ?>

                        <?php if ( 'logging' === $id && $this->settings->enable_logging ) : ?>
                            <h2><?php esc_html_e( 'Logs', 'daggerhart-openid-connect-generic' ); ?></h2>
                            <div id="logger-table-wrapper">
                                <?php echo $this->logger->get_logs_table(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logger escapes all output internally ?>
                            </div>
                        <?php endif; ?>


                    </div>
                <?php endforeach; ?>

                <div id="hitobito-settings-footer" style="padding-top:10px;border-top:1px solid #dcdcde;margin-top:20px;">
                    <p class="description" style="margin-bottom:6px;">
                        <strong><?php esc_html_e( 'Redirect URI', 'daggerhart-openid-connect-generic' ); ?></strong>
                        <code><?php echo esc_url( $redirect_uri ); ?></code>
                    </p>
                    <p class="description" style="margin-bottom:12px;">
                        <strong><?php esc_html_e( 'Login Button Shortcode', 'daggerhart-openid-connect-generic' ); ?></strong>
                        <code>[openid_connect_generic_login_button]</code>
                    </p>
                    <div id="hitobito-submit-wrap">
                        <?php submit_button(); ?>
                    </div>
                </div>
            </form>
        </div>

        <script>
        (function () {
            var panels      = document.querySelectorAll( '.hitobito-tab-panel' );
            var links       = document.querySelectorAll( '.hitobito-tab-link' );
            var STORAGE_KEY = 'hitobito_active_tab';

            function activate( tabId ) {
                panels.forEach( function ( p ) { p.style.display = 'none'; } );
                links.forEach(  function ( l ) { l.classList.remove( 'nav-tab-active' ); } );

                var panel = document.getElementById( 'hitobito-tab-' + tabId );
                if ( panel ) { panel.style.display = ''; }

                links.forEach( function ( l ) {
                    if ( l.getAttribute( 'data-tab' ) === tabId ) { l.classList.add( 'nav-tab-active' ); }
                } );


                try { sessionStorage.setItem( STORAGE_KEY, tabId ); } catch ( e ) {}
            }

            // Exposed so hitobito-settings-page.js can switch away from a tab
            // that Simple Mode just hid (e.g. Logging) without duplicating
            // this activation logic.
            window.hitobitoActivateTab = activate;

            links.forEach( function ( link ) {
                link.addEventListener( 'click', function ( e ) {
                    e.preventDefault();
                    activate( link.getAttribute( 'data-tab' ) );
                } );
            } );

            var saved = '';
            try { saved = sessionStorage.getItem( STORAGE_KEY ) || ''; } catch ( e ) {}
            activate( saved || ( links.length ? links[0].getAttribute( 'data-tab' ) : '' ) );
        } )();
        </script>
        <script>
        (function () {
            /* ── Role mapping field warnings ─────────────────────────────────── */
            var banner     = document.getElementById( 'hitobito-warning-banner' );
            var bannerList = document.getElementById( 'hitobito-warning-list' );
            var closeBtn   = document.getElementById( 'hitobito-warning-close' );
            var dismissed  = false;

            if ( ! banner || ! bannerList ) { return; }

            if ( closeBtn ) {
                closeBtn.addEventListener( 'click', function () {
                    dismissed = true;
                    banner.style.display = 'none';
                } );
            }

            /** Split a comma-separated field value into trimmed, non-empty tokens. */
            function tokenize( value ) {
                return value.split( ',' )
                    .map( function ( t ) { return t.trim(); } )
                    .filter( function ( t ) { return t !== ''; } );
            }

            /* ── Per-field classifiers ───────────────────────────────────────── */
            function classifyGroup( input ) {
                var hasStar = tokenize( input.value ).some( function ( t ) { return t === '*'; } );
                input.classList.toggle( 'hitobito-field-danger',  hasStar );
                input.classList.toggle( 'hitobito-field-warning', false );
            }

            function classifyRoleClass( input ) {
                var tokens       = tokenize( input.value );
                var hasPureStar  = tokens.some( function ( t ) { return t === '*'; } );
                var hasWildPart  = ! hasPureStar && tokens.some( function ( t ) { return t.indexOf( '*' ) !== -1; } );
                input.classList.toggle( 'hitobito-field-danger',  hasPureStar );
                input.classList.toggle( 'hitobito-field-warning', hasWildPart );
            }

            function classifyWpRole( select ) {
                // Checks the slug (option value), not the translated display name —
                // so this is language-independent regardless of WordPress locale.
                var isAdmin = select.value === 'administrator';
                select.classList.toggle( 'hitobito-field-danger',  isAdmin );
                select.classList.toggle( 'hitobito-field-warning', false );
            }

            /**
             * Classify all three fields in a mapping row. Uses cells() by DOM
             * index rather than td:nth-child(), which misbehaves on detached rows.
             */
            function classifyRow( row ) {
                var cells = row.cells; // HTMLCollection of <td> elements in this row
                if ( ! cells ) { return; }

                // col 0 → Group ID
                if ( cells[0] ) {
                    var g = cells[0].querySelector( 'input[type="text"]' );
                    if ( g ) { classifyGroup( g ); }
                }
                // col 1 → Role class
                if ( cells[1] ) {
                    var r = cells[1].querySelector( 'input[type="text"]' );
                    if ( r ) { classifyRoleClass( r ); }
                }
                // col 2 → WP role dropdown
                if ( cells[2] ) {
                    var s = cells[2].querySelector( 'select' );
                    if ( s ) { classifyWpRole( s ); }
                }
            }

            /* ── Banner content builder ──────────────────────────────────────── */
            function collectWarnings() {
                var warnings = [];
                var mappingBody = document.getElementById( 'hitobito-role-mappings-body' );
                if ( ! mappingBody ) { return warnings; }

                var rows = mappingBody.rows; // HTMLCollection — live, no querySelectorAll needed
                for ( var n = 0; n < rows.length; n++ ) {
                    var row   = rows[ n ];
                    var cells = row.cells;
                    var num   = n + 1;

                    if ( cells[0] ) {
                        var g  = cells[0].querySelector( 'input[type="text"]' );
                        if ( g ) {
                            var gt = tokenize( g.value );
                            if ( gt.some( function ( t ) { return t === '*'; } ) ) {
                                warnings.push( 'Mapping #' + num + ': Group ID is <strong>*</strong> &mdash; applies to <strong>all Hitobito groups</strong>.' );
                            }
                        }
                    }

                    if ( cells[1] ) {
                        var r  = cells[1].querySelector( 'input[type="text"]' );
                        if ( r ) {
                            var rt = tokenize( r.value );
                            if ( rt.some( function ( t ) { return t === '*'; } ) ) {
                                warnings.push( 'Mapping #' + num + ': Role class is <strong>*</strong> &mdash; matches <strong>any Hitobito role</strong>.' );
                            } else if ( rt.some( function ( t ) { return t.indexOf( '*' ) !== -1; } ) ) {
                                warnings.push( 'Mapping #' + num + ': Role class contains a wildcard &mdash; matches <strong>multiple role types</strong>.' );
                            }
                        }
                    }

                    if ( cells[2] ) {
                        var s  = cells[2].querySelector( 'select' );
                        if ( s && s.value === 'administrator' ) {
                            warnings.push( 'Mapping #' + num + ': WordPress role is <strong>Administrator</strong> &mdash; grants <strong>full site control</strong> to matching users.' );
                        }
                    }
                }
                return warnings;
            }

            function updateBanner() {
                var warnings = collectWarnings();
                if ( warnings.length === 0 ) {
                    banner.style.display = 'none';
                    bannerList.innerHTML = '';
                    dismissed = false;
                    return;
                }
                bannerList.innerHTML = warnings
                    .map( function ( w ) { return '<li>' + w + '</li>'; } )
                    .join( '' );
                if ( ! dismissed ) {
                    banner.style.display = '';
                }
            }

            /* ── Attach listeners to the mapping table body ──────────────────── */
            function initMappingBody( mappingBody ) {
                // Classify all rows present at load time.
                var rows = mappingBody.rows;
                for ( var i = 0; i < rows.length; i++ ) { classifyRow( rows[i] ); }
                updateBanner();

                // Live updates as the user types or changes a dropdown.
                mappingBody.addEventListener( 'input', function ( e ) {
                    var row = e.target.closest ? e.target.closest( 'tr' ) : null;
                    if ( ! row ) {
                        // Fallback for very old browsers — walk up manually.
                        var el = e.target;
                        while ( el && el.nodeName !== 'TR' ) { el = el.parentNode; }
                        row = el;
                    }
                    if ( row ) { classifyRow( row ); }
                    dismissed = false;
                    updateBanner();
                } );
                mappingBody.addEventListener( 'change', function ( e ) {
                    var row = e.target.closest ? e.target.closest( 'tr' ) : null;
                    if ( ! row ) {
                        var el = e.target;
                        while ( el && el.nodeName !== 'TR' ) { el = el.parentNode; }
                        row = el;
                    }
                    if ( row ) { classifyRow( row ); }
                    dismissed = false;
                    updateBanner();
                } );

                // Watch for dynamically added rows (via "Add mapping" button).
                var observer = new MutationObserver( function ( mutations ) {
                    mutations.forEach( function ( m ) {
                        m.addedNodes.forEach( function ( node ) {
                            if ( node.nodeName === 'TR' ) { classifyRow( node ); }
                        } );
                    } );
                    dismissed = false;
                    updateBanner();
                } );
                observer.observe( mappingBody, { childList: true } );
            }

            // The Users tab may be hidden on load — run init immediately since
            // querySelector/classList work on hidden elements, but also re-run
            // once when the Users tab is first activated (in case the tab
            // switcher rebuilds the DOM in the future).
            var mappingBody = document.getElementById( 'hitobito-role-mappings-body' );
            if ( mappingBody ) {
                initMappingBody( mappingBody );
            }
        } )();
        </script>

        <?php
        if ( isset( $_GET['debug'] ) ) {
            var_dump( $this->settings->get_values() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        }
    }

    /**
     * Render an iOS-style toggle switch field.
     *
     * ← Hitobito: Custom field renderer for simple_settings toggle.
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_ios_toggle( $field ) {
        $option_name = $this->settings->get_option_name();
        $key = $field['key'];
        $value = isset( $this->settings->{$key} ) ? (bool) $this->settings->{$key} : false;
        ?>
        <div class="hitobito-ios-toggle-wrapper">
            <input type="hidden" name="<?php print esc_attr( $option_name . '[' . $key . ']' ); ?>" value="0">
            <input type="checkbox"
                   id="<?php print esc_attr( $key ); ?>"
                   class="hitobito-ios-toggle"
                   name="<?php print esc_attr( $option_name . '[' . $key . ']' ); ?>"
                   value="1"
                   <?php checked( $value, true ); ?>
                   data-toggle-target="simple-mode">
            <label for="<?php print esc_attr( $key ); ?>" class="hitobito-toggle-switch"></label>
            <label for="<?php print esc_attr( $key ); ?>" style="margin: 0; cursor: pointer;">
                <?php echo $value ? esc_html__( 'Simple Mode (On)', 'daggerhart-openid-connect-generic' ) : esc_html__( 'Advanced Mode (Off)', 'daggerhart-openid-connect-generic' ); ?>
            </label>
        </div>
        <?php
        $this->do_field_description( $field );
    }
}
