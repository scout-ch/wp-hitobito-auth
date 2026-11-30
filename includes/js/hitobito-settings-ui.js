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

	    function escapeHtml( text ) {
	        var div = document.createElement( 'div' );
	        div.textContent = text;
	        return div.innerHTML;
	    }

	    /*
	     * ── Tiered warnings ─────────────────────────────────────────────────
	     *
	     * A rule's tier comes from two things:
	     *
	     * Reach, from its wildcards (an empty field is saved as "*"):
	     *   exact    no wildcard
	     *   pattern  a partial wildcard, e.g. Group::Abteilung::*
	     *   wide     group or role class is "*"
	     *   all      both are "*": every person in the Hitobito instance
	     *
	     * Impact of the target, set by the server on each option
	     * (data-impact, AuthFlowSync_Role_Guard::impact_of()):
	     *   none (No role, Decline login), low, medium, high, admin
	     */
	    var TIERS = {
	        none:   { exact: '',     pattern: '',        wide: '',        all: '' },
	        low:    { exact: '',     pattern: '',        wide: 'info',    all: 'warning' },
	        medium: { exact: '',     pattern: 'info',    wide: 'warning', all: 'danger' },
	        high:   { exact: '',     pattern: 'warning', wide: 'danger',  all: 'danger' },
	        admin:  { exact: 'danger', pattern: 'danger', wide: 'danger',  all: 'danger' }
	    };
	    var TIER_ORDER = [ 'danger', 'warning', 'info' ];
	    var IMPACT_TEXT = {
	        low:    'can log in to the dashboard and at most write drafts',
	        medium: 'can <strong>publish</strong> their own posts and upload files',
	        high:   'can <strong>edit and publish everyone\'s content</strong> and may embed scripts'
	    };
	    var FIELD_CLASSES = { danger: 'hitobito-field-danger', warning: 'hitobito-field-warning', info: 'hitobito-field-info' };

	    function hasStar( tokens ) { return tokens.length === 0 || tokens.some( function ( t ) { return t === '*'; } ); }
	    function hasPattern( tokens ) { return tokens.some( function ( t ) { return t !== '*' && t.indexOf( '*' ) !== -1; } ); }

	    /** Read one rule row: its fields, reach, impact and tier. */
	    function readRow( row ) {
	        var cells = row.cells;
	        if ( ! cells || cells.length < 3 ) { return null; }
	        var g = cells[0].querySelector( 'input[type="text"]' );
	        var r = cells[1].querySelector( 'input[type="text"]' );
	        var s = cells[2].querySelector( 'select' );
	        if ( ! g || ! r || ! s ) { return null; }

	        var gt  = tokenize( g.value );
	        var rt  = tokenize( r.value );
	        var opt = s.options[ s.selectedIndex ];
	        var groupAll = hasStar( gt );
	        var roleAll  = hasStar( rt );
	        var reach    = ( groupAll && roleAll ) ? 'all'
	            : ( groupAll || roleAll ) ? 'wide'
	            : ( hasPattern( gt ) || hasPattern( rt ) ) ? 'pattern'
	            : 'exact';
	        var impact = ( opt && opt.value !== '' && opt.getAttribute( 'data-impact' ) ) || 'none';

	        return {
	            group: g, role: r, select: s,
	            groupTokens: gt, roleTokens: rt, groupAll: groupAll, roleAll: roleAll,
	            reach: reach, impact: impact,
	            target: opt ? opt.textContent.trim() : '',
	            tier: ( TIERS[ impact ] || TIERS.none )[ reach ]
	        };
	    }

	    /** Highlight the fields that make a rule risky, in its tier's colour. */
	    function classifyRow( row ) {
	        var info = readRow( row );
	        if ( ! info ) { return; }
	        var cls = info.tier ? FIELD_CLASSES[ info.tier ] : '';
	        var wild = { group: info.groupAll || hasPattern( info.groupTokens ), role: info.roleAll || hasPattern( info.roleTokens ) };
	        [ [ info.group, wild.group ], [ info.role, wild.role ], [ info.select, info.tier !== '' ] ].forEach( function ( pair ) {
	            Object.keys( FIELD_CLASSES ).forEach( function ( t ) {
	                pair[0].classList.toggle( FIELD_CLASSES[ t ], !! cls && pair[1] && FIELD_CLASSES[ t ] === cls );
	            } );
	        } );
	    }

	    /** Who a rule reaches, in words. */
	    function describeReach( info ) {
	        var groups = escapeHtml( info.groupTokens.join( ', ' ) );
	        var roles  = escapeHtml( info.roleTokens.join( ', ' ) );
	        switch ( info.reach ) {
	            case 'all':  return '<strong>every person</strong> in the Hitobito instance';
	            case 'wide': return info.groupAll
	                ? 'everyone with role class <code>' + roles + '</code> in <strong>any group</strong>'
	                : 'everyone in group(s) <code>' + groups + '</code>, <strong>whatever their role</strong>';
	            default:     return 'several role types (<code>' + roles + '</code>) in group(s) <code>' + groups + '</code>';
	        }
	    }

	    /** One warning per risky rule: [ tier, html ]. */
	    function collectWarnings() {
	        var warnings = [];
	        var mappingBody = document.getElementById( 'hitobito-role-mappings-body' );
	        if ( ! mappingBody ) { return warnings; }

	        for ( var n = 0; n < mappingBody.rows.length; n++ ) {
	            var info = readRow( mappingBody.rows[ n ] );
	            if ( ! info || ! info.tier ) { continue; }
	            var label = 'Rule #' + ( n + 1 ) + ': ';
	            if ( info.impact === 'admin' ) {
	                warnings.push( [ 'danger', label + '<strong>' + escapeHtml( info.target ) + '</strong> has <strong>admin rights</strong> and cannot be assigned &mdash; the rule is ignored at login and removed when you save.' ] );
	                continue;
	            }
	            warnings.push( [ info.tier, label + describeReach( info ) + ' becomes <strong>' + escapeHtml( info.target ) + '</strong> and ' + IMPACT_TEXT[ info.impact ] + '.' ] );
	        }

	        return warnings.sort( function ( a, b ) { return TIER_ORDER.indexOf( a[0] ) - TIER_ORDER.indexOf( b[0] ); } );
	    }

	    var TITLES = {
	        danger:  'Check these role mappings: they give many people wide rights.',
	        warning: 'These role mappings reach many people:',
	        info:    'Good to know about these role mappings:'
	    };
	    var NOTICE_CLASSES = { danger: 'notice-error', warning: 'notice-warning', info: 'notice-info' };

	    function updateBanner() {
	        var warnings = collectWarnings();
	        if ( warnings.length === 0 ) {
	            banner.style.display = 'none';
	            bannerList.innerHTML = '';
	            dismissed = false;
	            return;
	        }
	        var top = warnings[0][0];
	        Object.keys( NOTICE_CLASSES ).forEach( function ( t ) {
	            banner.classList.toggle( NOTICE_CLASSES[ t ], t === top );
	        } );
	        var title = banner.querySelector( '.hwb-title' );
	        if ( title ) { title.textContent = TITLES[ top ]; }
	        bannerList.innerHTML = warnings
	            .map( function ( w ) { return '<li class="hwb-item hwb-' + w[0] + '"><span class="hwb-tier">' + w[0] + '</span> ' + w[1] + '</li>'; } )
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
