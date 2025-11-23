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
 *
 * @package OpenID_Connect_Generic
 * @category  Settings
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */
class Hitobito_Settings_Page extends OpenID_Connect_Generic_Settings_Page {

    private $settings;
    private $logger;

    /**
     * Register the settings page (called from plugin init).
     *
     * @param mixed $settings
     * @param mixed $logger
     */
    public static function register( $settings = null, $logger = null ) {
        $instance = new self( $settings, $logger );
        add_action( 'admin_menu', array( $instance, 'add_menu' ) );
    }

    public function __construct( $settings = null, $logger = null ) {
        $this->settings = $settings;
        $this->logger   = $logger;
    }

    public function add_menu() {
        add_options_page(
            __( 'Hitobito Settings', 'daggerhart-openid-connect-generic' ),
            __( 'Hitobito Settings', 'daggerhart-openid-connect-generic' ),
            'manage_options',
            'hitobito-settings',
            array( $this, 'render_settings_page' )
        );
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'daggerhart-openid-connect-generic' ) );
        }

        $tabs    = array(
            'general'  => __( 'General', 'daggerhart-openid-connect-generic' ),
            'advanced' => __( 'Advanced', 'daggerhart-openid-connect-generic' ),
        );
        $current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__( 'Hitobito Settings', 'daggerhart-openid-connect-generic' ) . '</h1>';
        echo '<h2 class="nav-tab-wrapper">';
        foreach ( $tabs as $tab => $name ) {
            $class = ( $tab === $current ) ? ' nav-tab-active' : '';
            $url   = esc_url( add_query_arg( 'tab', $tab, menu_page_url( 'hitobito-settings', false ) ) );
            printf(
                '<a class="nav-tab%s" href="%s">%s</a>',
                esc_attr( $class ),
                $url,
                esc_html( $name )
            );
        }
        echo '</h2>';

        echo '<div class="hitobito-settings-tab-content">';
        switch ( $current ) {
            case 'advanced':
                echo '<p>' . esc_html__( 'Advanced settings go here.', 'daggerhart-openid-connect-generic' ) . '</p>';
                break;
            case 'general':
            default:
                echo '<p>' . esc_html__( 'General settings go here.', 'daggerhart-openid-connect-generic' ) . '</p>';
                break;
        }
        echo '</div>'; // .hitobito-settings-tab-content
        echo '</div>'; // .wrap
    }
}
