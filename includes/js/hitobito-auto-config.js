/**
 * Hitobito OpenID Connect Auto-configuration
 *
 * JavaScript UI for discovering and auto-configuring OpenID Connect endpoints
 * from a Hitobito base URL using the standard .well-known endpoint.
 *
 * @package   MiData Auth
 * @category  Settings
 * @author    Pfadi Laupen
 * @copyright 2025 Pfadi Laupen
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

(function() {
	'use strict';

	/**
	 * Auto-configuration controller
	 */
	const HitobitoAutoConfig = {
		/**
		 * Initialize the auto-configuration UI.
		 */
		init: function() {
			const endpointUrlField = document.getElementById( 'endpoint_url_select' );
			const customInput = document.querySelector( '.hitobito-select-custom-input' );

			if ( ! endpointUrlField ) {
				return;
			}

			// Create and insert the fetch button after the endpoint URL select.
			this.createFetchButton( endpointUrlField, customInput );

			// Listen for URL changes to enable/disable button.
			endpointUrlField.addEventListener( 'change', this.handleSelectChange.bind( this ) );
			if ( customInput ) {
				customInput.addEventListener( 'input', this.handleCustomInputChange.bind( this ) );
			}
		},

		/**
		 * Create and insert the fetch button.
		 *
		 * @param {Element} selectElement The endpoint URL select element.
		 * @param {Element} customInput The custom URL input element.
		 */
		createFetchButton: function( selectElement, customInput ) {
			const container = selectElement.closest( '.hitobito-select-custom-wrapper' );

			if ( ! container ) {
				return;
			}

			// Create button wrapper.
			const buttonWrapper = document.createElement( 'div' );
			buttonWrapper.className = 'hitobito-auto-config-wrapper';
			buttonWrapper.style.display = 'flex';
			buttonWrapper.style.gap = '8px';
			buttonWrapper.style.alignItems = 'center';

			// Create button.
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.id = 'hitobito-fetch-config-btn';
			button.className = 'button';
			button.textContent = 'Auto-configure';
			button.title = 'Fetch OpenID Connect configuration from Hitobito';
			button.addEventListener( 'click', this.handleFetchClick.bind( this ) );

			// Create spinner (hidden by default).
			const spinner = document.createElement( 'span' );
			spinner.id = 'hitobito-config-spinner';
			spinner.className = 'spinner';
			spinner.style.display = 'none';
			spinner.style.float = 'none';
			spinner.style.width = '20px';
			spinner.style.height = '20px';

			// Create status message.
			const status = document.createElement( 'div' );
			status.id = 'hitobito-config-status';
			status.style.minHeight = '24px';
			status.style.fontSize = '13px';
			status.style.marginTop = '4px';

			// Insert button and status.
			buttonWrapper.appendChild( button );
			buttonWrapper.appendChild( spinner );
			container.appendChild( buttonWrapper );
			container.parentNode.insertBefore( status, container.nextSibling );

			// Store references for later.
			this.button = button;
			this.spinner = spinner;
			this.status = status;
			this.selectElement = selectElement;
			this.customInput = customInput;
		},

		/**
		 * Handle fetch button click.
		 *
		 * @param {Event} e The click event.
		 */
		handleFetchClick: function( e ) {
			e.preventDefault();

			const url = this.getSelectedUrl();

			if ( ! url ) {
				this.showError( 'Please select or enter a Hitobito URL first.' );
				return;
			}

			this.fetchConfiguration( url );
		},

		/**
		 * Get the currently selected or entered URL.
		 *
		 * @returns {string} The Hitobito base URL, or empty string.
		 */
		getSelectedUrl: function() {
			const selectValue = this.selectElement.value;

			if ( 'custom' === selectValue ) {
				return this.customInput ? this.customInput.value.trim() : '';
			}

			// For predefined options, might need to map to base URLs.
			// Or return empty if using old hardcoded approach.
			return selectValue && 'custom' !== selectValue ? selectValue : '';
		},

		/**
		 * Fetch OpenID Connect configuration from the base URL.
		 *
		 * @param {string} baseUrl The Hitobito base URL.
		 */
		fetchConfiguration: function( baseUrl ) {
			this.button.disabled = true;
			this.spinner.style.display = 'inline-block';
			this.clearStatus();

			const data = new FormData();
			data.append( 'action', 'hitobito_discover_endpoints' );
			// Get nonce from localized script data (passed via wp_localize_script).
			data.append( 'nonce', ( window.hitobitoConfig && window.hitobitoConfig.nonce ) || '' );
			data.append( 'base_url', baseUrl );

			fetch( ajaxurl, {
				method: 'POST',
				body: data,
			} )
				.then( ( response ) => response.json() )
				.then( ( result ) => {
					if ( result.success ) {
						this.applyConfiguration( result.data.endpoints );
						this.showSuccess( 'Configuration auto-configured successfully!' );
					} else {
						this.showError( result.data.message || 'Failed to fetch configuration.' );
					}
				} )
				.catch( ( error ) => {
					this.showError( 'Network error: ' + error.message );
				} )
				.finally( () => {
					this.button.disabled = false;
					this.spinner.style.display = 'none';
				} );
		},

		/**
		 * Apply discovered configuration to form fields.
		 *
		 * @param {Object} endpoints The discovered endpoints object.
		 */
		applyConfiguration: function( endpoints ) {
			const formElement = document.querySelector( 'form' );

			if ( ! formElement ) {
				return;
			}

			// Map discovered endpoints to form fields.
			const fieldMap = {
				endpoint_login: 'endpoint_login',
				endpoint_token: 'endpoint_token',
				endpoint_userinfo: 'endpoint_userinfo',
				issuer: 'issuer',
				endpoint_jwks: 'endpoint_jwks',
			};

			for ( const [ key, fieldName ] of Object.entries( fieldMap ) ) {
				if ( endpoints[ key ] ) {
					const field = formElement.elements[ 'openid_connect_generic_settings[' + fieldName + ']' ];

					if ( field ) {
						field.value = endpoints[ key ];

						// Trigger change event to update dependent fields.
						const event = new Event( 'change', { bubbles: true } );
						field.dispatchEvent( event );
					}
				}
			}
		},

		/**
		 * Handle endpoint URL select change.
		 */
		handleSelectChange: function() {
			// Could implement logic to enable/disable button based on selection.
		},

		/**
		 * Handle custom URL input change.
		 */
		handleCustomInputChange: function() {
			// Could implement live validation.
		},

		/**
		 * Show error message.
		 *
		 * @param {string} message The error message.
		 */
		showError: function( message ) {
			this.status.innerHTML =
				'<span style="color: #d63638;">❌ ' + this.escapeHtml( message ) + '</span>';
		},

		/**
		 * Show success message.
		 *
		 * @param {string} message The success message.
		 */
		showSuccess: function( message ) {
			this.status.innerHTML =
				'<span style="color: #08a231;">✓ ' + this.escapeHtml( message ) + '</span>';
		},

		/**
		 * Clear status message.
		 */
		clearStatus: function() {
			this.status.innerHTML = '';
		},

		/**
		 * Simple HTML escaping.
		 *
		 * @param {string} text The text to escape.
		 * @returns {string} The escaped text.
		 */
		escapeHtml: function( text ) {
			const div = document.createElement( 'div' );
			div.textContent = text;
			return div.innerHTML;
		},
	};

	// Initialize when DOM is ready.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function() {
			HitobitoAutoConfig.init();
		} );
	} else {
		HitobitoAutoConfig.init();
	}

	// Expose for testing/external access.
	window.HitobitoAutoConfig = HitobitoAutoConfig;
})();


