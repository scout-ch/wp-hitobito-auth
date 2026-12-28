<?php
/**
 * Tests for the admin page navigation.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Tests\Admin;

use AuthFlowSync_Oidc;
use AuthFlowSyncOidc\Admin\LogsPage;
use AuthFlowSyncOidc\Admin\PageNav;
use WP_UnitTestCase;

/**
 * Admin page navigation test case.
 */
class PageNavTest extends WP_UnitTestCase {

	/**
	 * The navigation's printed output.
	 *
	 * @param string $current The page being shown.
	 */
	private function display( string $current ): string {
		ob_start();
		AuthFlowSync_Oidc::container()->get( PageNav::class )->display( $current );

		return (string) ob_get_clean();
	}

	/**
	 * The navigation links both pages and marks the one being shown.
	 */
	public function test_marks_current_page(): void {
		$settings = esc_url( PageNav::settingsUrl() );
		$logs = esc_url( LogsPage::url() );

		$output = $this->display( 'settings' );
		$this->assertStringContainsString( '<a href="' . $settings . '" class="current" aria-current="page">Settings</a>', $output );
		$this->assertStringContainsString( '<a href="' . $logs . '">Logs</a>', $output );

		$output = $this->display( 'logs' );
		$this->assertStringContainsString( '<a href="' . $settings . '">Settings</a>', $output );
		$this->assertStringContainsString( '<a href="' . $logs . '" class="current" aria-current="page">Logs</a>', $output );
	}

	/**
	 * Both pages link to the documentation site in a new tab, and say so to screen readers.
	 */
	public function test_links_documentation(): void {
		foreach ( [ 'settings', 'logs' ] as $current ) {
			$output = $this->display( $current );
			$this->assertStringContainsString( 'href="https://oidc-wp.github.io/" target="_blank" rel="noopener noreferrer"', $output );
			$this->assertMatchesRegularExpression( '#>Documentation</span>\s*<span class="screen-reader-text">\(opens in a new tab\)</span>#', $output );
		}
	}

	/**
	 * The navigation's stylesheet is enqueued on request and ships with the plugin.
	 */
	public function test_enqueue_style(): void {
		AuthFlowSync_Oidc::container()->get( PageNav::class )->enqueueStyle();

		$this->assertTrue( wp_style_is( 'daggerhart-authflowsync-admin-nav', 'enqueued' ) );
		$this->assertFileExists( dirname( __DIR__, 4 ) . '/assets/css/admin-nav.css' );
	}

	/**
	 * The pages' addresses are under Settings.
	 */
	public function test_urls(): void {
		$this->assertSame( admin_url( 'options-general.php?page=authflowsync-settings' ), PageNav::settingsUrl() );
		$this->assertSame( admin_url( 'options-general.php?page=authflowsync-logs' ), LogsPage::url() );
	}
}
