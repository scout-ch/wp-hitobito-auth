<?php
/**
 * Details cell of a log entry: its response time, request and data, each on a labelled line.
 *
 * Context:
 * - string|null $context['response_time']    How long the request took, or null when not measured.
 * - string      $context['uri_path']         The request's path.
 * - array       $context['uri_query']        The request's query pairs, each with string 'key' and 'value'.
 * - string|null $context['data_inline']      The data, when short enough to show on its line.
 * - string|null $context['data_url']         The data's address up to its query, when the data is a URL with a query.
 * - array       $context['data_query']       That URL's query pairs, each with string 'key' and 'value'.
 * - string      $context['data_description'] What the data is, when it opens to show in full.
 * - string      $context['data_body']        The full data, when it opens.
 *
 * @package AuthFlowSync_Oidc
 */

defined( 'ABSPATH' ) || exit;

/**
 * The template's values, as listed above.
 *
 * @var array{response_time: string|null, uri_path: string, uri_query: list<array{key: string, value: string}>, data_inline: string|null, data_url: string|null, data_query: list<array{key: string, value: string}>, data_description: string, data_body: string} $context
 */
?>
<?php if ( null !== $context['response_time'] ) : ?>
	<div class="authflowsync--log-field">
		<span class="authflowsync--log-label"><?php esc_html_e( 'Response time:', 'authflowsync-hitobito' ); ?></span> <?php echo esc_html( $context['response_time'] ); ?>
	</div>
<?php endif; ?>
<?php if ( $context['uri_query'] ) : ?>
	<details class="authflowsync--log-field">
		<summary><span class="authflowsync--log-label"><?php esc_html_e( 'URI:', 'authflowsync-hitobito' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?>?</code></summary>
		<dl class="authflowsync--log-query">
			<?php foreach ( $context['uri_query'] as $authflowsync_pair ) : ?>
				<dt><?php echo esc_html( $authflowsync_pair['key'] ); ?></dt>
				<dd><?php echo esc_html( $authflowsync_pair['value'] ); ?></dd>
			<?php endforeach; ?>
		</dl>
	</details>
<?php else : ?>
	<div class="authflowsync--log-field">
		<span class="authflowsync--log-label"><?php esc_html_e( 'URI:', 'authflowsync-hitobito' ); ?></span> <code><?php echo esc_html( $context['uri_path'] ); ?></code>
	</div>
<?php endif; ?>
<?php if ( null !== $context['data_inline'] ) : ?>
	<div class="authflowsync--log-field">
		<span class="authflowsync--log-label"><?php esc_html_e( 'Data:', 'authflowsync-hitobito' ); ?></span> <?php echo esc_html( $context['data_inline'] ); ?>
	</div>
<?php elseif ( null !== $context['data_url'] ) : ?>
	<details class="authflowsync--log-field">
		<summary><span class="authflowsync--log-label"><?php esc_html_e( 'Data:', 'authflowsync-hitobito' ); ?></span> <code><?php echo esc_html( $context['data_url'] ); ?>?</code></summary>
		<dl class="authflowsync--log-query">
			<?php foreach ( $context['data_query'] as $authflowsync_pair ) : ?>
				<dt><?php echo esc_html( $authflowsync_pair['key'] ); ?></dt>
				<dd><?php echo esc_html( $authflowsync_pair['value'] ); ?></dd>
			<?php endforeach; ?>
		</dl>
	</details>
<?php else : ?>
	<details class="authflowsync--log-field">
		<summary><span class="authflowsync--log-label"><?php esc_html_e( 'Data:', 'authflowsync-hitobito' ); ?></span> <span class="authflowsync--log-description"><?php echo esc_html( $context['data_description'] ); ?></span></summary>
		<pre class="authflowsync--log-data"><?php echo esc_html( $context['data_body'] ); ?></pre>
	</details>
<?php endif; ?>
