<?php
/**
 * Role Debug tab — renderer.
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

/**
 * Trait Hitobito_Settings_Page_Debug
 *
 * Renders the "Role Debug" tab content:
 *  - Inspect Roles: list all WP roles, optionally show a specific user's role
 *  - Set User Role: directly assign a WP role to any user
 */
trait Hitobito_Settings_Page_Debug {

    /**
     * Render the inner content of the Role Debug tab.
     *
     * @param string $nonce Pre-generated nonce for the AJAX requests.
     *
     * @return void
     */
    protected function render_debug_tab_content( $nonce ) {
        $all_roles = Hitobito_Role_Mapper::get_all_roles();
        ?>
        <!-- ── Section 1: Inspect Roles ──────────────────────────────────── -->
        <h2 style="margin-top:16px;"><?php esc_html_e( 'Inspect Roles', 'daggerhart-openid-connect-generic' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Lists all WordPress roles on this site. Enter a username to also see their current role.', 'daggerhart-openid-connect-generic' ); ?>
        </p>
        <table class="form-table" role="presentation"><tbody><tr>
            <th scope="row"><label for="hitobito-debug-username"><?php esc_html_e( 'Username', 'daggerhart-openid-connect-generic' ); ?></label></th>
            <td>
                <input type="text" id="hitobito-debug-username" class="regular-text" value="test"
                       placeholder="<?php esc_attr_e( 'e.g. test', 'daggerhart-openid-connect-generic' ); ?>">
                <p class="description"><?php esc_html_e( 'Leave empty to only show all registered roles.', 'daggerhart-openid-connect-generic' ); ?></p>
            </td>
        </tr></tbody></table>
        <p>
            <button type="button" class="button button-primary" id="hitobito-debug-roles-btn">
                <?php esc_html_e( 'Show Roles', 'daggerhart-openid-connect-generic' ); ?>
            </button>
            <span id="hitobito-debug-roles-spinner" class="spinner" style="float:none;vertical-align:middle;visibility:hidden;"></span>
        </p>
        <div id="hitobito-debug-roles-output" style="margin-top:16px;"></div>

        <hr style="margin:32px 0;">

        <!-- ── Section 2: Set Role ────────────────────────────────────────── -->
        <h2><?php esc_html_e( 'Set User Role', 'daggerhart-openid-connect-generic' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Directly assign a WordPress role to any user. This replaces all existing roles.', 'daggerhart-openid-connect-generic' ); ?>
        </p>
        <table class="form-table" role="presentation"><tbody>
            <tr>
                <th scope="row"><label for="hitobito-set-role-username"><?php esc_html_e( 'Username', 'daggerhart-openid-connect-generic' ); ?></label></th>
                <td>
                    <input type="text" id="hitobito-set-role-username" class="regular-text" value="test"
                           placeholder="<?php esc_attr_e( 'e.g. test', 'daggerhart-openid-connect-generic' ); ?>">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hitobito-set-role-slug"><?php esc_html_e( 'New Role', 'daggerhart-openid-connect-generic' ); ?></label></th>
                <td>
                    <select id="hitobito-set-role-slug">
                        <?php foreach ( $all_roles as $slug => $name ) : ?>
                            <option value="<?php echo esc_attr( $slug ); ?>">
                                <?php echo esc_html( translate_user_role( $name ) ); ?> (<?php echo esc_html( $slug ); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
        </tbody></table>
        <p>
            <button type="button" class="button button-primary" id="hitobito-set-role-btn">
                <?php esc_html_e( 'Set Role', 'daggerhart-openid-connect-generic' ); ?>
            </button>
            <span id="hitobito-set-role-spinner" class="spinner" style="float:none;vertical-align:middle;visibility:hidden;"></span>
        </p>
        <div id="hitobito-set-role-output" style="margin-top:12px;"></div>

        <script>
        (function () {
            var nonce = '<?php echo esc_js( $nonce ); ?>';

            /* ── Show Roles ── */
            (function () {
                var btn     = document.getElementById( 'hitobito-debug-roles-btn' );
                var output  = document.getElementById( 'hitobito-debug-roles-output' );
                var spinner = document.getElementById( 'hitobito-debug-roles-spinner' );
                var uInput  = document.getElementById( 'hitobito-debug-username' );
                if ( ! btn ) { return; }
                btn.addEventListener( 'click', function () {
                    btn.disabled = true;
                    output.innerHTML = '';
                    if ( spinner ) { spinner.style.visibility = 'visible'; }
                    var data = new FormData();
                    data.append( 'action',   'hitobito_debug_roles' );
                    data.append( 'nonce',    nonce );
                    data.append( 'username', uInput ? uInput.value.trim() : '' );
                    fetch( ajaxurl, { method: 'POST', body: data } )
                        .then( function ( r ) { return r.json(); } )
                        .then( function ( json ) {
                            output.innerHTML = json.success ? json.data
                                : '<p style="color:#cc0000;"><strong>Error:</strong> ' + ( json.data || 'Unknown error' ) + '</p>';
                        } )
                        .catch( function ( err ) {
                            output.innerHTML = '<p style="color:#cc0000;"><strong>Request failed:</strong> ' + err + '</p>';
                        } )
                        .finally( function () {
                            btn.disabled = false;
                            if ( spinner ) { spinner.style.visibility = 'hidden'; }
                        } );
                } );
            }());

            /* ── Set Role ── */
            (function () {
                var btn     = document.getElementById( 'hitobito-set-role-btn' );
                var output  = document.getElementById( 'hitobito-set-role-output' );
                var spinner = document.getElementById( 'hitobito-set-role-spinner' );
                var uInput  = document.getElementById( 'hitobito-set-role-username' );
                var rSelect = document.getElementById( 'hitobito-set-role-slug' );
                if ( ! btn ) { return; }
                btn.addEventListener( 'click', function () {
                    btn.disabled = true;
                    output.innerHTML = '';
                    if ( spinner ) { spinner.style.visibility = 'visible'; }
                    var data = new FormData();
                    data.append( 'action',    'hitobito_set_user_role' );
                    data.append( 'nonce',     nonce );
                    data.append( 'username',  uInput  ? uInput.value.trim() : '' );
                    data.append( 'role_slug', rSelect ? rSelect.value       : '' );
                    fetch( ajaxurl, { method: 'POST', body: data } )
                        .then( function ( r ) { return r.json(); } )
                        .then( function ( json ) {
                            if ( json.success ) {
                                output.innerHTML = '<p style="color:#007a00;border-left:4px solid #007a00;padding:8px 12px;background:#f0fff0;">&#10004; ' + json.data + '</p>';
                            } else {
                                output.innerHTML = '<p style="color:#cc0000;border-left:4px solid #cc0000;padding:8px 12px;background:#fff0f0;">&#10006; ' + ( json.data || 'Unknown error' ) + '</p>';
                            }
                        } )
                        .catch( function ( err ) {
                            output.innerHTML = '<p style="color:#cc0000;"><strong>Request failed:</strong> ' + err + '</p>';
                        } )
                        .finally( function () {
                            btn.disabled = false;
                            if ( spinner ) { spinner.style.visibility = 'hidden'; }
                        } );
                } );
            }());
        } )();
        </script>
        <?php
    }
}
