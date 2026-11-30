<?php
/**
 * Users tab — field renderers and role-mapping helpers.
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

/**
 * Trait AuthFlowSync_Settings_Page_Users
 *
 * All methods related to the Users tab:
 *  - do_user_format_group()   — compact multi-field format-string editor
 *  - do_role_mappings()       — repeater table (Group ID → Role class → WP Role)
 *  - render_role_mapping_row()
 *  - get_wp_role_mapping_choices() / get_role_none_value()
 *  - sanitize_role_mapping_entries()
 */
trait AuthFlowSync_Settings_Page_Users {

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
                    <?php esc_html_e( 'Update on login', 'authflowsync-hitobito' ); ?>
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
                                <?php esc_html_e( 'never', 'authflowsync-hitobito' ); ?>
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
        // Blank row for "Add mapping"; read by hitobito-settings-users.js.
        $template_html = $this->render_role_mapping_row( $base_name, $role_choices, array( 'group' => '', 'role' => '', 'wp_role' => '' ), '__index__', false );
        ?>
        <div class="hitobito-role-mappings-field">
            <table class="widefat striped hitobito-role-mappings-table">
                <thead>
                    <tr>
                        <th>
                            <?php esc_html_e( 'Group ID(s)', 'authflowsync-hitobito' ); ?>
                            <br><small><?php esc_html_e( 'comma-separated or *', 'authflowsync-hitobito' ); ?></small>
                        </th>
                        <th>
                            <?php esc_html_e( 'Role class(es)', 'authflowsync-hitobito' ); ?>
                            <br><small><?php esc_html_e( 'comma-separated or *', 'authflowsync-hitobito' ); ?></small>
                        </th>
                        <th><?php esc_html_e( 'WordPress role', 'authflowsync-hitobito' ); ?></th>
                        <th><?php esc_html_e( 'Actions', 'authflowsync-hitobito' ); ?></th>
                    </tr>
                </thead>
                <tbody id="hitobito-role-mappings-body" data-next-index="<?php print esc_attr( strval( $next_index ) ); ?>" data-row-template="<?php print esc_attr( $template_html ); ?>">
                    <?php foreach ( $stored as $index => $mapping ) : ?>
                        <?php $this->render_role_mapping_row( $base_name, $role_choices, $mapping, strval( $index ) ); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <input type="hidden" name="<?php print esc_attr( $option_name . '[hitobito_role_mappings_submitted]' ); ?>" value="1">
            <p>
                <button type="button" class="button" id="hitobito-add-role-mapping">
                    <?php esc_html_e( 'Add mapping', 'authflowsync-hitobito' ); ?>
                </button>
            </p>
        </div>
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
                <?php esc_html_e( 'Explore Groups', 'authflowsync-hitobito' ); ?>
            </button>
        </p>
        <div id="hitobito-group-explorer-error" class="notice notice-error inline" style="display:none;margin:8px 0 12px;max-width:700px;">
            <p id="hitobito-group-explorer-error-text"></p>
        </div>
        <div id="hitobito-group-explorer-wrap" style="display:none;margin-top:8px;">
            <iframe id="hitobito-group-explorer-frame"
                    data-src="<?php echo esc_url( $group_explorer_src ); ?>"
                    style="width:100%;height:700px;border:none;outline:none;background:transparent;"
                    title="<?php esc_attr_e( 'Hitobito Group Explorer', 'authflowsync-hitobito' ); ?>"></iframe>
        </div>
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
            $role_choices[ $wp_role_value ] = sprintf(
                /* translators: %s: role slug */
                __( '%s (missing)', 'authflowsync-hitobito' ),
                $wp_role_value
            );
        }

        // A rule saved before privileged roles were refused: shown, marked,
        // ignored at login and removed on the next save.
        $stored_privileged = '' !== $wp_role_value && AuthFlowSync_Role_Guard::is_privileged_role( $wp_role_value );

        ob_start();
        ?>
        <tr<?php echo $stored_privileged ? ' class="hitobito-mapping-privileged"' : ''; ?>>
            <td>
                <input type="text"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][group]' ); ?>"
                       value="<?php print esc_attr( $group_value ); ?>"
                       placeholder="<?php esc_attr_e( '1558, 1559 or *', 'authflowsync-hitobito' ); ?>"
                       class="regular-text">
            </td>
            <td>
                <input type="text"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][role]' ); ?>"
                       value="<?php print esc_attr( $role_value ); ?>"
                       placeholder="<?php esc_attr_e( 'Group::Layer::Role, … or *', 'authflowsync-hitobito' ); ?>"
                       class="regular-text">
            </td>
            <td>
                <select name="<?php print esc_attr( $base_name . '[' . $index . '][wp_role]' ); ?>">
                    <?php foreach ( $this->group_role_choices( $role_choices ) as $group_label => $options ) : ?>
                        <?php if ( '' !== $group_label ) : ?>
                        <optgroup label="<?php print esc_attr( $group_label ); ?>">
                        <?php endif; ?>
                        <?php foreach ( $options as $value => $label ) : ?>
                            <?php $privileged = AuthFlowSync_Role_Guard::is_privileged_role( (string) $value ); ?>
                            <option value="<?php print esc_attr( $value ); ?>"
                                <?php selected( $value, $wp_role_value ); ?>
                                <?php disabled( $privileged ); ?>
                                data-impact="<?php print esc_attr( AuthFlowSync_Role_Guard::impact_of( (string) $value ) ); ?>"
                                <?php echo $privileged ? 'data-privileged="1"' : ''; ?>><?php print esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                        <?php if ( '' !== $group_label ) : ?>
                        </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <?php if ( $stored_privileged ) : ?>
                    <p class="hitobito-mapping-privileged-note">
                        <?php esc_html_e( 'This role has admin rights. The rule is ignored at login and removed when you save.', 'authflowsync-hitobito' ); ?>
                    </p>
                <?php endif; ?>
                <input type="hidden"
                       name="<?php print esc_attr( $base_name . '[' . $index . '][priority]' ); ?>"
                       value="<?php print esc_attr( strval( $priority ) ); ?>">
            </td>
            <td>
                <button type="button" class="button-link delete hitobito-delete-role-mapping">
                    <?php esc_html_e( 'Remove', 'authflowsync-hitobito' ); ?>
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
            ''                                   => __( 'Select…', 'authflowsync-hitobito' ),
            AuthFlowSync_Auth_Flow::ROLE_NO_ROLE => __( 'No role (no rights)', 'authflowsync-hitobito' ),
            AuthFlowSync_Auth_Flow::ROLE_DECLINE => __( 'Decline login (no account)', 'authflowsync-hitobito' ),
        );

        // Assignable roles first, privileged ones (shown greyed out) last.
        $privileged = array();
        foreach ( $roles as $slug => $details ) {
            $name = isset( $details['name'] ) ? translate_user_role( $details['name'] ) : $slug;
            if ( AuthFlowSync_Role_Guard::is_privileged_role( $slug ) ) {
                $privileged[ $slug ] = $name;
            } else {
                $choices[ $slug ] = $name;
            }
        }
        $choices = array_merge( $choices, $privileged );

        $choices = apply_filters( 'authflowsync_role_mappings_wp_choices', $choices );

        // A filter may add roles in any order: keep privileged ones last.
        uksort(
            $choices,
            function ( $a, $b ) {
                return (int) AuthFlowSync_Role_Guard::is_privileged_role( (string) $a ) - (int) AuthFlowSync_Role_Guard::is_privileged_role( (string) $b );
            }
        );

        return $choices;
    }

    /**
     * Resolve the special "deny access" role value.
     *
     * @deprecated Use AuthFlowSync_Auth_Flow::ROLE_DECLINE.
     *
     * @return string
     */
    protected function get_role_none_value() {
        return AuthFlowSync_Auth_Flow::ROLE_DECLINE;
    }

    /**
     * Sort the dropdown choices into labelled groups: the placeholder (no
     * group), the two special targets, WordPress roles, and roles with admin
     * rights (shown, but disabled).
     *
     * @param array<string,string> $role_choices Value => label.
     *
     * @return array<string,array<string,string>> Group label => (value => label).
     */
    protected function group_role_choices( array $role_choices ) {
        $groups = array(
            ''                                                     => array(),
            __( 'Login', 'authflowsync-hitobito' )                 => array(),
            __( 'WordPress role', 'authflowsync-hitobito' )        => array(),
            __( 'Not assignable (admin rights)', 'authflowsync-hitobito' ) => array(),
        );
        $keys = array_keys( $groups );

        foreach ( $role_choices as $value => $label ) {
            $value = (string) $value;
            if ( '' === $value ) {
                $groups[ $keys[0] ][ $value ] = $label;
            } elseif ( AuthFlowSync_Role_Guard::is_special_target( $value ) ) {
                $groups[ $keys[1] ][ $value ] = $label;
            } elseif ( AuthFlowSync_Role_Guard::is_privileged_role( $value ) ) {
                $groups[ $keys[3] ][ $value ] = $label;
            } else {
                $groups[ $keys[2] ][ $value ] = $label;
            }
        }

        return array_filter( $groups );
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
        $row       = 0;
        foreach ( $entries as $entry ) {
            if ( ! is_array( $entry ) ) {
                continue;
            }
            ++$row;
            $wp_role = isset( $entry['wp_role'] ) ? sanitize_key( $entry['wp_role'] ) : '';
            if ( '' === $wp_role ) {
                continue;
            }
            // Never store a rule that grants a privileged role.
            if ( AuthFlowSync_Role_Guard::is_privileged_role( $wp_role ) ) {
                add_settings_error(
                    $this->settings->get_option_name(),
                    'authflowsync-privileged-role-mapping',
                    sprintf(
                        /* translators: 1: row number, 2: role slug, 3: capability */
                        __( 'Role mapping #%1$d was not saved: the role "%2$s" has admin rights (%3$s). Rules can only assign roles without admin rights.', 'authflowsync-hitobito' ),
                        $row,
                        $wp_role,
                        AuthFlowSync_Role_Guard::privileged_capability_of_role( $wp_role )
                    ),
                    'error'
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
     * Render the "Link / Update Existing Users" accordion.
     *
     * Lists every WordPress user with an editable Hitobito ID field and a
     * per-row AJAX Save button. Changes are written directly to wp_usermeta
     * (authflowsync-subject-identity) without a page reload.
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_user_identity_manager( $field ) {
        $nonce     = wp_create_nonce( 'authflowsync_save_user_identity' );
        $meta_key  = 'authflowsync-subject-identity';

        $all_users = get_users( array(
            'number'  => -1,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ) );
        ?>
        <div id="<?php echo esc_attr( $field['key'] ); ?>">
        <div class="notice notice-warning inline" style="max-width:700px;margin:0 0 12px 0;padding:10px 14px;background:#fffbeb !important;">
            <p style="margin:0;font-size:13px;">
                <strong style="color:#c5221f;"><?php esc_html_e( 'Warning:', 'authflowsync-hitobito' ); ?></strong>
                <?php esc_html_e( 'Linking a WordPress account to a Hitobito ID means that the next time that Hitobito person logs in, their data will be applied to this WordPress account and they will gain access to it. Setting an incorrect ID can grant another person access to an existing account.', 'authflowsync-hitobito' ); ?>
            </p>
        </div>

        <details style="border:1px solid #dcdcde;border-radius:2px;max-width:700px;">
            <summary style="padding:8px 12px;cursor:pointer;font-weight:600;font-size:13px;list-style:none;display:flex;align-items:center;gap:6px;">
                <span class="huid-arrow" style="font-size:11px;color:#646970;transition:transform .15s;">&#9654;</span>
                <?php printf(
                    /* translators: %d: total number of users listed below. */
                    esc_html( _n( 'Manage Hitobito link for %d user…', 'Manage Hitobito links for %d users…', count( $all_users ), 'authflowsync-hitobito' ) ),
                    count( $all_users )
                ); ?>
            </summary>
            <div style="padding:8px 12px 12px;">
                <input type="text"
                       id="huid-search"
                       placeholder="<?php esc_attr_e( 'Filter by name or username…', 'authflowsync-hitobito' ); ?>"
                       style="width:100%;margin-bottom:8px;box-sizing:border-box;">

                <table class="widefat striped" id="huid-table" style="table-layout:auto;">
                    <thead>
                        <tr>
                            <th style="width:30%;"><?php esc_html_e( 'Display Name',  'authflowsync-hitobito' ); ?></th>
                            <th style="width:25%;"><?php esc_html_e( 'Username',       'authflowsync-hitobito' ); ?></th>
                            <th style="width:20%;"><?php esc_html_e( 'Hitobito ID',    'authflowsync-hitobito' ); ?></th>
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
                                       placeholder="<?php esc_attr_e( 'not linked', 'authflowsync-hitobito' ); ?>"
                                       style="width:100%;box-sizing:border-box;min-width:80px;">
                            </td>
                            <td style="white-space:nowrap;">
                                <button type="button"
                                        class="button huid-save"
                                        data-user-id="<?php echo esc_attr( $wp_user->ID ); ?>"
                                        data-nonce="<?php echo esc_attr( $nonce ); ?>">
                                    <?php esc_html_e( 'Save', 'authflowsync-hitobito' ); ?>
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

        <?php
        $this->do_field_description( $field );
    }
}
