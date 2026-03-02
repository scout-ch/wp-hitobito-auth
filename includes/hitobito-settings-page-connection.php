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
     *
     * @return array<string,string>
     */
    protected function get_endpoint_suffix_map() {
        return apply_filters( 'hitobito_endpoint_suffix_map', $this->endpoint_suffix_map );
    }

    /**
     * Validate the stored endpoint_url selection.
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
     * Combine the selected Hitobito URL with the configured relative paths.
     *
     * @param array<string,mixed> $options Sanitized option values (modified by reference).
     *
     * @return void
     */
    protected function apply_endpoint_url_mapping( array &$options ) {
        if ( empty( $options['endpoint_url'] ) ) {
            return;
        }
        $base_map = $this->get_endpoint_url_base_map();
        $base_url = isset( $base_map[ $options['endpoint_url'] ] )
            ? $base_map[ $options['endpoint_url'] ]
            : $options['endpoint_url'];
        $base_url = $this->ensure_url_has_scheme( $base_url );
        if ( empty( $base_url ) ) {
            return;
        }
        foreach ( $this->get_endpoint_suffix_map() as $target_key => $suffix ) {
            if ( ! empty( $suffix ) ) {
                $options[ $target_key ] = $this->combine_base_with_path( $base_url, $suffix );
            }
        }
    }

    /**
     * Build an absolute endpoint URL from a base and relative path.
     *
     * @param string $base_url Base URL.
     * @param string $path     Relative path/slug.
     *
     * @return string
     */
    protected function combine_base_with_path( $base_url, $path ) {
        return rtrim( $base_url, '/' ) . '/' . ltrim( $path, '/' );
    }

    /**
     * Ensure the endpoint_url selection matches the current endpoints when switching to simple view.
     *
     * @param array<string,mixed> $options        Sanitized option values (modified by reference).
     * @param array<string,mixed> $current_values Stored option values before saving.
     *
     * @return void
     */
    protected function sync_endpoint_url_selection( array &$options, array $current_values ) {
        if ( ! empty( $options['endpoint_url'] ) && $this->is_valid_endpoint_url_choice( $options['endpoint_url'] ) ) {
            return;
        }
        $guess = $this->guess_endpoint_url_base( array_merge( $current_values, $options ) );
        if ( ! empty( $guess['key'] ) ) {
            $options['endpoint_url'] = $guess['key'];
            return;
        }
        if ( ! empty( $guess['base'] ) ) {
            $options['endpoint_url'] = $guess['base'];
        }
    }

    /**
     * Attempt to match stored endpoints to a known base or extract a custom base.
     *
     * @param array<string,mixed> $values Option values to inspect.
     *
     * @return array{key:string|null,base:string}
     */
    protected function guess_endpoint_url_base( array $values ) {
        $suffix_map = $this->get_endpoint_suffix_map();
        $base_map   = $this->get_endpoint_url_base_map();

        $endpoints = array();
        foreach ( $suffix_map as $target_key => $suffix ) {
            if ( ! empty( $values[ $target_key ] ) ) {
                $endpoints[ $target_key ] = $values[ $target_key ];
            }
        }
        if ( empty( $endpoints ) ) {
            return array( 'key' => null, 'base' => '' );
        }

        foreach ( $base_map as $map_key => $base_url ) {
            $matches = true;
            foreach ( $endpoints as $target_key => $endpoint_url ) {
                $expected = $this->combine_base_with_path( $base_url, $suffix_map[ $target_key ] );
                if ( ! $this->urls_match( $expected, $endpoint_url ) ) {
                    $matches = false;
                    break;
                }
            }
            if ( $matches ) {
                return array( 'key' => $map_key, 'base' => $base_url );
            }
        }

        if ( ! empty( $endpoints['endpoint_login'] ) ) {
            $base = $this->extract_base_from_endpoint(
                $endpoints['endpoint_login'],
                isset( $suffix_map['endpoint_login'] ) ? $suffix_map['endpoint_login'] : ''
            );
            if ( ! empty( $base ) ) {
                return array( 'key' => null, 'base' => $base );
            }
        }

        return array( 'key' => null, 'base' => '' );
    }

    /**
     * Remove a suffix path from a full endpoint URL to recover the base.
     *
     * @param string $endpoint_url Endpoint URL.
     * @param string $suffix       Relative suffix appended to the base.
     *
     * @return string
     */
    protected function extract_base_from_endpoint( $endpoint_url, $suffix ) {
        if ( empty( $endpoint_url ) ) {
            return '';
        }
        $normalized = rtrim( $this->ensure_url_has_scheme( $endpoint_url ), '/' );
        $suffix     = ltrim( strval( $suffix ), '/' );
        if ( ! empty( $suffix ) ) {
            $with_slash = '/' . $suffix;
            if ( substr_compare( $normalized, $with_slash, -strlen( $with_slash ), strlen( $with_slash ), true ) === 0 ) {
                $normalized = substr( $normalized, 0, -strlen( $with_slash ) );
            }
        }
        return rtrim( $normalized, '/' ) . '/';
    }

    /**
     * Determine whether two URLs are equivalent (ignoring trailing slashes and schemes).
     *
     * @param string $url_a First URL.
     * @param string $url_b Second URL.
     *
     * @return bool
     */
    protected function urls_match( $url_a, $url_b ) {
        return $this->normalize_url_for_comparison( $url_a ) === $this->normalize_url_for_comparison( $url_b );
    }

    /**
     * Normalize a URL for comparison.
     *
     * @param string $url URL to normalize.
     *
     * @return string
     */
    protected function normalize_url_for_comparison( $url ) {
        if ( empty( $url ) ) {
            return '';
        }
        return rtrim( $this->ensure_url_has_scheme( $url ), '/' );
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
            <!-- ← Hitobito: Auto-configure button for OpenID endpoint discovery -->
            <button type="button" 
                    id="hitobito-fetch-config-btn" 
                    class="button" 
                    style="white-space:nowrap;">
                Auto-configure
            </button>
        </div>
        <!-- ← Hitobito: Status message area for auto-config results -->
        <div id="hitobito-config-status" style="margin-top:8px;min-height:20px;font-size:13px;"></div>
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
            function updateHiddenFields() {
                if ( ! selectEl ) { return; }
                var base = baseMap.hasOwnProperty( selectEl.value ) ? baseMap[ selectEl.value ]
                         : ( selectEl.value === customValue ? ( inputEl ? inputEl.value : '' ) : selectEl.value );
                base = addScheme( base );
                var normalizedBase = base.replace( /\/+$/, '' ) + '/';
                if ( ! normalizedBase ) { return; }
                Object.keys( suffixMap ).forEach( function( key ) {
                    var el = document.getElementById( hiddenIds[ key ] );
                    if ( el ) { el.value = normalizedBase + suffixMap[ key ].replace( /^\/+/, '' ); }
                } );
            }
            if ( selectEl ) { selectEl.addEventListener( 'change', function(){ toggleCustomInput(); updateHiddenFields(); } ); }
            if ( inputEl )  { inputEl.addEventListener( 'input', updateHiddenFields ); }
            toggleCustomInput();
            updateHiddenFields();
        })();
        </script>
        <?php
        $this->do_field_description( $field );
    }
}

