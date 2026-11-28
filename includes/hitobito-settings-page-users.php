<?php
/**
 * Users tab — field renderers and role-mapping helpers.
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
 * Trait Hitobito_Settings_Page_Users
 *
 * All methods related to the Users tab:
 *  - do_user_format_group()   — compact multi-field format-string editor
 *  - do_role_mappings()       — repeater table (Group ID → Role class → WP Role)
 *  - render_role_mapping_row()
 *  - get_wp_role_mapping_choices() / get_role_none_value()
 *  - sanitize_role_mapping_entries()
 */
trait Hitobito_Settings_Page_Users {

    /**
     * Render all user-field format strings as one compact group: a label and
     * input per sub-field, with the shared hint printed once below.
     *
     * @param array<string,mixed> $field Field definition (contains 'fields' sub-array).
     *
     * @return void
     */
    public function do_user_format_group( $field ) {
        $option_name      = $this->settings->get_option_name();
        $sub_fields       = isset( $field['fields'] ) ? $field['fields'] : array();
        $no_update_toggle = array( 'username_format' );
        ?>
        <div class="hitobito-format-group">
            <div class="hfg-header">
                <div class="hfg-header-empty"></div>
                <div class="hfg-header-empty"></div>
                <div class="hfg-header-label">
                    <?php esc_html_e( 'Update on login', 'hitobito-auth' ); ?>
                </div>
            </div>
            <?php foreach ( $sub_fields as $key => $label ) :
                $value      = isset( $this->settings->{$key} ) ? (string) $this->settings->{$key} : '';
                $input_id   = 'hitobito-format-' . esc_attr( $key );
                $update_key = $key . '_update';
                $update_val = isset( $this->settings->{$update_key} ) ? (bool) $this->settings->{$update_key} : true;
                $has_toggle = ! in_array( $key, $no_update_toggle, true );
                ?>
                <div class="hfg-row">
                    <label for="<?php echo $input_id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_attr()'d above. ?>" class="hfg-cell-label">
                        <?php echo esc_html( $label ); ?>
                    </label>
                    <div class="hfg-cell-input">
                        <input type="text"
                               id="<?php echo $input_id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already esc_attr()'d above. ?>"
                               name="<?php echo esc_attr( $option_name . '[' . $key . ']' ); ?>"
                               value="<?php echo esc_attr( $value ); ?>"
                               class="regular-text">
                    </div>
                    <div class="hfg-cell-toggle">
                        <?php if ( $has_toggle ) : ?>
                            <input type="hidden"
                                   name="<?php echo esc_attr( $option_name . '[' . $update_key . ']' ); ?>"
                                   value="0">
                            <input type="checkbox"
                                   id="<?php echo esc_attr( 'hitobito-update-' . $key ); ?>"
                                   name="<?php echo esc_attr( $option_name . '[' . $update_key . ']' ); ?>"
                                   value="1"
                                   <?php checked( $update_val, true ); ?>>
                        <?php else : ?>
                            <span class="hfg-never">
                                <?php esc_html_e( 'never', 'hitobito-auth' ); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="description" style="margin-top:8px;">
            <?php echo wp_kses_post( isset( $field['description'] ) ? $field['description'] : '' ); ?>
        </p>
        <?php
    }

    /**
     * Render the role-mappings repeater table.
     * Rows: Group ID(s) | Role class(es) | WordPress role | Remove button
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_role_mappings( $field ) {
        $option_name = $this->settings->get_option_name();
        $base_name   = $option_name . '[hitobito_role_mappings]';

        $stored = isset( $this->settings->hitobito_role_mappings ) && is_array( $this->settings->hitobito_role_mappings )
            ? array_values( $this->settings->hitobito_role_mappings )
            : array();

        if ( empty( $stored ) ) {
            $stored[] = array( 'group' => '', 'role' => '', 'wp_role' => '' );
        }

        $role_choices = $this->get_wp_role_mapping_choices();
        $next_index   = count( $stored );
        ?>
        <div class="hitobito-role-mappings-field">
            <table class="widefat striped hitobito-role-mappings-table">
                <thead>
                    <tr>
                        <th>
                            <?php esc_html_e( 'Group ID(s)', 'hitobito-auth' ); ?>
                            <br><small><?php esc_html_e( 'comma-separated or *', 'hitobito-auth' ); ?></small>
                        </th>
                        <th>
                            <?php esc_html_e( 'Role class(es)', 'hitobito-auth' ); ?>
                            <br><small><?php esc_html_e( 'comma-separated or *', 'hitobito-auth' ); ?></small>
                        </th>
                        <th><?php esc_html_e( 'WordPress role', 'hitobito-auth' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'hitobito-auth' ); ?></th>
                    </tr>
                </thead>
                <tbody id="hitobito-role-mappings-body" data-next-index="<?php print esc_attr( strval( $next_index ) ); ?>">
                    <?php foreach ( $stored as $index => $mapping ) : ?>
                        <?php $this->render_role_mapping_row( $base_name, $role_choices, $mapping, strval( $index ) ); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p>
                <button type="button" class="button" id="hitobito-add-role-mapping">
                    <?php esc_html_e( 'Add mapping', 'hitobito-auth' ); ?>
                </button>
            </p>
        </div>
        <?php
        $template_html = $this->render_role_mapping_row( $base_name, $role_choices, array( 'group' => '', 'role' => '', 'wp_role' => '' ), '__index__', false );
        ?>
        <script>
        (function(){
            var body = document.getElementById('hitobito-role-mappings-body');
            if ( ! body ) { return; }
            var templateHtml = <?php print wp_json_encode( $template_html ); ?>;
            var addButton = document.getElementById('hitobito-add-role-mapping');

            function addRow() {
                var nextIndex = parseInt( body.getAttribute('data-next-index'), 10 );
                if ( isNaN( nextIndex ) ) { nextIndex = body.children.length; }
                var tmp = document.createElement('tbody');
                tmp.innerHTML = templateHtml.replace(/__index__/g, nextIndex);
                if ( tmp.firstElementChild ) { body.appendChild( tmp.firstElementChild ); }
                body.setAttribute( 'data-next-index', nextIndex + 1 );
            }

            if ( addButton ) {
                addButton.addEventListener( 'click', function( e ) { e.preventDefault(); addRow(); } );
            }
            body.addEventListener( 'click', function( e ) {
                if ( e.target && e.target.classList.contains('hitobito-delete-role-mapping') ) {
                    e.preventDefault();
                    var row = e.target.closest('tr');
                    if ( row ) { row.parentNode.removeChild( row ); }
                }
            });
        })();
        </script>
        <?php
        $this->do_field_description( $field );

        // ── Group Explorer ──────────────────────────────────────────────────
        // Iframe showing a real wagon's group/role tree; src set on first click.
        // git archive skips submodules, so the release build copies the dist/
        // output to assets/ (see release.yml) - the submodule path is only a
        // source-checkout fallback.
        $group_explorer_release_path = dirname( __DIR__ ) . '/assets/hitobito-group-explorer.html';
        $group_explorer_dev_path     = dirname( __DIR__ ) . '/tools/hitobito-group-explorer/dist/hitobito-group-explorer.html';

        if ( file_exists( $group_explorer_release_path ) ) {
            $group_explorer_src = plugins_url( 'assets/hitobito-group-explorer.html', dirname( __FILE__ ) );
        } elseif ( file_exists( $group_explorer_dev_path ) ) {
            $group_explorer_src = plugins_url( 'tools/hitobito-group-explorer/dist/hitobito-group-explorer.html', dirname( __FILE__ ) );
        } else {
            $group_explorer_src = '';
        }
        ?>
        <p style="margin-top:16px;padding-top:12px;border-top:1px solid #dcdcde;">
            <button type="button" class="button" id="hitobito-group-explorer-toggle">
                <?php esc_html_e( 'Explore Groups', 'hitobito-auth' ); ?>
            </button>
        </p>
        <div id="hitobito-group-explorer-error" class="notice notice-error inline" style="display:none;margin:8px 0 12px;max-width:700px;">
            <p id="hitobito-group-explorer-error-text"></p>
        </div>
        <div id="hitobito-group-explorer-wrap" style="display:none;margin-top:8px;">
            <iframe id="hitobito-group-explorer-frame"
                    data-src="<?php echo esc_url( $group_explorer_src ); ?>"
                    style="width:100%;height:700px;border:none;outline:none;background:transparent;"
                    title="<?php esc_attr_e( 'Hitobito Group Explorer', 'hitobito-auth' ); ?>"></iframe>
        </div>
        <script>
        (function(){
            var btn       = document.getElementById('hitobito-group-explorer-toggle');
            var wrap      = document.getElementById('hitobito-group-explorer-wrap');
            var frame     = document.getElementById('hitobito-group-explorer-frame');
            var errorBox  = document.getElementById('hitobito-group-explorer-error');
            var errorText = document.getElementById('hitobito-group-explorer-error-text');
            var issuerField = document.getElementById('issuer');
            if ( ! btn || ! wrap || ! frame || ! errorBox || ! errorText ) { return; }

            var openLabel      = <?php echo wp_json_encode( __( 'Explore Groups', 'hitobito-auth' ) ); ?>;
            var closeLabel     = <?php echo wp_json_encode( __( 'Hide Group Explorer', 'hitobito-auth' ) ); ?>;
            var noIssuerText   = <?php echo wp_json_encode( __( 'Set an Issuer URL on the Connection tab first — the Group Explorer needs it to know which Hitobito wagon to load.', 'hitobito-auth' ) ); ?>;
            var notAvailableText = <?php echo wp_json_encode( __( 'The Group Explorer app is not available in this install.', 'hitobito-auth' ) ); ?>;

            // Bare hostname from the Issuer field: subdomains kept, protocol,
            // port, path and trailing slash stripped. Delegates to the
            // browser's own URL parser instead of hand-rolled regex/slicing
            // so odd input (a path, a query string, a bracketed IPv6 host...)
            // is handled the same way a real browser would handle it.
            function issuerDomain() {
                var raw = ( issuerField ? issuerField.value : '' ).trim();
                if ( ! raw ) { return ''; }
                var withProto = /^https?:\/\//i.test( raw ) ? raw : 'https://' + raw;
                try {
                    return new URL( withProto ).hostname;
                } catch ( e ) {
                    return '';
                }
            }

            function isVisible( el ) {
                return el.style.display !== 'none';
            }

            btn.addEventListener('click', function(){
                if ( isVisible( wrap ) || isVisible( errorBox ) ) {
                    wrap.style.display = 'none';
                    errorBox.style.display = 'none';
                    btn.textContent = openLabel;
                    return;
                }

                if ( ! frame.getAttribute('data-src') ) {
                    errorText.textContent = notAvailableText;
                    errorBox.style.display = '';
                    btn.textContent = closeLabel;
                    return;
                }

                var domain = issuerDomain();

                if ( ! domain ) {
                    errorText.textContent = noIssuerText;
                    errorBox.style.display = '';
                    btn.textContent = closeLabel;
                    return;
                }

                // (Re)load if this is the first open, or the Issuer changed
                // since the iframe was last loaded.
                if ( frame.getAttribute('data-loaded-domain') !== domain ) {
                    var url = new URL( frame.getAttribute('data-src'), window.location.href );
                    url.searchParams.set( 'wagon', domain );
                    url.searchParams.set( 'hideBack', '1' );
                    frame.setAttribute( 'src', url.toString() );
                    frame.setAttribute( 'data-loaded-domain', domain );
                }

                wrap.style.display = '';
                btn.textContent = closeLabel;
            });
        })();
        </script>
        <?php
    }

    /**
     * Output a single mapping table row.
     * When $index is "__index__" the returned markup acts as the JS template.
     *
     * @param string               $base_name    Base field name.
     * @param array<string,string> $role_choices Available WP roles.
     * @param array<string,string> $mapping      Current mapping values.
     * @param string               $index        Row index (or "__index__" for template).
     * @param bool                 $echo         True = echo, false = return string.
     *
     * @return string|null
     */
    protected function render_role_mapping_row( $base_name, array $role_choices, array $mapping, $index, $echo = true ) {
        $group_value   = isset( $mapping['group'] )   ? $mapping['group']           : '';
        $role_value    = isset( $mapping['role'] )    ? $mapping['role']            : '';
        $wp_role_value = isset( $mapping['wp_role'] ) ? $mapping['wp_role']         : '';
        $priority      = isset( $mapping['priority'] ) ? intval( $mapping['priority'] ) : 0;

        if ( $wp_role_value && ! isset( $role_choices[ $wp_role_value ] ) ) {
            $role_choices[ $wp_role_value ] = get_role( $wp_role_value )
                ? sprintf(
                    /* translators: %s: role slug */
                    __( '%s (admin role, not allowed, rule is ignored)', 'hitobito-auth' ),
                    $wp_role_value
                )
                : sprintf(
                    /* translators: %s: role slug */
                    __( '%s (missing)', 'hitobito-auth' ),
                    $wp_role_value
                );
        }

        ob_start();
        ?>
        <tr>
            <td>
                <input type="text"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][group]' ); ?>"
                       value="<?php print esc_attr( $group_value ); ?>"
                       placeholder="<?php esc_attr_e( '1558, 1559 or *', 'hitobito-auth' ); ?>"
                       class="regular-text">
            </td>
            <td>
                <input type="text"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][role]' ); ?>"
                       value="<?php print esc_attr( $role_value ); ?>"
                       placeholder="<?php esc_attr_e( 'Group::Layer::Role, … or *', 'hitobito-auth' ); ?>"
                       class="regular-text">
            </td>
            <td>
                <select name="<?php print esc_attr( $base_name . '[' . $index . '][wp_role]' ); ?>">
                    <?php foreach ( $role_choices as $value => $label ) : ?>
                        <option value="<?php print esc_attr( $value ); ?>" <?php selected( $value, $wp_role_value ); ?>><?php print esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][priority]' ); ?>"
                       value="<?php print esc_attr( strval( $priority ) ); ?>">
            </td>
            <td>
                <button type="button" class="button-link delete hitobito-delete-role-mapping">
                    <?php esc_html_e( 'Remove', 'hitobito-auth' ); ?>
                </button>
            </td>
        </tr>
        <?php
        $html = ob_get_clean();

        if ( $echo ) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above.
            return null;
        }
        return $html;
    }

    /**
     * Provide select options for WordPress roles (used in the mapping dropdown).
     *
     * @return array<string,string>
     */
    protected function get_wp_role_mapping_choices() {
        if ( ! function_exists( 'get_editable_roles' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }

        $roles   = function_exists( 'get_editable_roles' ) ? get_editable_roles() : array();
        $choices = array(
            '' => __( 'Select a role…', 'hitobito-auth' ),
            $this->get_role_none_value() => __( 'No role (None)', 'hitobito-auth' ),
        );

        foreach ( $roles as $slug => $details ) {
            // Admin roles are never offered: no mapping may grant admin rights.
            if ( ! Hitobito_Auth_Flow::is_assignable_role( $slug ) ) {
                continue;
            }
            $choices[ $slug ] = isset( $details['name'] ) ? $details['name'] : $slug;
        }

        $choices = apply_filters( 'hitobito_role_mappings_wp_choices', $choices );

        // Re-check after the filter, so it cannot add an admin role back.
        return array_filter(
            $choices,
            function ( $slug ) {
                return '' === $slug || Hitobito_Auth_Flow::is_assignable_role( $slug );
            },
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Resolve the special "deny access" role value.
     *
     * @return string
     */
    protected function get_role_none_value() {
        return defined( 'Hitobito_Auth_Flow::ROLE_NONE' ) ? constant( 'Hitobito_Auth_Flow::ROLE_NONE' ) : 'none';
    }

    /**
     * Normalize and sanitize submitted role-mapping rows.
     *
     * @param array<int,array<string,mixed>> $entries Submitted rows.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function sanitize_role_mapping_entries( array $entries ) {
        if ( empty( $entries ) ) {
            return array();
        }

        $sanitized = array();
        foreach ( $entries as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            $wp_role = isset( $entry['wp_role'] ) ? sanitize_key( $entry['wp_role'] ) : '';
            if ( '' === $wp_role ) {
                continue;
            }
            if ( ! Hitobito_Auth_Flow::is_assignable_role( $wp_role ) ) {
                add_settings_error(
                    $this->settings->get_option_name(),
                    'hitobito-admin-role-mapping',
                    sprintf(
                        /* translators: %s: role slug */
                        __( 'A role mapping to "%s" was removed: mappings must not grant admin rights.', 'hitobito-auth' ),
                        $wp_role
                    )
                );
                continue;
            }
            $group = isset( $entry['group'] ) ? sanitize_text_field( trim( $entry['group'] ) ) : '';
            $role  = isset( $entry['role'] )  ? sanitize_text_field( trim( $entry['role'] ) )  : '';

            $sanitized[] = array(
                'group'   => $group !== '' ? $group : '*',
                'role'    => $role  !== '' ? $role  : '*',
                'wp_role' => $wp_role,
            );
        }

        // Assign priorities (first row = highest).
        $priority = count( $sanitized );
        foreach ( $sanitized as &$entry ) {
            $entry['priority'] = $priority--;
        }
        unset( $entry );

        return $sanitized;
    }

    /**
     * Render the "Role mapping bypass users" checkbox table.
     *
     * Each Hitobito-linked user gets a row with a checkbox. Checking the box
     * sets wp_usermeta 'hitobito_bypass_role_mapping' = 1 on that user when
     * the settings form is saved.  The auth flow reads that meta directly —
     * nothing is stored in the plugin settings option itself.
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_bypass_users( $field ) {
        $option_name = $this->settings->get_option_name();

        $hitobito_users = get_users( array(
            'meta_key' => 'hitobito-auth-subject-identity',
            'number'   => -1,
            'orderby'  => 'display_name',
            'order'    => 'ASC',
        ) );

        if ( empty( $hitobito_users ) ) {
            echo '<div id="' . esc_attr( $field['key'] ) . '"><p class="description">' . esc_html__( 'No Hitobito-linked users found yet. Users appear here after their first login via Hitobito.', 'hitobito-auth' ) . '</p></div>';
            $this->do_field_description( $field );
            return;
        }

        // Split into bypassed (always shown) and normal (collapsed).
        $bypassed_users = array();
        $normal_users   = array();
        foreach ( $hitobito_users as $wp_user ) {
            if ( get_user_meta( $wp_user->ID, 'hitobito_bypass_role_mapping', true ) ) {
                $bypassed_users[] = $wp_user;
            } else {
                $normal_users[] = $wp_user;
            }
        }

        $cb_name = $option_name . '[bypass_user_ids][]';

        // Helper closure to render a table row.
        $render_row = function( $wp_user, $is_bypassed ) use ( $cb_name, $option_name ) {
            $hid   = get_user_meta( $wp_user->ID, 'hitobito-auth-subject-identity', true );
            $roles = implode( ', ', array_values( $wp_user->roles ) );
            $search_val = mb_strtolower( $wp_user->display_name . ' ' . $wp_user->user_login );
            ?>
            <tr data-search="<?php echo esc_attr( $search_val ); ?>">
                <td style="width:36px;text-align:center;">
                    <input type="checkbox"
                           name="<?php echo esc_attr( $cb_name ); ?>"
                           value="<?php echo esc_attr( $wp_user->ID ); ?>"
                           class="hitobito-bypass-cb"
                           <?php checked( $is_bypassed ); ?>>
                </td>
                <td><?php echo esc_html( $wp_user->display_name ); ?></td>
                <td><code><?php echo esc_html( $wp_user->user_login ); ?></code></td>
                <td><?php echo $hid ? esc_html( $hid ) : '<span style="color:#bbb;">—</span>'; ?></td>
                <td><?php echo $roles ? esc_html( $roles ) : '<span style="color:#bbb;">—</span>'; ?></td>
            </tr>
            <?php
        };

        $thead = function() { ?>
            <thead>
                <tr>
                    <th style="width:36px;"></th>
                    <th><?php esc_html_e( 'User',          'hitobito-auth' ); ?></th>
                    <th><?php esc_html_e( 'Username',      'hitobito-auth' ); ?></th>
                    <th><?php esc_html_e( 'Hitobito ID',   'hitobito-auth' ); ?></th>
                    <th><?php esc_html_e( 'Current roles', 'hitobito-auth' ); ?></th>
                </tr>
            </thead>
        <?php };
        ?>

        <div id="<?php echo esc_attr( $field['key'] ); ?>">

            <?php if ( ! empty( $bypassed_users ) ) : ?>
            <p style="margin:0 0 6px;font-weight:600;font-size:13px;max-width:700px;">
                <?php
                /* translators: %d: number of bypassed users */
                printf( esc_html( _n( '%d user bypasses role mapping', '%d users bypass role mapping', count( $bypassed_users ), 'hitobito-auth' ) ), count( $bypassed_users ) );
                ?>
            </p>
            <table class="widefat striped hitobito-bypass-table" style="margin-bottom:12px;max-width:700px;">
                <?php $thead(); ?>
                <tbody>
                    <?php foreach ( $bypassed_users as $u ) { $render_row( $u, true ); } ?>
                </tbody>
            </table>
            <?php endif; ?>

            <?php if ( ! empty( $normal_users ) ) : ?>
            <details style="border:1px solid #dcdcde;border-radius:2px;max-width:700px;">
                <summary style="padding:8px 12px;cursor:pointer;font-weight:600;font-size:13px;list-style:none;display:flex;align-items:center;gap:6px;">
                    <span style="font-size:11px;color:#646970;">&#9654;</span>
                    <?php
                    printf(
                        /* translators: %d: number of remaining users not already shown above. */
                        esc_html( _n( 'Add bypass for %d other user…', 'Add bypass for %d other users…', count( $normal_users ), 'hitobito-auth' ) ),
                        count( $normal_users )
                    );
                    ?>
                </summary>
                <div style="padding:8px 12px 12px;">
                    <input type="text"
                           class="hitobito-bypass-search"
                           placeholder="<?php esc_attr_e( 'Filter by name or username…', 'hitobito-auth' ); ?>"
                           style="width:100%;margin-bottom:8px;box-sizing:border-box;">
                    <div style="max-height:320px;overflow-y:auto;border:1px solid #dcdcde;">
                        <table class="widefat striped hitobito-bypass-table" id="hitobito-bypass-normal-table" style="border:none;">
                            <?php $thead(); ?>
                            <tbody>
                                <?php foreach ( $normal_users as $u ) { $render_row( $u, false ); } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
            <?php endif; ?>

        </div>

        <!-- Ensures an empty array is submitted when no checkboxes are ticked -->
        <input type="hidden" name="<?php echo esc_attr( $option_name . '[bypass_user_ids_submitted]' ); ?>" value="1">
        <script>
        (function(){
            /* Arrow rotation on toggle */
            document.querySelectorAll( '.hitobito-bypass-table' ).forEach( function( tbl ) {
                var det = tbl.closest( 'details' );
                if ( ! det ) { return; }
                var arrow = det.querySelector( 'summary span' );
                if ( ! arrow ) { return; }
                det.addEventListener( 'toggle', function() {
                    arrow.style.transform = det.open ? 'rotate(90deg)' : '';
                    /* Clear search when closing so it doesn't hide rows next open */
                    if ( ! det.open ) {
                        var s = det.querySelector( '.hitobito-bypass-search' );
                        if ( s ) {
                            s.value = '';
                            det.querySelectorAll( 'tbody tr' ).forEach( function(r){ r.style.display = ''; } );
                        }
                    }
                } );
            } );

            /* Search filter */
            document.querySelectorAll( '.hitobito-bypass-search' ).forEach( function( input ) {
                input.addEventListener( 'input', function() {
                    var q    = input.value.toLowerCase();
                    var det  = input.closest( 'details' );
                    if ( ! det ) { return; }
                    det.querySelectorAll( 'tbody tr' ).forEach( function( row ) {
                        var s = row.getAttribute( 'data-search' ) || '';
                        row.style.display = ( ! q || s.indexOf( q ) !== -1 ) ? '' : 'none';
                    } );
                } );
            } );
        })();
        </script>
        <?php
        $this->do_field_description( $field );
    }

    /**
     * Render the "Link / Update Existing Users" accordion.
     *
     * Lists every WordPress user with an editable Hitobito ID field and a
     * per-row AJAX Save button. Changes are written directly to wp_usermeta
     * (hitobito-auth-subject-identity) without a page reload.
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_user_identity_manager( $field ) {
        $nonce     = wp_create_nonce( 'hitobito_save_user_identity' );
        $meta_key  = 'hitobito-auth-subject-identity';

        $all_users = get_users( array(
            'number'  => -1,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ) );
        ?>
        <div id="<?php echo esc_attr( $field['key'] ); ?>">
        <div class="notice notice-warning inline" style="max-width:700px;margin:0 0 12px 0;padding:10px 14px;background:#fffbeb !important;">
            <p style="margin:0;font-size:13px;">
                <strong style="color:#c5221f;"><?php esc_html_e( 'Warning:', 'hitobito-auth' ); ?></strong>
                <?php esc_html_e( 'Linking a WordPress account to a Hitobito ID means that the next time that Hitobito person logs in, their data will be applied to this WordPress account and they will gain access to it. Setting an incorrect ID can grant another person access to an existing account.', 'hitobito-auth' ); ?>
            </p>
        </div>

        <details style="border:1px solid #dcdcde;border-radius:2px;max-width:700px;">
            <summary style="padding:8px 12px;cursor:pointer;font-weight:600;font-size:13px;list-style:none;display:flex;align-items:center;gap:6px;">
                <span class="huid-arrow" style="font-size:11px;color:#646970;transition:transform .15s;">&#9654;</span>
                <?php printf(
                    /* translators: %d: total number of users listed below. */
                    esc_html( _n( 'Manage Hitobito link for %d user…', 'Manage Hitobito links for %d users…', count( $all_users ), 'hitobito-auth' ) ),
                    count( $all_users )
                ); ?>
            </summary>
            <div style="padding:8px 12px 12px;">
                <input type="text"
                       id="huid-search"
                       placeholder="<?php esc_attr_e( 'Filter by name or username…', 'hitobito-auth' ); ?>"
                       style="width:100%;margin-bottom:8px;box-sizing:border-box;">

                <table class="widefat striped" id="huid-table" style="table-layout:auto;">
                    <thead>
                        <tr>
                            <th style="width:30%;"><?php esc_html_e( 'Display Name',  'hitobito-auth' ); ?></th>
                            <th style="width:25%;"><?php esc_html_e( 'Username',       'hitobito-auth' ); ?></th>
                            <th style="width:20%;"><?php esc_html_e( 'Hitobito ID',    'hitobito-auth' ); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $all_users as $wp_user ) :
                        $hid = get_user_meta( $wp_user->ID, $meta_key, true );
                        ?>
                        <tr data-search="<?php echo esc_attr( mb_strtolower( $wp_user->display_name . ' ' . $wp_user->user_login ) ); ?>">
                            <td><?php echo esc_html( $wp_user->display_name ); ?></td>
                            <td><code><?php echo esc_html( $wp_user->user_login ); ?></code></td>
                            <td>
                                <input type="text"
                                       class="huid-input"
                                       data-user-id="<?php echo esc_attr( $wp_user->ID ); ?>"
                                       data-original="<?php echo esc_attr( $hid ); ?>"
                                       value="<?php echo esc_attr( $hid ); ?>"
                                       placeholder="<?php esc_attr_e( 'not linked', 'hitobito-auth' ); ?>"
                                       style="width:100%;box-sizing:border-box;min-width:80px;">
                            </td>
                            <td style="white-space:nowrap;">
                                <button type="button"
                                        class="button huid-save"
                                        data-user-id="<?php echo esc_attr( $wp_user->ID ); ?>"
                                        data-nonce="<?php echo esc_attr( $nonce ); ?>">
                                    <?php esc_html_e( 'Save', 'hitobito-auth' ); ?>
                                </button>
                                <span class="huid-status" style="margin-left:6px;font-size:12px;"></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        </div>

        <script>
        (function(){
            /* Arrow toggle */
            var det = document.getElementById('huid-table');
            det = det ? det.closest('details') : null;
            if ( det ) {
                var arrow = det.querySelector('.huid-arrow');
                det.addEventListener('toggle', function(){
                    if ( arrow ) { arrow.style.transform = det.open ? 'rotate(90deg)' : ''; }
                });
            }

            /* Client-side search filter */
            var search = document.getElementById('huid-search');
            if ( search ) {
                search.addEventListener('input', function(){
                    var q = search.value.toLowerCase();
                    document.querySelectorAll('#huid-table tbody tr').forEach(function(row){
                        row.style.display = ( ! q || row.getAttribute('data-search').indexOf( q ) !== -1 ) ? '' : 'none';
                    });
                });
            }

            /* Per-row save */
            document.querySelectorAll('.huid-save').forEach(function(btn){
                btn.addEventListener('click', function(){
                    var uid    = btn.getAttribute('data-user-id');
                    var nonce  = btn.getAttribute('data-nonce');
                    var input  = document.querySelector('.huid-input[data-user-id="' + uid + '"]');
                    var status = btn.parentNode.querySelector('.huid-status');
                    if ( ! input ) { return; }

                    var hid = input.value.trim();
                    btn.disabled = true;
                    if ( status ) { status.textContent = '…'; status.style.color = '#646970'; }

                    var fd = new FormData();
                    fd.append('action',      'hitobito_save_user_identity');
                    fd.append('nonce',       nonce);
                    fd.append('user_id',     uid);
                    fd.append('hitobito_id', hid);

                    fetch(ajaxurl, { method: 'POST', body: fd })
                        .then(function(r){ return r.json(); })
                        .then(function(resp){
                            btn.disabled = false;
                            if ( status ) {
                                if ( resp.success ) {
                                    status.textContent = '✓ ' + ( resp.data && resp.data.message ? resp.data.message : 'Saved' );
                                    status.style.color = '#1e7e34';
                                    input.setAttribute('data-original', hid);
                                } else {
                                    status.textContent = '✗ ' + ( resp.data || 'Error' );
                                    status.style.color = '#c5221f';
                                }
                                setTimeout(function(){ status.textContent = ''; }, 4000);
                            }
                        })
                        .catch(function(){
                            btn.disabled = false;
                            if ( status ) { status.textContent = '✗ Error'; status.style.color = '#c5221f'; }
                        });
                });
            });
        })();
        </script>
        <?php
        $this->do_field_description( $field );
    }
}
