/**
 * Hitobito Settings Page JavaScript
 *
 * Simple/Advanced mode toggling, tab switching and the unsaved-changes guard
 * on the plugin's settings screen.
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
	 * Settings Page Controller
	 */
	const AuthFlowSyncSettingsPage = {
		/**
		 * Initialize settings page functionality
		 */
		init: function() {
			this.initSimpleToggle();
			this.initAutoConfigButton();
			this.initUnsavedChangesWarning();
		},

		/**
		 * Initialize simple mode toggle
		 */
		initSimpleToggle: function() {
			const toggle = document.getElementById( 'simple_settings' );

			if ( ! toggle ) {
				console.log( 'Hitobito: iOS toggle not found (ID: simple_settings)' );
				return;
			}

			console.log( 'Hitobito: iOS toggle found, initializing...' );

			// Update label on toggle change
			toggle.addEventListener( 'change', this.handleToggleChange.bind( this ) );

			// Initial state
			this.updateToggleLabel( toggle );
			this.updateFieldVisibility( toggle.checked );
			this.updateTabVisibility( toggle.checked );
		},

		/**
		 * Handle toggle change event
		 */
		handleToggleChange: function( e ) {
			const toggle = e.target;
			console.log( 'Hitobito: Toggle changed to:', toggle.checked );

			this.updateToggleLabel( toggle );
			this.updateFieldVisibility( toggle.checked );
			this.updateTabVisibility( toggle.checked );
		},

		/**
		 * Update toggle label text
		 */
		updateToggleLabel: function( toggle ) {
			// Find the label next to the toggle switch (3rd element)
			const wrapper = toggle.closest( '.hitobito-ios-toggle-wrapper' );
			if ( ! wrapper ) {
				return;
			}

			const labels = wrapper.querySelectorAll( 'label' );
			const textLabel = labels[ 1 ]; // Second label is the text label

			if ( ! textLabel ) {
				return;
			}

			if ( toggle.checked ) {
				textLabel.textContent = 'Simple Mode (On) ';
			} else {
				textLabel.textContent = 'Simple Mode (Off)';
			}
		},

		/**
		 * Update field visibility based on simple mode toggle
		 *
		 * Simple Mode (ON): Show Hitobito URL, Client ID, Client Secret, Scope
		 * Advanced Mode (OFF): Show all Connection tab fields
		 *
		 * Affects the Connection and Users tab fields listed below. Whole
		 * tabs hidden in Simple mode (e.g. Logging) are handled separately
		 * by updateTabVisibility().
		 */
		updateFieldVisibility: function( isSimpleMode ) {
			console.log( 'Hitobito: Updating field visibility. Simple mode:', isSimpleMode );

			// List of field IDs to hide in simple mode.
			// This list must match $advanced_settings in hitobito-settings-page.php
			const advancedFields = [
				// Connection tab: OAuth/OpenID endpoints
				'login_type',
				'endpoint_login',
				'endpoint_userinfo',
				'endpoint_token',
				'endpoint_end_session',
				'endpoint_jwks',
				'issuer',
				'jwks_cache_ttl',
				'allow_internal_idp',

				// Connection tab: scope - fixed for Hitobito, hidden in simple mode
				'scope',

				// Connection tab: advanced authentication
				'acr_values',
				'nickname_key',

				// Connection tab: technical settings
				'no_sslverify',
				'http_request_timeout',

				// Connection tab: state management
				'state_time_limit',

				// Connection tab: token management
				'token_refresh_enable',
				'enable_pkce',

				// Users tab
				'role_mapping_bypass_users',
				'user_identity_manager',
				'redirect_user_back',
				'redirect_on_logout',

				// NOTE: alternate_redirect_uri is ALWAYS VISIBLE (even in simple mode)
				// because it affects the callback URL that must be registered in Hitobito.
				// Admins need to see which redirect URI to use.

				// NOTE: Fields that stay always visible:
				// - 'link_existing_users' → Users tab
				// - 'create_if_does_not_exist' → Users tab
				// - 'hitobito_role_mappings' → Users tab (the actual mapping rules)
				// - 'enforce_privacy' → Authorization tab
			];

			advancedFields.forEach( function( fieldId ) {
				const row = document.getElementById( fieldId );
				if ( row ) {
					// Find the parent <tr> element
					const tr = row.closest( 'tr' );
					if ( tr ) {
						if ( isSimpleMode ) {
							tr.style.display = 'none';
							console.log( 'Hitobito: Hiding field:', fieldId );
						} else {
							tr.style.display = '';
							console.log( 'Hitobito: Showing field:', fieldId );
						}
					}
				}
			} );
		},

		/**
		 * Hide/show whole tabs in Simple mode (e.g. Logging).
		 *
		 * The tab links to affect are marked server-side with
		 * data-advanced-tab="1" (see $advanced_tabs in hitobito-settings-page.php).
		 * If the currently active tab is one being hidden, switch to the
		 * first remaining visible tab so the page never shows a blank/hidden
		 * panel.
		 */
		updateTabVisibility: function( isSimpleMode ) {
			const advancedTabLinks = document.querySelectorAll( '.hitobito-tab-link[data-advanced-tab]' );
			let activeWasHidden = false;

			advancedTabLinks.forEach( function( link ) {
				link.style.display = isSimpleMode ? 'none' : '';
				if ( isSimpleMode && link.classList.contains( 'nav-tab-active' ) ) {
					activeWasHidden = true;
				}
			} );

			if ( activeWasHidden && typeof window.authflowsyncActivateTab === 'function' ) {
				const firstVisible = document.querySelector( '.hitobito-tab-link:not([data-advanced-tab])' );
				if ( firstVisible ) {
					window.authflowsyncActivateTab( firstVisible.getAttribute( 'data-tab' ) );
				}
			}
		},

		/**
		 * Initialize auto-configure button
		 */
		initAutoConfigButton: function() {
			const button = document.getElementById( 'hitobito-fetch-config-btn' );
			
			if ( ! button ) {
				console.log( 'Hitobito: Auto-configure button not found' );
				return;
			}

			console.log( 'Hitobito: Auto-configure button found' );

			// The button click is handled by hitobito-auto-config.js
			// We just need to make sure it's available
		},

		/**
		 * Warn the admin with the browser's native "leave site?" prompt if the
		 * settings form's values actually differ from how they were on page
		 * load (including ones written by Auto-configure, which dispatches
		 * 'input'/'change' events on the fields it fills in).
		 *
		 * Compares a full snapshot of the form rather than just latching a
		 * "something was touched" flag, so changing a field and then changing
		 * it back to its original value clears the warning again instead of
		 * leaving it permanently armed for the rest of the page's life.
		 *
		 * Snapshotting via FormData also means fields with no name attribute
		 * (e.g. .huid-input in "Manage Hitobito links", saved independently
		 * via its own AJAX button rather than Save Changes) are automatically
		 * excluded, since FormData only ever includes named controls.
		 */
		initUnsavedChangesWarning: function() {
			const form = document.getElementById( 'hitobito-settings-form' );

			if ( ! form ) {
				return;
			}

			function snapshot() {
				const entries = [];
				for ( const [ key, value ] of new FormData( form ).entries() ) {
					entries.push( key + '=' + value );
				}
				return entries.sort().join( '&' );
			}

			const baseline = snapshot();
			let isDirty = false;

			function refreshDirtyState() {
				isDirty = snapshot() !== baseline;
			}

			form.addEventListener( 'input', refreshDirtyState );
			form.addEventListener( 'change', refreshDirtyState );

			// Saving is a real navigation (POST to options.php), so don't warn then.
			form.addEventListener( 'submit', function() {
				isDirty = false;
			} );

			window.addEventListener( 'beforeunload', function( e ) {
				if ( ! isDirty ) {
					return;
				}

				// Modern browsers ignore any custom string and show their own
				// generic message; setting returnValue is what triggers the prompt.
				e.preventDefault();
				e.returnValue = '';
			} );
		},
	};

	// Initialize when DOM is ready
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function() {
			console.log( 'Hitobito: DOM loaded, initializing settings page' );
			AuthFlowSyncSettingsPage.init();
		} );
	} else {
		console.log( 'Hitobito: DOM already loaded, initializing settings page' );
		AuthFlowSyncSettingsPage.init();
	}

	// Expose for testing
	window.AuthFlowSyncSettingsPage = AuthFlowSyncSettingsPage;
})();






