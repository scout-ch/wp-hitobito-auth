/**
 * Settings page, "Login button" tab: colour pickers, icon picker and the
 * live preview. The preview applies the same rules as
 * AuthFlowSync_Login_Form::get_button_css(): only set colours are applied,
 * unset hover colours fall back to the normal ones.
 *
 * @package AuthFlow Sync for Hitobito
 */
( function ( $ ) {
	'use strict';

	$( function () {
		var preview = document.getElementById( 'authflowsync-button-preview' );
		if ( ! preview ) {
			return;
		}
		var link = preview.querySelector( '.authflowsync-login-button__link' );
		var icon = preview.querySelector( '.authflowsync-login-button__icon' );
		var text = preview.querySelector( '.authflowsync-login-button__text' );
		var hovered = false;

		var properties = {
			text: 'color',
			background: 'background',
			border: 'borderColor',
		};

		function value( id ) {
			var field = document.getElementById( id );
			return field ? field.value.trim() : '';
		}

		function color( id ) {
			var v = value( id );
			return /^#([0-9a-f]{3}){1,2}$/i.test( v ) ? v : '';
		}

		function colors( state ) {
			var suffix = 'hover' === state ? '_hover' : '';
			var result = {};
			[ 'text', 'background', 'border', 'icon' ].forEach( function ( key ) {
				var c = color( 'login_button_color_' + key + suffix );
				if ( c ) {
					result[ key ] = c;
				}
			} );
			return result;
		}

		function update() {
			var normal = colors( 'normal' );
			var current = Object.assign( {}, normal, hovered ? colors( 'hover' ) : {} );
			// Same as the PHP: no border colour → the border follows the background.
			if ( ! current.border && current.background ) {
				current.border = current.background;
			}

			Object.keys( properties ).forEach( function ( key ) {
				link.style[ properties[ key ] ] = current[ key ] || '';
			} );
			link.style.borderStyle = normal.border ? 'solid' : '';
			link.style.borderWidth = normal.border ? '1px' : '';
			link.style.setProperty( '--authflowsync-button-icon', current.icon || '' );

			var iconUrl = value( 'login_button_icon' );
			var safe = /^https?:\/\/[^"'()\\\s<>]+$/i.test( iconUrl );
			icon.hidden = ! safe;
			link.style.setProperty( '--authflowsync-button-icon-image', safe ? 'url("' + iconUrl + '")' : '' );

			var label = value( 'login_button_text' );
			text.textContent = label || text.getAttribute( 'data-default' );
		}

		$( '.authflowsync-color-field' ).wpColorPicker( {
			// The picker updates the input after the event; read it on the next tick.
			change: function () {
				window.setTimeout( update );
			},
			clear: function () {
				window.setTimeout( update );
			},
		} );

		$( '.authflowsync-media-button' ).on( 'click', function ( event ) {
			event.preventDefault();
			var target = document.getElementById( this.getAttribute( 'data-target' ) );
			var frame = wp.media( {
				title: this.getAttribute( 'data-title' ),
				button: { text: this.getAttribute( 'data-button' ) },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				target.value = frame.state().get( 'selection' ).first().toJSON().url;
				update();
			} );
			frame.open();
		} );

		$( '#login_button_icon, #login_button_text' ).on( 'input change', update );
		$( link ).on( 'mouseenter focus', function () {
			hovered = true;
			update();
		} ).on( 'mouseleave blur', function () {
			hovered = false;
			update();
		} ).on( 'click', function ( event ) {
			event.preventDefault();
		} );

		update();
	} );
}( jQuery ) );
