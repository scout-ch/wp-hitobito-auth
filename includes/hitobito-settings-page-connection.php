<?php
/**
 * Connection tab — field definitions and renderer.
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
 * Trait Hitobito_Settings_Page_Connection
 *
 * All methods related to the Connection tab:
 *  - Hitobito URL dropdown (simple mode) with auto-derived endpoint fields
 *  - Endpoint URL helpers (base map, suffix map, URL normalisation)
 *  - do_select_custom() renderer
 */
trait Hitobito_Settings_Page_Connection {

    /**
     * Provide select options for the Hitobito URL field.
     *
     * @return array<string,string>
     */
    protected function get_endpoint_url_field_choices() {
        $choices = array(
            'pbs_prod'   => __( 'PRODUCTION MiData [db.scout.ch]',   'daggerhart-openid-connect-generic' ),
            'pbs_test'   => __( 'TEST MiData [pbs.puzzle.ch]',        'daggerhart-openid-connect-generic' ),
            'jubla_prod' => __( 'PRODUCTION jubla.db [db.jubla.ch]',  'daggerhart-openid-connect-generic' ),
            'jubla_test' => __( 'TEST jubla.db [jubla.puzzle.ch]',    'daggerhart-openid-connect-generic' ),
            'custom'     => __( 'Custom URL…',                        'daggerhart-openid-connect-generic' ),
        );
        return apply_filters( 'hitobito_endpoint_url_field_choices', $choices );
    }

    /**
     * Fetch the base URL map, allowing customization through a filter.
     *
     * @return array<string,string>
     */
    protected function get_endpoint_url_base_map() {
        return apply_filters( 'hitobito_endpoint_url_base_map', $this->endpoint_url_base_map );
    }

    /**
     * Provide the suffix map for derived endpoints.
     * ← Note: Still needed by do_select_custom() for rendering hidden fields in HTML.
     *   The actual endpoint derivation is no longer done automatically - users must
     *   click "Auto-configure" button to populate endpoints via auto-discovery.
     *
     * @return array<string,string>
     */
    protected function get_endpoint_suffix_map() {
        return array(
            'endpoint_login'      => 'oauth/authorize',
            'endpoint_userinfo'   => 'oauth/userinfo',
            'endpoint_token'      => 'oauth/token',
            'endpoint_end_session' => 'oidc/logout',
        );
    }

    /**
     * Validate the stored endpoint_url selection.
     * ← Note: Helper method kept for potential future use.
     *
     * @param string $choice Selected key.
     *
     * @return bool
     */
    protected function is_valid_endpoint_url_choice( $choice ) {
        if ( empty( $choice ) ) {
            return false;
        }
        $map = $this->get_endpoint_url_base_map();
        if ( isset( $map[ $choice ] ) ) {
            return true;
        }
        return (bool) filter_var( $this->ensure_url_has_scheme( $choice ), FILTER_VALIDATE_URL );
    }

    /**
     * Guarantee that a URL string includes a scheme, defaulting to https.
     *
     * @param string $url URL to inspect.
     *
     * @return string
     */
    protected function ensure_url_has_scheme( $url ) {
        if ( empty( $url ) ) {
            return '';
        }
        if ( preg_match( '#^[a-z][a-z0-9+\-.]*://#i', $url ) ) {
            return $url;
        }
        return 'https://' . ltrim( $url, '/' );
    }

    /**
     * Render a select field that reveals a custom text input when "Custom URL" is chosen.
     * Also outputs hidden inputs for the derived endpoint_* fields and updates them via JS.
     *
     * @param array<string,mixed> $field Field definition.
     *
     * @return void
     */
    public function do_select_custom( $field ) {
        $option_name        = $this->settings->get_option_name();
        $select_id          = $field['key'];
        $custom_key         = ! empty( $field['custom_key'] )         ? $field['custom_key']         : $select_id . '_custom';
        $custom_value       = ! empty( $field['custom_value'] )       ? $field['custom_value']       : 'custom';
        $custom_label       = ! empty( $field['custom_label'] )       ? $field['custom_label']       : __( 'Custom', 'daggerhart-openid-connect-generic' );
        $custom_placeholder = isset( $field['custom_placeholder'] )   ? $field['custom_placeholder'] : '';
        $disabled           = ( ! empty( $field['disabled'] ) && boolval( $field['disabled'] ) === true );

        $stored_value = isset( $this->settings->{ $select_id } ) ? $this->settings->{ $select_id } : '';

        $display_options = $field['options'];
        if ( ! isset( $display_options[ $custom_value ] ) ) {
            $display_options[ $custom_value ] = $custom_label;
        }

        $select_value   = $stored_value;
        $custom_current = '';
        if ( '' !== $stored_value && ! isset( $display_options[ $stored_value ] ) ) {
            $select_value   = $custom_value;
            $custom_current = $stored_value;
        }

        $custom_input_id    = $custom_key . '_input';
        $is_custom_selected = ( $select_value === $custom_value );
        ?>
        <div class="hitobito-select-custom-wrapper" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <select id="<?php print esc_attr( $select_id ); ?>"
                    name="<?php print esc_attr( $field['name'] ); ?>"
                    class="hitobito-endpoint-select"
                    <?php echo $disabled ? ' disabled' : ''; ?>>
                <?php foreach ( $display_options as $value => $text ) : ?>
                    <option value="<?php print esc_attr( $value ); ?>" <?php selected( $value, $select_value ); ?>><?php print esc_html( $text ); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text"
                   id="<?php print esc_attr( $custom_input_id ); ?>"
                   class="regular-text hitobito-select-custom-input"
                   name="<?php print esc_attr( $option_name . '[' . $custom_key . ']' ); ?>"
                   placeholder="<?php print esc_attr( $custom_placeholder ); ?>"
                   value="<?php print esc_attr( $custom_current ); ?>"
                   <?php echo $disabled ? ' disabled' : ''; ?>
                   style="min-width:260px;<?php echo $is_custom_selected ? '' : 'display:none;'; ?>">
        </div>
        <?php
        // Hidden inputs for derived endpoint_* fields (updated by JS).
        $suffix_map = array();
        if ( 'endpoint_url' === $select_id ) {
            $suffix_map = $this->get_endpoint_suffix_map();
            foreach ( $suffix_map as $target_key => $suffix ) {
                $current_target_value = isset( $this->settings->{ $target_key } ) ? $this->settings->{ $target_key } : '';
                ?>
                <input type="hidden"
                       id="<?php print esc_attr( 'hitobito-hidden-' . $target_key ); ?>"
                       name="<?php print esc_attr( $option_name . '[' . $target_key . ']' ); ?>"
                       value="<?php print esc_attr( $current_target_value ); ?>">
                <?php
            }
        }
        ?>
        <script>
        (function(){
            var selectEl    = document.getElementById('<?php print esc_js( $select_id ); ?>');
            var inputEl     = document.getElementById('<?php print esc_js( $custom_input_id ); ?>');
            var customValue = '<?php print esc_js( $custom_value ); ?>';
            var baseMap     = <?php print wp_json_encode( $this->get_endpoint_url_base_map() ); ?>;
            var suffixMap   = <?php print wp_json_encode( $suffix_map ); ?>;
            var hiddenIds   = {};
            
            // Expose baseMap to window so HitobitoAutoConfig can access it
            window.hitobitoEndpointBaseMap = baseMap;
            
            <?php foreach ( $suffix_map as $target_key => $suffix ) : ?>
            hiddenIds['<?php print esc_js( $target_key ); ?>'] = 'hitobito-hidden-<?php print esc_js( $target_key ); ?>';
            <?php endforeach; ?>

            function toggleCustomInput() {
                if ( inputEl ) {
                    inputEl.style.display = ( selectEl && selectEl.value === customValue ) ? '' : 'none';
                }
            }
            function addScheme( v ) {
                if ( ! v ) { return ''; }
                return /^https?:\/\//i.test( v ) ? v : 'https://' + v;
            }
            // ← Old hidden field updating logic removed - endpoints are now auto-discovered via button
            // The baseMap and suffixMap variables are still made available to window for HitobitoAutoConfig.js
            if ( selectEl ) { selectEl.addEventListener( 'change', toggleCustomInput ); }
            if ( inputEl )  { inputEl.addEventListener( 'input', toggleCustomInput ); }
            toggleCustomInput();
        })();
        </script>
        <?php
        $this->do_field_description( $field );
    }
}






