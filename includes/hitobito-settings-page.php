<?php
/**
 * Plugin Admin settings page class.
 *
 * @package   AuthFlow Sync for Hitobito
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
 * AuthFlowSync_Settings_Page class.
 *
 * Tabbed admin settings page for the AuthFlow Sync for Hitobito plugin.
 * Tab-specific logic lives in traits:
 *   AuthFlowSync_Settings_Page_Connection  — Connection tab (endpoint URL helpers, do_select_custom)
 *   AuthFlowSync_Settings_Page_Users       — Users tab (format group, role-mappings table)
 */
class AuthFlowSync_Settings_Page extends AuthFlowSync_Oidc_Settings_Page {

    use AuthFlowSync_Settings_Page_Connection;
    use AuthFlowSync_Settings_Page_Users;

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
        'enable_pkce',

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
     * Settings page tabs definition.
     * Maps tab ID to tab label.
     *
     * @var array<string,string>
     */
    protected $settings_tabs = array(
        'connection'    => 'Connection',
        'users'         => 'Users',
        'button'        => 'Login button',
        'authorization' => 'Authorization',
        'logging'       => 'Logging',
    );

    // ── Registration & Asset Enqueuing ────────────────────────────────────────

    /**
     * Register the settings page and enqueue assets.
     *
     * ← Hitobito: Override to add CSS/JS enqueuing for iOS toggle and auto-config.
     *
     * @param AuthFlowSync_Oidc_Option_Settings $settings Settings instance.
     * @param AuthFlowSync_Oidc_Option_Logger   $logger   Logger instance.
     *
     * @return AuthFlowSync_Settings_Page
     */
    public static function register( AuthFlowSync_Oidc_Option_Settings $settings, AuthFlowSync_Oidc_Option_Logger $logger ) {
        // Create instance and register (parent register doesn't return)
        $settings_page = new static( $settings, $logger );

        // Add our options page to the admin menu.
        add_action( 'admin_menu', array( $settings_page, 'admin_menu' ) );

        // Register our settings.
        add_action( 'admin_init', array( $settings_page, 'admin_init' ) );

        // AJAX: per-user Hitobito ID link/unlink from the Users tab.
        add_action( 'wp_ajax_authflowsync_save_user_identity', array( $settings_page, 'ajax_save_user_identity' ) );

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
        if ( 'settings_page_authflowsync-settings' !== $hook ) {
            return;
        }

        $css_file = __DIR__ . '/../css/hitobito-settings.css';
        $js_file = __DIR__ . '/js/hitobito-settings-page.js';

        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'authflowsync-admin-settings',
                plugins_url( 'css/hitobito-settings.css', dirname( __FILE__ ) ),
                array(),
                filemtime( $css_file )
            );
        }

        // Page behaviour that used to be inline script blocks (tabs, Test
        // Connection, role mapping rows and warnings, Group Explorer, user
        // tables). Enqueued instead, as the WordPress.org review requires.
        $ui_files = array(
            'authflowsync-settings-ui'    => 'includes/js/hitobito-settings-ui.js',
            'authflowsync-settings-users' => 'includes/js/hitobito-settings-users.js',
        );
        foreach ( $ui_files as $handle => $rel ) {
            wp_enqueue_script(
                $handle,
                plugins_url( $rel, dirname( __FILE__ ) ),
                array(),
                filemtime( dirname( __DIR__ ) . '/' . $rel ),
                true
            );
        }
        wp_localize_script(
            'authflowsync-settings-ui',
            'authflowsyncSettingsUi',
            array(
                'i18n' => array(
                    'testing'              => __( 'Testing…', 'authflowsync-hitobito' ),
                    'popupBlocked'         => __( 'Could not open the test window — check your popup blocker.', 'authflowsync-hitobito' ),
                    'explorerOpen'         => __( 'Explore Groups', 'authflowsync-hitobito' ),
                    'explorerClose'        => __( 'Hide Group Explorer', 'authflowsync-hitobito' ),
                    'explorerNoIssuer'     => __( 'Set an Issuer URL on the Connection tab first — the Group Explorer needs it to know which Hitobito wagon to load.', 'authflowsync-hitobito' ),
                    'explorerNotAvailable' => __( 'The Group Explorer app is not available in this install.', 'authflowsync-hitobito' ),
                ),
            )
        );

        // ← Hitobito: Login button tab (colour pickers, media library, preview).
        wp_enqueue_style( 'wp-color-picker' );
        // Admin colour schemes paint the border of every .button, the colour
        // swatches included; keep the swatches neutral (focus ring unchanged).
        wp_add_inline_style(
            'wp-color-picker',
            '#hitobito-settings-form .wp-picker-container .wp-color-result.button:not(:focus){border-color:#8c8f94}'
        );
        wp_enqueue_media();
        wp_enqueue_style(
            AuthFlowSync_Login_Form::STYLE_HANDLE,
            plugins_url( 'css/login-button.css', dirname( __FILE__ ) ),
            array(),
            filemtime( dirname( __DIR__ ) . '/css/login-button.css' )
        );
        wp_enqueue_script(
            'authflowsync-settings-login-button',
            plugins_url( 'includes/js/hitobito-login-button.js', dirname( __FILE__ ) ),
            array( 'jquery', 'wp-color-picker' ),
            filemtime( __DIR__ . '/js/hitobito-login-button.js' ),
            true
        );

        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'authflowsync-settings-page',
                plugins_url( 'includes/js/hitobito-settings-page.js', dirname( __FILE__ ) ),
                // Uses window.authflowsyncActivateTab from the tabs code.
                array( 'authflowsync-settings-ui' ),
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

                case 'color':
                    // ← Hitobito: login button colours
                    $callback = 'do_color_field';
                    break;

                case 'image_url':
                    // ← Hitobito: login button icon
                    $callback = 'do_image_url_field';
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
        foreach ( array( 'nickname_key', 'identify_with_username', 'email_format', 'displayname_format', 'enable_logging', 'link_existing_users', 'link_unverified_users' ) as $key ) {
            if ( isset( $original_fields[ $key ] ) ) {
                $original_fields[ $key ]['hidden'] = true;
            }
        }

        // Shared hint shown once below the user-format group.
        $claim_hint = implode( '<br>', array(
            __( '<strong>Placeholders:</strong> <code>{id}</code> <code>{sub}</code> (same value) <code>{email}</code> <code>{first_name}</code> <code>{last_name}</code> <code>{nickname}</code> <code>{primary_group_id}</code> <code>{language}</code>', 'authflowsync-hitobito' ),
            __( '<strong>Fallback with <code>|</code>:</strong> Separate alternatives with a pipe — the first one that produces a non-empty result is used.<br>Example: <code>{nickname}|{first_name} {last_name}</code> → uses nickname if set, otherwise falls back to first + last name.', 'authflowsync-hitobito' ),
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
                'title'       => __( 'Simple settings', 'authflowsync-hitobito' ),
                'description' => __( 'Toggle to show only simplified settings', 'authflowsync-hitobito' ),
                'type'        => 'ios_toggle',
                'section'     => 'client_settings',
                'hidden'      => true,
            ),
            'endpoint_url' => array(
                'title'              => __( 'Hitobito URL', 'authflowsync-hitobito' ),
                'description'        => __( 'For testing please use: XXX.puzzle.ch/ and for production please use e.g. db.scout.ch', 'authflowsync-hitobito' ),
                'type'               => 'select_custom',
                'options'            => $this->get_endpoint_url_field_choices(),
                'custom_key'         => 'endpoint_url_custom',
                'custom_value'       => 'custom',
                'custom_label'       => __( 'Custom URL', 'authflowsync-hitobito' ),
                'custom_placeholder' => __( 'https://example.com/', 'authflowsync-hitobito' ),
                'disabled'           => defined( 'AUTHFLOWSYNC_ENDPOINT_URL' ),
                'section'            => 'client_settings',
                // Visibility controlled by JavaScript based on toggle state
            ),

            // Users tab
            'hitobito_role_mappings' => array(
                'title'       => __( 'Role mappings', 'authflowsync-hitobito' ),
                'description' => __( 'Each row is a rule: if a Hitobito user\'s group and role class both match, they get the selected WordPress role. Enter one or more Group IDs (e.g. <code>1558, 1559</code>) and one or more Role classes (e.g. <code>Group::Pfadi::Einheitsleitung, Group::Pfadi::Mitleitung</code>) separated by commas, or use <code>*</code> to match anything. Every matching row grants its role; the topmost matching row sets the primary role – so put more specific rules above general ones. If users can match several rows, also install the <a href="https://wordpress.org/plugins/multiple-roles/" target="_blank" rel="noopener noreferrer">Multiple Roles</a> plugin: without it, WordPress shows only one role per user and replaces all of them with that one when a profile is saved.', 'authflowsync-hitobito' ),
                'type'        => 'role_mappings',
                'section'     => 'user_settings',
            ),
            'user_format_group' => array(
                'title'       => __( 'User Field Formatting', 'authflowsync-hitobito' ),
                'description' => $claim_hint,
                'type'        => 'user_format_group',
                'section'     => 'user_settings',
                'fields'      => array(
                    'username_format'    => __( 'Username',     'authflowsync-hitobito' ),
                    'firstname_format'   => __( 'First Name',   'authflowsync-hitobito' ),
                    'lastname_format'    => __( 'Last Name',    'authflowsync-hitobito' ),
                    'nickname_format'    => __( 'Nickname',     'authflowsync-hitobito' ),
                    'displayname_format' => __( 'Display Name', 'authflowsync-hitobito' ),
                    'email_format'       => __( 'Email',        'authflowsync-hitobito' ),
                ),
            ),
            'role_mapping_bypass_users' => array(
                'title'       => __( 'Role Mapping Bypass', 'authflowsync-hitobito' ),
                'description' => __( 'Users selected here are <strong>excluded from automatic role mapping</strong> on every login. Their WordPress roles are left exactly as-is and must be managed manually by an administrator. This is intended for site admins and other privileged accounts that should not be overwritten by Hitobito group/role mappings.<br>Profile fields (name, email, …) are still updated normally from Hitobito data.', 'authflowsync-hitobito' ),
                'type'        => 'bypass_users',
                'section'     => 'user_settings',
            ),
            'user_identity_manager' => array(
                'title'       => __( 'Link / Update Existing Users', 'authflowsync-hitobito' ),
                'description' => __( 'Manually link a WordPress account to a specific Hitobito person by entering their Hitobito ID. On the next login that person will be recognised as this WordPress account and their Hitobito data will be applied to it. Leave the field empty and save to remove a link.', 'authflowsync-hitobito' ),
                'type'        => 'user_identity_manager',
                'section'     => 'user_settings',
            ),

            // Logging tab
            'log_level' => array(
                'title'       => __( 'Logging Level', 'authflowsync-hitobito' ),
                'description' => __( '<strong>Off</strong> — nothing is ever written to the database.<br><strong>Basic</strong> — one structured entry per login: who logged in, which roles were assigned or changed, which profile fields were updated.<br><strong>Verbose</strong> — everything: all OAuth endpoint calls, full token and claim strings (for debugging).', 'authflowsync-hitobito' ),
                'type'        => 'select',
                'options'     => array(
                    '0' => __( 'Off',     'authflowsync-hitobito' ),
                    '1' => __( 'Basic',   'authflowsync-hitobito' ),
                    '2' => __( 'Verbose', 'authflowsync-hitobito' ),
                ),
                'section'     => 'log_settings',
            ),
        );

        // ← Hitobito: the button text lives on the Login button tab.
        if ( isset( $original_fields['login_button_text'] ) ) {
            $original_fields['login_button_text']['section']     = 'login_button_settings';
            $original_fields['login_button_text']['description'] = __( 'Leave empty for "Login with Hitobito".', 'authflowsync-hitobito' );
            $original_fields['login_button_text']['example']     = __( 'Login with MiData', 'authflowsync-hitobito' );
        }
        $new_fields = array_merge( $new_fields, $this->get_login_button_fields() );

        // ← Hitobito: Hide identity_key completely - we use username_format instead.
        // Subject identity is always 'sub' from ID token (hard-coded in upstream client).
        // The identity_key setting only affects username generation, which we override
        // via username_format + our filter_alter_user_claim() injection.
        if ( isset( $original_fields['identity_key'] ) ) {
            $original_fields['identity_key']['hidden'] = true;
        }

        return apply_filters( 'authflowsync-settings-fields', array_merge( $new_fields, $original_fields ) );
    }

    /**
     * Configure the endpoints of a newly selected Hitobito instance.
     *
     * Reads the instance's discovery document (same request and SSRF guard as
     * "Auto-configure"). If that fails, the endpoints are cleared, so
     * AuthFlowSync_Option_Settings::apply_instance_endpoints() uses Hitobito's
     * standard paths of the new instance; never the previous instance's.
     *
     * @param array<string,mixed> $options Sanitized settings about to be saved.
     *
     * @return array<string,mixed>
     */
    protected function apply_instance_selection( array $options ) {
        $base_url = AuthFlowSync_Option_Settings::resolve_instance_base_url( $options['endpoint_url'] );
        if ( '' === $base_url ) {
            return $options;
        }

        $discovered = AuthFlowSync_OpenID_Discovery::discover( $base_url );
        $keys       = array( 'endpoint_login', 'endpoint_token', 'endpoint_userinfo', 'endpoint_end_session', 'endpoint_jwks', 'issuer' );

        foreach ( $keys as $key ) {
            $value           = is_array( $discovered ) && isset( $discovered[ $key ] ) ? (string) $discovered[ $key ] : '';
            $options[ $key ] = 'issuer' === $key ? sanitize_text_field( $value ) : esc_url_raw( $value );
        }

        if ( is_wp_error( $discovered ) ) {
            add_settings_error(
                $this->settings->get_option_name(),
                'endpoint_url',
                sprintf(
                    /* translators: %s: error message of the discovery request. */
                    __( 'The Hitobito instance could not be read (%s). Its standard endpoints are used; check them with "Test Connection".', 'authflowsync-hitobito' ),
                    $discovered->get_error_message()
                ),
                'warning'
            );
        }

        return $options;
    }

    // ── Login button tab ──────────────────────────────────────────────────────

    /**
     * Field definitions of the Login button tab (besides upstream's button text).
     *
     * Ported from wp-hitobito-auth's button style settings: normal and hover
     * colours and an icon. The icon is an image URL (media library), drawn as a
     * mask in the text or icon colour, like upstream's upcoming
     * login_button_icon setting.
     *
     * @return array<string,array<string,mixed>>
     */
    protected function get_login_button_fields() {
        $labels = array(
            'login_button_color_text'             => __( 'Text colour', 'authflowsync-hitobito' ),
            'login_button_color_background'       => __( 'Background colour', 'authflowsync-hitobito' ),
            'login_button_color_border'           => __( 'Border colour', 'authflowsync-hitobito' ),
            'login_button_color_icon'             => __( 'Icon colour', 'authflowsync-hitobito' ),
            'login_button_color_text_hover'       => __( 'Text colour (hover)', 'authflowsync-hitobito' ),
            'login_button_color_background_hover' => __( 'Background colour (hover)', 'authflowsync-hitobito' ),
            'login_button_color_border_hover'     => __( 'Border colour (hover)', 'authflowsync-hitobito' ),
            'login_button_color_icon_hover'       => __( 'Icon colour (hover)', 'authflowsync-hitobito' ),
        );

        $fields = array(
            'login_button_icon' => array(
                'title'       => __( 'Icon', 'authflowsync-hitobito' ),
                'description' => __( 'Optional. An image with a transparent background (SVG or PNG), shown before the text and filled with the icon colour (or the text colour). Choose one from the media library or enter its URL; images on other sites only work if that site allows it (CORS).', 'authflowsync-hitobito' ),
                'type'        => 'image_url',
                'section'     => 'login_button_settings',
            ),
        );

        foreach ( $labels as $key => $title ) {
            $is_hover        = '_hover' === substr( $key, -6 );
            $fields[ $key ] = array(
                'title'       => $title,
                'description' => $is_hover
                    ? __( 'On hover and keyboard focus. Empty: same as the normal colour.', 'authflowsync-hitobito' )
                    : __( 'Empty: the colour of the login page or the theme.', 'authflowsync-hitobito' ),
                'type'        => 'color',
                'section'     => 'login_button_settings',
            );
        }

        return $fields;
    }

    /**
     * Output a colour picker.
     *
     * @param array<string,mixed> $field The settings field definition array.
     *
     * @return void
     */
    public function do_color_field( $field ) {
        $value = sanitize_hex_color( (string) ( $this->settings->{ $field['key'] } ?? '' ) );
        ?>
        <input type="text"
            id="<?php echo esc_attr( $field['key'] ); ?>"
            class="authflowsync-color-field"
            name="<?php echo esc_attr( $field['name'] ); ?>"
            value="<?php echo esc_attr( (string) $value ); ?>">
        <?php
        $this->do_field_description( $field );
    }

    /**
     * Output an image URL field with a media library button.
     *
     * @param array<string,mixed> $field The settings field definition array.
     *
     * @return void
     */
    public function do_image_url_field( $field ) {
        ?>
        <div style="display:flex;gap:8px;align-items:center;">
            <input type="url"
                id="<?php echo esc_attr( $field['key'] ); ?>"
                class="large-text"
                name="<?php echo esc_attr( $field['name'] ); ?>"
                value="<?php echo esc_attr( AuthFlowSync_Login_Form::sanitize_icon_url( $this->settings->{ $field['key'] } ?? '' ) ); ?>">
            <button type="button" class="button authflowsync-media-button"
                data-target="<?php echo esc_attr( $field['key'] ); ?>"
                data-title="<?php esc_attr_e( 'Login button icon', 'authflowsync-hitobito' ); ?>"
                data-button="<?php esc_attr_e( 'Use this image', 'authflowsync-hitobito' ); ?>">
                <?php esc_html_e( 'Media library', 'authflowsync-hitobito' ); ?>
            </button>
        </div>
        <?php
        $this->do_field_description( $field );
    }

    /**
     * Output the live preview of the login button.
     *
     * @return void
     */
    protected function do_login_button_preview() {
        ?>
        <table class="form-table" role="presentation" style="margin-bottom:0;">
            <tr>
                <th scope="row"><?php esc_html_e( 'Preview', 'authflowsync-hitobito' ); ?></th>
                <td>
                    <div id="authflowsync-button-preview" class="authflowsync-login-button" style="text-align:left;">
                        <a href="#" class="button button-large wp-element-button authflowsync-login-button__link">
                            <span class="authflowsync-login-button__icon" aria-hidden="true" hidden></span>
                            <span class="authflowsync-login-button__text" data-default="<?php esc_attr_e( 'Login with Hitobito', 'authflowsync-hitobito' ); ?>"></span>
                        </a>
                    </div>
                    <p class="description">
                        <?php esc_html_e( 'Shown on the WordPress login page and by the [authflowsync_login_button] shortcode. Point at the preview to see the hover colours. Your theme may style the button differently on the site itself.', 'authflowsync-hitobito' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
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

        // ← Hitobito: endpoints derived from the selected instance are shown in
        // the form but are not settings. Storing them would pin them, and a
        // later change of the instance (constant, filter) would be ignored.
        if ( $this->settings instanceof AuthFlowSync_Option_Settings ) {
            foreach ( $this->settings->get_derived_values() as $derived_key => $derived_value ) {
                $current_values[ $derived_key ] = '';
                if ( isset( $options[ $derived_key ] ) && $options[ $derived_key ] === $derived_value ) {
                    $options[ $derived_key ] = '';
                }
            }
        }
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

        // ← Hitobito: login button colours and icon (parent only ran sanitize_text_field()).
        foreach ( array_keys( AuthFlowSync_Login_Form::COLOR_SETTINGS ) as $color_key ) {
            if ( array_key_exists( $color_key, $options ) ) {
                $options[ $color_key ] = (string) sanitize_hex_color( isset( $input[ $color_key ] ) ? trim( (string) $input[ $color_key ] ) : '' );
            }
        }
        if ( array_key_exists( 'login_button_icon', $options ) ) {
            $icon_input = isset( $input['login_button_icon'] ) ? (string) $input['login_button_icon'] : '';
            $options['login_button_icon'] = AuthFlowSync_Login_Form::sanitize_icon_url( $icon_input );
            if ( '' !== trim( $icon_input ) && '' === $options['login_button_icon'] ) {
                add_settings_error(
                    $this->settings->get_option_name(),
                    'login_button_icon',
                    __( 'The login button icon must be an http(s) URL without quotes, brackets or spaces. It was not saved.', 'authflowsync-hitobito' )
                );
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
        // Writes user meta, so check the capability here as well: options.php
        // already did, but this callback also runs on any update_option() call.
        if ( ! empty( $input['bypass_user_ids_submitted'] ) && current_user_can( 'manage_options' ) ) {
            $checked_ids = isset( $input['bypass_user_ids'] ) && is_array( $input['bypass_user_ids'] )
                ? array_map( 'intval', $input['bypass_user_ids'] )
                : array();

            $all_hitobito_users = get_users( array(
                'meta_key' => 'authflowsync-subject-identity',
                'number'   => -1,
                'fields'   => 'ids',
            ) );

            foreach ( $all_hitobito_users as $uid ) {
                $uid = intval( $uid );
                if ( in_array( $uid, $checked_ids, true ) ) {
                    update_user_meta( $uid, 'authflowsync_bypass_role_mapping', '1' );
                } else {
                    delete_user_meta( $uid, 'authflowsync_bypass_role_mapping' );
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

        // ← Hitobito: preselection. Another instance was chosen in simple mode:
        // its endpoints replace the previous instance's, without "Auto-configure".
        if ( $simple_after && isset( $options['endpoint_url'] ) && ( $current_values['endpoint_url'] ?? '' ) !== $options['endpoint_url'] ) {
            $options = $this->apply_instance_selection( $options );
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
            __( 'AuthFlow Sync for Hitobito - Settings', 'authflowsync-hitobito' ),
            __( 'AuthFlow Sync for Hitobito',            'authflowsync-hitobito' ),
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
        check_ajax_referer( 'authflowsync_save_user_identity', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'authflowsync-hitobito' ) );
        }

        $user_id     = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
        $hitobito_id = isset( $_POST['hitobito_id'] ) ? sanitize_text_field( wp_unslash( $_POST['hitobito_id'] ) ) : '';
        $hitobito_id = trim( $hitobito_id );

        if ( ! $user_id || ! get_user_by( 'id', $user_id ) ) {
            wp_send_json_error( __( 'Invalid user.', 'authflowsync-hitobito' ) );
        }

        $meta_key = 'authflowsync-subject-identity';

        if ( '' === $hitobito_id ) {
            delete_user_meta( $user_id, $meta_key );
            wp_send_json_success( array( 'message' => __( 'Link removed.', 'authflowsync-hitobito' ) ) );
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
                    /* translators: %1$s: the Hitobito ID being linked. %2$s: the username it is already linked to. */
                    __( 'Hitobito ID %1$s is already linked to user "%2$s". Remove that link first.', 'authflowsync-hitobito' ),
                    esc_html( $hitobito_id ),
                    esc_html( $existing[0]->user_login )
                ) );
            }

            update_user_meta( $user_id, $meta_key, $hitobito_id );
            wp_send_json_success( array( 'message' => __( 'Saved.', 'authflowsync-hitobito' ) ) );
        }
    }



    /**
     * Output the full tabbed settings page.
     *
     * @return void
     */
    public function settings_page() {
        wp_enqueue_style(
            'daggerhart-authflowsync-admin',
            plugin_dir_url( __DIR__ ) . 'css/styles-admin.css',
            array(),
            AuthFlowSync_Oidc::VERSION,
            'all'
        );

        $redirect_uri = admin_url( 'admin-ajax.php?action=authflowsync-authorize' );
        if ( $this->settings->alternate_redirect_uri ) {
            $redirect_uri = site_url( '/authflowsync-authorize' );
        }

        $tabs = array(
            'connection'    => __( 'Connection',    'authflowsync-hitobito' ),
            'users'         => __( 'Users',         'authflowsync-hitobito' ),
            'button'        => __( 'Login button',  'authflowsync-hitobito' ),
            'authorization' => __( 'Authorization', 'authflowsync-hitobito' ),
            'logging'       => __( 'Logging',       'authflowsync-hitobito' ),
        );

        $section_map = array(
            'connection'    => 'client_settings',
            'users'         => 'user_settings',
            'button'        => 'login_button_settings',
            'authorization' => 'authorization_settings',
            'logging'       => 'log_settings',
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <div id="hitobito-warning-banner"
                 class="hitobito-warning-banner notice notice-warning is-dismissible"
                 style="display:none;"
                 role="alert"
                 aria-live="polite">
                <p>
                    <strong class="hwb-title"><?php esc_html_e( 'Are you sure? The following role mapping settings may be risky:', 'authflowsync-hitobito' ); ?></strong>
                </p>
                <ul id="hitobito-warning-list"></ul>
                <button type="button" class="notice-dismiss" id="hitobito-warning-close">
                    <span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'authflowsync-hitobito' ); ?></span>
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
                                                    data-nonce="<?php echo esc_attr( wp_create_nonce( AuthFlowSync_Connection_Test::NONCE_ACTION ) ); ?>">
                                                <?php esc_html_e( 'Test Connection', 'authflowsync-hitobito' ); ?>
                                            </button>
                                            <span id="hitobito-test-connection-result"></span>
                                        </div>
                                        <p class="description">
                                            <?php esc_html_e( 'Tests the currently saved Client ID, Client Secret and endpoints against Hitobito in a popup — save any changes first.', 'authflowsync-hitobito' ); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        <?php endif; ?>

                        <?php if ( 'button' === $id ) : ?>
                            <?php $this->do_login_button_preview(); ?>
                        <?php endif; ?>

                        <table class="form-table" role="presentation">
                            <?php do_settings_fields( $this->options_page_name, $section_map[ $id ] ); ?>
                        </table>

                        <?php if ( 'logging' === $id && $this->settings->enable_logging ) : ?>
                            <h2><?php esc_html_e( 'Logs', 'authflowsync-hitobito' ); ?></h2>
                            <div id="logger-table-wrapper">
                                <?php echo $this->logger->get_logs_table(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logger escapes all output internally ?>
                            </div>
                        <?php endif; ?>


                    </div>
                <?php endforeach; ?>

                <div id="hitobito-settings-footer" style="padding-top:10px;border-top:1px solid #dcdcde;margin-top:20px;">
                    <p class="description" style="margin-bottom:6px;">
                        <strong><?php esc_html_e( 'Redirect URI', 'authflowsync-hitobito' ); ?></strong>
                        <code><?php echo esc_url( $redirect_uri ); ?></code>
                    </p>
                    <p class="description" style="margin-bottom:12px;">
                        <strong><?php esc_html_e( 'Login Button Shortcode', 'authflowsync-hitobito' ); ?></strong>
                        <code>[authflowsync_login_button]</code>
                    </p>
                    <div id="hitobito-submit-wrap">
                        <?php submit_button(); ?>
                    </div>
                </div>
            </form>
        </div>

        <?php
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
                <?php echo $value ? esc_html__( 'Simple Mode (On)', 'authflowsync-hitobito' ) : esc_html__( 'Advanced Mode (Off)', 'authflowsync-hitobito' ); ?>
            </label>
        </div>
        <?php
        $this->do_field_description( $field );
    }
}
