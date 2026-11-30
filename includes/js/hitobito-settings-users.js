/**
 * Settings page, Users tab: role mapping rows, Group Explorer, user tables
 *
 * Loaded on Settings > AuthFlow Sync for Hitobito only.
 * Moved out of inline script blocks so it can be enqueued (WordPress.org
 * review); each block is unchanged apart from reading PHP values from
 * authflowsyncSettingsUi (wp_localize_script) or data-* attributes.
 *
 * @package   AuthFlow Sync for Hitobito
 * @license   http://www.gnu.org/licenses/gpl-2.0.txt GPL-2.0+
 */

(function () {
	'use strict';

	var i18n = ( window.authflowsyncSettingsUi && window.authflowsyncSettingsUi.i18n ) || {};

	// ── Role mapping rows: add / delete ───────────────────────────────────────
	(function(){
	    var body = document.getElementById('hitobito-role-mappings-body');
	    if ( ! body ) { return; }
	    var templateHtml = body.getAttribute('data-row-template') || '';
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

	// ── Group Explorer ────────────────────────────────────────────────────────
	(function(){
	    var btn       = document.getElementById('hitobito-group-explorer-toggle');
	    var wrap      = document.getElementById('hitobito-group-explorer-wrap');
	    var frame     = document.getElementById('hitobito-group-explorer-frame');
	    var errorBox  = document.getElementById('hitobito-group-explorer-error');
	    var errorText = document.getElementById('hitobito-group-explorer-error-text');
	    var issuerField = document.getElementById('issuer');
	    if ( ! btn || ! wrap || ! frame || ! errorBox || ! errorText ) { return; }

	    var openLabel      = i18n.explorerOpen;
	    var closeLabel     = i18n.explorerClose;
	    var noIssuerText   = i18n.explorerNoIssuer;
	    var notAvailableText = i18n.explorerNotAvailable;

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

	// ── Role mapping bypass tables ────────────────────────────────────────────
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

	// ── Hitobito IDs table: search and per-row save ───────────────────────────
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
	            fd.append('action',      'authflowsync_save_user_identity');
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
})();
