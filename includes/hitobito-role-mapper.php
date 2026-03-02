<?php
/**
 * Hitobito Role Mapper – Debug utilities.
 *
 * @package   MiData Auth
 * @category  Debug
 * @author    Swiss Guide and Scout Movement
 * @copyright 2025 Swiss Guide and Scout Movement
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Hitobito_Role_Mapper class.
 *
 * Provides debug utilities for WordPress role inspection and a secured
 * AJAX endpoint that the settings page "Role Debug" button calls.
 */
class Hitobito_Role_Mapper {

    /**
     * Register the AJAX hook. Called from the plugin bootstrap.
     *
     * @return void
     */
    public static function register() {
        add_action( 'wp_ajax_hitobito_debug_roles', array( __CLASS__, 'ajax_debug_roles' ) );
    }

    /**
     * Return all registered WordPress roles as slug => display-name pairs.
     *
     * @return array<string,string>
     */
    public static function get_all_roles() {
        global $wp_roles;
        if ( ! isset( $wp_roles ) ) {
            $wp_roles = new WP_Roles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        }
        return $wp_roles->get_names();
    }

    /**
     * AJAX handler: build and return an HTML snippet with all WP roles and
     * (optionally) the current roles of a specific user plus copy-paste
     * instructions for changing that user's role.
     *
     * Requires the 'manage_options' capability and a valid nonce.
     *
     * @return void
     */
    public static function ajax_debug_roles() {
        check_ajax_referer( 'hitobito_debug_roles', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'daggerhart-openid-connect-generic' ), 403 );
            return;
        }

        $username = isset( $_POST['username'] ) ? sanitize_user( wp_unslash( $_POST['username'] ) ) : '';
        $roles    = self::get_all_roles();

        ob_start();
        ?>
        <h3><?php esc_html_e( 'All Registered WordPress Roles', 'daggerhart-openid-connect-generic' ); ?></h3>
        <table class="widefat striped" style="max-width:640px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Slug (use in code)', 'daggerhart-openid-connect-generic' ); ?></th>
                    <th><?php esc_html_e( 'Display Name', 'daggerhart-openid-connect-generic' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $roles as $slug => $name ) : ?>
                <tr>
                    <td><code><?php echo esc_html( $slug ); ?></code></td>
                    <td><?php echo esc_html( translate_user_role( $name ) ); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ( ! empty( $username ) ) : ?>
            <?php $user = get_user_by( 'login', $username ); ?>

            <?php if ( $user ) : ?>
                <h3>
                    <?php
                    /* translators: %s: WordPress username */
                    printf( esc_html__( 'Current roles of user "%s"', 'daggerhart-openid-connect-generic' ), esc_html( $username ) );
                    ?>
                </h3>
                <p>
                <?php
                $current_roles = (array) $user->roles;
                if ( empty( $current_roles ) ) {
                    echo '<em>' . esc_html__( 'No roles assigned.', 'daggerhart-openid-connect-generic' ) . '</em>';
                } else {
                    foreach ( $current_roles as $r ) {
                        $label = isset( $roles[ $r ] ) ? translate_user_role( $roles[ $r ] ) : $r;
                        echo '<code>' . esc_html( $r ) . '</code> <span style="color:#666">(' . esc_html( $label ) . ')</span>&nbsp; ';
                    }
                }
                ?>
                </p>

                <h3>
                    <?php
                    /* translators: %s: WordPress username */
                    printf( esc_html__( 'How to change the role of "%s"', 'daggerhart-openid-connect-generic' ), esc_html( $username ) );
                    ?>
                </h3>

                <p><strong><?php esc_html_e( 'PHP snippet', 'daggerhart-openid-connect-generic' ); ?></strong>
                <?php esc_html_e( '(paste into a mu-plugin or a one-time script, then remove):', 'daggerhart-openid-connect-generic' ); ?></p>
                <pre style="background:#f6f6f6;border:1px solid #ddd;padding:10px 14px;overflow:auto;font-size:13px;">$user = get_user_by( 'login', '<?php echo esc_html( $username ); ?>' );
if ( $user ) {
    // Replace 'editor' with any slug from the table above.
    $user->set_role( 'editor' );
}</pre>

                <p><strong>WP-CLI</strong> <?php esc_html_e( '(run in your terminal):', 'daggerhart-openid-connect-generic' ); ?></p>
                <pre style="background:#f6f6f6;border:1px solid #ddd;padding:10px 14px;overflow:auto;font-size:13px;">wp user set-role <?php echo esc_html( $username ); ?> editor
# or to add a second role without removing existing ones:
wp user add-role <?php echo esc_html( $username ); ?> editor</pre>

            <?php else : ?>
                <p>
                    <strong style="color:#cc0000;">
                        <?php
                        /* translators: %s: WordPress username */
                        printf( esc_html__( 'User "%s" was not found.', 'daggerhart-openid-connect-generic' ), esc_html( $username ) );
                        ?>
                    </strong>
                </p>
            <?php endif; ?>
        <?php endif; ?>
        <?php
        $html = ob_get_clean();
        wp_send_json_success( $html );
    }
}

