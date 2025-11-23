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

/**
 * Hitobito_Settings_Page class.
 *
 * Admin settings page.
 * Changes the original OpenID Connect Generic Settings to fit Hitobito Login
 *
 * @package OpenID_Connect_Generic
 * @category  Settings
 */
class Hitobito_Settings_Page extends OpenID_Connect_Generic_Settings_Page {

    /**
	 * Get the plugin settings fields definition.
	 *
	 * @return array
	 */
    protected function get_settings_fields() {

        /**
         * Simple settings fields have:
         *
         * - title
         * - description
         * - type ( checkbox | text | select )
         * - section - settings/option page section ( client_settings | authorization_settings )
         * - example (optional example will appear beneath description and be wrapped in <code>)
         */
        // Get all original settings
        $original_fields = parent::get_settings_fields();

        // Determine whether we're in "simple settings" mode. Default to true
        // (simple view) if the option is not present yet.
        $saved_options = get_option( $this->settings->get_option_name(), array() );
        $simple_settings_enabled = true;
        if ( isset( $saved_options['simple_settings'] ) ) {
            $simple_settings_enabled = boolval( $saved_options['simple_settings'] );
        }

        // When simple settings are enabled, remove advanced fields to present
        // a reduced settings UI for Hitobito Login. When disabled (unchecked),
        // reveal all original settings.
        if ( $simple_settings_enabled ) {
            // Define all settings to remove in simple mode
            $remove_settings = array(
                'login_type',
                'endpoint_userinfo',
                'endpoint_token',
                'endpoint_end_session',
                'acr_values',
                'identity_key',
                'no_sslverify',
                'http_request_timeout',
                'enforce_privacy',
                'alternate_redirect_uri',
                'nickname_key',
                'email_format',
                'displayname_format',
                'identify_with_username',
                'state_time_limit',
                'token_refresh_enable',
                'link_existing_users',
                'redirect_user_back',
                'redirect_on_logout',
            );

            // Remove all settings from remove settings list
            foreach ( $remove_settings as $setting ) {
                unset( $original_fields[ $setting ] );
            }
        }

        // Alter original settings
        // $original_fields['setting']['property'] = ..

        // Add Hitobito settings. We place our custom fields first so they
        // appear at the top of the settings page.
        $new_fields = array(
            'simple_settings' => array(
                'title'       => __( 'Simple settings', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'Show only the simplified Hitobito settings. Uncheck to reveal all plugin settings.', 'daggerhart-openid-connect-generic' ),
                'type'        => 'checkbox',
                'section'     => 'client_settings',
            ),
            'test_setting' => array(
                'title'       => __( 'Test Setting', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'This is a test setting', 'daggerhart-openid-connect-generic' ),
                'type'        => 'number',
                //'disabled'    => defined( 'OIDC_LOG_LIMIT' ),
                'section'     => 'client_settings',
            ),
        );

        // Concat new and original settings (new ones first so toggle appears at top)
        $new_fields = array_merge( $new_fields, $original_fields );


        return apply_filters( 'openid-connect-generic-settings-fields', $new_fields );

    }

    public function admin_menu()
    {
        add_options_page(
            __('Hitobito Auth - Settings', 'daggerhart-openid-connect-generic'),
            __('Hitobito Auth', 'daggerhart-openid-connect-generic'),
            'manage_options',
            $this->options_page_name,
            array($this, 'settings_page')
        );
    }
}
