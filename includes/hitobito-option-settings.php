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
 * Hitobito options handling class.
 *
 * This class extends the base OpenID_Connect_Generic_Option_Settings
 * and overrides the option name so Hitobito can store settings in its
 * own option row.
 */
class Hitobito_Option_Settings extends OpenID_Connect_Generic_Option_Settings {

    /**
     * Override the option name so this subclass stores data separately.
     */
    const OPTION_NAME = 'hitobito_settings';

    /**
     * Constructor: provide additional default settings for Hitobito.
     *
     * @param array<mixed> $default_settings  Optional extra defaults to merge.
     * @param bool         $granular_defaults Pass through to parent.
     */
    public function __construct( $default_settings = array(), $granular_defaults = true ) {
        $hitobito_defaults = array(
            // Example test variable exposed in the admin UI.
            'testvariable' => 'test-default',
        );

        // Merge provided defaults so callers can override defaults if needed.
        $defaults = array_replace_recursive( $hitobito_defaults, $default_settings );

        parent::__construct( $defaults, $granular_defaults );
    }
}
