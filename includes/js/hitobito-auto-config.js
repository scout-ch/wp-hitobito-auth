/**
 * Hitobito OpenID Connect Auto-configuration
 *
 * JavaScript UI for discovering and auto-configuring OpenID Connect endpoints
 * from a Hitobito base URL using the standard .well-known endpoint.
 *
 * @package   AuthFlow Sync for Hitobito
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
	const AuthFlowSyncAutoConfig = {
		/**
		 * Base URL map - will be set from the settings page.
		 * Maps select option values (like 'pbs_test') to full URLs.
		 */
		baseMap: {},

		/**
		 * Initialize the auto-configuration UI.
		 */
		init: function() {
			const endpointUrlField = document.getElementById( 'endpoint_url' );
			const customInput = document.querySelector( '.hitobito-select-custom-input' );

			if ( ! endpointUrlField ) {
				return;
			}

			// Try to get baseMap from window if it was set by the settings page
			if ( window.authflowsyncEndpointBaseMap ) {
				this.baseMap = window.authflowsyncEndpointBaseMap;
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

			// For predefined options, map to actual base URLs using baseMap
			if ( selectValue && 'custom' !== selectValue && this.baseMap[ selectValue ] ) {
				return this.baseMap[ selectValue ];
			}

			// If no mapping found but has a value, might be an old custom URL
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
			data.append( 'action', 'authflowsync_discover_endpoints' );
			// Get nonce from localized script data (passed via wp_localize_script).
			const nonce = ( window.authflowsyncConfig && window.authflowsyncConfig.nonce ) || '';
			if ( ! nonce ) {
				this.showError( 'Security token missing. Please reload the page.' );
				this.button.disabled = false;
				this.spinner.style.display = 'none';
				return;
			}
			data.append( 'nonce', nonce );
			data.append( 'base_url', baseUrl );

			const ajaxUrl = ( window.authflowsyncConfig && window.authflowsyncConfig.ajax_url ) || window.ajaxurl || ajaxurl;

			fetch( ajaxUrl, {
				method: 'POST',
				body: data,
			} )
				.then( ( response ) => response.json() )
				.then( ( result ) => {
					if ( result.success ) {
						this.applyConfiguration( result.data.endpoints );
						this.showSuccess( 'Configuration auto-configured successfully! Review the settings below and click "Save Changes" to apply.' );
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
		 * Writes to both the visible text input (so the user sees the value) and
		 * the hidden input created by the select_custom component (so form submission
		 * works correctly).  Both have the same form name so the last one in the DOM
		 * wins on save – we keep both in sync so it does not matter which wins.
		 *
		 * @param {Object} endpoints The discovered endpoints object.
		 */
		applyConfiguration: function( endpoints ) {
			if ( ! endpoints || typeof endpoints !== 'object' ) {
				return;
			}

			// fieldId => [ keys to look up in the discovery response, in priority order ]
			// PHP normalises the keys (endpoint_end_session) but we also accept raw
			// OIDC names (end_session_endpoint / jwks_uri) as a fallback.
			const fieldMap = {
				endpoint_login:       [ 'endpoint_login',       'authorization_endpoint' ],
				endpoint_token:       [ 'endpoint_token',       'token_endpoint' ],
				endpoint_userinfo:    [ 'endpoint_userinfo',    'userinfo_endpoint' ],
				endpoint_end_session: [ 'endpoint_end_session', 'end_session_endpoint' ],
				endpoint_jwks:        [ 'endpoint_jwks',        'jwks_uri' ],
				issuer:               [ 'issuer' ],
			};

			const setField = function( el, value ) {
				if ( ! el ) { return; }
				el.value = value;
				el.dispatchEvent( new Event( 'input',  { bubbles: true } ) );
				el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			};

			for ( const [ fieldId, sourceKeys ] of Object.entries( fieldMap ) ) {
				// Resolve value from response.
				let value = '';
				for ( const key of sourceKeys ) {
					if ( endpoints[ key ] ) {
						value = endpoints[ key ];
						break;
					}
				}
				if ( ! value ) { continue; }

				// Write to the visible text input (id = fieldId).
				// This is the <input> the user sees on the settings page.
				setField( document.getElementById( fieldId ), value );

				// Also write to the hidden input created by the select_custom
				// component (id = hitobito-hidden-<fieldId>).  Both share the same
				// form field name so keeping them in sync avoids stale values on save.
				setField( document.getElementById( 'hitobito-hidden-' + fieldId ), value );
			}

			// Without `openid` in the scope, Hitobito never issues an
			// authorization code and login fails with "Invalid token response",
			// which points nowhere near the cause. Missing scopes are added;
			// anything the admin added is preserved.
			const scopeField = document.getElementById( 'scope' );

			if ( scopeField ) {
				const scopes = String( scopeField.value ).split( /\s+/ ).filter( Boolean );

				if ( ! scopes.includes( 'openid' ) ) {
					scopes.unshift( 'openid' );
				}

				// `with_roles` is what makes Hitobito return the nickname and
				// the roles[] array that the role mapping depends on.
				if ( ! scopes.includes( 'with_roles' ) ) {
					scopes.push( 'with_roles' );
				}

				setField( scopeField, scopes.join( ' ' ) );
				setField( document.getElementById( 'hitobito-hidden-scope' ), scopes.join( ' ' ) );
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
			AuthFlowSyncAutoConfig.init();
		} );
	} else {
		AuthFlowSyncAutoConfig.init();
	}

	// Expose for testing/external access.
	window.AuthFlowSyncAutoConfig = AuthFlowSyncAutoConfig;
})();













