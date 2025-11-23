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
        
        // Remove all settings not needed for Hitobito Login
        // Define all settings to remove
        $remove_settings = array('login_type', 'client_id', "asdfgh", "scope");  // Todo: Remove asdfgh
        // Remove all settings from remove settings list
        foreach( $remove_settings as $setting ){
            unset($original_fields[$setting]);
        }

        // Alter original settings
        // $original_fields['setting']['property'] = ..

        // Add Hitobito settings
        $new_fields = array(
            'test_setting'         => array(
                'title'       => __( 'Test Setting', 'daggerhart-openid-connect-generic' ),
                'description' => __( 'This is a test setting', 'daggerhart-openid-connect-generic' ),
                'type'        => 'number',
                //'disabled'    => defined( 'OIDC_LOG_LIMIT' ),
                'section'     => 'client_settings',
            ),
        );

        // Concat original and new settings
        $new_fields = array_merge( $original_fields, $new_fields );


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
