/**
 * Settings page: tabs, Test Connection, role mapping warnings, custom URL selects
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

	// ── Tabs ──────────────────────────────────────────────────────────────────
	(function () {
	    var panels      = document.querySelectorAll( '.hitobito-tab-panel' );
	    var links       = document.querySelectorAll( '.hitobito-tab-link' );
	    var STORAGE_KEY = 'hitobito_active_tab';

	    function activate( tabId ) {
	        panels.forEach( function ( p ) { p.style.display = 'none'; } );
	        links.forEach(  function ( l ) { l.classList.remove( 'nav-tab-active' ); } );

	        var panel = document.getElementById( 'hitobito-tab-' + tabId );
	        if ( panel ) { panel.style.display = ''; }

	        links.forEach( function ( l ) {
	            if ( l.getAttribute( 'data-tab' ) === tabId ) { l.classList.add( 'nav-tab-active' ); }
	        } );


	        try { sessionStorage.setItem( STORAGE_KEY, tabId ); } catch ( e ) {}
	    }

	    // Exposed so hitobito-settings-page.js can switch away from a tab
	    // that Simple Mode just hid (e.g. Logging) without duplicating
	    // this activation logic.
	    window.authflowsyncActivateTab = activate;

	    links.forEach( function ( link ) {
	        link.addEventListener( 'click', function ( e ) {
	            e.preventDefault();
	            activate( link.getAttribute( 'data-tab' ) );
	        } );
	    } );

	    var saved = '';
	    try { saved = sessionStorage.getItem( STORAGE_KEY ) || ''; } catch ( e ) {}
	    activate( saved || ( links.length ? links[0].getAttribute( 'data-tab' ) : '' ) );
	} )();

	// ── Test Connection button (Connection tab) ───────────────────────────────
	(function(){
	    var btn    = document.getElementById('hitobito-test-connection-btn');
	    var result = document.getElementById('hitobito-test-connection-result');
	    if ( ! btn || ! result ) { return; }

	    var testingLabel = i18n.testing;
	    var blockedLabel = i18n.popupBlocked;

	    var popup = null;
	    var pollTimer = null;

	    function setResult( color, message ) {
	        result.textContent = message;
	        result.style.color = color;
	    }

	    function stopPolling() {
	        if ( pollTimer ) {
	            clearInterval( pollTimer );
	            pollTimer = null;
	        }
	    }

	    window.addEventListener( 'message', function( event ) {
	        if ( event.origin !== window.location.origin || ! event.data || ! event.data.authflowsyncConnectionTest ) {
	            return;
	        }
	        setResult( event.data.success ? '#00a32a' : '#d63638', event.data.message );
	        stopPolling();
	        if ( popup && ! popup.closed ) {
	            popup.close();
	        }
	        btn.disabled = false;
	    } );

	    btn.addEventListener( 'click', function(){
	        var nonce = btn.getAttribute( 'data-nonce' );
	        var url = ( window.ajaxurl || 'admin-ajax.php' ) + '?action=authflowsync_test_connection&nonce=' + encodeURIComponent( nonce );

	        btn.disabled = true;
	        setResult( '#646970', testingLabel );

	        popup = window.open( url, 'hitobito_connection_test', 'width=500,height=650' );

	        if ( ! popup ) {
	            setResult( '#d63638', blockedLabel );
	            btn.disabled = false;
	            return;
	        }

	        stopPolling();
	        pollTimer = setInterval( function(){
	            if ( popup.closed ) {
	                stopPolling();
	                btn.disabled = false;
	            }
	        }, 500 );
	    } );
	})();

	// ── Role mapping field warnings (Users tab) ───────────────────────────────
	(function () {
	    /* ── Role mapping field warnings ─────────────────────────────────── */
	    var banner     = document.getElementById( 'hitobito-warning-banner' );
	    var bannerList = document.getElementById( 'hitobito-warning-list' );
	    var closeBtn   = document.getElementById( 'hitobito-warning-close' );
	    var dismissed  = false;

	    if ( ! banner || ! bannerList ) { return; }

	    if ( closeBtn ) {
	        closeBtn.addEventListener( 'click', function () {
	            dismissed = true;
	            banner.style.display = 'none';
	        } );
	    }

	    /** Split a comma-separated field value into trimmed, non-empty tokens. */
	    function tokenize( value ) {
	        return value.split( ',' )
	            .map( function ( t ) { return t.trim(); } )
	            .filter( function ( t ) { return t !== ''; } );
	    }

	    /* ── Per-field classifiers ───────────────────────────────────────── */
	    function classifyGroup( input ) {
	        var hasStar = tokenize( input.value ).some( function ( t ) { return t === '*'; } );
	        input.classList.toggle( 'hitobito-field-danger',  hasStar );
	        input.classList.toggle( 'hitobito-field-warning', false );
	    }

	    function classifyRoleClass( input ) {
	        var tokens       = tokenize( input.value );
	        var hasPureStar  = tokens.some( function ( t ) { return t === '*'; } );
	        var hasWildPart  = ! hasPureStar && tokens.some( function ( t ) { return t.indexOf( '*' ) !== -1; } );
	        input.classList.toggle( 'hitobito-field-danger',  hasPureStar );
	        input.classList.toggle( 'hitobito-field-warning', hasWildPart );
	    }

	    /**
	     * Whether the selected option is a role with admin rights. The server
	     * marks those options with data-privileged (AuthFlowSync_Role_Guard).
	     */
	    function isPrivilegedChoice( select ) {
	        var opt = select.options[ select.selectedIndex ];
	        return !! ( opt && opt.getAttribute( 'data-privileged' ) );
	    }

	    function classifyWpRole( select ) {
	        select.classList.toggle( 'hitobito-field-danger',  isPrivilegedChoice( select ) );
	        select.classList.toggle( 'hitobito-field-warning', false );
	    }

	    /**
	     * Classify all three fields in a mapping row. Uses cells() by DOM
	     * index rather than td:nth-child(), which misbehaves on detached rows.
	     */
	    function classifyRow( row ) {
	        var cells = row.cells; // HTMLCollection of <td> elements in this row
	        if ( ! cells ) { return; }

	        // col 0 → Group ID
	        if ( cells[0] ) {
	            var g = cells[0].querySelector( 'input[type="text"]' );
	            if ( g ) { classifyGroup( g ); }
	        }
	        // col 1 → Role class
	        if ( cells[1] ) {
	            var r = cells[1].querySelector( 'input[type="text"]' );
	            if ( r ) { classifyRoleClass( r ); }
	        }
	        // col 2 → WP role dropdown
	        if ( cells[2] ) {
	            var s = cells[2].querySelector( 'select' );
	            if ( s ) { classifyWpRole( s ); }
	        }
	    }

	    /* ── Banner content builder ──────────────────────────────────────── */
	    function collectWarnings() {
	        var warnings = [];
	        var mappingBody = document.getElementById( 'hitobito-role-mappings-body' );
	        if ( ! mappingBody ) { return warnings; }

	        var rows = mappingBody.rows; // HTMLCollection — live, no querySelectorAll needed
	        for ( var n = 0; n < rows.length; n++ ) {
	            var row   = rows[ n ];
	            var cells = row.cells;
	            var num   = n + 1;

	            if ( cells[0] ) {
	                var g  = cells[0].querySelector( 'input[type="text"]' );
	                if ( g ) {
	                    var gt = tokenize( g.value );
	                    if ( gt.some( function ( t ) { return t === '*'; } ) ) {
	                        warnings.push( 'Mapping #' + num + ': Group ID is <strong>*</strong> &mdash; applies to <strong>all Hitobito groups</strong>.' );
	                    }
	                }
	            }

	            if ( cells[1] ) {
	                var r  = cells[1].querySelector( 'input[type="text"]' );
	                if ( r ) {
	                    var rt = tokenize( r.value );
	                    if ( rt.some( function ( t ) { return t === '*'; } ) ) {
	                        warnings.push( 'Mapping #' + num + ': Role class is <strong>*</strong> &mdash; matches <strong>any Hitobito role</strong>.' );
	                    } else if ( rt.some( function ( t ) { return t.indexOf( '*' ) !== -1; } ) ) {
	                        warnings.push( 'Mapping #' + num + ': Role class contains a wildcard &mdash; matches <strong>multiple role types</strong>.' );
	                    }
	                }
	            }

	            if ( cells[2] ) {
	                var s  = cells[2].querySelector( 'select' );
	                if ( s && isPrivilegedChoice( s ) ) {
	                    warnings.push( 'Mapping #' + num + ': the WordPress role has <strong>admin rights</strong> and cannot be assigned &mdash; the rule is ignored at login and removed when you save.' );
	                }
	            }
	        }
	        return warnings;
	    }

	    function updateBanner() {
	        var warnings = collectWarnings();
	        if ( warnings.length === 0 ) {
	            banner.style.display = 'none';
	            bannerList.innerHTML = '';
	            dismissed = false;
	            return;
	        }
	        bannerList.innerHTML = warnings
	            .map( function ( w ) { return '<li>' + w + '</li>'; } )
	            .join( '' );
	        if ( ! dismissed ) {
	            banner.style.display = '';
	        }
	    }

	    /* ── Attach listeners to the mapping table body ──────────────────── */
	    function initMappingBody( mappingBody ) {
	        // Classify all rows present at load time.
	        var rows = mappingBody.rows;
	        for ( var i = 0; i < rows.length; i++ ) { classifyRow( rows[i] ); }
	        updateBanner();

	        // Live updates as the user types or changes a dropdown.
	        mappingBody.addEventListener( 'input', function ( e ) {
	            var row = e.target.closest ? e.target.closest( 'tr' ) : null;
	            if ( ! row ) {
	                // Fallback for very old browsers — walk up manually.
	                var el = e.target;
	                while ( el && el.nodeName !== 'TR' ) { el = el.parentNode; }
	                row = el;
	            }
	            if ( row ) { classifyRow( row ); }
	            dismissed = false;
	            updateBanner();
	        } );
	        mappingBody.addEventListener( 'change', function ( e ) {
	            var row = e.target.closest ? e.target.closest( 'tr' ) : null;
	            if ( ! row ) {
	                var el = e.target;
	                while ( el && el.nodeName !== 'TR' ) { el = el.parentNode; }
	                row = el;
	            }
	            if ( row ) { classifyRow( row ); }
	            dismissed = false;
	            updateBanner();
	        } );

	        // Watch for dynamically added rows (via "Add mapping" button).
	        var observer = new MutationObserver( function ( mutations ) {
	            mutations.forEach( function ( m ) {
	                m.addedNodes.forEach( function ( node ) {
	                    if ( node.nodeName === 'TR' ) { classifyRow( node ); }
	                } );
	            } );
	            dismissed = false;
	            updateBanner();
	        } );
	        observer.observe( mappingBody, { childList: true } );
	    }

	    // The Users tab may be hidden on load — run init immediately since
	    // querySelector/classList work on hidden elements, but also re-run
	    // once when the Users tab is first activated (in case the tab
	    // switcher rebuilds the DOM in the future).
	    var mappingBody = document.getElementById( 'hitobito-role-mappings-body' );
	    if ( mappingBody ) {
	        initMappingBody( mappingBody );
	    }
	} )();

	// ── Select with a "Custom" option (Connection tab) ────────────────────────
	(function(){
	    // Show the free-text input only while the select is on its "Custom" option.
	    // Each custom select names its input and custom value in data attributes
	    // (AuthFlowSync_Settings_Page_Connection::do_select_custom()).
	    document.querySelectorAll( 'select[data-custom-input]' ).forEach( function ( selectEl ) {
	        var inputEl     = document.getElementById( selectEl.getAttribute( 'data-custom-input' ) );
	        var customValue = selectEl.getAttribute( 'data-custom-value' );

	        // Expose the base map so AuthFlowSyncAutoConfig can use it.
	        var baseMap = selectEl.getAttribute( 'data-base-map' );
	        if ( baseMap ) {
	            try { window.authflowsyncEndpointBaseMap = JSON.parse( baseMap ); } catch ( e ) {}
	        }

	        function toggleCustomInput() {
	            if ( inputEl ) {
	                inputEl.style.display = ( selectEl.value === customValue ) ? '' : 'none';
	            }
	        }
	        selectEl.addEventListener( 'change', toggleCustomInput );
	        if ( inputEl ) { inputEl.addEventListener( 'input', toggleCustomInput ); }
	        toggleCustomInput();
	    } );
	})();
})();
