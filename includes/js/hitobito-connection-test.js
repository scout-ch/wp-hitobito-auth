/**
 * Test Connection popup: report the result back to the settings page.
 *
 * The result comes from AuthFlowSync_Connection_Test::render_result() via
 * wp_add_inline_script() as window.authflowsyncConnectionTestResult; the
 * settings page listens for this message (hitobito-settings-ui.js).
 *
 * @package AuthFlow Sync for Hitobito
 */
(function () {
	'use strict';

	var result = window.authflowsyncConnectionTestResult;
	if ( ! result || ! window.opener ) {
		return;
	}
	try {
		window.opener.postMessage(
			{ authflowsyncConnectionTest: true, success: !! result.success, message: String( result.message ) },
			window.location.origin
		);
	} catch ( e ) {}
})();
