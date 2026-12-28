<?php
/**
 * Logs page.
 *
 * Context:
 * - PageNav       $context['nav']             The navigation shared with the settings page.
 * - LogsListTable $context['table']           The log entries, prepared.
 * - bool          $context['logging_enabled'] Whether new entries are being written.
 * - array         $context['summary']         The log's state, each item with string 'label' and 'value'.
 * - string        $context['settings_url']    The settings page's Logs tab.
 * - string        $context['page_slug']       The page's slug, kept when filtering.
 * - string        $context['action_url']      Where the clear form posts.
 * - bool          $context['cleared']         Whether the log was just cleared.
 *
 * @package AuthFlowSync_Oidc
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{nav: \AuthFlowSyncOidc\Admin\PageNav, table: \AuthFlowSyncOidc\Admin\LogsListTable, logging_enabled: bool, summary: list<array{label: string, value: string}>, settings_url: string, page_slug: string, action_url: string, cleared: bool} $context
 */
?>
<div class="wrap authflowsync--logs">
	<h1><?php esc_html_e( 'OpenID Connect Client - Logs', 'authflowsync-hitobito' ); ?></h1>
	<?php $context['nav']->display( 'logs' ); ?>

	<?php if ( $context['cleared'] ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Logs cleared.', 'authflowsync-hitobito' ); ?></p></div>
	<?php endif; ?>

	<?php if ( ! $context['logging_enabled'] ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php esc_html_e( 'Logging is turned off, so no new entries are added.', 'authflowsync-hitobito' ); ?>
				<a href="<?php echo esc_url( $context['settings_url'] ); ?>"><?php esc_html_e( 'Change logging settings', 'authflowsync-hitobito' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<dl class="authflowsync--logs-summary">
		<?php foreach ( $context['summary'] as $authflowsync_item ) : ?>
			<div>
				<dt><?php echo esc_html( $authflowsync_item['label'] ); ?></dt>
				<dd><?php echo esc_html( $authflowsync_item['value'] ); ?></dd>
			</div>
		<?php endforeach; ?>
		<div class="authflowsync--logs-summary-link">
			<a href="<?php echo esc_url( $context['settings_url'] ); ?>"><?php esc_html_e( 'Logging settings', 'authflowsync-hitobito' ); ?></a>
		</div>
	</dl>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( $context['page_slug'] ); ?>">
		<?php $context['table']->search_box( __( 'Search logs', 'authflowsync-hitobito' ), 'authflowsync-logs' ); ?>
		<?php $context['table']->display(); ?>
	</form>

	<form method="post" action="<?php echo esc_url( $context['action_url'] ); ?>" class="authflowsync--logs-clear" data-authflowsync-confirm="<?php esc_attr_e( 'Delete every log entry? This can\'t be undone.', 'authflowsync-hitobito' ); ?>">
		<?php wp_nonce_field( \AuthFlowSyncOidc\Admin\LogsPage::CLEAR_ACTION ); ?>
		<input type="hidden" name="authflowsync_action" value="clear-logs">
		<?php submit_button( __( 'Clear All Logs', 'authflowsync-hitobito' ), 'delete', 'clear_logs', false ); ?>
	</form>
</div>
