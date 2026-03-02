/**
 * Hitobito Settings Page JavaScript
 * 
 * Handles:
 * - iOS-style toggle updates and label changes
 * - Simple mode client-side field visibility toggle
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
		},

		/**
		 * Initialize simple mode toggle
		 */
		initSimpleToggle: function() {
			const toggle = document.getElementById( 'simple_settings' );

			if ( ! toggle ) {
				return;
			}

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
			this.updateToggleLabel( toggle );
			this.updateFieldVisibility( toggle.checked );
		},

		/**
		 * Update toggle label text
		 */
		updateToggleLabel: function( toggle ) {
			const label = toggle.nextElementSibling ? toggle.nextElementSibling.nextElementSibling : null;

			if ( ! label || label.tagName !== 'LABEL' ) {
				return;
			}

			if ( toggle.checked ) {
				label.textContent = 'Simple Mode (On)';
			} else {
				label.textContent = 'Advanced Mode (Off)';
			}
		},

		/**
		 * Update field visibility based on simple mode toggle
		 */
		updateFieldVisibility: function( isSimpleMode ) {
			const advancedFields = document.querySelectorAll( '[data-advanced-field]' );

			advancedFields.forEach( function( field ) {
				if ( isSimpleMode ) {
					// Hide field in simple mode
					field.style.display = 'none';
				} else {
					// Show field in advanced mode
					field.style.display = '';
				}
			} );
		},

		/**
		 * Initialize auto-configure button
		 */
		initAutoConfigButton: function() {
			const button = document.getElementById( 'hitobito-fetch-config-btn' );
			const endpointSelect = document.getElementById( 'endpoint_url' );

			if ( ! button ) {
				return;
			}

			button.addEventListener( 'click', this.handleAutoConfigClick.bind( this ) );

			// Enable/disable button based on URL selection
			if ( endpointSelect ) {
				endpointSelect.addEventListener( 'change', this.updateButtonState.bind( this ) );
				this.updateButtonState();
			}
		},

		/**
		 * Update auto-configure button state
		 */
		updateButtonState: function() {
			const button = document.getElementById( 'hitobito-fetch-config-btn' );
			const endpointSelect = document.getElementById( 'endpoint_url' );
			const customInput = document.getElementById( 'endpoint_url_custom_input' );

			if ( ! button ) {
				return;
			}

			if ( ! endpointSelect ) {
				return;
			}

			const hasValue = endpointSelect.value && endpointSelect.value !== '';
			const isCustom = 'custom' === endpointSelect.value;

			if ( isCustom && customInput ) {
				button.disabled = ! customInput.value.trim();
			} else {
				button.disabled = ! hasValue;
			}
		},

		/**
		 * Handle auto-configure button click
		 */
		handleAutoConfigClick: function( e ) {
			e.preventDefault();

			// Trigger the Hitobito auto-config if available
			if ( window.HitobitoAutoConfig && window.HitobitoAutoConfig.handleFetchClick ) {
				window.HitobitoAutoConfig.handleFetchClick( e );
			}
		},
	};

	// Initialize when DOM is ready
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function() {
			HitobitoSettingsPage.init();
		} );
	} else {
		HitobitoSettingsPage.init();
	}

	// Expose for testing
	window.HitobitoSettingsPage = HitobitoSettingsPage;
})();

