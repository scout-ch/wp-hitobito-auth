/**
 * Hitobito Settings Page JavaScript
 * 
 * Handles:
 * - iOS-style toggle updates and label changes
 * - Simple mode client-side field visibility toggle (NO PAGE RELOAD)
 * - Auto-configure button integration
 */

(function() {
	'use strict';

	/**
	 * Settings Page Controller
	 */
	const HitobitoSettingsPage = {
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
		},

		/**
		 * Handle toggle change event
		 */
		handleToggleChange: function( e ) {
			const toggle = e.target;
			console.log( 'Hitobito: Toggle changed to:', toggle.checked );
			
			this.updateToggleLabel( toggle );
			this.updateFieldVisibility( toggle.checked );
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
				textLabel.textContent = 'Simple Mode (On)';
			} else {
				textLabel.textContent = 'Advanced Mode (Off)';
			}
		},

		/**
		 * Update field visibility based on simple mode toggle
		 * 
		 * Simple Mode (ON): Show Hitobito URL, Client ID, Client Secret, Scope
		 * Advanced Mode (OFF): Show all Connection tab fields
		 * 
		 * IMPORTANT: Only affects Connection tab fields. Fields from other tabs
		 * (Users, Authorization, Logging) are NEVER hidden by this toggle.
		 */
		updateFieldVisibility: function( isSimpleMode ) {
			console.log( 'Hitobito: Updating field visibility. Simple mode:', isSimpleMode );

			// List of field IDs to hide in simple mode (Connection tab ONLY)
			// This list must match $advanced_settings in hitobito-settings-page.php
			const advancedFields = [
				// OAuth/OpenID endpoints
				'login_type',
				'endpoint_login',
				'endpoint_userinfo',
				'endpoint_token',
				'endpoint_end_session',
				'endpoint_jwks',

				// Scope - fixed for Hitobito, hidden in simple mode
				'scope',
				
				// Advanced authentication (Connection tab)
				'acr_values',
				'nickname_key',
				
				// Technical settings (Connection tab)
				'no_sslverify',
				'http_request_timeout',
				
				// State management (Connection tab)
				'state_time_limit',
				
				// Token management (Connection tab)
				'token_refresh_enable',
				
				// NOTE: alternate_redirect_uri is ALWAYS VISIBLE (even in simple mode)
				// because it affects the callback URL that must be registered in Hitobito.
				// Admins need to see which redirect URI to use.
				
				// NOTE: Removed fields that are in other tabs:
				// - 'link_existing_users' → Users tab (always visible)
				// - 'create_if_does_not_exist' → Users tab (always visible)
				// - 'redirect_user_back' → Users tab (always visible)
				// - 'enforce_privacy' → Authorization tab (always visible)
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
		 * settings form has unsaved changes (including ones written by
		 * Auto-configure, which dispatches 'input'/'change' events on the
		 * fields it fills in).
		 */
		initUnsavedChangesWarning: function() {
			const form = document.getElementById( 'hitobito-settings-form' );

			if ( ! form ) {
				return;
			}

			let isDirty = false;

			form.addEventListener( 'input', function() {
				isDirty = true;
			} );
			form.addEventListener( 'change', function() {
				isDirty = true;
			} );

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
			HitobitoSettingsPage.init();
		} );
	} else {
		console.log( 'Hitobito: DOM already loaded, initializing settings page' );
		HitobitoSettingsPage.init();
	}

	// Expose for testing
	window.HitobitoSettingsPage = HitobitoSettingsPage;
})();






